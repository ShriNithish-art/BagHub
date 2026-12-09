<?php
/**
 * BagHub Admin — Store Dashboard
 *
 * Displays live store KPIs, order status breakdown, collected vs pending COD
 * amounts, recent orders, latest customers, low-stock products, and quick links.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/order_functions.php';
require_once __DIR__ . '/includes/admin_functions.php';

startSession();
requireAdmin('login.php');

$stats = null;
$loadError = null;

if (!($pdo instanceof PDO)) {
    http_response_code(503);
    $loadError = $dbConnectionError ?? 'Database connection is unavailable.';
} else {
    try {
        $stats = getAdminDashboardStats($pdo, 5);
    } catch (PDOException $e) {
        error_log('[BagHub Admin Dashboard Error] ' . $e->getMessage());
        $loadError = 'Unable to load dashboard statistics right now.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard — BagHub</title>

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
        <!-- Hero Header -->
        <section class="relative overflow-hidden bg-stone-950 text-white">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_rgba(180,83,9,0.28),_transparent_55%)]"></div>
            <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
                <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
                    <div>
                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 text-[11px] font-bold uppercase tracking-widest text-amber-300">
                            Store Overview
                        </span>
                        <h1 class="mt-3 text-2xl sm:text-4xl font-extrabold tracking-tight">
                            BagHub Admin Dashboard
                        </h1>
                        <p class="mt-2 text-sm text-stone-300">
                            Monitor store inventory, order fulfilment, COD cash collection, and customer registrations.
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2.5">
                        <a href="<?php echo e(baseUrl('admin/products.php')); ?>"
                           class="px-4 py-2.5 rounded-xl bg-white text-stone-900 text-xs font-bold hover:bg-amber-50 transition-colors">
                            + Manage Products
                        </a>
                        <a href="<?php echo e(baseUrl('admin/orders.php')); ?>"
                           class="px-4 py-2.5 rounded-xl bg-amber-700 text-white text-xs font-bold hover:bg-amber-600 transition-colors">
                            Manage Orders
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-8">
            <?php if ($loadError !== null || $stats === null): ?>
                <div class="bg-white rounded-2xl border border-amber-200 p-8 text-center shadow-sm">
                    <h2 class="text-xl font-bold text-stone-900">Unable to Load Dashboard</h2>
                    <p class="mt-2 text-sm text-stone-600"><?php echo e($loadError ?? 'Unknown error.'); ?></p>
                </div>
            <?php else: ?>
                <!-- Primary Store Metrics -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                    <a href="<?php echo e(baseUrl('admin/customers.php')); ?>" class="bg-white rounded-2xl border border-stone-200 p-6 shadow-sm hover:border-stone-300 transition-colors">
                        <span class="text-xs font-bold uppercase tracking-wider text-stone-400">Customers</span>
                        <span id="stat-total-customers" class="mt-2 block text-3xl font-extrabold text-stone-900">
                            <?php echo e((string) $stats['total_customers']); ?>
                        </span>
                        <span class="mt-1 block text-xs font-semibold text-amber-700">View registered customers &rarr;</span>
                    </a>

                    <a href="<?php echo e(baseUrl('admin/products.php')); ?>" class="bg-white rounded-2xl border border-stone-200 p-6 shadow-sm hover:border-stone-300 transition-colors">
                        <span class="text-xs font-bold uppercase tracking-wider text-stone-400">Products</span>
                        <span id="stat-total-products" class="mt-2 block text-3xl font-extrabold text-stone-900">
                            <?php echo e((string) $stats['total_products']); ?>
                        </span>
                        <span class="mt-1 block text-xs font-semibold text-amber-700">Manage catalogue &rarr;</span>
                    </a>

                    <a href="<?php echo e(baseUrl('admin/categories.php')); ?>" class="bg-white rounded-2xl border border-stone-200 p-6 shadow-sm hover:border-stone-300 transition-colors">
                        <span class="text-xs font-bold uppercase tracking-wider text-stone-400">Categories</span>
                        <span id="stat-total-categories" class="mt-2 block text-3xl font-extrabold text-stone-900">
                            <?php echo e((string) $stats['total_categories']); ?>
                        </span>
                        <span class="mt-1 block text-xs font-semibold text-amber-700">Organize collections &rarr;</span>
                    </a>

                    <a href="<?php echo e(baseUrl('admin/products.php')); ?>" class="bg-white rounded-2xl border <?php echo $stats['low_stock_count'] > 0 ? 'border-amber-300' : 'border-stone-200'; ?> p-6 shadow-sm hover:border-stone-300 transition-colors">
                        <span class="text-xs font-bold uppercase tracking-wider text-stone-400">Low Stock (&le; 5)</span>
                        <span id="stat-low-stock" class="mt-2 block text-3xl font-extrabold <?php echo $stats['low_stock_count'] > 0 ? 'text-amber-700' : 'text-stone-900'; ?>">
                            <?php echo e((string) $stats['low_stock_count']); ?>
                        </span>
                        <span class="mt-1 block text-xs font-semibold text-stone-500">Products needing restock</span>
                    </a>
                </div>

                <!-- Revenue & COD Payment Separation + Order Status Counts -->
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <!-- COD Payments Breakdown -->
                    <div class="lg:col-span-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-4">
                        <div class="bg-white rounded-2xl border border-emerald-200 p-6 shadow-sm">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold uppercase tracking-wider text-emerald-700">Collected COD Revenue</span>
                                <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-bold">Paid</span>
                            </div>
                            <span id="stat-collected-cod" class="mt-2 block text-3xl font-extrabold text-stone-900">
                                <?php echo e(formatPrice((float) $stats['collected_cod_amount'])); ?>
                            </span>
                            <p class="mt-1 text-xs font-medium text-stone-500">
                                From <?php echo e((string) $stats['collected_cod_count']); ?> collected non-cancelled COD order(s).
                            </p>
                        </div>

                        <div class="bg-white rounded-2xl border border-amber-200 p-6 shadow-sm">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold uppercase tracking-wider text-amber-800">Pending COD Collection</span>
                                <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold">Unpaid</span>
                            </div>
                            <span id="stat-pending-cod" class="mt-2 block text-3xl font-extrabold text-stone-900">
                                <?php echo e(formatPrice((float) $stats['pending_cod_amount'])); ?>
                            </span>
                            <p class="mt-1 text-xs font-medium text-stone-500">
                                Across <?php echo e((string) $stats['pending_cod_count']); ?> unpaid active COD order(s) — excluded from collected revenue.
                            </p>
                        </div>
                    </div>

                    <!-- Order Status Metrics -->
                    <div class="lg:col-span-7 bg-white rounded-2xl border border-stone-200 p-6 shadow-sm">
                        <div class="flex items-center justify-between pb-4 border-b border-stone-100">
                            <div>
                                <h2 class="text-base font-extrabold text-stone-900">Orders Overview</h2>
                                <p class="text-xs text-stone-500">Total orders placed: <strong id="stat-total-orders"><?php echo e((string) $stats['total_orders']); ?></strong></p>
                            </div>
                            <a href="<?php echo e(baseUrl('admin/orders.php')); ?>" class="text-xs font-bold text-amber-700 hover:underline">
                                View All &rarr;
                            </a>
                        </div>

                        <div class="mt-5 grid grid-cols-2 sm:grid-cols-3 gap-3.5">
                            <?php
                                $orderBoxes = [
                                    ['key' => 'Pending',    'id' => 'stat-orders-pending',    'label' => 'Pending Orders'],
                                    ['key' => 'Confirmed',  'id' => 'stat-orders-confirmed',  'label' => 'Confirmed Orders'],
                                    ['key' => 'Processing', 'id' => 'stat-orders-processing', 'label' => 'Processing Orders'],
                                    ['key' => 'Shipped',    'id' => 'stat-orders-shipped',    'label' => 'Shipped Orders'],
                                    ['key' => 'Delivered',  'id' => 'stat-orders-delivered',  'label' => 'Delivered Orders'],
                                    ['key' => 'Cancelled',  'id' => 'stat-orders-cancelled',  'label' => 'Cancelled Orders'],
                                ];
                            ?>
                            <?php foreach ($orderBoxes as $box): ?>
                                <?php $cnt = (int) ($stats['status_counts'][$box['key']] ?? 0); ?>
                                <a href="<?php echo e(baseUrl('admin/orders.php?status=' . urlencode($box['key']))); ?>"
                                   class="rounded-xl border border-stone-200 bg-stone-50/70 p-4 hover:bg-stone-100 transition-colors">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-[10px] font-bold <?php echo e(getOrderStatusBadgeClass($box['key'])); ?>">
                                        <?php echo e($box['key']); ?>
                                    </span>
                                    <span id="<?php echo e($box['id']); ?>" class="mt-2 block text-2xl font-extrabold text-stone-900">
                                        <?php echo e((string) $cnt); ?>
                                    </span>
                                    <span class="block text-[11px] font-medium text-stone-500"><?php echo e($box['label']); ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Recent Orders Table -->
                <div class="bg-white rounded-2xl border border-stone-200 overflow-hidden shadow-sm">
                    <div class="px-6 py-5 border-b border-stone-100 flex items-center justify-between">
                        <h2 class="text-base font-extrabold text-stone-900">Recent Orders</h2>
                        <a href="<?php echo e(baseUrl('admin/orders.php')); ?>" class="text-xs font-bold text-amber-700 hover:underline">
                            Manage Orders &rarr;
                        </a>
                    </div>

                    <?php if (empty($stats['recent_orders'])): ?>
                        <p class="p-6 text-sm text-stone-500">No orders have been placed yet.</p>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm">
                                <thead>
                                    <tr class="bg-stone-50 border-b border-stone-200 text-[11px] font-bold uppercase tracking-wider text-stone-500">
                                        <th class="py-3.5 px-6">Order</th>
                                        <th class="py-3.5 px-6">Customer</th>
                                        <th class="py-3.5 px-6">Date</th>
                                        <th class="py-3.5 px-6">Total</th>
                                        <th class="py-3.5 px-6">Status</th>
                                        <th class="py-3.5 px-6">Payment</th>
                                        <th class="py-3.5 px-6 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-stone-100">
                                    <?php foreach ($stats['recent_orders'] as $ord): ?>
                                        <tr class="hover:bg-stone-50/70">
                                            <td class="py-3.5 px-6 font-extrabold text-stone-900">#<?php echo e((string) (int) $ord['id']); ?></td>
                                            <td class="py-3.5 px-6">
                                                <span class="block font-bold text-stone-900"><?php echo e($ord['customer_name']); ?></span>
                                                <span class="block text-xs text-stone-500"><?php echo e($ord['customer_email']); ?></span>
                                            </td>
                                            <td class="py-3.5 px-6 text-xs text-stone-600"><?php echo e(date('d M Y, h:i A', strtotime((string) $ord['created_at']))); ?></td>
                                            <td class="py-3.5 px-6 font-extrabold text-stone-900"><?php echo e(formatPrice((float) $ord['total'])); ?></td>
                                            <td class="py-3.5 px-6">
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-xs font-bold <?php echo e(getOrderStatusBadgeClass((string) $ord['status'])); ?>">
                                                    <?php echo e($ord['status']); ?>
                                                </span>
                                            </td>
                                            <td class="py-3.5 px-6">
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-xs font-bold <?php echo e(getPaymentStatusBadgeClass((string) $ord['payment_status'])); ?>">
                                                    <?php echo e($ord['payment_method']); ?>: <?php echo e($ord['payment_status']); ?>
                                                </span>
                                            </td>
                                            <td class="py-3.5 px-6 text-right">
                                                <a href="<?php echo e(baseUrl('admin/order_details.php?id=' . (int) $ord['id'])); ?>" class="text-xs font-bold text-amber-700 hover:underline">
                                                    Inspect &rarr;
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Latest Customers & Low-Stock Products -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Latest Customer Registrations -->
                    <div class="bg-white rounded-2xl border border-stone-200 overflow-hidden shadow-sm">
                        <div class="px-6 py-5 border-b border-stone-100 flex items-center justify-between">
                            <h2 class="text-base font-extrabold text-stone-900">Latest Customer Registrations</h2>
                            <a href="<?php echo e(baseUrl('admin/customers.php')); ?>" class="text-xs font-bold text-amber-700 hover:underline">
                                View All &rarr;
                            </a>
                        </div>
                        <?php if (empty($stats['recent_customers'])): ?>
                            <p class="p-6 text-sm text-stone-500">No customers registered yet.</p>
                        <?php else: ?>
                            <div class="divide-y divide-stone-100">
                                <?php foreach ($stats['recent_customers'] as $cust): ?>
                                    <div class="px-6 py-4 flex items-center justify-between gap-4">
                                        <div class="min-w-0">
                                            <p class="text-sm font-bold text-stone-900 truncate"><?php echo e($cust['name']); ?></p>
                                            <p class="text-xs text-stone-500 truncate"><?php echo e($cust['email']); ?></p>
                                        </div>
                                        <span class="text-xs font-medium text-stone-400 shrink-0">
                                            <?php echo e(date('d M Y', strtotime((string) $cust['created_at']))); ?>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Low-Stock Products -->
                    <div class="bg-white rounded-2xl border border-stone-200 overflow-hidden shadow-sm">
                        <div class="px-6 py-5 border-b border-stone-100 flex items-center justify-between">
                            <h2 class="text-base font-extrabold text-stone-900">Low-Stock Products (&le; 5)</h2>
                            <a href="<?php echo e(baseUrl('admin/products.php')); ?>" class="text-xs font-bold text-amber-700 hover:underline">
                                Manage Stock &rarr;
                            </a>
                        </div>
                        <?php if (empty($stats['low_stock_products'])): ?>
                            <p class="p-6 text-sm text-emerald-700 font-semibold">All products have healthy inventory levels (&gt; 5 units).</p>
                        <?php else: ?>
                            <div class="divide-y divide-stone-100">
                                <?php foreach ($stats['low_stock_products'] as $lp): ?>
                                    <div class="px-6 py-4 flex items-center justify-between gap-4">
                                        <div class="min-w-0">
                                            <p class="text-sm font-bold text-stone-900 truncate"><?php echo e($lp['name']); ?></p>
                                            <p class="text-xs text-stone-500"><?php echo e($lp['category_name']); ?></p>
                                        </div>
                                        <div class="flex items-center gap-3 shrink-0">
                                            <span class="px-2.5 py-1 rounded-full text-xs font-bold <?php echo (int) $lp['stock'] === 0 ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800'; ?>">
                                                <?php echo (int) $lp['stock'] === 0 ? 'Out of Stock' : e((string) (int) $lp['stock']) . ' left'; ?>
                                            </span>
                                            <a href="<?php echo e(baseUrl('admin/products.php?edit=' . (int) $lp['id'])); ?>" class="text-xs font-bold text-stone-700 hover:text-amber-700">
                                                Edit
                                            </a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
