<?php
/**
 * Dameosai - Checkout Portal & Order Placement
 */
require_once dirname(__DIR__) . '/assets/helper/helper.php';
ensure_rapid_gateway_order_columns($pdo);

// If guest, redirect to cart page which will trigger the login modal
if (!$current_user) {
    header("Location: " . localized_app_url("cart"), true, 303);
    exit;
}

// Fetch database cart summary
function get_db_cart_summary($pdo, $user_id) {
    $stmt = $pdo->prepare("SELECT c.service_id, c.quantity, s.title, s.price, s.image FROM cart c JOIN services s ON c.service_id = s.id WHERE c.user_id = ? ORDER BY c.id DESC LIMIT 100");
    $stmt->execute([$user_id]);
    $items = $stmt->fetchAll();
    
    $subtotal = 0;
    foreach ($items as $item) {
        $subtotal += max(0.0, (float)$item['price']) * max(0, min(100, (int)$item['quantity']));
    }
    return ['items' => $items, 'subtotal' => $subtotal];
}

$cart_data = get_db_cart_summary($pdo, $current_user['id']);
$items = $cart_data['items'];
$subtotal = $cart_data['subtotal'];

// Redirect if cart is empty
if (count($items) === 0) {
    header("Location: " . localized_app_url("cart"), true, 303);
    exit;
}

// Fetch company bank details
$b_stmt = admin_db()->prepare("SELECT setting_value FROM settings WHERE setting_key = 'bank_details' LIMIT 1");
$b_stmt->execute();
$company_bank = $b_stmt->fetchColumn() ?: "Bank Details are not configured currently.";
$rapid_gateway = rapid_gateway_config($pdo);
$alfa_gateway = alfa_gateway_config($pdo);
$any_gateway_enabled = !empty($rapid_gateway['enabled']) || !empty($alfa_gateway['enabled']);

// Fetch user's existing addresses
$addr_stmt = auth_db()->prepare("SELECT id, address_type, name, street, city, state, phone FROM addresses WHERE user_id = ? ORDER BY id DESC LIMIT 20");
$addr_stmt->execute([$current_user['id']]);
$user_addresses = $addr_stmt->fetchAll();

$error_message = '';
$success_message = '';
$order_number = '';

