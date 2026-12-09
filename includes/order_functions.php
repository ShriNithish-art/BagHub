<?php
/**
 * BagHub Order Management Helpers
 *
 * Shared customer & admin order retrieval, status workflow, safe atomic
 * stock-restoring cancellation, and controlled COD payment collection.
 */

declare(strict_types=1);

/**
 * Returns all valid order statuses in progression order.
 *
 * @return array<int, string>
 */
function getOrderStatuses(): array
{
    return ['Pending', 'Confirmed', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
}

/**
 * Returns the tracking timeline steps for non-cancelled orders.
 *
 * @return array<int, string>
 */
function getTrackingSteps(): array
{
    return ['Pending', 'Confirmed', 'Processing', 'Shipped', 'Delivered'];
}

/**
 * Returns Tailwind CSS classes for an order status pill.
 */
function getOrderStatusBadgeClass(string $status): string
{
    switch ($status) {
        case 'Confirmed':
            return 'bg-sky-50 border-sky-200 text-sky-800';
        case 'Processing':
            return 'bg-indigo-50 border-indigo-200 text-indigo-800';
        case 'Shipped':
            return 'bg-violet-50 border-violet-200 text-violet-800';
        case 'Delivered':
            return 'bg-emerald-50 border-emerald-200 text-emerald-800';
        case 'Cancelled':
            return 'bg-rose-50 border-rose-200 text-rose-800';
        case 'Pending':
        default:
            return 'bg-amber-50 border-amber-200 text-amber-800';
    }
}

/**
 * Returns Tailwind CSS classes for a payment status pill.
 */
function getPaymentStatusBadgeClass(string $paymentStatus): string
{
    switch ($paymentStatus) {
        case 'Paid':
            return 'bg-emerald-50 border-emerald-200 text-emerald-800';
        case 'Failed':
            return 'bg-rose-50 border-rose-200 text-rose-800';
        case 'Pending':
        default:
            return 'bg-amber-50 border-amber-200 text-amber-800';
    }
}

/**
 * Checks whether a customer is permitted to cancel an order in the given status.
 */
function canCustomerCancelOrder(string $status): bool
{
    return in_array($status, ['Pending', 'Confirmed'], true);
}

/**
 * Returns the permitted next order statuses for an admin transition.
 * Prevents invalid backward transitions and locks terminal states (Delivered, Cancelled).
 *
 * @return array<int, string>
 */
function getAllowedAdminTransitions(string $currentStatus): array
{
    switch ($currentStatus) {
        case 'Pending':
            return ['Confirmed', 'Processing', 'Shipped', 'Delivered', 'Cancelled'];
        case 'Confirmed':
            return ['Processing', 'Shipped', 'Delivered', 'Cancelled'];
        case 'Processing':
            return ['Shipped', 'Delivered', 'Cancelled'];
        case 'Shipped':
            return ['Delivered'];
        case 'Delivered':
        case 'Cancelled':
        default:
            return [];
    }
}

/**
 * Fetches paginated order history belonging strictly to the given customer.
 *
 * @return array{orders: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
 */
function getCustomerOrdersPaginated(PDO $pdo, int $userId, int $page = 1, int $perPage = 10): array
{
    $page = max(1, $page);
    $perPage = max(1, min(50, $perPage));

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE user_id = :user_id');
    $countStmt->execute([':user_id' => $userId]);
    $total = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare('
        SELECT
            o.id,
            o.total,
            o.status,
            o.payment_method,
            o.payment_status,
            o.created_at,
            COALESCE(SUM(oi.qty), 0) AS total_items
        FROM orders o
        LEFT JOIN order_items oi ON oi.order_id = o.id
        WHERE o.user_id = :user_id
        GROUP BY o.id, o.total, o.status, o.payment_method, o.payment_status, o.created_at
        ORDER BY o.created_at DESC, o.id DESC
        LIMIT :limit OFFSET :offset
    ');
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'orders'      => $stmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $perPage,
        'total_pages' => $totalPages,
    ];
}

/**
 * Fetches complete order details + item snapshots strictly if owned by the customer.
 *
 * @return array<string, mixed>|null
 */
function getCustomerOrderDetails(PDO $pdo, int $orderId, int $userId): ?array
{
    if ($orderId <= 0 || $userId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare('
        SELECT
            id, user_id, total, status, payment_method, payment_status,
            stock_restored, cancelled_at, payment_collected_at,
            name, phone, email, address, city, state, pincode,
            created_at, updated_at
        FROM orders
        WHERE id = :order_id AND user_id = :user_id
        LIMIT 1
    ');
    $stmt->execute([
        ':order_id' => $orderId,
        ':user_id'  => $userId,
    ]);
    $order = $stmt->fetch();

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

/**
 * Restores product stock for an order inside an active transaction, guarded by stock_restored = 0.
 */
function restoreOrderStockOnce(PDO $pdo, int $orderId): void
{
    $itemsStmt = $pdo->prepare('
        SELECT product_id, qty
        FROM order_items
        WHERE order_id = :order_id AND product_id IS NOT NULL
        ORDER BY product_id ASC
        FOR UPDATE
    ');
    $itemsStmt->execute([':order_id' => $orderId]);
    $items = $itemsStmt->fetchAll();

    $lockProdStmt = $pdo->prepare('SELECT id FROM products WHERE id = :pid FOR UPDATE');
    $restoreStmt = $pdo->prepare('UPDATE products SET stock = stock + :qty WHERE id = :pid');

    foreach ($items as $item) {
        $pid = (int) $item['product_id'];
        $qty = max(0, (int) $item['qty']);
        if ($pid <= 0 || $qty <= 0) {
            continue;
        }

        $lockProdStmt->execute([':pid' => $pid]);
        if ($lockProdStmt->fetch()) {
            $restoreStmt->execute([
                ':qty' => $qty,
                ':pid' => $pid,
            ]);
        }
    }
}

/**
 * Cancels an eligible customer order (Pending or Confirmed) and restores stock exactly once.
 *
 * @return array{ok: bool, message: string}
 */
function cancelCustomerOrder(PDO $pdo, int $orderId, int $userId): array
{
    if ($orderId <= 0 || $userId <= 0) {
        return ['ok' => false, 'message' => 'Invalid order cancellation request.'];
    }

    try {
        $pdo->beginTransaction();

        $orderStmt = $pdo->prepare('
            SELECT id, user_id, status, stock_restored
            FROM orders
            WHERE id = :order_id AND user_id = :user_id
            FOR UPDATE
        ');
        $orderStmt->execute([
            ':order_id' => $orderId,
            ':user_id'  => $userId,
        ]);
        $order = $orderStmt->fetch();

        if (!$order) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Order not found under your account.'];
        }

        $status = (string) $order['status'];
        $stockRestored = ((int) $order['stock_restored'] === 1);

        if ($status === 'Cancelled') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'This order has already been cancelled.'];
        }

        if (!canCustomerCancelOrder($status)) {
            $pdo->rollBack();
            return [
                'ok'      => false,
                'message' => sprintf('Orders with status "%s" can no longer be cancelled.', $status),
            ];
        }

        if (!$stockRestored) {
            restoreOrderStockOnce($pdo, $orderId);
        }

        $updStmt = $pdo->prepare("
            UPDATE orders
            SET status = 'Cancelled',
                stock_restored = 1,
                cancelled_at = CURRENT_TIMESTAMP,
                cancelled_by = :cancelled_by
            WHERE id = :order_id
              AND user_id = :user_id
              AND status IN ('Pending', 'Confirmed')
        ");
        $updStmt->execute([
            ':cancelled_by' => $userId,
            ':order_id'     => $orderId,
            ':user_id'      => $userId,
        ]);

        if ($updStmt->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Unable to cancel this order. Its status may have changed.'];
        }

        $pdo->commit();

        return [
            'ok'      => true,
            'message' => sprintf('Order #%d has been cancelled and product stock has been restored.', $orderId),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[BagHub CancelOrder Error] ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Unable to cancel your order right now. Please try again.'];
    }
}

/**
 * Fetches paginated admin order list with optional search and status filter.
 *
 * @return array{orders: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
 */
function getAdminOrdersPaginated(
    PDO $pdo,
    string $search = '',
    string $statusFilter = '',
    int $page = 1,
    int $perPage = 15
): array {
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));

    $where = [];
    $params = [];

    if ($statusFilter !== '' && in_array($statusFilter, getOrderStatuses(), true)) {
        $where[] = 'o.status = :status';
        $params[':status'] = $statusFilter;
    }

    $trimmedSearch = trim($search);
    if ($trimmedSearch !== '') {
        $cleanIdSearch = ltrim($trimmedSearch, '#');
        $like = '%' . addcslashes($trimmedSearch, '%_\\') . '%';

        if (ctype_digit($cleanIdSearch) && (int) $cleanIdSearch > 0) {
            $where[] = '(o.id = :exact_id OR o.name LIKE :s_oname OR o.email LIKE :s_oemail OR u.name LIKE :s_uname OR u.email LIKE :s_uemail)';
            $params[':exact_id'] = (int) $cleanIdSearch;
        } else {
            $where[] = '(o.name LIKE :s_oname OR o.email LIKE :s_oemail OR u.name LIKE :s_uname OR u.email LIKE :s_uemail)';
        }

        $params[':s_oname'] = $like;
        $params[':s_oemail'] = $like;
        $params[':s_uname'] = $like;
        $params[':s_uemail'] = $like;
    }

    $whereSql = !empty($where) ? ' WHERE ' . implode(' AND ', $where) : '';

    $countSql = '
        SELECT COUNT(*)
        FROM orders o
        INNER JOIN users u ON u.id = o.user_id
    ' . $whereSql;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $dataSql = '
        SELECT
            o.id,
            o.user_id,
            o.total,
            o.status,
            o.payment_method,
            o.payment_status,
            o.name AS recipient_name,
            o.email AS recipient_email,
            o.created_at,
            u.name AS account_name,
            u.email AS account_email,
            (SELECT COALESCE(SUM(oi.qty), 0) FROM order_items oi WHERE oi.order_id = o.id) AS total_items
        FROM orders o
        INNER JOIN users u ON u.id = o.user_id
    ' . $whereSql . '
        ORDER BY o.created_at DESC, o.id DESC
        LIMIT :limit OFFSET :offset
    ';
    $dataStmt = $pdo->prepare($dataSql);
    foreach ($params as $key => $val) {
        $dataStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $dataStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $dataStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $dataStmt->execute();

    return [
        'orders'      => $dataStmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $perPage,
        'total_pages' => $totalPages,
    ];
}

/**
 * Fetches complete order details for admin inspection.
 *
 * @return array<string, mixed>|null
 */
function getAdminOrderDetails(PDO $pdo, int $orderId): ?array
{
    if ($orderId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare('
        SELECT
            o.*,
            u.name AS account_name,
            u.email AS account_email,
            cb.name AS cancelled_by_name,
            pcb.name AS payment_collected_by_name
        FROM orders o
        INNER JOIN users u ON u.id = o.user_id
        LEFT JOIN users cb ON cb.id = o.cancelled_by
        LEFT JOIN users pcb ON pcb.id = o.payment_collected_by
        WHERE o.id = :order_id
        LIMIT 1
    ');
    $stmt->execute([':order_id' => $orderId]);
    $order = $stmt->fetch();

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

/**
 * Updates an order's status by an admin without altering payment status or double-restoring stock.
 *
 * @return array{ok: bool, message: string}
 */
function updateAdminOrderStatus(PDO $pdo, int $orderId, string $newStatus, int $adminUserId): array
{
    if ($orderId <= 0 || $adminUserId <= 0) {
        return ['ok' => false, 'message' => 'Invalid order status update request.'];
    }

    if (!in_array($newStatus, getOrderStatuses(), true)) {
        return ['ok' => false, 'message' => 'Invalid order status selected.'];
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('
            SELECT id, status, stock_restored
            FROM orders
            WHERE id = :order_id
            FOR UPDATE
        ');
        $stmt->execute([':order_id' => $orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Order not found.'];
        }

        $currentStatus = (string) $order['status'];
        $stockRestored = ((int) $order['stock_restored'] === 1);

        if ($currentStatus === $newStatus) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => sprintf('Order #%d is already marked as %s.', $orderId, $newStatus)];
        }

        $allowedNext = getAllowedAdminTransitions($currentStatus);
        if (!in_array($newStatus, $allowedNext, true)) {
            $pdo->rollBack();
            if ($currentStatus === 'Cancelled') {
                return ['ok' => false, 'message' => 'Cancelled orders cannot be moved to another status.'];
            }
            if ($currentStatus === 'Delivered') {
                return ['ok' => false, 'message' => 'Delivered orders are final and cannot be moved backward or cancelled.'];
            }
            return [
                'ok'      => false,
                'message' => sprintf('Invalid status transition from %s to %s.', $currentStatus, $newStatus),
            ];
        }

        if ($newStatus === 'Cancelled') {
            if (!$stockRestored) {
                restoreOrderStockOnce($pdo, $orderId);
            }
            $upd = $pdo->prepare("
                UPDATE orders
                SET status = 'Cancelled',
                    stock_restored = 1,
                    cancelled_at = COALESCE(cancelled_at, CURRENT_TIMESTAMP),
                    cancelled_by = COALESCE(cancelled_by, :admin_id)
                WHERE id = :order_id
                  AND status = :expected_status
            ");
            $upd->execute([
                ':admin_id'        => $adminUserId,
                ':order_id'        => $orderId,
                ':expected_status' => $currentStatus,
            ]);
        } else {
            $upd = $pdo->prepare('
                UPDATE orders
                SET status = :status
                WHERE id = :order_id
                  AND status = :expected_status
            ');
            $upd->execute([
                ':status'          => $newStatus,
                ':order_id'        => $orderId,
                ':expected_status' => $currentStatus,
            ]);
        }

        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Unable to update order status. Please refresh and try again.'];
        }

        $pdo->commit();

        return [
            'ok'      => true,
            'message' => sprintf('Order #%d status updated from %s to %s.', $orderId, $currentStatus, $newStatus),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[BagHub AdminUpdateStatus Error] ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Unable to update order status right now. Please try again.'];
    }
}

/**
 * Records COD payment collection (Pending -> Paid) by an authorized admin.
 * Never automatically alters the order's fulfilment status.
 *
 * @return array{ok: bool, message: string}
 */
function recordCodPaymentCollection(PDO $pdo, int $orderId, int $adminUserId): array
{
    if ($orderId <= 0 || $adminUserId <= 0) {
        return ['ok' => false, 'message' => 'Invalid payment collection request.'];
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('
            SELECT id, status, payment_method, payment_status
            FROM orders
            WHERE id = :order_id
            FOR UPDATE
        ');
        $stmt->execute([':order_id' => $orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Order not found.'];
        }

        if ((string) $order['payment_method'] !== 'COD') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Only Cash on Delivery orders can be marked collected here.'];
        }

        if ((string) $order['status'] === 'Cancelled') {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Cannot mark COD payment collected for a cancelled order.'];
        }

        if ((string) $order['payment_status'] !== 'Pending') {
            $pdo->rollBack();
            return [
                'ok'      => false,
                'message' => sprintf('COD payment status is already %s.', (string) $order['payment_status']),
            ];
        }

        $upd = $pdo->prepare("
            UPDATE orders
            SET payment_status = 'Paid',
                payment_collected_at = CURRENT_TIMESTAMP,
                payment_collected_by = :admin_id
            WHERE id = :order_id
              AND payment_method = 'COD'
              AND payment_status = 'Pending'
        ");
        $upd->execute([
            ':admin_id' => $adminUserId,
            ':order_id' => $orderId,
        ]);

        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Unable to record COD payment collection.'];
        }

        $pdo->commit();

        return [
            'ok'      => true,
            'message' => sprintf('COD payment for Order #%d recorded as Paid.', $orderId),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[BagHub CollectCOD Error] ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Unable to record COD payment collection right now.'];
    }
}
