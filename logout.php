<?php
/**
 * BagHub — User Logout Handler
 *
 * Securely destroys the authenticated session, expires the session cookie,
 * prevents caching, and redirects to the homepage.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

logoutUserSession();
redirect('index.php');
