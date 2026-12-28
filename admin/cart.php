<?php
/**
 * Dameosai - Admin Cart Analytics & Abandoned Carts Manager
 */
require_once dirname(__DIR__) . '/db/config.php';
require_once dirname(__DIR__) . '/assets/php/admin_pagination.php';
require_admin();

$tab = $_GET['tab'] ?? 'carts';
$error_message = (string)($_SESSION['flash_cart_error'] ?? '');
$success_message = (string)($_SESSION['flash_cart_success'] ?? '');
unset($_SESSION['flash_cart_error'], $_SESSION['flash_cart_success']);

// Handle AJAX Fetch cart items handler
if (isset($_GET['action']) && $_GET['action'] === 'get_cart_details') {
    header('Content-Type: application/json');
    $user_id = trim($_GET['user_id'] ?? '');
    $cart_details = [];
    if (!empty($user_id)) {
        try {
            $stmt = $pdo->prepare("SELECT c.service_id, c.quantity, c.created_at, s.title, s.price, s.image FROM cart c JOIN services s ON c.service_id = s.id WHERE c.user_id = ?");
            $stmt->execute([$user_id]);
            $cart_details = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            // Fail silently
        }
    }
    echo json_encode($cart_details);
    exit;
}

// Handle AJAX Fetch order items handler
if (isset($_GET['action']) && $_GET['action'] === 'get_order_details') {
    header('Content-Type: application/json');
    $order_id = (int)($_GET['order_id'] ?? 0);
    $order_details = [];
    if ($order_id > 0) {
        try {
            $stmt = $pdo->prepare("SELECT oi.price, oi.quantity, s.title, s.category, s.image FROM order_items oi JOIN services s ON oi.service_id = s.id WHERE oi.order_id = ?");
            $stmt->execute([$order_id]);
            $order_details = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            // Fail silently
        }
    }
    echo json_encode($order_details);
    exit;
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token check failed. Please refresh.";
    } 
    // Action 1: Clear Cart for specific user
    elseif (isset($_POST['clear_user_cart_id'])) {
        $user_id = trim($_POST['clear_user_cart_id'] ?? '');
        try {
            $stmt = $pdo->prepare("DELETE FROM cart WHERE user_id = ?");
            $stmt->execute([$user_id]);
            
            $success_message = "User's shopping cart has been cleared successfully.";
            log_activity('system', 'Cleared User Cart', "User ID: $user_id");
        } catch (PDOException $e) {
            $error_message = "Failed to clear the shopping cart.";
        }
    }
    // Action 2: Save Bank details
    elseif (isset($_POST['save_bank_details'])) {
        $bank_details = trim($_POST['bank_details_text'] ?? '');
        try {
            $stmt = $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = 'bank_details'");
            $stmt->execute([$bank_details]);
            $success_message = "Company bank details updated successfully.";
            log_activity('system', 'Updated Bank Details', $bank_details);
        } catch (PDOException $e) {
            $error_message = "Failed to update bank details.";
        }
    }
    elseif (isset($_POST['save_rapid_gateway'])) {
        $existing_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'rapid_gateway_config' LIMIT 1");
        $existing_stmt->execute();
        $existing = json_decode((string)$existing_stmt->fetchColumn(), true);
        if (!is_array($existing)) $existing = [];

        $environment = strtoupper(trim((string)($_POST['rapid_environment'] ?? 'TEST')));
        if (!in_array($environment, ['TEST', 'LIVE'], true)) $environment = 'TEST';

        $new_client_secret = trim((string)($_POST['rapid_client_secret'] ?? ''));
        $new_webhook_secret = trim((string)($_POST['rapid_webhook_secret'] ?? ''));
        $new_prev_webhook_secret = trim((string)($_POST['rapid_previous_webhook_secret'] ?? ''));

        $gateway = [
            'enabled' => isset($_POST['rapid_enabled']),
            'environment' => $environment,
            'base_url' => rapid_gateway_normalize_base_url((string)($_POST['rapid_base_url'] ?? 'https://secure.rapid-gateway.com')),
            'merchant_id' => trim((string)($_POST['rapid_merchant_id'] ?? '')),
            'client_id' => trim((string)($_POST['rapid_client_id'] ?? '')),
            'client_secret' => $new_client_secret !== '' ? $new_client_secret : (string)($existing['client_secret'] ?? ''),
            'publishable_key' => trim((string)($_POST['rapid_publishable_key'] ?? '')),
            'webhook_secret' => $new_webhook_secret !== '' ? $new_webhook_secret : (string)($existing['webhook_secret'] ?? ''),
            'previous_webhook_secret' => $new_prev_webhook_secret !== '' ? $new_prev_webhook_secret : (string)($existing['previous_webhook_secret'] ?? ''),
        ];
        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('rapid_gateway_config', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $stmt->execute([json_encode($gateway)]);
        $success_message = 'Rapid Gateway settings saved.';
    }
    elseif (isset($_POST['save_alfa_gateway'])) {
        $existing_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'alfa_gateway_config' LIMIT 1");
        $existing_stmt->execute();
        $existing = json_decode((string)$existing_stmt->fetchColumn(), true);
        if (!is_array($existing)) $existing = [];

        $environment = strtoupper(trim((string)($_POST['alfa_environment'] ?? 'TEST')));
        if (!in_array($environment, ['TEST', 'LIVE'], true)) $environment = 'TEST';

        $keep_secret = static function (string $field, string $key) use ($existing): string {
            $val = trim((string)($_POST[$field] ?? ''));
            return $val !== '' ? $val : (string)($existing[$key] ?? '');
        };

        $alfa = [
            'enabled' => isset($_POST['alfa_enabled']),
            'environment' => $environment,
            'merchant_id' => trim((string)($_POST['alfa_merchant_id'] ?? '')),
            'store_id' => trim((string)($_POST['alfa_store_id'] ?? '')),
            'channel_id' => trim((string)($_POST['alfa_channel_id'] ?? '1001')) ?: '1001',
            'transaction_type_id' => trim((string)($_POST['alfa_transaction_type_id'] ?? '3')) ?: '3',
            'merchant_username' => trim((string)($_POST['alfa_merchant_username'] ?? '')),
            'merchant_password' => $keep_secret('alfa_merchant_password', 'merchant_password'),
            'merchant_hash' => $keep_secret('alfa_merchant_hash', 'merchant_hash'),
            'key1' => $keep_secret('alfa_key1', 'key1'),
            'key2' => $keep_secret('alfa_key2', 'key2'),
            'return_url' => trim((string)($_POST['alfa_return_url'] ?? '')),
            'listener_url' => trim((string)($_POST['alfa_listener_url'] ?? '')),
        ];
        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('alfa_gateway_config', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $stmt->execute([json_encode($alfa)]);
        $success_message = 'Alfa Payment Gateway settings saved.';
    }
    elseif (isset($_POST['save_invoice_template'])) {
        $existing_inv = invoice_template_config($pdo);
        $brand_mode = strtolower(trim((string)($_POST['inv_brand_mode'] ?? 'both')));
        if (!in_array($brand_mode, ['both', 'logo', 'name'], true)) {
            $brand_mode = 'both';
        }
        $accent = trim((string)($_POST['inv_accent_color'] ?? '#0066cc'));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) {
            $accent = '#0066cc';
        }
        $logo_width = (string)max(60, min(220, (int)($_POST['inv_logo_width'] ?? 110)));
        $inv_logo_path = $existing_inv['logo_path'];
        $footer_align = strtolower(trim((string)($_POST['inv_footer_align'] ?? 'left')));
        if (!in_array($footer_align, ['left', 'center', 'right'], true)) {
            $footer_align = 'left';
        }
        $footer_image_width = (string)max(40, min(240, (int)($_POST['inv_footer_image_width'] ?? 90)));
        $inv_footer_image_path = $existing_inv['footer_image_path'];

        if (!empty($_POST['inv_remove_logo'])) {
            if ($inv_logo_path !== '') {
                delete_private_upload($inv_logo_path, 'logo');
            }
            $inv_logo_path = '';
        }
        if (!empty($_POST['inv_remove_footer_image'])) {
            if ($inv_footer_image_path !== '') {
                delete_private_upload($inv_footer_image_path, 'logo');
            }
            $inv_footer_image_path = '';
        }

        if (isset($_FILES['inv_logo_file']) && ($_FILES['inv_logo_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $file = $_FILES['inv_logo_file'];
            $allowed_mimes = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/jpg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            if ($file['size'] > 2 * 1024 * 1024) {
                $error_message = 'Invoice logo must be 2 MB or smaller.';
            } elseif (!isset($allowed_mimes[$mime])) {
                $error_message = 'Invoice logo must be PNG, JPG, WebP, or GIF.';
            } else {
                $logo_dir = upload_subdir('logo');
                if (!is_dir($logo_dir)) {
                    @mkdir($logo_dir, 0755, true);
                }
                $new_logo = 'invoice_logo_' . bin2hex(random_bytes(8)) . '.' . $allowed_mimes[$mime];
                if (move_uploaded_file($file['tmp_name'], $logo_dir . $new_logo)) {
                    if ($inv_logo_path !== '') {
                        delete_private_upload($inv_logo_path, 'logo');
                    }
                    $inv_logo_path = 'uploads/logo/' . $new_logo;
                } else {
                    $error_message = 'Failed to save uploaded invoice logo.';
                }
            }
        }

        if ($error_message === '' && isset($_FILES['inv_footer_image_file']) && ($_FILES['inv_footer_image_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $file = $_FILES['inv_footer_image_file'];
            $allowed_mimes = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/jpg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            if ($file['size'] > 2 * 1024 * 1024) {
                $error_message = 'Footer image must be 2 MB or smaller.';
            } elseif (!isset($allowed_mimes[$mime])) {
                $error_message = 'Footer image must be PNG, JPG, WebP, or GIF.';
            } else {
                $logo_dir = upload_subdir('logo');
                if (!is_dir($logo_dir)) {
                    @mkdir($logo_dir, 0755, true);
                }
                $new_fimg = 'invoice_footer_' . bin2hex(random_bytes(8)) . '.' . $allowed_mimes[$mime];
                if (move_uploaded_file($file['tmp_name'], $logo_dir . $new_fimg)) {
                    if ($inv_footer_image_path !== '') {
                        delete_private_upload($inv_footer_image_path, 'logo');
                    }
                    $inv_footer_image_path = 'uploads/logo/' . $new_fimg;
                } else {
                    $error_message = 'Failed to save uploaded footer image.';
                }
            }
        }

        if ($error_message === '') {
            $inv_cfg = [
                'brand_mode' => $brand_mode,
                'logo_path' => $inv_logo_path,
                'logo_width' => $logo_width,
                'company_name' => trim((string)($_POST['inv_company_name'] ?? 'DAMEOSAI')) ?: 'DAMEOSAI',
                'tagline' => trim((string)($_POST['inv_tagline'] ?? app_absolute_url())) ?: app_absolute_url(),
                'document_title_unpaid' => trim((string)($_POST['inv_doc_title_unpaid'] ?? 'ORDER INVOICE')) ?: 'ORDER INVOICE',
                'document_title_paid' => trim((string)($_POST['inv_doc_title_paid'] ?? 'PAYMENT RECEIPT')) ?: 'PAYMENT RECEIPT',
                'invoice_prefix' => trim((string)($_POST['inv_prefix'] ?? 'INV-')) ?: 'INV-',
                'currency_label' => trim((string)($_POST['inv_currency'] ?? 'Rs.')) ?: 'Rs.',
                'support_email' => trim((string)($_POST['inv_support_email'] ?? '')) ?: 'support@dameosai.com',
                'support_phone' => trim((string)($_POST['inv_support_phone'] ?? '')),
                'address' => trim((string)($_POST['inv_address'] ?? '')),
                'tax_id' => trim((string)($_POST['inv_tax_id'] ?? '')),
                'accent_color' => $accent,
                'terms_note' => trim((string)($_POST['inv_terms_note'] ?? '')),
                'footer_note' => trim((string)($_POST['inv_footer_note'] ?? 'Thank you for your purchase with Dameosai!')) ?: 'Thank you for your purchase with Dameosai!',
                'footer_align' => $footer_align,
                'footer_image_path' => $inv_footer_image_path,
                'footer_image_width' => $footer_image_width,
                'show_customer_email' => isset($_POST['inv_show_customer_email']) ? '1' : '0',
                'show_payment_ref' => isset($_POST['inv_show_payment_ref']) ? '1' : '0',
                'show_category' => isset($_POST['inv_show_category']) ? '1' : '0',
                'show_terms' => isset($_POST['inv_show_terms']) ? '1' : '0',
                'custom_html_enabled' => isset($_POST['inv_custom_html_enabled']) ? '1' : '0',
                'custom_html' => substr((string)($_POST['inv_custom_html'] ?? ''), 0, 30000),
            ];
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('invoice_template_config', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
            $stmt->execute([json_encode($inv_cfg)]);
            $success_message = 'Invoice template settings saved to database.';
            log_activity('system', 'Updated Invoice Template', ['brand_mode' => $brand_mode, 'custom_html_enabled' => $inv_cfg['custom_html_enabled']]);
        }
        if ($error_message !== '') {
            $_SESSION['flash_cart_error'] = $error_message;
        } else {
            $_SESSION['flash_cart_success'] = $success_message;
        }
        header('Location: cart?tab=invoice', true, 303);
        exit;
    }
    // Action 3: Update Order Status
    elseif (isset($_POST['update_order_status'])) {
        $order_id = (int)$_POST['order_id'];
        $new_status = trim($_POST['status'] ?? '');
        $download_file = trim($_POST['download_file'] ?? '');
        $license_key = trim($_POST['license_key'] ?? '');
        
        try {
            // Get order and user details
            $o_stmt = $pdo->prepare("SELECT o.*, u.email, u.name FROM orders o JOIN users u ON o.user_id = u.id WHERE o.id = ?");
            $o_stmt->execute([$order_id]);
            $order_info = $o_stmt->fetch();
            
            if ($order_info) {
                $pm = strtolower(trim((string)($order_info['payment_method'] ?? 'bank')));
                if (in_array($pm, ['gateway', 'alfa'], true)) {
                    $error_message = "Payment gateway orders are updated automatically and cannot be modified manually.";
                } else {
                $old_status = $order_info['status'];
                
                $stmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
                $stmt->execute([$new_status, $order_id]);
                
                $success_message = "Order " . h($order_info['order_no']) . " status updated to " . h($new_status);
                log_activity('system', 'Updated Order Status', "Order ID: $order_id\nOrder No: {$order_info['order_no']}\nOld Status: $old_status\nNew Status: $new_status");
                
                // If order is Approved or Completed, send the download/license email!
                if ($new_status === 'Approved' || $new_status === 'Completed') {
                    // Fetch items to verify categories and get product files/ids
                    $items_stmt = $pdo->prepare("
                        SELECT oi.service_id, oi.price, oi.quantity, s.title, s.category, s.file_path 
                        FROM order_items oi 
                        JOIN services s ON oi.service_id = s.id 
                        WHERE oi.order_id = ?
                    ");
                    $items_stmt->execute([$order_id]);
                    $order_items = $items_stmt->fetchAll();
                    
                    $is_web = false;
                    $item_titles = [];
                    $delivery_items_html = '';
                    $site_url = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
                    
                    foreach ($order_items as $item) {
                        $item_titles[] = $item['title'];
                        if ($item['category'] === 'web-templates') {
                            $is_web = true;
                        }
                        
                        $allocated_key = null;
                        $download_link = null;
                        
                        // 1. Try to assign an available product key for this service (skip for web-templates)
                        if ($item['category'] !== 'web-templates') {
                            $key_stmt = $pdo->prepare("SELECT id, product_key, download_url FROM product_keys WHERE service_id = ? AND status = 'available' LIMIT 1");
                            $key_stmt->execute([$item['service_id']]);
                            $assigned_key_row = $key_stmt->fetch();
                            
                            if ($assigned_key_row) {
                                $allocated_key = $assigned_key_row['product_key'];
                                // Mark as assigned
                                $assign_stmt = $pdo->prepare("UPDATE product_keys SET status = 'assigned', order_id = ?, assigned_at = NOW() WHERE id = ?");
                                $assign_stmt->execute([$order_id, $assigned_key_row['id']]);
                                
                                // Check download override
                                if (!empty($assigned_key_row['download_url'])) {
                                    $download_link = $assigned_key_row['download_url'];
                                }
                            }
                        }
                        
                        // 2. If no download override is found, fall back to service's own file_path
                        if (empty($download_link) && !empty($item['file_path'])) {
                            $download_link = $site_url . $item['file_path'];
                        }
                        
                        // 3. Build product delivery html (Inline layout: Title - Download Link [License Key: KEY])
                        if (!empty($allocated_key) || !empty($download_link)) {
                            $delivery_items_html .= '<div style="margin: 12px 0; padding: 10px 0; border-bottom: 1px dashed #e5e5ea; font-family: sans-serif; font-size: 13px; color: #333333; text-align: left;">';
                            $delivery_items_html .= '<strong>' . h($item['title']) . '</strong>';
                            if (!empty($download_link)) {
                                $delivery_items_html .= ' &mdash; <a href="' . h($download_link) . '" style="color: #0066cc; text-decoration: none; font-weight: bold;">Download Source</a>';
                            }
                            if (!empty($allocated_key)) {
                                $delivery_items_html .= ' <span style="background: #e5e5ea; padding: 2px 6px; border-radius: 4px; font-family: monospace; font-size: 11px; font-weight: bold; margin-left: 8px; color: #1d1d1f;">License Key: ' . h($allocated_key) . '</span>';
                            }
                            $delivery_items_html .= '</div>';
                        }
                    }
                    $items_list_str = implode(', ', $item_titles);
                    
                    // Manual admin overrides backup
                    $manual_delivery_html = '';
                    if (!empty($license_key) || !empty($download_file)) {
                        $manual_delivery_html .= '<div style="background-color: #fafafc; border: 1px solid #e0e0e0; padding: 20px; border-radius: 12px; margin-bottom: 20px; font-family: sans-serif; text-align: left;">';
                        $manual_delivery_html .= '<h4 style="margin: 0 0 10px 0; color: #1d1d1f; font-size: 14px; font-weight: bold;">Manual Administrator Delivery Attachment</h4>';
                        if (!empty($license_key)) {
                            $manual_delivery_html .= '<p style="margin: 5px 0; font-size: 13px; color: #333333;"><strong>License / Activation Key:</strong> <code style="font-family: monospace; background: #e0e0e0; padding: 2px 6px; border-radius: 4px; font-weight: bold;">' . h($license_key) . '</code></p>';
                        }
                        if (!empty($download_file)) {
                            $manual_delivery_html .= '<p style="margin: 5px 0; font-size: 13px; color: #333333;"><strong>Attachment File:</strong> ' . h($download_file) . '</p>';
                        }
                        $manual_delivery_html .= '</div>';
                    }
                    
                    $attachments = [];
                    // Handle attachment if file is chosen
                    if (!empty($download_file)) {
                        $downloads_dir = dirname(__DIR__) . '/downloads/';
                        $file_path_attach = $downloads_dir . basename($download_file);
                        if (file_exists($file_path_attach)) {
                            $attachments[] = $file_path_attach;
                        }
                    }
                    
                    // Attach updated PAID receipt/invoice PDF/HTML
                    if (function_exists('generate_order_invoice_file')) {
                        $paid_invoice = generate_order_invoice_file($pdo, $order_id);
                        if ($paid_invoice && file_exists($paid_invoice)) {
                            $attachments[] = $paid_invoice;
                        }
                    }

                    // Construct email body
                    $tracking_url = $site_url . "track-order?ord=" . urlencode($order_info['order_no']);
                    $subject = "Payment Receipt (PAID) & Digital Delivery - " . $order_info['order_no'];
                    
                    $review_section = '';
                    if (isset($_POST['send_review_link']) && $_POST['send_review_link'] === '1') {
                        $to_email = $order_info['email'];
                        $token = generate_review_token((string)$to_email);
                        $review_url = $site_url . "review?email=" . urlencode($to_email) . "&token=" . $token;
                        
                        $review_section = '
                        <div style="background-color: #fafafc; border: 1px solid #e0e0e0; padding: 15px 20px; border-radius: 12px; margin-top: 25px; margin-bottom: 20px; text-align: left; font-family: sans-serif;">
                            <h4 style="margin: 0 0 5px 0; color: #1d1d1f; font-size: 13px; font-weight: bold;">We Value Your Feedback!</h4>
                            <p style="margin: 0 0 10px 0; font-size: 12px; color: #666666; line-height: 1.5;">Since your order has been delivered, could you please take a moment to leave a review of our services?</p>
                            <a href="' . $review_url . '" style="color: #0066cc; font-size: 12px; font-weight: bold; text-decoration: none; border-bottom: 1px solid #0066cc;">Submit Your Review &rarr;</a>
                        </div>';
                    }

                    $message_body = '
                    <div style="font-family: \'Outfit\', Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 30px; border: 1px solid #e0e0e0; border-radius: 18px; background-color: #ffffff;">
                        <div style="text-align: center; margin-bottom: 25px;">
                            <h2 style="color: #0066cc; margin: 0; font-size: 24px; font-weight: bold; tracking-tight: -0.5px;">DAMEOSAI</h2>
                            <p style="color: #7a7a7a; font-size: 12px; margin: 5px 0 0 0; text-transform: uppercase; tracking-widest: 1px;">Digital Delivery Portal</p>
                        </div>
                        <hr style="border: 0; border-top: 1px solid #eeeeee;">
                        <div style="margin: 25px 0;">
                            <p style="font-size: 16px; color: #1d1d1f; font-weight: 600;">Dear ' . h($order_info['name']) . ',</p>
                            <p style="font-size: 14px; color: #333333; line-height: 1.6;">
                                We are pleased to inform you that your payment validation is complete and your order <strong style="font-family: monospace;">' . h($order_info['order_no']) . '</strong> has been approved!
                            </p>
                            <p style="font-size: 14px; color: #333333; line-height: 1.6; margin-top: 10px; margin-bottom: 20px;">
                                <strong>Items:</strong> ' . h($items_list_str) . '
                            </p>
                            
                            ' . $delivery_items_html . '
                            ' . $manual_delivery_html . '
                            
                            <p style="font-size: 14px; color: #333333; line-height: 1.6; margin-top: 20px;">
                                You can also track your order details, billing parameters, and shipping options directly on our tracking portal:
                            </p>
                            
                            <div style="margin: 30px 0; text-align: center;">
                                <a href="' . $tracking_url . '" style="background-color: #0066cc; color: #ffffff; padding: 12px 28px; text-decoration: none; border-radius: 9999px; font-weight: bold; font-size: 14px; display: inline-block; box-shadow: 0 4px 6px rgba(0, 102, 204, 0.15);">Access Order Portal</a>
                            </div>

                            ' . $review_section . '
                        </div>
                        <hr style="border: 0; border-top: 1px solid #eeeeee;">
                        <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                            <p>Thank you for choosing Dameosai!</p>
                            <p style="font-size: 10px; margin-top: 5px;">This is an automated email from an unmonitored mailbox. Please do not reply directly.</p>
                        </div>
                    </div>';
                    
                    $debug = '';
                    send_smtp_email($order_info['email'], $subject, $message_body, 'no-reply@dameosai.com', 'Dameosai Outbox', $debug, $attachments);
                    
                    log_activity('email', 'Sent Digital Delivery Email', [
                        'order_no' => $order_info['order_no'],
                        'to' => $order_info['email'],
                        'attached_file' => $download_file,
                        'has_key' => !empty($license_key)
                    ]);
                } else {
                    // Standard notification for non-approval status updates (e.g. Pending, Rejected)
                    $site_url = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
                    $tracking_url = $site_url . "track-order?ord=" . urlencode($order_info['order_no']);
                    
                    $subject = "Order Status Updated - " . $order_info['order_no'];
                    $message_body = '
                    <div style="font-family: \'Outfit\', Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e0e0e0; border-radius: 12px; background-color: #ffffff;">
                        <div style="text-align: center; margin-bottom: 20px;">
                            <h2 style="color: #0066cc; margin: 0;">DAMEOSAI</h2>
                            <p style="color: #7a7a7a; font-size: 14px; margin: 5px 0 0 0;">Outbox Portal</p>
                        </div>
                        <hr style="border: 0; border-top: 1px solid #eeeeee;">
                        <div style="margin: 20px 0;">
                            <p style="font-size: 16px; color: #1d1d1f;">Hello ' . h($order_info['name']) . ',</p>
                            <p style="font-size: 14px; color: #333333; line-height: 1.6;">
                                The validation status of your order <strong style="font-family: monospace;">' . h($order_info['order_no']) . '</strong> has been updated to: <strong style="color: #0066cc;">' . h($new_status) . '</strong>.
                            </p>
                            <div style="margin: 25px 0; text-align: center;">
                                <a href="' . $tracking_url . '" style="background-color: #0066cc; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 14px; display: inline-block;">Track Order Status</a>
                            </div>
                        </div>
                        <hr style="border: 0; border-top: 1px solid #eeeeee;">
                        <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                            <p>Thank you for choosing Dameosai!</p>
                            <p style="font-size: 10px;">This is an automated email from an unmonitored mailbox. Please do not reply directly.</p>
                        </div>
                    </div>';
                    
                    $debug = '';
                    send_smtp_email($order_info['email'], $subject, $message_body, 'no-reply@dameosai.com', 'Dameosai Outbox', $debug);
                }
                }
                
            } else {
                $error_message = "Order record not found.";
            }
        } catch (Exception $e) {
            $error_message = "Failed to update order status: " . $e->getMessage();
        }
    }
    // Action 4: Delete Order
    elseif (isset($_POST['delete_order_id'])) {
        $id = (int)$_POST['delete_order_id'];
        try {
            $pdo->beginTransaction();
            // 1. Delete order items first (due to foreign key constraints)
            $del_items = $pdo->prepare("DELETE FROM order_items WHERE order_id = ?");
            $del_items->execute([$id]);
            
            // 2. Unassign any keys allocated to this order
            $upd_keys = $pdo->prepare("UPDATE product_keys SET status = 'available', order_id = NULL, assigned_at = NULL WHERE order_id = ?");
            $upd_keys->execute([$id]);

            // 3. Delete transaction proof image from disk if exists
            $img_stmt = $pdo->prepare("SELECT screenshot_path FROM orders WHERE id = ?");
            $img_stmt->execute([$id]);
            $shot_path = $img_stmt->fetchColumn();
            $resolved_shot = !empty($shot_path) ? resolve_upload_path((string)$shot_path, 'screenshots') : null;
            if ($resolved_shot !== null) {
                @unlink($resolved_shot);
            }

            // 4. Delete the order
            $stmt = $pdo->prepare("DELETE FROM orders WHERE id = ?");
            $stmt->execute([$id]);
            
            $pdo->commit();
            $success_message = "Order deleted successfully.";
            log_activity('system', 'Deleted Order', "Order ID: $id");
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error_message = "Failed to delete order: " . $e->getMessage();
        }
    }
}

// Fetch relevant tab records
$carts = [];
$orders = [];
$bank_details_val = '';
$rapid_gateway = rapid_gateway_config($pdo);
$alfa_gateway = alfa_gateway_config($pdo);
$invoice_template = invoice_template_config($pdo);
$zip_files = [];

try {
    if ($tab === 'carts') {
        $carts = $pdo->query("
            SELECT 
                c.user_id, 
                u.name AS username, 
                u.email AS user_email, 
                u.company_name, 
                COUNT(c.service_id) AS total_items, 
                SUM(s.price * c.quantity) AS total_value, 
                MAX(c.created_at) AS last_updated 
            FROM cart c 
            JOIN users u ON c.user_id = u.id 
            JOIN services s ON c.service_id = s.id 
            GROUP BY c.user_id 
            ORDER BY last_updated DESC
        ")->fetchAll();
    } elseif ($tab === 'orders') {
        $order_type = strtolower(trim((string)($_GET['order_type'] ?? 'bank')));
        if (!in_array($order_type, ['bank', 'gateway'], true)) {
            $order_type = 'bank';
        }
        $all_orders = $pdo->query("
            SELECT o.*, u.name AS username, u.email AS user_email, u.company_name 
            FROM orders o 
            JOIN users u ON o.user_id = u.id 
            ORDER BY o.id DESC
        ")->fetchAll();
        $bank_orders = [];
        $gateway_orders = [];
        foreach ($all_orders as $ord) {
            $pm = strtolower(trim((string)($ord['payment_method'] ?? 'bank')));
            if (in_array($pm, ['gateway', 'alfa'], true)) {
                $gateway_orders[] = $ord;
            } else {
                $bank_orders[] = $ord;
            }
        }
        $orders = $order_type === 'gateway' ? $gateway_orders : $bank_orders;

        // Scan downloads directory for zip files
        $downloads_dir = dirname(__DIR__) . '/downloads/';
        if (!is_dir($downloads_dir)) {
            @mkdir($downloads_dir, 0755, true);
        }
        if (is_dir($downloads_dir)) {
            $files = scandir($downloads_dir);
            foreach ($files as $file) {
                if (pathinfo($file, PATHINFO_EXTENSION) === 'zip') {
                    $zip_files[] = $file;
                }
            }
        }
    } elseif ($tab === 'bank') {
        $b_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'bank_details' LIMIT 1");
        $b_stmt->execute();
        $bank_details_val = $b_stmt->fetchColumn() ?: '';
    }
} catch (PDOException $e) {
    // Fail silently
}
$active_list = $tab === 'orders' ? $orders : $carts;
$active_pagination = in_array($tab, ['bank', 'gateways', 'invoice'], true) ? null : admin_paginate_items($active_list, 'page');
if ($tab === 'orders') {
    $orders = $active_pagination['items'];
} elseif ($tab === 'carts') {
    $carts = $active_pagination['items'];
}

$page_title = "Admin Cart Details";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';
?>

<div class="admin-workspace space-y-6">
    <div class="workspace-heading settings-heading flex justify-between items-center">
        <div>
            <span class="mb-2 inline-flex rounded-full border border-[#0066ff]/20 bg-[#0066ff]/5 px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-[#0066ff]">Commerce</span>
            <h1 class="font-heading font-extrabold text-2xl text-[#0a0a0a]">Carts &amp; orders</h1>
            <p class="text-xs text-slate-500 mt-1">Review active shopping carts, validate payments screenshot proofs, manage orders, and edit bank details.</p>
        </div>
    </div>

    <!-- Alert banners -->
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-error text-xs mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl"><?php echo h($error_message); ?></div>
    <?php endif; ?>
    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success text-xs mb-4 p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl"><?php echo h($success_message); ?></div>
    <?php endif; ?>

    <!-- TAB 1: ACTIVE SHOPPING CARTS -->
    <?php if ($tab === 'carts'): ?>
        <div class="workspace-card bg-white rounded-2xl border border-slate-200/50 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="workspace-table w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50/50 font-bold uppercase tracking-wider text-slate-400">
                            <th class="p-5">User Details</th>
                            <th class="p-5">Company Name</th>
                            <th class="p-5 text-center">Total Items</th>
                            <th class="p-5 text-right">Total Value</th>
                            <th class="p-5">Last Activity</th>
                            <th class="p-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($carts) > 0): ?>
                            <?php foreach ($carts as $cart): ?>
                                <tr class="border-b border-slate-100 hover:bg-slate-50/20 last:border-none transition-colors">
                                    <td class="p-5">
                                        <div class="font-bold text-slate-900 text-sm"><?php echo h($cart['username']); ?></div>
                                        <div class="text-slate-400 mt-0.5"><?php echo h($cart['user_email']); ?></div>
                                    </td>
                                    <td class="p-5 font-semibold text-slate-700">
                                        <?php echo h($cart['company_name'] ?: 'N/A'); ?>
                                    </td>
                                    <td class="p-5 text-center font-bold text-slate-700"><?php echo (int)$cart['total_items']; ?></td>
                                    <td class="p-5 text-right font-mono font-bold text-emerald-600">Rs. <?php echo number_format($cart['total_value']); ?></td>
                                    <td class="p-5 text-slate-455 font-mono"><?php echo date('Y-m-d H:i', strtotime($cart['last_updated'])); ?></td>
                                    <td class="p-5 text-right">
                                        <div class="flex items-center justify-end gap-3.5">
                                             <!-- View details -->
                                             <button onclick="openCartDetailsModal(<?php echo htmlspecialchars(json_encode($cart)); ?>)" class="text-indigo-600 hover:text-indigo-900 p-1 cursor-pointer" title="View Cart Items">
                                                 <span class="iconify text-lg" data-icon="solar:eye-bold"></span>
                                             </button>
                                             <!-- Checkout reminder email -->
                                             <button onclick="openMailModal('<?php echo h(addslashes($cart['user_email'])); ?>', 'Complete your Dameosai Service Subscription', '<?php echo h(addslashes($global_settings['contact_email'] ?? ($_ENV['SMTP_USER_INFO'] ?? ''))); ?>')" class="text-slate-400 hover:text-indigo-600 p-1 cursor-pointer" title="Send Checkout Reminder">
                                                 <span class="iconify text-lg" data-icon="solar:letter-bold"></span>
                                             </button>
                                             <!-- Clear Cart action -->
                                             <form action="" method="POST" onsubmit="return adminConfirmForm(event, this, 'Are you sure you want to clear this customer\'s shopping cart?', 'Clear Customer Cart');" class="inline">
                                                 <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                                 <input type="hidden" name="clear_user_cart_id" value="<?php echo $cart['user_id']; ?>">
                                                 <button type="submit" class="text-rose-600 hover:text-rose-900 p-1 cursor-pointer" title="Clear User Cart">
                                                     <span class="iconify text-lg" data-icon="solar:trash-bin-trash-bold"></span>
                                                 </button>
                                             </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-12 text-slate-400">No active shopping carts currently.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php admin_render_pagination($active_pagination); ?>
    <?php endif; ?>

    <!-- TAB 2: ACTIVE PLACED ORDERS -->
    <?php if ($tab === 'orders'): ?>
        <div class="flex items-center gap-2 mb-4">
            <a href="cart?tab=orders&order_type=bank" class="px-4 py-2 rounded-xl text-xs font-bold border transition-colors <?php echo ($order_type ?? 'bank') === 'bank' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'; ?>">
                Bank Transfer (<?php echo count($bank_orders ?? []); ?>)
            </a>
            <a href="cart?tab=orders&order_type=gateway" class="px-4 py-2 rounded-xl text-xs font-bold border transition-colors <?php echo ($order_type ?? 'bank') === 'gateway' ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'; ?>">
                Payment Gateway (<?php echo count($gateway_orders ?? []); ?>)
            </a>
        </div>
        <div class="workspace-card bg-white rounded-2xl border border-slate-200/50 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="workspace-table w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50/50 font-bold uppercase tracking-wider text-slate-400">
                            <th class="p-5">Order No</th>
                            <th class="p-5">Buyer Details</th>
                            <th class="p-5 text-right">Grand Total</th>
                            <th class="p-5 text-center"><?php echo ($order_type ?? 'bank') === 'gateway' ? 'Gateway / Status' : 'Status'; ?></th>
                            <th class="p-5">Date</th>
                            <th class="p-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($orders) > 0): ?>
                            <?php foreach ($orders as $order): ?>
                                <?php $is_gw_order = in_array(strtolower(trim((string)($order['payment_method'] ?? 'bank'))), ['gateway', 'alfa'], true); ?>
                                <tr class="border-b border-slate-100 hover:bg-slate-50/20 last:border-none transition-colors">
                                    <td class="p-5 font-mono font-bold text-indigo-600 text-sm"><?php echo h($order['order_no']); ?></td>
                                    <td class="p-5">
                                        <div class="font-bold text-slate-900"><?php echo h($order['username']); ?></div>
                                        <div class="text-slate-400 mt-0.5"><?php echo h($order['user_email']); ?></div>
                                        <?php if ($is_gw_order && !empty($order['payment_reference'])): ?>
                                            <div class="text-[10px] font-mono text-slate-500 mt-0.5">Ref: <?php echo h($order['payment_reference']); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-5 text-right font-mono font-bold text-slate-800">
                                        <?php echo h(format_order_amount((float)$order['grand_total'], $order['currency_code'] ?? 'PKR')); ?>
                                        <span class="block text-[9px] font-bold text-[#0066ff] mt-0.5"><?php echo h(($order['country_code'] ?? 'PK') . ' · ' . ($order['currency_code'] ?? 'PKR')); ?></span>
                                    </td>
                                    <td class="p-5 text-center">
                                        <?php if ($is_gw_order): ?>
                                            <div class="mb-1 text-[9px] font-bold uppercase tracking-wider text-slate-400">
                                                <?php echo strtolower((string)$order['payment_method']) === 'alfa' ? 'Alfa APG' : 'Rapid Gateway'; ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (in_array($order['status'], ['Approved', 'Completed', 'Paid'], true)): ?>
                                            <span class="inline-block px-2.5 py-0.5 rounded-full text-[9px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-250"><?php echo h($order['status']); ?></span>
                                        <?php elseif (in_array($order['status'], ['Rejected', 'Payment Failed'], true)): ?>
                                            <span class="inline-block px-2.5 py-0.5 rounded-full text-[9px] font-bold bg-red-50 text-red-700 border border-red-200"><?php echo h($order['status']); ?></span>
                                        <?php elseif ($order['status'] === 'Refunded'): ?>
                                            <span class="inline-block px-2.5 py-0.5 rounded-full text-[9px] font-bold bg-slate-100 text-slate-700 border border-slate-200">Refunded</span>
                                        <?php else: ?>
                                            <span class="inline-block px-2.5 py-0.5 rounded-full text-[9px] font-bold bg-amber-50 text-amber-700 border border-amber-200"><?php echo h($order['status'] ?: 'Pending'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-5 text-slate-455 font-mono"><?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?></td>
                                    <td class="p-5 text-right">
                                         <div class="flex items-center justify-end gap-3.5">
                                              <?php if (!$is_gw_order): ?>
                                                  <!-- View Details & Manage Status (Bank Transfer only) -->
                                                  <button onclick="openOrderModal(<?php echo htmlspecialchars(json_encode($order)); ?>)" class="text-indigo-650 hover:text-indigo-900 font-bold flex items-center gap-1.5 cursor-pointer" title="View & Update Status">
                                                      <span class="iconify text-lg" data-icon="solar:eye-bold"></span> View &amp; Update
                                                  </button>
                                              <?php else: ?>
                                                  <span class="text-[10px] font-semibold text-slate-400">Auto-synced</span>
                                              <?php endif; ?>
                                              
                                              <!-- Delete Order Button -->
                                              <form action="" method="POST" onsubmit="return adminConfirmForm(event, this, 'Are you sure you want to permanently delete this order and all its items? This action cannot be undone.', 'Delete Order');" class="inline">
                                                  <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                                  <input type="hidden" name="delete_order_id" value="<?php echo $order['id']; ?>">
                                                  <button type="submit" class="text-red-550 hover:text-red-700 p-1 cursor-pointer flex items-center gap-1 font-bold text-xs" title="Delete Order">
                                                      <span class="iconify text-lg" data-icon="solar:trash-bin-trash-bold"></span> Delete
                                                  </button>
                                              </form>
                                         </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-12 text-slate-400">No <?php echo ($order_type ?? 'bank') === 'gateway' ? 'payment gateway' : 'bank transfer'; ?> orders placed yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php admin_render_pagination($active_pagination); ?>
    <?php endif; ?>

    <!-- TAB 3: COMPANY BANK DETAILS -->
    <?php if ($tab === 'bank'): ?>
        <div class="workspace-card bg-white border border-slate-200/50 p-6 rounded-2xl shadow-sm max-w-lg">
            <h3 class="font-heading font-extrabold text-lg text-slate-900 border-b border-slate-100 pb-3">Update Bank Details</h3>
            <p class="text-xs text-slate-450 mt-1 font-light mb-4">These bank account coordinates are rendered to users on the checkout page.</p>
            
            <form method="POST" action="" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="save_bank_details" value="1">
                
                <div class="space-y-1.5">
                    <label for="bank-info-textarea" class="block text-[10px] font-bold uppercase tracking-widest text-slate-450">Bank Coordinates Info</label>
                    <textarea name="bank_details_text" id="bank-info-textarea" rows="6" required class="w-full px-4 py-3 border border-slate-200 bg-[#fafafc] text-xs font-mono outline-none rounded-xl focus:border-indigo-500 text-slate-800"><?php echo h($bank_details_val); ?></textarea>
                </div>
                
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 px-6 rounded-xl text-xs shadow-md transition-all cursor-pointer">Save Coordinates</button>
            </form>
        </div>
    <?php endif; ?>
    <?php if ($tab === 'gateways'): ?>
        <div class="workspace-card bg-white border border-slate-200/50 p-6 rounded-2xl shadow-sm max-w-2xl">
            <h3 class="font-heading font-extrabold text-lg text-slate-900">Rapid Gateway</h3>
            <p class="text-xs text-slate-500 mt-1 mb-5">Credentials stay server-side. Configure webhook URL separately in Rapid Gateway TEST and LIVE modes.</p>
            <form method="POST" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="save_rapid_gateway" value="1">
                <div class="grid sm:grid-cols-2 gap-3">
                    <label class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs font-semibold">
                        <input type="checkbox" name="rapid_enabled" <?php echo !empty($rapid_gateway['enabled']) ? 'checked' : ''; ?>> Enable Rapid Gateway
                    </label>
                    <select name="rapid_environment" class="rounded-xl border border-slate-200 px-4 py-3 text-sm bg-white">
                        <option value="TEST" <?php echo strtoupper($rapid_gateway['environment'] ?? 'TEST') === 'TEST' ? 'selected' : ''; ?>>TEST (Sandbox)</option>
                        <option value="LIVE" <?php echo strtoupper($rapid_gateway['environment'] ?? 'TEST') === 'LIVE' ? 'selected' : ''; ?>>LIVE (Production)</option>
                    </select>
                </div>
                <input name="rapid_base_url" value="<?php echo h($rapid_gateway['base_url'] ?? 'https://secure.rapid-gateway.com'); ?>" placeholder="Base URL (https://secure.rapid-gateway.com)" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm">
                <div class="grid sm:grid-cols-2 gap-3">
                    <input name="rapid_merchant_id" value="<?php echo h($rapid_gateway['merchant_id'] ?? ''); ?>" placeholder="Merchant ID" class="rounded-xl border border-slate-200 px-4 py-3 text-sm">
                    <input name="rapid_publishable_key" value="<?php echo h($rapid_gateway['publishable_key'] ?? ''); ?>" placeholder="Publishable key (pk_...)" class="rounded-xl border border-slate-200 px-4 py-3 text-sm">
                </div>
                <input name="rapid_client_id" value="<?php echo h($rapid_gateway['client_id'] ?? ''); ?>" placeholder="OAuth client ID (Merchant ID)" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm">
                <input type="password" name="rapid_client_secret" value="" placeholder="OAuth client secret<?php echo !empty($rapid_gateway['client_secret']) ? ' (saved — leave blank to keep)' : ''; ?>" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm">
                <input type="password" name="rapid_webhook_secret" value="" placeholder="Webhook signing secret<?php echo !empty($rapid_gateway['webhook_secret']) ? ' (saved — leave blank to keep)' : ''; ?>" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm">
                <input type="password" name="rapid_previous_webhook_secret" value="" placeholder="Previous webhook signing secret (optional rotation)<?php echo !empty($rapid_gateway['previous_webhook_secret']) ? ' (saved)' : ''; ?>" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm">
                <div class="rounded-xl bg-blue-50 border border-blue-100 p-4 text-xs text-slate-700">
                    <strong>Webhook URL:</strong> <code><?php echo h(app_absolute_url('assets/helper/rapidgateway-webhook')); ?></code>
                </div>
                <button class="bg-indigo-600 text-white rounded-xl px-5 py-3 text-xs font-bold cursor-pointer">Save Gateway Settings</button>
            </form>
        </div>

        <div class="workspace-card bg-white border border-slate-200/50 p-6 rounded-2xl shadow-sm max-w-2xl mt-6">
            <h3 class="font-heading font-extrabold text-lg text-slate-900">Alfa Payment Gateway (Bank Alfalah APG)</h3>
            <p class="text-xs text-slate-500 mt-1 mb-5">Page Redirection mode. Credentials stay server-side; whitelist the Return URL and Listener URL in the Alfa portal.</p>
            <form method="POST" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="save_alfa_gateway" value="1">
                <div class="grid sm:grid-cols-2 gap-3">
                    <label class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs font-semibold">
                        <input type="checkbox" name="alfa_enabled" <?php echo !empty($alfa_gateway['enabled']) ? 'checked' : ''; ?>> Enable Alfa Payment Gateway
                    </label>
                    <select name="alfa_environment" class="rounded-xl border border-slate-200 px-4 py-3 text-sm bg-white">
                        <option value="TEST" <?php echo strtoupper($alfa_gateway['environment'] ?? 'TEST') === 'TEST' ? 'selected' : ''; ?>>TEST (Sandbox)</option>
                        <option value="LIVE" <?php echo strtoupper($alfa_gateway['environment'] ?? 'TEST') === 'LIVE' ? 'selected' : ''; ?>>LIVE (Production)</option>
                    </select>
                </div>
                <div class="grid sm:grid-cols-2 gap-3">
                    <input name="alfa_merchant_id" value="<?php echo h($alfa_gateway['merchant_id'] ?? ''); ?>" placeholder="Merchant ID" class="rounded-xl border border-slate-200 px-4 py-3 text-sm">
                    <input name="alfa_store_id" value="<?php echo h($alfa_gateway['store_id'] ?? ''); ?>" placeholder="Store ID" class="rounded-xl border border-slate-200 px-4 py-3 text-sm">
                </div>
                <div class="grid sm:grid-cols-2 gap-3">
                    <input name="alfa_channel_id" value="<?php echo h($alfa_gateway['channel_id'] ?? '1001'); ?>" placeholder="Channel ID (default: 1001)" class="rounded-xl border border-slate-200 px-4 py-3 text-sm">
                    <input name="alfa_transaction_type_id" value="<?php echo h($alfa_gateway['transaction_type_id'] ?? '3'); ?>" placeholder="Transaction Type ID (3=Card)" class="rounded-xl border border-slate-200 px-4 py-3 text-sm">
                </div>
                <input name="alfa_merchant_username" value="<?php echo h($alfa_gateway['merchant_username'] ?? ''); ?>" placeholder="Merchant Username" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm">
                <input type="password" name="alfa_merchant_password" value="" placeholder="Merchant Password<?php echo !empty($alfa_gateway['merchant_password']) ? ' (saved — leave blank to keep)' : ''; ?>" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm">
                <input type="password" name="alfa_merchant_hash" value="" placeholder="Merchant Hash Key<?php echo !empty($alfa_gateway['merchant_hash']) ? ' (saved — leave blank to keep)' : ''; ?>" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm">
                <div class="grid sm:grid-cols-2 gap-3">
                    <input type="password" name="alfa_key1" value="" placeholder="Key 1 (AES Key)<?php echo !empty($alfa_gateway['key1']) ? ' (saved)' : ''; ?>" class="rounded-xl border border-slate-200 px-4 py-3 text-sm">
                    <input type="password" name="alfa_key2" value="" placeholder="Key 2 (AES IV)<?php echo !empty($alfa_gateway['key2']) ? ' (saved)' : ''; ?>" class="rounded-xl border border-slate-200 px-4 py-3 text-sm">
                </div>
                <input name="alfa_return_url" value="<?php echo h($alfa_gateway['return_url'] ?? app_absolute_url('checkout')); ?>" placeholder="Return URL" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm">
                <input name="alfa_listener_url" value="<?php echo h($alfa_gateway['listener_url'] ?? app_absolute_url('assets/helper/alfa-ipn')); ?>" placeholder="Listener / IPN URL" class="w-full rounded-xl border border-slate-200 px-4 py-3 text-sm">
                <div class="rounded-xl bg-blue-50 border border-blue-100 p-4 text-xs text-slate-700 space-y-1">
                    <div><strong>Return URL:</strong> <code><?php echo h(app_absolute_url('checkout')); ?></code></div>
                    <div><strong>Listener / IPN URL:</strong> <code><?php echo h(app_absolute_url('assets/helper/alfa-ipn')); ?></code></div>
                </div>
                <button class="bg-indigo-600 text-white rounded-xl px-5 py-3 text-xs font-bold cursor-pointer">Save Alfa Gateway Settings</button>
            </form>
        </div>
    <?php endif; ?>

    <!-- TAB 5: INVOICE TEMPLATE BUILDER & LIVE PREVIEW -->
    <?php if ($tab === 'invoice'):
        $inv_logo_rel = trim((string)($invoice_template['logo_path'] ?: ($logo_path ?? '')));
        $inv_logo_url = $inv_logo_rel !== '' ? '../' . implode('/', array_map('rawurlencode', explode('/', ltrim(str_replace('\\', '/', $inv_logo_rel), '/')))) : '';
        $inv_fimg_rel = trim((string)($invoice_template['footer_image_path'] ?? ''));
        $inv_fimg_url = $inv_fimg_rel !== '' ? '../' . implode('/', array_map('rawurlencode', explode('/', ltrim(str_replace('\\', '/', $inv_fimg_rel), '/')))) : '';
        $inv_footer_align = $invoice_template['footer_align'] ?? 'left';
        $inv_footer_justify = $inv_footer_align === 'center' ? 'center' : ($inv_footer_align === 'right' ? 'flex-end' : 'flex-start');
        $inv_placeholders = [
            '{{logo_img}}', '{{company_name}}', '{{tagline}}', '{{doc_title}}',
            '{{invoice_no}}', '{{status}}', '{{date}}', '{{customer_name}}',
            '{{customer_email}}', '{{payment_method}}', '{{payment_ref}}',
            '{{items_rows}}', '{{subtotal}}', '{{discount}}', '{{total}}',
            '{{address}}', '{{tax_id}}', '{{support_email}}', '{{support_phone}}',
            '{{terms_note}}', '{{footer_img}}', '{{footer_note}}', '{{footer_align}}',
            '{{accent_color}}',
        ];
    ?>
        <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
            <div class="xl:col-span-5 workspace-card bg-white border border-slate-200/70 p-6 rounded-2xl shadow-sm space-y-5">
                <div>
                    <h3 class="font-heading font-extrabold text-lg text-slate-900">Invoice Template Builder</h3>
                    <p class="text-xs text-slate-500 mt-1">All settings are saved in the database. Use direct fields, logo/name modes, or custom HTML code.</p>
                </div>

                <!-- Editor Mode Toggle -->
                <div class="grid grid-cols-2 gap-1.5 bg-slate-100 p-1 rounded-xl text-xs font-bold">
                    <button type="button" id="inv-mode-btn-fields" class="py-2 rounded-lg bg-white text-[#0066ff] shadow-sm transition-all cursor-pointer">Direct Fields</button>
                    <button type="button" id="inv-mode-btn-code" class="py-2 rounded-lg text-slate-500 hover:text-slate-800 transition-all cursor-pointer">Custom Code (HTML)</button>
                </div>

                <form method="POST" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="save_invoice_template" value="1">

                    <!-- DIRECT FIELDS PANEL -->
                    <div id="inv-panel-fields" class="space-y-4">
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Brand Header Display</div>
                            <div class="grid grid-cols-3 gap-2">
                                <?php foreach (['both' => 'Logo + Name', 'logo' => 'Logo Only', 'name' => 'Name Only'] as $bm_key => $bm_label): ?>
                                    <label class="cursor-pointer">
                                        <input type="radio" name="inv_brand_mode" value="<?php echo $bm_key; ?>" <?php echo $invoice_template['brand_mode'] === $bm_key ? 'checked' : ''; ?> class="peer hidden">
                                        <div class="text-center py-2 px-2 rounded-lg border border-slate-200 bg-white text-[11px] font-bold text-slate-600 peer-checked:border-[#0066ff] peer-checked:bg-[#0066ff]/5 peer-checked:text-[#0066ff] transition-all">
                                            <?php echo $bm_label; ?>
                                        </div>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Custom Invoice Logo</label>
                                    <input id="inv-in-logo-file" type="file" name="inv_logo_file" accept="image/png,image/jpeg,image/webp,image/gif" class="w-full text-[11px] file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-[#0066ff] file:text-white file:text-[11px] file:font-semibold cursor-pointer">
                                    <?php if (!empty($invoice_template['logo_path'])): ?>
                                        <label class="inline-flex items-center gap-1.5 mt-1.5 text-[10px] text-rose-600 font-semibold cursor-pointer">
                                            <input type="checkbox" name="inv_remove_logo" value="1" class="accent-rose-600"> Remove custom logo (use site logo)
                                        </label>
                                    <?php else: ?>
                                        <p class="text-[10px] text-slate-400 mt-1">Using site logo from Settings.</p>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Logo Width: <span id="inv-logo-width-val"><?php echo h($invoice_template['logo_width']); ?></span>px</label>
                                    <input id="inv-in-logo-width" type="range" name="inv_logo_width" min="60" max="220" value="<?php echo h($invoice_template['logo_width']); ?>" class="w-full accent-[#0066ff] cursor-pointer mt-2">
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Company Name</label>
                                <input id="inv-in-company" name="inv_company_name" value="<?php echo h($invoice_template['company_name']); ?>" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Accent Color</label>
                                <input id="inv-in-color" type="color" name="inv_accent_color" value="<?php echo h($invoice_template['accent_color']); ?>" class="w-full h-[38px] rounded-xl border border-slate-200 px-1.5 py-1 bg-white cursor-pointer">
                            </div>
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Website / Tagline</label>
                            <input id="inv-in-tagline" name="inv_tagline" value="<?php echo h($invoice_template['tagline']); ?>" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-sm">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Invoice Title (Unpaid)</label>
                                <input id="inv-in-title-unpaid" name="inv_doc_title_unpaid" value="<?php echo h($invoice_template['document_title_unpaid']); ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Receipt Title (Paid)</label>
                                <input id="inv-in-title-paid" name="inv_doc_title_paid" value="<?php echo h($invoice_template['document_title_paid']); ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Invoice Number Prefix</label>
                                <input id="inv-in-prefix" name="inv_prefix" value="<?php echo h($invoice_template['invoice_prefix']); ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Currency Label</label>
                                <input id="inv-in-currency" name="inv_currency" value="<?php echo h($invoice_template['currency_label']); ?>" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Support Email</label>
                                <input id="inv-in-email" type="email" name="inv_support_email" value="<?php echo h($invoice_template['support_email']); ?>" required class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Support Phone</label>
                                <input id="inv-in-phone" name="inv_support_phone" value="<?php echo h($invoice_template['support_phone']); ?>" placeholder="+92 300 1234567" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Business Address</label>
                                <input id="inv-in-address" name="inv_address" value="<?php echo h($invoice_template['address']); ?>" placeholder="Street, City, Country" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Tax / NTN</label>
                                <input id="inv-in-tax" name="inv_tax_id" value="<?php echo h($invoice_template['tax_id']); ?>" placeholder="e.g. 1234567-8" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs">
                            </div>
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Terms &amp; Notes</label>
                            <textarea id="inv-in-terms" name="inv_terms_note" rows="2" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs"><?php echo h($invoice_template['terms_note']); ?></textarea>
                        </div>

                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Footer Settings (Image &amp; Alignment)</span>
                                <code class="text-[9px] text-slate-400 bg-white px-1.5 py-0.5 rounded border border-slate-200">{{footer_img}}</code>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Footer Alignment <code class="text-[9px] font-normal text-slate-400">{{footer_align}}</code></label>
                                <div class="grid grid-cols-3 gap-2">
                                    <?php foreach (['left' => 'Left', 'center' => 'Center', 'right' => 'Right'] as $fa_key => $fa_label): ?>
                                        <label class="cursor-pointer">
                                            <input type="radio" name="inv_footer_align" value="<?php echo $fa_key; ?>" <?php echo $inv_footer_align === $fa_key ? 'checked' : ''; ?> class="peer hidden">
                                            <div class="text-center py-2 rounded-lg border border-slate-200 bg-white text-[11px] font-bold text-slate-600 peer-checked:border-[#0066ff] peer-checked:bg-[#0066ff]/5 peer-checked:text-[#0066ff] transition-all">
                                                <?php echo $fa_label; ?>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Footer Image (Stamp / Signature / QR)</label>
                                    <input id="inv-in-fimg-file" type="file" name="inv_footer_image_file" accept="image/png,image/jpeg,image/webp,image/gif" class="w-full text-[11px] file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-slate-800 file:text-white file:text-[11px] file:font-semibold cursor-pointer">
                                    <?php if ($inv_fimg_rel !== ''): ?>
                                        <label class="inline-flex items-center gap-1.5 mt-1.5 text-[10px] text-rose-600 font-semibold cursor-pointer">
                                            <input type="checkbox" name="inv_remove_footer_image" value="1" class="accent-rose-600"> Remove footer image
                                        </label>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Image Width: <span id="inv-fimg-width-val"><?php echo h($invoice_template['footer_image_width']); ?></span>px</label>
                                    <input id="inv-in-fimg-width" type="range" name="inv_footer_image_width" min="40" max="240" value="<?php echo h($invoice_template['footer_image_width']); ?>" class="w-full accent-[#0066ff] cursor-pointer mt-2">
                                </div>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Footer Note <code class="text-[9px] font-normal text-slate-400">{{footer_note}}</code></label>
                                <textarea id="inv-in-footer" name="inv_footer_note" rows="2" required class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs"><?php echo h($invoice_template['footer_note']); ?></textarea>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 rounded-xl border border-slate-200 bg-slate-50/70 p-3 text-xs">
                            <label class="inline-flex items-center gap-2 cursor-pointer"><input id="inv-chk-email" type="checkbox" name="inv_show_customer_email" value="1" <?php echo $invoice_template['show_customer_email'] === '1' ? 'checked' : ''; ?> class="accent-[#0066ff]"> Show customer email</label>
                            <label class="inline-flex items-center gap-2 cursor-pointer"><input id="inv-chk-ref" type="checkbox" name="inv_show_payment_ref" value="1" <?php echo $invoice_template['show_payment_ref'] === '1' ? 'checked' : ''; ?> class="accent-[#0066ff]"> Show payment ref</label>
                            <label class="inline-flex items-center gap-2 cursor-pointer"><input id="inv-chk-cat" type="checkbox" name="inv_show_category" value="1" <?php echo $invoice_template['show_category'] === '1' ? 'checked' : ''; ?> class="accent-[#0066ff]"> Show item category</label>
                            <label class="inline-flex items-center gap-2 cursor-pointer"><input id="inv-chk-terms" type="checkbox" name="inv_show_terms" value="1" <?php echo $invoice_template['show_terms'] === '1' ? 'checked' : ''; ?> class="accent-[#0066ff]"> Show terms note</label>
                        </div>
                    </div>

                    <!-- CUSTOM HTML CODE PANEL -->
                    <div id="inv-panel-code" class="hidden space-y-3">
                        <label class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 cursor-pointer">
                            <span class="text-xs font-bold text-slate-700">Use custom HTML template in preview</span>
                            <input id="inv-chk-custom" type="checkbox" name="inv_custom_html_enabled" value="1" <?php echo $invoice_template['custom_html_enabled'] === '1' ? 'checked' : ''; ?> class="w-4 h-4 accent-[#0066ff]">
                        </label>
                        <p class="text-[11px] text-slate-500">Click any variable below to insert it into your custom HTML. Note: Automated email PDF attachments use the direct fields above.</p>
                        <div class="flex flex-wrap gap-1.5">
                            <?php foreach ($inv_placeholders as $ph): ?>
                                <button type="button" data-inv-ph="<?php echo h($ph); ?>" class="px-2 py-1 rounded-md bg-slate-100 hover:bg-[#0066ff]/10 hover:text-[#0066ff] border border-slate-200 text-[10px] font-mono text-slate-600 cursor-pointer transition-colors"><?php echo h($ph); ?></button>
                            <?php endforeach; ?>
                        </div>
                        <div class="flex items-center justify-between">
                            <label class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Custom Invoice HTML</label>
                            <button type="button" id="inv-load-default-html" class="text-[11px] font-semibold text-[#0066ff] hover:underline cursor-pointer">Load default template</button>
                        </div>
                        <textarea id="inv-in-custom-html" name="inv_custom_html" rows="13" placeholder="<div style='font-family:sans-serif;padding:32px'>...</div>" class="w-full rounded-xl border border-slate-200 bg-slate-950 text-emerald-300 px-3.5 py-3 text-[11px] font-mono leading-relaxed outline-none focus:border-[#0066ff]"><?php echo h($invoice_template['custom_html']); ?></textarea>
                    </div>

                    <button type="submit" class="w-full bg-[#0066ff] hover:bg-[#0052cc] text-white rounded-xl px-5 py-3 text-xs font-bold shadow-md shadow-[#0066ff]/20 cursor-pointer transition-colors">Save Invoice Template</button>
                </form>
            </div>

            <!-- RIGHT: LIVE A4 PREVIEW -->
            <div class="xl:col-span-7 workspace-card bg-white border border-slate-200/70 rounded-2xl overflow-hidden shadow-sm">
                <div class="px-5 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-3">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Live A4 Invoice Preview</span>
                    <button type="button" id="inv-print-preview" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-[11px] font-bold text-slate-700 cursor-pointer transition-colors">
                        <span class="iconify text-sm" data-icon="solar:printer-bold"></span> Print / PDF
                    </button>
                </div>

                <!-- Standard Visual Preview -->
                <div id="inv-visual-preview" class="bg-white">
                    <div id="inv-prev-bar" style="height: 10px; background-color: <?php echo h($invoice_template['accent_color']); ?>;"></div>
                    <div class="p-8 space-y-6 text-slate-700">
                        <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-5">
                            <div>
                                <div class="flex items-center gap-3">
                                    <img id="inv-prev-logo" src="<?php echo h($inv_logo_url); ?>" alt="Logo" style="width: <?php echo (int)$invoice_template['logo_width']; ?>px; max-height: 54px; object-fit: contain;" class="<?php echo ($inv_logo_url === '' || $invoice_template['brand_mode'] === 'name') ? 'hidden' : ''; ?>">
                                    <div id="inv-prev-company" class="text-2xl font-extrabold text-slate-900 tracking-tight <?php echo $invoice_template['brand_mode'] === 'logo' ? 'hidden' : ''; ?>"><?php echo h($invoice_template['company_name']); ?></div>
                                </div>
                                <div class="text-xs text-slate-500 mt-1.5"><span id="inv-prev-tagline"><?php echo h($invoice_template['tagline']); ?></span> &nbsp;|&nbsp; <span id="inv-prev-doc-title"><?php echo h($invoice_template['document_title_paid']); ?></span></div>
                                <div id="inv-prev-address" class="text-[11px] text-slate-500 mt-1 <?php echo $invoice_template['address'] === '' ? 'hidden' : ''; ?>"><?php echo h($invoice_template['address']); ?></div>
                                <div class="text-[11px] text-slate-500 mt-0.5 flex flex-wrap gap-3">
                                    <span id="inv-prev-tax-wrap" class="<?php echo $invoice_template['tax_id'] === '' ? 'hidden' : ''; ?>">Tax / NTN: <span id="inv-prev-tax"><?php echo h($invoice_template['tax_id']); ?></span></span>
                                    <span id="inv-prev-phone-wrap" class="<?php echo $invoice_template['support_phone'] === '' ? 'hidden' : ''; ?>">Phone: <span id="inv-prev-phone"><?php echo h($invoice_template['support_phone']); ?></span></span>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <span class="inline-block px-3 py-1 rounded-full text-[10px] font-bold bg-emerald-600 text-white uppercase tracking-wider">PAID</span>
                                <div class="text-xs font-bold font-mono text-slate-900 mt-2"><span id="inv-prev-prefix"><?php echo h($invoice_template['invoice_prefix']); ?></span>orddevIXDX6I</div>
                                <div class="text-[11px] text-slate-500">Date: <?php echo date('d M Y, h:i A'); ?></div>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4 text-xs">
                            <div>
                                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Customer Details</div>
                                <div class="font-bold text-slate-900">Sample Customer</div>
                                <div id="inv-prev-cust-email" class="text-slate-500 <?php echo $invoice_template['show_customer_email'] === '1' ? '' : 'hidden'; ?>">customer@example.com</div>
                            </div>
                            <div class="text-right">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Payment Method</div>
                                <div class="font-bold text-slate-900">Rapid Gateway / Bank Transfer</div>
                                <div class="text-slate-500">Status: Paid</div>
                                <div id="inv-prev-ref" class="text-[10px] text-slate-400 font-mono <?php echo $invoice_template['show_payment_ref'] === '1' ? '' : 'hidden'; ?>">Ref: RG-78419203</div>
                            </div>
                        </div>

                        <table class="w-full text-xs border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-y border-slate-200 text-[10px] uppercase tracking-wider text-slate-500">
                                    <th class="py-2.5 px-3 text-left">Item Description</th>
                                    <th class="py-2.5 px-3 text-center">Qty</th>
                                    <th class="py-2.5 px-3 text-right">Unit Price</th>
                                    <th class="py-2.5 px-3 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="border-b border-slate-100">
                                    <td class="py-3 px-3">
                                        <div class="font-semibold text-slate-900">Sample Software Product</div>
                                        <div id="inv-prev-cat" class="text-[10px] text-slate-400 <?php echo $invoice_template['show_category'] === '1' ? '' : 'hidden'; ?>">Category: Digital</div>
                                    </td>
                                    <td class="py-3 px-3 text-center">1</td>
                                    <td class="py-3 px-3 text-right"><span class="inv-prev-curr"><?php echo h($invoice_template['currency_label']); ?></span> 7,000</td>
                                    <td class="py-3 px-3 text-right font-bold text-slate-900"><span class="inv-prev-curr"><?php echo h($invoice_template['currency_label']); ?></span> 7,000</td>
                                </tr>
                            </tbody>
                        </table>

                        <div class="ml-auto w-56 text-xs space-y-1.5">
                            <div class="flex justify-between text-slate-500"><span>Subtotal:</span><span><span class="inv-prev-curr"><?php echo h($invoice_template['currency_label']); ?></span> 7,000</span></div>
                            <div class="flex justify-between text-sm font-extrabold text-slate-900 pt-2 border-t border-slate-200">
                                <span>Amount Paid:</span>
                                <span class="text-emerald-600"><span class="inv-prev-curr"><?php echo h($invoice_template['currency_label']); ?></span> 7,000</span>
                            </div>
                        </div>

                        <div id="inv-prev-terms-wrap" class="rounded-lg bg-slate-50 border border-slate-100 p-3 text-[11px] text-slate-500 <?php echo ($invoice_template['show_terms'] === '1' && $invoice_template['terms_note'] !== '') ? '' : 'hidden'; ?>">
                            <div class="text-[9px] font-bold uppercase tracking-wider text-slate-400 mb-0.5">Terms &amp; Notes</div>
                            <div id="inv-prev-terms"><?php echo h($invoice_template['terms_note']); ?></div>
                        </div>

                        <div id="inv-prev-footer-wrap" class="pt-5 border-t border-slate-100 text-[11px] text-slate-500 space-y-2" style="text-align: <?php echo h($inv_footer_align); ?>;">
                            <div id="inv-prev-fimg-box" class="flex <?php echo $inv_fimg_url === '' ? 'hidden' : ''; ?>" style="justify-content: <?php echo h($inv_footer_justify); ?>;">
                                <img id="inv-prev-fimg" src="<?php echo h($inv_fimg_url); ?>" alt="Footer image" style="width: <?php echo (int)$invoice_template['footer_image_width']; ?>px; max-height: 70px; object-fit: contain;">
                            </div>
                            <div id="inv-prev-footer"><?php echo h($invoice_template['footer_note']); ?></div>
                            <div class="text-[10px] text-slate-400">For support or inquiries, contact <span id="inv-prev-email"><?php echo h($invoice_template['support_email']); ?></span></div>
                        </div>
                    </div>
                </div>

                <!-- Sandboxed Custom HTML Preview -->
                <iframe id="inv-custom-preview" sandbox="" class="hidden w-full min-h-[680px] border-0 bg-white" title="Custom HTML Invoice Preview"></iframe>
            </div>
        </div>
        <script>
        (function () {
            const fieldsBtn = document.getElementById('inv-mode-btn-fields');
            const codeBtn = document.getElementById('inv-mode-btn-code');
            const fieldsPanel = document.getElementById('inv-panel-fields');
            const codePanel = document.getElementById('inv-panel-code');
            const visualPrev = document.getElementById('inv-visual-preview');
            const customFrame = document.getElementById('inv-custom-preview');
            const customChk = document.getElementById('inv-chk-custom');
            const customArea = document.getElementById('inv-in-custom-html');
            const logoImg = document.getElementById('inv-prev-logo');
            const companyEl = document.getElementById('inv-prev-company');
            const fImgEl = document.getElementById('inv-prev-fimg');
            const fImgBox = document.getElementById('inv-prev-fimg-box');
            const footerWrap = document.getElementById('inv-prev-footer-wrap');

            const defaultCustomHtml = `<div style="font-family:Inter,Arial,sans-serif;color:#1e293b;max-width:740px;margin:0 auto;border-top:10px solid {{accent_color}};padding:32px;background:#fff">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;border-bottom:1px solid #e2e8f0;padding-bottom:20px;gap:16px">
    <div>
      <div style="display:flex;align-items:center;gap:12px">{{logo_img}}<strong style="font-size:24px;color:#0f172a">{{company_name}}</strong></div>
      <div style="font-size:12px;color:#64748b;margin-top:6px">{{tagline}} | {{doc_title}}</div>
      <div style="font-size:11px;color:#64748b;margin-top:4px">{{address}}</div>
      <div style="font-size:11px;color:#64748b">Tax/NTN: {{tax_id}} | {{support_phone}}</div>
    </div>
    <div style="text-align:right;white-space:nowrap">
      <span style="display:inline-block;background:#059669;color:#fff;padding:4px 12px;border-radius:999px;font-size:10px;font-weight:700">{{status}}</span>
      <div style="font-size:13px;font-weight:700;margin-top:8px">{{invoice_no}}</div>
      <div style="font-size:11px;color:#64748b">{{date}}</div>
    </div>
  </div>
  <div style="display:flex;justify-content:space-between;margin:20px 0;font-size:12px">
    <div><div style="font-size:10px;font-weight:700;color:#94a3b8;text-transform:uppercase">Billed To</div><strong>{{customer_name}}</strong><div>{{customer_email}}</div></div>
    <div style="text-align:right"><div style="font-size:10px;font-weight:700;color:#94a3b8;text-transform:uppercase">Payment</div><strong>{{payment_method}}</strong><div>Ref: {{payment_ref}}</div></div>
  </div>
  <table style="width:100%;border-collapse:collapse;font-size:12px;margin-top:16px">
    <thead><tr style="background:#f8fafc;border-top:1px solid #cbd5e1;border-bottom:1px solid #cbd5e1"><th style="padding:10px;text-align:left">Item</th><th style="padding:10px;text-align:center">Qty</th><th style="padding:10px;text-align:right">Total</th></tr></thead>
    <tbody>{{items_rows}}</tbody>
  </table>
  <div style="text-align:right;margin-top:16px;font-size:13px">Subtotal: {{subtotal}}<br>Discount: {{discount}}<br><strong style="font-size:16px;color:#059669">Total: {{total}}</strong></div>
  <div style="margin-top:24px;padding:12px;background:#f8fafc;border-radius:8px;font-size:11px;color:#64748b"><strong>Terms:</strong> {{terms_note}}</div>
  <div style="margin-top:20px;border-top:1px solid #e2e8f0;padding-top:16px;font-size:11px;color:#64748b;text-align:{{footer_align}}">
    <div style="margin-bottom:8px">{{footer_img}}</div>
    <div>{{footer_note}}</div>
    <div style="font-size:10px;color:#94a3b8;margin-top:4px">For support or inquiries, contact {{support_email}} | {{support_phone}}</div>
  </div>
</div>`;

            const setMode = (mode) => {
                const isCode = mode === 'code';
                fieldsPanel.classList.toggle('hidden', isCode);
                codePanel.classList.toggle('hidden', !isCode);
                fieldsBtn.className = isCode ? 'py-2 rounded-lg text-slate-500 hover:text-slate-800 transition-all cursor-pointer' : 'py-2 rounded-lg bg-white text-[#0066ff] shadow-sm transition-all cursor-pointer';
                codeBtn.className = isCode ? 'py-2 rounded-lg bg-white text-[#0066ff] shadow-sm transition-all cursor-pointer' : 'py-2 rounded-lg text-slate-500 hover:text-slate-800 transition-all cursor-pointer';
                if (isCode && customArea.value.trim() === '') {
                    customArea.value = defaultCustomHtml;
                    customChk.checked = true;
                }
                renderCustomPreview();
            };
            fieldsBtn.addEventListener('click', () => setMode('fields'));
            codeBtn.addEventListener('click', () => setMode('code'));

            const bindText = (inputId, targetId, wrapId) => {
                const input = document.getElementById(inputId);
                const target = document.getElementById(targetId);
                const wrap = wrapId ? document.getElementById(wrapId) : null;
                if (!input || !target) return;
                input.addEventListener('input', () => {
                    target.textContent = input.value;
                    if (wrap) wrap.classList.toggle('hidden', input.value.trim() === '');
                    else if (inputId === 'inv-in-address') target.classList.toggle('hidden', input.value.trim() === '');
                    if (inputId === 'inv-in-terms') {
                        document.getElementById('inv-prev-terms-wrap').classList.toggle('hidden', !document.getElementById('inv-chk-terms').checked || input.value.trim() === '');
                    }
                    renderCustomPreview();
                });
            };
            bindText('inv-in-company', 'inv-prev-company');
            bindText('inv-in-tagline', 'inv-prev-tagline');
            bindText('inv-in-title-paid', 'inv-prev-doc-title');
            bindText('inv-in-prefix', 'inv-prev-prefix');
            bindText('inv-in-email', 'inv-prev-email');
            bindText('inv-in-phone', 'inv-prev-phone', 'inv-prev-phone-wrap');
            bindText('inv-in-address', 'inv-prev-address');
            bindText('inv-in-tax', 'inv-prev-tax', 'inv-prev-tax-wrap');
            bindText('inv-in-terms', 'inv-prev-terms');
            bindText('inv-in-footer', 'inv-prev-footer');

            const currInput = document.getElementById('inv-in-currency');
            if (currInput) currInput.addEventListener('input', () => {
                document.querySelectorAll('.inv-prev-curr').forEach(el => { el.textContent = currInput.value || 'Rs.'; });
                renderCustomPreview();
            });

            const colorInput = document.getElementById('inv-in-color');
            const bar = document.getElementById('inv-prev-bar');
            if (colorInput && bar) {
                colorInput.addEventListener('input', () => { bar.style.backgroundColor = colorInput.value; renderCustomPreview(); });
            }

            const widthInput = document.getElementById('inv-in-logo-width');
            const widthVal = document.getElementById('inv-logo-width-val');
            if (widthInput && logoImg) {
                widthInput.addEventListener('input', () => {
                    logoImg.style.width = widthInput.value + 'px';
                    if (widthVal) widthVal.textContent = widthInput.value;
                    renderCustomPreview();
                });
            }

            const applyBrandMode = () => {
                const selected = document.querySelector('input[name="inv_brand_mode"]:checked')?.value || 'both';
                const hasLogo = !!logoImg.getAttribute('src');
                logoImg.classList.toggle('hidden', selected === 'name' || !hasLogo);
                companyEl.classList.toggle('hidden', selected === 'logo' && hasLogo);
                renderCustomPreview();
            };
            document.querySelectorAll('input[name="inv_brand_mode"]').forEach(r => r.addEventListener('change', applyBrandMode));

            const logoFileInput = document.getElementById('inv-in-logo-file');
            if (logoFileInput) logoFileInput.addEventListener('change', () => {
                const f = logoFileInput.files?.[0];
                if (!f) return;
                const reader = new FileReader();
                reader.onload = (e) => { logoImg.src = e.target.result; applyBrandMode(); };
                reader.readAsDataURL(f);
            });

            const fimgWidthInput = document.getElementById('inv-in-fimg-width');
            const fimgWidthVal = document.getElementById('inv-fimg-width-val');
            if (fimgWidthInput && fImgEl) {
                fimgWidthInput.addEventListener('input', () => {
                    fImgEl.style.width = fimgWidthInput.value + 'px';
                    if (fimgWidthVal) fimgWidthVal.textContent = fimgWidthInput.value;
                    renderCustomPreview();
                });
            }

            const applyFooterAlign = () => {
                const align = document.querySelector('input[name="inv_footer_align"]:checked')?.value || 'left';
                if (footerWrap) footerWrap.style.textAlign = align;
                if (fImgBox) fImgBox.style.justifyContent = align === 'center' ? 'center' : (align === 'right' ? 'flex-end' : 'flex-start');
                renderCustomPreview();
            };
            document.querySelectorAll('input[name="inv_footer_align"]').forEach(r => r.addEventListener('change', applyFooterAlign));

            const fimgFileInput = document.getElementById('inv-in-fimg-file');
            if (fimgFileInput) fimgFileInput.addEventListener('change', () => {
                const f = fimgFileInput.files?.[0];
                if (!f) return;
                const reader = new FileReader();
                reader.onload = (e) => {
                    if (fImgEl) fImgEl.src = e.target.result;
                    if (fImgBox) fImgBox.classList.remove('hidden');
                    applyFooterAlign();
                };
                reader.readAsDataURL(f);
            });

            const bindChk = (chkId, targetId) => {
                const chk = document.getElementById(chkId);
                const t = document.getElementById(targetId);
                if (!chk || !t) return;
                chk.addEventListener('change', () => {
                    if (chkId === 'inv-chk-terms') {
                        t.classList.toggle('hidden', !chk.checked || document.getElementById('inv-in-terms').value.trim() === '');
                    } else {
                        t.classList.toggle('hidden', !chk.checked);
                    }
                    renderCustomPreview();
                });
            };
            bindChk('inv-chk-email', 'inv-prev-cust-email');
            bindChk('inv-chk-ref', 'inv-prev-ref');
            bindChk('inv-chk-cat', 'inv-prev-cat');
            bindChk('inv-chk-terms', 'inv-prev-terms-wrap');

            const esc = (s) => String(s || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
            const renderCustomPreview = () => {
                const active = customChk.checked && customArea.value.trim() !== '';
                visualPrev.classList.toggle('hidden', active);
                customFrame.classList.toggle('hidden', !active);
                if (!active) return;
                const curr = document.getElementById('inv-in-currency').value || 'Rs.';
                const logoSrc = logoImg.getAttribute('src') || '';
                const lw = widthInput.value || 110;
                const fImgSrc = (fImgEl && fImgEl.getAttribute('src')) || '';
                const fw = (fimgWidthInput && fimgWidthInput.value) || 90;
                const fAlign = document.querySelector('input[name="inv_footer_align"]:checked')?.value || 'left';
                const brandMode = document.querySelector('input[name="inv_brand_mode"]:checked')?.value || 'both';
                const map = {
                    '{{logo_img}}': (logoSrc && brandMode !== 'name') ? `<img src="${esc(logoSrc)}" style="width:${Number(lw)}px;max-height:54px;object-fit:contain" alt="Logo">` : '',
                    '{{company_name}}': brandMode === 'logo' && logoSrc ? '' : esc(document.getElementById('inv-in-company').value),
                    '{{tagline}}': esc(document.getElementById('inv-in-tagline').value),
                    '{{doc_title}}': esc(document.getElementById('inv-in-title-paid').value),
                    '{{invoice_no}}': esc(document.getElementById('inv-in-prefix').value + 'orddevIXDX6I'),
                    '{{status}}': 'PAID',
                    '{{date}}': <?php echo json_encode(date('d M Y, h:i A')); ?>,
                    '{{customer_name}}': 'Sample Customer',
                    '{{customer_email}}': document.getElementById('inv-chk-email').checked ? 'customer@example.com' : '',
                    '{{payment_method}}': 'Rapid Gateway',
                    '{{payment_ref}}': document.getElementById('inv-chk-ref').checked ? 'RG-78419203' : '',
                    '{{items_rows}}': `<tr><td style="padding:10px;border-bottom:1px solid #e2e8f0"><strong>Sample Software Product</strong></td><td style="padding:10px;text-align:center;border-bottom:1px solid #e2e8f0">1</td><td style="padding:10px;text-align:right;border-bottom:1px solid #e2e8f0">${esc(curr)} 7,000</td></tr>`,
                    '{{subtotal}}': esc(curr + ' 7,000'),
                    '{{discount}}': esc(curr + ' 0'),
                    '{{total}}': esc(curr + ' 7,000'),
                    '{{address}}': esc(document.getElementById('inv-in-address').value),
                    '{{tax_id}}': esc(document.getElementById('inv-in-tax').value),
                    '{{support_email}}': esc(document.getElementById('inv-in-email').value),
                    '{{support_phone}}': esc(document.getElementById('inv-in-phone').value),
                    '{{terms_note}}': document.getElementById('inv-chk-terms').checked ? esc(document.getElementById('inv-in-terms').value) : '',
                    '{{footer_img}}': fImgSrc ? `<img src="${esc(fImgSrc)}" style="width:${Number(fw)}px;max-height:70px;object-fit:contain" alt="Footer Image">` : '',
                    '{{footer_note}}': esc(document.getElementById('inv-in-footer').value),
                    '{{footer_align}}': esc(fAlign),
                    '{{accent_color}}': esc(colorInput.value || '#0066cc'),
                };
                let html = customArea.value;
                Object.keys(map).forEach(k => { html = html.split(k).join(map[k]); });
                customFrame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><style>body{margin:0;padding:0;background:#fff;font-family:Inter,Arial,sans-serif;}</style></head><body>' + html + '</body></html>';
            };
            customChk.addEventListener('change', renderCustomPreview);
            customArea.addEventListener('input', renderCustomPreview);

            document.querySelectorAll('[data-inv-ph]').forEach(btn => {
                btn.addEventListener('click', () => {
                    const token = btn.getAttribute('data-inv-ph');
                    const start = customArea.selectionStart ?? customArea.value.length;
                    const end = customArea.selectionEnd ?? start;
                    customArea.value = customArea.value.slice(0, start) + token + customArea.value.slice(end);
                    customArea.focus();
                    customArea.selectionStart = customArea.selectionEnd = start + token.length;
                    renderCustomPreview();
                });
            });

            document.getElementById('inv-load-default-html').addEventListener('click', () => {
                customArea.value = defaultCustomHtml;
                customChk.checked = true;
                renderCustomPreview();
            });

            document.getElementById('inv-print-preview').addEventListener('click', () => {
                if (customChk.checked && customArea.value.trim() !== '') {
                    const w = window.open('', '_blank', 'width=820,height=900');
                    if (w) { w.document.write(customFrame.srcdoc); w.document.close(); w.focus(); w.print(); }
                } else {
                    const w = window.open('', '_blank', 'width=820,height=900');
                    if (w) { w.document.write('<!doctype html><html><head><title>Invoice Preview</title><script src="https://cdn.tailwindcss.com"><\/script></head><body class="p-6">' + visualPrev.outerHTML + '</body></html>'); w.document.close(); w.focus(); setTimeout(() => w.print(), 400); }
                }
            });

            renderCustomPreview();
        })();
        </script>
    <?php endif; ?>
</div>

<!-- Modal 1: Cart Details Modal (Tab 1) -->
<div id="cart-details-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="workspace-card bg-white border border-slate-200 rounded-2xl w-full max-w-lg shadow-2xl relative overflow-hidden flex flex-col max-h-[90vh]">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between shrink-0">
            <h3 class="font-bold text-slate-900 flex items-center gap-1.5">
                <span class="iconify text-xl text-[#0066cc]" data-icon="solar:cart-bold"></span>
                <span>Cart Details</span>
            </h3>
            <button onclick="closeCartModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
            </button>
        </div>
        <div class="p-6 space-y-4 overflow-y-auto flex-1 pr-2">
            <div class="bg-[#fafafc] border border-slate-200/50 p-4 rounded-xl text-xs space-y-1">
                <div class="flex justify-between">
                    <span class="text-[#7a7a7a] font-semibold">User:</span>
                    <span id="modal-user-name" class="font-bold text-slate-900"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-[#7a7a7a] font-semibold">Email:</span>
                    <span id="modal-user-email" class="font-medium text-slate-900"></span>
                </div>
                <div class="flex justify-between">
                    <span class="text-[#7a7a7a] font-semibold">Company:</span>
                    <span id="modal-user-company" class="font-medium text-slate-900"></span>
                </div>
            </div>
            <div class="space-y-2">
                <span class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Items List</span>
                <div id="modal-items-list" class="space-y-3"></div>
            </div>
            <div class="pt-4 border-t border-slate-100 flex justify-between items-center shrink-0">
                <span class="text-xs font-semibold text-slate-500">Cart Subtotal:</span>
                <span id="modal-subtotal-val" class="font-mono font-bold text-lg text-emerald-600"></span>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-slate-100 flex justify-end gap-3 shrink-0">
            <button onclick="closeCartModal()" type="button" class="px-4 py-2 rounded-xl text-xs font-semibold border border-slate-200 text-slate-655 hover:bg-slate-50 transition-all cursor-pointer">Close</button>
        </div>
    </div>
</div>

<!-- Modal 2: Placed Order Details & Update Status Modal (Tab 2) -->
<div id="order-details-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="workspace-card bg-white border border-slate-200 rounded-2xl w-full max-w-xl shadow-2xl relative overflow-hidden flex flex-col max-h-[90vh]">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between shrink-0">
            <h3 class="font-bold text-slate-900 flex items-center gap-1.5">
                <span class="iconify text-xl text-indigo-600" data-icon="solar:clipboard-list-bold"></span>
                <span>Order No: <span id="ord-modal-no" class="font-mono text-indigo-600"></span></span>
            </h3>
            <button onclick="closeOrderModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
            </button>
        </div>
        <div class="p-6 space-y-5 overflow-y-auto flex-1 pr-2">
            <!-- Order stats summary -->
            <div class="grid grid-cols-2 gap-4 text-xs bg-slate-50 p-4 rounded-xl border border-slate-200/50">
                <div>
                    <span class="text-slate-450 block uppercase tracking-widest text-[9px] font-bold">Buyer</span>
                    <strong id="ord-modal-buyer" class="text-slate-800 block mt-0.5"></strong>
                    <span id="ord-modal-email" class="text-slate-400 block font-light"></span>
                </div>
                <div>
                    <span class="text-slate-450 block uppercase tracking-widest text-[9px] font-bold">Grand Total</span>
                    <strong id="ord-modal-total" class="text-emerald-600 text-sm block mt-0.5"></strong>
                </div>
            </div>

            <!-- Addresses display -->
            <div class="grid grid-cols-2 gap-4 text-xs leading-relaxed border-t border-slate-100 pt-4 text-slate-600">
                <div id="ord-modal-shipping"></div>
                <div id="ord-modal-billing"></div>
            </div>

            <!-- Order Items Display -->
            <div class="border-t border-slate-100 pt-4 space-y-2">
                <span class="block text-xs font-bold text-slate-400 uppercase tracking-widest">Ordered Products</span>
                <div id="ord-modal-items-list" class="space-y-2.5">
                    <!-- Dynamic List -->
                </div>
            </div>

            <!-- Screenshot image link -->
            <div id="ord-modal-screenshot-box" class="border-t border-slate-100 pt-4 space-y-2">
                <span class="block text-xs font-bold text-slate-400 uppercase tracking-widest">Transaction proof</span>
                <a id="ord-modal-screenshot-link" href="" target="_blank" class="block w-32 aspect-[3/4] rounded-lg overflow-hidden border border-slate-200 shadow-sm relative group cursor-zoom-in">
                    <img loading="lazy" decoding="async" id="ord-modal-screenshot-img" src="" class="w-full h-full object-cover group-hover:scale-102 transition-transform duration-300">
                    <div class="absolute inset-0 bg-slate-900/40 opacity-0 group-hover:opacity-100 flex items-center justify-center text-white transition-opacity">
                        <span class="iconify text-xl" data-icon="solar:magnifer-zoom-in-bold"></span>
                    </div>
                </a>
            </div>

            <!-- Status Form -->
            <form method="POST" action="" class="border-t border-slate-100 pt-4 space-y-3">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="update_order_status" value="1">
                <input type="hidden" name="order_id" id="ord-modal-id-input" value="">
                
                <div class="space-y-1.5">
                    <label for="ord-modal-status-select" class="block text-[10px] font-bold uppercase tracking-widest text-slate-455">Change Validation Status</label>
                    <select name="status" id="ord-modal-status-select" class="w-full px-3 py-2 border border-slate-200 bg-[#fafafc] text-xs outline-none rounded-xl focus:border-indigo-500 text-slate-800">
                        <option value="Pending">Pending Review</option>
                        <option value="Approved">Approve / License Active</option>
                        <option value="Rejected">Reject / Invalid Transaction</option>
                        <option value="Completed">Completed / Closed</option>
                    </select>
                </div>

                <!-- Digital Delivery Options (Shown dynamically when status is Approved or Completed) -->
                <div id="digital-delivery-box" class="space-y-3 hidden border-t border-slate-100 pt-3">
                    <div class="bg-indigo-600/10 border border-indigo-650/20 text-indigo-750 p-4 rounded-xl text-[11px] leading-relaxed flex items-start gap-2.5">
                        <span class="iconify text-base shrink-0 mt-0.5 text-indigo-600" data-icon="solar:info-circle-bold"></span>
                        <div>
                            <strong class="font-bold block mb-0.5">Automated Digital Delivery Enabled</strong>
                            Approving this order will automatically resolve the downloadable source files (`uploads/projects/`) and assign any available license keys from the database. A clean delivery invoice email with direct download links and keys will be dispatched instantly.
                        </div>
                    </div>
                    
                    <!-- Send Review Form Checkbox -->
                    <div class="flex items-center gap-2.5 pt-1">
                        <input type="checkbox" name="send_review_link" id="ord-send-review" value="1" checked class="w-4 h-4 rounded text-indigo-600 accent-indigo-600 border-slate-200 cursor-pointer">
                        <label for="ord-send-review" class="text-xs text-slate-700 cursor-pointer select-none">Send review form link with delivery email</label>
                    </div>
                </div>
                
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-5 rounded-xl text-xs shadow-md transition-all cursor-pointer">Update Status</button>
            </form>
        </div>
        <div class="px-6 py-4 border-t border-slate-100 flex justify-end gap-3 shrink-0 bg-slate-50/50">
            <button onclick="closeOrderModal()" type="button" class="px-4 py-2 rounded-xl text-xs font-semibold border border-slate-200 text-slate-655 hover:bg-slate-50 transition-all cursor-pointer">Close</button>
        </div>
    </div>
</div>

<script>
// Tab 1 details modal
const cartModal = document.getElementById('cart-details-modal');
const modalUserName = document.getElementById('modal-user-name');
const modalUserEmail = document.getElementById('modal-user-email');
const modalUserCompany = document.getElementById('modal-user-company');
const modalItemsList = document.getElementById('modal-items-list');
const modalSubtotalVal = document.getElementById('modal-subtotal-val');

function escapeCartValue(value) {
    return String(value ?? "").replace(/[&<>\"'`]/g, (character) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;", "'": "&#39;", "`": "&#96;"
    }[character]));
}

function openCartDetailsModal(cartSummary) {
    if (cartModal) {
        modalUserName.textContent = cartSummary.username;
        modalUserEmail.textContent = cartSummary.user_email;
        modalUserCompany.textContent = cartSummary.company_name || 'N/A';
        modalSubtotalVal.textContent = 'Rs. ' + parseFloat(cartSummary.total_value).toLocaleString();
        
        modalItemsList.innerHTML = '<div class="text-slate-400 text-xs italic">Loading cart items...</div>';
        
        fetch(`cart?action=get_cart_details&user_id=${cartSummary.user_id}`)
            .then(res => res.json())
            .then(items => {
                modalItemsList.innerHTML = '';
                if (items.length === 0) {
                    modalItemsList.innerHTML = '<div class="text-slate-455 text-xs italic">This cart is empty.</div>';
                } else {
                    items.forEach(item => {
                        const itemHtml = `
                            <div class="flex items-center gap-3.5 bg-slate-50 border border-slate-100 p-3 rounded-xl text-xs">
                                <div class="w-10 h-10 rounded-lg overflow-hidden bg-slate-100 shrink-0 flex items-center justify-center">
                                    ${item.image ? `<img loading="lazy" decoding="async" src="../${escapeCartValue(item.image)}" alt="" class="w-full h-full object-cover">` : `<span class="iconify text-lg text-[#0066ff]" data-icon="solar:box-bold"></span>`}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <h4 class="font-semibold text-slate-900 truncate">${escapeCartValue(item.title)}</h4>
                                    <p class="text-slate-400 mt-0.5">Price: Rs. ${parseFloat(item.price).toLocaleString()} &times; ${item.quantity}</p>
                                </div>
                                <div class="font-mono font-bold text-slate-800">
                                    Rs. ${parseFloat(item.price * item.quantity).toLocaleString()}
                                </div>
                            </div>
                        `;
                        modalItemsList.insertAdjacentHTML('beforeend', itemHtml);
                    });
                }
            })
            .catch(() => {
                modalItemsList.innerHTML = '<div class="text-rose-500 text-xs italic">Failed to load cart items.</div>';
            });
            
        cartModal.classList.remove('hidden');
        cartModal.classList.add('flex');
    }
}

function closeCartModal() {
    if (cartModal) {
        cartModal.classList.remove('flex');
        cartModal.classList.add('hidden');
    }
}

// Tab 2 details modal
const orderModal = document.getElementById('order-details-modal');
const ordModalNo = document.getElementById('ord-modal-no');
const ordModalBuyer = document.getElementById('ord-modal-buyer');
const ordModalEmail = document.getElementById('ord-modal-email');
const ordModalTotal = document.getElementById('ord-modal-total');
const ordModalShipping = document.getElementById('ord-modal-shipping');
const ordModalBilling = document.getElementById('ord-modal-billing');
const ordModalScreenshotLink = document.getElementById('ord-modal-screenshot-link');
const ordModalScreenshotImg = document.getElementById('ord-modal-screenshot-img');
const ordModalIdInput = document.getElementById('ord-modal-id-input');
const ordModalStatusSelect = document.getElementById('ord-modal-status-select');

function openOrderModal(order) {
    if (orderModal) {
        ordModalNo.textContent = order.order_no;
        ordModalBuyer.textContent = order.username;
        ordModalEmail.textContent = order.user_email;
        ordModalTotal.textContent = 'Rs. ' + parseFloat(order.grand_total).toLocaleString();
        
        ordModalShipping.textContent = order.shipping_address || '';
        ordModalBilling.textContent = order.billing_address || '';
        
        if (order.screenshot_path) {
            document.getElementById('ord-modal-screenshot-box').classList.remove('hidden');
            ordModalScreenshotLink.href = '../' + order.screenshot_path;
            ordModalScreenshotImg.src = '../' + order.screenshot_path;
        } else {
            document.getElementById('ord-modal-screenshot-box').classList.add('hidden');
        }
        
        ordModalIdInput.value = order.id;
        ordModalStatusSelect.value = order.status;

        // Reset inputs
        const deliveryBox = document.getElementById('digital-delivery-box');
        deliveryBox.classList.add('hidden');
        
        const ordItemsList = document.getElementById('ord-modal-items-list');
        if (ordItemsList) {
            ordItemsList.innerHTML = '<div class="text-slate-400 text-xs italic">Loading ordered products...</div>';
        }
        
        // Fetch order items to check categories
        fetch(`cart?action=get_order_details&order_id=${order.id}`)
            .then(res => res.json())
            .then(items => {
                if (ordItemsList) {
                    ordItemsList.innerHTML = '';
                }
                let isWeb = false;
                items.forEach(item => {
                    if (item.category === 'web-templates') {
                        isWeb = true;
                    }
                    if (ordItemsList) {
                        const itemHtml = `
                            <div class="flex items-center gap-3 bg-slate-50 border border-slate-200/50 p-3 rounded-xl text-xs">
                                <div class="w-8 h-8 rounded-lg overflow-hidden bg-slate-100 shrink-0 flex items-center justify-center">
                                    ${item.image ? `<img loading="lazy" decoding="async" src="../${escapeCartValue(item.image)}" alt="" class="w-full h-full object-cover">` : `<span class="iconify text-base text-[#0066ff]" data-icon="solar:box-bold"></span>`}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <h4 class="font-semibold text-slate-800 truncate">${escapeCartValue(item.title)}</h4>
                                    <p class="text-slate-400 mt-0.5">${item.category === 'web-templates' ? 'Web Template (Direct Download)' : 'License Activation Required'}</p>
                                </div>
                                <div class="font-semibold text-slate-700">
                                    Rs. ${parseFloat(item.price).toLocaleString()}
                                </div>
                            </div>
                        `;
                        ordItemsList.insertAdjacentHTML('beforeend', itemHtml);
                    }
                });
                
                // Track category check
                orderModal.setAttribute('data-is-web', isWeb ? 'true' : 'false');
                
                // Trigger change event to show/hide correct sections based on initial status
                toggleDeliveryFields();
            })
            .catch(() => {
                if (ordItemsList) {
                    ordItemsList.innerHTML = '<div class="text-rose-500 text-xs italic">Failed to load products.</div>';
                }
            });
        
        orderModal.classList.remove('hidden');
        orderModal.classList.add('flex');
    }
}

// Bind listener for status change dynamic inputs
document.addEventListener('DOMContentLoaded', () => {
    const statusSelect = document.getElementById('ord-modal-status-select');
    if (statusSelect) {
        statusSelect.addEventListener('change', toggleDeliveryFields);
    }
});

function toggleDeliveryFields() {
    const statusSelect = document.getElementById('ord-modal-status-select');
    if (!statusSelect) return;
    const status = statusSelect.value;
    const deliveryBox = document.getElementById('digital-delivery-box');
    
    if (status === 'Approved' || status === 'Completed') {
        deliveryBox.classList.remove('hidden');
    } else {
        deliveryBox.classList.add('hidden');
    }
}

function closeOrderModal() {
    if (orderModal) {
        orderModal.classList.remove('flex');
        orderModal.classList.add('hidden');
    }
}

// Close modals when clicking overlay backdrop
document.addEventListener('click', function(e) {
    if (e.target === cartModal) closeCartModal();
    if (e.target === orderModal) closeOrderModal();
});
</script>

<?php
include '../assets/php/admin_footer.php';
?>
