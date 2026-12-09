<?php
/**
 * BagHub — Customer Shop Page
 *
 * Displays products dynamically from baghub_db with category filtering,
 * keyword search, and price sorting using PDO prepared statements.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';

startSession();

// Read and sanitize query parameters
$rawCategory = filter_var($_GET['category'] ?? null, FILTER_VALIDATE_INT);
$selectedCategory = ($rawCategory !== false && $rawCategory !== null && $rawCategory > 0) ? $rawCategory : 0;

$searchQuery = trim((string) ($_GET['search'] ?? ''));
if (strlen($searchQuery) > 100) {
    $searchQuery = substr($searchQuery, 0, 100);
}

$allowedSorts = ['newest', 'price_asc', 'price_desc'];
$selectedSort = (string) ($_GET['sort'] ?? 'newest');
if (!in_array($selectedSort, $allowedSorts, true)) {
    $selectedSort = 'newest';
}

/**
 * Builds a clean shop URL preserving active filters unless overridden.
 *
 * @param array<string, int|string|null> $overrides
 */
function buildShopUrl(array $overrides = []): string
{
    global $selectedCategory, $searchQuery, $selectedSort;

    $params = [
        'category' => $selectedCategory > 0 ? $selectedCategory : null,
        'search'   => $searchQuery !== '' ? $searchQuery : null,
        'sort'     => $selectedSort !== 'newest' ? $selectedSort : null,
    ];

    foreach ($overrides as $key => $value) {
        if ($value === null || $value === '' || $value === 0) {
            unset($params[$key]);
        } else {
            $params[$key] = $value;
        }
    }

    $filtered = array_filter($params, static fn ($val): bool => $val !== null && $val !== '');
    $queryString = http_build_query($filtered);

    return baseUrl('shop.php') . ($queryString !== '' ? '?' . $queryString : '');
}

$categories = [];
$products = [];
$shopError = null;
$selectedCategoryName = '';

if (!($pdo instanceof PDO)) {
    $shopError = $dbConnectionError ?? 'Database connection is unavailable. Please ensure MySQL is running and baghub.sql is imported.';
} else {
    try {
        // Fetch categories for filter bar
        $catStmt = $pdo->prepare('SELECT id, name FROM categories ORDER BY id ASC');
        $catStmt->execute();
        $categories = $catStmt->fetchAll();

        foreach ($categories as $cat) {
            if ((int) $cat['id'] === $selectedCategory) {
                $selectedCategoryName = (string) $cat['name'];
                break;
            }
        }

        // Build product query with PDO prepared parameters
        $whereClauses = [];
        $params = [];

        if ($selectedCategory > 0) {
            $whereClauses[] = 'p.category_id = :category_id';
            $params[':category_id'] = $selectedCategory;
        }

        if ($searchQuery !== '') {
            $whereClauses[] = '(p.name LIKE :search_name OR p.description LIKE :search_desc OR c.name LIKE :search_cat)';
            $likeTerm = '%' . addcslashes($searchQuery, '%_\\') . '%';
            $params[':search_name'] = $likeTerm;
            $params[':search_desc'] = $likeTerm;
            $params[':search_cat'] = $likeTerm;
        }

        $sql = '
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
        ';

        if (!empty($whereClauses)) {
            $sql .= ' WHERE ' . implode(' AND ', $whereClauses);
        }

        switch ($selectedSort) {
            case 'price_asc':
                $sql .= ' ORDER BY final_price ASC, p.id ASC';
                break;
            case 'price_desc':
                $sql .= ' ORDER BY final_price DESC, p.id DESC';
                break;
            case 'newest':
            default:
                $sql .= ' ORDER BY p.is_featured DESC, p.created_at DESC, p.id DESC';
                break;
        }

        $prodStmt = $pdo->prepare($sql);
        $prodStmt->execute($params);
        $products = $prodStmt->fetchAll();
    } catch (PDOException $e) {
        error_log('[BagHub Shop Error] ' . $e->getMessage());
        $shopError = 'Unable to load products at the moment. Please try again shortly.';
    }
}

$hasActiveFilters = ($selectedCategory > 0 || $searchQuery !== '' || $selectedSort !== 'newest');
$productCount = count($products);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shop Bags — BagHub</title>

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
    </style>
