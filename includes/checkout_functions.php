<?php
/**
 * BagHub Checkout & Order Placement Helpers
 *
 * Modular payment method definitions, Indian delivery validation,
 * transactional COD order placement with row-level stock locking,
 * idempotency protection, and order ownership lookup.
 */

declare(strict_types=1);

/**
 * Returns supported payment methods with active/coming-soon flags.
 *
 * @return array<string, array{label: string, description: string, enabled: bool}>
 */
function getPaymentMethods(): array
{
    return [
        'COD' => [
            'label'       => 'Cash on Delivery',
            'description' => 'Pay conveniently in cash when your BagHub order arrives at your doorstep.',
            'enabled'     => true,
        ],
        'UPI' => [
            'label'       => 'UPI',
            'description' => 'Pay via Google Pay, PhonePe, Paytm, or BHIM UPI.',
            'enabled'     => false,
        ],
        'CARD' => [
            'label'       => 'Credit / Debit Cards',
            'description' => 'Visa, Mastercard, and RuPay cards supported securely.',
            'enabled'     => false,
        ],
        'NETBANKING' => [
            'label'       => 'Net Banking',
            'description' => 'Direct bank transfer from major Indian banks.',
            'enabled'     => false,
        ],
    ];
}

/**
 * Checks whether a payment method is recognized and currently enabled.
 */
function isPaymentMethodEnabled(string $method): bool
{
    $methods = getPaymentMethods();
    return isset($methods[$method]) && $methods[$method]['enabled'] === true;
}

/**
 * Validates and normalizes delivery form inputs (Indian phone & PIN code rules).
 *
 * @param array<string, mixed> $input
 * @return array{errors: array<int, string>, data: array<string, string>}
 */
function validateDeliveryDetails(array $input): array
{
    $errors = [];

    $name = trim((string) ($input['name'] ?? ''));
    $email = strtolower(trim((string) ($input['email'] ?? '')));
    $rawPhone = trim((string) ($input['phone'] ?? ''));
    $address = trim((string) ($input['address'] ?? ''));
    $city = trim((string) ($input['city'] ?? ''));
    $state = trim((string) ($input['state'] ?? ''));
    $pincode = trim((string) ($input['pincode'] ?? ''));

    if ($name === '' || strlen($name) < 2 || strlen($name) > 120) {
        $errors[] = 'Full name must be between 2 and 120 characters.';
    }

    if ($email === '' || strlen($email) > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Please enter a valid email address.';
    }

    // Normalize spaces/hyphens and optional +91 prefix for Indian mobile numbers
    $compactPhone = preg_replace('/[\s\-()]+/', '', $rawPhone);
    if (is_string($compactPhone) && strpos($compactPhone, '+91') === 0) {
        $compactPhone = substr($compactPhone, 3);
    } elseif (is_string($compactPhone) && strlen($compactPhone) === 12 && strpos($compactPhone, '91') === 0) {
        $compactPhone = substr($compactPhone, 2);
    }

    if (!is_string($compactPhone) || !preg_match('/^[6-9][0-9]{9}$/', $compactPhone)) {
        $errors[] = 'Please enter a valid 10-digit Indian mobile number (starting with 6–9).';
    }

    if ($address === '' || strlen($address) < 10 || strlen($address) > 500) {
        $errors[] = 'Delivery address must be between 10 and 500 characters.';
    }

    if ($city === '' || strlen($city) < 2 || strlen($city) > 100) {
        $errors[] = 'City must be between 2 and 100 characters.';
    }

    if ($state === '' || strlen($state) < 2 || strlen($state) > 100) {
        $errors[] = 'State must be between 2 and 100 characters.';
    }

    if (!preg_match('/^[1-9][0-9]{5}$/', $pincode)) {
        $errors[] = 'Please enter a valid 6-digit Indian PIN code.';
    }

    return [
        'errors' => $errors,
        'data'   => [
            'name'    => $name,
            'email'   => $email,
            'phone'   => is_string($compactPhone) ? $compactPhone : $rawPhone,
            'address' => $address,
            'city'    => $city,
            'state'   => $state,
            'pincode' => $pincode,
        ],
    ];
}

