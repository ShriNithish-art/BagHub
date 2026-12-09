<?php
/**
 * BagHub Admin Store Management Helpers
 *
 * Dashboard statistics, product CRUD & safe image upload,
 * category CRUD & safe reassignment/deletion, and customer listing.
 */

declare(strict_types=1);

/**
 * Computes all KPI metrics and overview lists for the Admin Dashboard.
 * Never counts unpaid COD orders as collected revenue.
 *
 * @return array<string, mixed>
 */
function getAdminDashboardStats(PDO $pdo, int $lowStockThreshold = 5): array
{
    $totalCustomers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();
    $totalProducts = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    $totalCategories = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();

    $lowStockStmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE stock <= :threshold');
    $lowStockStmt->execute([':threshold' => $lowStockThreshold]);
    $lowStockCount = (int) $lowStockStmt->fetchColumn();

    $statusCounts = [
        'Pending'    => 0,
        'Confirmed'  => 0,
        'Processing' => 0,
        'Shipped'    => 0,
        'Delivered'  => 0,
        'Cancelled'  => 0,
    ];
    $totalOrders = 0;

    foreach ($pdo->query('SELECT status, COUNT(*) AS cnt FROM orders GROUP BY status') as $row) {
        $st = (string) $row['status'];
        $cnt = (int) $row['cnt'];
        $totalOrders += $cnt;
        if (array_key_exists($st, $statusCounts)) {
            $statusCounts[$st] = $cnt;
        }
    }

    // Collected COD revenue: strictly Paid & non-cancelled COD orders
    $codCollectedRow = $pdo->query("
        SELECT COALESCE(SUM(total), 0) AS amount, COUNT(*) AS cnt
        FROM orders
        WHERE payment_method = 'COD'
          AND payment_status = 'Paid'
          AND status <> 'Cancelled'
    ")->fetch();

    // Pending COD amount: strictly Pending & non-cancelled COD orders (not revenue)
    $codPendingRow = $pdo->query("
        SELECT COALESCE(SUM(total), 0) AS amount, COUNT(*) AS cnt
        FROM orders
        WHERE payment_method = 'COD'
          AND payment_status = 'Pending'
          AND status <> 'Cancelled'
    ")->fetch();

    $recentOrders = $pdo->query('
        SELECT
            o.id,
            o.total,
            o.status,
            o.payment_method,
            o.payment_status,
            o.created_at,
            u.name AS customer_name,
            u.email AS customer_email
        FROM orders o
        INNER JOIN users u ON u.id = o.user_id
        ORDER BY o.created_at DESC, o.id DESC
        LIMIT 6
    ')->fetchAll();

    $recentCustomers = $pdo->query("
        SELECT id, name, email, created_at
        FROM users
        WHERE role = 'customer'
        ORDER BY created_at DESC, id DESC
        LIMIT 6
    ")->fetchAll();

    $lowStockListStmt = $pdo->prepare('
        SELECT
            p.id,
            p.name,
            p.stock,
            p.price,
            p.discount,
            p.image,
            c.name AS category_name
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id
        WHERE p.stock <= :threshold
        ORDER BY p.stock ASC, p.id ASC
        LIMIT 8
    ');
    $lowStockListStmt->execute([':threshold' => $lowStockThreshold]);
    $lowStockProducts = $lowStockListStmt->fetchAll();

    return [
        'total_customers'      => $totalCustomers,
        'total_products'       => $totalProducts,
        'total_categories'     => $totalCategories,
        'low_stock_count'      => $lowStockCount,
        'total_orders'         => $totalOrders,
        'status_counts'        => $statusCounts,
        'collected_cod_amount' => round((float) ($codCollectedRow['amount'] ?? 0), 2),
        'collected_cod_count'  => (int) ($codCollectedRow['cnt'] ?? 0),
        'pending_cod_amount'   => round((float) ($codPendingRow['amount'] ?? 0), 2),
        'pending_cod_count'    => (int) ($codPendingRow['cnt'] ?? 0),
        'recent_orders'        => $recentOrders,
        'recent_customers'     => $recentCustomers,
        'low_stock_products'   => $lowStockProducts,
    ];
}

/**
 * Fetches paginated admin product list with search and category filtering.
 *
 * @return array{products: array<int, array<string, mixed>>, total: int, page: int, total_pages: int}
 */
function getAdminProductsPaginated(
    PDO $pdo,
    string $search = '',
    int $categoryId = 0,
    int $page = 1,
    int $perPage = 12
): array {
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));

    $where = [];
    $params = [];

    if ($categoryId > 0) {
        $where[] = 'p.category_id = :category_id';
        $params[':category_id'] = $categoryId;
    }

    $trimmedSearch = trim($search);
    if ($trimmedSearch !== '') {
        $like = '%' . addcslashes($trimmedSearch, '%_\\') . '%';
        $where[] = '(p.name LIKE :s_name OR p.description LIKE :s_desc OR c.name LIKE :s_cat)';
        $params[':s_name'] = $like;
        $params[':s_desc'] = $like;
        $params[':s_cat'] = $like;
    }

    $whereSql = !empty($where) ? ' WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $pdo->prepare('
        SELECT COUNT(*)
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id
    ' . $whereSql);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare('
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
            c.name AS category_name
        FROM products p
        INNER JOIN categories c ON c.id = p.category_id
    ' . $whereSql . '
        ORDER BY p.id DESC
        LIMIT :limit OFFSET :offset
    ');
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'products'    => $stmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'total_pages' => $totalPages,
    ];
}

/**
 * Fetches a single product by ID for admin editing.
 *
 * @return array<string, mixed>|null
 */
function getAdminProductById(PDO $pdo, int $productId): ?array
{
    if ($productId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $productId]);
    $row = $stmt->fetch();

    return $row ?: null;
}

/**
 * Validates and safely stores an uploaded product image inside assets/images/products/.
 *
 * @param array<string, mixed> $file
 * @return array{ok: bool, path: ?string, message: string}
 */
function handleProductImageUpload(array $file, string $productName = 'bag'): array
{
    $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'message' => ''];
    }

    if ($errorCode !== UPLOAD_ERR_OK) {
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE   => 'Uploaded image exceeds the server size limit.',
            UPLOAD_ERR_FORM_SIZE  => 'Uploaded image exceeds the form size limit.',
            UPLOAD_ERR_PARTIAL    => 'The image was only partially uploaded. Please try again.',
            UPLOAD_ERR_NO_TMP_DIR => 'Server temporary upload folder is missing.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write uploaded image to disk.',
            UPLOAD_ERR_EXTENSION  => 'Image upload was stopped by a server extension.',
        ];
        return [
            'ok'      => false,
            'path'    => null,
            'message' => $errorMessages[$errorCode] ?? 'Image upload failed due to an unexpected error.',
        ];
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);

    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return ['ok' => false, 'path' => null, 'message' => 'Invalid uploaded image file.'];
    }

    if ($size <= 0 || $size > 3 * 1024 * 1024) {
        return ['ok' => false, 'path' => null, 'message' => 'Product image must be between 1 byte and 3 MB.'];
    }

    $allowedMimeMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    $detectedMime = '';
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo !== false) {
            $detectedMime = (string) finfo_file($finfo, $tmpName);
            finfo_close($finfo);
        }
    }

    $imageInfo = @getimagesize($tmpName);
    if ($imageInfo === false) {
        return ['ok' => false, 'path' => null, 'message' => 'Uploaded file is not a valid image.'];
    }

    $mimeToCheck = $detectedMime !== '' ? $detectedMime : (string) ($imageInfo['mime'] ?? '');
    if (!isset($allowedMimeMap[$mimeToCheck])) {
        return ['ok' => false, 'path' => null, 'message' => 'Only JPG, PNG, and WEBP images are allowed.'];
    }

    $ext = $allowedMimeMap[$mimeToCheck];
    $slug = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $productName));
    $slug = trim($slug, '-');
    if ($slug === '') {
        $slug = 'product';
    }
    $slug = substr($slug, 0, 40);

    $filename = sprintf('prod-%s-%s.%s', $slug, bin2hex(random_bytes(5)), $ext);
    $relativeDir = 'assets/images/products';
    $projectRoot = realpath(__DIR__ . '/../..');
    if ($projectRoot === false) {
        return ['ok' => false, 'path' => null, 'message' => 'Server project directory error.'];
    }

    $targetDir = $projectRoot . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'products';
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'path' => null, 'message' => 'Unable to access product image directory.'];
    }

    $targetPath = $targetDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmpName, $targetPath)) {
        return ['ok' => false, 'path' => null, 'message' => 'Failed to save uploaded product image.'];
    }

    return [
        'ok'      => true,
        'path'    => $relativeDir . '/' . $filename,
        'message' => '',
    ];
}

