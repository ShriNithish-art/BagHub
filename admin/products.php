<?php
/**
 * BagHub Admin — Product Management
 *
 * Lists products with search & category filtering, supports adding, editing,
 * safe image uploading into assets/images/products/, and safe product deletion.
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

$rawCatFilter = filter_var($_GET['category'] ?? null, FILTER_VALIDATE_INT);
$selectedCategory = ($rawCatFilter !== false && $rawCatFilter !== null && $rawCatFilter > 0) ? $rawCatFilter : 0;

$rawPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$page = ($rawPage !== false && $rawPage !== null && $rawPage > 0) ? $rawPage : 1;

$rawEditId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
$editId = ($rawEditId !== false && $rawEditId !== null && $rawEditId > 0) ? $rawEditId : 0;

$formErrors = [];
$formMode = $editId > 0 ? 'edit' : 'create';
$formValues = [
    'id'          => 0,
    'category_id' => 0,
    'name'        => '',
    'description' => '',
    'price'       => '',
    'discount'    => '0',
    'stock'       => '0',
    'is_featured' => 0,
    'image'       => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $formErrors[] = 'Your form session has expired. Please refresh and try again.';
    } elseif (!($pdo instanceof PDO)) {
        http_response_code(503);
        $formErrors[] = $dbConnectionError ?? 'Database service is unavailable.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'delete_product') {
            $rawDelId = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
            $delId = ($rawDelId !== false && $rawDelId !== null && $rawDelId > 0) ? $rawDelId : 0;
            $res = deleteAdminProduct($pdo, $delId);
            setFlash($res['ok'] ? 'success' : 'error', $res['message']);
            redirect('admin/products.php');
        } elseif ($action === 'create_product' || $action === 'update_product') {
            $isUpdate = ($action === 'update_product');
            $rawPid = filter_var($_POST['product_id'] ?? null, FILTER_VALIDATE_INT);
            $pid = ($rawPid !== false && $rawPid !== null && $rawPid > 0) ? $rawPid : 0;

            $formMode = $isUpdate ? 'edit' : 'create';
            $formValues = [
                'id'          => $pid,
                'category_id' => (int) ($_POST['category_id'] ?? 0),
                'name'        => trim((string) ($_POST['name'] ?? '')),
                'description' => trim((string) ($_POST['description'] ?? '')),
                'price'       => trim((string) ($_POST['price'] ?? '')),
                'discount'    => trim((string) ($_POST['discount'] ?? '0')),
                'stock'       => trim((string) ($_POST['stock'] ?? '0')),
                'is_featured' => isset($_POST['is_featured']) && (string) $_POST['is_featured'] === '1' ? 1 : 0,
                'image'       => '',
            ];

            if ($isUpdate) {
                $existingProd = getAdminProductById($pdo, $pid);
                if ($existingProd === null) {
                    $formErrors[] = 'Product not found for editing.';
                } else {
                    $formValues['image'] = (string) $existingProd['image'];
                }
            }

            $validation = validateAdminProductInput($pdo, $_POST);
            $formErrors = array_merge($formErrors, $validation['errors']);

            $uploadedImagePath = null;
            if (empty($formErrors)) {
                $upload = handleProductImageUpload($_FILES['image'] ?? [], (string) $validation['data']['name']);
                if (!$upload['ok']) {
                    $formErrors[] = $upload['message'];
                } else {
                    $uploadedImagePath = $upload['path'];
                    if (!$isUpdate && $uploadedImagePath === null) {
                        $formErrors[] = 'Please upload a product image (JPG, PNG, or WEBP, max 3 MB).';
                    }
                }
            }

            if (empty($formErrors)) {
                if ($isUpdate) {
                    $res = updateAdminProduct($pdo, $pid, $validation['data'], $uploadedImagePath);
                    if ($res['ok']) {
                        setFlash('success', $res['message']);
                        redirect('admin/products.php');
                    }
                    $formErrors[] = $res['message'];
                } else {
                    $res = createAdminProduct($pdo, $validation['data'], (string) $uploadedImagePath);
                    if ($res['ok']) {
                        setFlash('success', $res['message']);
                        redirect('admin/products.php');
                    }
                    $formErrors[] = $res['message'];
                }
            }
        }
    }
}

$categories = [];
$products = [];
$totalProducts = 0;
$totalPages = 1;
$loadError = null;
$flash = getFlash();

if (!($pdo instanceof PDO)) {
    http_response_code(503);
    $loadError = $dbConnectionError ?? 'Database connection is unavailable.';
} else {
    try {
        $categories = getAdminCategoriesWithCounts($pdo);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $editId > 0) {
            $editProd = getAdminProductById($pdo, $editId);
            if ($editProd !== null) {
                $formMode = 'edit';
                $formValues = [
                    'id'          => (int) $editProd['id'],
                    'category_id' => (int) $editProd['category_id'],
                    'name'        => (string) $editProd['name'],
                    'description' => (string) $editProd['description'],
                    'price'       => (string) $editProd['price'],
                    'discount'    => (string) $editProd['discount'],
                    'stock'       => (string) $editProd['stock'],
                    'is_featured' => (int) $editProd['is_featured'],
                    'image'       => (string) $editProd['image'],
                ];
            } else {
                $formMode = 'create';
                $flash = ['type' => 'error', 'message' => 'Requested product was not found.'];
            }
        }

        $res = getAdminProductsPaginated($pdo, $searchQuery, $selectedCategory, $page, 12);
        $products = $res['products'];
        $totalProducts = $res['total'];
        $page = $res['page'];
        $totalPages = $res['total_pages'];
    } catch (PDOException $e) {
        error_log('[BagHub Admin Products Error] ' . $e->getMessage());
        $loadError = 'Unable to load products right now.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Products — BagHub Admin</title>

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
        <!-- Header Banner -->
        <section class="relative overflow-hidden bg-stone-950 text-white">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_rgba(180,83,9,0.28),_transparent_55%)]"></div>
            <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
                <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4">
                    <div>
                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 text-[11px] font-bold uppercase tracking-widest text-amber-300">
                            Store Catalogue
                        </span>
                        <h1 class="mt-3 text-2xl sm:text-4xl font-extrabold tracking-tight">
                            Manage Products
                        </h1>
                        <p class="mt-2 text-sm text-stone-300">
                            Add new bags, update pricing, discounts, stock, or images, and safely remove discontinued items.
                        </p>
                    </div>
                    <div class="text-left sm:text-right">
                        <span class="block text-xs font-semibold uppercase tracking-widest text-stone-400">Matching Products</span>
                        <span class="mt-1 block text-2xl font-extrabold text-white"><?php echo e((string) $totalProducts); ?></span>
                    </div>
                </div>
            </div>
        </section>

        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-8">
            <?php if ($flash !== null): ?>
                <?php $isSuccess = ($flash['type'] ?? '') === 'success'; ?>
                <div class="px-5 py-4 rounded-2xl border text-sm font-semibold <?php echo $isSuccess ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'; ?>" role="status">
                    <?php echo e($flash['message'] ?? ''); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($formErrors)): ?>
                <div class="rounded-2xl bg-rose-50 border border-rose-200 p-5 text-xs sm:text-sm font-semibold text-rose-800 space-y-1" role="alert">
                    <?php foreach ($formErrors as $err): ?>
                        <p>&bull; <?php echo e($err); ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($loadError !== null): ?>
                <div class="bg-white rounded-2xl border border-amber-200 p-8 text-center shadow-sm">
                    <h2 class="text-xl font-bold text-stone-900">Unable to Load Products</h2>
                    <p class="mt-2 text-sm text-stone-600"><?php echo e($loadError); ?></p>
                </div>
            <?php else: ?>
                <!-- Add / Edit Product Form Card -->
                <div class="bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-stone-100">
                        <h2 class="text-lg font-extrabold text-stone-900">
                            <?php echo $formMode === 'edit' ? 'Edit Product #' . e((string) $formValues['id']) : 'Add New Product'; ?>
                        </h2>
                        <?php if ($formMode === 'edit'): ?>
                            <a href="<?php echo e(baseUrl('admin/products.php')); ?>" class="text-xs font-bold text-stone-600 hover:text-stone-900 underline">
                                Cancel Edit &amp; Add New
                            </a>
                        <?php endif; ?>
                    </div>

                    <form method="POST"
                          action="<?php echo e(baseUrl('admin/products.php' . ($formMode === 'edit' ? '?edit=' . (int) $formValues['id'] : ''))); ?>"
                          enctype="multipart/form-data"
                          class="mt-6 grid grid-cols-1 md:grid-cols-12 gap-4">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="<?php echo $formMode === 'edit' ? 'update_product' : 'create_product'; ?>">
                        <?php if ($formMode === 'edit'): ?>
                            <input type="hidden" name="product_id" value="<?php echo e((string) (int) $formValues['id']); ?>">
                        <?php endif; ?>

                        <div class="md:col-span-6">
                            <label for="prod-name" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">Product Name</label>
                            <input type="text" id="prod-name" name="name" required maxlength="180"
                                   value="<?php echo e($formValues['name']); ?>"
                                   placeholder="e.g. Alpine Commuter Pack"
                                   class="w-full px-4 py-2.5 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white">
                        </div>

                        <div class="md:col-span-6">
                            <label for="prod-category" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">Category</label>
                            <select id="prod-category" name="category_id" required
                                    class="w-full px-4 py-2.5 rounded-xl border border-stone-200 bg-stone-50 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white">
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo e((string) (int) $cat['id']); ?>" <?php echo (int) $formValues['category_id'] === (int) $cat['id'] ? 'selected' : ''; ?>>
                                        <?php echo e($cat['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="md:col-span-3">
                            <label for="prod-price" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">Price (₹)</label>
                            <input type="number" id="prod-price" name="price" step="0.01" min="0" required
                                   value="<?php echo e($formValues['price']); ?>"
                                   placeholder="2999.00"
                                   class="w-full px-4 py-2.5 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white">
                        </div>

                        <div class="md:col-span-3">
                            <label for="prod-discount" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">Discount (%)</label>
                            <input type="number" id="prod-discount" name="discount" step="0.01" min="0" max="100"
                                   value="<?php echo e($formValues['discount']); ?>"
                                   class="w-full px-4 py-2.5 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white">
                        </div>

                        <div class="md:col-span-3">
                            <label for="prod-stock" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">Stock</label>
                            <input type="number" id="prod-stock" name="stock" step="1" min="0" required
                                   value="<?php echo e($formValues['stock']); ?>"
                                   class="w-full px-4 py-2.5 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white">
                        </div>

                        <div class="md:col-span-3 flex items-end pb-2">
                            <label class="inline-flex items-center gap-2.5 cursor-pointer text-sm font-semibold text-stone-700">
                                <input type="checkbox" name="is_featured" value="1" <?php echo (int) $formValues['is_featured'] === 1 ? 'checked' : ''; ?>
                                       class="w-4 h-4 rounded border-stone-300 text-amber-700 focus:ring-amber-700">
                                Featured Product
                            </label>
                        </div>

                        <div class="md:col-span-7">
                            <label for="prod-desc" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">Description</label>
                            <textarea id="prod-desc" name="description" rows="3" required
                                      placeholder="Describe materials, dimensions, compartments, and usage..."
                                      class="w-full px-4 py-2.5 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white"><?php echo e($formValues['description']); ?></textarea>
                        </div>

                        <div class="md:col-span-5">
                            <label for="prod-image" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                                Product Image <?php echo $formMode === 'edit' ? '(optional on edit)' : '(required)'; ?>
                            </label>
                            <input type="file" id="prod-image" name="image" accept="image/jpeg,image/png,image/webp"
                                   <?php echo $formMode === 'create' ? 'required' : ''; ?>
                                   class="w-full text-xs font-medium text-stone-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-stone-900 file:text-white hover:file:bg-amber-700 cursor-pointer">
                            <p class="mt-1.5 text-[11px] text-stone-400">JPG, PNG, or WEBP up to 3 MB. Saved locally inside assets/images/products/.</p>
                            <?php if ($formMode === 'edit' && $formValues['image'] !== ''): ?>
                                <?php $previewUrl = resolveProductImage($formValues['image']); ?>
                                <?php if ($previewUrl !== null): ?>
                                    <div class="mt-2 flex items-center gap-2">
                                        <img src="<?php echo e($previewUrl); ?>" alt="Current image" class="w-10 h-10 rounded-lg object-cover border border-stone-200">
                                        <span class="text-[11px] text-stone-500 truncate"><?php echo e($formValues['image']); ?></span>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>

                        <div class="md:col-span-12 pt-2">
                            <button type="submit"
                                    class="px-6 py-3 rounded-xl bg-stone-900 text-white text-xs font-bold uppercase tracking-wider hover:bg-amber-700 transition-colors cursor-pointer">
                                <?php echo $formMode === 'edit' ? 'Save Product Changes' : 'Create Product'; ?>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Search & Category Filter Bar -->
                <div class="bg-white rounded-2xl border border-stone-200 p-4 sm:p-5 shadow-sm">
                    <form method="GET" action="<?php echo e(baseUrl('admin/products.php')); ?>" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
                        <div class="md:col-span-6">
                            <input type="text" name="search" value="<?php echo e($searchQuery); ?>"
                                   placeholder="Search products by name, description, or category..."
                                   class="w-full px-4 py-2.5 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white">
                        </div>
                        <div class="md:col-span-4">
                            <select name="category" onchange="this.form.submit()"
                                    class="w-full px-4 py-2.5 rounded-xl border border-stone-200 bg-stone-50 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white">
                                <option value="0">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo e((string) (int) $cat['id']); ?>" <?php echo $selectedCategory === (int) $cat['id'] ? 'selected' : ''; ?>>
                                        <?php echo e($cat['name']); ?> (<?php echo e((string) (int) $cat['product_count']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="md:col-span-2 flex gap-2">
                            <button type="submit" class="w-full py-2.5 px-4 rounded-xl bg-stone-900 text-white text-xs font-bold hover:bg-amber-700 transition-colors cursor-pointer">
                                Filter
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Products Table -->
                <div class="bg-white rounded-3xl border border-stone-200 overflow-hidden shadow-sm">
                    <?php if (empty($products)): ?>
                        <p class="p-10 text-center text-sm text-stone-500">No products match your search or filter.</p>
                    <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-sm">
                                <thead>
                                    <tr class="bg-stone-50 border-b border-stone-200 text-[11px] font-bold uppercase tracking-wider text-stone-500">
                                        <th class="py-4 px-5">Product</th>
                                        <th class="py-4 px-5">Category</th>
                                        <th class="py-4 px-5">Price</th>
                                        <th class="py-4 px-5">Stock</th>
                                        <th class="py-4 px-5 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-stone-100">
                                    <?php foreach ($products as $prod): ?>
                                        <?php
                                            $pid = (int) $prod['id'];
                                            $imgUrl = resolveProductImage((string) $prod['image']);
                                            $price = (float) $prod['price'];
                                            $discount = (float) $prod['discount'];
                                            $finalPrice = calculateDiscountedPrice($price, $discount);
                                            $stock = (int) $prod['stock'];
                                        ?>
                                        <tr class="hover:bg-stone-50/70">
                                            <td class="py-4 px-5">
                                                <div class="flex items-center gap-3.5">
                                                    <div class="w-12 h-12 rounded-xl bg-stone-100 border border-stone-200 overflow-hidden shrink-0">
                                                        <?php if ($imgUrl !== null): ?>
                                                            <img src="<?php echo e($imgUrl); ?>" alt="<?php echo e($prod['name']); ?>" class="w-full h-full object-cover">
                                                        <?php else: ?>
                                                            <div class="w-full h-full flex items-center justify-center text-[10px] text-stone-400">No Img</div>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div>
                                                        <span class="font-bold text-stone-900 block"><?php echo e($prod['name']); ?></span>
                                                        <span class="text-[11px] text-stone-400">ID #<?php echo e((string) $pid); ?>
                                                            <?php if ((int) $prod['is_featured'] === 1): ?>
                                                                &middot; <strong class="text-amber-700">Featured</strong>
                                                            <?php endif; ?>
                                                        </span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="py-4 px-5 text-xs font-semibold text-stone-700"><?php echo e($prod['category_name']); ?></td>
                                            <td class="py-4 px-5">
                                                <span class="font-extrabold text-stone-900 block"><?php echo e(formatPrice($finalPrice)); ?></span>
                                                <?php if ($discount > 0): ?>
                                                    <span class="text-[11px] text-stone-400 line-through"><?php echo e(formatPrice($price)); ?></span>
                                                    <span class="text-[11px] font-bold text-amber-700">-<?php echo e((string) (int) round($discount)); ?>%</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="py-4 px-5">
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold <?php echo $stock === 0 ? 'bg-rose-100 text-rose-800' : ($stock <= 5 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'); ?>">
                                                    <?php echo e((string) $stock); ?>
                                                </span>
                                            </td>
                                            <td class="py-4 px-5 text-right">
                                                <div class="inline-flex items-center gap-2">
                                                    <a href="<?php echo e(baseUrl('admin/products.php?edit=' . $pid)); ?>"
                                                       class="px-3.5 py-2 rounded-xl border border-stone-300 bg-white text-xs font-bold text-stone-800 hover:bg-stone-100">
                                                        Edit
                                                    </a>
                                                    <form method="POST" action="<?php echo e(baseUrl('admin/products.php')); ?>" class="inline">
                                                        <?php echo csrfField(); ?>
                                                        <input type="hidden" name="action" value="delete_product">
                                                        <input type="hidden" name="product_id" value="<?php echo e((string) $pid); ?>">
                                                        <button type="submit"
                                                                onclick="return confirm('Delete product #<?php echo e((string) $pid); ?>? Historical order snapshots will be preserved.');"
                                                                class="px-3.5 py-2 rounded-xl border border-rose-200 bg-rose-50 text-xs font-bold text-rose-700 hover:bg-rose-100 cursor-pointer">
                                                            Delete
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if ($totalPages > 1): ?>
                    <?php
                        $qp = http_build_query(array_filter([
                            'search'   => $searchQuery !== '' ? $searchQuery : null,
                            'category' => $selectedCategory > 0 ? $selectedCategory : null,
                        ]));
                        $pBase = baseUrl('admin/products.php') . ($qp !== '' ? '?' . $qp . '&' : '?');
                    ?>
                    <nav class="flex items-center justify-center gap-2" aria-label="Products Pagination">
                        <?php if ($page > 1): ?>
                            <a href="<?php echo e($pBase . 'page=' . ($page - 1)); ?>" class="px-4 py-2 rounded-xl border border-stone-300 bg-white text-xs font-bold text-stone-700">&larr; Previous</a>
                        <?php endif; ?>
                        <span class="px-4 py-2 text-xs font-bold text-stone-500">Page <?php echo e((string) $page); ?> of <?php echo e((string) $totalPages); ?></span>
                        <?php if ($page < $totalPages): ?>
                            <a href="<?php echo e($pBase . 'page=' . ($page + 1)); ?>" class="px-4 py-2 rounded-xl border border-stone-300 bg-white text-xs font-bold text-stone-700">Next &rarr;</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
