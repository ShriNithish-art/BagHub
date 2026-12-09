<?php
/**
 * BagHub Admin — Category Management
 *
 * Allows admins to list, add, edit, and safely delete categories (with explicit
 * product reassignment required before deleting any non-empty category).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/includes/admin_functions.php';

startSession();
requireAdmin('login.php');

$rawEditId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
$editId = ($rawEditId !== false && $rawEditId !== null && $rawEditId > 0) ? $rawEditId : 0;

$formError = null;
$formName = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $formError = 'Your form session has expired. Please refresh and try again.';
    } elseif (!($pdo instanceof PDO)) {
        http_response_code(503);
        $formError = $dbConnectionError ?? 'Database service is unavailable.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'create_category') {
            $res = createAdminCategory($pdo, (string) ($_POST['name'] ?? ''));
            setFlash($res['ok'] ? 'success' : 'error', $res['message']);
            redirect('admin/categories.php');
        } elseif ($action === 'update_category') {
            $rawCid = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
            $cid = ($rawCid !== false && $rawCid !== null && $rawCid > 0) ? $rawCid : 0;
            $res = updateAdminCategory($pdo, $cid, (string) ($_POST['name'] ?? ''));
            setFlash($res['ok'] ? 'success' : 'error', $res['message']);
            redirect('admin/categories.php');
        } elseif ($action === 'delete_category') {
            $rawCid = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
            $cid = ($rawCid !== false && $rawCid !== null && $rawCid > 0) ? $rawCid : 0;
            $rawTarget = filter_var($_POST['reassign_to'] ?? null, FILTER_VALIDATE_INT);
            $targetId = ($rawTarget !== false && $rawTarget !== null && $rawTarget > 0) ? $rawTarget : 0;
            $res = deleteAdminCategory($pdo, $cid, $targetId);
            setFlash($res['ok'] ? 'success' : 'error', $res['message']);
            redirect('admin/categories.php');
        }
    }
}

$categories = [];
$editingCategory = null;
$loadError = null;
$flash = getFlash();

if (!($pdo instanceof PDO)) {
    http_response_code(503);
    $loadError = $dbConnectionError ?? 'Database connection is unavailable.';
} else {
    try {
        $categories = getAdminCategoriesWithCounts($pdo);
        if ($editId > 0) {
            foreach ($categories as $cat) {
                if ((int) $cat['id'] === $editId) {
                    $editingCategory = $cat;
                    $formName = (string) $cat['name'];
                    break;
                }
            }
        }
    } catch (PDOException $e) {
        error_log('[BagHub Admin Categories Error] ' . $e->getMessage());
        $loadError = 'Unable to load categories right now.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Categories — BagHub Admin</title>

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
                <span class="inline-flex items-center px-3 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 text-[11px] font-bold uppercase tracking-widest text-amber-300">
                    Collections
                </span>
                <h1 class="mt-3 text-2xl sm:text-4xl font-extrabold tracking-tight">Manage Categories</h1>
                <p class="mt-2 text-sm text-stone-300">
                    Organize bag collections. Categories with active products require explicit reassignment before deletion.
                </p>
            </div>
        </section>

        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-8">
            <?php if ($formError !== null): ?>
                <div class="px-5 py-4 rounded-2xl bg-rose-50 border border-rose-200 text-sm font-semibold text-rose-800" role="alert">
                    <?php echo e($formError); ?>
                </div>
            <?php elseif ($flash !== null): ?>
                <?php $isSuccess = ($flash['type'] ?? '') === 'success'; ?>
                <div class="px-5 py-4 rounded-2xl border text-sm font-semibold <?php echo $isSuccess ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'; ?>" role="status">
                    <?php echo e($flash['message'] ?? ''); ?>
                </div>
            <?php endif; ?>

            <?php if ($loadError !== null): ?>
                <div class="bg-white rounded-2xl border border-amber-200 p-8 text-center shadow-sm">
                    <h2 class="text-xl font-bold text-stone-900">Unable to Load Categories</h2>
                    <p class="mt-2 text-sm text-stone-600"><?php echo e($loadError); ?></p>
                </div>
            <?php else: ?>
                <!-- Add / Edit Category Form -->
                <div class="bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 shadow-sm">
                    <div class="flex items-center justify-between gap-3 pb-4 border-b border-stone-100">
                        <h2 class="text-lg font-extrabold text-stone-900">
                            <?php echo $editingCategory !== null ? 'Edit Category #' . e((string) $editingCategory['id']) : 'Add New Category'; ?>
                        </h2>
                        <?php if ($editingCategory !== null): ?>
                            <a href="<?php echo e(baseUrl('admin/categories.php')); ?>" class="text-xs font-bold text-stone-600 underline">
                                Cancel Edit
                            </a>
                        <?php endif; ?>
                    </div>

                    <form method="POST" action="<?php echo e(baseUrl('admin/categories.php')); ?>" class="mt-5 flex flex-col sm:flex-row gap-3">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="action" value="<?php echo $editingCategory !== null ? 'update_category' : 'create_category'; ?>">
                        <?php if ($editingCategory !== null): ?>
                            <input type="hidden" name="category_id" value="<?php echo e((string) (int) $editingCategory['id']); ?>">
                        <?php endif; ?>

                        <div class="flex-1">
                            <label for="cat-name" class="sr-only">Category Name</label>
                            <input type="text" id="cat-name" name="name" required maxlength="100"
                                   value="<?php echo e($formName); ?>"
                                   placeholder="Enter category name (e.g. Messenger Bags)"
                                   class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white">
                        </div>
                        <button type="submit"
                                class="px-6 py-3 rounded-xl bg-stone-900 text-white text-xs font-bold uppercase tracking-wider hover:bg-amber-700 transition-colors cursor-pointer shrink-0">
                            <?php echo $editingCategory !== null ? 'Save Category' : 'Add Category'; ?>
                        </button>
                    </form>
                </div>

                <!-- Category Table -->
                <div class="bg-white rounded-3xl border border-stone-200 overflow-hidden shadow-sm">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="bg-stone-50 border-b border-stone-200 text-[11px] font-bold uppercase tracking-wider text-stone-500">
                                    <th class="py-4 px-6">ID</th>
                                    <th class="py-4 px-6">Category Name</th>
                                    <th class="py-4 px-6">Products</th>
                                    <th class="py-4 px-6 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-stone-100">
                                <?php foreach ($categories as $cat): ?>
                                    <?php
                                        $cid = (int) $cat['id'];
                                        $pCount = (int) $cat['product_count'];
                                    ?>
                                    <tr class="hover:bg-stone-50/70">
                                        <td class="py-4 px-6 font-bold text-stone-500">#<?php echo e((string) $cid); ?></td>
                                        <td class="py-4 px-6 font-extrabold text-stone-900"><?php echo e($cat['name']); ?></td>
                                        <td class="py-4 px-6">
                                            <span class="inline-flex items-center px-3 py-1 rounded-full bg-stone-100 text-xs font-bold text-stone-800">
                                                <?php echo e((string) $pCount); ?> <?php echo $pCount === 1 ? 'product' : 'products'; ?>
                                            </span>
                                        </td>
                                        <td class="py-4 px-6 text-right">
                                            <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                                <a href="<?php echo e(baseUrl('admin/categories.php?edit=' . $cid)); ?>"
                                                   class="px-3.5 py-2 rounded-xl border border-stone-300 bg-white text-xs font-bold text-stone-800 hover:bg-stone-100">
                                                    Edit
                                                </a>

                                                <?php if ($pCount === 0): ?>
                                                    <form method="POST" action="<?php echo e(baseUrl('admin/categories.php')); ?>" class="inline">
                                                        <?php echo csrfField(); ?>
                                                        <input type="hidden" name="action" value="delete_category">
                                                        <input type="hidden" name="category_id" value="<?php echo e((string) $cid); ?>">
                                                        <button type="submit"
                                                                onclick="return confirm('Delete empty category <?php echo e($cat['name']); ?>?');"
                                                                class="px-3.5 py-2 rounded-xl border border-rose-200 bg-rose-50 text-xs font-bold text-rose-700 hover:bg-rose-100 cursor-pointer">
                                                            Delete
                                                        </button>
                                                    </form>
                                                <?php elseif (count($categories) > 1): ?>
                                                    <form method="POST" action="<?php echo e(baseUrl('admin/categories.php')); ?>" class="inline-flex items-center gap-1.5">
                                                        <?php echo csrfField(); ?>
                                                        <input type="hidden" name="action" value="delete_category">
                                                        <input type="hidden" name="category_id" value="<?php echo e((string) $cid); ?>">
                                                        <select name="reassign_to" required aria-label="Reassign products before deletion"
                                                                class="px-2.5 py-2 rounded-xl border border-stone-200 bg-stone-50 text-xs font-semibold">
                                                            <option value="">Reassign to...</option>
                                                            <?php foreach ($categories as $target): ?>
                                                                <?php if ((int) $target['id'] === $cid) continue; ?>
                                                                <option value="<?php echo e((string) (int) $target['id']); ?>"><?php echo e($target['name']); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button type="submit"
                                                                onclick="return confirm('Reassign all <?php echo e((string) $pCount); ?> product(s) and delete <?php echo e($cat['name']); ?>?');"
                                                                class="px-3 py-2 rounded-xl border border-rose-200 bg-rose-50 text-xs font-bold text-rose-700 hover:bg-rose-100 cursor-pointer">
                                                            Reassign &amp; Delete
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/../includes/footer.php'; ?>

</body>
</html>