</head>
<body class="min-h-screen flex flex-col bg-stone-50 text-stone-900 font-sans antialiased">

    <?php require_once __DIR__ . '/includes/navbar.php'; ?>

    <main class="flex-1">
        <!-- Shop Header Banner -->
        <section class="relative overflow-hidden bg-stone-950 text-white">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_rgba(180,83,9,0.28),_transparent_55%)]"></div>
            <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16">
                <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-6">
                    <div class="max-w-2xl">
                        <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 border border-white/15 text-[11px] font-semibold uppercase tracking-widest text-amber-300">
                            BagHub Collection
                        </span>
                        <h1 class="mt-4 text-3xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight leading-tight">
                            <?php echo $selectedCategoryName !== '' ? e($selectedCategoryName) : 'Crafted Bags for Every Journey'; ?>
                        </h1>
                        <p class="mt-3 text-sm sm:text-base text-stone-300 leading-relaxed">
                            Explore durable backpacks, tailored laptop briefcases, structured handbags, cabin travel bags, and everyday leather wallets.
                        </p>
                    </div>
                    <div class="text-left md:text-right">
                        <span class="block text-xs font-semibold uppercase tracking-widest text-stone-400">Available Catalog</span>
                        <span class="mt-1 block text-2xl sm:text-3xl font-extrabold text-white">
                            <?php echo e((string) $productCount); ?> <?php echo $productCount === 1 ? 'Product' : 'Products'; ?>
                        </span>
                    </div>
                </div>
            </div>
        </section>

        <!-- Search, Category Filter & Sort Toolbar -->
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 -mt-6 relative z-10">
            <div class="bg-white rounded-2xl border border-stone-200 p-4 sm:p-6 shadow-sm space-y-5">
                <form method="GET" action="<?php echo e(baseUrl('shop.php')); ?>" class="grid grid-cols-1 lg:grid-cols-12 gap-3 sm:gap-4 items-center">
                    <?php if ($selectedCategory > 0): ?>
                        <input type="hidden" name="category" value="<?php echo e((string) $selectedCategory); ?>">
                    <?php endif; ?>

                    <!-- Search Input -->
                    <div class="lg:col-span-6 relative">
                        <label for="shop-search" class="sr-only">Search products</label>
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 text-stone-400">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                            </svg>
                        </span>
                        <input type="text"
                               id="shop-search"
                               name="search"
                               value="<?php echo e($searchQuery); ?>"
                               placeholder="Search backpacks, leather totes, laptop bags..."
                               class="w-full pl-11 pr-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                    </div>

                    <!-- Sort Select -->
                    <div class="lg:col-span-4">
                        <label for="shop-sort" class="sr-only">Sort products by</label>
                        <select id="shop-sort"
                                name="sort"
                                onchange="this.form.submit()"
                                class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-semibold text-stone-800 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all cursor-pointer">
                            <option value="newest" <?php echo $selectedSort === 'newest' ? 'selected' : ''; ?>>
                                Sort: Featured &amp; Newest
                            </option>
                            <option value="price_asc" <?php echo $selectedSort === 'price_asc' ? 'selected' : ''; ?>>
                                Price: Low to High
                            </option>
                            <option value="price_desc" <?php echo $selectedSort === 'price_desc' ? 'selected' : ''; ?>>
                                Price: High to Low
                            </option>
                        </select>
                    </div>

                    <!-- Submit Button -->
                    <div class="lg:col-span-2 flex gap-2">
                        <button type="submit"
                                class="w-full inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-stone-900 text-white text-sm font-semibold hover:bg-amber-700 transition-colors cursor-pointer">
                            Search
                        </button>
                    </div>
                </form>

                <!-- Category Filter Pills -->
                <?php if (!empty($categories)): ?>
                    <div class="pt-3 border-t border-stone-100 flex flex-wrap items-center gap-2" aria-label="Filter by category">
                        <span class="text-xs font-bold uppercase tracking-wider text-stone-400 mr-1">Categories:</span>
                        <a href="<?php echo e(buildShopUrl(['category' => null])); ?>"
                           class="px-4 py-2 rounded-full text-xs font-semibold transition-colors <?php echo $selectedCategory === 0 ? 'bg-stone-900 text-white' : 'bg-stone-100 text-stone-700 hover:bg-stone-200'; ?>">
                            All Bags
                        </a>
                        <?php foreach ($categories as $cat): ?>
                            <?php $catId = (int) $cat['id']; ?>
                            <a href="<?php echo e(buildShopUrl(['category' => $catId])); ?>"
                               class="px-4 py-2 rounded-full text-xs font-semibold transition-colors <?php echo $selectedCategory === $catId ? 'bg-stone-900 text-white' : 'bg-stone-100 text-stone-700 hover:bg-stone-200'; ?>">
                                <?php echo e($cat['name']); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- Active Filter Summary & Product Grid -->
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
            <?php if ($shopError !== null): ?>
                <div class="bg-white rounded-2xl border border-amber-200 p-8 sm:p-12 text-center shadow-sm">
                    <div class="mx-auto w-14 h-14 rounded-2xl bg-amber-50 text-amber-700 flex items-center justify-center">
                        <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                        </svg>
                    </div>
                    <h2 class="mt-4 text-xl font-bold text-stone-900">Catalog Temporarily Unavailable</h2>
                    <p class="mt-2 text-sm text-stone-600 max-w-md mx-auto">
                        <?php echo e($shopError); ?>
                    </p>
                </div>
            <?php else: ?>
                <!-- Active Filter Status Bar -->
                <div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <p class="text-sm font-medium text-stone-600">
                        Showing <strong class="text-stone-900"><?php echo e((string) $productCount); ?></strong>
                        <?php echo $productCount === 1 ? 'bag' : 'bags'; ?>
                        <?php if ($selectedCategoryName !== ''): ?>
                            in <strong class="text-stone-900"><?php echo e($selectedCategoryName); ?></strong>
                        <?php endif; ?>
                        <?php if ($searchQuery !== ''): ?>
                            matching <strong class="text-stone-900">&ldquo;<?php echo e($searchQuery); ?>&rdquo;</strong>
                        <?php endif; ?>
                    </p>

                    <?php if ($hasActiveFilters): ?>
                        <div class="flex flex-wrap items-center gap-2">
                            <?php if ($selectedCategory > 0 && $selectedCategoryName !== ''): ?>
                                <a href="<?php echo e(buildShopUrl(['category' => null])); ?>"
                                   class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-stone-200/70 text-xs font-semibold text-stone-800 hover:bg-stone-300/70 transition-colors">
                                    <span><?php echo e($selectedCategoryName); ?></span>
                                    <span aria-hidden="true">&times;</span>
                                </a>
                            <?php endif; ?>
                            <?php if ($searchQuery !== ''): ?>
                                <a href="<?php echo e(buildShopUrl(['search' => null])); ?>"
                                   class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-stone-200/70 text-xs font-semibold text-stone-800 hover:bg-stone-300/70 transition-colors">
                                    <span>&ldquo;<?php echo e($searchQuery); ?>&rdquo;</span>
                                    <span aria-hidden="true">&times;</span>
                                </a>
                            <?php endif; ?>
                            <a href="<?php echo e(baseUrl('shop.php')); ?>"
                               class="text-xs font-bold text-amber-700 hover:text-amber-800 underline underline-offset-4 ml-1">
                                Reset all
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (empty($products)): ?>
                    <!-- Empty State -->
                    <div class="bg-white rounded-2xl border border-stone-200 p-10 sm:p-16 text-center shadow-sm">
                        <div class="mx-auto w-16 h-16 rounded-2xl bg-stone-100 text-stone-500 flex items-center justify-center">
                            <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z" />
                            </svg>
                        </div>
                        <h2 class="mt-5 text-xl font-bold text-stone-900">No bags found</h2>
                        <p class="mt-2 text-sm text-stone-600 max-w-md mx-auto">
                            We couldn&rsquo;t find any products matching your current filters. Try clearing your search term or browsing all categories.
                        </p>
                        <div class="mt-6">
                            <a href="<?php echo e(baseUrl('shop.php')); ?>"
                               class="inline-flex items-center justify-center px-6 py-3 rounded-xl bg-stone-900 text-white text-sm font-semibold hover:bg-amber-700 transition-colors">
                                View All Products
                            </a>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Responsive Product Grid -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                        <?php foreach ($products as $product): ?>
                            <?php
                                $productUrl = baseUrl('product.php?id=' . (int) $product['id']);
                                $originalPrice = (float) $product['price'];
                                $discountPercent = (float) $product['discount'];
                                $finalPrice = isset($product['final_price'])
                                    ? (float) $product['final_price']
                                    : calculateDiscountedPrice($originalPrice, $discountPercent);
                                $stockQty = (int) $product['stock'];
                                $isFeatured = (int) $product['is_featured'] === 1;
                                $imageUrl = resolveProductImage($product['image'] ?? '');
                            ?>
                            <article class="group bg-white rounded-2xl border border-stone-200 overflow-hidden shadow-sm hover:shadow-lg hover:border-stone-300 transition-all duration-300 flex flex-col">
                                <!-- Product Image / Graceful Fallback -->
                                <a href="<?php echo e($productUrl); ?>" class="block relative aspect-[4/3] bg-gradient-to-br from-stone-100 via-stone-100 to-stone-200 overflow-hidden">
                                    <?php if ($imageUrl !== null): ?>
                                        <img src="<?php echo e($imageUrl); ?>"
                                             alt="<?php echo e($product['name']); ?>"
                                             loading="lazy"
                                             onerror="this.classList.add('hidden'); if (this.nextElementSibling) { this.nextElementSibling.classList.remove('hidden'); }"
                                             class="w-full h-full object-cover object-center group-hover:scale-105 transition-transform duration-500">
                                    <?php endif; ?>

                                    <div class="<?php echo $imageUrl !== null ? 'hidden ' : ''; ?>w-full h-full flex flex-col items-center justify-center p-6 text-center select-none">
                                        <div class="w-14 h-14 rounded-2xl bg-white/80 border border-stone-200/80 shadow-sm flex items-center justify-center text-stone-500 group-hover:text-amber-700 group-hover:scale-105 transition-all duration-300">
                                            <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z" />
                                            </svg>
                                        </div>
                                        <span class="mt-3 text-[11px] font-bold uppercase tracking-widest text-stone-400">
                                            <?php echo e($product['category_name']); ?>
                                        </span>
                                        <span class="mt-0.5 text-[11px] font-medium text-stone-400">
                                            Photo Preview Unavailable
                                        </span>
                                    </div>

                                    <!-- Top Badges -->
                                    <div class="absolute top-3 left-3 flex flex-wrap gap-1.5">
                                        <?php if ($discountPercent > 0): ?>
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-amber-700 text-white text-[11px] font-bold tracking-wide shadow-sm">
                                                -<?php echo e((string) (int) round($discountPercent)); ?>%
                                            </span>
                                        <?php endif; ?>
                                        <?php if ($isFeatured): ?>
                                            <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-stone-900/90 text-white text-[11px] font-semibold tracking-wide">
                                                Featured
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </a>

                                <!-- Card Body -->
                                <div class="p-5 flex-1 flex flex-col">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[11px] font-bold uppercase tracking-widest text-amber-700">
                                            <?php echo e($product['category_name']); ?>
                                        </span>
                                        <?php if ($stockQty === 0): ?>
                                            <span class="text-[11px] font-semibold text-rose-600">Out of Stock</span>
                                        <?php elseif ($stockQty <= 5): ?>
                                            <span class="text-[11px] font-semibold text-amber-700">Low Stock</span>
                                        <?php else: ?>
                                            <span class="text-[11px] font-semibold text-emerald-700">In Stock</span>
                                        <?php endif; ?>
                                    </div>

                                    <h2 class="mt-2 text-base font-bold text-stone-900 leading-snug group-hover:text-amber-700 transition-colors">
                                        <a href="<?php echo e($productUrl); ?>" class="hover:underline underline-offset-4">
                                            <?php echo e($product['name']); ?>
                                        </a>
                                    </h2>

                                    <p class="mt-2 text-xs text-stone-500 leading-relaxed line-clamp-2 flex-1">
                                        <?php echo e(truncateText((string) $product['description'], 105)); ?>
                                    </p>

                                    <!-- Price Footer -->
                                    <div class="mt-4 pt-4 border-t border-stone-100 flex items-baseline justify-between gap-2">
                                        <div class="flex items-baseline gap-2 flex-wrap">
                                            <span class="text-lg font-extrabold text-stone-900">
                                                <?php echo e(formatPrice($finalPrice)); ?>
                                            </span>
                                            <?php if ($discountPercent > 0): ?>
                                                <span class="text-xs font-medium text-stone-400 line-through">
                                                    <?php echo e(formatPrice($originalPrice)); ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <span class="text-[11px] font-semibold text-stone-400">
                                            <?php echo e((string) $stockQty); ?> left
                                        </span>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
