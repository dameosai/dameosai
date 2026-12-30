<?php
/**
 * Dameosai - Order Tracking Portal
 */
require_once dirname(__DIR__) . '/assets/helper/helper.php';
require_login(); // Force route guard

$page_title = "Track Orders";

$ord_no = trim($_GET['ord'] ?? '');
$order = null;
$order_items = [];
$error_message = '';

if (!empty($ord_no)) {
    $track_rl = check_rate_limit($pdo, 'track_order_user', (string)$current_user['id'], 30, 300);
    if (!$track_rl['allowed']) {
        respond_rate_limited($track_rl['retry_after'], false, 'Too many order lookup requests. Please try again later.');
    }
    try {
        // Fetch order details
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE order_no = ?");
        $stmt->execute([$ord_no]);
        $order = $stmt->fetch();
        
        if ($order) {
            // Route security guard: Ensure order belongs to logged-in user
            if ((int)$order['user_id'] !== (int)$current_user['id'] && $current_user['role'] !== 'admin') {
                $error_message = "Access Denied. You do not have permission to track this order.";
                $order = null;
            } else {
                // Fetch items inside this order
                $item_stmt = $pdo->prepare("SELECT oi.id, oi.service_id, oi.quantity, oi.price, s.title, s.image, s.category, s.file_path FROM order_items oi JOIN services s ON oi.service_id = s.id WHERE oi.order_id = ? LIMIT 100");
                $item_stmt->execute([$order['id']]);
                $order_items = $item_stmt->fetchAll();
            }
        } else {
            $error_message = "No order record found with the number " . h($ord_no);
        }
    } catch (PDOException $e) {
        $error_message = "Database query failed. Please refresh.";
    }
}

$filter_currency = strtoupper(preg_replace('/[^A-Z]/i', '', (string)($_GET['currency'] ?? '')));
if (strlen($filter_currency) !== 3) $filter_currency = '';
$orders_requested_page = filter_var($_GET['orders_page'] ?? 1, FILTER_VALIDATE_INT);
$orders_page = max(1, $orders_requested_page === false ? 1 : (int)$orders_requested_page);
$orders_per_page = 5;
$orders_offset = ($orders_page - 1) * $orders_per_page;
// Fetch only the current user's visible order page.
$my_orders = [];
try {
    $cur_list_stmt = $pdo->prepare("SELECT DISTINCT currency_code FROM orders WHERE user_id = ? ORDER BY currency_code ASC");
    $cur_list_stmt->execute([$current_user['id']]);
    $user_order_currencies = array_filter(array_map('strval', $cur_list_stmt->fetchAll(PDO::FETCH_COLUMN)));
    $orders_count_stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = ?" . ($filter_currency !== '' ? " AND currency_code = ?" : ""));
    $orders_count_stmt->execute($filter_currency !== '' ? [$current_user['id'], $filter_currency] : [$current_user['id']]);
    $orders_total = (int)$orders_count_stmt->fetchColumn();
    $orders_pages = max(1, (int)ceil($orders_total / $orders_per_page));
    $orders_page = min($orders_page, $orders_pages);
    $orders_offset = ($orders_page - 1) * $orders_per_page;
    $my_stmt = $pdo->prepare("SELECT id, order_no, status, grand_total, currency_code, country_code, created_at FROM orders WHERE user_id = ?" . ($filter_currency !== '' ? " AND currency_code = ?" : "") . " ORDER BY id DESC LIMIT $orders_per_page OFFSET $orders_offset");
    $my_stmt->execute($filter_currency !== '' ? [$current_user['id'], $filter_currency] : [$current_user['id']]);
    $my_orders = $my_stmt->fetchAll();
} catch (PDOException $e) {
    // Fail silently
    $orders_total = 0;
    $orders_pages = 1;
}
include dirname(__DIR__) . '/assets/php/header.php';
?>

<main id="main-content" class="site-page-content">
<!-- Hero Banner (matching contact page design) -->
<section data-aos="fade-up" class="relative sky-hero-bg px-4 pb-12 pt-16 text-center sm:pb-14 sm:pt-20 font-text">
    <div class="mx-auto max-w-4xl space-y-4">
        <span class="home-eyebrow">Outbox Logistics</span>
        <h1 class="home-hero-title font-display font-extrabold text-4xl text-[#0a0a0a] tracking-apple-tight sm:text-5xl">
            Track My Orders
        </h1>
        <span class="mx-auto block h-1 w-16 rounded-full bg-[#0066ff]" aria-hidden="true"></span>
    </div>
