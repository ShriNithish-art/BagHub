<?php
/**
 * BagHub Admin Navigation Sub-Bar / Sidebar
 *
 * Consistent, responsive admin navigation shared across all admin pages.
 */

$adminCurrentFile = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$adminNavItems = [
    ['file' => 'index.php',      'label' => 'Dashboard',  'href' => 'admin/index.php'],
    ['file' => 'products.php',   'label' => 'Products',   'href' => 'admin/products.php'],
    ['file' => 'categories.php', 'label' => 'Categories', 'href' => 'admin/categories.php'],
    ['file' => 'orders.php',     'label' => 'Orders',     'href' => 'admin/orders.php', 'also' => ['order_details.php']],
    ['file' => 'customers.php',  'label' => 'Customers',  'href' => 'admin/customers.php'],
];
?>
<div class="bg-stone-900 border-b border-stone-800 text-stone-300">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-center justify-between gap-3 py-3">
            <nav class="flex flex-wrap items-center gap-1.5 sm:gap-2" aria-label="Admin Navigation">
                <?php foreach ($adminNavItems as $nav): ?>
                    <?php
                        $matches = ($adminCurrentFile === $nav['file'])
                            || (isset($nav['also']) && in_array($adminCurrentFile, $nav['also'], true));
                    ?>
                    <a href="<?php echo e(baseUrl($nav['href'])); ?>"
                       class="px-3.5 py-2 rounded-xl text-xs font-bold tracking-wide transition-colors <?php echo $matches
                           ? 'bg-amber-700 text-white shadow-sm'
                           : 'text-stone-300 hover:bg-stone-800 hover:text-white'; ?>">
                        <?php echo e($nav['label']); ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <a href="<?php echo e(baseUrl('shop.php')); ?>"
               class="text-xs font-semibold text-stone-400 hover:text-white transition-colors">
                View Storefront &rarr;
            </a>
        </div>
    </div>
</div>
