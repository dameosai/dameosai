<?php
/**
 * Dameosai - Shopping Cart & Checkout Portal
 */
require_once 'db/config.php';

// Helper: Calculate database cart subtotal
function get_db_cart_summary($pdo, $user_id) {
    $stmt = $pdo->prepare("SELECT c.service_id, c.quantity, s.title, s.price, s.image FROM cart c JOIN services s ON c.service_id = s.id WHERE c.user_id = ?");
    $stmt->execute([$user_id]);
    $items = $stmt->fetchAll();
    
    $subtotal = 0;
    foreach ($items as $item) {
        $subtotal += $item['price'] * $item['quantity'];
    }
    return ['items' => $items, 'subtotal' => $subtotal];
}

// =======================================================
// AJAX / API ENDPOINT HANDLERS
// =======================================================
if (isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest')) {
    header('Content-Type: application/json');
    $action = $_POST['action'] ?? $_GET['action'] ?? '';
    
    if (!$current_user && $action !== 'get_catalog') {
        echo json_encode(['success' => false, 'message' => 'Please log in to manage your cart.']);
        exit;
    }
    
    switch ($action) {
        case 'get_cart':
            $cart_data = get_db_cart_summary($pdo, $current_user['id']);
            echo json_encode(['success' => true, 'cart' => $cart_data['items'], 'subtotal' => $cart_data['subtotal']]);
            exit;
            
        case 'add':
            $service_id = (int)($_POST['service_id'] ?? 0);
            $qty = (int)($_POST['quantity'] ?? 1);
            
            try {
                // Verify service exists
                $stmt = $pdo->prepare("SELECT id, title FROM services WHERE id = ?");
                $stmt->execute([$service_id]);
                $srv = $stmt->fetch();
                
                if (!$srv) {
                    echo json_encode(['success' => false, 'message' => 'Service not found.']);
                    exit;
                }
                
                // Add or update
                $stmt = $pdo->prepare("INSERT INTO cart (user_id, service_id, quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity = quantity + ?");
                $stmt->execute([$current_user['id'], $service_id, $qty, $qty]);
                
                $cart_data = get_db_cart_summary($pdo, $current_user['id']);
                echo json_encode([
                    'success' => true,
                    'message' => "{$srv['title']} added to cart!",
                    'cart' => $cart_data['items'],
                    'subtotal' => $cart_data['subtotal']
                ]);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Failed to add item to database.']);
            }
            exit;
            
        case 'remove':
            $service_id = (int)($_POST['service_id'] ?? 0);
            try {
                $stmt = $pdo->prepare("DELETE FROM cart WHERE user_id = ? AND service_id = ?");
                $stmt->execute([$current_user['id'], $service_id]);
                
                $cart_data = get_db_cart_summary($pdo, $current_user['id']);
                echo json_encode([
                    'success' => true,
                    'message' => 'Item removed from cart.',
                    'cart' => $cart_data['items'],
                    'subtotal' => $cart_data['subtotal']
                ]);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Database error during deletion.']);
            }
            exit;
            
        case 'update':
            $service_id = (int)($_POST['service_id'] ?? 0);
            $delta = (int)($_POST['delta'] ?? 0);
            
            try {
                // Get current quantity
                $stmt = $pdo->prepare("SELECT quantity FROM cart WHERE user_id = ? AND service_id = ?");
                $stmt->execute([$current_user['id'], $service_id]);
                $cart_item = $stmt->fetch();
                
                if ($cart_item) {
                    $new_qty = $cart_item['quantity'] + $delta;
                    if ($new_qty <= 0) {
                        $stmt = $pdo->prepare("DELETE FROM cart WHERE user_id = ? AND service_id = ?");
                        $stmt->execute([$current_user['id'], $service_id]);
                    } else {
                        $stmt = $pdo->prepare("UPDATE cart SET quantity = ? WHERE user_id = ? AND service_id = ?");
                        $stmt->execute([$new_qty, $current_user['id'], $service_id]);
                    }
                    
                    $cart_data = get_db_cart_summary($pdo, $current_user['id']);
                    echo json_encode([
                        'success' => true,
                        'cart' => $cart_data['items'],
                        'subtotal' => $cart_data['subtotal']
                    ]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Item not found in cart.']);
                }
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Database error during update.']);
            }
            exit;
            
        case 'sync':
            $cart_json = $_POST['cart_json'] ?? '[]';
            $local_items = json_decode($cart_json, true);
            
            if (is_array($local_items)) {
                try {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare("INSERT INTO cart (user_id, service_id, quantity) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE quantity = quantity + ?");
                    foreach ($local_items as $item) {
                        $stmt->execute([$current_user['id'], (int)$item['id'], (int)$item['quantity'], (int)$item['quantity']]);
                    }
                    $pdo->commit();
                    
                    $cart_data = get_db_cart_summary($pdo, $current_user['id']);
                    echo json_encode([
                        'success' => true,
                        'cart' => $cart_data['items'],
                        'subtotal' => $cart_data['subtotal']
                    ]);
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => 'Sync failed.']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Invalid sync data format.']);
            }
            exit;
            
        case 'clear':
            try {
                $stmt = $pdo->prepare("DELETE FROM cart WHERE user_id = ?");
                $stmt->execute([$current_user['id']]);
                echo json_encode([
                    'success' => true,
                    'message' => 'Cart emptied successfully.',
                    'cart' => [],
                    'subtotal' => 0
                ]);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Failed to empty cart database.']);
            }
            exit;
            
        case 'validate_coupon':
            $code = trim($_POST['code'] ?? '');
            if (empty($code)) {
                echo json_encode(['success' => false, 'message' => 'Please enter a coupon code.']);
                exit;
            }
            try {
                $stmt = $pdo->prepare("SELECT * FROM coupons WHERE code = ? AND status = 1");
                $stmt->execute([$code]);
                $coupon = $stmt->fetch();
                if ($coupon) {
                    echo json_encode([
                        'success' => true,
                        'discount' => (int)$coupon['discount_percent']
                    ]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Invalid or expired promo code.']);
                }
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Database error.']);
            }
            exit;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid cart API call.']);
            exit;
    }
}

// =======================================================
// RENDER HTML PAGE
// =======================================================
$page_title = "Checkout Shopping Cart";
include 'assets/php/header.php';

$cart_items = [];
$subtotal = 0;

if ($current_user) {
    // Logged in user: Fetch cart from DB
    $summary = get_db_cart_summary($pdo, $current_user['id']);
    $cart_items = $summary['items'];
    $subtotal = $summary['subtotal'];
} else {
    // Guest: Renders placeholder waiting for script.js to resolve localStorage
    // Handled dynamically on frontend load
}
?>

<!-- Title Banner -->
<section class="py-16 bg-slate-100 dark:bg-[#151D30]/20 border-b border-slate-200/50 dark:border-slate-800/50 text-center">
    <div class="max-w-4xl mx-auto px-4">
        <span class="text-xs font-bold uppercase tracking-widest text-indigo-600 dark:text-violet-400">Review Selections</span>
        <h1 class="font-heading font-extrabold text-4xl text-slate-900 dark:text-white mt-1">Shopping Cart</h1>
    </div>
</section>

<!-- Cart Layout Section -->
<section class="py-16 bg-white dark:bg-[#0B0F19]">
    <div class="max-w-6xl mx-auto px-4">
        
        <?php if ($current_user): ?>
            <?php if (count($cart_items) === 0): ?>
                <!-- Empty Cart -->
                <div class="text-center py-20 bg-slate-50 dark:bg-[#151D30]/30 rounded-3xl border border-slate-200/50 dark:border-slate-800/50 space-y-6 max-w-lg mx-auto">
                    <span class="iconify text-slate-300 dark:text-slate-650 text-7xl mx-auto block animate-pulse" data-icon="solar:bag-linear"></span>
                    <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Your cart is empty.</h3>
                    <p class="text-sm text-slate-450 dark:text-slate-400 max-w-xs mx-auto font-light">Browse our marketplace catalog to find software licenses or consultations.</p>
                    <a href="projects" class="inline-block bg-indigo-600 hover:bg-indigo-700 text-white font-medium px-8 py-3.5 rounded-xl transition-all shadow-md">Browse Marketplace</a>
                </div>
            <?php else: ?>
                <!-- Cart Content -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start">
                    
                    <!-- Table List -->
                    <div class="lg:col-span-2 space-y-4">
                        <div class="overflow-x-auto bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="border-b border-slate-200/50 dark:border-slate-800/50 text-xs font-bold uppercase tracking-wider text-slate-400 bg-slate-50/50 dark:bg-slate-900/10">
                                        <th class="p-5">Service / Project</th>
                                        <th class="p-5">Price</th>
                                        <th class="p-5 text-center">Quantity</th>
                                        <th class="p-5">Total</th>
                                        <th class="p-5"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cart_items as $item): ?>
                                        <tr class="border-b border-slate-100 dark:border-slate-800/30 last:border-0 hover:bg-slate-50/30 dark:hover:bg-slate-800/10 transition-colors">
                                            <td class="p-5 flex items-center gap-4">
                                                <img src="<?php echo h($item['image']); ?>" class="w-12 h-12 object-cover rounded-lg border border-slate-200 dark:border-slate-800" alt="product">
                                                <div class="min-w-0">
                                                    <h4 class="text-sm font-bold text-slate-900 dark:text-white truncate max-w-[200px]"><?php echo h($item['title']); ?></h4>
                                                    <span class="text-[10px] text-slate-400 font-mono">ID: <?php echo $item['service_id']; ?></span>
                                                </div>
                                            </td>
                                            <td class="p-5 text-sm font-semibold text-slate-700 dark:text-slate-350">
                                                Rs. <?php echo number_format($item['price']); ?>
                                            </td>
                                            <td class="p-5">
                                                <div class="flex items-center justify-center gap-2.5 border border-slate-200 dark:border-slate-800 rounded-lg px-2.5 py-1 w-fit bg-white dark:bg-[#151D30] mx-auto">
                                                    <button class="text-slate-400 hover:text-slate-700 dark:hover:text-white font-bold text-xs" onclick="updateCartQty('<?php echo $item['service_id']; ?>', -1)">-</button>
                                                    <span class="text-xs font-bold"><?php echo $item['quantity']; ?></span>
                                                    <button class="text-slate-400 hover:text-slate-700 dark:hover:text-white font-bold text-xs" onclick="updateCartQty('<?php echo $item['service_id']; ?>', 1)">+</button>
                                                </div>
                                            </td>
                                            <td class="p-5 text-sm font-bold text-indigo-600 dark:text-violet-400">
                                                Rs. <?php echo number_format($item['price'] * $item['quantity']); ?>
                                            </td>
                                            <td class="p-5 text-right">
                                                <button class="text-slate-450 hover:text-red-500 transition-colors p-1" onclick="removeFromCart('<?php echo $item['service_id']; ?>')">
                                                    <span class="iconify text-lg" data-icon="solar:trash-can-bold"></span>
                                                </button>
                                            </td>
                                        </tr>
                                     <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Continue Shopping and Empty Cart row -->
                        <div class="flex justify-between items-center mt-6">
                            <a href="projects" class="btn-secondary px-6 py-2.5 rounded-xl text-xs font-semibold flex items-center gap-2"><span class="iconify" data-icon="solar:round-arrow-left-bold"></span> Continue Shopping</a>
                            <button onclick="clearCart()" class="text-xs font-bold text-red-500 hover:text-red-650 flex items-center gap-2 px-4 py-2.5 border border-red-200/50 hover:bg-red-50/50 dark:border-red-950/30 dark:hover:bg-red-950/20 rounded-xl transition-all"><span class="iconify text-lg" data-icon="solar:cart-bold"></span> Empty Cart</button>
                        </div>
                    </div>
                    
                    <!-- Summary Side Box -->
                    <div class="bg-slate-50 dark:bg-[#151D30]/40 border border-slate-200/50 dark:border-slate-800/50 rounded-2xl p-6 space-y-6">
                        <h3 class="font-heading font-bold text-lg text-slate-900 dark:text-white">Order Summary</h3>
                        
                        <div class="space-y-3.5 text-sm">
                            <div class="flex justify-between text-slate-550 dark:text-slate-400">
                                <span>Cart Subtotal:</span>
                                <span id="summary-subtotal">Rs. <?php echo number_format($subtotal); ?></span>
                            </div>
                            <div id="summary-discount-row" class="flex justify-between text-emerald-600 dark:text-emerald-400 hidden">
                                <span>Discount (<span id="summary-discount-percent">0</span>%):</span>
                                <span>-Rs. <span id="summary-discount-amount">0</span></span>
                            </div>
                            <div class="flex justify-between text-slate-550 dark:text-slate-400">
                                <span>Federal VAT:</span>
                                <span>Included</span>
                            </div>
                            <hr class="border-slate-200 dark:border-slate-800">
                            <div class="flex justify-between items-center font-bold text-slate-900 dark:text-white">
                                <span>Grand Total:</span>
                                <span id="summary-grand-total" class="font-heading text-lg text-indigo-600 dark:text-violet-400">Rs. <?php echo number_format($subtotal); ?></span>
                            </div>
                        </div>

                        <!-- Promo / Discount Box -->
                        <div class="border-t border-slate-200/40 dark:border-slate-800/40 pt-5 space-y-3">
                            <label class="block text-[10px] font-bold uppercase tracking-widest text-slate-400">Have a Promo Code?</label>
                            <div class="flex gap-2">
                                <input type="text" id="coupon-input" placeholder="e.g. DAMEOSAI20" class="flex-grow px-3 py-2 border-2 border-slate-200 dark:border-slate-800 rounded-xl bg-transparent text-xs outline-none text-slate-800 dark:text-white focus:border-indigo-500 dark:focus:border-violet-500 font-mono uppercase">
                                <button id="coupon-btn" onclick="handleCouponAction()" class="bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-950/40 dark:hover:bg-indigo-900/60 text-white dark:text-indigo-300 font-bold px-4 py-2 rounded-xl text-xs transition-colors shrink-0 flex items-center justify-center min-w-[64px]">Apply</button>
                            </div>
                            <div id="coupon-feedback" class="text-xs"></div>
                        </div>

                        <!-- Secure payment checkout redirection -->
                        <a href="checkout" class="btn-primary w-full py-3.5 rounded-xl shadow-lg flex items-center justify-center gap-2 text-center font-bold tracking-wider">
                            <span class="iconify text-lg" data-icon="solar:lock-keyhole-bold"></span> Proceed to Checkout
                        </a>
                    </div>

                </div>
            <?php endif; ?>
        <?php else: ?>
            <!-- Guest LocalStorage Loader screen -->
            <div id="guest-cart-loader" class="text-center py-12 max-w-lg mx-auto space-y-4">
                <span class="iconify text-indigo-500 text-5xl mx-auto block animate-spin" data-icon="solar:restart-bold"></span>
                <p class="text-slate-500 font-light text-sm">Fetching and rendering your checkout cart...</p>
                <div class="hidden" id="guest-cart-fallback-msg">
                    <p class="text-sm font-bold text-slate-800 dark:text-white">No items found. Please register or log in to sync database records.</p>
                </div>
            </div>
            <!-- Empty Guest Cart Box (Toggled by script.js) -->
            <div id="guest-cart-content" class="hidden">
                <!-- script.js will dynamically construct the table or empty box in AJAX catalog callback -->
            </div>
        <?php endif; ?>

    </div>
</section>

<script>
    document.addEventListener("DOMContentLoaded", () => {
        // If user is guest, let script.js query products catalog and render local storage cart
        if (!window.isLoggedIn) {
            renderGuestCartPage();
        } else {
            // Logged-in totals recalculation based on session coupon
            calculateCartTotals(<?php echo $subtotal; ?>);
        }

        // Auto-apply coupon from URL if present
        const urlParams = new URLSearchParams(window.location.search);
        const couponParam = urlParams.get('coupon');
        if (couponParam) {
            setTimeout(() => {
                const couponInput = document.getElementById('coupon-input');
                if (couponInput) {
                    couponInput.value = couponParam;
                    applyCoupon();
                }
            }, 600); // Wait for potential guest catalog rendering to complete
        }
    });

    async function renderGuestCartPage() {
        const localCart = getLocalCart();
        const loader = document.getElementById("guest-cart-loader");
        const container = document.getElementById("guest-cart-content");
        
        if (localCart.length === 0) {
            loader.innerHTML = `
                <div class="text-center py-20 bg-slate-50 dark:bg-[#151D30]/30 rounded-3xl border border-slate-200/50 dark:border-slate-800/50 space-y-6 max-w-lg mx-auto">
                    <span class="iconify text-slate-300 dark:text-slate-655 text-7xl mx-auto block" data-icon="solar:bag-linear"></span>
                    <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Your cart is empty.</h3>
                    <p class="text-sm text-slate-450 dark:text-slate-400 max-w-xs mx-auto font-light">Browse our marketplace catalog to find software licenses or consultations.</p>
                    <a href="projects" class="inline-block bg-indigo-600 hover:bg-indigo-700 text-white font-medium px-8 py-3.5 rounded-xl transition-all shadow-md">Browse Marketplace</a>
                </div>
            `;
            return;
        }

        try {
            const response = await fetch(window.baseUrl + 'projects?ajax=1&action=get_catalog');
            const data = await response.json();
            if (data.success) {
                loader.classList.add("hidden");
                container.classList.remove("hidden");

                let subtotal = 0;
                let rowsHtml = '';
                
                localCart.forEach(localItem => {
                    const srv = data.catalog.find(c => c.id == localItem.id);
                    if (srv) {
                        const lineTotal = srv.price * localItem.quantity;
                        subtotal += lineTotal;
                        rowsHtml += `
                            <tr class="border-b border-slate-100 dark:border-slate-800/30 last:border-0 hover:bg-slate-50/30 dark:hover:bg-slate-800/10 transition-colors">
                                <td class="p-5 flex items-center gap-4">
                                    <img src="${window.baseUrl + srv.image}" class="w-12 h-12 object-cover rounded-lg border border-slate-200 dark:border-slate-800" alt="product">
                                    <div class="min-w-0">
                                        <h4 class="text-sm font-bold text-slate-900 dark:text-white truncate max-w-[200px]">${h(srv.title)}</h4>
                                        <span class="text-[10px] text-slate-400 font-mono">ID: ${srv.id}</span>
                                    </div>
                                </td>
                                <td class="p-5 text-sm font-semibold text-slate-700 dark:text-slate-350">
                                    Rs. ${srv.price.toLocaleString()}
                                </td>
                                <td class="p-5">
                                    <div class="flex items-center justify-center gap-2.5 border border-slate-200 dark:border-slate-800 rounded-lg px-2.5 py-1 w-fit bg-white dark:bg-[#151D30] mx-auto">
                                        <button class="text-slate-400 hover:text-slate-700 dark:hover:text-white font-bold text-xs" onclick="updateCartQty('${srv.id}', -1)">-</button>
                                        <span class="text-xs font-bold">${localItem.quantity}</span>
                                        <button class="text-slate-400 hover:text-slate-700 dark:hover:text-white font-bold text-xs" onclick="updateCartQty('${srv.id}', 1)">+</button>
                                    </div>
                                </td>
                                <td class="p-5 text-sm font-bold text-indigo-600 dark:text-violet-400">
                                    Rs. ${lineTotal.toLocaleString()}
                                </td>
                                <td class="p-5 text-right">
                                    <button class="text-slate-450 hover:text-red-500 transition-colors p-1" onclick="removeFromCart('${srv.id}')">
                                        <span class="iconify text-lg" data-icon="solar:trash-can-bold"></span>
                                    </button>
                                </td>
                            </tr>
                        `;
                    }
                });

                container.innerHTML = `
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start">
                        <div class="lg:col-span-2 space-y-4">
                            <div class="overflow-x-auto bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50">
                                <table class="w-full text-left border-collapse">
                                    <thead>
                                        <tr class="border-b border-slate-200/50 dark:border-slate-800/50 text-xs font-bold uppercase tracking-wider text-slate-400 bg-slate-50/50 dark:bg-slate-900/10">
                                            <th class="p-5">Service / Project</th>
                                            <th class="p-5">Price</th>
                                            <th class="p-5 text-center">Quantity</th>
                                            <th class="p-5">Total</th>
                                            <th class="p-5"></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        \${rowsHtml}
                                    </tbody>
                                </table>
                            </div>
                            <!-- Continue Shopping and Empty Cart row -->
                            <div class="flex justify-between items-center mt-6">
                                <a href="projects" class="btn-secondary px-6 py-2.5 rounded-xl text-xs font-semibold flex items-center gap-2"><span class="iconify" data-icon="solar:round-arrow-left-bold"></span> Continue Shopping</a>
                                <button onclick="clearCart()" class="text-xs font-bold text-red-500 hover:text-red-655 flex items-center gap-2 px-4 py-2.5 border border-red-200/50 hover:bg-red-50/50 dark:border-red-950/30 dark:hover:bg-red-950/20 rounded-xl transition-all"><span class="iconify text-lg" data-icon="solar:trash-can-bold"></span> Empty Cart</button>
                            </div>
                        </div>
                        
                        <div class="bg-slate-50 dark:bg-[#151D30]/40 border border-slate-200/50 dark:border-slate-800/50 rounded-2xl p-6 space-y-6">
                            <h3 class="font-heading font-bold text-lg text-slate-900 dark:text-white">Order Summary</h3>
                            <div class="space-y-3.5 text-sm">
                                <div class="flex justify-between text-slate-550 dark:text-slate-400">
                                    <span>Cart Subtotal:</span>
                                    <span id="summary-subtotal">Rs. 0</span>
                                </div>
                                <div id="summary-discount-row" class="flex justify-between text-emerald-600 dark:text-emerald-400 hidden">
                                    <span>Discount (<span id="summary-discount-percent">0</span>%):</span>
                                    <span>-Rs. <span id="summary-discount-amount">0</span></span>
                                </div>
                                <div class="flex justify-between text-slate-550 dark:text-slate-400">
                                    <span>Federal VAT:</span>
                                    <span>Included</span>
                                </div>
                                <hr class="border-slate-200 dark:border-slate-800">
                                <div class="flex justify-between items-center font-bold text-slate-900 dark:text-white">
                                    <span>Grand Total:</span>
                                    <span id="summary-grand-total" class="font-heading text-lg text-indigo-600 dark:text-violet-400">Rs. 0</span>
                                </div>
                            </div>
                            <!-- Promo / Discount Box -->
                            <div class="border-t border-slate-200/40 dark:border-slate-800/40 pt-5 space-y-3">
                                <label class="block text-[10px] font-bold uppercase tracking-widest text-slate-400">Have a Promo Code?</label>
                                <div class="flex gap-2">
                                    <input type="text" id="coupon-input" placeholder="e.g. DAMEOSAI20" class="flex-grow px-3 py-2 border-2 border-slate-200 dark:border-slate-800 rounded-xl bg-transparent text-xs outline-none text-slate-800 dark:text-white focus:border-indigo-500 dark:focus:border-violet-500 font-mono uppercase">
                                    <button id="coupon-btn" onclick="handleCouponAction()" class="bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-950/40 dark:hover:bg-indigo-900/60 text-white dark:text-indigo-300 font-bold px-4 py-2 rounded-xl text-xs transition-colors shrink-0 flex items-center justify-center min-w-[64px]">Apply</button>
                                </div>
                                <div id="coupon-feedback" class="text-xs"></div>
                            </div>
                            <!-- Force Guest to Login first to checkout safely -->
                            <button onclick="openCheckoutAuthModal()" class="btn-primary w-full py-3.5 rounded-xl shadow-lg flex items-center justify-center gap-2">
                                <span class="iconify text-lg" data-icon="solar:user-bold"></span> Login to Pay
                            </button>
                        </div>
                    </div>
                `;
                calculateCartTotals(subtotal);
            }
        } catch (e) {
            console.error("Local cart page load failed", e);
        }
    }
</script>

<!-- Empty Cart Confirmation Modal -->
<div id="empty-cart-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[999] items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-sm w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <!-- Close icon button -->
        <button type="button" onclick="closeEmptyCartModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <!-- Trash icon -->
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50">
                <span class="iconify" data-icon="solar:cart-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Empty Shopping Cart?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to remove all items from your shopping cart? This action cannot be undone.
                </p>
            </div>
        </div>
        
        <div class="flex gap-3 pt-2">
            <button type="button" onclick="closeEmptyCartModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="button" onclick="confirmClearCart()" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-red-650/10 cursor-pointer transition-colors border border-red-200/50 dark:border-red-900/55">Yes, Empty Cart</button>
        </div>
    </div>
</div>

<script>
function openEmptyCartModal() {
    const modal = document.getElementById('empty-cart-confirm-modal');
    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeEmptyCartModal() {
    const modal = document.getElementById('empty-cart-confirm-modal');
    if (modal) {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }
}

function confirmClearCart() {
    closeEmptyCartModal();
    clearCart(true); // Bypass confirmation check inside original function
}

document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('empty-cart-confirm-modal');
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === this) {
                closeEmptyCartModal();
            }
        });
    }
});
</script>

<?php include 'assets/php/footer.php'; ?>