/**
 * Validates product input fields for creation and editing.
 *
 * @param array<string, mixed> $input
 * @return array{errors: array<int, string>, data: array<string, mixed>}
 */
function validateAdminProductInput(PDO $pdo, array $input): array
{
    $errors = [];

    $name = trim((string) ($input['name'] ?? ''));
    $description = trim((string) ($input['description'] ?? ''));
    $rawCategory = filter_var($input['category_id'] ?? null, FILTER_VALIDATE_INT);
    $categoryId = ($rawCategory !== false && $rawCategory !== null && $rawCategory > 0) ? $rawCategory : 0;

    $rawPrice = trim((string) ($input['price'] ?? ''));
    $rawDiscount = trim((string) ($input['discount'] ?? '0'));
    $rawStock = filter_var($input['stock'] ?? null, FILTER_VALIDATE_INT);
    $isFeatured = isset($input['is_featured']) && (string) $input['is_featured'] === '1' ? 1 : 0;

    if ($name === '' || strlen($name) < 2 || strlen($name) > 180) {
        $errors[] = 'Product name must be between 2 and 180 characters.';
    }

    if ($description === '' || strlen($description) < 10) {
        $errors[] = 'Product description must be at least 10 characters.';
    }

    if ($categoryId <= 0) {
        $errors[] = 'Please select a valid category.';
    } else {
        $catStmt = $pdo->prepare('SELECT id FROM categories WHERE id = :id LIMIT 1');
        $catStmt->execute([':id' => $categoryId]);
        if (!$catStmt->fetch()) {
            $errors[] = 'Selected category does not exist.';
        }
    }

    if (!is_numeric($rawPrice) || (float) $rawPrice < 0) {
        $errors[] = 'Price must be a valid non-negative number.';
    }

    if ($rawDiscount === '') {
        $rawDiscount = '0';
    }
    if (!is_numeric($rawDiscount) || (float) $rawDiscount < 0 || (float) $rawDiscount > 100) {
        $errors[] = 'Discount percentage must be between 0 and 100.';
    }

    if ($rawStock === false || $rawStock === null || $rawStock < 0) {
        $errors[] = 'Stock quantity must be a whole number of 0 or more.';
    }

    return [
        'errors' => $errors,
        'data'   => [
            'category_id' => $categoryId,
            'name'        => $name,
            'description' => $description,
            'price'       => round((float) $rawPrice, 2),
            'discount'    => round((float) $rawDiscount, 2),
            'stock'       => (int) ($rawStock === false || $rawStock === null ? 0 : $rawStock),
            'is_featured' => $isFeatured,
        ],
    ];
}

