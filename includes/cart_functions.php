<?php
/**
 * BagHub Persistent Shopping Cart Helpers
 *
 * Database-backed cart operations with PDO prepared statements, transactions,
 * row-level stock locking, ownership verification, and server-side calculations.
 */

declare(strict_types=1);

/**
 * Returns the user's cart ID, creating a cart row if one does not exist yet.
 */
function getOrCreateUserCartId(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT id FROM carts WHERE user_id = :user_id LIMIT 1');
    $stmt->execute([':user_id' => $userId]);
    $existing = $stmt->fetch();

    if ($existing) {
        return (int) $existing['id'];
    }

    $insert = $pdo->prepare('
        INSERT INTO carts (user_id)
        VALUES (:user_id)
        ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)
    ');
    $insert->execute([':user_id' => $userId]);

    return (int) $pdo->lastInsertId();
}

/**
 * Adds a product to the authenticated user's cart or increases its quantity.
 *
 * @return array{ok: bool, message: string}
 */
function addProductToCart(PDO $pdo, int $userId, int $productId, int $qty): array
{
    if ($userId <= 0) {
        return ['ok' => false, 'message' => 'Please sign in to add items to your cart.'];
    }

    if ($productId <= 0 || $qty < 1) {
        return ['ok' => false, 'message' => 'Please select a valid product and quantity of at least 1.'];
    }

    try {
        $pdo->beginTransaction();

        $prodStmt = $pdo->prepare('SELECT id, name, stock FROM products WHERE id = :id FOR UPDATE');
        $prodStmt->execute([':id' => $productId]);
        $product = $prodStmt->fetch();

        if (!$product) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'The selected product could not be found.'];
        }

        $stock = max(0, (int) $product['stock']);
        $productName = (string) $product['name'];

        if ($stock === 0) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => $productName . ' is currently out of stock.'];
        }

        $cartId = getOrCreateUserCartId($pdo, $userId);

        $itemStmt = $pdo->prepare('
            SELECT id, quantity
            FROM cart_items
            WHERE cart_id = :cart_id AND product_id = :product_id
            FOR UPDATE
        ');
        $itemStmt->execute([
            ':cart_id'    => $cartId,
            ':product_id' => $productId,
        ]);
        $existingItem = $itemStmt->fetch();

        $currentInCart = $existingItem ? (int) $existingItem['quantity'] : 0;
        $newQty = $currentInCart + $qty;

        if ($newQty > $stock) {
            $pdo->rollBack();
            if ($currentInCart > 0) {
                $remainingCanAdd = max(0, $stock - $currentInCart);
                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'Cannot add %d more. Only %d available in stock and you already have %d in your cart (%d more can be added).',
                        $qty,
                        $stock,
                        $currentInCart,
                        $remainingCanAdd
                    ),
                ];
            }

            return [
                'ok'      => false,
                'message' => sprintf('Only %d unit(s) available in stock for %s.', $stock, $productName),
            ];
        }

        if ($existingItem) {
            $upd = $pdo->prepare('UPDATE cart_items SET quantity = :qty WHERE id = :id');
            $upd->execute([
                ':qty' => $newQty,
                ':id'  => (int) $existingItem['id'],
            ]);
        } else {
            $ins = $pdo->prepare('
                INSERT INTO cart_items (cart_id, product_id, quantity)
                VALUES (:cart_id, :product_id, :qty)
            ');
            $ins->execute([
                ':cart_id'    => $cartId,
                ':product_id' => $productId,
                ':qty'        => $newQty,
            ]);
        }

        $pdo->commit();

        return [
            'ok'      => true,
            'message' => sprintf('Added %d × %s to your cart.', $qty, $productName),
        ];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[BagHub AddToCart Error] ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Unable to add item to cart right now. Please try again.'];
    }
}

/**
 * Fetches all cart items for a user with live database prices and server-calculated totals.
 *
 * @return array<int, array<string, mixed>>
 */