// Handle Checkout Submission (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please try again.";
    } else {
        // Collect address details
        $shipping_name = trim($_POST['shipping_name'] ?? '');
        $shipping_street = trim($_POST['shipping_street'] ?? '');
        $shipping_city = trim($_POST['shipping_city'] ?? '');
        $shipping_state = trim($_POST['shipping_state'] ?? '');
        $shipping_phone = trim($_POST['shipping_phone'] ?? '');

        $billing_same = isset($_POST['billing_same_as_shipping']);
        if ($billing_same) {
            $billing_name = $shipping_name;
            $billing_street = $shipping_street;
            $billing_city = $shipping_city;
            $billing_state = $shipping_state;
            $billing_phone = $shipping_phone;
        } else {
            $billing_name = trim($_POST['billing_name'] ?? '');
            $billing_street = trim($_POST['billing_street'] ?? '');
            $billing_city = trim($_POST['billing_city'] ?? '');
            $billing_state = trim($_POST['billing_state'] ?? '');
            $billing_phone = trim($_POST['billing_phone'] ?? '');
        }

        $payment_method = trim($_POST['payment_method'] ?? 'bank');

        // Validate basic inputs
        $has_invalid_qty = false;
        foreach ($items as $ci) {
            if ((int)$ci['quantity'] <= 0) { $has_invalid_qty = true; break; }
        }
        if ($has_invalid_qty || $subtotal <= 0) {
            $error_message = "Invalid cart quantities or order total. Please review your cart.";
        } elseif ($payment_method === 'gateway' && !$any_gateway_enabled) {
            $error_message = "Online payment is not currently available.";
        } elseif (empty($shipping_name) || empty($shipping_street) || empty($shipping_city) || empty($shipping_phone)) {
            $error_message = "Please complete all required shipping address fields.";
        } elseif (!$billing_same && (empty($billing_name) || empty($billing_street) || empty($billing_city) || empty($billing_phone))) {
            $error_message = "Please complete all required billing address fields.";
        } elseif (!isset($_FILES['screenshot']) || $_FILES['screenshot']['error'] !== UPLOAD_ERR_OK) {
            $error_message = "Please upload a screenshot of your bank transfer proof.";
        } else {
            // Upload screenshot proof
            $file = $_FILES['screenshot'];
            $allowed_mime_map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $max_bytes = 5 * 1024 * 1024;
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $file_type = $finfo->file($file['tmp_name']) ?: '';
            $img_info = @getimagesize($file['tmp_name']);

            if ((int)($file['size'] ?? 0) <= 0 || (int)$file['size'] > $max_bytes) {
                $error_message = "Screenshot file size must be 5 MB or less.";
            } elseif (!isset($allowed_mime_map[$file_type]) || $img_info === false) {
                $error_message = "Invalid screenshot format. Only JPG, PNG and WEBP images are allowed.";
            } else {
                $upload_dir = upload_subdir('screenshots');
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                $ext = $allowed_mime_map[$file_type];
                $file_name = 'screenshot_' . bin2hex(random_bytes(16)) . '.' . $ext;
                $screenshot_path = 'uploads/screenshots/' . $file_name;

                if (move_uploaded_file($file['tmp_name'], $upload_dir . $file_name)) {
                    try {
                        $pdo->beginTransaction();

                        // 1. Save shipping address if not exists
                        $addr_check = auth_db()->prepare("SELECT id FROM addresses WHERE user_id = ? AND street = ? AND city = ? LIMIT 1");
                        $addr_check->execute([$current_user['id'], $shipping_street, $shipping_city]);
                        if (!$addr_check->fetchColumn()) {
                            $addr_ins = auth_db()->prepare("INSERT INTO addresses (user_id, address_type, name, street, city, state, phone) VALUES (?, 'shipping', ?, ?, ?, ?, ?)");
                            $addr_ins->execute([$current_user['id'], $shipping_name, $shipping_street, $shipping_city, $shipping_state, $shipping_phone]);
                        }

                        // 2. Save billing address if not same and not exists
                        if (!$billing_same) {
                            $addr_check->execute([$current_user['id'], $billing_street, $billing_city]);
                            if (!$addr_check->fetchColumn()) {
                                $addr_ins = auth_db()->prepare("INSERT INTO addresses (user_id, address_type, name, street, city, state, phone) VALUES (?, 'billing', ?, ?, ?, ?, ?)");
                                $addr_ins->execute([$current_user['id'], $billing_name, $billing_street, $billing_city, $billing_state, $billing_phone]);
                            }
                        }

                        // 3. Recalculate discount securely from DB
                        $discount = 0;
                        $coupon_code = trim($_POST['coupon_code'] ?? '');
                        if (!empty($coupon_code)) {
                            $cp_stmt = $pdo->prepare("SELECT discount_percent FROM coupons WHERE code = ? AND status = 1 LIMIT 1");
                            $cp_stmt->execute([$coupon_code]);
                            $pct = $cp_stmt->fetchColumn();
                            if ($pct) {
                                $discount = round($subtotal * ($pct / 100));
                            } else {
                                $coupon_code = null;
                            }
                        }

                        $grand_total = $subtotal - $discount;
                        if ($grand_total <= 0) {
                            throw new RuntimeException('Order total must be greater than zero.');
                        }

                        // 4. Generate unique Order ID
                        $chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
                        do {
                            $random = '';
                            for ($i = 0; $i < 6; $i++) {
                                $random .= $chars[random_int(0, strlen($chars) - 1)];
                            }
                            $order_no = 'orddev' . $random;
                            $exists_stmt = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE order_no = ?");
                            $exists_stmt->execute([$order_no]);
                            $exists = $exists_stmt->fetchColumn() > 0;
                        } while ($exists);

                        // 5. Format Addresses with headings and br tags
                        $shipping_address_formatted = "<strong>Shipping Address</strong><br>" . h($shipping_name) . "<br>" . h($shipping_street) . "<br>" . h($shipping_city) . ", " . h($shipping_state) . "<br>Phone: " . h($shipping_phone);
                        $billing_address_formatted = "<strong>Billing Address</strong><br>" . h($billing_name) . "<br>" . h($billing_street) . "<br>" . h($billing_city) . ", " . h($billing_state) . "<br>Phone: " . h($billing_phone);

                        // 6. Save Order
                        $ord_country = get_active_country_code();
                        $ord_currency_row = get_active_currency();
                        $ord_currency_code = $ord_currency_row['code'];
                        $ord_fx_rate = !empty($ord_currency_row['is_base']) ? 1.0 : (float)($ord_currency_row['rate'] ?? 1.0);
                        $ord_tax = get_applicable_tax($ord_country);
                        $ord_tax_name = $ord_tax['tax_name'] ?? null;
                        $ord_tax_rate = $ord_tax ? (float)$ord_tax['rate_percent'] : 0.0;
                        $subtotal_base = $subtotal;
                        $frozen_subtotal = round($subtotal * $ord_fx_rate, 2);
                        $frozen_discount = round($discount * $ord_fx_rate, 2);
                        $taxable_amount = max(0.0, $frozen_subtotal - $frozen_discount);
                        $frozen_tax_amount = round($taxable_amount * ($ord_tax_rate / 100), 2);
                        $frozen_grand_total = round($taxable_amount + $frozen_tax_amount, 2);
                        $order_stmt = $pdo->prepare("INSERT INTO orders (user_id, order_no, subtotal, discount, grand_total, currency_code, country_code, exchange_rate, tax_name, tax_rate, tax_amount, subtotal_base, coupon_code, shipping_address, billing_address, screenshot_path, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')");
                        $order_stmt->execute([$current_user['id'], $order_no, $frozen_subtotal, $frozen_discount, $frozen_grand_total, $ord_currency_code, $ord_country, $ord_fx_rate, $ord_tax_name, $ord_tax_rate, $frozen_tax_amount, $subtotal_base, $coupon_code, $shipping_address_formatted, $billing_address_formatted, $screenshot_path]);
                        $order_id = $pdo->lastInsertId();

                        // 7. Save Order Items
                        $item_stmt = $pdo->prepare("INSERT INTO order_items (order_id, service_id, quantity, price) VALUES (?, ?, ?, ?)");
                        foreach ($items as $item) {
                            $frozen_item_price = round((float)$item['price'] * $ord_fx_rate, 2);
                            $item_stmt->execute([$order_id, $item['service_id'], $item['quantity'], $frozen_item_price]);
                        }

                        // 8. Clear user's shopping cart
                        $clear_stmt = $pdo->prepare("DELETE FROM cart WHERE user_id = ?");
                        $clear_stmt->execute([$current_user['id']]);

                        $pdo->commit();

                        // 9. Dispatch Confirmation Email
                        $site_url = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
                        $tracking_url = $site_url . "track-order?ord=" . urlencode($order_no);
                        
                        $subject = "Order Placed Successfully - " . $order_no;
                        $message_body = '
                        <div style="font-family: \'Outfit\', Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e0e0e0; border-radius: 12px; background-color: #ffffff;">
                            <div style="text-align: center; margin-bottom: 20px;">
                                <h2 style="color: #0066cc; margin: 0;">DAMEOSAI</h2>
                                <p style="color: #7a7a7a; font-size: 14px; margin: 5px 0 0 0;">Outbox Portal</p>
                            </div>
                            <hr style="border: 0; border-top: 1px solid #eeeeee;">
                            <div style="margin: 20px 0;">
                                <p style="font-size: 16px; color: #1d1d1f;">Hello ' . h($current_user['name']) . ',</p>
                                <p style="font-size: 14px; color: #333333; line-height: 1.6;">
                                    Your order has been placed successfully! Our administrators are currently validating your screenshot transaction proof. You can track your order status in real-time by clicking the button below.
                                </p>
                                <div style="margin: 25px 0; text-align: center;">
                                    <a href="' . $tracking_url . '" style="background-color: #0066cc; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 14px; display: inline-block;">Check Order Status</a>
                                </div>
                            </div>
                            <hr style="border: 0; border-top: 1px solid #eeeeee;">
                            <div style="margin: 20px 0; font-size: 13px; color: #333333;">
                                <h3 style="color: #1d1d1f; margin-bottom: 10px;">Order Summary</h3>
                                <table style="width: 100%; border-collapse: collapse; text-align: left;">
                                    <tr>
                                        <td style="padding: 6px 0; color: #7a7a7a;">Order Number:</td>
                                        <td style="padding: 6px 0; font-weight: bold;">' . h($order_no) . '</td>
                                    </tr>
                                    <tr>
                                        <td style="padding: 6px 0; color: #7a7a7a;">Subtotal:</td>
                                        <td style="padding: 6px 0;">' . h(format_order_amount($frozen_subtotal, $ord_currency_code)) . '</td>
                                    </tr>
                                    ' . ($discount > 0 ? '
                                    <tr>
                                        <td style="padding: 6px 0; color: #7a7a7a;">Discount:</td>
                                        <td style="padding: 6px 0; color: #e11d48;">-' . h(format_order_amount($frozen_discount, $ord_currency_code)) . '</td>
                                    </tr>' : '') . '
                                    <tr>
                                        <td style="padding: 6px 0; color: #7a7a7a; font-weight: bold;">Grand Total:</td>
                                        <td style="padding: 6px 0; font-weight: bold; color: #0066cc;">' . h(format_order_amount($frozen_grand_total, $ord_currency_code)) . '</td>
                                    </tr>
                                </table>
                            </div>
                            <hr style="border: 0; border-top: 1px solid #eeeeee;">
                            <div style="margin: 20px 0; font-size: 13px; color: #333333; line-height: 1.6;">
                                <div style="margin-bottom: 15px;">
                                    ' . $shipping_address_formatted . '
                                </div>
                                <div>
                                    ' . $billing_address_formatted . '
                                </div>
                            </div>
                            <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                                <p>Thank you for choosing Dameosai!</p>
                                <p style="font-size: 10px;">This is an automated email from an unmonitored mailbox. Please do not reply directly.</p>
                            </div>
                        </div>';

                        $debug = '';
                        $invoice_attachment = generate_order_invoice_file($pdo, $order_id);
                        $attachments = [];
                        if ($invoice_attachment && file_exists($invoice_attachment)) {
                            $attachments[] = $invoice_attachment;
                        }
                        try {
                            send_smtp_email($current_user['email'], $subject, $message_body, 'no-reply@dameosai.com', 'Dameosai Outbox', $debug, $attachments);
                            log_activity('email', 'Sent Order Confirmation Email', "Order Number: $order_no\nTo: " . $current_user['email'] . ($attachments ? "\nAttached: " . basename($invoice_attachment) : ''));
                        } catch (Throwable $mail_error) {
                            // The order is committed; mail transport errors must not make refresh create another order.
                            error_log('Order confirmation email failed: ' . $mail_error->getMessage());
                        }
                        
                        // Set success parameters and redirect
                        $_SESSION['flash_checkout_order'] = $order_no;
                        header('Location: ' . app_base_url() . 'checkout', true, 303);
                        exit;
                        
                    } catch (Exception $tx_ex) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        $screenshot_file = dirname(__DIR__) . '/' . $screenshot_path;
                        if (file_exists($screenshot_file)) {
                            unlink($screenshot_file);
                        }
                        error_log('Checkout DB error: ' . $tx_ex->getMessage()); $error_message = "Failed to process your order. Please try again later.";
                    }
                } else {
                    $error_message = "Failed to save uploaded screenshot onto the server.";
                }
            }
        }
    }
}

