<?php
/**
 * BagHub — Shopping Cart Page
 *
 * Displays the authenticated customer's persistent shopping cart from baghub_db
 * with server-calculated prices and totals, quantity updates, item removal,
 * stock discrepancy checks, and CSRF protection.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/cart_functions.php';

startSession();
requireLogin('login.php', 'cart.php');

$user = currentUser();
$userId = (int) ($user['id'] ?? 0);

$actionError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $actionError = 'Your form session has expired. Please refresh the page and try again.';
    } elseif (!($pdo instanceof PDO)) {
        http_response_code(503);
        $actionError = $dbConnectionError ?? 'Database service is unavailable.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $rawItemId = filter_var($_POST['cart_item_id'] ?? null, FILTER_VALIDATE_INT);
        $cartItemId = ($rawItemId !== false && $rawItemId !== null && $rawItemId > 0) ? $rawItemId : 0;

        if ($action === 'update_qty') {
            $rawQty = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);
            if ($cartItemId <= 0) {
                setFlash('error', 'Invalid cart item specified.');
            } elseif ($rawQty === false || $rawQty === null || $rawQty < 1) {
                setFlash('error', 'Quantity must be a whole number of at least 1.');
            } else {
                $res = updateCartItemQuantity($pdo, $userId, $cartItemId, $rawQty);
                setFlash($res['ok'] ? 'success' : 'error', $res['message']);
            }
            redirect('cart.php');
        } elseif ($action === 'remove_item') {
            if ($cartItemId <= 0) {
                setFlash('error', 'Invalid cart item specified.');
            } else {
                $res = removeCartItem($pdo, $userId, $cartItemId);
                setFlash($res['ok'] ? 'success' : 'error', $res['message']);
            }
            redirect('cart.php');
        }
    }
}

$flash = getFlash();
$cartItems = [];
$cartSubtotal = 0.0;
$totalItemsQty = 0;
$hasStockIssues = false;
$loadError = null;

if (!($pdo instanceof PDO)) {
    $loadError = $dbConnectionError ?? 'Database connection is unavailable.';
} else {
    try {
        $cartItems = getUserCartItems($pdo, $userId);
        foreach ($cartItems as $item) {
            $cartSubtotal += (float) $item['line_total'];
            $totalItemsQty += (int) $item['quantity'];
            if (!empty($item['is_unavailable']) || !empty($item['exceeds_stock'])) {
                $hasStockIssues = true;
            }
        }
        $cartSubtotal = round($cartSubtotal, 2);
    } catch (PDOException $e) {
        error_log('[BagHub Cart Load Error] ' . $e->getMessage());
        $loadError = 'Unable to load your shopping cart right now. Please try again shortly.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shopping Cart — BagHub</title>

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
        input[type="number"]::-webkit-inner-spin-button,
        input[type="number"]::-webkit-outer-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        input[type="number"] {
            -moz-appearance: textfield;
        }
    </style>
</head>
<body class="min-h-screen flex flex-col bg-stone-50 text-stone-900 font-sans antialiased">

    <?php require_once __DIR__ . '/includes/navbar.php'; ?>

    <main class="flex-1">
        <!-- Page Header -->
        <section class="relative overflow-hidden bg-stone-950 text-white">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_rgba(180,83,9,0.28),_transparent_55%)]"></div>
            <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14">
                <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
                    <div>
                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-white/10 border border-white/15 text-[11px] font-semibold uppercase tracking-widest text-amber-300">
                            BagHub Cart
                        </span>
                        <h1 class="mt-3 text-2xl sm:text-4xl font-extrabold tracking-tight">
                            Your Shopping Cart
                        </h1>
                    </div>
                    <div class="text-left sm:text-right">
                        <span class="block text-xs font-semibold uppercase tracking-widest text-stone-400">Items in Bag</span>
                        <span class="mt-1 block text-2xl font-extrabold text-white">
                            <?php echo e((string) $totalItemsQty); ?> <?php echo $totalItemsQty === 1 ? 'Item' : 'Items'; ?>
                        </span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Cart Content -->
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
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
                <div class="bg-white rounded-2xl border border-amber-200 p-8 sm:p-12 text-center shadow-sm">
                    <h2 class="text-xl font-bold text-stone-900">Unable to Load Cart</h2>
                    <p class="mt-2 text-sm text-stone-600"><?php echo e($loadError); ?></p>
                </div>
            <?php elseif (empty($cartItems)): ?>
                <!-- Empty Cart State -->
                <div class="bg-white rounded-3xl border border-stone-200 p-10 sm:p-16 text-center shadow-sm">
                    <div class="mx-auto w-16 h-16 rounded-2xl bg-stone-100 text-stone-500 flex items-center justify-center">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z" />
                        </svg>
                    </div>
                    <h2 class="mt-5 text-2xl font-extrabold text-stone-900">Your cart is empty</h2>
                    <p class="mt-2 text-sm text-stone-600 max-w-md mx-auto">
                        Looks like you haven&rsquo;t added any bags yet. Explore our backpacks, handbags, laptop bags, travel bags, and wallets.
                    </p>
                    <div class="mt-7">
                        <a href="<?php echo e(baseUrl('shop.php')); ?>"
                           class="inline-flex items-center justify-center px-7 py-3.5 rounded-xl bg-stone-900 text-white text-sm font-bold hover:bg-amber-700 transition-colors">
                            Continue Shopping
                        </a>
                    </div>
                </div>
            <?php else: ?>
                <?php if ($hasStockIssues): ?>
                    <div class="mb-6 px-5 py-4 rounded-2xl bg-amber-50 border border-amber-200 text-xs sm:text-sm font-semibold text-amber-900" role="alert">
                        Some items in your cart have changed availability or exceed current stock. Please update their quantities or remove unavailable items.
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                    <!-- Cart Items List -->
                    <div class="lg:col-span-8 space-y-4">
                        <?php foreach ($cartItems as $item): ?>
                            <?php
                                $productUrl = baseUrl('product.php?id=' . (int) $item['product_id']);
                                $imageUrl = resolveProductImage($item['image'] ?? '');
                                $stockQty = (int) $item['stock'];
                                $itemQty = (int) $item['quantity'];
                                $isUnavailable = !empty($item['is_unavailable']);
                                $exceedsStock = !empty($item['exceeds_stock']);
                            ?>
                            <article class="bg-white rounded-2xl border <?php echo ($isUnavailable || $exceedsStock) ? 'border-amber-300' : 'border-stone-200'; ?> p-4 sm:p-6 shadow-sm">
                                <div class="flex flex-col sm:flex-row gap-5">
                                    <!-- Product Image -->
                                    <a href="<?php echo e($productUrl); ?>"
                                       class="w-full sm:w-36 aspect-[4/3] sm:aspect-square rounded-xl bg-gradient-to-br from-stone-100 to-stone-200 overflow-hidden shrink-0">
                                        <?php if ($imageUrl !== null): ?>
                                            <img src="<?php echo e($imageUrl); ?>"
                                                 alt="<?php echo e($item['name']); ?>"
                                                 loading="lazy"
                                                 onerror="this.classList.add('hidden'); if (this.nextElementSibling) { this.nextElementSibling.classList.remove('hidden'); }"
                                                 class="w-full h-full object-cover object-center">
                                        <?php endif; ?>
                                        <div class="<?php echo $imageUrl !== null ? 'hidden ' : ''; ?>w-full h-full flex flex-col items-center justify-center p-4 text-center">
                                            <svg class="w-7 h-7 text-stone-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z" />
                                            </svg>
                                            <span class="mt-1 text-[10px] font-medium text-stone-400">No Preview</span>
                                        </div>
                                    </a>

                                    <!-- Item Details & Controls -->
                                    <div class="flex-1 flex flex-col justify-between gap-4">
                                        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                                            <div>
                                                <span class="text-[11px] font-bold uppercase tracking-widest text-amber-700">
                                                    <?php echo e($item['category_name']); ?>
                                                </span>
                                                <h2 class="mt-1 text-base sm:text-lg font-bold text-stone-900">
                                                    <a href="<?php echo e($productUrl); ?>" class="hover:text-amber-700 transition-colors">
                                                        <?php echo e($item['name']); ?>
                                                    </a>
                                                </h2>

                                                <!-- Unit Price -->
                                                <div class="mt-1.5 flex items-baseline gap-2 flex-wrap">
                                                    <span class="text-sm font-bold text-stone-800">
                                                        <?php echo e(formatPrice((float) $item['unit_price'])); ?> each
                                                    </span>
                                                    <?php if ((float) $item['discount'] > 0): ?>
                                                        <span class="text-xs font-medium text-stone-400 line-through">
                                                            <?php echo e(formatPrice((float) $item['original_price'])); ?>
                                                        </span>
                                                        <span class="text-[11px] font-bold text-amber-700">
                                                            (-<?php echo e((string) (int) round((float) $item['discount'])); ?>%)
                                                        </span>
                                                    <?php endif; ?>
                                                </div>

                                                <!-- Stock Indicator -->
                                                <div class="mt-2">
                                                    <?php if ($isUnavailable): ?>
                                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-rose-50 border border-rose-200 text-[11px] font-bold text-rose-700">
                                                            Out of Stock &mdash; Remove to continue
                                                        </span>
                                                    <?php elseif ($exceedsStock): ?>
                                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-amber-50 border border-amber-200 text-[11px] font-bold text-amber-800">
                                                            Only <?php echo e((string) $stockQty); ?> left in stock &mdash; please reduce quantity
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-xs font-semibold text-emerald-700">
                                                            Available Stock: <?php echo e((string) $stockQty); ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>

                                            <!-- Line Total -->
                                            <div class="sm:text-right">
                                                <span class="block text-[11px] font-semibold uppercase tracking-wider text-stone-400">Line Total</span>
                                                <span class="text-lg font-extrabold text-stone-900">
                                                    <?php echo e(formatPrice((float) $item['line_total'])); ?>
                                                </span>
                                            </div>
                                        </div>

                                        <!-- Quantity Update + Remove Forms -->
                                        <div class="pt-3 border-t border-stone-100 flex flex-wrap items-center justify-between gap-3">
                                            <!-- Update Quantity Form -->
                                            <form method="POST" action="<?php echo e(baseUrl('cart.php')); ?>" class="flex items-center gap-2">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="update_qty">
                                                <input type="hidden" name="cart_item_id" value="<?php echo e((string) (int) $item['cart_item_id']); ?>">

                                                <label for="cart-qty-<?php echo e((string) (int) $item['cart_item_id']); ?>" class="text-xs font-bold text-stone-500">
                                                    Qty:
                                                </label>
                                                <input type="number"
                                                       id="cart-qty-<?php echo e((string) (int) $item['cart_item_id']); ?>"
                                                       name="quantity"
                                                       value="<?php echo e((string) $itemQty); ?>"
                                                       min="1"
                                                       max="<?php echo e((string) max(1, $stockQty)); ?>"
                                                       <?php echo $isUnavailable ? 'disabled' : ''; ?>
                                                       class="w-16 h-10 text-center rounded-xl border border-stone-300 bg-stone-50 text-sm font-bold text-stone-900 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 disabled:opacity-50">
                                                <button type="submit"
                                                        <?php echo $isUnavailable ? 'disabled' : ''; ?>
                                                        class="h-10 px-4 rounded-xl bg-stone-900 text-white text-xs font-bold hover:bg-amber-700 disabled:bg-stone-200 disabled:text-stone-400 disabled:cursor-not-allowed transition-colors cursor-pointer">
                                                    Update
                                                </button>
                                            </form>

                                            <!-- Remove Item Form -->
                                            <form method="POST" action="<?php echo e(baseUrl('cart.php')); ?>">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="remove_item">
                                                <input type="hidden" name="cart_item_id" value="<?php echo e((string) (int) $item['cart_item_id']); ?>">
                                                <button type="submit"
                                                        class="h-10 px-4 rounded-xl border border-rose-200 bg-rose-50/70 text-rose-700 text-xs font-bold hover:bg-rose-100 transition-colors cursor-pointer">
                                                    Remove
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <!-- Cart Summary Panel -->
                    <aside class="lg:col-span-4 bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 shadow-sm lg:sticky lg:top-28">
                        <h2 class="text-lg font-extrabold text-stone-900 pb-4 border-b border-stone-100">
                            Cart Summary
                        </h2>

                        <div class="mt-5 space-y-3 text-sm">
                            <div class="flex items-center justify-between text-stone-600">
                                <span>Total Quantity</span>
                                <span class="font-bold text-stone-900"><?php echo e((string) $totalItemsQty); ?> <?php echo $totalItemsQty === 1 ? 'item' : 'items'; ?></span>
                            </div>
                            <div class="flex items-center justify-between text-stone-600">
                                <span>Distinct Products</span>
                                <span class="font-bold text-stone-900"><?php echo e((string) count($cartItems)); ?></span>
                            </div>
                        </div>

                        <div class="mt-5 pt-5 border-t border-stone-200 flex items-baseline justify-between">
                            <span class="text-sm font-bold uppercase tracking-wider text-stone-500">Subtotal</span>
                            <span id="cart-subtotal-value" class="text-2xl font-extrabold text-stone-900">
                                <?php echo e(formatPrice($cartSubtotal)); ?>
                            </span>
                        </div>

                        <div class="mt-6 space-y-3">
                            <?php if ($hasStockIssues): ?>
                                <button type="button"
                                        disabled
                                        class="w-full h-12 px-6 rounded-xl bg-stone-200 text-stone-500 text-sm font-bold inline-flex items-center justify-center cursor-not-allowed">
                                    Resolve Stock Issues to Checkout
                                </button>
                            <?php else: ?>
                                <a href="<?php echo e(baseUrl('checkout.php')); ?>"
                                   class="w-full h-12 px-6 rounded-xl bg-stone-900 text-white text-sm font-bold inline-flex items-center justify-center hover:bg-amber-700 transition-colors shadow-sm">
                                    Proceed to Checkout
                                </a>
                            <?php endif; ?>
                            <a href="<?php echo e(baseUrl('shop.php')); ?>"
                               class="w-full h-12 px-6 rounded-xl border border-stone-300 bg-white text-stone-800 text-sm font-bold inline-flex items-center justify-center hover:bg-stone-50 transition-colors">
                                Continue Shopping
                            </a>
                        </div>

                        <p class="mt-4 text-[11px] font-medium text-stone-400 leading-relaxed">
                            Prices and stock availability are verified live from the BagHub catalogue.
                        </p>
                    </aside>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