/**
 * Safely deletes an admin-uploaded product image (never touches original seeded images).
 */
function deleteAdminUploadedImageIfUnused(PDO $pdo, string $imagePath, int $excludeProductId = 0): void
{
    $clean = str_replace('\\', '/', ltrim(trim($imagePath), '/'));
    if (strpos($clean, 'assets/images/products/prod-') !== 0) {
        return;
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE image = :image AND id <> :id');
    $stmt->execute([
        ':image' => $clean,
        ':id'    => $excludeProductId,
    ]);
    if ((int) $stmt->fetchColumn() > 0) {
        return;
    }

    $projectRoot = realpath(__DIR__ . '/../..');
    if ($projectRoot === false) {
        return;
    }

    $fullPath = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
    $resolved = realpath($fullPath);
    if ($resolved !== false && is_file($resolved)) {
        @unlink($resolved);
    }
}

/**
 * Creates a new product record.
 *
 * @param array<string, mixed> $data
 * @return array{ok: bool, message: string, product_id: int}
 */
function createAdminProduct(PDO $pdo, array $data, string $imagePath): array
{
    $dupStmt = $pdo->prepare('SELECT id FROM products WHERE LOWER(name) = LOWER(:name) LIMIT 1');
    $dupStmt->execute([':name' => $data['name']]);
    if ($dupStmt->fetch()) {
        return ['ok' => false, 'message' => 'A product with that name already exists.', 'product_id' => 0];
    }

    $stmt = $pdo->prepare('
        INSERT INTO products (category_id, name, description, price, discount, stock, image, is_featured)
        VALUES (:category_id, :name, :description, :price, :discount, :stock, :image, :is_featured)
    ');
    $stmt->execute([
        ':category_id' => $data['category_id'],
        ':name'        => $data['name'],
        ':description' => $data['description'],
        ':price'       => $data['price'],
        ':discount'    => $data['discount'],
        ':stock'       => $data['stock'],
        ':image'       => $imagePath,
        ':is_featured' => $data['is_featured'],
    ]);

    return [
        'ok'         => true,
        'message'    => sprintf('Product "%s" created successfully.', $data['name']),
        'product_id' => (int) $pdo->lastInsertId(),
    ];
}

/**
 * Updates an existing product record while preserving its image if none was uploaded.
 *
 * @param array<string, mixed> $data
 * @return array{ok: bool, message: string}
 */
function updateAdminProduct(PDO $pdo, int $productId, array $data, ?string $newImagePath = null): array
{
    $existing = getAdminProductById($pdo, $productId);
    if ($existing === null) {
        return ['ok' => false, 'message' => 'Product not found.'];
    }

    $dupStmt = $pdo->prepare('SELECT id FROM products WHERE LOWER(name) = LOWER(:name) AND id <> :id LIMIT 1');
    $dupStmt->execute([
        ':name' => $data['name'],
        ':id'   => $productId,
    ]);
    if ($dupStmt->fetch()) {
        return ['ok' => false, 'message' => 'Another product with that name already exists.'];
    }

    $finalImage = $newImagePath !== null ? $newImagePath : (string) $existing['image'];

    $stmt = $pdo->prepare('
        UPDATE products
        SET category_id = :category_id,
            name = :name,
            description = :description,
            price = :price,
            discount = :discount,
            stock = :stock,
            image = :image,
            is_featured = :is_featured
        WHERE id = :id
    ');
    $stmt->execute([
        ':category_id' => $data['category_id'],
        ':name'        => $data['name'],
        ':description' => $data['description'],
        ':price'       => $data['price'],
        ':discount'    => $data['discount'],
        ':stock'       => $data['stock'],
        ':image'       => $finalImage,
        ':is_featured' => $data['is_featured'],
        ':id'          => $productId,
    ]);

    if ($newImagePath !== null && (string) $existing['image'] !== $newImagePath) {
        deleteAdminUploadedImageIfUnused($pdo, (string) $existing['image'], $productId);
    }

    return ['ok' => true, 'message' => sprintf('Product "%s" updated successfully.', $data['name'])];
}

/**
 * Safely deletes a product without breaking historical order snapshots.
 *
 * @return array{ok: bool, message: string}
 */
function deleteAdminProduct(PDO $pdo, int $productId): array
{
    if ($productId <= 0) {
        return ['ok' => false, 'message' => 'Invalid product ID.'];
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT id, name, image FROM products WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $productId]);
        $product = $stmt->fetch();

        if (!$product) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Product not found.'];
        }

        // order_items.product_id is ON DELETE SET NULL; historical snapshots remain intact
        $del = $pdo->prepare('DELETE FROM products WHERE id = :id');
        $del->execute([':id' => $productId]);

        $pdo->commit();

        deleteAdminUploadedImageIfUnused($pdo, (string) $product['image'], $productId);

        return ['ok' => true, 'message' => sprintf('Product "%s" deleted. Order snapshots remain preserved.', $product['name'])];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[BagHub DeleteProduct Error] ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Unable to delete product right now.'];
    }
}

