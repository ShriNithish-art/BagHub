<?php
/**
 * BagHub Customer Navigation Bar
 *
 * Reusable responsive header for customer-facing pages.
 */

$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$user = currentUser();
$cartCount = getCartCount();
?>
<header class="sticky top-0 z-50 bg-white/95 backdrop-blur border-b border-stone-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16 lg:h-20">
            <!-- Brand -->
            <a href="<?php echo e(baseUrl('index.php')); ?>" class="flex items-center gap-2.5 group">
                <span class="inline-flex items-center justify-center w-10 h-10 rounded-xl bg-stone-900 text-white font-bold text-lg tracking-tight group-hover:bg-amber-700 transition-colors">
                    B
                </span>
                <div class="leading-tight">
                    <span class="block text-xl font-extrabold tracking-tight text-stone-900">BagHub</span>
                    <span class="block text-[10px] font-medium uppercase tracking-[0.2em] text-stone-500">Carry Refined</span>
                </div>
            </a>

            <!-- Desktop Navigation -->
            <nav class="hidden md:flex items-center gap-8 text-sm font-semibold text-stone-600" aria-label="Primary Navigation">
                <a href="<?php echo e(baseUrl('index.php')); ?>"
                   class="<?php echo $currentPage === 'index.php' ? 'text-stone-900' : 'hover:text-stone-900'; ?> transition-colors">
                    Home
                </a>
                <a href="<?php echo e(baseUrl('shop.php')); ?>"
                   class="<?php echo $currentPage === 'shop.php' ? 'text-stone-900' : 'hover:text-stone-900'; ?> transition-colors">
                    Shop
                </a>
                <a href="<?php echo e(baseUrl('index.php#categories-overview')); ?>" class="hover:text-stone-900 transition-colors">Categories</a>
                <?php if ($user !== null): ?>
                    <a href="<?php echo e(baseUrl('my_orders.php')); ?>"
                       class="<?php echo ($currentPage === 'my_orders.php' || $currentPage === 'order_details.php') ? 'text-stone-900' : 'hover:text-stone-900'; ?> transition-colors">
                        My Orders
                    </a>
                <?php else: ?>
                    <a href="<?php echo e(baseUrl('shop.php?sort=newest')); ?>" class="hover:text-stone-900 transition-colors">Featured</a>
                <?php endif; ?>
            </nav>

            <!-- Action Icons & Mobile Menu Button -->
            <div class="flex items-center gap-3 sm:gap-4">
                <a href="<?php echo e(baseUrl($user !== null ? 'cart.php' : 'login.php')); ?>"
                   title="Shopping Cart"
                   aria-label="Shopping Cart"
                   class="relative inline-flex items-center justify-center w-10 h-10 rounded-full <?php echo $currentPage === 'cart.php' ? 'text-stone-900 bg-stone-100' : 'text-stone-600 hover:text-stone-900 hover:bg-stone-100'; ?> transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                    </svg>
                    <?php if ($user !== null): ?>
                        <span id="navbar-cart-count" class="absolute -top-0.5 -right-0.5 inline-flex items-center justify-center min-w-[18px] h-[18px] px-1 text-[10px] font-bold rounded-full bg-amber-700 text-white">
                            <?php echo e((string) $cartCount); ?>
                        </span>
                    <?php endif; ?>
                </a>

                <?php if ($user !== null): ?>
                    <?php if (isAdmin()): ?>
                        <a href="<?php echo e(baseUrl('admin/index.php')); ?>"
                           title="Admin Dashboard"
                           class="hidden sm:inline-flex items-center px-3.5 py-2 rounded-full bg-amber-50 border border-amber-200 text-xs font-bold text-amber-800 hover:bg-amber-100 transition-colors">
                            Admin Dashboard
                        </a>
                        <a href="<?php echo e(baseUrl('admin/orders.php')); ?>"
                           class="hidden sm:inline-flex items-center px-3.5 py-2 rounded-full border border-amber-200 bg-white text-xs font-bold text-amber-800 hover:bg-amber-50 transition-colors">
                            Manage Orders
                        </a>
                    <?php endif; ?>
                    <span class="hidden sm:inline-flex items-center gap-2 px-3.5 py-2 rounded-full bg-stone-100 text-xs font-semibold text-stone-800">
                        <?php echo e($user['name'] ?? 'Account'); ?>
                    </span>
                    <a href="<?php echo e(baseUrl('logout.php')); ?>"
                       class="hidden sm:inline-flex items-center px-4 py-2 rounded-full border border-stone-300 bg-white text-stone-800 text-xs font-semibold tracking-wide hover:bg-stone-100 transition-colors">
                        Logout
                    </a>
                <?php else: ?>
                    <a href="<?php echo e(baseUrl('login.php')); ?>"
                       class="hidden sm:inline-flex items-center px-4 py-2 rounded-full border border-stone-300 bg-white text-stone-800 text-xs font-semibold tracking-wide hover:bg-stone-100 transition-colors">
                        Login
                    </a>
                    <a href="<?php echo e(baseUrl('register.php')); ?>"
                       class="hidden sm:inline-flex items-center px-4 py-2 rounded-full bg-stone-900 text-white text-xs font-semibold tracking-wide hover:bg-amber-700 transition-colors">
                        Register
                    </a>
                <?php endif; ?>

                <button type="button"
                        id="mobile-menu-toggle"
                        aria-expanded="false"
                        aria-controls="mobile-nav-menu"
                        aria-label="Toggle navigation menu"
                        class="md:hidden inline-flex items-center justify-center w-10 h-10 rounded-lg text-stone-700 hover:bg-stone-100 transition-colors">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <!-- Mobile Navigation Drawer -->
    <div id="mobile-nav-menu" class="hidden md:hidden border-t border-stone-200 bg-white">
        <div class="px-4 py-4 space-y-2 text-sm font-semibold text-stone-700">
            <a href="<?php echo e(baseUrl('index.php')); ?>"
               class="block px-3 py-2 rounded-lg <?php echo $currentPage === 'index.php' ? 'bg-stone-100 text-stone-900' : 'hover:bg-stone-50'; ?>">
                Home
            </a>
            <a href="<?php echo e(baseUrl('shop.php')); ?>"
               class="block px-3 py-2 rounded-lg <?php echo $currentPage === 'shop.php' ? 'bg-stone-100 text-stone-900' : 'hover:bg-stone-50'; ?>">
                Shop
            </a>
            <a href="<?php echo e(baseUrl('index.php#categories-overview')); ?>" class="block px-3 py-2 rounded-lg hover:bg-stone-50">Categories</a>
            <a href="<?php echo e(baseUrl('shop.php?sort=newest')); ?>" class="block px-3 py-2 rounded-lg hover:bg-stone-50">Featured</a>
            <div class="pt-2 mt-2 border-t border-stone-100 space-y-2">
                <?php if ($user !== null): ?>
                    <div class="px-3 py-2 text-xs font-bold uppercase tracking-wider text-stone-400">
                        Signed in as <?php echo e($user['name'] ?? 'Account'); ?>
                    </div>
                    <a href="<?php echo e(baseUrl('my_orders.php')); ?>"
                       class="block px-3 py-2 rounded-lg <?php echo ($currentPage === 'my_orders.php' || $currentPage === 'order_details.php') ? 'bg-stone-100 text-stone-900' : 'hover:bg-stone-50'; ?>">
                        My Orders
                    </a>
                    <a href="<?php echo e(baseUrl('cart.php')); ?>"
                       class="block px-3 py-2 rounded-lg <?php echo $currentPage === 'cart.php' ? 'bg-stone-100 text-stone-900' : 'hover:bg-stone-50'; ?>">
                        Shopping Cart (<?php echo e((string) $cartCount); ?>)
                    </a>
                    <?php if (isAdmin()): ?>
                        <a href="<?php echo e(baseUrl('admin/index.php')); ?>"
                           class="block px-3 py-2 rounded-lg bg-amber-50 text-amber-800 font-bold">
                            Admin Dashboard
                        </a>
                        <a href="<?php echo e(baseUrl('admin/orders.php')); ?>"
                           class="block px-3 py-2 rounded-lg bg-amber-50 text-amber-800 font-bold">
                            Manage Orders
                        </a>
                    <?php endif; ?>
                    <a href="<?php echo e(baseUrl('logout.php')); ?>"
                       class="block px-3 py-2 rounded-lg hover:bg-stone-50 text-rose-700">
                        Logout
                    </a>
                <?php else: ?>
                    <a href="<?php echo e(baseUrl('login.php')); ?>"
                       class="block px-3 py-2 rounded-lg <?php echo $currentPage === 'login.php' ? 'bg-stone-100 text-stone-900' : 'hover:bg-stone-50'; ?>">
                        Login
                    </a>
                    <a href="<?php echo e(baseUrl('register.php')); ?>"
                       class="block px-3 py-2 rounded-lg <?php echo $currentPage === 'register.php' ? 'bg-stone-100 text-stone-900' : 'bg-stone-900 text-white text-center'; ?>">
                        Register
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>
