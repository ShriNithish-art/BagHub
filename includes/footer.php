<?php
/**
 * BagHub Customer Footer
 *
 * Reusable footer component for customer-facing pages.
 */
?>
<footer class="bg-stone-950 text-stone-300 border-t border-stone-800 mt-auto">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 lg:py-16">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-10">
            <!-- Brand Summary -->
            <div class="space-y-4">
                <a href="<?php echo e(baseUrl('index.php')); ?>" class="inline-flex items-center gap-2.5">
                    <span class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-amber-700 text-white font-bold text-base">
                        B
                    </span>
                    <span class="text-lg font-extrabold tracking-tight text-white">BagHub</span>
                </a>
                <p class="text-sm leading-relaxed text-stone-400">
                    Curated backpacks, handbags, laptop bags, travel bags, and everyday wallets crafted for modern utility and timeless style.
                </p>
            </div>

            <!-- Categories -->
            <div>
                <h3 class="text-xs font-bold uppercase tracking-widest text-white mb-4">Collections</h3>
                <?php
                    $footerCategories = [];
                    if (isset($pdo) && $pdo instanceof PDO) {
                        try {
                            $footerCatStmt = $pdo->query('SELECT id, name FROM categories ORDER BY id ASC LIMIT 5');
                            $footerCategories = $footerCatStmt ? $footerCatStmt->fetchAll() : [];
                        } catch (Throwable $e) {
                            $footerCategories = [];
                        }
                    }
                ?>
                <ul class="space-y-2.5 text-sm text-stone-400">
                    <?php if (!empty($footerCategories)): ?>
                        <?php foreach ($footerCategories as $fCat): ?>
                            <li>
                                <a href="<?php echo e(baseUrl('shop.php?category=' . (int) $fCat['id'])); ?>" class="hover:text-white transition-colors">
                                    <?php echo e($fCat['name']); ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li><a href="<?php echo e(baseUrl('shop.php?search=Backpack')); ?>" class="hover:text-white transition-colors">Backpacks</a></li>
                        <li><a href="<?php echo e(baseUrl('shop.php?search=Handbag')); ?>" class="hover:text-white transition-colors">Handbags</a></li>
                        <li><a href="<?php echo e(baseUrl('shop.php?search=Laptop')); ?>" class="hover:text-white transition-colors">Laptop Bags</a></li>
                        <li><a href="<?php echo e(baseUrl('shop.php?search=Travel')); ?>" class="hover:text-white transition-colors">Travel Bags</a></li>
                        <li><a href="<?php echo e(baseUrl('shop.php?search=Wallet')); ?>" class="hover:text-white transition-colors">Wallets</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <!-- Quick Links -->
            <div>
                <h3 class="text-xs font-bold uppercase tracking-widest text-white mb-4">Navigation</h3>
                <ul class="space-y-2.5 text-sm text-stone-400">
                    <li><a href="<?php echo e(baseUrl('index.php')); ?>" class="hover:text-white transition-colors">Home</a></li>
                    <li><a href="<?php echo e(baseUrl('shop.php')); ?>" class="hover:text-white transition-colors">Shop All</a></li>
                    <li><a href="<?php echo e(baseUrl('index.php#categories-overview')); ?>" class="hover:text-white transition-colors">Browse Categories</a></li>
                    <li><a href="<?php echo e(baseUrl('index.php#foundation-status')); ?>" class="hover:text-white transition-colors">Store Status</a></li>
                </ul>
            </div>

            <!-- Support -->
            <div>
                <h3 class="text-xs font-bold uppercase tracking-widest text-white mb-4">Customer Care</h3>
                <ul class="space-y-2.5 text-sm text-stone-400">
                    <li>support@baghub.local</li>
                    <li>Mon – Sat, 9:00 AM – 6:00 PM</li>
                    <li class="text-xs text-stone-500 pt-1">Plain PHP + MySQL PDO Foundation</li>
                </ul>
            </div>
        </div>

        <div class="mt-12 pt-8 border-t border-stone-800/80 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-stone-500">
            <p>&copy; <?php echo e((string) date('Y')); ?> BagHub. All rights reserved.</p>
            <p>Built with Plain PHP, PDO MySQL, Tailwind CSS &amp; Montserrat.</p>
        </div>
    </div>
</footer>

<script>
    (function () {
        var toggleBtn = document.getElementById('mobile-menu-toggle');
        var mobileMenu = document.getElementById('mobile-nav-menu');
        if (!toggleBtn || !mobileMenu) return;

        toggleBtn.addEventListener('click', function () {
            var isHidden = mobileMenu.classList.toggle('hidden');
            toggleBtn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
        });
    })();
</script>
