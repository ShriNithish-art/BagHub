<?php
/**
 * BagHub Admin — Manage Orders
 *
 * Admin-only order management listing with search by order ID, customer name,
 * or email, and filtering by order status.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/order_functions.php';

startSession();
requireAdmin('login.php');

$searchQuery = trim((string) ($_GET['search'] ?? ''));
if (strlen($searchQuery) > 100) {
    $searchQuery = substr($searchQuery, 0, 100);
}

$allStatuses = getOrderStatuses();
$selectedStatus = trim((string) ($_GET['status'] ?? ''));
if ($selectedStatus !== '' && !in_array($selectedStatus, $allStatuses, true)) {
    $selectedStatus = '';
}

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
        $res = getAdminOrdersPaginated($pdo, $searchQuery, $selectedStatus, $page, 15);
        $orders = $res['orders'];
        $totalOrders = $res['total'];
        $page = $res['page'];
        $totalPages = $res['total_pages'];
    } catch (PDOException $e) {
        error_log('[BagHub Admin Orders Error] ' . $e->getMessage());
        $loadError = 'Unable to load orders right now.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Orders — BagHub Admin</title>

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
        <!-- Admin Header Banner -->
        <section class="relative overflow-hidden bg-stone-950 text-white">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_rgba(180,83,9,0.28),_transparent_55%)]"></div>
            <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14">
                <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
                    <div>
                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 text-[11px] font-bold uppercase tracking-widest text-amber-300">
                            Admin Order Management
                        </span>
                        <h1 class="mt-3 text-2xl sm:text-4xl font-extrabold tracking-tight">
                            Manage Orders
                        </h1>
                        <p class="mt-2 text-sm text-stone-300">
                            Search customer orders, filter by fulfilment status, and update order or COD payment records.
                        </p>
                    </div>
                    <div class="text-left sm:text-right">
                        <span class="block text-xs font-semibold uppercase tracking-widest text-stone-400">Matching Orders</span>
                        <span class="mt-1 block text-2xl font-extrabold text-white"><?php echo e((string) $totalOrders); ?></span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Search & Filter Toolbar -->
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 -mt-6 relative z-10">
            <div class="bg-white rounded-2xl border border-stone-200 p-4 sm:p-6 shadow-sm">
                <form method="GET" action="<?php echo e(baseUrl('admin/orders.php')); ?>" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
                    <div class="md:col-span-6">
                        <label for="admin-order-search" class="sr-only">Search orders</label>
                        <input type="text"
                               id="admin-order-search"
                               name="search"
                               value="<?php echo e($searchQuery); ?>"
                               placeholder="Search by Order ID, customer name, or email..."
                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white">
                    </div>

                    <div class="md:col-span-4">
                        <label for="admin-order-status" class="sr-only">Filter by status</label>
                        <select id="admin-order-status"
                                name="status"
                                onchange="this.form.submit()"
                                class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-semibold text-stone-800 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white cursor-pointer">
                            <option value="">All Order Statuses</option>
                            <?php foreach ($allStatuses as $st): ?>
                                <option value="<?php echo e($st); ?>" <?php echo $selectedStatus === $st ? 'selected' : ''; ?>>
                                    Status: <?php echo e($st); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="md:col-span-2 flex gap-2">
                        <button type="submit"
                                class="w-full py-3 px-5 rounded-xl bg-stone-900 text-white text-sm font-bold hover:bg-amber-700 transition-colors cursor-pointer">
                            Filter
                        </button>
                    </div>
                </form>

                <?php if ($searchQuery !== '' || $selectedStatus !== ''): ?>
                    <div class="mt-3 pt-3 border-t border-stone-100 flex items-center justify-between text-xs">
                        <span class="font-medium text-stone-500">
                            Showing filtered results
                        </span>
                        <a href="<?php echo e(baseUrl('admin/orders.php')); ?>" class="font-bold text-amber-700 hover:underline">
                            Reset Filters
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- Orders Table / Mobile Cards -->
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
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
                <div class="bg-white rounded-3xl border border-stone-200 p-10 sm:p-14 text-center shadow-sm">
                    <h2 class="text-xl font-extrabold text-stone-900">No orders found</h2>
                    <p class="mt-2 text-sm text-stone-500">
                        No orders match your current search or status filter.
                    </p>
                </div>
            <?php else: ?>
                <!-- Desktop Table -->
                <div class="hidden lg:block bg-white rounded-3xl border border-stone-200 overflow-hidden shadow-sm">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-stone-50 border-b border-stone-200 text-[11px] font-bold uppercase tracking-wider text-stone-500">
                                <th class="py-4 px-6">Order ID</th>
                                <th class="py-4 px-6">Customer</th>
                                <th class="py-4 px-6">Date</th>
                                <th class="py-4 px-6">Total</th>
                                <th class="py-4 px-6">Order Status</th>
                                <th class="py-4 px-6">Payment</th>
                                <th class="py-4 px-6 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100 text-sm">
                            <?php foreach ($orders as $ord): ?>
                                <?php
                                    $oid = (int) $ord['id'];
                                    $oStatus = (string) $ord['status'];
                                    $pStatus = (string) $ord['payment_status'];
                                    $pMethod = (string) $ord['payment_method'];
                                    $oDate = date('d M Y, h:i A', strtotime((string) $ord['created_at']));
                                ?>
                                <tr class="hover:bg-stone-50/70 transition-colors">
                                    <td class="py-4 px-6 font-extrabold text-stone-900">#<?php echo e((string) $oid); ?></td>
                                    <td class="py-4 px-6">
                                        <span class="block font-bold text-stone-900"><?php echo e($ord['account_name']); ?></span>
                                        <span class="block text-xs text-stone-500"><?php echo e($ord['account_email']); ?></span>
                                    </td>
                                    <td class="py-4 px-6 text-xs font-medium text-stone-600"><?php echo e($oDate); ?></td>
                                    <td class="py-4 px-6 font-extrabold text-stone-900">
                                        <?php echo e(formatPrice((float) $ord['total'])); ?>
                                        <span class="block text-[11px] font-medium text-stone-400"><?php echo e((string) (int) $ord['total_items']); ?> items</span>
                                    </td>
                                    <td class="py-4 px-6">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full border text-xs font-bold <?php echo e(getOrderStatusBadgeClass($oStatus)); ?>">
                                            <?php echo e($oStatus); ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-6">
                                        <span class="block text-xs font-bold text-stone-700"><?php echo e($pMethod); ?></span>
                                        <span class="mt-1 inline-flex items-center px-2.5 py-0.5 rounded-full border text-[11px] font-bold <?php echo e(getPaymentStatusBadgeClass($pStatus)); ?>">
                                            <?php echo e($pStatus); ?>
                                        </span>
                                    </td>
                                    <td class="py-4 px-6 text-right">
                                        <a href="<?php echo e(baseUrl('admin/order_details.php?id=' . $oid)); ?>"
                                           class="inline-flex items-center px-4 py-2 rounded-xl bg-stone-900 text-white text-xs font-bold hover:bg-amber-700 transition-colors">
                                            Manage &rarr;
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile / Tablet Cards -->
                <div class="lg:hidden space-y-4">
                    <?php foreach ($orders as $ord): ?>
                        <?php
                            $oid = (int) $ord['id'];
                            $oStatus = (string) $ord['status'];
                            $pStatus = (string) $ord['payment_status'];
                            $pMethod = (string) $ord['payment_method'];
                            $oDate = date('d M Y, h:i A', strtotime((string) $ord['created_at']));
                        ?>
                        <article class="bg-white rounded-2xl border border-stone-200 p-5 shadow-sm space-y-3">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <span class="text-base font-extrabold text-stone-900">Order #<?php echo e((string) $oid); ?></span>
                                    <p class="text-xs font-bold text-stone-700 mt-0.5"><?php echo e($ord['account_name']); ?></p>
                                    <p class="text-xs text-stone-500"><?php echo e($ord['account_email']); ?></p>
                                </div>
                                <span class="text-base font-extrabold text-stone-900"><?php echo e(formatPrice((float) $ord['total'])); ?></span>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center px-3 py-1 rounded-full border text-xs font-bold <?php echo e(getOrderStatusBadgeClass($oStatus)); ?>">
                                    <?php echo e($oStatus); ?>
                                </span>
                                <span class="inline-flex items-center px-3 py-1 rounded-full border text-xs font-bold <?php echo e(getPaymentStatusBadgeClass($pStatus)); ?>">
                                    <?php echo e($pMethod); ?>: <?php echo e($pStatus); ?>
                                </span>
                            </div>

                            <div class="pt-3 border-t border-stone-100 flex items-center justify-between">
                                <span class="text-xs text-stone-500"><?php echo e($oDate); ?></span>
                                <a href="<?php echo e(baseUrl('admin/order_details.php?id=' . $oid)); ?>"
                                   class="inline-flex items-center px-4 py-2 rounded-xl bg-stone-900 text-white text-xs font-bold hover:bg-amber-700 transition-colors">
                                    Manage &rarr;
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                    <?php
                        $queryPrefix = http_build_query(array_filter([
                            'search' => $searchQuery !== '' ? $searchQuery : null,
                            'status' => $selectedStatus !== '' ? $selectedStatus : null,
                        ]));
                        $basePageUrl = baseUrl('admin/orders.php') . ($queryPrefix !== '' ? '?' . $queryPrefix . '&' : '?');
                    ?>
                    <nav class="mt-8 flex items-center justify-center gap-2" aria-label="Admin Orders Pagination">
                        <?php if ($page > 1): ?>
                            <a href="<?php echo e($basePageUrl . 'page=' . ($page - 1)); ?>"
                               class="px-4 py-2 rounded-xl border border-stone-300 bg-white text-xs font-bold text-stone-700 hover:bg-stone-100">
                                &larr; Previous
                            </a>
                        <?php endif; ?>
                        <span class="px-4 py-2 text-xs font-bold text-stone-500">
                            Page <?php echo e((string) $page); ?> of <?php echo e((string) $totalPages); ?>
                        </span>
                        <?php if ($page < $totalPages): ?>
                            <a href="<?php echo e($basePageUrl . 'page=' . ($page + 1)); ?>"
                               class="px-4 py-2 rounded-xl border border-stone-300 bg-white text-xs font-bold text-stone-700 hover:bg-stone-100">
                                Next &rarr;
                            </a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
