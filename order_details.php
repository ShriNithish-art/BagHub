<?php
/**
 * BagHub — Customer Order Details & Cancellation
 *
 * Displays order tracking timeline, item snapshots, delivery details,
 * and CSRF-protected order cancellation for Pending/Confirmed orders.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/order_functions.php';

startSession();
requireLogin('login.php', 'my_orders.php');

$user = currentUser();
$userId = (int) ($user['id'] ?? 0);

$rawId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$orderId = ($rawId !== false && $rawId !== null && $rawId > 0) ? $rawId : 0;

$actionError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'cancel_order') {
    $rawPostOrderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
    $postOrderId = ($rawPostOrderId !== false && $rawPostOrderId !== null && $rawPostOrderId > 0) ? $rawPostOrderId : $orderId;

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $actionError = 'Your form session has expired. Please refresh the page and try again.';
    } elseif (!($pdo instanceof PDO)) {
        http_response_code(503);
        $actionError = $dbConnectionError ?? 'Database service is unavailable.';
    } else {
        $res = cancelCustomerOrder($pdo, $postOrderId, $userId);
        setFlash($res['ok'] ? 'success' : 'error', $res['message']);
        redirect('order_details.php?id=' . $postOrderId);
    }
}

$flash = getFlash();
$order = null;
$isNotFound = false;
$loadError = null;

if (!($pdo instanceof PDO)) {
    http_response_code(503);
    $loadError = $dbConnectionError ?? 'Database connection is unavailable.';
} elseif ($orderId === 0) {
    http_response_code(404);
    $isNotFound = true;
} else {
    try {
        $order = getCustomerOrderDetails($pdo, $orderId, $userId);
        if ($order === null) {
            http_response_code(404);
            $isNotFound = true;
        }
    } catch (PDOException $e) {
        error_log('[BagHub OrderDetails Error] ' . $e->getMessage());
        http_response_code(500);
        $loadError = 'Unable to load order details right now.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $order !== null ? 'Order #' . e((string) $order['id']) . ' — BagHub' : 'Order Details — BagHub'; ?></title>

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

    <?php require_once __DIR__ . '/includes/navbar.php'; ?>

    <main class="flex-1">
        <!-- Breadcrumb Bar -->
        <div class="bg-white border-b border-stone-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5">
                <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-xs font-semibold text-stone-500">
                    <a href="<?php echo e(baseUrl('index.php')); ?>" class="hover:text-stone-900 transition-colors">Home</a>
                    <span class="text-stone-300" aria-hidden="true">/</span>
                    <a href="<?php echo e(baseUrl('my_orders.php')); ?>" class="hover:text-stone-900 transition-colors">My Orders</a>
                    <span class="text-stone-300" aria-hidden="true">/</span>
                    <span class="text-stone-900" aria-current="page">
                        <?php echo $order !== null ? 'Order #' . e((string) $order['id']) : 'Order Not Found'; ?>
                    </span>
                </nav>
            </div>
        </div>

        <section class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
            <?php if ($actionError !== null): ?>
                <div class="mb-6 px-5 py-4 rounded-2xl bg-rose-50 border border-rose-200 text-sm font-semibold text-rose-800" role="alert">
                    <?php echo e($actionError); ?>
                </div>
            <?php elseif ($flash !== null): ?>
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
                    <h1 class="mt-5 text-2xl sm:text-3xl font-extrabold text-stone-900">Order Not Found</h1>
                    <p class="mt-2 text-sm text-stone-600 max-w-md mx-auto">
                        We couldn&rsquo;t find that order under your account.
                    </p>
                    <div class="mt-7">
                        <a href="<?php echo e(baseUrl('my_orders.php')); ?>"
                           class="inline-flex items-center px-6 py-3 rounded-xl bg-stone-900 text-white text-sm font-bold hover:bg-amber-700 transition-colors">
                            Back to My Orders
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <?php
                    $status = (string) $order['status'];
                    $paymentStatus = (string) $order['payment_status'];
                    $paymentMethod = (string) $order['payment_method'];
                    $orderDate = date('d M Y, h:i A', strtotime((string) $order['created_at']));
                    $canCancel = canCustomerCancelOrder($status);
                    $steps = getTrackingSteps();
                    $currentStepIndex = array_search($status, $steps, true);
                    $itemsSubtotal = 0.0;
                    foreach ($order['items'] as $it) {
                        $itemsSubtotal += (float) $it['line_total'];
                    }
                    $itemsSubtotal = round($itemsSubtotal, 2);
                ?>

                <div class="space-y-6">
                    <!-- Order Header Card -->
                    <div class="bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 shadow-sm">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-6 border-b border-stone-100">
                            <div>
                                <span class="text-xs font-bold uppercase tracking-widest text-amber-700">Order Details</span>
                                <h1 class="mt-1 text-2xl sm:text-3xl font-extrabold text-stone-900">
                                    Order #<?php echo e((string) (int) $order['id']); ?>
                                </h1>
                                <p class="mt-1 text-xs font-semibold text-stone-500">
                                    Placed on <?php echo e($orderDate); ?>
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center px-3.5 py-1.5 rounded-full border text-xs font-bold <?php echo e(getOrderStatusBadgeClass($status)); ?>">
                                    <?php echo e($status); ?>
                                </span>
                                <span class="inline-flex items-center px-3.5 py-1.5 rounded-full border text-xs font-bold <?php echo e(getPaymentStatusBadgeClass($paymentStatus)); ?>">
                                    Payment: <?php echo e($paymentStatus); ?>
                                </span>
                            </div>
                        </div>

                        <!-- Order Tracking Timeline -->
                        <div class="mt-6">
                            <h2 class="text-xs font-bold uppercase tracking-widest text-stone-400 mb-4">Order Tracking</h2>
                            <?php if ($status === 'Cancelled'): ?>
                                <div class="rounded-2xl bg-rose-50 border border-rose-200 px-5 py-4 text-xs sm:text-sm font-semibold text-rose-800">
                                    This order was cancelled<?php echo !empty($order['cancelled_at']) ? ' on ' . e(date('d M Y, h:i A', strtotime((string) $order['cancelled_at']))) : ''; ?>.
                                    <?php if ((int) $order['stock_restored'] === 1): ?>
                                        Product stock has been restored.
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                                    <?php foreach ($steps as $idx => $stepLabel): ?>
                                        <?php
                                            $isDone = ($currentStepIndex !== false && $idx <= $currentStepIndex);
                                            $isCurrent = ($currentStepIndex !== false && $idx === $currentStepIndex);
                                        ?>
                                        <div class="rounded-2xl border p-3.5 text-center <?php echo $isCurrent
                                            ? 'border-amber-700 bg-amber-50/70'
                                            : ($isDone ? 'border-emerald-200 bg-emerald-50/60' : 'border-stone-200 bg-stone-50'); ?>">
                                            <span class="mx-auto w-6 h-6 rounded-full inline-flex items-center justify-center text-[11px] font-extrabold <?php echo $isCurrent
                                                ? 'bg-amber-700 text-white'
                                                : ($isDone ? 'bg-emerald-600 text-white' : 'bg-stone-200 text-stone-500'); ?>">
                                                <?php echo e((string) ($idx + 1)); ?>
                                            </span>
                                            <span class="mt-2 block text-xs font-bold <?php echo $isDone ? 'text-stone-900' : 'text-stone-400'; ?>">
                                                <?php echo e($stepLabel); ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Items & Delivery Grid -->
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                        <!-- Purchased Items Snapshot -->
                        <div class="lg:col-span-7 bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 shadow-sm">
                            <h2 class="text-base font-extrabold text-stone-900 pb-4 border-b border-stone-100">
                                Purchased Items
                            </h2>
                            <div class="divide-y divide-stone-100">
                                <?php foreach ($order['items'] as $item): ?>
                                    <?php $imageUrl = resolveProductImage($item['image'] ?? ''); ?>
                                    <div class="py-4 flex items-center justify-between gap-4">
                                        <div class="flex items-center gap-3.5 min-w-0">
                                            <div class="w-16 h-16 rounded-xl bg-stone-100 border border-stone-200/70 overflow-hidden shrink-0">
                                                <?php if ($imageUrl !== null): ?>
                                                    <img src="<?php echo e($imageUrl); ?>"
                                                         alt="<?php echo e($item['product_name']); ?>"
                                                         class="w-full h-full object-cover object-center">
                                                <?php else: ?>
                                                    <div class="w-full h-full flex items-center justify-center text-stone-400 text-[10px] font-semibold">
                                                        Bag
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-sm font-bold text-stone-900 truncate">
                                                    <?php echo e($item['product_name']); ?>
                                                </p>
                                                <p class="mt-0.5 text-xs font-medium text-stone-500">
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

                            <div class="mt-4 pt-4 border-t border-stone-200 space-y-2 text-sm">
                                <div class="flex justify-between text-stone-600">
                                    <span>Items Subtotal</span>
                                    <span class="font-bold text-stone-900"><?php echo e(formatPrice($itemsSubtotal)); ?></span>
                                </div>
                                <div class="flex justify-between text-stone-600">
                                    <span>Shipping</span>
                                    <span class="font-bold text-emerald-700">Free</span>
                                </div>
                                <div class="flex justify-between pt-2 border-t border-stone-100 text-base">
                                    <span class="font-bold text-stone-900">Order Total</span>
                                    <span class="text-xl font-extrabold text-stone-900"><?php echo e(formatPrice((float) $order['total'])); ?></span>
                                </div>
                            </div>
                        </div>

                        <!-- Delivery, Payment & Cancellation Card -->
                        <div class="lg:col-span-5 space-y-6">
                            <div class="bg-white rounded-3xl border border-stone-200 p-6 shadow-sm space-y-4">
                                <div>
                                    <h2 class="text-xs font-bold uppercase tracking-widest text-stone-400">Delivery Address</h2>
                                    <p class="mt-2 text-sm font-bold text-stone-900"><?php echo e($order['name']); ?></p>
                                    <p class="mt-1 text-sm text-stone-600">
                                        <?php echo nl2br(e($order['address'])); ?>,
                                        <?php echo e($order['city']); ?>, <?php echo e($order['state']); ?> &ndash; <?php echo e($order['pincode']); ?>
                                    </p>
                                    <p class="mt-2 text-xs font-semibold text-stone-500">
                                        Phone: <?php echo e($order['phone']); ?>
                                    </p>
                                    <p class="mt-0.5 text-xs font-semibold text-stone-500">
                                        Email: <?php echo e($order['email']); ?>
                                    </p>
                                </div>

                                <div class="pt-4 border-t border-stone-100">
                                    <h2 class="text-xs font-bold uppercase tracking-widest text-stone-400">Payment Summary</h2>
                                    <div class="mt-2 flex items-center justify-between text-sm">
                                        <span class="text-stone-600">Method</span>
                                        <span class="font-bold text-stone-900"><?php echo e($paymentMethod === 'COD' ? 'Cash on Delivery' : $paymentMethod); ?></span>
                                    </div>
                                    <div class="mt-1.5 flex items-center justify-between text-sm">
                                        <span class="text-stone-600">Status</span>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-xs font-bold <?php echo e(getPaymentStatusBadgeClass($paymentStatus)); ?>">
                                            <?php echo e($paymentStatus); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Cancellation Panel -->
                            <div class="bg-white rounded-3xl border border-stone-200 p-6 shadow-sm">
                                <h2 class="text-sm font-extrabold text-stone-900">Order Cancellation</h2>
                                <?php if ($canCancel): ?>
                                    <p class="mt-1.5 text-xs text-stone-600 leading-relaxed">
                                        You can cancel this order while it is still <strong><?php echo e($status); ?></strong>. Product stock will be restored immediately.
                                    </p>
                                    <form method="POST" action="<?php echo e(baseUrl('order_details.php?id=' . (int) $order['id'])); ?>" class="mt-4">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="cancel_order">
                                        <input type="hidden" name="order_id" value="<?php echo e((string) (int) $order['id']); ?>">
                                        <button type="submit"
                                                onclick="return confirm('Are you sure you want to cancel Order #<?php echo e((string) (int) $order['id']); ?>?');"
                                                class="w-full h-11 px-5 rounded-xl bg-rose-600 text-white text-xs font-bold hover:bg-rose-700 transition-colors cursor-pointer">
                                            Cancel Order
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <p class="mt-1.5 text-xs text-stone-500 leading-relaxed">
                                        Cancellation is unavailable because this order is currently <strong><?php echo e($status); ?></strong>.
                                    </p>
                                <?php endif; ?>
                            </div>

                            <a href="<?php echo e(baseUrl('my_orders.php')); ?>"
                               class="w-full h-11 px-5 rounded-xl border border-stone-300 bg-white text-stone-800 text-xs font-bold inline-flex items-center justify-center hover:bg-stone-100 transition-colors">
                                &larr; Back to My Orders
                            </a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