$page_title = "Checkout";
$order_number = (string)($_SESSION['flash_checkout_order'] ?? '');
unset($_SESSION['flash_checkout_order']);
$success_message = $order_number !== '' ? "Order placed successfully! Order No: " . $order_number : '';
include dirname(__DIR__) . '/assets/php/header.php';
?>

<!-- Checkout Section -->
<section data-aos="fade-up" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 font-text mt-8">
    
    <?php
    $gw_return = (string)($_GET['payment'] ?? '');
    $gw_order = trim((string)($_GET['order'] ?? $_GET['O'] ?? ''));
    $alfa_rc = trim((string)($_GET['RC'] ?? ''));
    if ($gw_order !== '' && !preg_match('/^[A-Za-z0-9_-]{3,64}$/', $gw_order)) {
        $gw_order = '';
    }
    if ($gw_return === '' && $gw_order !== '' && isset($_GET['O'])) {
        $gw_return = ($alfa_rc !== '' && $alfa_rc !== '00') ? 'failed' : 'return';
    }
    ?>
    <?php if ($gw_return === 'return' && $gw_order !== ''): ?>
        <div class="max-w-3xl mx-auto mb-6 bg-blue-50 border border-blue-200 rounded-2xl p-6 text-center space-y-2 shadow-sm">
            <h2 class="font-heading font-bold text-lg text-blue-900">Confirming Your Payment</h2>
            <p class="text-xs text-blue-700">
                We received your return for order <strong class="font-mono"><?php echo h($gw_order); ?></strong>.
                Your order will be confirmed automatically once Rapid Gateway verifies the transaction.
            </p>
            <div class="pt-2">
                <a href="track-order?ord=<?php echo urlencode($gw_order); ?>" class="inline-block bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-5 py-2.5 rounded-xl text-xs">Track Order Status</a>
            </div>
        </div>
    <?php elseif ($gw_return === 'failed' && $gw_order !== ''): ?>
        <div class="max-w-3xl mx-auto mb-6 bg-red-50 border border-red-200 rounded-2xl p-6 text-center space-y-2 shadow-sm">
            <h2 class="font-heading font-bold text-lg text-red-900">Payment Not Completed</h2>
            <p class="text-xs text-red-700">
                Payment for order <strong class="font-mono"><?php echo h($gw_order); ?></strong> was not completed or was cancelled. You can retry below or use Bank Transfer.
            </p>
        </div>
    <?php endif; ?>

    <?php if (!empty($success_message)): ?>
        <div class="max-w-3xl mx-auto text-center py-16 bg-white border border-slate-200/50 rounded-3xl p-8 space-y-6 shadow-2xl animate-fade-in">
            <div class="w-20 h-20 bg-emerald-50 text-emerald-500 rounded-full flex items-center justify-center text-4xl mx-auto border border-emerald-100 animate-bounce">
                <span class="iconify" data-icon="solar:check-circle-bold"></span>
            </div>
            <div class="space-y-2">
                <h2 class="font-heading font-extrabold text-2xl text-slate-900">Order Received!</h2>
                <p class="text-sm text-slate-500 font-light max-w-md mx-auto">
                    Your payment verification screenshot has been uploaded. Order number <strong class="text-indigo-600 font-mono"><?php echo h($order_number); ?></strong> has been created.
                </p>
                <p class="text-xs text-slate-400 font-light">We have sent a receipt containing your direct order status tracking link to <strong class="font-normal text-slate-700"><?php echo h($current_user['email']); ?></strong>.</p>
            </div>
            <div class="pt-4 flex justify-center gap-4">
                <a href="track-order?ord=<?php echo urlencode($order_number); ?>" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-6 py-3 rounded-xl text-xs shadow-lg transition-all">Track Order Status</a>
                <a href="projects" class="btn-secondary font-bold px-6 py-3 rounded-xl text-xs">Return to Marketplace</a>
            </div>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-start">
            
            <!-- Left Side: User Details, Company Bank, Addresses & Screenshot -->
            <form method="POST" action="" enctype="multipart/form-data" class="lg:col-span-2 space-y-6">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="coupon_code" id="checkout-coupon-code" value="">

                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-error text-xs p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl"><?php echo h($error_message); ?></div>
                <?php endif; ?>

                <div id="gateway-error-notice" role="alert" aria-live="polite" class="hidden flex items-start justify-between gap-3 text-xs p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl">
                    <div class="flex items-start gap-2.5">
                        <span class="iconify text-base shrink-0 mt-0.5 text-red-500" data-icon="solar:danger-triangle-bold"></span>
                        <span id="gateway-error-text"></span>
                    </div>
                    <button type="button" onclick="hideCheckoutError()" aria-label="Dismiss notification" class="text-red-400 hover:text-red-600 cursor-pointer">
                        <span class="iconify text-base" data-icon="solar:close-circle-linear"></span>
                    </button>
                </div>

                <!-- Block 1: Account / User Details -->
                <div data-aos="fade-up" class="bg-white border border-slate-200/50 rounded-2xl p-6 space-y-4 shadow-sm">
                    <h3 class="font-heading font-bold text-base text-slate-900 flex items-center gap-2 border-b border-slate-100 pb-3">
                        <span class="iconify text-indigo-600 text-lg" data-icon="solar:user-bold"></span> 1. Buyer Account Details
                    </h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                        <div class="space-y-1">
                            <label class="block font-bold text-slate-400 uppercase tracking-widest text-[9px]">Full Name</label>
                            <input type="text" value="<?php echo h($current_user['name']); ?>" readonly class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-slate-500 outline-none cursor-not-allowed">
                        </div>
                        <div class="space-y-1">
                            <label class="block font-bold text-slate-400 uppercase tracking-widest text-[9px]">Email Address</label>
                            <input type="email" value="<?php echo h($current_user['email']); ?>" readonly class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-slate-500 outline-none cursor-not-allowed">
                        </div>
                    </div>
                </div>

                <!-- Block 2: Company Bank Details / Payment Method -->
                <div data-aos="fade-up" class="bg-white border border-slate-200/50 rounded-2xl p-6 space-y-4 shadow-sm">
                    <h3 class="font-heading font-bold text-base text-slate-900 flex items-center gap-2 border-b border-slate-100 pb-3">
                        <span class="iconify text-indigo-600 text-lg" data-icon="solar:card-transfer-bold"></span> 2. Choose Payment Method
                    </h3>
                    
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
                        <!-- Option 1: Bank Transfer -->
                        <label onclick="selectPaymentMethod('bank')" class="flex items-center gap-3 p-4 rounded-xl border-2 border-indigo-650 bg-indigo-50/10 cursor-pointer transition-all" id="pm-label-bank">
                            <input type="radio" name="payment_method" value="bank" checked class="w-4 h-4 text-indigo-600 focus:ring-indigo-600 accent-indigo-600">
                            <div class="text-left">
                                <span class="block text-xs font-bold text-slate-900">Bank Account Transfer</span>
                                <span class="block text-[10px] text-slate-400 mt-0.5">Upload screenshot proof of deposit.</span>
                            </div>
                        </label>
                        <!-- Option 2: Payment Gateway -->
                        <label onclick="selectPaymentMethod('gateway')" class="flex items-center gap-3 p-4 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer transition-all <?php echo !$any_gateway_enabled ? 'opacity-50 cursor-not-allowed' : ''; ?>" id="pm-label-gateway">
                            <input type="radio" name="payment_method" value="gateway" <?php echo !$any_gateway_enabled ? 'disabled' : ''; ?> class="w-4 h-4 text-indigo-600 focus:ring-indigo-600 accent-indigo-600">
                            <div class="text-left flex-grow">
                                <div class="flex items-center justify-between gap-1.5">
                                    <span class="block text-xs font-bold text-slate-900">Payment Gateway</span>
                                    <span class="bg-amber-100 text-amber-700 text-[8px] font-bold px-1.5 py-0.5 rounded uppercase tracking-wider scale-90"><?php echo !$any_gateway_enabled ? 'Offline' : 'Online'; ?></span>
                                </div>
                                <span class="block text-[10px] text-slate-400 mt-0.5">Card, wallet, bank and Raast in one secure checkout.</span>
                            </div>
                        </label>
                    </div>

                    <!-- Bank Transfer Account Details Info Box -->
                    <div id="bank-transfer-details-box" class="space-y-3">
                        <div class="bg-indigo-50/40 border border-indigo-100/50 p-5 rounded-2xl">
                            <p class="text-xs text-slate-650 whitespace-pre-line leading-relaxed font-mono"><?php echo h($company_bank); ?></p>
                        </div>
                        <p class="text-[11px] text-slate-400 font-light">Please transfer the grand total amount to the account above via internet banking, and capture a screenshot of the confirmation page.</p>
                    </div>
                </div>

                <!-- Block 3: Addresses Details -->
                <div data-aos="fade-up" class="bg-white border border-slate-200/50 rounded-2xl p-6 space-y-6 shadow-sm">
                    <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                        <h3 class="font-heading font-bold text-base text-slate-900 flex items-center gap-2">
                            <span class="iconify text-indigo-600 text-lg" data-icon="solar:map-point-bold"></span> 3. Delivery / Billing Address
                        </h3>
                        <?php if (count($user_addresses) > 0): ?>
                            <select id="address-template-select" onchange="autoFillAddress(this)" class="text-[11px] font-semibold bg-slate-50 border border-slate-200 rounded-lg px-2 py-1 outline-none text-slate-600">
                                <option value="">-- Autocomplete from saved addresses --</option>
                                <?php foreach ($user_addresses as $addr): ?>
                                    <option value="<?php echo h(json_encode($addr)); ?>"><?php echo h($addr['address_type'] === 'shipping' ? 'Shipping' : 'Billing'); ?>: <?php echo h($addr['name']); ?> - <?php echo h($addr['city']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <!-- Shipping Address Details -->
                    <div class="space-y-4">
                        <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Shipping Destination Address</h4>
                        
                        <div class="space-y-3.5 text-xs">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="space-y-1">
                                    <label class="block font-semibold text-slate-450">Recipient Full Name *</label>
                                    <input type="text" name="shipping_name" id="s_name" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-slate-800 outline-none focus:border-indigo-500">
                                </div>
                                <div class="space-y-1">
                                    <label class="block font-semibold text-slate-450">Contact Phone Number *</label>
                                    <input type="text" name="shipping_phone" id="s_phone" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-slate-800 outline-none focus:border-indigo-500">
                                </div>
                            </div>
                            <div class="space-y-1">
                                <label class="block font-semibold text-slate-450">Street Address *</label>
                                <input type="text" name="shipping_street" id="s_street" required placeholder="House/Flat No, Block, Street Name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-slate-800 outline-none focus:border-indigo-500">
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div class="space-y-1">
                                    <label class="block font-semibold text-slate-450">City *</label>
                                    <input type="text" name="shipping_city" id="s_city" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-slate-800 outline-none focus:border-indigo-500">
                                </div>
                                <div class="space-y-1">
                                    <label class="block font-semibold text-slate-450">Province / State</label>
                                    <input type="text" name="shipping_state" id="s_state" placeholder="e.g. Punjab" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-slate-800 outline-none focus:border-indigo-500">
                                </div>
                            </div>
                        </div>
                    </div>

                    <hr class="border-slate-200">

                    <!-- Billing Address Selector -->
                    <div class="space-y-4">
                        <div class="flex items-center gap-2.5">
                            <input type="checkbox" name="billing_same_as_shipping" id="billing_same" value="1" checked onchange="toggleBillingAddress(this)" class="w-4 h-4 rounded text-indigo-600 accent-indigo-600 border-slate-200 cursor-pointer">
                            <label for="billing_same" class="text-xs font-bold text-slate-800 cursor-pointer select-none">Billing Address is same as Shipping Address</label>
                        </div>

                        <!-- Secondary Billing Form -->
                        <div class="space-y-4 hidden" id="billing-fields-box">
                            <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Billing Destination Details</h4>
                            <div class="space-y-3.5 text-xs">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div class="space-y-1">
                                        <label class="block font-semibold text-slate-455">Billing Name *</label>
                                        <input type="text" name="billing_name" id="b_name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-slate-800 outline-none focus:border-indigo-500">
                                    </div>
                                    <div class="space-y-1">
                                        <label class="block font-semibold text-slate-455">Billing Phone *</label>
                                        <input type="text" name="billing_phone" id="b_phone" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-slate-800 outline-none focus:border-indigo-500">
                                    </div>
                                </div>
                                <div class="space-y-1">
                                    <label class="block font-semibold text-slate-455">Billing Street *</label>
                                    <input type="text" name="billing_street" id="b_street" placeholder="House/Flat No, Block, Street Name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-slate-800 outline-none focus:border-indigo-500">
                                </div>
                                <div class="grid grid-cols-2 gap-4">
                                    <div class="space-y-1">
                                        <label class="block font-semibold text-slate-455">Billing City *</label>
                                        <input type="text" name="billing_city" id="b_city" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-slate-800 outline-none focus:border-indigo-500">
                                    </div>
                                    <div class="space-y-1">
                                        <label class="block font-semibold text-slate-455">Billing State</label>
                                        <input type="text" name="billing_state" id="b_state" placeholder="e.g. Punjab" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 text-slate-800 outline-none focus:border-indigo-500">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Block 4: Payment Verification / Details -->
                <div data-aos="fade-up" class="bg-white border border-slate-200/50 rounded-2xl p-6 space-y-4 shadow-sm" id="checkout-block-4">
                    <!-- Title for Bank Transfer -->
                    <div id="block-4-bank-title" class="flex items-center gap-2 border-b border-slate-100 pb-3">
                        <span class="iconify text-indigo-600 text-lg" data-icon="solar:camera-bold"></span> 
                        <h3 class="font-heading font-bold text-base text-slate-900">4. Upload Transaction Screenshot Proof</h3>
                    </div>
                    <!-- Title for Gateway -->
                    <div id="block-4-gateway-title" class="flex items-center gap-2 border-b border-slate-100 pb-3 hidden">
                        <span class="iconify text-indigo-600 text-lg" data-icon="solar:card-bold"></span> 
                        <h3 class="font-heading font-bold text-base text-slate-900">4. Secure Hosted Payment Redirect</h3>
                    </div>

                    <!-- Content 1: Bank Transfer Screenshot Upload -->
                    <div id="block-4-bank-content" class="space-y-3">
                        <label class="block text-xs font-semibold text-slate-500">Please upload your payment confirmation receipt screenshot (Max 5MB, JPG/PNG/WEBP): *</label>
                        <input type="file" name="screenshot" id="screenshot-file-input" accept="image/*" required class="block w-full text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 cursor-pointer">
                    </div>

                    <!-- Content 2: Hosted Payment Gateway Selection (Radio List) -->
                    <div id="block-4-gateway-content" class="space-y-4 hidden">
                        <p class="text-xs font-semibold text-slate-600">Select your preferred secure payment gateway:</p>
                        <div class="grid grid-cols-1 gap-3">
                            <?php $first_gw_checked = false; ?>
                            <?php if ($any_gateway_enabled): ?>
                                <label class="flex items-start gap-3 p-4 rounded-xl border border-slate-200 hover:border-indigo-400 hover:bg-indigo-50/30 cursor-pointer transition-all">
                                    <input type="radio" name="gateway_provider" value="rapid" <?php if (!$first_gw_checked) { echo 'checked'; $first_gw_checked = true; } ?> class="mt-0.5 w-4 h-4 text-indigo-600 accent-indigo-600">
                                    <div class="text-xs">
                                        <span class="font-bold text-slate-900 block">Rapid Gateway</span>
                                        <span class="text-slate-500">Card, JazzCash, EasyPaisa, Bank &amp; Raast — redirected to Rapid Gateway's secure checkout page.</span>
                                    </div>
                                </label>
                            <?php endif; ?>
                            <?php if (!empty($alfa_gateway['enabled'])): ?>
                                <label class="flex items-start gap-3 p-4 rounded-xl border border-slate-200 hover:border-indigo-400 hover:bg-indigo-50/30 cursor-pointer transition-all">
                                    <input type="radio" name="gateway_provider" value="alfa" <?php if (!$first_gw_checked) { echo 'checked'; $first_gw_checked = true; } ?> class="mt-0.5 w-4 h-4 text-indigo-600 accent-indigo-600">
                                    <div class="text-xs">
                                        <span class="font-bold text-slate-900 block">Alfa Payment Gateway (Bank Alfalah)</span>
                                        <span class="text-slate-500">Credit/Debit Card &amp; Bank Alfalah — redirected securely to Bank Alfalah's payment page.</span>
                                    </div>
                                </label>
                            <?php endif; ?>
                        </div>
                        <div class="bg-blue-50 border border-blue-100 p-4 rounded-xl text-xs text-blue-800 flex items-start gap-2.5">
                            <span class="iconify text-lg shrink-0 mt-0.5 text-blue-600" data-icon="solar:shield-check-bold"></span>
                            <div>
                                <strong class="font-bold block mb-0.5">Secure External Redirect</strong>
                                No card or wallet details are entered on our website. Clicking below redirects you to the selected gateway's official hosted checkout page.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Complete place order action trigger -->
                <button type="submit" class="btn-primary w-full py-4 rounded-xl shadow-lg flex items-center justify-center gap-2 cursor-pointer font-bold tracking-wider">
                    <span class="iconify text-lg" data-icon="solar:shop-bold"></span> Place Order Now
                </button>
            </form>

            <!-- Right Side: Order summary & Cart price -->
            <div class="space-y-6">
                
                <!-- Summary Card -->
                <div data-aos="fade-up" class="bg-white border border-slate-200/50 rounded-2xl p-6 space-y-6 shadow-sm">
                    <h3 class="font-heading font-bold text-lg text-slate-900">Checkout Summary</h3>
                    
                    <!-- Items list -->
                    <div class="space-y-3 max-h-48 overflow-y-auto pr-1 scrollbar-thin">
                        <?php foreach ($items as $item): ?>
                            <div class="flex items-center gap-3 text-xs">
                                <img loading="lazy" decoding="async" src="<?php echo h($item['image']); ?>" class="w-10 h-10 object-cover rounded-lg border border-slate-200/50" alt="product">
                                <div class="min-w-0 flex-grow">
                                    <h4 class="font-bold text-slate-900 truncate"><?php echo h($item['title']); ?></h4>
                                    <span class="text-[10px] text-slate-400 font-mono">Qty: <?php echo $item['quantity']; ?></span>
                                </div>
                                <span class="font-bold text-slate-700"><?php echo h(format_price((float)($item['price'] * $item['quantity']))); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <hr class="border-slate-100">

                    <!-- Prices breakdown -->
                    <div class="space-y-3 text-xs">
                        <div class="flex justify-between text-slate-550">
                            <span>Cart Subtotal:</span>
                            <span><?php echo h(format_price((float)($subtotal))); ?></span>
                        </div>
                        <div id="checkout-discount-row" class="flex justify-between text-emerald-600 hidden">
                            <span>Discount (<span id="checkout-discount-percent">0</span>%):</span>
                            <span>-<?php echo h(get_active_currency()['symbol']); ?> <span id="checkout-discount-amount">0</span></span>
                        </div>
                        <div class="flex justify-between text-slate-550">
                            <span id="checkout-tax-label"><?php echo h((get_applicable_tax()['tax_name'] ?? 'Tax') . ' (' . rtrim(rtrim(number_format((float)(get_applicable_tax()['rate_percent'] ?? 0), 2, '.', ''), '0'), '.') . '%):'); ?></span>
                            <span id="checkout-tax-amount"><?php echo h(format_price(round($subtotal * (((float)(get_applicable_tax()['rate_percent'] ?? 0)) / 100), 2))); ?></span>
                        </div>
                        <hr class="border-slate-100">
                        <div class="flex justify-between items-center font-bold text-slate-900 text-sm">
                            <span>Grand Total:</span>
                            <span id="checkout-grand-total" class="font-heading text-base text-indigo-650"><?php echo h(format_price($subtotal + round($subtotal * (((float)(get_applicable_tax()['rate_percent'] ?? 0)) / 100), 2))); ?></span>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    <?php endif; ?>
</section>

<script>
document.addEventListener("DOMContentLoaded", () => {
    // Read and apply coupon from sessionStorage
    const promoCode = sessionStorage.getItem("applied_coupon");
    const promoDiscount = parseFloat(sessionStorage.getItem("applied_discount") || "0");
    
    if (promoCode && promoDiscount > 0) {
        document.getElementById("checkout-coupon-code").value = promoCode;
        
        // Render discount calculations on Checkout sidebar
        const subtotal = <?php echo $subtotal; ?>;
        const discountAmount = Math.round(subtotal * (promoDiscount / 100));
        const taxable = Math.max(0, subtotal - discountAmount);
        const taxCfg = window.DAMEOSAI_TAX || { name: 'Tax', rate: 0 };
        const taxRate = Math.max(0, parseFloat(taxCfg.rate) || 0);
        const taxAmount = taxRate > 0 ? (taxable * (taxRate / 100)) : 0;
        const grandTotal = taxable + taxAmount;
        const taxLbl = document.getElementById("checkout-tax-label");
        const taxAmt = document.getElementById("checkout-tax-amount");
        if (taxLbl) taxLbl.textContent = `${taxCfg.name || 'Tax'} (${taxRate}%):`;
        if (taxAmt) taxAmt.textContent = formatPKR(taxAmount);
        
        const discRow = document.getElementById("checkout-discount-row");
        const discPct = document.getElementById("checkout-discount-percent");
        const discAmt = document.getElementById("checkout-discount-amount");
        const grandTotalEl = document.getElementById("checkout-grand-total");
        
        if (discRow && discPct && discAmt && grandTotalEl) {
            discRow.classList.remove("hidden");
            discPct.textContent = promoDiscount;
            discAmt.textContent = formatPKR(discountAmount).replace(/^[^\d]+/, '').trim();
            grandTotalEl.textContent = formatPKR(grandTotal);
        }
    }
});

// Toggle payment methods inputs and styles
function showCheckoutError(message) {
    const box = document.getElementById('gateway-error-notice');
    const text = document.getElementById('gateway-error-text');
    if (box && text) {
        text.textContent = message || 'Could not start secure payment. Please try again.';
        box.classList.remove('hidden');
        box.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}
function hideCheckoutError() {
    const box = document.getElementById('gateway-error-notice');
    if (box) box.classList.add('hidden');
}
function selectPaymentMethod(method) {
    const radioBank = document.querySelector('input[name="payment_method"][value="bank"]');
    const radioGateway = document.querySelector('input[name="payment_method"][value="gateway"]');
    
    const labelBank = document.getElementById('pm-label-bank');
    const labelGateway = document.getElementById('pm-label-gateway');
    
    const bankDetails = document.getElementById('bank-transfer-details-box');
    
    const titleBank = document.getElementById('block-4-bank-title');
    const titleGateway = document.getElementById('block-4-gateway-title');
    const contentBank = document.getElementById('block-4-bank-content');
    const contentGateway = document.getElementById('block-4-gateway-content');
    
    const screenshotInput = document.getElementById('screenshot-file-input');
    const submitBtn = document.querySelector('button[type="submit"]');

    if (!radioBank || !radioGateway) return;

    if (method === 'bank') {
        radioBank.checked = true;
        radioGateway.checked = false;
        
        labelBank.className = "flex items-center gap-3 p-4 rounded-xl border-2 border-indigo-650 bg-indigo-50/10 cursor-pointer transition-all";
        labelGateway.className = "flex items-center gap-3 p-4 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer transition-all";
        
        bankDetails.classList.remove('hidden');
        
        titleBank.classList.remove('hidden');
        titleGateway.classList.add('hidden');
        contentBank.classList.remove('hidden');
        contentGateway.classList.add('hidden');
        
        screenshotInput.required = true;
        submitBtn.disabled = false;
        submitBtn.className = "btn-primary w-full py-4 rounded-xl shadow-lg flex items-center justify-center gap-2 cursor-pointer font-bold tracking-wider";
        submitBtn.innerHTML = '<span class="iconify text-lg" data-icon="solar:shop-bold"></span> Place Order Now';
    } else {
        radioGateway.checked = true;
        radioBank.checked = false;
        
        labelBank.className = "flex items-center gap-3 p-4 rounded-xl border border-slate-200 hover:bg-slate-50 cursor-pointer transition-all";
        labelGateway.className = "flex items-center gap-3 p-4 rounded-xl border-2 border-indigo-650 bg-indigo-50/10 cursor-pointer transition-all";
        
        bankDetails.classList.add('hidden');
        
        titleBank.classList.add('hidden');
        titleGateway.classList.remove('hidden');
        contentBank.classList.add('hidden');
        contentGateway.classList.remove('hidden');
        
        screenshotInput.required = false;
        submitBtn.disabled = <?php echo $any_gateway_enabled ? 'false' : 'true'; ?>;
        submitBtn.className = <?php echo $any_gateway_enabled
            ? "'btn-primary w-full py-4 rounded-xl shadow-lg flex items-center justify-center gap-2 cursor-pointer font-bold tracking-wider'"
            : "'w-full py-4 rounded-xl font-bold tracking-wider text-slate-400 bg-slate-100 cursor-not-allowed flex items-center justify-center gap-2'"; ?>;
        submitBtn.innerHTML = <?php echo $any_gateway_enabled ? "'<span class=\"iconify text-lg\" data-icon=\"solar:arrow-right-bold\"></span> Proceed to Secure Payment'" : "'<span class=\"iconify text-lg\" data-icon=\"solar:lock-keyhole-bold\"></span> Payment Gateway Disabled'"; ?>;
    }
}

<?php if ($any_gateway_enabled): ?>
document.querySelector('form[enctype="multipart/form-data"]').addEventListener('submit', async function (event) {
    if (document.querySelector('input[name="payment_method"]:checked')?.value !== 'gateway') return;
    event.preventDefault();
    const button = this.querySelector('button[type="submit"]');
    const csrfToken = this.querySelector('[name="csrf_token"]').value;
    const phoneInput = this.querySelector('[name="shipping_phone"]');
    hideCheckoutError();
    const provider = document.querySelector('input[name="gateway_provider"]:checked')?.value || '';
    if (!provider) {
        showCheckoutError('Please select a payment gateway.');
        return;
    }
    button.disabled = true;
    button.textContent = 'Redirecting to secure payment...';
    const payload = new FormData();
    payload.set('csrf_token', csrfToken);
    if (phoneInput && phoneInput.value.trim()) {
        payload.set('shipping_phone', phoneInput.value.trim());
    }
    const endpoint = provider === 'alfa'
        ? '<?php echo h(app_base_url()); ?>assets/helper/helper.php?action=alfa-checkout'
        : '<?php echo h(app_base_url()); ?>assets/helper/helper.php?action=rapidgateway-checkout';
    try {
        const response = await fetch(endpoint, { method: 'POST', body: payload });
        const result = await response.json();
        if (!result.success) {
            const gatewayLabel = provider === 'alfa' ? 'Alfa Payment Gateway' : 'Rapid Gateway';
            throw new Error(gatewayLabel + ' got an error.');
        }
        if (provider === 'alfa' && result.action_url && result.fields) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = result.action_url;
            Object.entries(result.fields).forEach(([key, value]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = key;
                input.value = String(value);
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
            return;
        }
        if (!result.redirect_url) {
            throw new Error((provider === 'alfa' ? 'Alfa Payment Gateway' : 'Rapid Gateway') + ' got an error.');
        }
        window.location.href = result.redirect_url;
    } catch (error) {
        showCheckoutError(error.message);
        button.disabled = false;
        button.textContent = 'Proceed to Secure Payment';
    }
});
<?php endif; ?>

// Toggle visibility of separate billing fields
function toggleBillingAddress(chk) {
    const box = document.getElementById("billing-fields-box");
    const inputs = box.querySelectorAll("input");
    
    if (chk.checked) {
        box.classList.add("hidden");
        inputs.forEach(input => input.removeAttribute("required"));
    } else {
        box.classList.remove("hidden");
        inputs.forEach(input => {
            if (input.id !== "b_state") { // state is optional
                input.setAttribute("required", "true");
            }
        });
    }
}

// Autocomplete fields from user's template selection
function autoFillAddress(select) {
    const val = select.value;
    if (!val) return;
    
    try {
        const addr = JSON.parse(val);
        
        // Fill shipping fields
        document.getElementById("s_name").value = addr.name || '';
        document.getElementById("s_phone").value = addr.phone || '';
        document.getElementById("s_street").value = addr.street || '';
        document.getElementById("s_city").value = addr.city || '';
        document.getElementById("s_state").value = addr.state || '';
        
        // Trigger billing toggle check
        const chk = document.getElementById("billing_same");
        if (!chk.checked) {
            document.getElementById("b_name").value = addr.name || '';
            document.getElementById("b_phone").value = addr.phone || '';
            document.getElementById("b_street").value = addr.street || '';
            document.getElementById("b_city").value = addr.city || '';
            document.getElementById("b_state").value = addr.state || '';
        }
    } catch (e) {
        console.error("Address auto fill parse error", e);
    }
}
</script>




<?php
include dirname(__DIR__) . '/assets/php/footer.php';
?>
