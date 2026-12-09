<?php
/**
 * BagHub — Order Confirmation Page
 *
 * Displays order confirmation details, item snapshots, COD payment status,
 * and delivery summary strictly for the authenticated order owner.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/checkout_functions.php';

startSession();
requireLogin('login.php', 'shop.php');

$user = currentUser();
$userId = (int) ($user['id'] ?? 0);

$rawOrderId = filter_var($_GET['order_id'] ?? null, FILTER_VALIDATE_INT);
$orderId = ($rawOrderId !== false && $rawOrderId !== null && $rawOrderId > 0) ? $rawOrderId : 0;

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
        $order = getUserOrderWithItems($pdo, $orderId, $userId);
        if ($order === null) {
            http_response_code(404);
            $isNotFound = true;
        }
    } catch (PDOException $e) {
        error_log('[BagHub Order Success Error] ' . $e->getMessage());
        http_response_code(500);
        $loadError = 'Unable to retrieve order confirmation details right now.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $order !== null ? 'Order #' . e((string) $order['id']) . ' Confirmed — BagHub' : 'Order Confirmation — BagHub'; ?></title>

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
        <section class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16">
            <?php if ($loadError !== null): ?>
                <div class="bg-white rounded-3xl border border-amber-200 p-8 sm:p-12 text-center shadow-sm">
                    <h1 class="text-2xl font-extrabold text-stone-900">Unable to Load Order</h1>
                    <p class="mt-2 text-sm text-stone-600"><?php echo e($loadError); ?></p>
                    <div class="mt-6">
                        <a href="<?php echo e(baseUrl('shop.php')); ?>"
                           class="inline-flex items-center px-6 py-3 rounded-xl bg-stone-900 text-white text-sm font-bold hover:bg-amber-700 transition-colors">
                            Continue Shopping
                        </a>
                    </div>
                </div>
            <?php elseif ($isNotFound || $order === null): ?>
                <div class="bg-white rounded-3xl border border-stone-200 p-10 sm:p-14 text-center shadow-sm">
                    <span class="inline-flex items-center px-3.5 py-1 rounded-full bg-stone-100 text-xs font-bold uppercase tracking-widest text-amber-700">
                        404 &middot; Not Found
                    </span>
                    <h1 class="mt-5 text-2xl sm:text-3xl font-extrabold text-stone-900">
                        Order Not Found
                    </h1>
                    <p class="mt-2 text-sm text-stone-600 max-w-md mx-auto">
                        We couldn&rsquo;t find that order under your account.
                    </p>
                    <div class="mt-7 flex flex-wrap justify-center gap-3">
                        <a href="<?php echo e(baseUrl('shop.php')); ?>"
                           class="inline-flex items-center px-6 py-3 rounded-xl bg-stone-900 text-white text-sm font-bold hover:bg-amber-700 transition-colors">
                            Continue Shopping
                        </a>
                        <a href="<?php echo e(baseUrl('index.php')); ?>"
                           class="inline-flex items-center px-6 py-3 rounded-xl border border-stone-300 bg-white text-stone-800 text-sm font-bold hover:bg-stone-50 transition-colors">
                            Return Home
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <!-- Order Confirmation Card -->
                <div class="bg-white rounded-3xl border border-stone-200 overflow-hidden shadow-sm">
                    <!-- Success Banner -->
                    <div class="bg-stone-950 text-white p-7 sm:p-10 relative overflow-hidden">
                        <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_rgba(16,185,129,0.22),_transparent_55%)]"></div>
                        <div class="relative flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                            <div>
                                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/20 border border-emerald-400/30 text-xs font-bold text-emerald-300">
                                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                                    Order Placed Successfully
                                </span>
                                <h1 class="mt-4 text-2xl sm:text-4xl font-extrabold tracking-tight">
                                    Thank You, <?php echo e($order['name']); ?>!
                                </h1>
                                <p class="mt-2 text-sm text-stone-300">
                                    Your BagHub order has been confirmed and is being prepared for dispatch.
                                </p>
                            </div>
                            <div class="sm:text-right bg-white/10 border border-white/15 rounded-2xl px-5 py-4 shrink-0">
                                <span class="block text-[11px] font-bold uppercase tracking-widest text-stone-400">Order ID</span>
                                <span id="confirmed-order-id" class="mt-1 block text-2xl font-extrabold text-white">
                                    #<?php echo e((string) (int) $order['id']); ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Order Metadata Grid -->
                    <div class="p-6 sm:p-10 space-y-8">
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <div class="rounded-2xl bg-stone-50 border border-stone-200 p-4">
                                <span class="block text-[11px] font-bold uppercase tracking-wider text-stone-400">Order Total</span>
                                <span id="confirmed-order-total" class="mt-1 block text-lg font-extrabold text-stone-900">
                                    <?php echo e(formatPrice((float) $order['total'])); ?>
                                </span>
                            </div>
                            <div class="rounded-2xl bg-stone-50 border border-stone-200 p-4">
                                <span class="block text-[11px] font-bold uppercase tracking-wider text-stone-400">Payment Method</span>
                                <span class="mt-1 block text-sm font-bold text-stone-900">
                                    <?php echo e($order['payment_method'] === 'COD' ? 'Cash on Delivery' : (string) $order['payment_method']); ?>
                                </span>
                            </div>
                            <div class="rounded-2xl bg-stone-50 border border-stone-200 p-4">
                                <span class="block text-[11px] font-bold uppercase tracking-wider text-stone-400">Payment Status</span>
                                <span class="mt-1.5 inline-flex items-center px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-xs font-bold">
                                    <?php echo e($order['payment_status']); ?>
                                </span>
                            </div>
                            <div class="rounded-2xl bg-stone-50 border border-stone-200 p-4">
                                <span class="block text-[11px] font-bold uppercase tracking-wider text-stone-400">Order Status</span>
                                <span class="mt-1.5 inline-flex items-center px-2.5 py-0.5 rounded-full bg-stone-200 text-stone-800 text-xs font-bold">
                                    <?php echo e($order['status']); ?>
                                </span>
                            </div>
                        </div>

                        <!-- Delivery Summary -->
                        <div class="rounded-2xl border border-stone-200 p-5 sm:p-6">
                            <h2 class="text-xs font-bold uppercase tracking-widest text-stone-400 mb-3">Delivery Address</h2>
                            <p class="text-sm font-bold text-stone-900"><?php echo e($order['name']); ?></p>
                            <p class="mt-1 text-sm text-stone-600">
                                <?php echo nl2br(e($order['address'])); ?>,
                                <?php echo e($order['city']); ?>, <?php echo e($order['state']); ?> &ndash; <?php echo e($order['pincode']); ?>
                            </p>
                            <p class="mt-1.5 text-xs font-semibold text-stone-500">
                                Phone: <?php echo e($order['phone']); ?> &middot; Email: <?php echo e($order['email']); ?>
                            </p>
                        </div>

                        <!-- Purchased Items Snapshot -->
                        <div>
                            <h2 class="text-xs font-bold uppercase tracking-widest text-stone-400 mb-4">Purchased Items</h2>
                            <div class="divide-y divide-stone-100 rounded-2xl border border-stone-200 overflow-hidden">
                                <?php foreach ($order['items'] as $item): ?>
                                    <?php $imageUrl = resolveProductImage($item['image'] ?? ''); ?>
                                    <div class="p-4 sm:p-5 bg-white flex items-center justify-between gap-4">
                                        <div class="flex items-center gap-4 min-w-0">
                                            <div class="w-14 h-14 rounded-xl bg-stone-100 border border-stone-200/70 overflow-hidden shrink-0">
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
                                        <div class="text-sm font-extrabold text-stone-900 shrink-0">
                                            <?php echo e(formatPrice((float) $item['line_total'])); ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="pt-2 flex flex-wrap items-center gap-3">
                            <a href="<?php echo e(baseUrl('order_details.php?id=' . (int) $order['id'])); ?>"
                               class="inline-flex items-center justify-center px-6 py-3.5 rounded-xl bg-stone-900 text-white text-sm font-bold hover:bg-amber-700 transition-colors">
                                View Order Details
                            </a>
                            <a href="<?php echo e(baseUrl('shop.php')); ?>"
                               class="inline-flex items-center justify-center px-6 py-3.5 rounded-xl border border-stone-300 bg-white text-stone-800 text-sm font-bold hover:bg-stone-50 transition-colors">
                                Continue Shopping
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