</section>

<!-- Main Portal section (Full Width) -->
<section data-aos="fade-up" class="home-section bg-[#f8fafc] font-text">
    <div class="w-full max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8">
        
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">
            
            <!-- Profile/Settings Navigation Sidebar (Identical to profile.php) -->
            <div data-aos="fade-up" class="lg:col-span-3 bg-white border border-slate-200/80 p-5 sm:p-6 rounded-[18px] shadow-sm space-y-2">
                <a href="profile" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-[#0a0a0a] transition-colors">
                    <span class="iconify text-lg" data-icon="solar:user-bold"></span> Profile Details
                </a>
                <a href="setting" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-[#0a0a0a] transition-colors">
                    <span class="iconify text-lg" data-icon="solar:settings-bold"></span> Preferences Settings
                </a>
                <a href="track-order" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-semibold bg-[#0066ff] text-white shadow-md shadow-[#0066ff]/20">
                    <span class="iconify text-lg" data-icon="solar:clipboard-list-bold"></span> Track Order
                </a>
            </div>

            <!-- Content Panel -->
            <div class="lg:col-span-9 space-y-6">
                
                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-error text-xs p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl"><?php echo h($error_message); ?></div>
                <?php endif; ?>

                <?php if ($order): ?>
                    <!-- CASE 1: DISPLAY SPECIFIC ORDER STATUS TRACKER -->
                    <div data-aos="fade-up" class="bg-white border border-slate-200/80 p-6 sm:p-8 rounded-[18px] space-y-6 shadow-sm">
                        
                        <div class="flex flex-wrap justify-between items-center gap-4 pb-4 border-b border-slate-100">
                            <div>
                                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Order Details</span>
                                <h3 class="font-heading font-extrabold text-lg text-slate-900 mt-0.5">No: <span class="font-mono text-indigo-600"><?php echo h($order['order_no']); ?></span></h3>
                            </div>
                            <span class="text-xs text-slate-400 font-mono"><?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?></span>
                        </div>

                        <!-- Status Step Progress Bar -->
                        <div class="space-y-4">
                            <h4 class="text-xs font-bold text-slate-400 uppercase tracking-widest">Order Progress Tracker</h4>
                            
                            <div class="grid grid-cols-3 gap-2 relative text-center">
                                <!-- Step 1: Placed -->
                                <div class="space-y-2 z-10">
                                    <div class="w-10 h-10 rounded-full mx-auto flex items-center justify-center font-bold text-sm bg-indigo-600 text-white shadow-md">
                                        <span class="iconify text-xl" data-icon="solar:cart-large-bold"></span>
                                    </div>
                                    <span class="text-[11px] font-bold text-slate-800 block">Placed</span>
                                </div>

                                <!-- Step 2: Under Review -->
                                <div class="space-y-2 z-10">
                                    <?php 
                                    $step2_class = ($order['status'] === 'Pending') ? 'bg-indigo-600 text-white animate-pulse' : 'bg-indigo-600 text-white';
                                    if ($order['status'] === 'Rejected') $step2_class = 'bg-red-500 text-white';
                                    ?>
                                    <div class="w-10 h-10 rounded-full mx-auto flex items-center justify-center font-bold text-sm <?php echo $step2_class; ?>">
                                        <?php if ($order['status'] === 'Rejected'): ?>
                                            <span class="iconify text-xl" data-icon="solar:close-circle-bold"></span>
                                        <?php else: ?>
                                            <span class="iconify text-xl animate-spin" style="animation-duration: 3.5s;" data-icon="solar:clock-circle-bold"></span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="text-[11px] font-bold text-slate-800 block">
                                        <?php echo $order['status'] === 'Rejected' ? 'Rejected' : 'Reviewing'; ?>
                                    </span>
                                </div>

                                <!-- Step 3: Approved / Completed -->
                                <div class="space-y-2 z-10">
                                    <?php 
                                    $step3_bg = ($order['status'] === 'Approved' || $order['status'] === 'Completed') ? 'bg-emerald-500 text-white shadow-md shadow-emerald-500/10' : 'bg-slate-100 text-slate-400';
                                    ?>
                                    <div class="w-10 h-10 rounded-full mx-auto flex items-center justify-center font-bold text-sm <?php echo $step3_bg; ?>">
                                        <span class="iconify text-xl" data-icon="solar:check-circle-bold"></span>
                                    </div>
                                    <span class="text-[11px] font-bold text-slate-800 block">Approved</span>
                                </div>

                                <!-- Connecting Horizontal Lines -->
                                <div class="absolute top-5 left-[16.6%] right-[16.6%] h-0.5 bg-slate-200 -z-10"></div>
                            </div>

                        </div>

                        <!-- Products Summary -->
                        <div class="space-y-3.5 pt-4 border-t border-slate-100">
                            <h4 class="text-xs font-bold text-slate-400 uppercase tracking-widest">Purchased Products</h4>
                            
                            <div class="space-y-4">
                                <?php foreach ($order_items as $item): 
                                    // If order is Approved/Completed, check for license key and download link
                                    $allocated_key = null;
                                    $download_link = null;
                                    
                                    if ($order['status'] === 'Approved' || $order['status'] === 'Completed') {
                                        // 1. Fetch assigned product key for this item in this order (skip for web-templates)
                                        if ($item['category'] !== 'web-templates') {
                                            try {
                                                $key_stmt = $pdo->prepare("SELECT product_key, download_url FROM product_keys WHERE order_id = ? AND service_id = ? LIMIT 1");
                                                $key_stmt->execute([$order['id'], $item['service_id']]);
                                                $key_row = $key_stmt->fetch();
                                                if ($key_row) {
                                                    $allocated_key = $key_row['product_key'];
                                                    if (!empty($key_row['download_url'])) {
                                                        $download_link = $key_row['download_url'];
                                                    }
                                                }
                                            } catch (PDOException $e) {}
                                        }
                                        
                                        // 2. Fall back to service file_path if no override is set
                                        if (empty($download_link) && !empty($item['file_path'])) {
                                            $download_link = $item['file_path'];
                                        }
                                    }
                                ?>
                                    <div class="bg-slate-50 p-4 rounded-xl border border-slate-200/30 space-y-3">
                                        <div class="flex items-center gap-3.5 text-xs">
                                            <img loading="lazy" decoding="async" src="<?php echo h($item['image']); ?>" class="w-10 h-10 object-cover rounded-lg border border-slate-200/50" alt="product">
                                            <div class="min-w-0 flex-grow">
                                                <h5 class="font-bold text-slate-900 truncate"><?php echo h($item['title']); ?></h5>
                                                <span class="text-[10px] text-slate-400 font-mono">Qty: <?php echo $item['quantity']; ?></span>
                                            </div>
                                            <span class="font-bold text-slate-700"><?php echo h(format_order_amount((float)($item['price'] * $item['quantity']), $order['currency_code'] ?? 'PKR')); ?></span>
                                        </div>
                                        
                                        <?php if (!empty($download_link) || !empty($allocated_key)): ?>
                                            <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-dashed border-slate-200/40">
                                                <?php if (!empty($download_link)): ?>
                                                    <a href="<?php echo h($download_link); ?>" class="bg-[#0066cc] hover:bg-[#0071e3] text-white text-[10px] font-bold px-3 py-1.5 rounded-lg transition-all active-scale inline-flex items-center gap-1 shadow-sm">
                                                        <span class="iconify" data-icon="solar:download-square-bold"></span> Download Source
                                                    </a>
                                                <?php endif; ?>
                                                <?php if (!empty($allocated_key)): ?>
                                                    <span class="bg-indigo-50 text-indigo-600 text-[10px] font-bold px-3 py-1.5 rounded-lg border border-indigo-150/50 font-mono">
                                                        License: <?php echo h($allocated_key); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Price Breakdown -->
                        <div class="space-y-2.5 pt-4 border-t border-slate-100 text-xs">
                            <div class="flex justify-between text-slate-500">
                                <span>Subtotal:</span>
                                <span><?php echo h(format_order_amount((float)($order['subtotal']), $order['currency_code'] ?? 'PKR')); ?></span>
                            </div>
                            <?php if ($order['discount'] > 0): ?>
                                <div class="flex justify-between text-emerald-600 font-bold">
                                    <span>Coupon Discount (<?php echo h($order['coupon_code']); ?>):</span>
                                    <span>-<?php echo h(format_order_amount((float)($order['discount']), $order['currency_code'] ?? 'PKR')); ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="flex justify-between items-center font-bold text-slate-900 text-sm pt-1 border-t border-slate-100/50">
                                <span>Grand Total Paid:</span>
                                <span class="text-indigo-600 font-heading"><?php echo h(format_order_amount((float)($order['grand_total']), $order['currency_code'] ?? 'PKR')); ?></span>
                            </div>
                        </div>

                        <!-- Address split display -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-4 border-t border-slate-100 text-xs leading-relaxed text-slate-600">
                            <div>
                                <?php echo $order['shipping_address']; ?>
                            </div>
                            <div>
                                <?php echo $order['billing_address']; ?>
                            </div>
                        </div>

                        <!-- Screenshot / Proof of Payment Preview -->
                        <?php if (!empty($order['screenshot_path'])):
                            $proof_rel = ltrim(str_replace('\\', '/', (string)$order['screenshot_path']), '/');
                            $proof_url = $base_url . implode('/', array_map('rawurlencode', explode('/', $proof_rel)));
                            $proof_ext = strtolower(pathinfo($proof_rel, PATHINFO_EXTENSION));
                            $is_pdf_proof = ($proof_ext === 'pdf');
                        ?>
                            <div class="pt-4 border-t border-slate-100 space-y-2">
                                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-widest">Transaction Proof Screenshot</h4>
                                <?php if ($is_pdf_proof): ?>
                                    <a href="<?php echo h($proof_url); ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-semibold text-[#0066ff] transition-colors">
                                        <span class="iconify text-lg" data-icon="solar:document-bold"></span> View Payment Proof (PDF)
                                    </a>
                                <?php else: ?>
                                    <a href="<?php echo h($proof_url); ?>" target="_blank" rel="noopener" class="block w-48 aspect-[3/4] bg-slate-50 rounded-xl overflow-hidden border border-slate-200 shadow-sm relative group cursor-zoom-in">
                                        <img loading="lazy" decoding="async" src="<?php echo h($proof_url); ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300" alt="Proof of Payment">
                                        <div class="absolute inset-0 bg-slate-900/40 opacity-0 group-hover:opacity-100 flex items-center justify-center text-white transition-opacity">
                                            <span class="iconify text-xl" data-icon="solar:magnifer-zoom-in-bold"></span>
                                        </div>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="pt-4 flex justify-end">
                            <a href="track-order" class="btn-secondary px-5 py-2.5 rounded-xl text-xs font-bold flex items-center gap-1.5"><span class="iconify" data-icon="solar:round-arrow-left-bold"></span> Track Other Orders</a>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- CASE 2: LIST OF ALL ORDERS & TRACK FINDER FORM -->
                    <div data-aos="fade-up" class="bg-white border border-slate-200/80 p-6 sm:p-8 rounded-[18px] space-y-6 shadow-sm">
                        <div class="border-b border-slate-100 pb-3">
                            <h3 class="font-heading font-extrabold text-lg text-slate-900">Track Order</h3>
                            <p class="text-xs text-slate-450 mt-1 font-light">Enter your unique order number below to check its validation status.</p>
                        </div>
                        
                        <!-- Search form -->
                        <form method="GET" action="" class="flex gap-2">
                            <input type="text" name="ord" required placeholder="e.g. orddev8A7F9E" class="flex-grow px-4 py-2.5 border border-slate-200 bg-white text-sm rounded-xl outline-none focus:border-[#0066ff] focus:ring-2 focus:ring-[#0066ff]/15 font-mono uppercase text-[#0a0a0a] transition-all">
                            <button type="submit" class="bg-[#0066ff] hover:bg-[#0052cc] text-white font-semibold px-7 py-2.5 rounded-full text-sm shadow-md shadow-[#0066ff]/20 transition-all cursor-pointer">Find</button>
                        </form>
                    </div>

                    <!-- User's Recent Orders List -->
                    <div data-aos="fade-up" class="bg-white border border-slate-200/80 p-6 sm:p-8 rounded-[18px] space-y-4 shadow-sm">
                        <div class="border-b border-slate-100 pb-3">
                            <h3 class="font-heading font-bold text-base text-slate-900">Order History</h3>
                            <p class="text-xs text-slate-450 font-light mt-0.5">Each order stays locked to the exact country &amp; currency used at checkout.</p>
                            <?php if (!empty($user_order_currencies)): ?>
                                <form method="GET" action="track-order" class="mt-2 flex items-center gap-2 text-xs">
                                    <label for="filter-order-cur" class="text-slate-500 font-semibold">Filter by Currency:</label>
                                    <select id="filter-order-cur" name="currency" onchange="this.form.submit()" class="px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 text-xs font-semibold text-slate-700 outline-none focus:border-[#0066ff]">
                                        <option value="">All Currencies</option>
                                        <?php foreach ($user_order_currencies as $c_opt): ?>
                                            <option value="<?php echo h($c_opt); ?>" <?php echo $filter_currency === $c_opt ? 'selected' : ''; ?>><?php echo h($c_opt); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            <?php endif; ?>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs border-collapse">
                                <thead>
                                    <tr class="border-b border-slate-200 text-slate-400 font-bold uppercase tracking-wider bg-slate-50/50">
                                        <th class="p-4">Order No</th>
                                        <th class="p-4">Date</th>
                                        <th class="p-4">Total</th>
                                        <th class="p-4 text-center">Status</th>
                                        <th class="p-4 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($my_orders) > 0): ?>
                                        <?php foreach ($my_orders as $my_ord): ?>
                                            <tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50/20 transition-colors">
                                                <td class="p-4 font-mono font-bold text-slate-800"><?php echo h($my_ord['order_no']); ?></td>
                                                <td class="p-4 text-slate-500 font-mono"><?php echo date('Y-m-d H:i', strtotime($my_ord['created_at'])); ?></td>
                                                <td class="p-4 font-bold text-slate-800">
                                                    <?php echo h(format_order_amount((float)$my_ord['grand_total'], $my_ord['currency_code'] ?? 'PKR')); ?>
                                                    <span class="ml-1 inline-block px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-100 text-slate-600 border border-slate-200"><?php echo h(($my_ord['country_code'] ?? 'PK') . ' · ' . ($my_ord['currency_code'] ?? 'PKR')); ?></span>
                                                </td>
                                                <td class="p-4 text-center">
                                                    <?php if ($my_ord['status'] === 'Approved' || $my_ord['status'] === 'Completed'): ?>
                                                        <span class="inline-block px-2.5 py-0.5 rounded-full text-[9px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-250">Approved</span>
                                                    <?php elseif ($my_ord['status'] === 'Rejected'): ?>
                                                        <span class="inline-block px-2.5 py-0.5 rounded-full text-[9px] font-bold bg-red-50 text-red-700 border border-red-200">Rejected</span>
                                                    <?php else: ?>
                                                        <span class="inline-block px-2.5 py-0.5 rounded-full text-[9px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Pending</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="p-4 text-right">
                                                    <a href="track-order?ord=<?php echo urlencode($my_ord['order_no']); ?>" class="text-[#0066ff] hover:underline font-semibold">Track &rarr;</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-10 text-slate-400">
                                                <div class="flex flex-col items-center justify-center space-y-2">
                                                    <span class="iconify text-4xl text-slate-350" data-icon="solar:box-minimalistic-bold"></span>
                                                    <span>No orders placed yet.</span>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php if ($orders_pages > 1): ?><nav aria-label="Order history pagination" class="flex items-center justify-between border-t border-slate-100 pt-3 text-xs"><span class="text-slate-500">Showing <?php echo $orders_offset + 1; ?>–<?php echo min($orders_total, $orders_offset + count($my_orders)); ?> of <?php echo $orders_total; ?> orders</span><span class="flex gap-3"><?php if ($orders_page > 1): ?><a class="text-[#0066ff]" href="?orders_page=<?php echo $orders_page - 1; ?>">Previous</a><?php endif; ?><?php if ($orders_page < $orders_pages): ?><a class="text-[#0066ff]" href="?orders_page=<?php echo $orders_page + 1; ?>">Next</a><?php endif; ?></span></nav><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            
                        </div>
                    </div>
</section>
</main>




<?php
include dirname(__DIR__) . '/assets/php/footer.php';
?>
