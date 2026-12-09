<?php
/**
 * BagHub — Customer Order History
 *
 * Displays paginated orders belonging strictly to the authenticated customer.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/order_functions.php';

startSession();
requireLogin('login.php', 'my_orders.php');

$user = currentUser();
$userId = (int) ($user['id'] ?? 0);

$rawPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = ($rawPage !== false && $rawPage !== null && $rawPage > 0) ? $rawPage : 1;

$orders = [];
$totalOrders = 0;
$totalPages = 1;
$loadError = null;
$flash = getFlash();

if (!($pdo instanceof PDO)) {
    http_response_code(503);
    $loadError = $dbConnectionError ?? 'Database connection is unavailable.';
} else {
    try {
        $result = getCustomerOrdersPaginated($pdo, $userId, $page, 10);
        $orders = $result['orders'];
        $totalOrders = $result['total'];
        $page = $result['page'];
        $totalPages = $result['total_pages'];
    } catch (PDOException $e) {
        error_log('[BagHub MyOrders Error] ' . $e->getMessage());
        $loadError = 'Unable to load your order history right now.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Orders — BagHub</title>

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
        <!-- Header Banner -->
        <section class="relative overflow-hidden bg-stone-950 text-white">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_rgba(180,83,9,0.28),_transparent_55%)]"></div>
            <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14">
                <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
                    <div>
                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-white/10 border border-white/15 text-[11px] font-semibold uppercase tracking-widest text-amber-300">
                            Account History
                        </span>
                        <h1 class="mt-3 text-2xl sm:text-4xl font-extrabold tracking-tight">
                            My Orders
                        </h1>
                        <p class="mt-2 text-sm text-stone-300">
                            Track your BagHub orders, inspect purchase details, or cancel eligible orders.
                        </p>
                    </div>
                    <div class="text-left sm:text-right">
                        <span class="block text-xs font-semibold uppercase tracking-widest text-stone-400">Total Orders</span>
                        <span class="mt-1 block text-2xl font-extrabold text-white">
                            <?php echo e((string) $totalOrders); ?>
                        </span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Orders List -->
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
            <?php if ($flash !== null): ?>
                <?php $isSuccess = ($flash['type'] ?? '') === 'success'; ?>
                <div class="mb-6 px-5 py-4 rounded-2xl border text-sm font-semibold <?php echo $isSuccess ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'; ?>" role="status">
                    <?php echo e($flash['message'] ?? ''); ?>
                </div>
            <?php endif; ?>

            <?php if ($loadError !== null): ?>
                <div class="bg-white rounded-2xl border border-amber-200 p-8 text-center shadow-sm">
                    <h2 class="text-xl font-bold text-stone-900">Unable to Load Orders</h2>
                    <p class="mt-2 text-sm text-stone-600"><?php echo e($loadError); ?></p>
                </div>
            <?php elseif (empty($orders)): ?>
                <!-- Empty State -->
                <div class="bg-white rounded-3xl border border-stone-200 p-10 sm:p-16 text-center shadow-sm">
                    <div class="mx-auto w-16 h-16 rounded-2xl bg-stone-100 text-stone-500 flex items-center justify-center">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25Z" />
                        </svg>
                    </div>
                    <h2 class="mt-5 text-2xl font-extrabold text-stone-900">You have no orders yet</h2>
                    <p class="mt-2 text-sm text-stone-600 max-w-md mx-auto">
                        Once you place an order, you can track its progress and view purchase snapshots here.
                    </p>
                    <div class="mt-7">
                        <a href="<?php echo e(baseUrl('shop.php')); ?>"
                           class="inline-flex items-center justify-center px-7 py-3.5 rounded-xl bg-stone-900 text-white text-sm font-bold hover:bg-amber-700 transition-colors">
                            Start Shopping
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($orders as $order): ?>
                        <?php
                            $orderId = (int) $order['id'];
                            $orderStatus = (string) $order['status'];
                            $paymentStatus = (string) $order['payment_status'];
                            $paymentMethod = (string) $order['payment_method'];
                            $formattedDate = date('d M Y, h:i A', strtotime((string) $order['created_at']));
                            $detailsUrl = baseUrl('order_details.php?id=' . $orderId);
                        ?>
                        <article class="bg-white rounded-2xl border border-stone-200 p-5 sm:p-6 shadow-sm hover:border-stone-300 transition-colors">
                            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                                <div class="grid grid-cols-2 sm:grid-cols-4 lg:flex lg:items-center gap-4 lg:gap-8">
                                    <div>
                                        <span class="block text-[11px] font-bold uppercase tracking-wider text-stone-400">Order ID</span>
                                        <span class="mt-0.5 block text-base font-extrabold text-stone-900">
                                            #<?php echo e((string) $orderId); ?>
                                        </span>
                                    </div>

                                    <div>
                                        <span class="block text-[11px] font-bold uppercase tracking-wider text-stone-400">Date</span>
                                        <span class="mt-0.5 block text-xs sm:text-sm font-semibold text-stone-700">
                                            <?php echo e($formattedDate); ?>
                                        </span>
                                    </div>

                                    <div>
                                        <span class="block text-[11px] font-bold uppercase tracking-wider text-stone-400">Total (<?php echo e((string) (int) $order['total_items']); ?> items)</span>
                                        <span class="mt-0.5 block text-base font-extrabold text-stone-900">
                                            <?php echo e(formatPrice((float) $order['total'])); ?>
                                        </span>
                                    </div>

                                    <div>
                                        <span class="block text-[11px] font-bold uppercase tracking-wider text-stone-400">Payment</span>
                                        <span class="mt-0.5 block text-xs font-bold text-stone-700">
                                            <?php echo e($paymentMethod === 'COD' ? 'Cash on Delivery' : $paymentMethod); ?>
                                        </span>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center justify-between lg:justify-end gap-3 pt-3 lg:pt-0 border-t lg:border-t-0 border-stone-100">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full border text-xs font-bold <?php echo e(getOrderStatusBadgeClass($orderStatus)); ?>">
                                            <?php echo e($orderStatus); ?>
                                        </span>
                                        <span class="inline-flex items-center px-3 py-1 rounded-full border text-xs font-bold <?php echo e(getPaymentStatusBadgeClass($paymentStatus)); ?>">
                                            Pay: <?php echo e($paymentStatus); ?>
                                        </span>
                                    </div>

                                    <a href="<?php echo e($detailsUrl); ?>"
                                       class="inline-flex items-center justify-center px-4 py-2.5 rounded-xl bg-stone-900 text-white text-xs font-bold hover:bg-amber-700 transition-colors">
                                        View Details &rarr;
                                    </a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <nav class="mt-8 flex items-center justify-center gap-2" aria-label="Order History Pagination">
                        <?php if ($page > 1): ?>
                            <a href="<?php echo e(baseUrl('my_orders.php?page=' . ($page - 1))); ?>"
                               class="px-4 py-2 rounded-xl border border-stone-300 bg-white text-xs font-bold text-stone-700 hover:bg-stone-100">
                                &larr; Previous
                            </a>
                        <?php endif; ?>
                        <span class="px-4 py-2 text-xs font-bold text-stone-500">
                            Page <?php echo e((string) $page); ?> of <?php echo e((string) $totalPages); ?>
                        </span>
                        <?php if ($page < $totalPages): ?>
                            <a href="<?php echo e(baseUrl('my_orders.php?page=' . ($page + 1))); ?>"
                               class="px-4 py-2 rounded-xl border border-stone-300 bg-white text-xs font-bold text-stone-700 hover:bg-stone-100">
                                Next &rarr;
                            </a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
