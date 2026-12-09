<?php
/**
 * BagHub Admin — Order Details & Status / COD Payment Management
 *
 * Allows authorized admins to inspect an order's item snapshots, customer
 * delivery info, update fulfilment status, and separately record COD collection.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/order_functions.php';

startSession();
requireAdmin('login.php');

$rawId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$orderId = ($rawId !== false && $rawId !== null && $rawId > 0) ? $rawId : 0;

$order = null;
$isNotFound = false;
$loadError = null;
$flash = getFlash();

if (!($pdo instanceof PDO)) {
    http_response_code(503);
    $loadError = $dbConnectionError ?? 'Database connection is unavailable.';
} elseif ($orderId === 0) {
    http_response_code(404);
    $isNotFound = true;
} else {
    try {
        $order = getAdminOrderDetails($pdo, $orderId);
        if ($order === null) {
            http_response_code(404);
            $isNotFound = true;
        }
    } catch (PDOException $e) {
        error_log('[BagHub Admin OrderDetails Error] ' . $e->getMessage());
        http_response_code(500);
        $loadError = 'Unable to load order details right now.';
    }
}

$allStatuses = getOrderStatuses();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $order !== null ? 'Manage Order #' . e((string) $order['id']) . ' — BagHub Admin' : 'Order Details — BagHub Admin'; ?></title>

    <!-- Google Font: Montserrat Only -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Tailwind CSS via CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Montserrat', 'sans-serif'],
                    }
                }
            }
        };
    </script>
    <style>
        body {
            font-family: 'Montserrat', sans-serif;
        }
    </style>
</head>
<body class="min-h-screen flex flex-col bg-stone-50 text-stone-900 font-sans antialiased">

    <?php require_once __DIR__ . '/../includes/navbar.php'; ?>
    <?php require_once __DIR__ . '/includes/admin_sidebar.php'; ?>

    <main class="flex-1">
        <!-- Breadcrumb Bar -->
        <div class="bg-white border-b border-stone-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5">
                <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-xs font-semibold text-stone-500">
                    <a href="<?php echo e(baseUrl('index.php')); ?>" class="hover:text-stone-900 transition-colors">Home</a>
                    <span class="text-stone-300" aria-hidden="true">/</span>
                    <a href="<?php echo e(baseUrl('admin/orders.php')); ?>" class="hover:text-stone-900 transition-colors">Manage Orders</a>
                    <span class="text-stone-300" aria-hidden="true">/</span>
                    <span class="text-stone-900" aria-current="page">
                        <?php echo $order !== null ? 'Order #' . e((string) $order['id']) : 'Order Not Found'; ?>
                    </span>
                </nav>
            </div>
        </div>

        <section class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
            <?php if ($flash !== null): ?>
                <?php $isSuccess = ($flash['type'] ?? '') === 'success'; ?>
                <div class="mb-6 px-5 py-4 rounded-2xl border text-sm font-semibold <?php echo $isSuccess ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'; ?>" role="status">
                    <?php echo e($flash['message'] ?? ''); ?>
                </div>
            <?php endif; ?>

            <?php if ($loadError !== null): ?>
                <div class="bg-white rounded-2xl border border-amber-200 p-8 text-center shadow-sm">
                    <h1 class="text-xl font-bold text-stone-900">Unable to Load Order</h1>
                    <p class="mt-2 text-sm text-stone-600"><?php echo e($loadError); ?></p>
                </div>
            <?php elseif ($isNotFound || $order === null): ?>
                <div class="bg-white rounded-3xl border border-stone-200 p-10 sm:p-14 text-center shadow-sm">
                    <span class="inline-flex items-center px-3.5 py-1 rounded-full bg-stone-100 text-xs font-bold uppercase tracking-widest text-amber-700">
                        404 &middot; Not Found
                    </span>
                    <h1 class="mt-5 text-2xl font-extrabold text-stone-900">Order Not Found</h1>
                    <p class="mt-2 text-sm text-stone-600">No order exists with that ID.</p>
                    <div class="mt-6">
                        <a href="<?php echo e(baseUrl('admin/orders.php')); ?>"
                           class="inline-flex items-center px-6 py-3 rounded-xl bg-stone-900 text-white text-sm font-bold hover:bg-amber-700 transition-colors">
                            Back to Manage Orders
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <?php
                    $status = (string) $order['status'];
                    $paymentStatus = (string) $order['payment_status'];
                    $paymentMethod = (string) $order['payment_method'];
                    $orderDate = date('d M Y, h:i A', strtotime((string) $order['created_at']));
                    $canCollectCod = ($paymentMethod === 'COD' && $paymentStatus === 'Pending' && $status !== 'Cancelled');
                ?>
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                    <!-- Left: Order Items & Customer Delivery Info -->
                    <div class="lg:col-span-7 space-y-6">
                        <div class="bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 shadow-sm">
                            <div class="flex flex-wrap items-start justify-between gap-4 pb-5 border-b border-stone-100">
                                <div>
                                    <span class="text-xs font-bold uppercase tracking-widest text-amber-700">Admin Order Inspection</span>
                                    <h1 class="mt-1 text-2xl sm:text-3xl font-extrabold text-stone-900">
                                        Order #<?php echo e((string) (int) $order['id']); ?>
                                    </h1>
                                    <p class="mt-1 text-xs font-semibold text-stone-500">Placed <?php echo e($orderDate); ?></p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full border text-xs font-bold <?php echo e(getOrderStatusBadgeClass($status)); ?>">
                                        <?php echo e($status); ?>
                                    </span>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full border text-xs font-bold <?php echo e(getPaymentStatusBadgeClass($paymentStatus)); ?>">
                                        Pay: <?php echo e($paymentStatus); ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Purchased Item Snapshots -->
                            <div class="mt-5 divide-y divide-stone-100">
                                <?php foreach ($order['items'] as $item): ?>
                                    <?php $imageUrl = resolveProductImage($item['image'] ?? ''); ?>
                                    <div class="py-3.5 flex items-center justify-between gap-4">
                                        <div class="flex items-center gap-3.5 min-w-0">
                                            <div class="w-14 h-14 rounded-xl bg-stone-100 border border-stone-200/70 overflow-hidden shrink-0">
                                                <?php if ($imageUrl !== null): ?>
                                                    <img src="<?php echo e($imageUrl); ?>"
                                                         alt="<?php echo e($item['product_name']); ?>"
                                                         class="w-full h-full object-cover object-center">
                                                <?php else: ?>
                                                    <div class="w-full h-full flex items-center justify-center text-stone-400 text-[10px] font-semibold">Bag</div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-sm font-bold text-stone-900 truncate"><?php echo e($item['product_name']); ?></p>
                                                <p class="text-xs font-medium text-stone-500">
                                                    Qty: <?php echo e((string) (int) $item['qty']); ?> &times; <?php echo e(formatPrice((float) $item['price'])); ?>
                                                </p>
                                            </div>
                                        </div>
                                        <span class="text-sm font-extrabold text-stone-900 shrink-0">
                                            <?php echo e(formatPrice((float) $item['line_total'])); ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <div class="mt-4 pt-4 border-t border-stone-200 flex items-baseline justify-between">
                                <span class="text-sm font-bold uppercase tracking-wider text-stone-500">Order Total</span>
                                <span class="text-2xl font-extrabold text-stone-900"><?php echo e(formatPrice((float) $order['total'])); ?></span>
                            </div>
                        </div>

                        <!-- Customer & Delivery Details -->
                        <div class="bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 shadow-sm grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <h2 class="text-xs font-bold uppercase tracking-widest text-stone-400">Customer Account</h2>
                                <p class="mt-2 text-sm font-bold text-stone-900"><?php echo e($order['account_name']); ?></p>
                                <p class="mt-0.5 text-xs text-stone-600"><?php echo e($order['account_email']); ?></p>
                            </div>
                            <div>
                                <h2 class="text-xs font-bold uppercase tracking-widest text-stone-400">Delivery Recipient</h2>
                                <p class="mt-2 text-sm font-bold text-stone-900"><?php echo e($order['name']); ?></p>
                                <p class="mt-1 text-xs text-stone-600 leading-relaxed">
                                    <?php echo nl2br(e($order['address'])); ?>,
                                    <?php echo e($order['city']); ?>, <?php echo e($order['state']); ?> &ndash; <?php echo e($order['pincode']); ?>
                                </p>
                                <p class="mt-1.5 text-xs font-semibold text-stone-500">
                                    Phone: <?php echo e($order['phone']); ?> &middot; <?php echo e($order['email']); ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Right: Admin Order Status & COD Payment Controls -->
                    <div class="lg:col-span-5 space-y-6">
                        <!-- Update Order Status Card -->
                        <div class="bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 shadow-sm">
                            <h2 class="text-base font-extrabold text-stone-900">Update Order Status</h2>
                            <p class="mt-1 text-xs text-stone-500">
                                Fulfilment status is managed separately from payment collection.
                            </p>

                            <?php $allowedTransitions = getAllowedAdminTransitions($status); ?>
                            <?php if ($status === 'Cancelled'): ?>
                                <div class="mt-4 rounded-2xl bg-rose-50 border border-rose-200 p-4 text-xs font-semibold text-rose-800">
                                    This order is <strong>Cancelled</strong>
                                    <?php if (!empty($order['cancelled_by_name'])): ?>
                                        (by <?php echo e($order['cancelled_by_name']); ?>)
                                    <?php endif; ?>
                                    and cannot be moved back to an active status.
                                </div>
                            <?php elseif (empty($allowedTransitions)): ?>
                                <div class="mt-4 rounded-2xl bg-emerald-50 border border-emerald-200 p-4 text-xs font-semibold text-emerald-800">
                                    This order is <strong><?php echo e($status); ?></strong> and has reached its final fulfilment stage.
                                </div>
                            <?php else: ?>
                                <form method="POST" action="<?php echo e(baseUrl('admin/update_order_status.php')); ?>" class="mt-4 space-y-4">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="update_status">
                                    <input type="hidden" name="order_id" value="<?php echo e((string) (int) $order['id']); ?>">

                                    <div>
                                        <label for="admin-status-select" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                                            Next Status (Current: <?php echo e($status); ?>)
                                        </label>
                                        <select id="admin-status-select"
                                                name="status"
                                                class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-semibold text-stone-900 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700">
                                            <?php foreach ($allowedTransitions as $st): ?>
                                                <option value="<?php echo e($st); ?>">
                                                    <?php echo e($st); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <button type="submit"
                                            class="w-full h-11 px-5 rounded-xl bg-stone-900 text-white text-xs font-bold hover:bg-amber-700 transition-colors cursor-pointer">
                                        Save Order Status
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <!-- Separate COD Payment Collection Card -->
                        <div class="bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 shadow-sm">
                            <h2 class="text-base font-extrabold text-stone-900">COD Payment Management</h2>
                            <div class="mt-3 space-y-2 text-sm">
                                <div class="flex justify-between">
                                    <span class="text-stone-600">Method</span>
                                    <span class="font-bold text-stone-900"><?php echo e($paymentMethod === 'COD' ? 'Cash on Delivery (COD)' : $paymentMethod); ?></span>
                                </div>
                                <div class="flex justify-between items-center">
                                    <span class="text-stone-600">Payment Status</span>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-xs font-bold <?php echo e(getPaymentStatusBadgeClass($paymentStatus)); ?>">
                                        <?php echo e($paymentStatus); ?>
                                    </span>
                                </div>
                            </div>

                            <?php if ($canCollectCod): ?>
                                <p class="mt-3 text-xs text-stone-500 leading-relaxed">
                                    Record COD cash collection only after funds have been received. Recording payment does not automatically alter the order status.
                                </p>
                                <form method="POST" action="<?php echo e(baseUrl('admin/update_order_status.php')); ?>" class="mt-4">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="collect_cod_payment">
                                    <input type="hidden" name="order_id" value="<?php echo e((string) (int) $order['id']); ?>">
                                    <button type="submit"
                                            onclick="return confirm('Confirm COD cash collection of <?php echo e(formatPrice((float) $order['total'])); ?> for Order #<?php echo e((string) (int) $order['id']); ?>?');"
                                            class="w-full h-11 px-5 rounded-xl bg-emerald-700 text-white text-xs font-bold hover:bg-emerald-800 transition-colors cursor-pointer">
                                        Mark COD Payment Collected (Paid)
                                    </button>
                                </form>
                            <?php elseif ($paymentStatus === 'Paid'): ?>
                                <div class="mt-4 rounded-2xl bg-emerald-50 border border-emerald-200 p-4 text-xs font-semibold text-emerald-800">
                                    Payment collected
                                    <?php if (!empty($order['payment_collected_at'])): ?>
                                        on <?php echo e(date('d M Y, h:i A', strtotime((string) $order['payment_collected_at']))); ?>
                                    <?php endif; ?>
                                    <?php if (!empty($order['payment_collected_by_name'])): ?>
                                        by <?php echo e($order['payment_collected_by_name']); ?>
                                    <?php endif; ?>.
                                </div>
                            <?php else: ?>
                                <p class="mt-3 text-xs text-stone-500">
                                    COD payment collection is unavailable while order status is <strong><?php echo e($status); ?></strong>.
                                </p>
                            <?php endif; ?>
                        </div>

                        <a href="<?php echo e(baseUrl('admin/orders.php')); ?>"
                           class="w-full h-11 px-5 rounded-xl border border-stone-300 bg-white text-stone-800 text-xs font-bold inline-flex items-center justify-center hover:bg-stone-100 transition-colors">
                            &larr; Back to Manage Orders
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