/**
 * Fetches all categories along with their current product counts.
 *
 * @return array<int, array<string, mixed>>
 */
function getAdminCategoriesWithCounts(PDO $pdo): array
{
    return $pdo->query('
        SELECT
            c.id,
            c.name,
            c.created_at,
            COUNT(p.id) AS product_count
        FROM categories c
        LEFT JOIN products p ON p.category_id = c.id
        GROUP BY c.id, c.name, c.created_at
        ORDER BY c.id ASC
    ')->fetchAll();
}

/**
 * Creates a new category after validation and duplicate check.
 *
 * @return array{ok: bool, message: string, category_id: int}
 */
function createAdminCategory(PDO $pdo, string $name): array
{
    $cleanName = trim($name);
    if ($cleanName === '' || strlen($cleanName) < 2 || strlen($cleanName) > 100) {
        return ['ok' => false, 'message' => 'Category name must be between 2 and 100 characters.', 'category_id' => 0];
    }

    $dupStmt = $pdo->prepare('SELECT id FROM categories WHERE LOWER(name) = LOWER(:name) LIMIT 1');
    $dupStmt->execute([':name' => $cleanName]);
    if ($dupStmt->fetch()) {
        return ['ok' => false, 'message' => 'A category with this name already exists.', 'category_id' => 0];
    }

    $stmt = $pdo->prepare('INSERT INTO categories (name) VALUES (:name)');
    $stmt->execute([':name' => $cleanName]);

    return [
        'ok'          => true,
        'message'     => sprintf('Category "%s" added.', $cleanName),
        'category_id' => (int) $pdo->lastInsertId(),
    ];
}

/**
 * Updates an existing category name.
 *
 * @return array{ok: bool, message: string}
 */
function updateAdminCategory(PDO $pdo, int $categoryId, string $name): array
{
    if ($categoryId <= 0) {
        return ['ok' => false, 'message' => 'Invalid category ID.'];
    }

    $cleanName = trim($name);
    if ($cleanName === '' || strlen($cleanName) < 2 || strlen($cleanName) > 100) {
        return ['ok' => false, 'message' => 'Category name must be between 2 and 100 characters.'];
    }

    $existsStmt = $pdo->prepare('SELECT id FROM categories WHERE id = :id LIMIT 1');
    $existsStmt->execute([':id' => $categoryId]);
    if (!$existsStmt->fetch()) {
        return ['ok' => false, 'message' => 'Category not found.'];
    }

    $dupStmt = $pdo->prepare('SELECT id FROM categories WHERE LOWER(name) = LOWER(:name) AND id <> :id LIMIT 1');
    $dupStmt->execute([
        ':name' => $cleanName,
        ':id'   => $categoryId,
    ]);
    if ($dupStmt->fetch()) {
        return ['ok' => false, 'message' => 'Another category already uses that name.'];
    }

    $stmt = $pdo->prepare('UPDATE categories SET name = :name WHERE id = :id');
    $stmt->execute([
        ':name' => $cleanName,
        ':id'   => $categoryId,
    ]);

    return ['ok' => true, 'message' => sprintf('Category updated to "%s".', $cleanName)];
}

/**
 * Deletes a category safely, blocking non-empty deletions unless explicitly reassigned.
 *
 * @return array{ok: bool, message: string}
 */
function deleteAdminCategory(PDO $pdo, int $categoryId, int $reassignToCategoryId = 0): array
{
    if ($categoryId <= 0) {
        return ['ok' => false, 'message' => 'Invalid category ID.'];
    }

    try {
        $pdo->beginTransaction();

        $catStmt = $pdo->prepare('SELECT id, name FROM categories WHERE id = :id FOR UPDATE');
        $catStmt->execute([':id' => $categoryId]);
        $category = $catStmt->fetch();

        if (!$category) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Category not found.'];
        }

        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id = :id');
        $countStmt->execute([':id' => $categoryId]);
        $productCount = (int) $countStmt->fetchColumn();

        if ($productCount > 0) {
            if ($reassignToCategoryId <= 0) {
                $pdo->rollBack();
                return [
                    'ok'      => false,
                    'message' => sprintf(
                        'Cannot delete "%s" because it still contains %d product(s). Select a category to reassign its products first.',
                        $category['name'],
                        $productCount
                    ),
                ];
            }

            if ($reassignToCategoryId === $categoryId) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Cannot reassign products to the same category being deleted.'];
            }

            $targetStmt = $pdo->prepare('SELECT id, name FROM categories WHERE id = :tid FOR UPDATE');
            $targetStmt->execute([':tid' => $reassignToCategoryId]);
            $target = $targetStmt->fetch();

            if (!$target) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Selected reassignment category does not exist.'];
            }

            $reassignStmt = $pdo->prepare('UPDATE products SET category_id = :target_id WHERE category_id = :source_id');
            $reassignStmt->execute([
                ':target_id' => $reassignToCategoryId,
                ':source_id' => $categoryId,
            ]);
        }

        $delStmt = $pdo->prepare('DELETE FROM categories WHERE id = :id');
        $delStmt->execute([':id' => $categoryId]);

        $pdo->commit();

        return [
            'ok'      => true,
            'message' => $productCount > 0
                ? sprintf('Reassigned %d product(s) and deleted category "%s".', $productCount, $category['name'])
                : sprintf('Category "%s" deleted.', $category['name']),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[BagHub DeleteCategory Error] ' . $e->getMessage());
        return ['ok' => false, 'message' => 'Unable to delete category right now.'];
    }
}