/**
 * Generates or returns a single-use idempotency token for the checkout form.
 */
function getCheckoutToken(): string
{
    startSession();
    if (empty($_SESSION['checkout_token']) || !is_string($_SESSION['checkout_token'])) {
        $_SESSION['checkout_token'] = bin2hex(random_bytes(24));
    }

    return $_SESSION['checkout_token'];
}

/**
 * Verifies the submitted checkout idempotency token without consuming it yet.
 */
function verifyCheckoutToken(?string $token): bool
{
    startSession();
    $sessionToken = $_SESSION['checkout_token'] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '' || !is_string($token) || $token === '') {
        return false;
    }

    return hash_equals($sessionToken, $token);
}

/**
 * Consumes the checkout idempotency token after successful order placement.
 */
function consumeCheckoutToken(): void
{
    startSession();
    unset($_SESSION['checkout_token']);
}

/**
 * Places a Cash on Delivery order inside a database transaction.
 * Locks product rows, verifies stock, snapshots prices/names, reduces stock,
 * and clears the authenticated customer's cart atomically.
 *
 * @param array<string, string> $delivery
 * @return array{ok: bool, message: string, order_id: int}
 */
function placeCodOrder(PDO $pdo, int $userId, array $delivery, string $paymentMethod): array
{
    if ($userId <= 0) {
        return ['ok' => false, 'message' => 'Authentication is required to place an order.', 'order_id' => 0];
    }

    if (!isPaymentMethodEnabled($paymentMethod) || $paymentMethod !== 'COD') {
        return ['ok' => false, 'message' => 'Selected payment method is currently unavailable. Only Cash on Delivery is active.', 'order_id' => 0];
    }

    try {
        $pdo->beginTransaction();

        // 1. Lock the customer's cart
        $cartStmt = $pdo->prepare('SELECT id FROM carts WHERE user_id = :user_id FOR UPDATE');
        $cartStmt->execute([':user_id' => $userId]);
        $cartRow = $cartStmt->fetch();

        if (!$cartRow) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Your cart is empty.', 'order_id' => 0];
        }

        $cartId = (int) $cartRow['id'];

        // 2. Lock cart items ordered deterministically by product_id
        $itemsStmt = $pdo->prepare('
            SELECT id, product_id, quantity
            FROM cart_items
            WHERE cart_id = :cart_id
            ORDER BY product_id ASC
            FOR UPDATE
        ');
        $itemsStmt->execute([':cart_id' => $cartId]);
        $cartItems = $itemsStmt->fetchAll();

        if (empty($cartItems)) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Your cart is empty.', 'order_id' => 0];
        }

        // 3. Lock each product row and calculate authoritative server-side totals
        $lockProdStmt = $pdo->prepare('
            SELECT id, name, price, discount, stock
            FROM products
            WHERE id = :product_id
            FOR UPDATE
        ');

        $verifiedItems = [];
        $orderTotal = 0.0;

        foreach ($cartItems as $ci) {
            $pid = (int) $ci['product_id'];
            $qty = (int) $ci['quantity'];

            if ($qty < 1) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Invalid item quantity found in cart.', 'order_id' => 0];
            }

            $lockProdStmt->execute([':product_id' => $pid]);
            $product = $lockProdStmt->fetch();

            if (!$product) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'One of the products in your cart is no longer available.', 'order_id' => 0];
            }

            $stock = max(0, (int) $product['stock']);
            $productName = (string) $product['name'];

            if ($stock === 0) {
                $pdo->rollBack();
                return [
                    'ok'       => false,
                    'message'  => sprintf('%s is currently out of stock. Please remove it from your cart before checkout.', $productName),
                    'order_id' => 0,
                ];
            }

            if ($qty > $stock) {
                $pdo->rollBack();
                return [
                    'ok'       => false,
                    'message'  => sprintf('Insufficient stock for %s. Only %d unit(s) available.', $productName, $stock),
                    'order_id' => 0,
                ];
            }

            $unitPrice = calculateDiscountedPrice((float) $product['price'], (float) $product['discount']);
            $lineTotal = round($unitPrice * $qty, 2);
            $orderTotal = round($orderTotal + $lineTotal, 2);

            $verifiedItems[] = [
                'product_id'   => $pid,
                'product_name' => $productName,
                'qty'          => $qty,
                'price'        => $unitPrice,
                'line_total'   => $lineTotal,
            ];
        }

        // 4. Create the order record
        $orderStmt = $pdo->prepare("
            INSERT INTO orders (
                user_id, total, status, payment_method, payment_status,
                name, phone, email, address, city, state, pincode
            ) VALUES (
                :user_id, :total, 'Pending', 'COD', 'Pending',
                :name, :phone, :email, :address, :city, :state, :pincode
            )
        ");
        $orderStmt->execute([
            ':user_id' => $userId,
            ':total'   => $orderTotal,
            ':name'    => $delivery['name'],
            ':phone'   => $delivery['phone'],
            ':email'   => $delivery['email'],
            ':address' => $delivery['address'],
            ':city'    => $delivery['city'],
            ':state'   => $delivery['state'],
            ':pincode' => $delivery['pincode'],
        ]);

        $orderId = (int) $pdo->lastInsertId();

        // 5. Insert order item snapshots and deduct stock safely
        $insertItemStmt = $pdo->prepare('
            INSERT INTO order_items (order_id, product_id, product_name, qty, price, line_total)
            VALUES (:order_id, :product_id, :product_name, :qty, :price, :line_total)
        ');
        $deductStockStmt = $pdo->prepare('
            UPDATE products
            SET stock = stock - :qty
            WHERE id = :product_id AND stock >= :qty_check
        ');

        foreach ($verifiedItems as $item) {
            $insertItemStmt->execute([
                ':order_id'     => $orderId,
                ':product_id'   => $item['product_id'],
                ':product_name' => $item['product_name'],
                ':qty'          => $item['qty'],
                ':price'        => $item['price'],
                ':line_total'   => $item['line_total'],
            ]);

            $deductStockStmt->execute([
                ':qty'        => $item['qty'],
                ':product_id' => $item['product_id'],
                ':qty_check'  => $item['qty'],
            ]);

            if ($deductStockStmt->rowCount() !== 1) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Stock changed during checkout. Please try again.', 'order_id' => 0];
            }
        }

        // 6. Clear the customer's cart
        $clearStmt = $pdo->prepare('DELETE FROM cart_items WHERE cart_id = :cart_id');
        $clearStmt->execute([':cart_id' => $cartId]);

        $pdo->commit();

        return [
            'ok'       => true,
            'message'  => 'Order placed successfully.',
            'order_id' => $orderId,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[BagHub Order Placement Error] ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Unable to place your order right now. Please try again.', 'order_id' => 0];
    }
}

/**
 * Fetches an order and its snapshot items ONLY if it belongs to the given user.
 *
 * @return array<string, mixed>|null
 */
function getUserOrderWithItems(PDO $pdo, int $orderId, int $userId): ?array
{
    if ($orderId <= 0 || $userId <= 0) {
        return null;
    }

    $orderStmt = $pdo->prepare('
        SELECT
            id, user_id, total, status, payment_method, payment_status,
            name, phone, email, address, city, state, pincode, created_at
        FROM orders
        WHERE id = :order_id AND user_id = :user_id
        LIMIT 1
    ');
    $orderStmt->execute([
        ':order_id' => $orderId,
        ':user_id'  => $userId,
    ]);
    $order = $orderStmt->fetch();

    if (!$order) {
        return null;
    }

    $itemsStmt = $pdo->prepare('
        SELECT
            oi.id,
            oi.product_id,
            oi.product_name,
            oi.qty,
            oi.price,
            oi.line_total,
            p.image
        FROM order_items oi
        LEFT JOIN products p ON p.id = oi.product_id
        WHERE oi.order_id = :order_id
        ORDER BY oi.id ASC
    ');
    $itemsStmt->execute([':order_id' => $orderId]);
    $order['items'] = $itemsStmt->fetchAll();

    return $order;
}
