<?php
/**
 * BagHub — User Login Page
 *
 * Authenticates registered users via PDO prepared statements and password_verify(),
 * regenerates the session ID on success, and enforces CSRF protection.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';

startSession();

$redirectTarget = sanitizeLocalRedirect($_GET['redirect'] ?? ($_POST['redirect'] ?? null), 'index.php');

if (isLoggedIn()) {
    redirect($redirectTarget);
}

$errors = [];
$formEmail = '';
$flash = getFlash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your form session has expired. Please refresh and try again.';
    }

    $formEmail = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($formEmail === '') {
        $errors[] = 'Email address is required.';
    } elseif (filter_var($formEmail, FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Please enter a valid email address.';
    }

    if ($password === '') {
        $errors[] = 'Password is required.';
    }

    if (empty($errors)) {
        if (!($pdo instanceof PDO)) {
            $errors[] = $dbConnectionError ?? 'Database service is unavailable. Please try again later.';
        } else {
            try {
                $stmt = $pdo->prepare('
                    SELECT id, name, email, password, role
                    FROM users
                    WHERE email = :email
                    LIMIT 1
                ');
                $stmt->execute([':email' => $formEmail]);
                $userRow = $stmt->fetch();

                if (!$userRow || !password_verify($password, (string) $userRow['password'])) {
                    $errors[] = 'Invalid email address or password.';
                } else {
                    if (password_needs_rehash((string) $userRow['password'], PASSWORD_DEFAULT)) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);
                        $rehashStmt = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
                        $rehashStmt->execute([
                            ':password' => $newHash,
                            ':id'       => (int) $userRow['id'],
                        ]);
                    }

                    loginUserSession($userRow);
                    redirect($redirectTarget);
                }
            } catch (PDOException $e) {
                error_log('[BagHub Login Error] ' . $e->getMessage());
                $errors[] = 'Unable to sign in right now. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — BagHub</title>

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

    <main class="flex-1 flex items-center justify-center px-4 sm:px-6 lg:px-8 py-12 sm:py-16">
        <div class="w-full max-w-md">
            <div class="bg-white rounded-3xl border border-stone-200 p-7 sm:p-10 shadow-sm">
                <div class="text-center">
                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-stone-100 text-[11px] font-bold uppercase tracking-widest text-amber-800">
                        Welcome Back
                    </span>
                    <h1 class="mt-4 text-2xl sm:text-3xl font-extrabold tracking-tight text-stone-900">
                        Sign In to BagHub
                    </h1>
                    <p class="mt-2 text-sm text-stone-500">
                        Enter your credentials to access your account.
                    </p>
                </div>

                <?php if ($flash !== null): ?>
                    <?php
                        $isSuccess = ($flash['type'] ?? '') === 'success';
                        $flashClasses = $isSuccess
                            ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                            : 'bg-amber-50 border-amber-200 text-amber-900';
                    ?>
                    <div class="mt-6 rounded-2xl border p-4 text-xs font-semibold <?php echo $flashClasses; ?>" role="status">
                        <?php echo e($flash['message'] ?? ''); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($errors)): ?>
                    <div class="mt-6 rounded-2xl bg-rose-50 border border-rose-200 p-4 text-xs font-semibold text-rose-800 space-y-1.5" role="alert">
                        <?php foreach ($errors as $err): ?>
                            <p>&bull; <?php echo e($err); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?php echo e(baseUrl('login.php')); ?>" class="mt-6 space-y-4" novalidate>
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="redirect" value="<?php echo e($redirectTarget); ?>">

                    <div>
                        <label for="login-email" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                            Email Address
                        </label>
                        <input type="email"
                               id="login-email"
                               name="email"
                               value="<?php echo e($formEmail); ?>"
                               required
                               maxlength="191"
                               autocomplete="email"
                               placeholder="you@example.com"
                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                    </div>

                    <div>
                        <label for="login-password" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                            Password
                        </label>
                        <input type="password"
                               id="login-password"
                               name="password"
                               required
                               autocomplete="current-password"
                               placeholder="Enter your password"
                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                    </div>

                    <button type="submit"
                            class="w-full mt-2 py-3.5 px-6 rounded-xl bg-stone-900 text-white text-sm font-bold tracking-wide hover:bg-amber-700 transition-colors cursor-pointer shadow-sm">
                        Login
                    </button>
                </form>

                <p class="mt-6 pt-6 border-t border-stone-100 text-center text-xs font-medium text-stone-500">
                    New to BagHub?
                    <a href="<?php echo e(baseUrl('register.php')); ?>" class="font-bold text-amber-700 hover:text-amber-800 underline underline-offset-4 ml-1">
                        Create an account
                    </a>
                </p>
            </div>
        </div>
    </main>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
