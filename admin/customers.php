<?php
/**
 * BagHub Admin — Customer Management
 *
 * Displays registered customers with search by name or email, registration date,
 * and order count. Never exposes password hashes or allows self-role changes.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/includes/admin_functions.php';

startSession();
requireAdmin('login.php');

$searchQuery = trim((string) ($_GET['search'] ?? ''));
if (strlen($searchQuery) > 100) {
    $searchQuery = substr($searchQuery, 0, 100);
}

$rawPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = ($rawPage !== false && $rawPage !== null && $rawPage > 0) ? $rawPage : 1;

$customers = [];
$totalCustomers = 0;
$totalPages = 1;
$loadError = null;

if (!($pdo instanceof PDO)) {
    http_response_code(503);
    $loadError = $dbConnectionError ?? 'Database connection is unavailable.';
} else {
    try {
        $res = getAdminCustomersPaginated($pdo, $searchQuery, $page, 15);
        $customers = $res['customers'];
        $totalCustomers = $res['total'];
        $page = $res['page'];
        $totalPages = $res['total_pages'];
    } catch (PDOException $e) {
        error_log('[BagHub Admin Customers Error] ' . $e->getMessage());
        $loadError = 'Unable to load customers right now.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Customers — BagHub Admin</title>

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
        <section class="relative overflow-hidden bg-stone-950 text-white">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_rgba(180,83,9,0.28),_transparent_55%)]"></div>
            <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
                <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
                    <div>
                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 text-[11px] font-bold uppercase tracking-widest text-amber-300">
                            Customer Directory
                        </span>
                        <h1 class="mt-3 text-2xl sm:text-4xl font-extrabold tracking-tight">Registered Customers</h1>
                        <p class="mt-2 text-sm text-stone-300">
                            Search customer accounts and review registration dates and order activity.
                        </p>
                    </div>
                    <div class="text-left sm:text-right">
                        <span class="block text-xs font-semibold uppercase tracking-widest text-stone-400">Matching Customers</span>
                        <span class="mt-1 block text-2xl font-extrabold text-white"><?php echo e((string) $totalCustomers); ?></span>
                    </div>
                </div>
            </div>
        </section>

        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-6">
            <!-- Search Bar -->
            <div class="bg-white rounded-2xl border border-stone-200 p-4 sm:p-5 shadow-sm">
                <form method="GET" action="<?php echo e(baseUrl('admin/customers.php')); ?>" class="flex flex-col sm:flex-row gap-3">
                    <div class="flex-1">
                        <label for="cust-search" class="sr-only">Search customers</label>
                        <input type="text" id="cust-search" name="search" value="<?php echo e($searchQuery); ?>"
                               placeholder="Search customers by name or email..."
                               class="w-full px-4 py-2.5 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white">
                    </div>
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-stone-900 text-white text-xs font-bold uppercase tracking-wider hover:bg-amber-700 transition-colors cursor-pointer">
                        Search
                    </button>
                    <?php if ($searchQuery !== ''): ?>
                        <a href="<?php echo e(baseUrl('admin/customers.php')); ?>" class="px-4 py-2.5 rounded-xl border border-stone-300 text-xs font-bold text-stone-700 inline-flex items-center justify-center hover:bg-stone-100">
                            Reset
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <?php if ($loadError !== null): ?>
                <div class="bg-white rounded-2xl border border-amber-200 p-8 text-center shadow-sm">
                    <h2 class="text-xl font-bold text-stone-900">Unable to Load Customers</h2>
                    <p class="mt-2 text-sm text-stone-600"><?php echo e($loadError); ?></p>
                </div>
            <?php elseif (empty($customers)): ?>
                <div class="bg-white rounded-3xl border border-stone-200 p-10 text-center shadow-sm">
                    <h2 class="text-xl font-extrabold text-stone-900">No customers found</h2>
                    <p class="mt-2 text-sm text-stone-500">
                        <?php echo $searchQuery !== '' ? 'No registered customers match your search query.' : 'No customers have registered yet.'; ?>
                    </p>
                </div>
            <?php else: ?>
                <div class="bg-white rounded-3xl border border-stone-200 overflow-hidden shadow-sm">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="bg-stone-50 border-b border-stone-200 text-[11px] font-bold uppercase tracking-wider text-stone-500">
                                    <th class="py-4 px-6">Customer ID</th>
                                    <th class="py-4 px-6">Name</th>
                                    <th class="py-4 px-6">Email</th>
                                    <th class="py-4 px-6">Registered</th>
                                    <th class="py-4 px-6">Orders</th>
                                    <th class="py-4 px-6 text-right">Order Volume</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-stone-100">
                                <?php foreach ($customers as $cust): ?>
                                    <tr class="hover:bg-stone-50/70">
                                        <td class="py-4 px-6 font-bold text-stone-500">#<?php echo e((string) (int) $cust['id']); ?></td>
                                        <td class="py-4 px-6 font-bold text-stone-900"><?php echo e($cust['name']); ?></td>
                                        <td class="py-4 px-6 text-stone-600"><?php echo e($cust['email']); ?></td>
                                        <td class="py-4 px-6 text-xs font-medium text-stone-500">
                                            <?php echo e(date('d M Y, h:i A', strtotime((string) $cust['created_at']))); ?>
                                        </td>
                                        <td class="py-4 px-6">
                                            <span class="inline-flex items-center px-3 py-1 rounded-full bg-stone-100 text-xs font-bold text-stone-800">
                                                <?php echo e((string) (int) $cust['order_count']); ?>
                                            </span>
                                        </td>
                                        <td class="py-4 px-6 text-right font-extrabold text-stone-900">
                                            <?php echo e(formatPrice((float) $cust['total_spent'])); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <?php if ($totalPages > 1): ?>
                    <?php $cBase = baseUrl('admin/customers.php') . ($searchQuery !== '' ? '?search=' . urlencode($searchQuery) . '&' : '?'); ?>
                    <nav class="flex items-center justify-center gap-2" aria-label="Customers Pagination">
                        <?php if ($page > 1): ?>
                            <a href="<?php echo e($cBase . 'page=' . ($page - 1)); ?>" class="px-4 py-2 rounded-xl border border-stone-300 bg-white text-xs font-bold text-stone-700">&larr; Previous</a>
                        <?php endif; ?>
                        <span class="px-4 py-2 text-xs font-bold text-stone-500">Page <?php echo e((string) $page); ?> of <?php echo e((string) $totalPages); ?></span>
                        <?php if ($page < $totalPages): ?>
                            <a href="<?php echo e($cBase . 'page=' . ($page + 1)); ?>" class="px-4 py-2 rounded-xl border border-stone-300 bg-white text-xs font-bold text-stone-700">Next &rarr;</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
