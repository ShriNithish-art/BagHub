<?php
/**
 * BagHub Common Helper Functions
 *
 * Shared utilities for sessions, escaping, URLs, formatting, and flash messages.
 */

declare(strict_types=1);

/**
 * Starts a PHP session safely with secure cookie defaults.
 */
function startSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Escapes output safely for HTML contexts.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Computes the project base URL path dynamically.
 */
function baseUrl(string $path = ''): string
{
    $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
    $baseDir = '';

    if ($scriptName !== '') {
        $dir = str_replace('\\', '/', dirname($scriptName));
        if (preg_match('#^(.*?/baghub)(?:/.*)?$#i', $dir, $matches)) {
            $baseDir = $matches[1];
        } else {
            $baseDir = rtrim($dir, '/');
        }
    }

    $cleanPath = ltrim($path, '/');
    if ($cleanPath === '') {
        return $baseDir !== '' ? $baseDir . '/' : '/';
    }

    return ($baseDir !== '' ? $baseDir : '') . '/' . $cleanPath;
}

/**
 * Builds a URL for static assets inside /assets.
 */
function assetUrl(string $path): string
{
    return baseUrl('assets/' . ltrim($path, '/'));
}

/**
 * Resolves a product image path to a valid URL if the file exists locally.
 * Returns null when the image path is empty, invalid, or missing on disk.
 */
function resolveProductImage(?string $imagePath): ?string
{
    $rawPath = trim((string) $imagePath);
    if ($rawPath === '') {
        return null;
    }

    $normalized = str_replace('\\', '/', ltrim($rawPath, '/'));
    if (strpos($normalized, '..') !== false) {
        return null;
    }

    $projectRoot = realpath(__DIR__ . '/..');
    if ($projectRoot === false) {
        return null;
    }

    $fullPath = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    $resolvedFile = realpath($fullPath);

    if ($resolvedFile === false || !is_file($resolvedFile)) {
        return null;
    }

    $prefix = $projectRoot . DIRECTORY_SEPARATOR;
    $isInsideRoot = DIRECTORY_SEPARATOR === '\\'
        ? stripos($resolvedFile, $prefix) === 0
        : strpos($resolvedFile, $prefix) === 0;

    if (!$isInsideRoot) {
        return null;
    }

    return baseUrl($normalized);
}

/**
 * Truncates text cleanly without breaking UTF-8 characters.
 */
function truncateText(string $text, int $limit = 95): string
{
    $trimmed = trim($text);
    if ($limit <= 0) {
        return '';
    }

    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($trimmed, 'UTF-8') <= $limit) {
            return $trimmed;
        }
        return rtrim(mb_substr($trimmed, 0, $limit, 'UTF-8')) . '...';
    }

    if (strlen($trimmed) <= $limit) {
        return $trimmed;
    }

    return rtrim(substr($trimmed, 0, $limit)) . '...';
}

/**
 * Formats a numeric amount as currency.
 */
function formatPrice(float $amount): string
{
    return '₹' . number_format($amount, 2);
}

/**
 * Calculates the final price after applying a percentage discount.
 */
function calculateDiscountedPrice(float $price, float $discount): float
{
    $clampedDiscount = max(0.0, min(100.0, $discount));
    $finalPrice = $price - ($price * ($clampedDiscount / 100.0));

    return round($finalPrice, 2);
}

/**
 * Stores a one-time flash message in the session.
 */
function setFlash(string $type, string $message): void
{
    startSession();
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Retrieves and clears the current flash message, if any.
 *
 * @return array{type: string, message: string}|null
 */
function getFlash(): ?array
{
    startSession();
    if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);

    return $flash;
}

/**
 * Redirects to a relative project path and halts execution.
 */
function redirect(string $path): void
{
    header('Location: ' . baseUrl($path));
    exit;
}

/**
 * Checks whether a user is currently authenticated in session.
 */
function isLoggedIn(): bool
{
    startSession();
    return isset($_SESSION['user']['id']) && (int) $_SESSION['user']['id'] > 0;
}

/**
 * Returns the authenticated user session payload, or null if guest.
 *
 * @return array<string, mixed>|null
 */
