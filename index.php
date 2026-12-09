<?php
/**
 * BagHub — Customer Storefront Homepage
 *
 * Displays the BagHub brand hero and curated category collections.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';

startSession();

$categoryCount = 0;
$sampleCategories = [];

if ($pdo instanceof PDO) {
    try {
        $stmtList = $pdo->prepare('SELECT id, name FROM categories ORDER BY id ASC');
        $stmtList->execute();
        $sampleCategories = $stmtList->fetchAll();
        $categoryCount = count($sampleCategories);
    } catch (PDOException $e) {
        error_log('[BagHub Homepage Categories Error] ' . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BagHub — Carry Refined</title>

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
        <!-- Hero Section -->
        <section class="relative overflow-hidden bg-stone-950 text-white">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_rgba(180,83,9,0.28),_transparent_55%)]"></div>
            <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16 sm:py-24">
                <div class="max-w-3xl">
                    <span class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-white/10 border border-white/15 text-xs font-semibold uppercase tracking-widest text-amber-300">
                        <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                        Crafted Everyday Carry
                    </span>
                    <h1 class="mt-6 text-3xl sm:text-5xl font-extrabold tracking-tight leading-tight">
                        Carry Refined for Work, Transit &amp; Travel.
                    </h1>
                    <p class="mt-4 text-base sm:text-lg text-stone-300 leading-relaxed">
                        Explore BagHub&rsquo;s curated collection of backpacks, handbags, laptop bags, travel bags, and everyday wallets built for modern utility and lasting style.
                    </p>
                    <div class="mt-8 flex flex-wrap items-center gap-3">
                        <a href="<?php echo e(baseUrl('shop.php')); ?>"
                           class="inline-flex items-center justify-center gap-2 px-6 py-3.5 rounded-xl bg-amber-700 text-white text-sm font-bold tracking-wide hover:bg-amber-600 transition-colors">
                            Shop Collection
                            <span aria-hidden="true">&rarr;</span>
                        </a>
                        <a href="#categories-overview"
                           class="inline-flex items-center justify-center px-6 py-3.5 rounded-xl bg-white/10 border border-white/20 text-white text-sm font-semibold hover:bg-white/15 transition-colors">
                            Browse Categories
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <!-- Categories Overview -->
        <section id="categories-overview" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16">
            <div class="bg-white rounded-2xl border border-stone-200 p-6 sm:p-8 shadow-sm">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-6 border-b border-stone-200">
                    <div>
                        <h2 class="text-lg font-bold text-stone-900">Shop by Collection</h2>
                        <p class="text-sm text-stone-500">Explore curated bag categories crafted for work, transit, and travel.</p>
                    </div>
                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-stone-100 text-xs font-semibold text-stone-700 w-fit">
                        <?php echo e((string) ($categoryCount > 0 ? $categoryCount : 5)); ?> Core Collections
                    </span>
                </div>

                <?php if (!empty($sampleCategories)): ?>
                    <div class="mt-6 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
                        <?php foreach ($sampleCategories as $cat): ?>
                            <a href="<?php echo e(baseUrl('shop.php?category=' . (int) $cat['id'])); ?>"
                               class="block rounded-xl border border-stone-200 bg-stone-50 px-4 py-4 text-center hover:border-amber-700 hover:bg-white transition-all group">
                                <span class="block text-xs font-semibold text-amber-700 uppercase tracking-wider">Collection</span>
                                <span class="mt-1 block text-sm font-bold text-stone-900 group-hover:text-amber-700 transition-colors"><?php echo e($cat['name']); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="mt-6 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
                        <?php foreach (['Backpacks', 'Handbags', 'Laptop Bags', 'Travel Bags', 'Wallets'] as $catName): ?>
                            <a href="<?php echo e(baseUrl('shop.php?search=' . urlencode($catName))); ?>"
                               class="block rounded-xl border border-stone-200 bg-stone-50 px-4 py-4 text-center hover:border-amber-700 hover:bg-white transition-all group">
                                <span class="block text-xs font-semibold text-amber-700 uppercase tracking-wider">Collection</span>
                                <span class="mt-1 block text-sm font-bold text-stone-900 group-hover:text-amber-700 transition-colors"><?php echo e($catName); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
