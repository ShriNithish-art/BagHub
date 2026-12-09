<?php
/**
 * BagHub Admin — Order Status & COD Payment Collection Action Endpoint
 *
 * Processes admin-only POST actions with requireAdmin(), CSRF verification,
 * strict status whitelisting, and separate COD payment collection handling.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/order_functions.php';

startSession();
requireAdmin('login.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('admin/orders.php');
}

$rawOrderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
$orderId = ($rawOrderId !== false && $rawOrderId !== null && $rawOrderId > 0) ? $rawOrderId : 0;

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Invalid CSRF Token — BagHub</title></head><body style="font-family:sans-serif;padding:2rem;"><h1>403 &mdash; Invalid Session Token</h1><p>Please refresh and try again.</p></body></html>';
    exit;
}

if (!($pdo instanceof PDO)) {
    setFlash('error', $dbConnectionError ?? 'Database service is unavailable.');
    redirect($orderId > 0 ? ('admin/order_details.php?id=' . $orderId) : 'admin/orders.php');
}

if ($orderId <= 0) {
    setFlash('error', 'Invalid order ID.');
    redirect('admin/orders.php');
}

$adminUser = currentUser();
$adminId = (int) ($adminUser['id'] ?? 0);
$action = (string) ($_POST['action'] ?? '');

if ($action === 'update_status') {
    $newStatus = trim((string) ($_POST['status'] ?? ''));
    if (!in_array($newStatus, getOrderStatuses(), true)) {
        http_response_code(400);
        setFlash('error', 'Invalid order status submitted.');
        redirect('admin/order_details.php?id=' . $orderId);
    }

    $res = updateAdminOrderStatus($pdo, $orderId, $newStatus, $adminId);
    setFlash($res['ok'] ? 'success' : 'error', $res['message']);
    redirect('admin/order_details.php?id=' . $orderId);
} elseif ($action === 'collect_cod_payment') {
    $res = recordCodPaymentCollection($pdo, $orderId, $adminId);
    setFlash($res['ok'] ? 'success' : 'error', $res['message']);
    redirect('admin/order_details.php?id=' . $orderId);
} else {
    http_response_code(400);
    setFlash('error', 'Unsupported admin order action.');
    redirect('admin/order_details.php?id=' . $orderId);
}