/**
 * Fetches paginated registered customers with search and order counts.
 * Never selects password hashes or session tokens.
 *
 * @return array{customers: array<int, array<string, mixed>>, total: int, page: int, total_pages: int}
 */
function getAdminCustomersPaginated(
    PDO $pdo,
    string $search = '',
    int $page = 1,
    int $perPage = 15
): array {
    $page = max(1, $page);
    $perPage = max(1, min(100, $perPage));

    $where = ["u.role = 'customer'"];
    $params = [];

    $trimmedSearch = trim($search);
    if ($trimmedSearch !== '') {
        $like = '%' . addcslashes($trimmedSearch, '%_\\') . '%';
        $where[] = '(u.name LIKE :s_name OR u.email LIKE :s_email)';
        $params[':s_name'] = $like;
        $params[':s_email'] = $like;
    }

    $whereSql = ' WHERE ' . implode(' AND ', $where);

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM users u' . $whereSql);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare("
        SELECT
            u.id,
            u.name,
            u.email,
            u.created_at,
            COUNT(o.id) AS order_count,
            COALESCE(SUM(CASE WHEN o.status <> 'Cancelled' THEN o.total ELSE 0 END), 0) AS total_spent
        FROM users u
        LEFT JOIN orders o ON o.user_id = u.id
    " . $whereSql . '
        GROUP BY u.id, u.name, u.email, u.created_at
        ORDER BY u.created_at DESC, u.id DESC
        LIMIT :limit OFFSET :offset
    ');
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'customers'   => $stmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'total_pages' => $totalPages,
    ];
}