function currentUser(): ?array
{
    startSession();
    if (!isLoggedIn()) {
        return null;
    }

    return is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

/**
 * Checks whether the currently authenticated user has the admin role.
 */
function isAdmin(): bool
{
    $user = currentUser();
    return $user !== null && (($user['role'] ?? '') === 'admin');
}

/**
 * Stores authenticated user details in the session and regenerates the session ID.
 *
 * @param array<string, mixed> $userRow
 */
function loginUserSession(array $userRow): void
{
    startSession();
    session_regenerate_id(true);

    $_SESSION['user'] = [
        'id'    => (int) $userRow['id'],
        'name'  => (string) $userRow['name'],
        'email' => (string) $userRow['email'],
        'role'  => (string) $userRow['role'],
    ];

    unset($_SESSION['csrf_token']);
}

/**
 * Destroys the authenticated session and clears the session cookie securely.
 */
function logoutUserSession(): void
{
    startSession();

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?: '/',
                'domain'   => $params['domain'] ?? '',
                'secure'   => (bool) ($params['secure'] ?? false),
                'httponly' => (bool) ($params['httponly'] ?? true),
                'samesite' => $params['samesite'] ?? 'Lax',
            ]
        );
    }

    session_destroy();
}

/**
 * Sanitizes a local relative redirect target to prevent open redirects.
 */
function sanitizeLocalRedirect(?string $target, string $default = 'index.php'): string
{
    $raw = trim((string) $target);
    if ($raw === '') {
        return $default;
    }

    if (preg_match('/[\r\n]/', $raw)) {
        return $default;
    }

    if (strpos($raw, '\\') !== false || strpos($raw, '//') === 0 || strpos($raw, '://') !== false) {
        return $default;
    }

    // Strip leading /baghub/ prefix if provided so baseUrl() builds a clean relative URL
    $clean = ltrim($raw, '/');
    if (stripos($clean, 'baghub/') === 0) {
        $clean = substr($clean, 7);
    }

    if ($clean === '' || strpos($clean, '..') !== false) {
        return $default;
    }

    if (!preg_match('/^[a-zA-Z0-9_\/.\-?=&%]+$/', $clean)) {
        return $default;
    }

    return $clean;
}

/**
 * Enforces authentication on protected customer pages.
 */
function requireLogin(string $loginPath = 'login.php', ?string $returnTo = null): void
{
    if (!isLoggedIn()) {
        setFlash('error', 'Please sign in to continue.');
        $target = $loginPath;
        if ($returnTo !== null) {
            $safeReturn = sanitizeLocalRedirect($returnTo, '');
            if ($safeReturn !== '') {
                $target .= (strpos($loginPath, '?') !== false ? '&' : '?') . 'redirect=' . rawurlencode($safeReturn);
            }
        }
        redirect($target);
    }
}

/**
 * Enforces administrator authorization on admin-only pages.
 */
function requireAdmin(string $loginPath = 'login.php'): void
{
    requireLogin($loginPath);

    if (!isAdmin()) {
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Access Denied — BagHub</title></head><body style="font-family:sans-serif;background:#fafaf9;color:#1c1917;padding:3rem;text-align:center;"><h1>403 &mdash; Access Denied</h1><p>Administrator privileges are required to access this page.</p><p><a href="' . e(baseUrl('index.php')) . '">Return to BagHub Home</a></p></body></html>';
        exit;
    }
}

/**
 * Returns or initializes the per-session CSRF token.
 */
function getCsrfToken(): string
{
    startSession();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Renders a hidden CSRF token input field for HTML forms.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(getCsrfToken()) . '">';
}

/**
 * Validates a submitted CSRF token against the session token.
 */
function verifyCsrfToken(?string $token): bool
{
    startSession();
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '' || !is_string($token) || $token === '') {
        return false;
    }

    return hash_equals($sessionToken, $token);
}

/**
 * Returns total quantity of items currently in the logged-in user's persistent cart.
 * Always returns 0 for logged-out visitors.
 */
function getCartCount(?PDO $pdo = null): int
{
    startSession();
    $user = currentUser();
    if ($user === null) {
        return 0;
    }

    $userId = (int) ($user['id'] ?? 0);
    if ($userId <= 0) {
        return 0;
    }

    try {
        if (!($pdo instanceof PDO)) {
            if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
                $pdo = $GLOBALS['pdo'];
            } elseif (function_exists('getDbConnection')) {
                $pdo = getDbConnection();
            } else {
                $dbFile = __DIR__ . '/../config/database.php';
                if (is_file($dbFile)) {
                    require_once $dbFile;
                    if (function_exists('getDbConnection')) {
                        $pdo = getDbConnection();
                    }
                }
            }
        }

        if (!($pdo instanceof PDO)) {
            return 0;
        }

        $stmt = $pdo->prepare('
            SELECT COALESCE(SUM(ci.quantity), 0) AS total_qty
            FROM cart_items ci
            INNER JOIN carts c ON c.id = ci.cart_id
            WHERE c.user_id = :user_id
        ');
        $stmt->execute([':user_id' => $userId]);
        $row = $stmt->fetch();

        return max(0, (int) ($row['total_qty'] ?? 0));
    } catch (Throwable $e) {
        error_log('[BagHub Cart Count Error] ' . $e->getMessage());
        return 0;
    }
}
