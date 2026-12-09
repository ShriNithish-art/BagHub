<?php
/**
 * BagHub — Checkout Page
 *
 * Authenticated customer checkout with server-side cart/price recalculation,
 * Indian delivery address validation, modular payment selection (COD active,
 * UPI/Card/Net Banking Coming Soon), CSRF & idempotency protection, and
 * transactional order placement.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/cart_functions.php';
require_once __DIR__ . '/includes/checkout_functions.php';

startSession();
requireLogin('login.php', 'checkout.php');

$user = currentUser();
$userId = (int) ($user['id'] ?? 0);

$paymentMethods = getPaymentMethods();
$errors = [];
$loadError = null;

// Pre-fill form defaults from authenticated user account
$formData = [
    'name'           => (string) ($user['name'] ?? ''),
    'email'          => (string) ($user['email'] ?? ''),
    'phone'          => '',
    'address'        => '',
    'city'           => '',
    'state'          => '',
    'pincode'        => '',
    'payment_method' => 'COD',
];

$cartItems = [];
$cartSubtotal = 0.0;
$totalItemsQty = 0;
$hasStockIssues = false;

if (!($pdo instanceof PDO)) {
    http_response_code(503);
    $loadError = $dbConnectionError ?? 'Database connection is unavailable.';
} else {
    try {
        $cartItems = getUserCartItems($pdo, $userId);
        foreach ($cartItems as $item) {
            $cartSubtotal += (float) $item['line_total'];
            $totalItemsQty += (int) $item['quantity'];
            if (!empty($item['is_unavailable']) || !empty($item['exceeds_stock'])) {
                $hasStockIssues = true;
            }
        }
        $cartSubtotal = round($cartSubtotal, 2);
    } catch (PDOException $e) {
        error_log('[BagHub Checkout Load Error] ' . $e->getMessage());
        $loadError = 'Unable to load checkout details right now. Please try again shortly.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $loadError === null) {
    $submittedMethod = strtoupper(trim((string) ($_POST['payment_method'] ?? '')));
    $formData['name'] = trim((string) ($_POST['name'] ?? ''));
    $formData['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
    $formData['phone'] = trim((string) ($_POST['phone'] ?? ''));
    $formData['address'] = trim((string) ($_POST['address'] ?? ''));
    $formData['city'] = trim((string) ($_POST['city'] ?? ''));
    $formData['state'] = trim((string) ($_POST['state'] ?? ''));
    $formData['pincode'] = trim((string) ($_POST['pincode'] ?? ''));
    $formData['payment_method'] = $submittedMethod !== '' ? $submittedMethod : 'COD';

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $errors[] = 'Your form session has expired. Please refresh the page and try again.';
    } elseif (!verifyCheckoutToken($_POST['checkout_token'] ?? null)) {
        http_response_code(409);
        $errors[] = 'This checkout form has already been submitted or expired. Please review your cart and try again.';
    } elseif (empty($cartItems)) {
        setFlash('error', 'Your cart is empty. Add products before checking out.');
        redirect('cart.php');
    } elseif (!isPaymentMethodEnabled($submittedMethod)) {
        http_response_code(400);
        $errors[] = 'Invalid or unavailable payment method selected. Only Cash on Delivery is currently supported.';
    } else {
        $validation = validateDeliveryDetails($_POST);
        if (!empty($validation['errors'])) {
            $errors = $validation['errors'];
        } else {
            $orderResult = placeCodOrder($pdo, $userId, $validation['data'], $submittedMethod);
            if ($orderResult['ok']) {
                consumeCheckoutToken();
                redirect('order_success.php?order_id=' . (int) $orderResult['order_id']);
            } else {
                $errors[] = $orderResult['message'];
                // Refresh cart state in case stock changed
                $cartItems = getUserCartItems($pdo, $userId);
                $cartSubtotal = 0.0;
                $totalItemsQty = 0;
                $hasStockIssues = false;
                foreach ($cartItems as $item) {
                    $cartSubtotal += (float) $item['line_total'];
                    $totalItemsQty += (int) $item['quantity'];
                    if (!empty($item['is_unavailable']) || !empty($item['exceeds_stock'])) {
                        $hasStockIssues = true;
                    }
                }
                $cartSubtotal = round($cartSubtotal, 2);
            }
        }
    }
} elseif ($loadError === null && empty($cartItems)) {
    setFlash('error', 'Your cart is empty. Add bags before proceeding to checkout.');
    redirect('cart.php');
}

$checkoutToken = getCheckoutToken();
$finalTotal = $cartSubtotal;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout — BagHub</title>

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
        <!-- Breadcrumb Bar -->
        <div class="bg-white border-b border-stone-200">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5">
                <nav aria-label="Breadcrumb" class="flex items-center gap-2 text-xs font-semibold text-stone-500">
                    <a href="<?php echo e(baseUrl('index.php')); ?>" class="hover:text-stone-900 transition-colors">Home</a>
                    <span class="text-stone-300" aria-hidden="true">/</span>
                    <a href="<?php echo e(baseUrl('cart.php')); ?>" class="hover:text-stone-900 transition-colors">Cart</a>
                    <span class="text-stone-300" aria-hidden="true">/</span>
                    <span class="text-stone-900" aria-current="page">Checkout</span>
                </nav>
            </div>
        </div>

        <!-- Header Banner -->
        <section class="relative overflow-hidden bg-stone-950 text-white">
            <div class="absolute inset-0 bg-[radial-gradient(circle_at_top_right,_rgba(180,83,9,0.28),_transparent_55%)]"></div>
            <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
                <span class="inline-flex items-center px-3 py-1 rounded-full bg-white/10 border border-white/15 text-[11px] font-semibold uppercase tracking-widest text-amber-300">
                    Secure Checkout
                </span>
                <h1 class="mt-3 text-2xl sm:text-4xl font-extrabold tracking-tight">
                    Delivery &amp; Payment
                </h1>
                <p class="mt-2 text-sm text-stone-300">
                    Complete your delivery address and confirm your Cash on Delivery order.
                </p>
            </div>
        </section>

        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
            <?php if ($loadError !== null): ?>
                <div class="bg-white rounded-2xl border border-amber-200 p-8 sm:p-12 text-center shadow-sm">
                    <h2 class="text-xl font-bold text-stone-900">Checkout Unavailable</h2>
                    <p class="mt-2 text-sm text-stone-600"><?php echo e($loadError); ?></p>
                </div>
            <?php else: ?>
                <?php if (!empty($errors)): ?>
                    <div class="mb-6 rounded-2xl bg-rose-50 border border-rose-200 p-5 text-xs sm:text-sm font-semibold text-rose-800 space-y-1.5" role="alert">
                        <?php foreach ($errors as $err): ?>
                            <p>&bull; <?php echo e($err); ?></p>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ($hasStockIssues): ?>
                    <div class="mb-6 rounded-2xl bg-amber-50 border border-amber-200 p-5 text-xs sm:text-sm font-semibold text-amber-900 flex flex-wrap items-center justify-between gap-3" role="alert">
                        <span>One or more items in your cart exceed current stock or are unavailable. Please update your cart before placing the order.</span>
                        <a href="<?php echo e(baseUrl('cart.php')); ?>" class="font-bold underline underline-offset-4">Return to Cart &rarr;</a>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                    <!-- Left: Delivery Form & Payment Methods -->
                    <div class="lg:col-span-7">
                        <form method="POST" action="<?php echo e(baseUrl('checkout.php')); ?>" class="space-y-6" novalidate>
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="checkout_token" value="<?php echo e($checkoutToken); ?>">

                            <!-- Delivery Information Card -->
                            <div class="bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 shadow-sm">
                                <h2 class="text-lg font-extrabold text-stone-900 pb-4 border-b border-stone-100">
                                    1. Delivery Details
                                </h2>

                                <div class="mt-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div class="sm:col-span-2">
                                        <label for="checkout-name" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                                            Full Name
                                        </label>
                                        <input type="text"
                                               id="checkout-name"
                                               name="name"
                                               value="<?php echo e($formData['name']); ?>"
                                               required
                                               maxlength="120"
                                               placeholder="Recipient full name"
                                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                                    </div>

                                    <div>
                                        <label for="checkout-email" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                                            Email Address
                                        </label>
                                        <input type="email"
                                               id="checkout-email"
                                               name="email"
                                               value="<?php echo e($formData['email']); ?>"
                                               required
                                               maxlength="191"
                                               placeholder="you@example.com"
                                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                                    </div>

                                    <div>
                                        <label for="checkout-phone" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                                            Mobile Number (India)
                                        </label>
                                        <input type="tel"
                                               id="checkout-phone"
                                               name="phone"
                                               value="<?php echo e($formData['phone']); ?>"
                                               required
                                               maxlength="15"
                                               placeholder="10-digit mobile number"
                                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                                    </div>

                                    <div class="sm:col-span-2">
                                        <label for="checkout-address" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                                            Street Address / Landmark
                                        </label>
                                        <textarea id="checkout-address"
                                                  name="address"
                                                  rows="3"
                                                  required
                                                  maxlength="500"
                                                  placeholder="House / Flat No., Building, Street, Area"
                                                  class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all"><?php echo e($formData['address']); ?></textarea>
                                    </div>

                                    <div>
                                        <label for="checkout-city" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                                            City
                                        </label>
                                        <input type="text"
                                               id="checkout-city"
                                               name="city"
                                               value="<?php echo e($formData['city']); ?>"
                                               required
                                               maxlength="100"
                                               placeholder="e.g. Mumbai"
                                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                                    </div>

                                    <div>
                                        <label for="checkout-state" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                                            State
                                        </label>
                                        <input type="text"
                                               id="checkout-state"
                                               name="state"
                                               value="<?php echo e($formData['state']); ?>"
                                               required
                                               maxlength="100"
                                               placeholder="e.g. Maharashtra"
                                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                                    </div>

                                    <div>
                                        <label for="checkout-pincode" class="block text-xs font-bold uppercase tracking-wider text-stone-600 mb-1.5">
                                            Postal / PIN Code
                                        </label>
                                        <input type="text"
                                               id="checkout-pincode"
                                               name="pincode"
                                               value="<?php echo e($formData['pincode']); ?>"
                                               required
                                               maxlength="6"
                                               inputmode="numeric"
                                               placeholder="e.g. 400001"
                                               class="w-full px-4 py-3 rounded-xl border border-stone-200 bg-stone-50 text-sm font-medium text-stone-900 placeholder-stone-400 focus:outline-none focus:ring-2 focus:ring-amber-700/30 focus:border-amber-700 focus:bg-white transition-all">
                                    </div>
                                </div>
                            </div>

                            <!-- Payment Method Selection Card -->
                            <div class="bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 shadow-sm">
                                <h2 class="text-lg font-extrabold text-stone-900 pb-4 border-b border-stone-100">
                                    2. Payment Method
                                </h2>

                                <div class="mt-5 space-y-3">
                                    <?php foreach ($paymentMethods as $code => $method): ?>
                                        <?php
                                            $isEnabled = !empty($method['enabled']);
                                            $isSelected = ($isEnabled && $formData['payment_method'] === $code) || ($isEnabled && $code === 'COD');
                                        ?>
                                        <label class="flex items-start gap-3.5 p-4 rounded-2xl border transition-all <?php echo $isEnabled
                                            ? 'border-amber-700 bg-amber-50/40 cursor-pointer'
                                            : 'border-stone-200 bg-stone-50/80 opacity-65 cursor-not-allowed'; ?>">
                                            <input type="radio"
                                                   name="payment_method"
                                                   value="<?php echo e($code); ?>"
                                                   <?php echo $isSelected ? 'checked' : ''; ?>
                                                   <?php echo !$isEnabled ? 'disabled aria-disabled="true"' : 'required'; ?>
                                                   class="mt-1 h-4 w-4 text-amber-700 border-stone-300 focus:ring-amber-700">
                                            <div class="flex-1">
                                                <div class="flex flex-wrap items-center justify-between gap-2">
                                                    <span class="text-sm font-bold <?php echo $isEnabled ? 'text-stone-900' : 'text-stone-500'; ?>">
                                                        <?php echo e($method['label']); ?>
                                                    </span>
                                                    <?php if ($isEnabled): ?>
                                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold uppercase tracking-wider">
                                                            Available
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-stone-200 text-stone-600 text-[10px] font-bold uppercase tracking-wider">
                                                            Coming Soon
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                                <p class="mt-1 text-xs <?php echo $isEnabled ? 'text-stone-600' : 'text-stone-400'; ?>">
                                                    <?php echo e($method['description']); ?>
                                                </p>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <button type="submit"
                                    <?php echo $hasStockIssues ? 'disabled' : ''; ?>
                                    class="w-full h-14 px-8 rounded-2xl bg-stone-900 text-white text-sm font-extrabold tracking-wide hover:bg-amber-700 disabled:bg-stone-300 disabled:text-stone-500 disabled:cursor-not-allowed transition-colors cursor-pointer shadow-sm">
                                Confirm Order (Cash on Delivery)
                            </button>
                        </form>
                    </div>

                    <!-- Right: Order Summary -->
                    <aside class="lg:col-span-5 bg-white rounded-3xl border border-stone-200 p-6 sm:p-8 shadow-sm lg:sticky lg:top-28">
                        <div class="flex items-center justify-between pb-4 border-b border-stone-100">
                            <h2 class="text-lg font-extrabold text-stone-900">Order Summary</h2>
                            <a href="<?php echo e(baseUrl('cart.php')); ?>" class="text-xs font-bold text-amber-700 hover:underline">
                                Edit Cart
                            </a>
                        </div>

                        <div class="mt-5 divide-y divide-stone-100">
                            <?php foreach ($cartItems as $item): ?>
                                <?php $imageUrl = resolveProductImage($item['image'] ?? ''); ?>
                                <div class="py-3.5 first:pt-0 flex items-center gap-3.5">
                                    <div class="w-16 h-16 rounded-xl bg-stone-100 overflow-hidden shrink-0 border border-stone-200/70">
                                        <?php if ($imageUrl !== null): ?>
                                            <img src="<?php echo e($imageUrl); ?>"
                                                 alt="<?php echo e($item['name']); ?>"
                                                 class="w-full h-full object-cover object-center">
                                        <?php else: ?>
                                            <div class="w-full h-full flex items-center justify-center text-stone-400 text-[10px] font-semibold">
                                                Bag
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-bold text-stone-900 truncate">
                                            <?php echo e($item['name']); ?>
                                        </p>
                                        <p class="mt-0.5 text-xs font-medium text-stone-500">
                                            Qty: <?php echo e((string) (int) $item['quantity']); ?> &times; <?php echo e(formatPrice((float) $item['unit_price'])); ?>
                                        </p>
                                    </div>
                                    <div class="text-sm font-extrabold text-stone-900 shrink-0">
                                        <?php echo e(formatPrice((float) $item['line_total'])); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="mt-5 pt-5 border-t border-stone-200 space-y-2.5 text-sm">
                            <div class="flex items-center justify-between text-stone-600">
                                <span>Subtotal (<?php echo e((string) $totalItemsQty); ?> <?php echo $totalItemsQty === 1 ? 'item' : 'items'; ?>)</span>
                                <span class="font-bold text-stone-900"><?php echo e(formatPrice($cartSubtotal)); ?></span>
                            </div>
                            <div class="flex items-center justify-between text-stone-600">
                                <span>Shipping</span>
                                <span class="font-bold text-emerald-700">Free</span>
                            </div>
                        </div>

                        <div class="mt-5 pt-5 border-t border-stone-200 flex items-baseline justify-between">
                            <span class="text-sm font-bold uppercase tracking-wider text-stone-500">Total Payable</span>
                            <span id="checkout-total-value" class="text-2xl font-extrabold text-stone-900">
                                <?php echo e(formatPrice($finalTotal)); ?>
                            </span>
                        </div>
                    </aside>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