function getUserCartItems(PDO $pdo, int $userId): array
{
    if ($userId <= 0) {
        return [];
    }

    $stmt = $pdo->prepare('
        SELECT
            ci.id AS cart_item_id,
            ci.cart_id,
            ci.product_id,
            ci.quantity,
            p.name,
            p.price,
            p.discount,
            p.stock,
            p.image,
            c.name AS category_name
        FROM cart_items ci
        INNER JOIN carts ct ON ct.id = ci.cart_id
        INNER JOIN products p ON p.id = ci.product_id
        INNER JOIN categories c ON c.id = p.category_id
        WHERE ct.user_id = :user_id
        ORDER BY ci.id DESC
    ');
    $stmt->execute([':user_id' => $userId]);
    $rows = $stmt->fetchAll();

    $items = [];
    foreach ($rows as $row) {
        $originalPrice = (float) $row['price'];
        $discountPercent = (float) $row['discount'];
        $unitPrice = calculateDiscountedPrice($originalPrice, $discountPercent);
        $qty = max(1, (int) $row['quantity']);
        $stock = max(0, (int) $row['stock']);
        $lineTotal = round($unitPrice * $qty, 2);

        $items[] = [
            'cart_item_id'     => (int) $row['cart_item_id'],
            'cart_id'          => (int) $row['cart_id'],
            'product_id'       => (int) $row['product_id'],
            'name'             => (string) $row['name'],
            'category_name'    => (string) $row['category_name'],
            'image'            => (string) $row['image'],
            'original_price'   => $originalPrice,
            'discount'         => $discountPercent,
            'unit_price'       => $unitPrice,
            'quantity'         => $qty,
            'stock'            => $stock,
            'line_total'       => $lineTotal,
            'is_unavailable'   => ($stock === 0),
            'exceeds_stock'    => ($stock > 0 && $qty > $stock),
        ];
    }

    return $items;
}

/**
 * Updates the quantity of a specific cart item after verifying ownership and stock.
 *
 * @return array{ok: bool, message: string}
 */
function updateCartItemQuantity(PDO $pdo, int $userId, int $cartItemId, int $newQty): array
{
    if ($userId <= 0 || $cartItemId <= 0) {
        return ['ok' => false, 'message' => 'Invalid cart item request.'];
    }

    if ($newQty < 1) {
        return ['ok' => false, 'message' => 'Quantity must be at least 1. Use Remove to delete an item.'];
    }

    try {
        $pdo->beginTransaction();

        $itemStmt = $pdo->prepare('
            SELECT ci.id, ci.cart_id, ci.product_id
            FROM cart_items ci
            INNER JOIN carts c ON c.id = ci.cart_id
            WHERE ci.id = :item_id AND c.user_id = :user_id
            FOR UPDATE
        ');
        $itemStmt->execute([
            ':item_id' => $cartItemId,
            ':user_id' => $userId,
        ]);
        $item = $itemStmt->fetch();

        if (!$item) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Cart item could not be found in your cart.'];
        }

        $prodStmt = $pdo->prepare('SELECT id, name, stock FROM products WHERE id = :pid FOR UPDATE');
        $prodStmt->execute([':pid' => (int) $item['product_id']]);
        $product = $prodStmt->fetch();

        if (!$product) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'This product is no longer available.'];
        }

        $stock = max(0, (int) $product['stock']);
        $productName = (string) $product['name'];

        if ($stock === 0) {
            $pdo->rollBack();
            return [
                'ok'      => false,
                'message' => sprintf('%s is currently out of stock. Please remove it from your cart.', $productName),
            ];
        }

        if ($newQty > $stock) {
            $pdo->rollBack();
            return [
                'ok'      => false,
                'message' => sprintf('Only %d unit(s) available in stock for %s.', $stock, $productName),
            ];
        }

        $updStmt = $pdo->prepare('UPDATE cart_items SET quantity = :qty WHERE id = :id AND cart_id = :cart_id');
        $updStmt->execute([
            ':qty'     => $newQty,
            ':id'      => (int) $item['id'],
            ':cart_id' => (int) $item['cart_id'],
        ]);

        $pdo->commit();

        return [
            'ok'      => true,
            'message' => sprintf('Updated quantity for %s to %d.', $productName, $newQty),
        ];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[BagHub UpdateCart Error] ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Unable to update cart quantity right now. Please try again.'];
    }
}

/**
 * Removes a single cart item after verifying the cart belongs to the user.
 *
 * @return array{ok: bool, message: string}
 */
function removeCartItem(PDO $pdo, int $userId, int $cartItemId): array
{
    if ($userId <= 0 || $cartItemId <= 0) {
        return ['ok' => false, 'message' => 'Invalid cart item request.'];
    }

    try {
        $stmt = $pdo->prepare('
            DELETE ci
            FROM cart_items ci
            INNER JOIN carts c ON c.id = ci.cart_id
            WHERE ci.id = :item_id AND c.user_id = :user_id
        ');
        $stmt->execute([
            ':item_id' => $cartItemId,
            ':user_id' => $userId,
        ]);

        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'message' => 'Cart item could not be found in your cart.'];
        }

        return ['ok' => true, 'message' => 'Item removed from your cart.'];
    } catch (PDOException $e) {
        error_log('[BagHub RemoveCart Error] ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Unable to remove item right now. Please try again.'];
    }
}
