<?php
/**
 * BagHub — User Registration Page
 *
 * Allows new customers to create an account with validation, CSRF protection,
 * duplicate email prevention, password_hash(), and server-assigned 'customer' role.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';

startSession();

if (isLoggedIn()) {
    redirect('index.php');
}

$errors = [];
$formName = '';
$formEmail = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your form session has expired. Please refresh and try again.';
    }

    $formName = trim((string) ($_POST['name'] ?? ''));
    $formEmail = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($formName === '') {
        $errors[] = 'Full name is required.';
    } elseif (strlen($formName) < 2 || strlen($formName) > 120) {
        $errors[] = 'Full name must be between 2 and 120 characters.';
    }

    if ($formEmail === '') {
        $errors[] = 'Email address is required.';
    } elseif (strlen($formEmail) > 191 || filter_var($formEmail, FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Please enter a valid email address.';
    }

    if ($password === '') {
        $errors[] = 'Password is required.';
    } elseif (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must include at least one letter and one number.';
    }

    if ($confirmPassword === '') {
        $errors[] = 'Please confirm your password.';
    } elseif ($password !== $confirmPassword) {
        $errors[] = 'Password and confirmation password do not match.';
    }

    if (empty($errors)) {
        if (!($pdo instanceof PDO)) {
            $errors[] = $dbConnectionError ?? 'Database service is unavailable. Please try again later.';
        } else {
            try {
                $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
                $checkStmt->execute([':email' => $formEmail]);

                if ($checkStmt->fetch()) {
                    $errors[] = 'An account with this email address already exists.';
                } else {
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                    // Always assign the standard non-admin role server-side
                    $insertStmt = $pdo->prepare("
                        INSERT INTO users (name, email, password, role)
                        VALUES (:name, :email, :password, 'customer')
                    ");
                    $insertStmt->execute([
                        ':name'     => $formName,
                        ':email'    => $formEmail,
                        ':password' => $passwordHash,
                    ]);

                    setFlash('success', 'Registration successful! Please sign in with your new account.');
                    redirect('login.php');
                }
            } catch (PDOException $e) {
                error_log('[BagHub Register Error] ' . $e->getMessage());
                $errors[] = 'Unable to complete registration right now. Please try again.';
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
    <title>Create Account — BagHub</title>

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
                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-amber-50 border border-amber-200/70 text-[11px] font-bold uppercase tracking-widest text-amber-800">
                        Join BagHub
                    </span>
                    <h1 class="mt-4 text-2xl sm:text-3xl font-extrabold tracking-tight text-stone-900">
                        Create Your Account
                    </h1>
                    <p class="mt-2 text-sm text-stone-500">
                        Sign up to manage your wishlist, saved bags, and future orders.
                    </p>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="mt-6 rounded-2xl bg-rose-50 border border-rose-200 p-4 text-xs font-semibold text-rose-800 space-y-1.5" role="alert">
                        <?php foreach ($errors as $err): ?>
                            <p>&bull; <?php echo e($err); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?php echo e(baseUrl('register.php')); ?>" class="mt-6 space-y-4" novalidate>
                    <?php echo csrfField(); ?>

                    <div>
                        <label for="register-name" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                            Full Name
                        </label>
                        <input type="text"
                               id="register-name"
                               name="name"
                               value="<?php echo e($formName); ?>"
                               required
                               maxlength="120"
                               autocomplete="name"
                               placeholder="e.g. Aarav Mehta"
                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                    </div>

                    <div>
                        <label for="register-email" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                            Email Address
                        </label>
                        <input type="email"
                               id="register-email"
                               name="email"
                               value="<?php echo e($formEmail); ?>"
                               required
                               maxlength="191"
                               autocomplete="email"
                               placeholder="you@example.com"
                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                    </div>

                    <div>
                        <label for="register-password" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                            Password
                        </label>
                        <input type="password"
                               id="register-password"
                               name="password"
                               required
                               minlength="8"
                               autocomplete="new-password"
                               placeholder="Minimum 8 characters"
                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                        <p class="mt-1.5 text-[11px] font-medium text-stone-400">
                            At least 8 characters, including at least one letter and one number.
                        </p>
                    </div>

                    <div>
                        <label for="register-confirm-password" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                            Confirm Password
                        </label>
                        <input type="password"
                               id="register-confirm-password"
                               name="confirm_password"
                               required
                               minlength="8"
                               autocomplete="new-password"
                               placeholder="Re-enter your password"
                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                    </div>

                    <button type="submit"
                            class="w-full mt-2 py-3.5 px-6 rounded-xl bg-stone-900 text-white text-sm font-bold tracking-wide hover:bg-amber-700 transition-colors cursor-pointer shadow-sm">
                        Register
                    </button>
                </form>

                <p class="mt-6 pt-6 border-t border-stone-100 text-center text-xs font-medium text-stone-500">
                    Already have a BagHub account?
                    <a href="<?php echo e(baseUrl('login.php')); ?>" class="font-bold text-amber-700 hover:text-amber-800 underline underline-offset-4 ml-1">
                        Login here
                    </a>
                </p>
            </div>
        </div>
    </main>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
