<?php
/**
 * BagHub — Individual Product Details Page
 *
 * Displays full product details, pricing, stock availability, bounded quantity
 * selector, Add to Cart integration hook, breadcrumb navigation, and up to
 * 4 related products from the same category using PDO prepared statements.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/cart_functions.php';

startSession();

$rawId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$productId = ($rawId !== false && $rawId !== null && $rawId > 0) ? $rawId : 0;

$cartPostError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'add_to_cart') {
    $rawPostedProductId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
    $postedProductId = ($rawPostedProductId !== false && $rawPostedProductId !== null && $rawPostedProductId > 0)
        ? $rawPostedProductId
        : $productId;

    if (!isLoggedIn()) {
        setFlash('error', 'Please sign in to add bags to your cart.');
        $returnPath = $postedProductId > 0 ? ('product.php?id=' . $postedProductId) : 'shop.php';
        redirect('login.php?redirect=' . rawurlencode($returnPath));
    }

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $cartPostError = 'Your form session has expired. Please refresh the page and try again.';
    } elseif (!($pdo instanceof PDO)) {
        http_response_code(503);
        $cartPostError = $dbConnectionError ?? 'Database service is unavailable.';
    } elseif ($postedProductId <= 0) {
        setFlash('error', 'Invalid product selected.');
        redirect('shop.php');
    } else {
        $rawQty = filter_var($_POST['qty'] ?? null, FILTER_VALIDATE_INT);
        if ($rawQty === false || $rawQty === null || $rawQty < 1) {
            setFlash('error', 'Please enter a valid quantity of at least 1.');
            redirect('product.php?id=' . $postedProductId);
        }

        $user = currentUser();
        $result = addProductToCart($pdo, (int) ($user['id'] ?? 0), $postedProductId, $rawQty);
        setFlash($result['ok'] ? 'success' : 'error', $result['message']);
        redirect('product.php?id=' . $postedProductId);
    }
}

$flash = getFlash();

$product = null;
$relatedProducts = [];
$pageError = null;
$isNotFound = false;

if (!($pdo instanceof PDO)) {
    http_response_code(503);
    $pageError = $dbConnectionError ?? 'Database connection is unavailable. Please ensure MySQL is running and baghub.sql is imported.';
} elseif ($productId === 0) {
    http_response_code(404);
    $isNotFound = true;
} else {
    try {
        $prodStmt = $pdo->prepare('
            SELECT
                p.id,
                p.category_id,
                p.name,
                p.description,
                p.price,
                p.discount,
                p.stock,
                p.image,
                p.is_featured,
                p.created_at,
                c.name AS category_name,
                ROUND(p.price - (p.price * (p.discount / 100)), 2) AS final_price
            FROM products p
            INNER JOIN categories c ON c.id = p.category_id
            WHERE p.id = :id
            LIMIT 1
        ');
        $prodStmt->execute([':id' => $productId]);
        $fetchedProduct = $prodStmt->fetch();

        if (!$fetchedProduct) {
            http_response_code(404);
            $isNotFound = true;
        } else {
            $product = $fetchedProduct;

            $relStmt = $pdo->prepare('
                SELECT
                    p.id,
                    p.category_id,
                    p.name,
                    p.description,
                    p.price,
                    p.discount,
                    p.stock,
                    p.image,
                    p.is_featured,
                    c.name AS category_name,
                    ROUND(p.price - (p.price * (p.discount / 100)), 2) AS final_price
                FROM products p
                INNER JOIN categories c ON c.id = p.category_id
                WHERE p.category_id = :category_id
                  AND p.id <> :current_id
                ORDER BY p.is_featured DESC, p.created_at DESC, p.id DESC
                LIMIT 4
            ');
            $relStmt->execute([
                ':category_id' => (int) $product['category_id'],
                ':current_id'  => (int) $product['id'],
            ]);
            $relatedProducts = $relStmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log('[BagHub Product Error] ' . $e->getMessage());
        http_response_code(500);
        $pageError = 'Unable to load product details right now. Please try again shortly.';
    }
}

$pageTitle = $product !== null
    ? $product['name'] . ' — BagHub'
    : ($isNotFound ? 'Product Not Found — BagHub' : 'Product Details — BagHub');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($pageTitle); ?></title>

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
        .line-clamp-2 {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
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
        <!-- Breadcrumb Bar -->
        <div class="bg-white border-b border-stone-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5">
                <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-2 text-xs font-semibold text-stone-500">
                    <a href="<?php echo e(baseUrl('index.php')); ?>" class="hover:text-stone-900 transition-colors">Home</a>
                    <span class="text-stone-300" aria-hidden="true">/</span>
                    <a href="<?php echo e(baseUrl('shop.php')); ?>" class="hover:text-stone-900 transition-colors">Shop</a>
                    <?php if ($product !== null): ?>
                        <span class="text-stone-300" aria-hidden="true">/</span>
                        <a href="<?php echo e(baseUrl('shop.php?category=' . (int) $product['category_id'])); ?>"
                           class="hover:text-stone-900 transition-colors">
                            <?php echo e($product['category_name']); ?>
                        </a>
                        <span class="text-stone-300" aria-hidden="true">/</span>
                        <span class="text-stone-900 truncate max-w-[220px] sm:max-w-md" aria-current="page">
                            <?php echo e($product['name']); ?>
                        </span>
                    <?php else: ?>
                        <span class="text-stone-300" aria-hidden="true">/</span>
                        <span class="text-stone-900" aria-current="page">
                            <?php echo $isNotFound ? 'Product Not Found' : 'Unavailable'; ?>
                        </span>
                    <?php endif; ?>
                </nav>
            </div>
        </div>

        <?php if ($pageError !== null): ?>
            <!-- Service Error State -->
            <section class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
                <div class="bg-white rounded-2xl border border-amber-200 p-8 sm:p-12 text-center shadow-sm">
                    <div class="mx-auto w-14 h-14 rounded-2xl bg-amber-50 text-amber-700 flex items-center justify-center">
                        <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                        </svg>
                    </div>
                    <h1 class="mt-4 text-2xl font-extrabold text-stone-900">Unable to Load Product</h1>
                    <p class="mt-2 text-sm text-stone-600"><?php echo e($pageError); ?></p>
                    <div class="mt-6 flex flex-wrap justify-center gap-3">
                        <a href="<?php echo e(baseUrl('shop.php')); ?>"
                           class="inline-flex items-center px-6 py-3 rounded-xl bg-stone-900 text-white text-sm font-semibold hover:bg-amber-700 transition-colors">
                            Back to Shop
                        </a>
                    </div>
                </div>
            </section>
        <?php elseif ($isNotFound || $product === null): ?>
            <!-- 404 Not Found State -->
            <section class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-16 sm:py-24">
                <div class="bg-white rounded-3xl border border-stone-200 p-10 sm:p-14 text-center shadow-sm">
                    <span class="inline-flex items-center px-3.5 py-1 rounded-full bg-stone-100 text-xs font-bold uppercase tracking-widest text-amber-700">
                        404 &middot; Not Found
                    </span>
                    <h1 class="mt-5 text-2xl sm:text-4xl font-extrabold tracking-tight text-stone-900">
                        Product Not Found
                    </h1>
                    <p class="mt-3 text-sm sm:text-base text-stone-600 max-w-md mx-auto leading-relaxed">
                        The bag you&rsquo;re looking for doesn&rsquo;t exist or the product link is invalid. Explore our full collection in the Shop.
                    </p>
                    <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                        <a href="<?php echo e(baseUrl('shop.php')); ?>"
                           class="inline-flex items-center justify-center px-6 py-3 rounded-xl bg-stone-900 text-white text-sm font-semibold hover:bg-amber-700 transition-colors">
                            Browse All Bags
                        </a>
                        <a href="<?php echo e(baseUrl('index.php')); ?>"
                           class="inline-flex items-center justify-center px-6 py-3 rounded-xl border border-stone-300 bg-white text-stone-800 text-sm font-semibold hover:bg-stone-50 transition-colors">
                            Return Home
                        </a>
                    </div>
                </div>
            </section>
        <?php else: ?>
            <?php
                $originalPrice = (float) $product['price'];
                $discountPercent = (float) $product['discount'];
                $finalPrice = isset($product['final_price'])
                    ? (float) $product['final_price']
                    : calculateDiscountedPrice($originalPrice, $discountPercent);
                $savingsAmount = max(0.0, round($originalPrice - $finalPrice, 2));
                $stockQty = max(0, (int) $product['stock']);
                $isOutOfStock = ($stockQty === 0);
                $isFeatured = ((int) $product['is_featured'] === 1);
                $imageUrl = resolveProductImage($product['image'] ?? '');
            ?>

            <!-- Product Details Section -->
            <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14">
                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-start">
                    <!-- Left: Large Product Image -->
                    <div class="lg:col-span-6">
                        <div class="relative aspect-[4/3] sm:aspect-square lg:aspect-[4/3] bg-gradient-to-br from-stone-100 via-stone-100 to-stone-200 rounded-3xl border border-stone-200 overflow-hidden shadow-sm">
                            <?php if ($imageUrl !== null): ?>
                                <img src="<?php echo e($imageUrl); ?>"
                                     alt="<?php echo e($product['name']); ?>"
                                     onerror="this.classList.add('hidden'); if (this.nextElementSibling) { this.nextElementSibling.classList.remove('hidden'); }"
                                     class="w-full h-full object-cover object-center">
                            <?php endif; ?>

                            <div class="<?php echo $imageUrl !== null ? 'hidden ' : ''; ?>w-full h-full flex flex-col items-center justify-center p-8 text-center select-none">
                                <div class="w-20 h-20 rounded-2xl bg-white/85 border border-stone-200 shadow-sm flex items-center justify-center text-stone-500">
                                    <svg class="w-10 h-10" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z" />
                                    </svg>
                                </div>
                                <span class="mt-4 text-xs font-bold uppercase tracking-widest text-stone-500">
                                    <?php echo e($product['category_name']); ?>
                                </span>
                                <span class="mt-1 text-xs font-medium text-stone-400">
                                    Product Image Unavailable
                                </span>
                            </div>

                            <!-- Floating Image Badges -->
                            <div class="absolute top-4 left-4 flex flex-wrap gap-2">
                                <?php if ($discountPercent > 0): ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-amber-700 text-white text-xs font-bold tracking-wide shadow-sm">
                                        -<?php echo e((string) (int) round($discountPercent)); ?>% OFF
                                    </span>
                                <?php endif; ?>
                                <?php if ($isFeatured): ?>
                                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-stone-900/90 text-white text-xs font-semibold tracking-wide">
                                        Featured
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Right: Product Info & Actions -->
                    <div class="lg:col-span-6 bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 lg:p-10 shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <a href="<?php echo e(baseUrl('shop.php?category=' . (int) $product['category_id'])); ?>"
                               class="inline-flex items-center px-3 py-1 rounded-full bg-amber-50 border border-amber-200/70 text-[11px] font-bold uppercase tracking-widest text-amber-800 hover:bg-amber-100 transition-colors">
                                <?php echo e($product['category_name']); ?>
                            </a>

                            <?php if ($isOutOfStock): ?>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-rose-50 border border-rose-200 text-xs font-bold text-rose-700">
                                    <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                                    Out of Stock
                                </span>
                            <?php elseif ($stockQty <= 5): ?>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-amber-50 border border-amber-200 text-xs font-bold text-amber-800">
                                    <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                                    Low Stock &middot; <?php echo e((string) $stockQty); ?> left
                                </span>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-xs font-bold text-emerald-700">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                    In Stock (<?php echo e((string) $stockQty); ?> available)
                                </span>
                            <?php endif; ?>
                        </div>

                        <h1 class="mt-4 text-2xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight text-stone-900 leading-tight">
                            <?php echo e($product['name']); ?>
                        </h1>

                        <!-- Pricing Block -->
                        <div class="mt-6 pb-6 border-b border-stone-100">
                            <div class="flex flex-wrap items-baseline gap-3">
                                <span class="text-3xl sm:text-4xl font-extrabold text-stone-900">
                                    <?php echo e(formatPrice($finalPrice)); ?>
                                </span>
                                <?php if ($discountPercent > 0): ?>
                                    <span class="text-lg font-semibold text-stone-400 line-through">
                                        <?php echo e(formatPrice($originalPrice)); ?>
                                    </span>
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-amber-100 text-amber-800 text-xs font-bold">
                                        Save <?php echo e((string) (int) round($discountPercent)); ?>%
                                    </span>
                                <?php endif; ?>
                            </div>
                            <?php if ($discountPercent > 0 && $savingsAmount > 0): ?>
                                <p class="mt-1.5 text-xs font-semibold text-emerald-700">
                                    You save <?php echo e(formatPrice($savingsAmount)); ?> on this bag
                                </p>
                            <?php endif; ?>
                        </div>

                        <!-- Description -->
                        <div class="mt-6">
                            <h2 class="text-xs font-bold uppercase tracking-widest text-stone-400">Product Overview</h2>
                            <p class="mt-2.5 text-sm sm:text-base text-stone-600 leading-relaxed">
                                <?php echo nl2br(e($product['description'])); ?>
                            </p>
                        </div>

                        <!-- Quantity Selector & Add to Cart -->
                        <div class="mt-8 pt-6 border-t border-stone-100">
                            <?php if ($cartPostError !== null): ?>
                                <div class="mb-4 px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-800" role="alert">
                                    <?php echo e($cartPostError); ?>
                                </div>
                            <?php elseif ($flash !== null): ?>
                                <?php $isFlashSuccess = ($flash['type'] ?? '') === 'success'; ?>
                                <div class="mb-4 px-4 py-3 rounded-xl border text-xs font-semibold flex flex-wrap items-center justify-between gap-2 <?php echo $isFlashSuccess ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'; ?>" role="status">
                                    <span><?php echo e($flash['message'] ?? ''); ?></span>
                                    <?php if ($isFlashSuccess): ?>
                                        <a href="<?php echo e(baseUrl('cart.php')); ?>" class="font-bold underline underline-offset-4 hover:text-emerald-950">
                                            View Cart &rarr;
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <form id="product-action-box"
                                  method="POST"
                                  action="<?php echo e(baseUrl('product.php?id=' . (int) $product['id'])); ?>"
                                  data-product-id="<?php echo e((string) (int) $product['id']); ?>"
                                  data-max-stock="<?php echo e((string) $stockQty); ?>">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="add_to_cart">
                                <input type="hidden" name="product_id" value="<?php echo e((string) (int) $product['id']); ?>">

                                <div class="flex flex-col sm:flex-row sm:items-end gap-4">
                                    <!-- Quantity Selector -->
                                    <div>
                                        <label for="product-qty" class="block text-xs font-bold uppercase tracking-widest text-stone-500 mb-2">
                                            Quantity
                                        </label>
                                        <div class="inline-flex items-center rounded-xl border border-stone-300 bg-stone-50 overflow-hidden <?php echo $isOutOfStock ? 'opacity-60' : ''; ?>">
                                            <button type="button"
                                                    id="qty-decrease"
                                                    aria-label="Decrease quantity"
                                                    <?php echo $isOutOfStock ? 'disabled' : ''; ?>
                                                    class="w-11 h-12 inline-flex items-center justify-center text-stone-700 hover:bg-stone-200/70 disabled:opacity-40 disabled:cursor-not-allowed transition-colors font-bold text-lg">
                                                &minus;
                                            </button>
                                            <input type="number"
                                                   id="product-qty"
                                                   name="qty"
                                                   value="<?php echo $isOutOfStock ? '0' : '1'; ?>"
                                                   min="<?php echo $isOutOfStock ? '0' : '1'; ?>"
                                                   max="<?php echo e((string) $stockQty); ?>"
                                                   step="1"
                                                   <?php echo $isOutOfStock ? 'disabled' : ''; ?>
                                                   aria-label="Selected quantity"
                                                   class="w-14 h-12 text-center bg-white border-x border-stone-200 text-sm font-bold text-stone-900 focus:outline-none disabled:bg-stone-100 disabled:text-stone-400">
                                            <button type="button"
                                                    id="qty-increase"
                                                    aria-label="Increase quantity"
                                                    <?php echo ($isOutOfStock || $stockQty <= 1) ? 'disabled' : ''; ?>
                                                    class="w-11 h-12 inline-flex items-center justify-center text-stone-700 hover:bg-stone-200/70 disabled:opacity-40 disabled:cursor-not-allowed transition-colors font-bold text-lg">
                                                +
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Add to Cart Submit Button -->
                                    <div class="flex-1">
                                        <button type="submit"
                                                id="add-to-cart-btn"
                                                data-product-id="<?php echo e((string) (int) $product['id']); ?>"
                                                <?php echo $isOutOfStock ? 'disabled' : ''; ?>
                                                class="w-full h-12 px-6 rounded-xl inline-flex items-center justify-center gap-2.5 text-sm font-bold tracking-wide transition-colors <?php echo $isOutOfStock
                                                    ? 'bg-stone-200 text-stone-500 cursor-not-allowed'
                                                    : 'bg-stone-900 text-white hover:bg-amber-700 cursor-pointer shadow-sm'; ?>">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z" />
                                            </svg>
                                            <span><?php echo $isOutOfStock ? 'Out of Stock' : 'Add to Cart'; ?></span>
                                        </button>
                                    </div>
                                </div>

                                <p id="qty-helper-note" class="mt-3 text-xs font-medium text-stone-500">
                                    <?php if ($isOutOfStock): ?>
                                        This bag is currently out of stock. Purchasing controls are disabled until inventory is restocked.
                                    <?php else: ?>
                                        Select between 1 and <?php echo e((string) $stockQty); ?> units based on current stock.
                                    <?php endif; ?>
                                </p>
                            </form>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Related Products Section -->
            <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-16 pt-4">
                <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3 mb-6">
                    <div>
                        <span class="text-xs font-bold uppercase tracking-widest text-amber-700">More in <?php echo e($product['category_name']); ?></span>
                        <h2 class="mt-1 text-2xl font-extrabold tracking-tight text-stone-900">Related Products</h2>
                    </div>
                    <a href="<?php echo e(baseUrl('shop.php?category=' . (int) $product['category_id'])); ?>"
                       class="text-xs font-bold text-stone-700 hover:text-amber-700 transition-colors">
                        View all <?php echo e($product['category_name']); ?> &rarr;
                    </a>
                </div>

                <?php if (empty($relatedProducts)): ?>
                    <div class="bg-white rounded-2xl border border-stone-200 p-8 text-center text-sm text-stone-500">
                        No other products are currently listed in this category.
                    </div>
                <?php else: ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                        <?php foreach ($relatedProducts as $rel): ?>
                            <?php
                                $relOriginal = (float) $rel['price'];
                                $relDiscount = (float) $rel['discount'];
                                $relFinal = isset($rel['final_price'])
                                    ? (float) $rel['final_price']
                                    : calculateDiscountedPrice($relOriginal, $relDiscount);
                                $relStock = (int) $rel['stock'];
                                $relImageUrl = resolveProductImage($rel['image'] ?? '');
                                $relUrl = baseUrl('product.php?id=' . (int) $rel['id']);
                            ?>
                            <article class="group bg-white rounded-2xl border border-stone-200 overflow-hidden shadow-sm hover:shadow-lg hover:border-stone-300 transition-all duration-300 flex flex-col">
                                <a href="<?php echo e($relUrl); ?>" class="block relative aspect-[4/3] bg-gradient-to-br from-stone-100 via-stone-100 to-stone-200 overflow-hidden">
                                    <?php if ($relImageUrl !== null): ?>
                                        <img src="<?php echo e($relImageUrl); ?>"
                                             alt="<?php echo e($rel['name']); ?>"
                                             loading="lazy"
                                             onerror="this.classList.add('hidden'); if (this.nextElementSibling) { this.nextElementSibling.classList.remove('hidden'); }"
                                             class="w-full h-full object-cover object-center group-hover:scale-105 transition-transform duration-500">
                                    <?php endif; ?>

                                    <div class="<?php echo $relImageUrl !== null ? 'hidden ' : ''; ?>w-full h-full flex flex-col items-center justify-center p-6 text-center select-none">
                                        <div class="w-12 h-12 rounded-2xl bg-white/80 border border-stone-200/80 shadow-sm flex items-center justify-center text-stone-500">
                                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z" />
                                            </svg>
                                        </div>
                                        <span class="mt-2 text-[11px] font-medium text-stone-400">Photo Preview Unavailable</span>
                                    </div>

                                    <?php if ($relDiscount > 0): ?>
                                        <span class="absolute top-3 left-3 inline-flex items-center px-2.5 py-1 rounded-full bg-amber-700 text-white text-[11px] font-bold tracking-wide shadow-sm">
                                            -<?php echo e((string) (int) round($relDiscount)); ?>%
                                        </span>
                                    <?php endif; ?>
                                </a>

                                <div class="p-5 flex-1 flex flex-col">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[11px] font-bold uppercase tracking-widest text-amber-700">
                                            <?php echo e($rel['category_name']); ?>
                                        </span>
                                        <span class="text-[11px] font-semibold <?php echo $relStock === 0 ? 'text-rose-600' : 'text-emerald-700'; ?>">
                                            <?php echo $relStock === 0 ? 'Out of Stock' : 'In Stock'; ?>
                                        </span>
                                    </div>

                                    <h3 class="mt-2 text-base font-bold text-stone-900 leading-snug group-hover:text-amber-700 transition-colors">
                                        <a href="<?php echo e($relUrl); ?>" class="hover:underline underline-offset-4">
                                            <?php echo e($rel['name']); ?>
                                        </a>
                                    </h3>

                                    <p class="mt-2 text-xs text-stone-500 leading-relaxed line-clamp-2 flex-1">
                                        <?php echo e(truncateText((string) $rel['description'], 85)); ?>
                                    </p>

                                    <div class="mt-4 pt-4 border-t border-stone-100 flex items-baseline justify-between gap-2">
                                        <div class="flex items-baseline gap-2 flex-wrap">
                                            <span class="text-base font-extrabold text-stone-900">
                                                <?php echo e(formatPrice($relFinal)); ?>
                                            </span>
                                            <?php if ($relDiscount > 0): ?>
                                                <span class="text-xs font-medium text-stone-400 line-through">
                                                    <?php echo e(formatPrice($relOriginal)); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <a href="<?php echo e($relUrl); ?>" class="text-xs font-bold text-stone-700 hover:text-amber-700 transition-colors">
                                            View &rarr;
                                        </a>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>

    <?php if ($product !== null): ?>
        <script>
            (function () {
                var box = document.getElementById('product-action-box');
                var qtyInput = document.getElementById('product-qty');
                var decBtn = document.getElementById('qty-decrease');
                var incBtn = document.getElementById('qty-increase');
                var addBtn = document.getElementById('add-to-cart-btn');

                if (!box || !qtyInput || !decBtn || !incBtn || !addBtn) return;

                var maxStock = parseInt(box.getAttribute('data-max-stock') || '0', 10);
                if (isNaN(maxStock) || maxStock <= 0) {
                    return;
                }

                function clampQuantity(rawVal) {
                    var parsed = parseInt(rawVal, 10);
                    if (isNaN(parsed) || parsed < 1) return 1;
                    if (parsed > maxStock) return maxStock;
                    return parsed;
                }

                function syncButtons(qty) {
                    decBtn.disabled = qty <= 1;
                    incBtn.disabled = qty >= maxStock;
                }

                function updateQty(nextVal) {
                    var clamped = clampQuantity(nextVal);
                    qtyInput.value = String(clamped);
                    syncButtons(clamped);
                }

                decBtn.addEventListener('click', function () {
                    updateQty(parseInt(qtyInput.value || '1', 10) - 1);
                });

                incBtn.addEventListener('click', function () {
                    updateQty(parseInt(qtyInput.value || '1', 10) + 1);
                });

                qtyInput.addEventListener('change', function () {
                    updateQty(qtyInput.value);
                });

                qtyInput.addEventListener('blur', function () {
                    updateQty(qtyInput.value);
                });

                box.addEventListener('submit', function () {
                    var qty = clampQuantity(qtyInput.value);
                    qtyInput.value = String(qty);
                    syncButtons(qty);
                });

                syncButtons(clampQuantity(qtyInput.value));
            })();
        </script>
    <?php endif; ?>

</body>
</html>
