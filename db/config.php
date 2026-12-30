<?php
/**
 * Dameosai - Database Configuration & Security Helpers
 */

// Ensure consistent Pakistan Standard Time for discount start/end windows and timestamps
date_default_timezone_set('Asia/Karachi');

// Security: Hide X-Powered-By and Server headers
@header_remove('X-Powered-By');
@header_remove('Server');

// 1. Load runtime environment first, then use .env only for missing values.
// Some PHP deployments expose variables through getenv()/$_SERVER but leave
// $_ENV empty when variables_order does not include "E".
$runtime_environment = getenv();
if (is_array($runtime_environment)) {
    foreach ($runtime_environment as $name => $value) {
        if (is_string($name) && !array_key_exists($name, $_ENV)) {
            $_ENV[$name] = (string)$value;
        }
    }
}
foreach ($_SERVER as $name => $value) {
    if (is_string($name) && str_starts_with($name, 'SMTP_') && !array_key_exists($name, $_ENV)) {
        $_ENV[$name] = (string)$value;
    }
}

$prod_env_path = '/home/sites/31a/f/ff536b85a5/.env';
$configured_env_path = trim((string)($_ENV['DAMEOSAI_ENV_PATH'] ?? ''));
$env_candidates = array_filter([
    $configured_env_path,
    $prod_env_path,
    dirname(__DIR__) . '/.env',
], static fn($path) => $path !== '');
$env_path = '';
foreach ($env_candidates as $candidate_path) {
    if (is_file($candidate_path) && is_readable($candidate_path)) {
        $env_path = $candidate_path;
        break;
    }
}
if (file_exists($env_path)) {
    $lines = file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
        if (strpos(trim($line), '#') === 0) continue;
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $name = trim($parts[0]);
            $value = trim($parts[1]);
            // Remove quotes if present
            if (preg_match('/^"(.*)"$/', $value, $matches) || preg_match("/^'(.*)'$/", $value, $matches)) {
                $value = $matches[1];
            }
            // Process-level configuration takes precedence over .env values.
            if (!array_key_exists($name, $_ENV)) {
                $_ENV[$name] = $value;
                putenv("{$name}={$value}");
            }
        }
    }
}

// Keep runtime and activity logs outside the public project directory.
$central_log_dir = rtrim(trim((string)($_ENV['DAMEOSAI_LOG_DIR'] ?? '/home/sites/31a/f/ff536b85a5/logs')), '/\\');
if (!is_dir($central_log_dir)) {
    @mkdir($central_log_dir, 0750, true);
}
$request_path_for_log = strtolower((string)(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) ?: ''));
$request_log_file = str_contains($request_path_for_log, '/auth/') ? 'auth.log'
    : (str_contains($request_path_for_log, '/admin/') ? 'admin.log' : 'system.log');
if (is_dir($central_log_dir) && is_writable($central_log_dir)) {
    ini_set('error_log', $central_log_dir . DIRECTORY_SEPARATOR . $request_log_file);
}

function ensure_learning_details_token_columns(PDO $pdo): void {
    $columns = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'learning_applications' AND COLUMN_NAME IN ('details_token_hash', 'details_token_expires_at')")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('details_token_hash', $columns, true)) $pdo->exec("ALTER TABLE learning_applications ADD COLUMN details_token_hash CHAR(64) NULL");
    if (!in_array('details_token_expires_at', $columns, true)) $pdo->exec("ALTER TABLE learning_applications ADD COLUMN details_token_expires_at DATETIME NULL");
}

function ensure_users_platform_role_schema(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $cols = $pdo->query("SELECT COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME IN ('role', 'platform')")->fetchAll(PDO::FETCH_KEY_PAIR);
        if (isset($cols['role']) && (!str_contains(strtolower((string)$cols['role']), 'teacher') || !str_contains(strtolower((string)$cols['role']), 'student'))) {
            $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('admin','user','teacher','student') NOT NULL DEFAULT 'user'");
        }
        if (!isset($cols['platform'])) {
            $pdo->exec("ALTER TABLE users ADD COLUMN platform VARCHAR(30) NOT NULL DEFAULT 'all' AFTER role");
            $pdo->exec("UPDATE users SET platform = 'all' WHERE role = 'admin'");
            $pdo->exec("UPDATE users SET platform = 'lms' WHERE role IN ('teacher','student')");
            $pdo->exec("UPDATE users SET platform = 'dameosai' WHERE role = 'user'");
        }
    } catch (Throwable $e) {
        error_log('Users platform/role schema check failed: ' . $e->getMessage());
    }
}

function generate_unique_order_no(PDO $pdo, string $prefix = 'orddev', int $length = 6): string {
    $chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $max = strlen($chars) - 1;
    do {
        $random = '';
        for ($i = 0; $i < $length; $i++) {
            $random .= $chars[random_int(0, $max)];
        }
        $order_no = $prefix . $random;
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE order_no = ?');
        $stmt->execute([$order_no]);
        $exists = (int)$stmt->fetchColumn() > 0;
    } while ($exists);
    return $order_no;
}

function send_order_placed_email(PDO $pdo, int $order_id, string $method_label = 'Payment Gateway'): void {
    try {
        $stmt = $pdo->prepare('SELECT o.*, u.name AS user_name, u.email AS user_email FROM orders o JOIN users u ON o.user_id = u.id WHERE o.id = ? LIMIT 1');
        $stmt->execute([$order_id]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order || empty($order['user_email'])) return;

        $order_no = (string)$order['order_no'];
        $tracking_url = app_absolute_url('track-order?ord=' . urlencode($order_no));
        $subject = "Order Placed - {$order_no} - Dameosai";
        $discount = (float)($order['discount'] ?? 0);
        $subtotal = (float)($order['subtotal'] ?? $order['grand_total']);
        $grand_total = (float)($order['grand_total'] ?? 0);
        $order_cur = strtoupper(trim((string)($order['currency_code'] ?? 'PKR')));
        $order_cc = strtoupper(trim((string)($order['country_code'] ?? 'PK')));
        $order_tax = (float)($order['tax_amount'] ?? 0);
        $order_tax_name = trim((string)($order['tax_name'] ?? 'Tax'));
        $order_tax_rate = (float)($order['tax_rate'] ?? 0);
        $message_body = '
        <div style="font-family: sans-serif; max-width: 600px; margin: 0 auto; border: 1px solid #e5e5ea; border-radius: 12px; padding: 25px; background-color: #ffffff;">
            <div style="text-align: center; margin-bottom: 20px;">
                <h2 style="color: #0066cc; margin: 0;">Dameosai</h2>
                <p style="color: #7a7a7a; font-size: 14px; margin: 5px 0 0 0;">Order Invoice</p>
            </div>
            <hr style="border: 0; border-top: 1px solid #eeeeee;">
            <div style="margin: 20px 0;">
                <p style="font-size: 16px; color: #1d1d1f;">Hello ' . h($order['user_name']) . ',</p>
                <p style="font-size: 14px; color: #333333; line-height: 1.6;">
                    Your order has been placed successfully using <strong>' . h($method_label) . '</strong>. Your invoice is attached. Once your payment is confirmed, we will send you a Paid Receipt email automatically.
                </p>
                <div style="margin: 25px 0; text-align: center;">
                    <a href="' . h($tracking_url) . '" style="background-color: #0066cc; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 14px; display: inline-block;">Check Order Status</a>
                </div>
            </div>
            <hr style="border: 0; border-top: 1px solid #eeeeee;">
            <div style="margin: 20px 0; font-size: 13px; color: #333333;">
                <h3 style="color: #1d1d1f; margin-bottom: 10px;">Order Summary</h3>
                <table style="width: 100%; border-collapse: collapse; text-align: left;">
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Order Number:</td><td style="padding: 6px 0; font-weight: bold;">' . h($order_no) . '</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Payment Method:</td><td style="padding: 6px 0;">' . h($method_label) . '</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Status:</td><td style="padding: 6px 0; font-weight: bold; color: #d97706;">Pending Payment</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Region / Currency:</td><td style="padding: 6px 0; font-weight: bold;">' . h($order_cc . ' / ' . $order_cur) . '</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Subtotal:</td><td style="padding: 6px 0;">' . h(format_order_amount($subtotal, $order_cur)) . '</td></tr>'
                    . ($discount > 0 ? '<tr><td style="padding: 6px 0; color: #7a7a7a;">Discount:</td><td style="padding: 6px 0; color: #e11d48;">-' . h(format_order_amount($discount, $order_cur)) . '</td></tr>' : '')
                    . ($order_tax > 0 ? '<tr><td style="padding: 6px 0; color: #7a7a7a;">' . h($order_tax_name) . ' (' . h(rtrim(rtrim(number_format($order_tax_rate, 2, '.', ''), '0'), '.')) . '%):</td><td style="padding: 6px 0;">' . h(format_order_amount($order_tax, $order_cur)) . '</td></tr>' : '') . '
                    <tr><td style="padding: 6px 0; color: #7a7a7a; font-weight: bold;">Grand Total:</td><td style="padding: 6px 0; font-weight: bold; color: #0066cc;">' . h(format_order_amount($grand_total, $order_cur)) . '</td></tr>
                </table>
            </div>
            <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                <p>Thank you for choosing Dameosai!</p>
                <p style="font-size: 10px;">This is an automated email from an unmonitored mailbox. Please do not reply directly.</p>
            </div>
        </div>';

        $attachments = [];
        if (function_exists('generate_order_invoice_file')) {
            $invoice_file = generate_order_invoice_file($pdo, $order_id);
            if ($invoice_file && file_exists($invoice_file)) $attachments[] = $invoice_file;
        }
        $debug = '';
        $noreply = trim((string)($_ENV['SMTP_USER_NO_REPLY'] ?? ''));
        send_smtp_email($order['user_email'], $subject, $message_body, $noreply, 'Dameosai Outbox', $debug, $attachments);
        log_activity('email', 'Sent Order Placed Email', "Order Number: {$order_no}\nMethod: {$method_label}\nTo: {$order['user_email']}");
    } catch (Throwable $e) {
        log_activity('system', 'Order Placed Email Failed', ['order_id' => $order_id, 'method' => $method_label, 'error' => $e->getMessage()]);
    }
}

function send_order_paid_receipt_email(PDO $pdo, int $order_id, string $payment_ref = '', string $method_label = 'Payment Gateway'): void {
    try {
        $stmt = $pdo->prepare('SELECT o.*, u.name AS user_name, u.email AS user_email FROM orders o JOIN users u ON o.user_id = u.id WHERE o.id = ? LIMIT 1');
        $stmt->execute([$order_id]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order || empty($order['user_email'])) return;

        $order_no = (string)$order['order_no'];
        $tracking_url = app_absolute_url('track-order?ord=' . urlencode($order_no));
        $subject = "Payment Receipt (PAID) - {$order_no} - Dameosai";
        $discount = (float)($order['discount'] ?? 0);
        $subtotal = (float)($order['subtotal'] ?? $order['grand_total']);
        $grand_total = (float)($order['grand_total'] ?? 0);
        $ref_display = $payment_ref !== '' ? $payment_ref : (string)($order['payment_reference'] ?? '');

        $items_stmt = $pdo->prepare('SELECT oi.service_id, oi.price, oi.quantity, s.title, s.category, s.file_path FROM order_items oi JOIN services s ON oi.service_id = s.id WHERE oi.order_id = ?');
        $items_stmt->execute([$order_id]);
        $order_items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);

        $site_url = rtrim(app_absolute_url(), '/') . '/';
        $delivery_html = '';
        foreach ($order_items as $item) {
            $allocated_key = null;
            $download_link = null;
            if (($item['category'] ?? '') !== 'web-templates') {
                // Re-use already assigned key for this order if present; otherwise atomically claim one.
                $existing_stmt = $pdo->prepare("SELECT id, product_key, download_url FROM product_keys WHERE order_id = ? AND service_id = ? LIMIT 1");
                $existing_stmt->execute([$order_id, (int)$item['service_id']]);
                $key_row = $existing_stmt->fetch(PDO::FETCH_ASSOC);
                if (!$key_row) {
                    $own_tx = !$pdo->inTransaction();
                    if ($own_tx) $pdo->beginTransaction();
                    try {
                        $key_stmt = $pdo->prepare("SELECT id, product_key, download_url FROM product_keys WHERE service_id = ? AND status = 'available' LIMIT 1 FOR UPDATE");
                        $key_stmt->execute([(int)$item['service_id']]);
                        $candidate = $key_stmt->fetch(PDO::FETCH_ASSOC);
                        if ($candidate) {
                            $claim = $pdo->prepare("UPDATE product_keys SET status = 'assigned', order_id = ?, assigned_at = NOW() WHERE id = ? AND status = 'available'");
                            $claim->execute([$order_id, (int)$candidate['id']]);
                            if ($claim->rowCount() > 0) {
                                $key_row = $candidate;
                            }
                        }
                        if ($own_tx) $pdo->commit();
                    } catch (Throwable $k_ex) {
                        if ($own_tx && $pdo->inTransaction()) $pdo->rollBack();
                        $key_row = false;
                    }
                }
                if ($key_row) {
                    $allocated_key = $key_row['product_key'];
                    if (!empty($key_row['download_url'])) $download_link = $key_row['download_url'];
                }
            }
            if (empty($download_link) && !empty($item['file_path'])) {
                $download_link = $site_url . ltrim((string)$item['file_path'], '/');
            }
            if (!empty($allocated_key) || !empty($download_link)) {
                $safe_download_link = null;
                if (!empty($download_link)) {
                    $dl_parts = parse_url((string)$download_link);
                    $dl_scheme = strtolower((string)($dl_parts['scheme'] ?? ''));
                    if (in_array($dl_scheme, ['http', 'https'], true) || str_starts_with((string)$download_link, '/')) {
                        $safe_download_link = (string)$download_link;
                    }
                }
                $delivery_html .= '<div style="margin: 10px 0; padding: 8px 0; border-bottom: 1px dashed #e5e5ea; font-size: 13px;">';
                $delivery_html .= '<strong>' . h($item['title']) . '</strong>';
                if ($safe_download_link !== null) $delivery_html .= ' — <a href="' . h($safe_download_link) . '" style="color: #0066cc; text-decoration: none; font-weight: bold;">Download</a>';
                if (!empty($allocated_key)) $delivery_html .= ' <span style="display:inline-block; margin-left:6px; padding:2px 6px; background:#f0fdf4; border:1px solid #bbf7d0; color:#15803d; border-radius:4px; font-family:monospace;">Key: ' . h($allocated_key) . '</span>';
                $delivery_html .= '</div>';
            }
        }

        $message_body = '
        <div style="font-family: sans-serif; max-width: 600px; margin: 0 auto; border: 1px solid #e5e5ea; border-radius: 12px; padding: 25px; background-color: #ffffff;">
            <div style="text-align: center; margin-bottom: 20px;">
                <h2 style="color: #0066cc; margin: 0;">Dameosai</h2>
                <p style="display:inline-block; margin:8px 0 0 0; padding:4px 12px; background:#ecfdf5; border:1px solid #a7f3d0; color:#047857; border-radius:999px; font-size:12px; font-weight:bold;">PAID RECEIPT</p>
            </div>
            <hr style="border: 0; border-top: 1px solid #eeeeee;">
            <div style="margin: 20px 0;">
                <p style="font-size: 16px; color: #1d1d1f;">Hello ' . h($order['user_name']) . ',</p>
                <p style="font-size: 14px; color: #333333; line-height: 1.6;">
                    Thank you! Your payment via <strong>' . h($method_label) . '</strong> has been confirmed and your order is now marked <strong>PAID</strong>. Your paid receipt is attached below.
                </p>
                <div style="margin: 25px 0; text-align: center;">
                    <a href="' . h($tracking_url) . '" style="background-color: #047857; color: #ffffff; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 14px; display: inline-block;">View Order &amp; Receipt</a>
                </div>
            </div>
            <hr style="border: 0; border-top: 1px solid #eeeeee;">
            <div style="margin: 20px 0; font-size: 13px; color: #333333;">
                <h3 style="color: #1d1d1f; margin-bottom: 10px;">Payment Receipt Summary</h3>
                <table style="width: 100%; border-collapse: collapse; text-align: left;">
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Order Number:</td><td style="padding: 6px 0; font-weight: bold;">' . h($order_no) . '</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Payment Method:</td><td style="padding: 6px 0;">' . h($method_label) . '</td></tr>'
                    . ($ref_display !== '' ? '<tr><td style="padding: 6px 0; color: #7a7a7a;">Payment Reference:</td><td style="padding: 6px 0; font-family: monospace;">' . h($ref_display) . '</td></tr>' : '') . '
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Payment Status:</td><td style="padding: 6px 0; font-weight: bold; color: #047857;">PAID</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Region / Currency:</td><td style="padding: 6px 0; font-weight: bold;">' . h(strtoupper(trim((string)($order['country_code'] ?? 'PK'))) . ' / ' . strtoupper(trim((string)($order['currency_code'] ?? 'PKR')))) . '</td></tr>
                    <tr><td style="padding: 6px 0; color: #7a7a7a;">Subtotal:</td><td style="padding: 6px 0;">' . h(format_order_amount($subtotal, $order['currency_code'] ?? 'PKR')) . '</td></tr>'
                    . ($discount > 0 ? '<tr><td style="padding: 6px 0; color: #7a7a7a;">Discount:</td><td style="padding: 6px 0; color: #e11d48;">-' . h(format_order_amount($discount, $order['currency_code'] ?? 'PKR')) . '</td></tr>' : '')
                    . ((float)($order['tax_amount'] ?? 0) > 0 ? '<tr><td style="padding: 6px 0; color: #7a7a7a;">' . h(trim((string)($order['tax_name'] ?? 'Tax'))) . ' (' . h(rtrim(rtrim(number_format((float)($order['tax_rate'] ?? 0), 2, '.', ''), '0'), '.')) . '%):</td><td style="padding: 6px 0;">' . h(format_order_amount((float)$order['tax_amount'], $order['currency_code'] ?? 'PKR')) . '</td></tr>' : '') . '
                    <tr><td style="padding: 6px 0; color: #7a7a7a; font-weight: bold;">Amount Paid:</td><td style="padding: 6px 0; font-weight: bold; color: #047857;">' . h(format_order_amount($grand_total, $order['currency_code'] ?? 'PKR')) . '</td></tr>
                </table>
            </div>'
            . ($delivery_html !== '' ? '<hr style="border: 0; border-top: 1px solid #eeeeee;"><div style="margin: 20px 0;"><h3 style="color: #1d1d1f; font-size: 14px; margin-bottom: 8px;">Your Downloads &amp; License Keys</h3>' . $delivery_html . '</div>' : '') . '
            <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                <p>Thank you for choosing Dameosai!</p>
                <p style="font-size: 10px;">This is an automated receipt from an unmonitored mailbox. Please do not reply directly.</p>
            </div>
        </div>';

        $attachments = [];
        if (function_exists('generate_order_invoice_file')) {
            $invoice_file = generate_order_invoice_file($pdo, $order_id);
            if ($invoice_file && file_exists($invoice_file)) $attachments[] = $invoice_file;
        }
        $debug = '';
        $noreply = trim((string)($_ENV['SMTP_USER_NO_REPLY'] ?? ''));
        send_smtp_email($order['user_email'], $subject, $message_body, $noreply, 'Dameosai Outbox', $debug, $attachments);
        log_activity('email', 'Sent Paid Receipt Email', "Order Number: {$order_no}\nMethod: {$method_label}\nRef: {$ref_display}\nTo: {$order['user_email']}");
    } catch (Throwable $e) {
        log_activity('system', 'Paid Receipt Email Failed', ['order_id' => $order_id, 'method' => $method_label, 'error' => $e->getMessage()]);
    }
}

function app_absolute_url(string $path = ''): string {
    $base = rtrim((string)app_base_url(), '/');
    if (preg_match('#^https?://#i', $base)) {
        return $path !== '' ? $base . '/' . ltrim($path, '/') : $base;
    }
    $site = trim((string)($_ENV['SITE_URL'] ?? ''));
    if ($site !== '' && preg_match('#^https?://#i', $site)) {
        $origin = rtrim($site, '/');
    } else {
        $scheme = (function_exists('is_https_connection') && is_https_connection()) ? 'https://' : 'http://';
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        $origin = $host !== '' ? ($scheme . $host) : '';
        if ($origin !== '' && $base !== '' && $base !== '/') {
            $origin .= '/' . ltrim($base, '/');
        }
    }
    return $path !== '' ? rtrim($origin, '/') . '/' . ltrim($path, '/') : rtrim($origin, '/');
}

function rapid_gateway_normalize_base_url(string $url): string {
    $url = trim($url);
    $default = 'https://secure.rapid-gateway.com';
    if ($url === '') {
        return $default;
    }
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
        return $default;
    }
    $scheme = strtolower((string)$parts['scheme']);
    $host = strtolower((string)$parts['host']);
    $allowed_hosts = ['secure.rapid-gateway.com', 'rapid-gateway.com', 'api.rapid-gateway.com'];
    if ($scheme !== 'https' || !in_array($host, $allowed_hosts, true)) {
        return $default;
    }
    $origin = 'https://' . $host;
    if (!empty($parts['port']) && (int)$parts['port'] !== 443) {
        $origin .= ':' . (int)$parts['port'];
    }
    return $origin;
}

function rapid_gateway_config(PDO $pdo): array {
    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'rapid_gateway_config' LIMIT 1");
    $stmt->execute();
    $value = json_decode((string)$stmt->fetchColumn(), true);
    $config = is_array($value) ? $value : [];
    $env = [
        'enabled' => filter_var($_ENV['RAPID_GATEWAY_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'environment' => strtoupper(trim((string)($_ENV['RAPID_GATEWAY_ENVIRONMENT'] ?? 'TEST'))),
        'base_url' => trim((string)($_ENV['RAPID_GATEWAY_BASE_URL'] ?? 'https://secure.rapid-gateway.com')),
        'merchant_id' => trim((string)($_ENV['RAPID_GATEWAY_MERCHANT_ID'] ?? '')),
        'client_id' => trim((string)($_ENV['RAPID_GATEWAY_CLIENT_ID'] ?? '')),
        'client_secret' => trim((string)($_ENV['RAPID_GATEWAY_CLIENT_SECRET'] ?? '')),
        'publishable_key' => trim((string)($_ENV['RAPID_GATEWAY_PUBLISHABLE_KEY'] ?? '')),
        'webhook_secret' => trim((string)($_ENV['RAPID_GATEWAY_WEBHOOK_SECRET'] ?? '')),
        'previous_webhook_secret' => trim((string)($_ENV['RAPID_GATEWAY_PREVIOUS_WEBHOOK_SECRET'] ?? '')),
    ];
    foreach ($env as $key => $fallback) {
        if ($key === 'enabled') {
            if (!array_key_exists('enabled', $config)) $config['enabled'] = $fallback;
            continue;
        }
        if ($fallback !== '' && (!isset($config[$key]) || trim((string)$config[$key]) === '')) {
            $config[$key] = $fallback;
        }
    }
    $config['base_url'] = rapid_gateway_normalize_base_url((string)($config['base_url'] ?? 'https://secure.rapid-gateway.com'));
    $config['environment'] = in_array(strtoupper((string)($config['environment'] ?? 'TEST')), ['LIVE', 'TEST'], true)
        ? strtoupper((string)$config['environment'])
        : 'TEST';
    return $config;
}

function ensure_rapid_gateway_order_columns(PDO $pdo): void {
    foreach ([
        'payment_method' => "VARCHAR(30) DEFAULT 'bank'",
        'payment_reference' => 'VARCHAR(120) NULL',
        'gateway_session_id' => 'VARCHAR(120) NULL',
    ] as $column => $definition) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = ?");
        $stmt->execute([$column]);
        if (!(int)$stmt->fetchColumn()) $pdo->exec("ALTER TABLE orders ADD COLUMN $column $definition");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS rapid_gateway_webhook_events (
        event_id VARCHAR(120) PRIMARY KEY,
        event_type VARCHAR(80) NOT NULL,
        merchant_transaction_id VARCHAR(120) NULL,
        gateway_txn_ref VARCHAR(120) NULL,
        environment VARCHAR(16) NULL,
        payload_json MEDIUMTEXT NULL,
        received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function client_ip_address(): string {
    $ip = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function check_rate_limit(PDO $pdo, string $bucket, string $identifier, int $max_attempts, int $window_seconds): array {
    static $ready = false;
    if (!$ready) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS rate_limits (
            bucket_key CHAR(64) PRIMARY KEY,
            hits INT UNSIGNED NOT NULL DEFAULT 1,
            window_started_at INT UNSIGNED NOT NULL,
            expires_at INT UNSIGNED NOT NULL,
            INDEX idx_rate_limits_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ready = true;
    }
    $now = time();
    $key = hash('sha256', $bucket . '|' . $identifier);
    $expires = $now + max(1, $window_seconds);

    if (random_int(1, 200) === 1) {
        $pdo->prepare("DELETE FROM rate_limits WHERE expires_at <= ?")->execute([$now]);
    }
    $pdo->prepare("DELETE FROM rate_limits WHERE bucket_key = ? AND expires_at <= ?")->execute([$key, $now]);

    $stmt = $pdo->prepare("INSERT INTO rate_limits (bucket_key, hits, window_started_at, expires_at)
        VALUES (?, 1, ?, ?)
        ON DUPLICATE KEY UPDATE
            hits = IF(expires_at <= ?, 1, hits + 1),
            window_started_at = IF(expires_at <= ?, ?, window_started_at),
            expires_at = IF(expires_at <= ?, ?, expires_at)");
    $stmt->execute([$key, $now, $expires, $now, $now, $now, $now, $expires]);

    $read = $pdo->prepare("SELECT hits, expires_at FROM rate_limits WHERE bucket_key = ? LIMIT 1");
    $read->execute([$key]);
    $row = $read->fetch(PDO::FETCH_ASSOC);
    $hits = (int)($row['hits'] ?? 1);
    $retry_after = max(1, (int)($row['expires_at'] ?? $expires) - $now);

    return ['allowed' => $hits <= $max_attempts, 'hits' => $hits, 'retry_after' => $retry_after];
}

function respond_rate_limited(int $retry_after = 60, bool $json = false, string $message = 'Too many requests. Please try again later.'): void {
    http_response_code(429);
    header('Retry-After: ' . max(1, $retry_after));
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'failed', 'success' => false, 'message' => $message, 'retry_after' => max(1, $retry_after)]);
        exit;
    }
    $error_file = dirname(__DIR__) . '/system/errors/429.php';
    if (is_file($error_file)) {
        require $error_file;
        exit;
    }
    echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    exit;
}

function rapid_gateway_normalize_mobile(string $mobile): string {
    $digits = preg_replace('/\D+/', '', $mobile) ?? '';
    if (str_starts_with($digits, '92') && strlen($digits) === 12) {
        $digits = '0' . substr($digits, 2);
    }
    return $digits;
}

function rapid_gateway_get_access_token(array $config): array {
    $url = rtrim((string)($config['base_url'] ?? 'https://secure.rapid-gateway.com'), '/') . '/oauth2/token';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERPWD => ($config['client_id'] ?? '') . ':' . ($config['client_secret'] ?? ''),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
        CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'client_credentials']),
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err = curl_error($ch);
    curl_close($ch);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    $token = is_array($data) ? (string)($data['access_token'] ?? '') : '';
    return ['status' => $status, 'token' => $token, 'error' => $curl_err, 'data' => is_array($data) ? $data : []];
}

function rapid_gateway_request(string $method, string $path, array $config, ?string $token = null, array $body = [], array $extra_headers = []): array {
    $url = rtrim((string)($config['base_url'] ?? 'https://secure.rapid-gateway.com'), '/') . $path;
    $ch = curl_init($url);
    $headers = array_merge(['Accept: application/json', 'Content-Type: application/json'], $extra_headers);
    if ($token) $headers[] = 'Authorization: Bearer ' . $token;
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $body ? json_encode($body) : null,
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err = curl_error($ch);
    curl_close($ch);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    return ['status' => $status, 'data' => is_array($data) ? $data : [], 'raw' => (string)$raw, 'error' => $curl_err];
}

function alfa_gateway_config(PDO $pdo): array {
    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'alfa_gateway_config' LIMIT 1");
    $stmt->execute();
    $value = json_decode((string)$stmt->fetchColumn(), true);
    $config = is_array($value) ? $value : [];
    $env = [
        'enabled' => filter_var($_ENV['ALFA_GATEWAY_ENABLED'] ?? false, FILTER_VALIDATE_BOOLEAN),
        'environment' => strtoupper(trim((string)($_ENV['ALFA_GATEWAY_ENVIRONMENT'] ?? 'TEST'))),
        'merchant_id' => trim((string)($_ENV['ALFA_GATEWAY_MERCHANT_ID'] ?? '')),
        'store_id' => trim((string)($_ENV['ALFA_GATEWAY_STORE_ID'] ?? '')),
        'channel_id' => trim((string)($_ENV['ALFA_GATEWAY_CHANNEL_ID'] ?? '1001')),
        'transaction_type_id' => trim((string)($_ENV['ALFA_GATEWAY_TRANSACTION_TYPE_ID'] ?? '3')),
        'merchant_username' => trim((string)($_ENV['ALFA_GATEWAY_MERCHANT_USERNAME'] ?? '')),
        'merchant_password' => trim((string)($_ENV['ALFA_GATEWAY_MERCHANT_PASSWORD'] ?? '')),
        'merchant_hash' => trim((string)($_ENV['ALFA_GATEWAY_MERCHANT_HASH'] ?? '')),
        'key1' => trim((string)($_ENV['ALFA_GATEWAY_KEY1'] ?? '')),
        'key2' => trim((string)($_ENV['ALFA_GATEWAY_KEY2'] ?? '')),
        'return_url' => trim((string)($_ENV['ALFA_GATEWAY_RETURN_URL'] ?? '')),
        'listener_url' => trim((string)($_ENV['ALFA_GATEWAY_LISTENER_URL'] ?? '')),
    ];
    foreach ($env as $key => $fallback) {
        if ($key === 'enabled') {
            if (!array_key_exists('enabled', $config)) $config['enabled'] = $fallback;
            continue;
        }
        if ($fallback !== '' && (!isset($config[$key]) || trim((string)$config[$key]) === '')) {
            $config[$key] = $fallback;
        }
    }
    $config['environment'] = in_array(strtoupper((string)($config['environment'] ?? 'TEST')), ['LIVE', 'TEST'], true)
        ? strtoupper((string)$config['environment'])
        : 'TEST';
    $config['channel_id'] = trim((string)($config['channel_id'] ?? '1001')) ?: '1001';
    $config['transaction_type_id'] = trim((string)($config['transaction_type_id'] ?? '3')) ?: '3';
    return $config;
}

function alfa_gateway_endpoints(string $environment): array {
    $is_live = strtoupper($environment) === 'LIVE';
    $base = $is_live ? 'https://payments.bankalfalah.com' : 'https://sandbox.bankalfalah.com';
    return [
        'base' => $base,
        'handshake' => $base . '/HS/HS/HS',
        'sso' => $base . '/SSO/SSO/SSO',
        'ipn_status' => $base . '/HS/api/IPN/OrderStatus',
    ];
}

function alfa_gateway_encrypt(string $data_string, string $key1, string $key2): string {
    $cipher = openssl_encrypt(
        $data_string,
        'aes-128-cbc',
        substr($key1, 0, 16),
        OPENSSL_RAW_DATA,
        substr($key2, 0, 16)
    );
    return $cipher !== false ? base64_encode($cipher) : '';
}

// WhatsApp Cloud API sender for account verification codes.
function send_whatsapp_verification_code(string $phone, string $code, string $purpose = 'password_recovery'): bool {
    $version = trim((string)($_ENV['WHATSAPP_API_VERSION'] ?? ''));
    $token = trim((string)($_ENV['WHATSAPP_ACCESS_TOKEN'] ?? ''));
    $phone_id = trim((string)($_ENV['WHATSAPP_PHONE_NUMBER_ID'] ?? ''));
    $usecase_text = [
        'learning' => 'your learning application',
        'mfa_setup' => 'two-step verification setup',
        'mfa_login' => 'your sign-in',
    ][$purpose] ?? null;
    if ($purpose !== 'password_recovery' && $usecase_text === null) return false;
    $template = $usecase_text === null
        ? trim((string)($_ENV['WHATSAPP_TEMPLATE_NAME'] ?? ''))
        : trim((string)($_ENV['WHATSAPP_USECASE_TEMPLATE_NAME'] ?? ''));
    $language = trim((string)($_ENV['WHATSAPP_TEMPLATE_LANGUAGE'] ?? 'en_US'));
    $support_contact = trim((string)($_ENV['WHATSAPP_SUPPORT_CONTACT'] ?? ''));
    $expiry_minutes = max(1, min(60, (int)($_ENV['WHATSAPP_OTP_EXPIRY_MINUTES'] ?? 10)));
    $recipient = preg_replace('/\D+/', '', $phone);
    if (!function_exists('curl_init') || $version === '' || $token === '' || $phone_id === '' || $template === '' || !preg_match('/^[0-9+(). -]{8,30}$/', $support_contact) || strlen($recipient) < 8 || strlen($recipient) > 15) {
        error_log('WhatsApp Cloud API delivery unavailable: cURL, API settings, support contact, template, or recipient is invalid.');
        return false;
    }
    $body_parameters = [['type' => 'text', 'text' => $code]];
    if ($usecase_text !== null) $body_parameters[] = ['type' => 'text', 'text' => $usecase_text];
    $body_parameters[] = ['type' => 'text', 'text' => $support_contact];
    if ($usecase_text === null) $body_parameters[] = ['type' => 'text', 'text' => (string)$expiry_minutes];
    $template_components = [['type' => 'body', 'parameters' => $body_parameters]];
    // Both the recovery and use-case authentication templates include a URL OTP button at index 0.
    // Body-only templates can disable it via WHATSAPP_TEMPLATE_OTP_BUTTON=false (or WHATSAPP_USECASE_TEMPLATE_OTP_BUTTON=false).
    $include_otp_button = $usecase_text === null
        ? filter_var($_ENV['WHATSAPP_TEMPLATE_OTP_BUTTON'] ?? true, FILTER_VALIDATE_BOOLEAN)
        : filter_var($_ENV['WHATSAPP_USECASE_TEMPLATE_OTP_BUTTON'] ?? ($_ENV['WHATSAPP_TEMPLATE_OTP_BUTTON'] ?? true), FILTER_VALIDATE_BOOLEAN);
    if ($include_otp_button) {
        $template_components[] = [
            'type' => 'button', 'sub_type' => 'url', 'index' => '0',
            'parameters' => [['type' => 'text', 'text' => $code]],
        ];
    }
    $payload = json_encode([
        'messaging_product' => 'whatsapp', 'to' => $recipient, 'type' => 'template',
        'template' => ['name' => $template, 'language' => ['code' => $language], 'components' => $template_components],
    ], JSON_UNESCAPED_SLASHES);
    if ($payload === false) return false;
    $curl = curl_init('https://graph.facebook.com/' . rawurlencode($version) . '/' . rawurlencode($phone_id) . '/messages');
    curl_setopt_array($curl, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
    ]);
    $response = curl_exec($curl);
    $transport_error = curl_error($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if (!is_string($response) || $status < 200 || $status >= 300) {
        $meta = is_string($response) ? json_decode($response, true) : null;
        $meta_error = is_array($meta) ? ($meta['error'] ?? []) : [];
        error_log('WhatsApp Cloud API delivery failed: HTTP ' . $status
            . ', Meta code ' . (int)($meta_error['code'] ?? 0)
            . ', type ' . preg_replace('/[^A-Za-z0-9_]/', '', (string)($meta_error['type'] ?? 'unknown'))
            . ($transport_error !== '' ? ', transport ' . preg_replace('/[^A-Za-z0-9 _.-]/', '', $transport_error) : ''));
        if (function_exists('log_activity')) {
            $meta_details = (string)($meta_error['error_data']['details'] ?? '');
            $meta_details = preg_replace('/\b[0-9]{6,15}\b/', '[REDACTED]', $meta_details);
            log_activity('auth', 'WhatsApp Verification Delivery Failed', [
                'HTTP Status' => $status,
                'Meta Error Code' => (int)($meta_error['code'] ?? 0),
                'Meta Error Type' => (string)($meta_error['type'] ?? 'unknown'),
                'Meta Error Details' => substr($meta_details, 0, 300),
            ]);
        }
        return false;
    }
    return true;
}

// Strict environment-based database configuration (deployment-ready, no localhost/root fallbacks)
$db_host = trim((string)($_ENV['DAI_DB_HOST'] ?? ''));
$db_port = trim((string)($_ENV['DAI_DB_PORT'] ?? $_ENV['DB_PORT'] ?? '3306'));
$db_name = trim((string)($_ENV['DAI_DB_NAME'] ?? ''));
$db_user = trim((string)($_ENV['DAI_DB_USER'] ?? ''));
$db_pass = (string)($_ENV['DAI_DB_PASS'] ?? '');
if ($db_host === '' || $db_name === '' || $db_user === '') {
    error_log('Database configuration error: Missing required DAI_DB_HOST, DAI_DB_NAME, or DAI_DB_USER in environment.');
    require dirname(__DIR__) . '/system/errors/503.php';
    exit;
}
$jwt_secret = !empty($_ENV['JWT_SECRET'])
    ? $_ENV['JWT_SECRET']
    : hash_hmac('sha256', __FILE__ . '|' . $db_name . '|' . $db_user, ($db_pass !== '' ? $db_pass : php_uname()));
$jwt_exp = (int)($_ENV['JWT_EXPIRATION'] ?? 86400);

// 2. Establish PDO Connection
try {
    $dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false, // Critical for SQL injection defense
    ];
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);
    ensure_users_platform_role_schema($pdo);
    $phone_column = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'phone'")->fetchColumn();
    if (!(int)$phone_column) { $pdo->exec("ALTER TABLE users ADD COLUMN phone VARCHAR(30) NULL AFTER email"); }
    $mfa_columns = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME IN ('two_factor_email', 'two_factor_whatsapp_phone')")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('two_factor_email', $mfa_columns, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN two_factor_email VARCHAR(100) NULL AFTER two_factor_method");
        $pdo->exec("UPDATE users SET two_factor_email = email WHERE two_factor_method = 'email'");
    }
    if (!in_array('two_factor_whatsapp_phone', $mfa_columns, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN two_factor_whatsapp_phone VARCHAR(30) NULL AFTER two_factor_email");
        $pdo->exec("UPDATE users SET two_factor_whatsapp_phone = phone WHERE two_factor_method = 'whatsapp'");
    }
} catch (PDOException $e) {
    error_log('Database connection error: ' . $e->getMessage());
    require dirname(__DIR__) . '/system/errors/503.php';
    exit;
}

// 3. Cloudflare-Aware HTTPS & Client IP Helpers + Secure Session Setup
function is_https_connection(): bool {
    return (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        || (isset($_SERVER['HTTP_CF_VISITOR']) && strpos($_SERVER['HTTP_CF_VISITOR'], '"https"') !== false);
}

// Return the app's mount path so links work in root installs and local subfolders.
function app_base_url(): string {
    $project_root = realpath(dirname(__DIR__));
    $document_root = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
    if ($project_root && $document_root) {
        $project_path = str_replace('\\', '/', $project_root);
        $document_path = rtrim(str_replace('\\', '/', $document_root), '/');
        $path_is_inside_document_root = stripos($project_path, $document_path) === 0
            && (strlen($project_path) === strlen($document_path)
                || substr($project_path, strlen($document_path), 1) === '/');
        if ($path_is_inside_document_root) {
            $relative_path = trim(substr($project_path, strlen($document_path)), '/');
            if ($relative_path === '' || $relative_path === false) {
                return '/';
            }
            return '/' . $relative_path . '/';
        }
    }
    return '/';
}

function country_code_to_name(string $code): string {
    $code = strtoupper(trim($code));
    if (!preg_match('/^[A-Z]{2}$/', $code) || $code === 'XX' || $code === 'T1') {
        return '';
    }
    if (class_exists('Locale')) {
        $name = \Locale::getDisplayRegion('-' . $code, 'en');
        if (is_string($name) && $name !== '' && strtoupper($name) !== $code) {
            return $name;
        }
    }
    static $common = [
        'PK' => 'Pakistan', 'IN' => 'India', 'BD' => 'Bangladesh', 'AE' => 'United Arab Emirates',
        'SA' => 'Saudi Arabia', 'GB' => 'United Kingdom', 'US' => 'United States', 'CA' => 'Canada',
        'AU' => 'Australia', 'DE' => 'Germany', 'FR' => 'France', 'IT' => 'Italy', 'ES' => 'Spain',
        'NL' => 'Netherlands', 'SE' => 'Sweden', 'NO' => 'Norway', 'DK' => 'Denmark', 'FI' => 'Finland',
        'TR' => 'Turkey', 'MY' => 'Malaysia', 'SG' => 'Singapore', 'ID' => 'Indonesia', 'PH' => 'Philippines',
        'CN' => 'China', 'JP' => 'Japan', 'KR' => 'South Korea', 'BR' => 'Brazil', 'MX' => 'Mexico',
        'ZA' => 'South Africa', 'NG' => 'Nigeria', 'EG' => 'Egypt', 'QA' => 'Qatar', 'KW' => 'Kuwait',
        'OM' => 'Oman', 'BH' => 'Bahrain', 'AF' => 'Afghanistan', 'LK' => 'Sri Lanka', 'NP' => 'Nepal',
        'RU' => 'Russia', 'UA' => 'Ukraine', 'PL' => 'Poland', 'CH' => 'Switzerland', 'AT' => 'Austria',
    ];
    return $common[$code] ?? $code;
}

function resolve_ip_geo(string $ip): array {
    $ip = trim($ip);
    $is_local = ($ip === '' || $ip === '127.0.0.1' || $ip === '::1'
        || preg_match('/^(127\.|192\.168\.|10\.|172\.(1[6-9]|2[0-9]|3[0-1])\.)/', $ip) === 1);

    $country_code = strtoupper(trim((string)(
        $_SERVER['HTTP_CF_IPCOUNTRY']
        ?? $_SERVER['GEOIP_COUNTRY_CODE']
        ?? $_SERVER['HTTP_X_COUNTRY_CODE']
        ?? ''
    )));
    if ($country_code === 'XX' || $country_code === 'T1' || !preg_match('/^[A-Z]{2}$/', $country_code)) {
        $country_code = '';
    }
    $city = trim((string)($_SERVER['HTTP_CF_IPCITY'] ?? ''));
    $region = trim((string)($_SERVER['HTTP_CF_REGION'] ?? ''));
    $timezone = trim((string)($_SERVER['HTTP_CF_TIMEZONE'] ?? ''));

    // Cache lookup in session so repeated checks stay fast.
    if (!$is_local && isset($_SESSION['geo_cache'][$ip]) && is_array($_SESSION['geo_cache'][$ip])) {
        $cached = $_SESSION['geo_cache'][$ip];
        if (!empty($cached['country_code']) && (!empty($cached['city']) || !empty($cached['timezone']))) {
            return $cached;
        }
    }

    // Perform fast TLS-verified lookup when edge headers do not supply full country/city/timezone.
    if (!$is_local && ($country_code === '' || $city === '' || $timezone === '') && function_exists('curl_init')) {
        $ch = curl_init('https://ipapi.co/' . rawurlencode($ip) . '/json/');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: DameosaiGeoIP/1.0'],
        ]);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status === 200 && is_string($raw) && $raw !== '') {
            $data = json_decode($raw, true);
            if (is_array($data) && empty($data['error'])) {
                if ($country_code === '' && !empty($data['country_code'])) {
                    $cc = strtoupper(trim((string)$data['country_code']));
                    if (preg_match('/^[A-Z]{2}$/', $cc)) {
                        $country_code = $cc;
                    }
                }
                if ($city === '' && !empty($data['city'])) {
                    $city = trim((string)$data['city']);
                }
                if ($region === '' && !empty($data['region'])) {
                    $region = trim((string)$data['region']);
                }
                if ($timezone === '' && !empty($data['timezone'])) {
                    $tz_candidate = trim((string)$data['timezone']);
                    if (in_array($tz_candidate, timezone_identifiers_list(), true)) {
                        $timezone = $tz_candidate;
                    }
                }
            }
        }
    }

    $country_name = country_code_to_name($country_code);
    if ($is_local) {
        $label = 'Localhost';
    } else {
        $parts = array_filter([$city, $country_name !== '' ? $country_name : ($country_code !== '' ? $country_code : '')], 'strlen');
        $label = !empty($parts) ? implode(', ', $parts) : 'Location unavailable';
    }

    $result = [
        'ip' => $ip,
        'country_code' => $country_code,
        'country' => $country_name,
        'city' => $city,
        'region' => $region,
        'timezone' => $timezone,
        'label' => $label,
    ];
    if (!$is_local && $country_code !== '' && isset($_SESSION)) {
        $_SESSION['geo_cache'][$ip] = $result;
    }
    return $result;
}

function get_client_ip(): string {
    $candidates = [];
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $candidates[] = trim($_SERVER['HTTP_CF_CONNECTING_IP']);
    }
    if (!empty($_SERVER['REMOTE_ADDR'])) {
        $candidates[] = trim($_SERVER['REMOTE_ADDR']);
    }
    foreach ($candidates as $ip) {
        if ($ip === '::1') {
            return '127.0.0.1';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return '127.0.0.1';
}

$is_secure_conn = is_https_connection();

if (session_status() === PHP_SESSION_NONE) {
    // Avoid collisions with PHPSESSID used by other applications on shared hosts.
    session_name('DAMEOSAISESSID');
    // Prevent session ID passing in URL
    ini_set('session.use_only_cookies', 1);
    ini_set('session.use_strict_mode', 1);
    // Protect session cookies from JavaScript access (XSS defense)
    ini_set('session.cookie_httponly', 1);
    // Use Lax SameSite for cookies
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $is_secure_conn,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    } else {
        session_set_cookie_params(0, '/; SameSite=Lax', '', $is_secure_conn, true);
    }
    session_start();
}

// Auth pages contain session-bound CSRF and MFA fields; never cache those responses.
$request_script = str_replace('\\', '/', strtolower((string)($_SERVER['SCRIPT_NAME'] ?? '')));
if (preg_match('#(?:^|/)auth/[^/]+(?:\.php)?$#', $request_script)) {
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('CDN-Cache-Control: no-store');
    header('Cloudflare-CDN-Cache-Control: no-store');
}

// 4. Session Hijacking Protection (Regenerate session ID occasionally)
if (!isset($_SESSION['created'])) {
    $_SESSION['created'] = time();
} else if (time() - $_SESSION['created'] > 1800) { // Every 30 minutes
    session_regenerate_id(true);
    $_SESSION['created'] = time();
}

// 5. XSS Prevention Sanitization Helper
function h($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

// 6. CSRF Protection Helpers
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Security & Upload Helpers
function safe_http_url(string $url): ?string {
    $url = trim($url);
    if ($url === '') {
        return null;
    }
    $clean = preg_replace('/[\x00-\x20\x7f]+/', '', $url) ?? '';
    if (str_starts_with($clean, '/') && !str_starts_with($clean, '//') && !str_starts_with($clean, '/\\')) {
        return $url;
    }
    $parts = parse_url($clean);
    if (!is_array($parts)) {
        return null;
    }
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
        return null;
    }
    return $url;
}

function private_uploads_root(): string {
    $env_dir = trim((string)($_ENV['PRIVATE_UPLOADS_DIR'] ?? ''));
    if ($env_dir !== '') {
        return rtrim($env_dir, '/\\');
    }
    $shared_private = '/home/sites/31a/f/ff536b85a5';
    if (is_dir($shared_private)) {
        return $shared_private . '/uploads';
    }
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
}

function upload_subdir(string $subdir): string {
    $subdir = trim($subdir, '/\\');
    $dir = private_uploads_root() . ($subdir !== '' ? DIRECTORY_SEPARATOR . $subdir : '');
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return rtrim($dir, '/\\') . DIRECTORY_SEPARATOR;
}

function delete_private_upload(string $rel_path, string $allowed_subdir = ''): bool {
    if ($rel_path === '') {
        return false;
    }
    $resolved = resolve_upload_path($rel_path, $allowed_subdir);
    if ($resolved === null) {
        return false;
    }
    return @unlink($resolved);
}

function resolve_upload_path(string $rel_path, string $allowed_subdir = ''): ?string {
    $rel_path = trim(str_replace('\\', '/', $rel_path));
    if ($rel_path === '' || str_contains($rel_path, "\0") || str_contains($rel_path, '..')) {
        return null;
    }
    $sub_rel = preg_replace('#^/?uploads/#i', '', ltrim($rel_path, '/')) ?? '';
    $roots = array_unique([
        private_uploads_root(),
        dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads',
    ]);
    foreach ($roots as $root) {
        $base_dir = $root;
        if ($allowed_subdir !== '') {
            $base_dir .= DIRECTORY_SEPARATOR . trim($allowed_subdir, '/\\');
        }
        $base_real = realpath($base_dir);
        if ($base_real === false) {
            continue;
        }
        $candidate = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $sub_rel);
        $candidate_real = realpath($candidate);
        if ($candidate_real === false || !is_file($candidate_real)) {
            continue;
        }
        $prefix = rtrim($base_real, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (str_starts_with($candidate_real, $prefix)) {
            return $candidate_real;
        }
    }
    return null;
}

function ensure_upload_protection(): void {
    $uploads_root = private_uploads_root();
    if (!is_dir($uploads_root)) {
        @mkdir($uploads_root, 0750, true);
    }
    $root_ht = $uploads_root . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($root_ht)) {
        $rules = "Require all denied\nOptions -Indexes\n";
        @file_put_contents($root_ht, $rules, LOCK_EX);
    }
    $subdirs = [
        'avatars', 'blog', 'companies', 'internship', 'invoices',
        'learning', 'logo', 'projects', 'resumes', 'screenshots',
        'service', 'support', 'team',
    ];
    foreach ($subdirs as $sub) {
        $sub_dir = $uploads_root . DIRECTORY_SEPARATOR . $sub;
        if (!is_dir($sub_dir)) {
            @mkdir($sub_dir, 0750, true);
        }
    }
}
ensure_upload_protection();

function hash_password_secure(string $plain): string {
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    return password_hash($plain, $algo);
}

function review_token_secret(): string {
    $secret = trim((string)($_ENV['REVIEW_TOKEN_SECRET'] ?? ''));
    if ($secret !== '') {
        return $secret;
    }
    $jwt = trim((string)($_ENV['JWT_SECRET'] ?? ''));
    if ($jwt !== '') {
        return hash('sha256', 'review-token|' . $jwt);
    }
    throw new RuntimeException('REVIEW_TOKEN_SECRET or JWT_SECRET must be configured.');
}

function generate_review_token(string $email): string {
    return hash_hmac('sha256', strtolower(trim($email)), review_token_secret());
}

function verify_review_token(string $email, string $token): bool {
    if ($email === '' || $token === '') {
        return false;
    }
    $expected = generate_review_token($email);
    return hash_equals($expected, strtolower(trim($token)));
}

function verify_csrf_token($token) {
    if (!isset($_SESSION['csrf_token']) || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Shared HTML allowlist sanitizer for blog content (DOMDocument parser).
 * Safe for both admin/blog-editor.php and public pages/blog-detail.php.
 */
function sanitize_blog_content(string $html): string {
    if (trim($html) === '') {
        return '';
    }
    $allowed_tags = [
        'p', 'br', 'h2', 'h3', 'h4', 'ul', 'ol', 'li',
        'strong', 'b', 'em', 'i', 'u', 'blockquote', 'pre', 'code', 'a', 'img', 'hr',
    ];
    $allowed_attrs = [
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
    ];

    $dom = new DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(true);
    $wrapped = '<!DOCTYPE html><html><body><div id="__sanitize_root">' . $html . '</div></body></html>';
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    $root = $dom->getElementById('__sanitize_root');
    if (!$root) {
        return h(strip_tags($html));
    }

    $walk = static function (DOMNode $node) use (&$walk, $allowed_tags, $allowed_attrs): void {
        if (!$node->hasChildNodes()) {
            return;
        }
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $node->removeChild($child);
                continue;
            }
            if ($child->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            if (!in_array($tag, $allowed_tags, true)) {
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math'], true)) {
                    $node->removeChild($child);
                    continue;
                }
                $walk($child);
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            $tag_allowed = $allowed_attrs[$tag] ?? [];
            if ($child->hasAttributes()) {
                $remove_attrs = [];
                foreach ($child->attributes as $attr) {
                    $attr_name = strtolower($attr->nodeName);
                    if (!in_array($attr_name, $tag_allowed, true)) {
                        $remove_attrs[] = $attr->nodeName;
                        continue;
                    }
                    if ($attr_name === 'href' || $attr_name === 'src') {
                        $decoded = html_entity_decode((string)$attr->nodeValue, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $trimmed = trim(preg_replace('/[\x00-\x20\x7f]+/', '', $decoded) ?? '');
                        $is_relative = str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//');
                        $is_hash = str_starts_with($trimmed, '#');
                        $parts = parse_url($trimmed);
                        $scheme = is_array($parts) ? strtolower((string)($parts['scheme'] ?? '')) : '';
                        if (!$is_relative && !$is_hash && !in_array($scheme, ['http', 'https'], true)) {
                            $remove_attrs[] = $attr->nodeName;
                        }
                    }
                    if ($tag === 'a' && $attr_name === 'target' && strtolower(trim((string)$attr->nodeValue)) !== '_blank') {
                        $remove_attrs[] = $attr->nodeName;
                    }
                }
                foreach ($remove_attrs as $ra) {
                    $child->removeAttribute($ra);
                }
            }
            if ($tag === 'a' && $child->hasAttribute('target')) {
                $child->setAttribute('rel', 'noopener noreferrer');
            }
            $walk($child);
        }
    };

    $walk($root);
    $out = '';
    foreach ($root->childNodes as $child) {
        $out .= $dom->saveHTML($child);
    }
    return $out;
}

function generate_mfa_csrf_token(): string {
    if (empty($_SESSION['mfa_csrf_token'])) {
        $_SESSION['mfa_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['mfa_csrf_token'];
}

function verify_mfa_csrf_token($token): bool {
    if (!isset($_SESSION['mfa_csrf_token']) || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals((string)$_SESSION['mfa_csrf_token'], $token);
}

// 7. JWT Authentication Helpers
function base64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode($data) {
    return base64_decode(strtr($data, '-_', '+/'));
}

function generate_jwt($payload) {
    global $jwt_secret;
    $header = json_encode(['alg' => 'HS256', 'typ' => 'JWT']);
    
    $base64UrlHeader = base64url_encode($header);
    $base64UrlPayload = base64url_encode(json_encode($payload));
    
    $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, $jwt_secret, true);
    $base64UrlSignature = base64url_encode($signature);
    
    return $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
}

function verify_jwt($jwt) {
    global $jwt_secret;
    if (empty($jwt) || !is_string($jwt)) return false;
    
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) {
        return false;
    }
    list($header, $payload, $signature) = $parts;

    $header_json = json_decode(base64url_decode($header), true);
    if (!is_array($header_json) || ($header_json['alg'] ?? '') !== 'HS256') {
        return false;
    }
    
    $expected_signature = hash_hmac('sha256', $header . "." . $payload, $jwt_secret, true);
    $base64UrlExpectedSignature = base64url_encode($expected_signature);
    
    if (hash_equals($base64UrlExpectedSignature, $signature)) {
        $decoded_payload = json_decode(base64url_decode($payload), true);
        if (!is_array($decoded_payload) || empty($decoded_payload['id'])) {
            return false;
        }
        if (!isset($decoded_payload['exp']) || !is_numeric($decoded_payload['exp']) || (int)$decoded_payload['exp'] < time()) {
            return false; // Missing or expired exp claim
        }
        return $decoded_payload;
    }
    return false;
}

// 7.5 TOTP Multi-factor Authentication Helpers
function generate_totp_secret() {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = '';
    for ($i = 0; $i < 16; $i++) {
        $secret .= $chars[random_int(0, 31)];
    }
    return $secret;
}

function get_totp_code($secret, $time_slice = null) {
    if ($time_slice === null) {
        $time_slice = floor(time() / 30);
    }
    
    // Base32 Decode
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $map = array_flip(str_split($chars));
    $secret = strtoupper($secret);
    $binary = '';
    foreach (str_split($secret) as $char) {
        if (!isset($map[$char])) continue;
        $binary .= str_pad(decbin($map[$char]), 5, '0', STR_PAD_LEFT);
    }
    $bytes = '';
    foreach (str_split($binary, 8) as $byte) {
        if (strlen($byte) < 8) break;
        $bytes .= chr(bindec($byte));
    }
    
    // Calculate HMAC-SHA1
    $time_key = pack('N*', 0) . pack('N*', $time_slice);
    $hmac = hash_hmac('sha1', $time_key, $bytes, true);
    
    // Dynamic truncation
    $offset = ord($hmac[19]) & 0xf;
    $otp = (
        ((ord($hmac[$offset]) & 0x7f) << 24) |
        ((ord($hmac[$offset + 1]) & 0xff) << 16) |
        ((ord($hmac[$offset + 2]) & 0xff) << 8) |
        (ord($hmac[$offset + 3]) & 0xff)
    ) % 1000000;
    
    return str_pad($otp, 6, '0', STR_PAD_LEFT);
}

function verify_totp_code($secret, $code) {
    $time = floor(time() / 30);
    // Allow window of 1 time slice before/after (clock drift check)
    for ($i = -1; $i <= 1; $i++) {
        if (get_totp_code($secret, $time + $i) === $code) {
            return true;
        }
    }
    return false;
}

// 8. Auth State Initialization
$current_user = null;
$jwt_cookie_name = 'dameosai_jwt';

function clear_jwt_cookie() {
    global $jwt_cookie_name, $is_secure_conn;
    $opts = [
        'expires' => time() - 3600,
        'path' => '/',
        'domain' => '',
        'secure' => (bool)$is_secure_conn,
        'httponly' => true,
        'samesite' => 'Lax'
    ];
    setcookie($jwt_cookie_name ?? 'dameosai_jwt', '', $opts);
    setcookie('dameosai_jwt_token', '', $opts);
}

// Check both primary cookie and legacy name if present
$active_jwt = $_COOKIE[$jwt_cookie_name] ?? $_COOKIE['dameosai_jwt_token'] ?? null;

if ($active_jwt) {
    $decoded = verify_jwt($active_jwt);
    if ($decoded) {
        $session_valid = !empty($decoded['session_token']);
        if ($session_valid) {
            try {
                $sess_stmt = $pdo->prepare("SELECT id FROM user_sessions WHERE session_token = ? AND user_id = ?");
                $sess_stmt->execute([$decoded['session_token'], $decoded['id']]);
                if (!$sess_stmt->fetch()) {
                    $session_valid = false;
                } else {
                    // Update last active
                    $upd_sess = $pdo->prepare("UPDATE user_sessions SET last_active = CURRENT_TIMESTAMP WHERE session_token = ?");
                    $upd_sess->execute([$decoded['session_token']]);
                }
            } catch (PDOException $e) {
                $session_valid = false;
            }
        }
        
        if (!$session_valid) {
            clear_jwt_cookie();
        } else {
            // Fetch fresh user data from database to ensure up-to-date role/details
            $stmt = $pdo->prepare("SELECT id, name, email, phone, role, profile_image, first_name, last_name, company_name, failed_attempts, locked_until FROM users WHERE id = ?");
            $stmt->execute([$decoded['id']]);
            $db_user = $stmt->fetch();
            if ($db_user) {
                // Check if user is currently locked out
                $now = date('Y-m-d H:i:s');
                if ($db_user['locked_until'] && $db_user['locked_until'] > $now) {
                    // Clear cookie if locked out
                    clear_jwt_cookie();
                } else {
                    $current_user = $db_user;
                }
            }
        }
    } else {
        // Expired or invalid token, clear cookie
        clear_jwt_cookie();
    }
}

// Session fallback authentication if cookie wasn't provided or blocked
if (!$current_user && !empty($_SESSION['user_id'])) {
    $session_token = (string)($_SESSION['user_session_token'] ?? '');
    if ($session_token === '') {
        unset($_SESSION['user_id'], $_SESSION['user_session_token'], $_SESSION['user_session_id']);
    } else {
        try {
            $sess_stmt = $pdo->prepare("SELECT id FROM user_sessions WHERE session_token = ? AND user_id = ? LIMIT 1");
            $sess_stmt->execute([$session_token, $_SESSION['user_id']]);
            if ($sess_stmt->fetchColumn()) {
                $stmt = $pdo->prepare("SELECT id, name, email, phone, role, profile_image, first_name, last_name, company_name, failed_attempts, locked_until FROM users WHERE id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $db_user = $stmt->fetch();
                if ($db_user) {
                    $now = date('Y-m-d H:i:s');
                    if (!($db_user['locked_until'] && $db_user['locked_until'] > $now)) {
                        $current_user = $db_user;
                    }
                }
            } else {
                // Session was revoked server-side
                unset($_SESSION['user_id'], $_SESSION['user_session_token'], $_SESSION['user_session_id']);
            }
        } catch (PDOException $e) {
            unset($_SESSION['user_id'], $_SESSION['user_session_token'], $_SESSION['user_session_id']);
        }
    }
}

// Helper: Check if user is logged in
function is_logged_in(): bool {
    global $current_user;
    return !empty($current_user);
}

// Helper: Enforce login requirement
function require_login() {
    global $current_user;
    if (!$current_user) {
        $base = app_base_url();
        header("Location: " . $base . "auth/login");
        exit;
    }
}

// Device policy is a UI restriction, not a substitute for authorization.
function admin_mobile_device() {
    return ($_SERVER['HTTP_SEC_CH_UA_MOBILE'] ?? '') === '?1'
        || preg_match('/Android|iPhone|iPad|iPod|Mobile|IEMobile|Opera Mini/i', $_SERVER['HTTP_USER_AGENT'] ?? '') === 1;
}

// Helper: Enforce admin requirement
function require_admin() {
    global $pdo, $current_user, $jwt_cookie_name, $is_secure_conn;
    $expects_json = strpos(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    if (!$current_user || strtolower(trim($current_user['role'] ?? '')) !== 'admin') {
        if ($expects_json) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Your admin session is no longer active. Refresh the page and sign in again.']);
            exit;
        }
        $base = app_base_url();
        header("Location: " . $base . "index");
        exit;
    }

    if (admin_mobile_device()) {
        if ($expects_json) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Please use a desktop browser to access the admin panel.']);
        } else {
            header('Location: ' . app_base_url() . 'index', true, 303);
        }
        exit;
    }

    // Inactivity check: 30 minutes = 1800 seconds (enforced against both PHP session and DB last_active)
    $now = time();
    $admin_timed_out = (isset($_SESSION['admin_last_activity']) && ($now - $_SESSION['admin_last_activity'] > 1800));
    $timeout_jwt = $_COOKIE[$jwt_cookie_name] ?? $_COOKIE['dameosai_jwt_token'] ?? null;
    $active_token = (string)($_SESSION['user_session_token'] ?? '');
    if ($active_token === '' && $timeout_jwt) {
        $decoded_check = verify_jwt($timeout_jwt);
        if ($decoded_check && !empty($decoded_check['session_token'])) {
            $active_token = (string)$decoded_check['session_token'];
        }
    }
    if (!$admin_timed_out && $active_token !== '' && !isset($_SESSION['admin_last_activity'])) {
        try {
            $la_stmt = $pdo->prepare("SELECT last_active FROM user_sessions WHERE session_token = ? LIMIT 1");
            $la_stmt->execute([$active_token]);
            $last_active = $la_stmt->fetchColumn();
            if ($last_active !== false && $last_active !== null && ($now - strtotime((string)$last_active) > 1800)) {
                $admin_timed_out = true;
            }
        } catch (Throwable $e) {}
    }
    if ($admin_timed_out) {
        log_activity('auth', 'Admin Session Timeout', "User ID: {$current_user['id']} logged out due to 30-minute inactivity.");
        
        // Revoke server-side session & clear JWT cookie
        if ($active_token !== '') {
            try {
                $pdo->prepare("DELETE FROM user_sessions WHERE session_token = ?")->execute([$active_token]);
            } catch (Throwable $e) {}
        }
        clear_jwt_cookie();
        
        // Clear session variables
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        @session_destroy();
        
        session_start();
        $_SESSION['toast_message'] = "Logged out due to 30 minutes of inactivity.";
        $_SESSION['toast_type'] = "info";

        if ($expects_json) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Your admin session expired. Refresh the page and sign in again.']);
            exit;
        }
        
        $base = app_base_url();
        header("Location: " . $base . "auth/login");
        exit;
    }
    $_SESSION['admin_last_activity'] = $now;
}

// 9. Global Settings & Google reCAPTCHA Verification Helpers
function get_setting($key, $default = null, $reload = false) {
    global $pdo, $global_settings;
    if ($reload || !isset($global_settings) || !is_array($global_settings)) {
        try {
            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
                $global_settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            } else {
                $global_settings = [];
            }
        } catch (Exception $e) {
            $global_settings = [];
        }
    }
    return $global_settings[$key] ?? $default;
}

/**
 * Resolve effective pricing, discount window, and free-download eligibility for a service/project.
 */
function resolve_service_pricing(array $service, ?int $now = null): array {
    $now = $now ?? time();
    $pricing_type = strtolower(trim((string)($service['pricing_type'] ?? 'pricing')));
    if ($pricing_type !== 'free' && $pricing_type !== 'pricing') {
        $pricing_type = 'pricing';
    }

    $original_price = max(0.0, (float)($service['original_price'] ?? 0.0));
    $legacy_price = max(0.0, (float)($service['price'] ?? 0.0));
    $discounted_price = max(0.0, (float)($service['discounted_price'] ?? 0.0));
    $start_raw = trim((string)($service['discount_start_time'] ?? ''));
    $end_raw = trim((string)($service['discount_end_time'] ?? ''));
    $explicit_free_discount = !empty($service['discount_is_free']);

    $start_ts = $start_raw !== '' ? strtotime($start_raw) : false;
    $end_ts = $end_raw !== '' ? strtotime($end_raw) : false;
    $has_discount_window = ($start_ts !== false) || ($end_ts !== false);

    if ($pricing_type === 'free') {
        return [
            'pricing_type' => 'free',
            'is_free' => true,
            'is_discounted' => false,
            'is_100_discount' => false,
            'allow_free_download' => true,
            'discount_status' => 'none',
            'discount_percent' => 0,
            'original_price' => 0.0,
            'discounted_price' => 0.0,
            'active_price' => 0.0,
            'discount_start_time' => null,
            'discount_end_time' => null,
            'discount_start_ts' => null,
            'discount_end_ts' => null,
        ];
    }

    $base_price = $original_price > 0 ? $original_price : $legacy_price;
    $discount_status = 'none';
    $is_discounted = false;
    $is_100_discount = false;
    $discount_percent = 0;
    $active_price = $base_price;

    if ($base_price > 0) {
        $same_price_100_off = ($discounted_price > 0 && abs($discounted_price - $base_price) < 0.005);
        $has_paid_discount = ($discounted_price > 0 && $discounted_price < $base_price);
        $has_free_discount = ($same_price_100_off && $has_discount_window) || ($explicit_free_discount && $discounted_price <= 0 && $has_discount_window);

        if ($has_paid_discount || $has_free_discount) {
            $has_started = ($start_ts === false) || ($start_ts <= $now);
            $not_ended = ($end_ts === false) || ($end_ts > $now);
            $valid_range = ($start_ts === false || $end_ts === false || $end_ts > $start_ts);

            if ($valid_range) {
                if ($has_discount_window && !$has_started) {
                    $discount_status = 'scheduled';
                    $discount_percent = $has_free_discount ? 100 : (int)round((($base_price - $discounted_price) / $base_price) * 100);
                } elseif ($has_discount_window && !$not_ended) {
                    $discount_status = 'expired';
                } else {
                    $discount_status = 'active';
                    $is_discounted = true;
                    if ($has_free_discount) {
                        $is_100_discount = true;
                        $discount_percent = 100;
                        $active_price = 0.0;
                    } else {
                        $discount_percent = (int)round((($base_price - $discounted_price) / $base_price) * 100);
                        $active_price = $discounted_price;
                    }
                }
            }
        }
    }

    return [
        'pricing_type' => 'pricing',
        'is_free' => false,
        'is_discounted' => $is_discounted,
        'is_100_discount' => $is_100_discount,
        'allow_free_download' => $is_100_discount,
        'discount_status' => $discount_status,
        'discount_percent' => $discount_percent,
        'original_price' => $base_price,
        'discounted_price' => $discounted_price,
        'active_price' => $active_price,
        'discount_start_time' => $start_ts !== false ? date('Y-m-d H:i:s', $start_ts) : null,
        'discount_end_time' => $end_ts !== false ? date('Y-m-d H:i:s', $end_ts) : null,
        'discount_start_ts' => $start_ts !== false ? $start_ts : null,
        'discount_end_ts' => $end_ts !== false ? $end_ts : null,
    ];
}

/** Redirect after an admin POST using HTTP 303 PRG and session flash messages. */
function admin_prg_redirect(string $flash_key, string $success = '', string $error = '', string $fallback_url = ''): void {
    if ($success !== '') {
        $_SESSION[$flash_key . '_success'] = $success;
    }
    if ($error !== '') {
        $_SESSION[$flash_key . '_error'] = $error;
    }
    $target = $fallback_url !== '' ? $fallback_url : (string)($_SERVER['REQUEST_URI'] ?? '');
    if ($target === '' || preg_match('#^(?:https?:)?//#i', $target) || str_contains($target, "\r") || str_contains($target, "\n")) {
        $target = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'dashboard'));
    }
    header('Location: ' . $target, true, 303);
    exit;
}

/** Supported country catalog (198 countries) sourced from centralized components/components/countries.php. */
function get_country_currency_catalog(): array {
    static $catalog = null;
    if ($catalog !== null) return $catalog;
    $liveRoot    = '/home/sites/31a/f/ff536b85a5';
    $centralRoot = is_file($liveRoot . '/.env') ? $liveRoot : dirname(__DIR__, 2);
    $path        = $centralRoot . '/components/components/countries.php';
    if (is_file($path)) {
        require_once $path;
        if (function_exists('dameos_country_currency_catalog')) {
            $catalog = dameos_country_currency_catalog();
            return $catalog;
        }
    }
    $catalog = [
        'PK' => ['name' => 'Pakistan', 'currency' => 'PKR', 'currency_name' => 'Pakistani Rupee', 'symbol' => 'Rs.', 'region' => 'Asia'],
        'US' => ['name' => 'United States', 'currency' => 'USD', 'currency_name' => 'US Dollar', 'symbol' => '$', 'region' => 'Americas'],
    ];
    return $catalog;
}

/** Detect visitor's country code from IP once per session (via edge header or TLS-verified lookup). */
function detect_ip_country_code(): string {
    if (!empty($_SESSION['_ip_detected_country'])) {
        return (string)$_SESSION['_ip_detected_country'];
    }
    $catalog = get_country_currency_catalog();
    $code = '';
    $cf_cc = strtoupper(trim((string)($_SERVER['HTTP_CF_IPCOUNTRY'] ?? '')));
    if (strlen($cf_cc) === 2 && isset($catalog[$cf_cc])) {
        $code = $cf_cc;
    } elseif (function_exists('resolve_ip_geo')) {
        $geo = resolve_ip_geo(client_ip_address());
        $label = (string)($geo['country'] ?? '');
        if ($label !== '') {
            foreach ($catalog as $cc => $meta) {
                if (strcasecmp($meta['name'], $label) === 0) {
                    $code = $cc;
                    break;
                }
            }
        }
    }
    $detected = $code !== '' ? $code : 'PK';
    $_SESSION['_ip_detected_country'] = $detected;
    return $detected;
}

/** Default currencies seeded in memory until admin saves custom settings. */
function default_currencies_config(): array {
    return [
        ['code' => 'PKR', 'name' => 'Pakistani Rupee', 'symbol' => 'Rs.', 'rate' => 1.0, 'enabled' => 1, 'is_base' => 1, 'auto_rate' => 0],
        ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'rate' => 0.0036, 'enabled' => 1, 'is_base' => 0, 'auto_rate' => 1],
        ['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'rate' => 0.0033, 'enabled' => 1, 'is_base' => 0, 'auto_rate' => 1],
        ['code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'rate' => 0.0028, 'enabled' => 1, 'is_base' => 0, 'auto_rate' => 1],
        ['code' => 'AED', 'name' => 'UAE Dirham', 'symbol' => 'AED', 'rate' => 0.0132, 'enabled' => 1, 'is_base' => 0, 'auto_rate' => 1],
        ['code' => 'SAR', 'name' => 'Saudi Riyal', 'symbol' => 'SAR', 'rate' => 0.0135, 'enabled' => 1, 'is_base' => 0, 'auto_rate' => 1],
    ];
}

/** Load configured currencies from the settings table. */
function get_currencies_config(): array {
    $raw = (string)get_setting('currencies_config', '');
    $decoded = $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($decoded) || empty($decoded)) {
        return default_currencies_config();
    }
    $clean = [];
    $has_base = false;
    foreach ($decoded as $row) {
        if (!is_array($row)) continue;
        $code = strtoupper(preg_replace('/[^A-Z]/i', '', (string)($row['code'] ?? '')));
        if (strlen($code) !== 3) continue;
        $is_base = !empty($row['is_base']) ? 1 : 0;
        if ($is_base) $has_base = true;
        $rate = $is_base ? 1.0 : max(0.000001, (float)($row['rate'] ?? 1.0));
        $clean[] = [
            'code' => $code,
            'name' => trim((string)($row['name'] ?? $code)),
            'symbol' => trim((string)($row['symbol'] ?? $code)),
            'rate' => $rate,
            'enabled' => $is_base ? 1 : (!empty($row['enabled']) ? 1 : 0),
            'is_base' => $is_base,
            'auto_rate' => $is_base ? 0 : (!empty($row['auto_rate']) ? 1 : 0),
        ];
    }
    if (empty($clean)) return default_currencies_config();
    if (!$has_base) {
        $clean[0]['is_base'] = 1;
        $clean[0]['enabled'] = 1;
        $clean[0]['rate'] = 1.0;
        $clean[0]['auto_rate'] = 0;
    }
    return $clean;
}

/** Return only enabled currencies indexed by uppercase ISO code. */
function get_enabled_currencies(): array {
    $out = [];
    foreach (get_currencies_config() as $row) {
        if (!empty($row['enabled'])) {
            $out[$row['code']] = $row;
        }
    }
    return $out;
}

/** Return the base currency row (default PKR). */
function get_base_currency(): array {
    foreach (get_currencies_config() as $row) {
        if (!empty($row['is_base'])) return $row;
    }
    return ['code' => 'PKR', 'name' => 'Pakistani Rupee', 'symbol' => 'Rs.', 'rate' => 1.0, 'enabled' => 1, 'is_base' => 1, 'auto_rate' => 0];
}

/** Fetch live FX conversion rates from open.er-api.com (TLS verified, strict timeouts). */
function fetch_live_currency_rates(string $base_code = 'PKR'): array {
    $base_code = strtoupper(preg_replace('/[^A-Z]/i', '', $base_code));
    if (strlen($base_code) !== 3) {
        return ['success' => false, 'error' => 'Invalid base currency code.', 'rates' => []];
    }
    $url = 'https://open.er-api.com/v6/latest/' . rawurlencode($base_code);
    $body = false;
    $http_code = 0;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err = curl_error($ch);
        curl_close($ch);
        if ($body === false || $http_code !== 200) {
            error_log('Live FX fetch failed: HTTP ' . $http_code . ' ' . $curl_err);
            return ['success' => false, 'error' => 'Could not fetch live exchange rates right now.', 'rates' => []];
        }
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'method' => 'GET']]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            return ['success' => false, 'error' => 'Could not fetch live exchange rates (cURL unavailable).', 'rates' => []];
        }
    }

    $data = json_decode((string)$body, true);
    if (!is_array($data) || ($data['result'] ?? '') !== 'success' || !is_array($data['rates'] ?? null)) {
        return ['success' => false, 'error' => 'Invalid response from exchange rate provider.', 'rates' => []];
    }

    $rates = [];
    foreach ($data['rates'] as $code => $val) {
        $c = strtoupper(trim((string)$code));
        if (strlen($c) === 3 && is_numeric($val) && (float)$val > 0) {
            $rates[$c] = (float)$val;
        }
    }
    return ['success' => true, 'rates' => $rates, 'updated_at' => gmdate('Y-m-d H:i:s') . ' UTC'];
}

/** Load configured tax rates from the settings table. */
function get_tax_rates_config(): array {
    $raw = (string)get_setting('tax_rates_config', '');
    $decoded = $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($decoded)) return [];
    $clean = [];
    foreach ($decoded as $row) {
        if (!is_array($row)) continue;
        $cc = strtoupper(preg_replace('/[^A-Z]/i', '', (string)($row['country_code'] ?? '')));
        if (strlen($cc) !== 2) continue;
        $rate = max(0.0, min(100.0, (float)($row['rate_percent'] ?? 0)));
        $clean[] = [
            'country_code' => $cc,
            'country_name' => trim((string)($row['country_name'] ?? $cc)),
            'tax_name' => trim((string)($row['tax_name'] ?? 'Tax')),
            'rate_percent' => $rate,
            'enabled' => !empty($row['enabled']) ? 1 : 0,
        ];
    }
    return $clean;
}

/** Return applicable enabled tax rule for a country code, or null. */
function get_applicable_tax(?string $country_code = null): ?array {
    $cc = strtoupper(trim((string)($country_code ?? get_active_country_code())));
    if (strlen($cc) !== 2) return null;
    foreach (get_tax_rates_config() as $row) {
        if (!empty($row['enabled']) && $row['country_code'] === $cc && $row['rate_percent'] > 0) {
            return $row;
        }
    }
    return null;
}

/** Resolve visitor's selected country code (URL prefix -> session -> cookie -> default PK). */
function get_active_country_code(): string {
    $catalog = get_country_currency_catalog();
    $url_cc = strtoupper(trim((string)($_GET['country_code'] ?? '')));
    if (strlen($url_cc) === 2 && isset($catalog[$url_cc])) {
        return $url_cc;
    }
    $sess_cc = strtoupper(trim((string)($_SESSION['user_country'] ?? '')));
    if (strlen($sess_cc) === 2 && isset($catalog[$sess_cc])) {
        return $sess_cc;
    }
    $cookie_cc = strtoupper(trim((string)($_COOKIE['dameosai_country'] ?? '')));
    if (strlen($cookie_cc) === 2 && isset($catalog[$cookie_cc])) {
        return $cookie_cc;
    }
    return detect_ip_country_code();
}

/** Resolve visitor's active currency row (session -> cookie -> URL/IP country default -> base). */
function get_active_currency(): array {
    $enabled = get_enabled_currencies();
    $base = get_base_currency();
    $sess_cur = strtoupper(trim((string)($_SESSION['user_currency'] ?? '')));
    if ($sess_cur !== '' && isset($enabled[$sess_cur])) {
        return $enabled[$sess_cur];
    }
    $cookie_cur = strtoupper(trim((string)($_COOKIE['dameosai_currency'] ?? '')));
    if ($cookie_cur !== '' && isset($enabled[$cookie_cur])) {
        return $enabled[$cookie_cur];
    }
    $active_cc = get_active_country_code();
    $catalog = get_country_currency_catalog();
    if ($active_cc !== '' && isset($catalog[$active_cc])) {
        $mapped = $catalog[$active_cc]['currency'];
        if (isset($enabled[$mapped])) {
            return $enabled[$mapped];
        }
    }
    return $enabled[$base['code']] ?? $base;
}

/** Convert an amount from the store base currency to the active (or given) currency. */
function convert_price_from_base(float $amount, ?string $currency_code = null): float {
    $enabled = get_enabled_currencies();
    $cur = ($currency_code !== null && isset($enabled[strtoupper($currency_code)]))
        ? $enabled[strtoupper($currency_code)]
        : get_active_currency();
    if (!empty($cur['is_base'])) {
        return $amount;
    }
    return $amount * (float)($cur['rate'] ?? 1.0);
}

/** Format an amount stored in the base currency into the active (or given) display currency. */
function format_price(float $base_amount, ?string $currency_code = null): string {
    $enabled = get_enabled_currencies();
    $cur = ($currency_code !== null && isset($enabled[strtoupper($currency_code)]))
        ? $enabled[strtoupper($currency_code)]
        : get_active_currency();
    $converted = !empty($cur['is_base']) ? $base_amount : ($base_amount * (float)($cur['rate'] ?? 1.0));
    $decimals = in_array($cur['code'], ['PKR', 'INR', 'JPY', 'KRW'], true) ? 0 : 2;
    if ($converted >= 100 && $decimals === 2 && abs($converted - round($converted)) < 0.005) {
        $decimals = 0;
    }
    return $cur['symbol'] . ' ' . number_format($converted, $decimals);
}

/** Build a public URL prefixed with the active lowercase country code (e.g. /pk/projects). */
function localized_app_url(string $path = '', ?string $country_code = null): string {
    $base = app_base_url();
    $cc = strtolower(trim((string)($country_code ?? get_active_country_code())));
    if (!preg_match('/^[a-z]{2}$/', $cc)) {
        $cc = 'pk';
    }
    $clean_path = ltrim($path, '/');
    if ($clean_path === '' || strtolower($clean_path) === 'index' || strtolower($clean_path) === 'index.php') {
        return $base . $cc . '/';
    }
    return $base . $cc . '/' . $clean_path;
}

/**
 * Format a frozen order amount in the exact currency it was purchased in (never re-converted).
 */
function format_order_amount(float $amount, ?string $currency_code = null): string {
    $code = strtoupper(trim((string)($currency_code ?: 'PKR')));
    if (strlen($code) !== 3) {
        $code = 'PKR';
    }
    $symbol = $code;
    foreach (get_currencies_config() as $row) {
        if ($row['code'] === $code) {
            $symbol = $row['symbol'] ?: $code;
            break;
        }
    }
    if ($symbol === $code && $code === 'PKR') $symbol = 'Rs.';
    if ($symbol === $code && $code === 'USD') $symbol = '$';
    if ($symbol === $code && $code === 'EUR') $symbol = '€';
    if ($symbol === $code && $code === 'GBP') $symbol = '£';
    $decimals = in_array($code, ['PKR', 'INR', 'JPY', 'KRW'], true) ? 0 : 2;
    if ($amount >= 100 && $decimals === 2 && abs($amount - round($amount)) < 0.005) {
        $decimals = 0;
    }
    return $symbol . ' ' . number_format($amount, $decimals);
}

/**
 * Safely add missing columns for discount start date, order currency/tax freezing, and user locale.
 * Runs at most once per version per session using read-only SHOW COLUMNS checks before ALTER TABLE.
 */
function ensure_locale_currency_schema(PDO $pdo): void {
    $schema_version = '2026-12-29-locale-v2';
    if (isset($_SESSION['_locale_schema_ver']) && $_SESSION['_locale_schema_ver'] === $schema_version) {
        return;
    }
    $migrations = [
        'services' => [
            'discount_start_time' => "ALTER TABLE `services` ADD COLUMN `discount_start_time` DATETIME DEFAULT NULL AFTER `discounted_price`",
            'discount_is_free' => "ALTER TABLE `services` ADD COLUMN `discount_is_free` TINYINT(1) NOT NULL DEFAULT 0 AFTER `discount_end_time`",
        ],
        'orders' => [
            'currency_code' => "ALTER TABLE `orders` ADD COLUMN `currency_code` VARCHAR(10) NOT NULL DEFAULT 'PKR' AFTER `grand_total`",
            'country_code' => "ALTER TABLE `orders` ADD COLUMN `country_code` VARCHAR(10) NOT NULL DEFAULT 'PK' AFTER `currency_code`",
            'exchange_rate' => "ALTER TABLE `orders` ADD COLUMN `exchange_rate` DECIMAL(14,6) NOT NULL DEFAULT 1.000000 AFTER `country_code`",
            'tax_name' => "ALTER TABLE `orders` ADD COLUMN `tax_name` VARCHAR(60) DEFAULT NULL AFTER `exchange_rate`",
            'tax_rate' => "ALTER TABLE `orders` ADD COLUMN `tax_rate` DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER `tax_name`",
            'tax_amount' => "ALTER TABLE `orders` ADD COLUMN `tax_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `tax_rate`",
            'subtotal_base' => "ALTER TABLE `orders` ADD COLUMN `subtotal_base` DECIMAL(12,2) DEFAULT NULL AFTER `tax_amount`",
        ],
        'users' => [
            'country_code' => "ALTER TABLE `users` ADD COLUMN `country_code` VARCHAR(10) NOT NULL DEFAULT 'PK'",
            'currency_code' => "ALTER TABLE `users` ADD COLUMN `currency_code` VARCHAR(10) NOT NULL DEFAULT 'PKR'",
        ],
    ];
    try {
        foreach ($migrations as $table => $cols) {
            foreach ($cols as $col => $sql) {
                $chk = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($col));
                if ($chk && !$chk->fetch(PDO::FETCH_ASSOC)) {
                    $pdo->exec($sql);
                }
            }
        }
        $_SESSION['_locale_schema_ver'] = $schema_version;
    } catch (PDOException $e) {
        error_log('Locale/currency schema migration skipped: ' . $e->getMessage());
    }
}

/** Lightweight live active visitor counter (5-minute window, hashed IP+UA, zero DDL). */
function get_live_visitor_count(): int {
    $window_seconds = 300;
    $now = time();
    $file = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'dameosai_live_visitors.json';
    $visitor_hash = substr(hash('sha256', client_ip_address() . '|' . (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16);

    $data = [];
    $fp = @fopen($file, 'c+');
    if (!$fp) {
        return 1;
    }
    if (@flock($fp, LOCK_EX)) {
        $raw = stream_get_contents($fp);
        $decoded = $raw !== false && $raw !== '' ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            foreach ($decoded as $k => $ts) {
                if (is_string($k) && is_numeric($ts) && ($now - (int)$ts) <= $window_seconds) {
                    $data[$k] = (int)$ts;
                }
            }
        }
        $data[$visitor_hash] = $now;
        @ftruncate($fp, 0);
        @rewind($fp);
        @fwrite($fp, json_encode($data));
        @fflush($fp);
        @flock($fp, LOCK_UN);
    }
    @fclose($fp);
    return max(1, count($data));
}

/** Build a safe, absolute image URL for branded authentication emails. */
function auth_brand_logos(): array {
    $site_name = trim((string)get_setting('site_name', 'Dameosai'));
    if ($site_name === '') {
        $site_name = 'Dameosai';
    }
    return [
        'site_name' => $site_name,
        'favicon' => ltrim((string)get_setting('favicon_path', ''), '/'),
        'logo_light' => ltrim((string)get_setting('logo_path', ''), '/'),
        'logo_dark' => ltrim((string)get_setting('logo_dark_path', ''), '/'),
    ];
}

function auth_email_logo_html(): string {
    $site_name = trim((string)get_setting('site_name', 'Dameosai'));
    if ($site_name === '') {
        $site_name = 'Dameosai';
    }
    $logo_path = trim((string)get_setting('logo_path', ''));
    $site_url = trim((string)($_ENV['SITE_URL'] ?? ''));
    if ($site_url === '') {
        $site_url = app_absolute_url();
    }
    $site_parts = parse_url($site_url);
    if (!is_array($site_parts) || empty($site_parts['host']) || !in_array(strtolower($site_parts['scheme'] ?? ''), ['https', 'http'], true)) {
        $site_url = '';
    }
    $site_url = $site_url !== '' ? rtrim($site_url, '/') . '/' : '';

    if ($logo_path !== '' && !preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|\\\\)#i', $logo_path)) {
        $normalized = str_replace('\\', '/', ltrim($logo_path, '/'));
        $segments = explode('/', $normalized);
        if (!in_array('..', $segments, true) && resolve_upload_path($normalized) !== null) {
            $encoded_path = implode('/', array_map('rawurlencode', $segments));
            $logo_url = $site_url . $encoded_path;
            return '<div style="text-align:center;margin:0 0 24px"><img src="' . h($logo_url) . '" alt="' . h($site_name) . '" style="display:inline-block;max-width:190px;max-height:64px;width:auto;height:auto;object-fit:contain"></div>';
        }
    }

    return '<div style="text-align:center;margin:0 0 24px"><span style="color:#0066ff;font-size:24px;font-weight:700;letter-spacing:.04em">' . h($site_name) . '</span></div>';
}

function auth_mfa_email_html(string $code, string $message = 'Use this 6-digit code to complete your sign-in'): string {
    return '<div style="font-family:Arial,sans-serif;max-width:520px;margin:0 auto;padding:28px;border:1px solid #e2e8f0;border-radius:16px;background:#fff;color:#0a0a0a">'
        . auth_email_logo_html()
        . '<h2 style="font-size:20px">Two-Step Verification</h2><p>' . h($message) . ':</p>'
        . '<div style="font-size:24px;font-weight:bold;background:#f8fafc;color:#0066ff;padding:12px;text-align:center;border-radius:8px;letter-spacing:6px;margin:16px 0">' . h($code) . '</div>'
        . '<p style="color:#64748b">This code is valid for 5 minutes. If you did not request it, secure your account.</p></div>';
}

function get_recaptcha_site_key() {
    $key = get_setting('recaptcha_site_key');
    if (!empty($key)) {
        return $key;
    }
    // Google official test site key fallback for local environments
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false || strpos($host, '[::1]') !== false) {
        return '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI';
    }
    return '';
}

function get_recaptcha_secret_key() {
    $key = get_setting('recaptcha_secret_key');
    if (!empty($key)) {
        return $key;
    }
    // Google official test secret key fallback for local environments
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false || strpos($host, '[::1]') !== false) {
        return '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe';
    }
    return '';
}

function is_recaptcha_enabled($action = null) {
    $master = get_setting('recaptcha_enabled', '1');
    if ($master === '0' || $master === 'false' || $master === 0 || empty($master)) {
        return false;
    }
    $site_key = get_recaptcha_site_key();
    $secret_key = get_recaptcha_secret_key();
    if (empty($site_key) || empty($secret_key)) {
        return false;
    }
    if ($action !== null) {
        $key = 'recaptcha_' . strtolower(str_replace('-', '_', $action));
        $action_enabled = get_setting($key, '1');
        if ($action_enabled === '0' || $action_enabled === 'false' || $action_enabled === 0 || empty($action_enabled)) {
            return false;
        }
    }
    return true;
}

function verify_recaptcha($action = null) {
    if (!is_recaptcha_enabled($action)) {
        return true;
    }

    $secret = get_recaptcha_secret_key();
    if (empty($secret)) {
        return true;
    }

    $response = $_POST['g-recaptcha-response'] ?? '';

    // Never trust spoofable Host or forwarded-IP headers to bypass reCAPTCHA.
    if (empty($response)) {
        return false;
    }
    if (empty($response)) {
        return false;
    }
    
    $url = 'https://www.google.com/recaptcha/api/siteverify';
    $data = [
        'secret' => $secret,
        'response' => $response,
        'remoteip' => $ip
    ];
    
    $result = false;
    $http_status = 200;
    
    // Verify Google's certificate so untrusted endpoints cannot receive the reCAPTCHA secret.
    if (function_exists('curl_init')) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3); // 3 seconds max timeout
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        $result = curl_exec($ch);
        $http_status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    }
    
    // 2. Fallback to stream context file_get_contents if cURL is disabled
    if ($result === false && ini_get('allow_url_fopen')) {
        $options = [
            'http' => [
                'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
                'method'  => 'POST',
                'content' => http_build_query($data),
                'timeout' => 3
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true
            ]
        ];
        $context = stream_context_create($options);
        $result = @file_get_contents($url, false, $context);
    }
    
    // 3. Grace Connection Bypass: If the server cannot reach Google (network down, firewall, DNS timeout),
    // allow legitimate users through so they are not blocked by connectivity issues
    if ($result === false || (int)$http_status !== 200) {
        return true; 
    }
    
    $json = json_decode($result, true);
    if (isset($json['success']) && $json['success'] === true) {
        return true;
    }
    
    // Log reCAPTCHA API verification failure details
    $error_codes = (isset($json['error-codes']) && is_array($json['error-codes'])) ? implode(', ', $json['error-codes']) : 'unknown';
    log_activity('auth', 'reCAPTCHA Verification Failed', [
        'action' => $action,
        'hostname' => $host,
        'ip' => $ip,
        'error_codes' => $error_codes,
        'google_response' => $json
    ]);
    
    // 4. Misconfiguration Grace Bypass: If the API validation returned hostname-mismatch or secret issues
    if (isset($json['error-codes']) && is_array($json['error-codes'])) {
        foreach ($json['error-codes'] as $err) {
            if (in_array($err, ['invalid-input-secret', 'missing-input-secret', 'hostname-mismatch'])) {
                return true;
            }
        }
    }
    
    return false;
}

// 9b. Social Media Login & OAuth Helper Functions
function get_social_providers() {
    global $pdo;
    try {
        $stmt = $pdo->query("SELECT * FROM social_logins ORDER BY id ASC");
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

function get_social_provider($provider) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT * FROM social_logins WHERE provider = ? LIMIT 1");
        $stmt->execute([$provider]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        return false;
    }
}

// 9c. Universal User Session Registration Helper
function login_user_session($user, $exp_duration = 86400, $redirect_url = null) {
    global $pdo, $current_user, $jwt_cookie_name;
    $jwt_cookie_name = 'dameosai_jwt';
    $is_secure_conn = is_https_connection();

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    
    // Register active user in global and session state
    $current_user = $user;
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['dameosai_user'] = $user;
    // Sync user's saved country & currency from DB (falls back to current session/cookie choice)
    $u_cc = strtoupper(trim((string)($user['country_code'] ?? '')));
    $u_cur = strtoupper(trim((string)($user['currency_code'] ?? '')));
    if (strlen($u_cc) === 2 && empty($_SESSION['user_country'])) {
        $_SESSION['user_country'] = $u_cc;
    }
    if (strlen($u_cur) === 3 && empty($_SESSION['user_currency'])) {
        $_SESSION['user_currency'] = $u_cur;
    }
    $user_role = strtolower(trim($user['role'] ?? 'user'));
    if ($user_role === 'admin') {
        $_SESSION['admin_last_activity'] = time();
    }
    
    // Generate new session token
    $session_token = bin2hex(random_bytes(32));
    $_SESSION['user_session_token'] = $session_token;
    
    // IP and User Agent (Cloudflare-aware)
    $user_ip = get_client_ip();
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $login_time = date('Y-m-d H:i:s');
    
    // Record client IP, country/city location, and local timezone cleanly.
    $geo = resolve_ip_geo($user_ip);
    $location = $geo['label'];
    if (!empty($geo['timezone']) && $location !== 'Location unavailable' && $location !== 'Localhost') {
        $location .= ' (' . $geo['timezone'] . ')';
    }
    
    // Device parsing
    $device = 'Unknown Device / Browser';
    if (!empty($user_agent)) {
        $browser = "Unknown Browser";
        if (preg_match('/MSIE/i', $user_agent) && !preg_match('/Opera/i', $user_agent)) { $browser = 'Internet Explorer'; }
        elseif (preg_match('/Firefox/i', $user_agent)) { $browser = 'Mozilla Firefox'; }
        elseif (preg_match('/Chrome/i', $user_agent)) { $browser = 'Google Chrome'; }
        elseif (preg_match('/Safari/i', $user_agent)) { $browser = 'Apple Safari'; }
        elseif (preg_match('/Opera/i', $user_agent)) { $browser = 'Opera'; }
        
        $os = "Unknown OS";
        if (preg_match('/windows|win32/i', $user_agent)) { $os = 'Windows'; }
        elseif (preg_match('/macintosh|mac os x/i', $user_agent)) { $os = 'macOS'; }
        elseif (preg_match('/linux/i', $user_agent)) { $os = 'Linux'; }
        elseif (preg_match('/iphone|ipad/i', $user_agent)) { $os = 'iOS'; }
        elseif (preg_match('/android/i', $user_agent)) { $os = 'Android'; }
        
        $device = "$browser on $os";
    }
    
    // Save to user_sessions
    try {
        $sess_stmt = $pdo->prepare("INSERT INTO user_sessions (user_id, session_token, ip_address, user_agent, device_info, location) VALUES (?, ?, ?, ?, ?, ?)");
        $sess_stmt->execute([$user['id'], $session_token, $user_ip, $user_agent, $device, $location]);
        $_SESSION['user_session_id'] = (int)$pdo->lastInsertId();
    } catch (PDOException $e) {
        if (function_exists('log_auth_event')) {
            log_auth_event('User Session Record Creation Failed', ['User ID' => (string)$user['id']], $e);
        } else {
            log_activity('auth', 'User Session Record Creation Failed', 'User ID: ' . $user['id'] . "\n" . $e->getMessage());
        }
    }
    
    // Generate JWT containing session_token
    $payload = [
        'id' => $user['id'],
        'email' => $user['email'],
        'role' => $user['role'],
        'session_token' => $session_token,
        'exp' => time() + $exp_duration
    ];
    $jwt = generate_jwt($payload);
    
    // Set cookie
    setcookie($jwt_cookie_name, $jwt, [
        'expires' => time() + $exp_duration,
        'path' => '/',
        'domain' => '',
        'secure' => $is_secure_conn,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    
    // Send Login Alert if enabled
    if (isset($user['security_alerts_enabled']) && (int)$user['security_alerts_enabled'] === 1) {
        $subject = "Dameosai Security Alert - New Login Detected";
        $body_html = "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);'>
                <div style='background-color: #0066cc; padding: 24px; text-align: center; color: white;'>
                    <h2 style='margin: 0; font-size: 20px; font-weight: bold;'>Security Notification</h2>
                </div>
                <div style='padding: 24px;'>
                    <p>Dear <strong>" . h($user['name']) . "</strong>,</p>
                    <p>A new login was successfully detected on your Dameosai account. If this was you, you can safely ignore this email.</p>
                    <div style='background-color: #f7fafc; border: 1px solid #edf2f7; border-radius: 8px; padding: 16px; margin: 20px 0; font-family: monospace; font-size: 13px;'>
                        <div><strong>Time:</strong> " . h($login_time) . "</div>
                        <div><strong>IP Address:</strong> " . h($user_ip) . "</div>
                        <div><strong>Location:</strong> " . h($location) . "</div>
                        <div><strong>Device / OS:</strong> " . h($device) . "</div>
                    </div>
                    <p style='color: #718096; font-size: 12px;'>If you did not authorize this login, please change your password immediately to protect your account.</p>
                </div>
                <div style='background-color: #edf2f7; padding: 16px; text-align: center; font-size: 11px; color: #a0aec0;'>
                    &copy; " . date('Y') . " Dameosai. All rights reserved.
                </div>
            </div>
        ";
        $noreply = trim((string)($_ENV['SMTP_USER_NO_REPLY'] ?? ''));
        send_smtp_email($user['email'], $subject, $body_html, $noreply, 'Dameosai Security');
    }

    if (function_exists('log_auth_event')) {
        log_auth_event('User Login Succeeded', [
            'User ID' => (string)$user['id'],
            'Role' => (string)($user['role'] ?? 'user'),
            'Session Duration Seconds' => (string)$exp_duration,
            'Device' => $device,
            'Location' => $location,
        ]);
    } else {
        log_activity('auth', 'User Login Succeeded', 'User ID: ' . $user['id'] . "\nRole: " . ($user['role'] ?? 'user'));
    }
    
    if ($redirect_url) {
        header("Location: " . $redirect_url);
        exit;
    }
}

// 10. Socket-based SMTP Email Sender Helper
function send_smtp_email($to, $subject, $message_body, $from_email, $from_name, &$debug_out = '', $attachments = []) {
    // Lazy-load PHPMailer classes
    require_once __DIR__ . '/PHPMailer/src/Exception.php';
    require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/PHPMailer/src/SMTP.php';

    $smtp_host = trim((string)($_ENV['SMTP_HOST'] ?? ''));
    $smtp_port = (int)($_ENV['SMTP_PORT'] ?? 587);
    $smtp_secure = strtolower(trim((string)($_ENV['SMTP_SECURE'] ?? 'tls')));
    $smtp_user = trim((string)($_ENV['SMTP_USER'] ?? ''));
    $smtp_pass = (string)($_ENV['SMTP_PASS'] ?? '');

    // SMTP_USER / SMTP_PASS are the primary mailbox credentials. SMTP_USER_*
    // values below identify send-as aliases and must not replace the login.
    $sender_profiles = [
        'info@' => 'INFO',
        'services@' => 'SERVICES',
        'promotion@' => 'PROMOTION',
        'internship@' => 'INTERNSHIP',
        'learn@' => 'LEARNING',
        'message@' => 'SUPPORT',
        'support@' => 'SUPPORT',
        'no-reply@' => 'NO_REPLY',
    ];
    $normalized_from = strtolower(trim((string)$from_email));
    $sender_profile = null;
    foreach ($sender_profiles as $local_part => $profile) {
        $sender_key = 'SMTP_USER_' . $profile;
        $configured_sender = strtolower(trim((string)($_ENV[$sender_key] ?? '')));
        if (str_starts_with($normalized_from, $local_part)
            || ($configured_sender !== '' && $normalized_from === $configured_sender)) {
            $sender_profile = $profile;
            break;
        }
    }

    if ($sender_profile !== null) {
        $profile_user = trim((string)($_ENV['SMTP_LOGIN_' . $sender_profile] ?? ''));
        $profile_pass = (string)($_ENV['SMTP_PASS_' . $sender_profile] ?? '');
        if ($profile_user !== '' && trim($profile_pass) !== '') {
            $smtp_user = $profile_user;
            $smtp_pass = $profile_pass;
        }
    }

    // Google displays app passwords in groups for readability; whitespace is
    // formatting only and must not be sent as part of the SMTP credential.
    if (strcasecmp($smtp_host, 'smtp.gmail.com') === 0) {
        $smtp_pass = preg_replace('/\s+/', '', $smtp_pass);
    }

    if ($smtp_host === '' || $smtp_user === '' || $smtp_pass === '') {
        $debug_out .= "Email delivery is not configured. Set SMTP_HOST, SMTP_USER, and SMTP_PASS in the local environment.\n";
        error_log('Email delivery skipped because SMTP configuration is incomplete.');
        return false;
    }

    if ($smtp_port < 1 || $smtp_port > 65535 || !in_array($smtp_secure, ['tls', 'starttls', 'ssl', 'smtps'], true)) {
        throw new RuntimeException('The SMTP port or encryption mode is invalid (TLS/SSL required).');
    }

    // Determine dynamic From email based on mapped environment variables
    $final_from_email = trim((string)$from_email);
    $sender_env_key = $sender_profile !== null ? 'SMTP_USER_' . $sender_profile : '';
    if ($sender_env_key !== '' && !empty($_ENV[$sender_env_key])) {
        $final_from_email = trim((string)$_ENV[$sender_env_key]);
    }

    if ($final_from_email === '' || !filter_var($final_from_email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('The configured SMTP sender address is missing or invalid.');
    }

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        // Server settings
        $mail->isSMTP();
        $mail->Host       = $smtp_host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp_user;
        $mail->Password   = $smtp_pass;
        $mail->SMTPSecure = in_array($smtp_secure, ['tls', 'starttls'], true)
            ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS
            : (in_array($smtp_secure, ['ssl', 'smtps'], true)
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : '');
        $mail->Port       = $smtp_port;
        $mail->CharSet    = 'UTF-8';

        // Debug output configuration
        $mail->SMTPDebug  = 0;
        $mail->Debugoutput = function($str, $level) use (&$debug_out) {
            $debug_out .= trim($str) . "\n";
        };

        // Recipients
        $mail->setFrom($final_from_email, $from_name);
        // Keep the SMTP envelope aligned with the authenticated primary mailbox;
        // the visible From address can still be one of its configured aliases.
        $mail->Sender = $smtp_user;
        $mail->addAddress($to);
        $mail->addReplyTo($final_from_email, $from_name);

        // Attachments
        if (!empty($attachments)) {
            foreach ($attachments as $file_path) {
                if (file_exists($file_path)) {
                    $mail->addAttachment($file_path);
                }
            }
        }

        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $message_body;

        $mail->send();
        return true;
    } catch (\Throwable $e) {
        // Keep the transport reason in the server log while returning a generic
        // exception to callers; never return SMTP replies or credentials to users.
        $diagnostic = isset($mail) && $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
        $diagnostic = preg_replace('/[\r\n]+/', ' ', (string)$diagnostic);
        error_log('Email delivery failed' . ($sender_profile ? ' for ' . strtolower($sender_profile) : '') . ': ' . $diagnostic);
        $debug_out .= 'SMTP delivery failed. See the server PHP error log for the transport reason. ';
        throw new RuntimeException('Email delivery failed.', 0, $e);
    }
}

/**
 * Log activity in both the database and local log files
 * @param string $log_type 'email', 'auth', 'system', etc.
 * @param string $action Summary of the action
 * @param string|array $details Detailed text or structure
 */
function log_activity($log_type, $action, $details = '') {
    global $pdo, $current_user;
    
    // Normalize details array/json
    if (is_array($details)) {
        $details_str = json_encode($details, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    } else {
        $details_str = (string)$details;
    }
    
    $ip = get_client_ip();
    $user_id = $current_user['id'] ?? null;
    
    // 1. Write to local log files (Manual Logging)
    try {
        global $central_log_dir, $request_log_file;
        $logs_dir = $central_log_dir;
        if (!is_dir($logs_dir)) @mkdir($logs_dir, 0750, true);
        
        $timestamp = date('Y-m-d H:i:s');
        $username = $current_user['name'] ?? 'System';
        $user_id_str = $user_id ? "User ID: $user_id" : "Session: anonymous";
        
        $safe_action = str_replace(["\r", "\n"], ' ', (string)$action);
        $safe_username = str_replace(["\r", "\n"], ' ', (string)$username);
        $safe_ip = str_replace(["\r", "\n"], ' ', (string)$ip);
        $safe_details = str_replace(["\r", "\n"], ' ', $details_str);

        $log_entry = "[$timestamp] [IP: $safe_ip] [$user_id_str] ($safe_username) ACTION: $safe_action\n";
        if (!empty($safe_details)) {
            $log_entry .= "DETAILS: $safe_details\n";
        }
        $log_entry .= str_repeat('-', 80) . "\n";
        
        if (@file_put_contents($logs_dir . DIRECTORY_SEPARATOR . $request_log_file, $log_entry, FILE_APPEND | LOCK_EX) === false) {
            error_log('Activity log write failed for ' . $request_log_file . '.');
        }
    } catch (Exception $file_ex) {
        // Fallback silently if file writing fails
    }
    
    // 2. Save to MySQL database
    try {
        $stmt = $pdo->prepare("INSERT INTO activity_logs (log_type, action, details, ip_address, user_id) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$log_type, $action, $details_str, $ip, $user_id]);
        return true;
    } catch (PDOException $db_ex) {
        error_log('Activity log database insert failed: ' . $db_ex->getCode());
        return false;
    }
}

// Record every dynamic PHP module request, even when it has no explicit action log.
register_shutdown_function(static function (): void {
    $path = (string)(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) ?: '');
    $is_ajax = isset($_GET['ajax'])
        || strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    if ($path === '' || str_ends_with(strtolower($path), '.log') || $is_ajax) return;
    log_activity('system', 'Module Request', [
        'Module' => basename($path),
        'Path' => $path,
        'Method' => strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')),
        'HTTP Status' => http_response_code() ?: 200,
    ]);
});

/**
 * Generate clean URL slugs from text
 */
function slugify($text) {
    // replace non letter or digits by -
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    // remove unwanted characters
    $text = preg_replace('~[^-\w]+~', '', $text);
    // trim
    $text = trim($text, '-');
    // remove duplicate -
    $text = preg_replace('~-+~', '-', $text);
    // lowercase
    $text = strtolower($text);
    if (empty($text)) {
        return 'n-a';
    }
    return $text;
}
/**
 * Generate a unique random User ID in the format 'dai' + 4 alphanumeric characters/digits
 */
function generate_user_id($pdo) {
    do {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyz';
        $random_suffix = '';
        for ($i = 0; $i < 4; $i++) {
            $random_suffix .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $id = 'dai' . $random_suffix;
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $exists = $stmt->fetchColumn() > 0;
    } while ($exists);
    return $id;
}

/**
 * Retrieve all project categories
 */
function get_project_categories($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM project_categories ORDER BY name ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Retrieve all tech stacks
 */
function get_project_stacks($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM project_stacks ORDER BY name ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Generate a printable standalone HTML invoice file for an order
 * Returns the absolute filepath on disk, or null on failure.
 */
function invoice_template_config(PDO $pdo): array {
    $defaults = [
        'brand_mode' => 'both', // 'both' | 'logo' | 'name'
        'logo_path' => '',
        'logo_width' => '110',
        'company_name' => 'DAMEOSAI',
        'tagline' => app_absolute_url(),
        'document_title_unpaid' => 'ORDER INVOICE',
        'document_title_paid' => 'PAYMENT RECEIPT',
        'invoice_prefix' => 'INV-',
        'currency_label' => 'Rs.',
        'support_email' => trim((string)($_ENV['SMTP_USER_SUPPORT'] ?? $_ENV['SMTP_USER'] ?? '')),
        'support_phone' => '',
        'address' => '',
        'tax_id' => '',
        'accent_color' => '#0066cc',
        'terms_note' => 'All digital orders are subject to license verification terms.',
        'footer_note' => 'Thank you for your purchase with Dameosai!',
        'footer_align' => 'left', // 'left' | 'center' | 'right'
        'footer_image_path' => '',
        'footer_image_width' => '90',
        'show_customer_email' => '1',
        'show_payment_ref' => '1',
        'show_category' => '1',
        'show_terms' => '1',
        'custom_html_enabled' => '0',
        'custom_html' => '',
    ];
    $allow_empty = ['logo_path', 'support_phone', 'address', 'tax_id', 'terms_note', 'footer_image_path', 'custom_html'];
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'invoice_template_config' LIMIT 1");
        $stmt->execute();
        $saved = json_decode((string)$stmt->fetchColumn(), true);
        if (is_array($saved)) {
            foreach ($defaults as $k => $v) {
                if (isset($saved[$k]) && (is_string($saved[$k]) || is_numeric($saved[$k]))) {
                    $val = trim((string)$saved[$k]);
                    if (in_array($k, $allow_empty, true) || $val !== '') {
                        $defaults[$k] = $val;
                    }
                }
            }
        }
    } catch (Throwable $e) {
        // Use defaults if setting is not yet saved
    }
    if (!in_array($defaults['brand_mode'], ['both', 'logo', 'name'], true)) {
        $defaults['brand_mode'] = 'both';
    }
    if (!in_array($defaults['footer_align'], ['left', 'center', 'right'], true)) {
        $defaults['footer_align'] = 'left';
    }
    $fiw = (int)$defaults['footer_image_width'];
    $defaults['footer_image_width'] = (string)max(40, min(240, $fiw > 0 ? $fiw : 90));
    $lw = (int)$defaults['logo_width'];
    $defaults['logo_width'] = (string)max(60, min(220, $lw > 0 ? $lw : 110));
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $defaults['accent_color'])) {
        $defaults['accent_color'] = '#0066cc';
    }
    foreach (['show_customer_email', 'show_payment_ref', 'show_category', 'show_terms', 'custom_html_enabled'] as $flag) {
        $defaults[$flag] = ($defaults[$flag] === '1') ? '1' : '0';
    }
    return $defaults;
}

function pdf_prepare_logo_jpeg(string $abs_path): ?array {
    if ($abs_path === '' || !is_file($abs_path)) return null;
    $info = @getimagesize($abs_path);
    if (!$info || empty($info[0]) || empty($info[1])) return null;
    $mime = strtolower((string)($info['mime'] ?? ''));
    if ($mime === 'image/jpeg' || $mime === 'image/jpg') {
        $bytes = @file_get_contents($abs_path);
        return ($bytes !== false && $bytes !== '') ? ['data' => $bytes, 'w' => (int)$info[0], 'h' => (int)$info[1]] : null;
    }
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
        return null;
    }
    $src = match ($mime) {
        'image/png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($abs_path) : false,
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($abs_path) : false,
        'image/gif' => function_exists('imagecreatefromgif') ? @imagecreatefromgif($abs_path) : false,
        default => false,
    };
    if (!$src) return null;
    $w = imagesx($src);
    $h = imagesy($src);
    $canvas = imagecreatetruecolor($w, $h);
    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefilledrectangle($canvas, 0, 0, $w, $h, $white);
    imagealphablending($canvas, true);
    imagecopy($canvas, $src, 0, 0, 0, 0, $w, $h);
    ob_start();
    imagejpeg($canvas, null, 92);
    $bytes = ob_get_clean();
    imagedestroy($src);
    imagedestroy($canvas);
    return ($bytes !== false && $bytes !== '') ? ['data' => $bytes, 'w' => $w, 'h' => $h] : null;
}

function format_order_payment_method_label(?string $payment_method): string {
    $pm = strtolower(trim((string)$payment_method));
    return match ($pm) {
        'gateway', 'rapid', 'rapid_gateway', 'rapidgateway' => 'Rapid Gateway',
        'alfa', 'alfalah', 'alfa_gateway', 'apg' => 'Alfa Payment Gateway (Bank Alfalah)',
        '', 'bank', 'bank_transfer' => 'Direct Bank Transfer',
        default => ucwords(str_replace(['_', '-'], ' ', $pm)),
    };
}

/**
 * Minimal zero-dependency PDF 1.4 writer for crisp A4 invoices/receipts.
 */
function pdf_escape_text(string $text): string {
    $ascii = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
    if ($ascii === false) {
        $ascii = preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? '';
    }
    return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $ascii);
}

function generate_order_invoice_file($pdo, $order_identifier) {
    try {
        $stmt = $pdo->prepare("
            SELECT o.*, u.name as user_name, u.email as user_email
            FROM orders o
            LEFT JOIN users u ON o.user_id = u.id
            WHERE o.id = ? OR o.order_no = ?
            LIMIT 1
        ");
        $stmt->execute([$order_identifier, $order_identifier]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) return null;

        $items_stmt = $pdo->prepare("
            SELECT oi.*, s.title as product_title, s.category as product_category
            FROM order_items oi
            LEFT JOIN services s ON oi.service_id = s.id
            WHERE oi.order_id = ?
        ");
        $items_stmt->execute([$order['id']]);
        $items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);

        $invoices_dir = rtrim(upload_subdir('invoices'), '/\\');
        if (!is_dir($invoices_dir)) {
            @mkdir($invoices_dir, 0755, true);
        }
        $safe_order_no = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$order['order_no']);
        $file_path = $invoices_dir . '/invoice_' . $safe_order_no . '.pdf';

        $status_raw = (string)($order['status'] ?? 'Pending');
        $status_lower = strtolower($status_raw);
        $is_paid = in_array($status_lower, ['approved', 'completed', 'paid'], true);
        $is_failed = in_array($status_lower, ['cancelled', 'rejected', 'payment failed'], true);

        // RGB colors (0..1)
        $accent_r = $is_paid ? '0.02' : ($is_failed ? '0.86' : '0.85');
        $accent_g = $is_paid ? '0.59' : ($is_failed ? '0.15' : '0.47');
        $accent_b = $is_paid ? '0.41' : ($is_failed ? '0.15' : '0.02');
        $payment_label = format_order_payment_method_label($order['payment_method'] ?? 'bank');
        $payment_ref = trim((string)($order['payment_reference'] ?? ''));
        $doc_title = $is_paid ? 'PAYMENT RECEIPT' : 'ORDER INVOICE';
        $inv_date = !empty($order['created_at']) ? date('d M Y, h:i A', strtotime((string)$order['created_at'])) : date('d M Y, h:i A');

        // Build PDF content stream (A4: 595 x 842 pt)
        $ops = [];
        $draw_text = static function (string $font, int $size, float $x, float $y, string $text, string $rgb = '0.06 0.09 0.16') use (&$ops): void {
            $ops[] = "BT {$rgb} rg /{$font} {$size} Tf 1 0 0 1 {$x} {$y} Tm (" . pdf_escape_text($text) . ") Tj ET";
        };
        $draw_rect = static function (float $x, float $y, float $w, float $h, string $fill_rgb) use (&$ops): void {
            $ops[] = "q {$fill_rgb} rg {$x} {$y} {$w} {$h} re f Q";
        };
        $draw_line = static function (float $x1, float $y1, float $x2, float $y2, string $stroke_rgb = '0.89 0.91 0.94', float $lw = 1.0) use (&$ops): void {
            $ops[] = "q {$stroke_rgb} RG {$lw} w {$x1} {$y1} m {$x2} {$y2} l S Q";
        };

        $inv_tpl = invoice_template_config($pdo);
        $brand_mode = $inv_tpl['brand_mode'];
        $doc_title = $is_paid ? $inv_tpl['document_title_paid'] : $inv_tpl['document_title_unpaid'];
        $order_cur_code = strtoupper(trim((string)($order['currency_code'] ?? '')));
        $order_cc_code = strtoupper(trim((string)($order['country_code'] ?? 'PK')));
        $currency_label = ($order_cur_code !== '' && strlen($order_cur_code) === 3)
            ? ($order_cur_code === 'PKR' ? 'Rs.' : $order_cur_code)
            : $inv_tpl['currency_label'];
        $pdf_decimals = in_array($order_cur_code ?: 'PKR', ['PKR', 'INR', 'JPY', 'KRW'], true) ? 0 : 2;
        $invoice_no = $inv_tpl['invoice_prefix'] . $safe_order_no;

        $hex = ltrim($inv_tpl['accent_color'], '#');
        $br = number_format(hexdec(substr($hex, 0, 2)) / 255, 2, '.', '');
        $bg = number_format(hexdec(substr($hex, 2, 2)) / 255, 2, '.', '');
        $bb = number_format(hexdec(substr($hex, 4, 2)) / 255, 2, '.', '');
        $brand_rgb = "{$br} {$bg} {$bb}";

        // Resolve logo for PDF embedding when brand_mode is 'logo' or 'both'
        $pdf_logo = null;
        if ($brand_mode === 'logo' || $brand_mode === 'both') {
            $logo_rel = trim((string)($inv_tpl['logo_path'] ?? ''));
            if ($logo_rel === '') {
                global $logo_path;
                $logo_rel = trim((string)($logo_path ?? ''));
            }
            if ($logo_rel !== '') {
                $logo_abs = resolve_upload_path($logo_rel, 'logo');
                if ($logo_abs !== null) {
                    $pdf_logo = pdf_prepare_logo_jpeg($logo_abs);
                }
            }
        }

        // Top accent bar
        $draw_rect(0, 830, 595, 12, $brand_rgb);

        // Header brand block (Logo only, Name only, or Both)
        $meta_y = 750;
        if ($pdf_logo !== null) {
            $lw = (float)max(60, min(180, (int)$inv_tpl['logo_width']));
            $lh = round($lw * ($pdf_logo['h'] / max(1, $pdf_logo['w'])), 2);
            if ($lh > 46) {
                $lh = 46;
                $lw = round($lh * ($pdf_logo['w'] / max(1, $pdf_logo['h'])), 2);
            }
            $logo_y = 808 - $lh;
            $ops[] = "q {$lw} 0 0 {$lh} 48 {$logo_y} cm /Im1 Do Q";
            if ($brand_mode === 'both') {
                $draw_text('F2', 20, 48 + $lw + 10, $logo_y + ($lh / 2) - 6, $inv_tpl['company_name'], '0.04 0.07 0.12');
            }
            $tagline_y = $logo_y - 14;
            $draw_text('F1', 10, 48, $tagline_y, $inv_tpl['tagline'] . '  |  ' . $doc_title, '0.39 0.45 0.55');
            $meta_y = $tagline_y - 14;
        } else {
            $draw_text('F2', 24, 48, 782, $inv_tpl['company_name'], '0.04 0.07 0.12');
            $draw_text('F1', 10, 48, 764, $inv_tpl['tagline'] . '  |  ' . $doc_title, '0.39 0.45 0.55');
            $meta_y = 750;
        }

        if ($inv_tpl['address'] !== '') {
            $draw_text('F1', 8, 48, $meta_y, substr($inv_tpl['address'], 0, 72), '0.45 0.50 0.58');
            $meta_y -= 11;
        }
        $tax_phone_line = [];
        if ($inv_tpl['tax_id'] !== '') $tax_phone_line[] = 'Tax / NTN: ' . $inv_tpl['tax_id'];
        if ($inv_tpl['support_phone'] !== '') $tax_phone_line[] = 'Phone: ' . $inv_tpl['support_phone'];
        if (!empty($tax_phone_line)) {
            $draw_text('F1', 8, 48, $meta_y, implode('  |  ', $tax_phone_line), '0.45 0.50 0.58');
        }

        // Status badge on right
        $badge_text = strtoupper($status_raw);
        $badge_w = max(84, strlen($badge_text) * 6.8 + 24);
        $badge_x = 547 - $badge_w;
        $draw_rect($badge_x, 774, $badge_w, 22, "{$accent_r} {$accent_g} {$accent_b}");
        $draw_text('F2', 9, $badge_x + 12, 782, $badge_text, '1 1 1');
        $draw_text('F2', 11, 380, 756, $invoice_no, '0.06 0.09 0.16');
        $draw_text('F1', 9, 380, 742, 'Date: ' . $inv_date, '0.39 0.45 0.55');

        $draw_line(48, 720, 547, 720, '0.89 0.91 0.94', 1.2);

        // Customer & Payment metadata
        $draw_text('F2', 8, 48, 698, 'CUSTOMER DETAILS', '0.58 0.64 0.72');
        $draw_text('F2', 11, 48, 682, (string)($order['user_name'] ?? 'Valued Customer'), '0.06 0.09 0.16');
        if ($inv_tpl['show_customer_email'] === '1') {
            $draw_text('F1', 10, 48, 667, (string)($order['user_email'] ?? ''), '0.28 0.33 0.41');
        }

        $draw_text('F2', 8, 320, 698, 'PAYMENT METHOD', '0.58 0.64 0.72');
        $draw_text('F2', 11, 320, 682, $payment_label, '0.06 0.09 0.16');
        $draw_text('F1', 10, 320, 667, 'Status: ' . $status_raw, '0.28 0.33 0.41');
        if ($inv_tpl['show_payment_ref'] === '1' && $payment_ref !== '') {
            $draw_text('F1', 9, 320, 653, 'Ref: ' . substr($payment_ref, 0, 40), '0.39 0.45 0.55');
        }

        // Table Header
        $table_y = 616;
        $draw_rect(48, $table_y - 6, 499, 24, '0.96 0.97 0.98');
        $draw_text('F2', 8, 58, $table_y + 3, 'ITEM DESCRIPTION', '0.39 0.45 0.55');
        $draw_text('F2', 8, 325, $table_y + 3, 'QTY', '0.39 0.45 0.55');
        $draw_text('F2', 8, 385, $table_y + 3, 'UNIT PRICE', '0.39 0.45 0.55');
        $draw_text('F2', 8, 478, $table_y + 3, 'TOTAL', '0.39 0.45 0.55');
        $draw_line(48, $table_y - 6, 547, $table_y - 6, '0.82 0.85 0.89', 1.0);

        $y = $table_y - 28;
        foreach ($items as $item) {
            if ($y < 190) break;
            $title = (string)($item['product_title'] ?? 'Product');
            if (strlen($title) > 44) $title = substr($title, 0, 41) . '...';
            $cat = (string)($item['product_category'] ?? 'Digital');
            $qty = max(1, (int)($item['quantity'] ?? 1));
            $unit_price = (float)($item['price'] ?? 0);
            $line_total = $unit_price * $qty;

            $draw_text('F2', 10, 58, $y, $title, '0.09 0.12 0.18');
            if ($inv_tpl['show_category'] === '1') {
                $draw_text('F1', 8, 58, $y - 12, 'Category: ' . $cat, '0.45 0.50 0.58');
            }
            $draw_text('F1', 10, 330, $y - 2, (string)$qty, '0.28 0.33 0.41');
            $draw_text('F1', 10, 385, $y - 2, $currency_label . ' ' . number_format($unit_price, $pdf_decimals), '0.28 0.33 0.41');
            $draw_text('F2', 10, 470, $y - 2, $currency_label . ' ' . number_format($line_total, $pdf_decimals), '0.06 0.09 0.16');
            $draw_line(48, $y - 22, 547, $y - 22, '0.92 0.94 0.96', 0.8);
            $y -= 36;
        }

        // Totals Block
        $totals_y = max($y - 20, 145);
        $subtotal = (float)($order['subtotal'] ?? $order['grand_total']);
        $discount = (float)($order['discount'] ?? 0);
        $grand_total = (float)($order['grand_total'] ?? 0);

        $draw_text('F1', 10, 355, $totals_y, 'Subtotal:', '0.39 0.45 0.55');
        $draw_text('F1', 10, 465, $totals_y, $currency_label . ' ' . number_format($subtotal, $pdf_decimals), '0.20 0.25 0.33');
        $totals_y -= 18;

        if ($discount > 0) {
            $draw_text('F1', 10, 355, $totals_y, 'Discount:', '0.88 0.11 0.28');
            $draw_text('F1', 10, 465, $totals_y, '-' . $currency_label . ' ' . number_format($discount, $pdf_decimals), '0.88 0.11 0.28');
            $totals_y -= 18;
        }

        $inv_tax_amt = (float)($order['tax_amount'] ?? 0);
        if ($inv_tax_amt > 0) {
            $inv_tax_lbl = trim((string)($order['tax_name'] ?? 'Tax')) . ' (' . rtrim(rtrim(number_format((float)($order['tax_rate'] ?? 0), 2, '.', ''), '0'), '.') . '%):';
            $draw_text('F1', 10, 355, $totals_y, $inv_tax_lbl, '0.39 0.45 0.55');
            $draw_text('F1', 10, 465, $totals_y, $currency_label . ' ' . number_format($inv_tax_amt, $pdf_decimals), '0.20 0.25 0.33');
            $totals_y -= 18;
        }

        $draw_line(350, $totals_y + 10, 547, $totals_y + 10, '0.82 0.85 0.89', 1.2);
        $total_label = $is_paid ? 'Amount Paid:' : 'Grand Total:';
        $draw_text('F2', 12, 355, $totals_y - 6, $total_label, '0.06 0.09 0.16');
        $draw_text('F2', 12, 465, $totals_y - 6, $currency_label . ' ' . number_format($grand_total, $pdf_decimals), $is_paid ? '0.02 0.59 0.41' : '0.00 0.40 0.80');
        $draw_text('F1', 8, 355, $totals_y - 20, 'Region: ' . $order_cc_code . ' | Currency: ' . ($order_cur_code ?: 'PKR'), '0.45 0.50 0.58');

        // Optional Terms Note
        if ($inv_tpl['show_terms'] === '1' && $inv_tpl['terms_note'] !== '') {
            $draw_text('F2', 7, 48, 102, 'TERMS & NOTES', '0.58 0.64 0.72');
            $draw_text('F1', 8, 48, 90, substr($inv_tpl['terms_note'], 0, 110), '0.45 0.50 0.58');
        }

        // Footer (supports optional embedded image & left/center/right alignment)
        $draw_line(48, 92, 547, 92, '0.91 0.93 0.96', 0.8);
        $footer_align = $inv_tpl['footer_align'];
        $pdf_footer_img = null;
        if (!empty($inv_tpl['footer_image_path'])) {
            $fi_abs = resolve_upload_path($inv_tpl['footer_image_path'], 'logo');
            if ($fi_abs !== null) {
                $pdf_footer_img = pdf_prepare_logo_jpeg($fi_abs);
            }
        }
        $draw_aligned_text = static function (string $font, int $size, string $text, float $y, string $rgb, string $align) use ($draw_text): void {
            $est_w = strlen($text) * ($size * 0.50);
            $x = match ($align) {
                'center' => max(48.0, (595.0 - $est_w) / 2.0),
                'right' => max(48.0, 547.0 - $est_w),
                default => 48.0,
            };
            $draw_text($font, $size, $x, $y, $text, $rgb);
        };
        if ($pdf_footer_img !== null) {
            $fw = (float)max(40, min(200, (int)$inv_tpl['footer_image_width']));
            $fh = round($fw * ($pdf_footer_img['h'] / max(1, $pdf_footer_img['w'])), 2);
            if ($fh > 36) {
                $fh = 36;
                $fw = round($fh * ($pdf_footer_img['w'] / max(1, $pdf_footer_img['h'])), 2);
            }
            $fx = match ($footer_align) {
                'center' => round((595.0 - $fw) / 2.0, 2),
                'right' => round(547.0 - $fw, 2),
                default => 48.0,
            };
            $ops[] = "q {$fw} 0 0 {$fh} {$fx} 54 cm /Im2 Do Q";
            $draw_aligned_text('F1', 9, $inv_tpl['footer_note'], 40, '0.45 0.50 0.58', $footer_align);
            $contact_line = 'For support or inquiries, contact ' . $inv_tpl['support_email'];
            if ($inv_tpl['support_phone'] !== '') {
                $contact_line .= '  |  ' . $inv_tpl['support_phone'];
            }
            $draw_aligned_text('F1', 8, $contact_line, 28, '0.58 0.64 0.72', $footer_align);
        } else {
            $draw_aligned_text('F1', 9, $inv_tpl['footer_note'], 68, '0.45 0.50 0.58', $footer_align);
            $contact_line = 'For support or inquiries, contact ' . $inv_tpl['support_email'];
            if ($inv_tpl['support_phone'] !== '') {
                $contact_line .= '  |  ' . $inv_tpl['support_phone'];
            }
            $draw_aligned_text('F1', 8, $contact_line, 54, '0.58 0.64 0.72', $footer_align);
        }

        $stream = implode("\n", $ops);
        $xobj_entries = [];
        $next_obj = 7;
        $objects = [];
        if ($pdf_logo !== null) {
            $logo_obj = $next_obj++;
            $img_data = $pdf_logo['data'];
            $xobj_entries[] = "/Im1 {$logo_obj} 0 R";
            $objects[$logo_obj] = "{$logo_obj} 0 obj\n<< /Type /XObject /Subtype /Image /Width {$pdf_logo['w']} /Height {$pdf_logo['h']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($img_data) . " >>\nstream\n{$img_data}\nendstream\nendobj\n";
        }
        if ($pdf_footer_img !== null) {
            $fimg_obj = $next_obj++;
            $fimg_data = $pdf_footer_img['data'];
            $xobj_entries[] = "/Im2 {$fimg_obj} 0 R";
            $objects[$fimg_obj] = "{$fimg_obj} 0 obj\n<< /Type /XObject /Subtype /Image /Width {$pdf_footer_img['w']} /Height {$pdf_footer_img['h']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($fimg_data) . " >>\nstream\n{$fimg_data}\nendstream\nendobj\n";
        }
        $xobj_resource = !empty($xobj_entries) ? ' /XObject << ' . implode(' ', $xobj_entries) . ' >>' : '';
        $base_objects = [
            1 => "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            2 => "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            3 => "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >>{$xobj_resource} >> /Contents 6 0 R >>\nendobj\n",
            4 => "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
            5 => "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>\nendobj\n",
            6 => "6 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n{$stream}\nendstream\nendobj\n",
        ];
        $objects = $base_objects + $objects;
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $num => $obj) {
            $offsets[$num] = strlen($pdf);
            $pdf .= $obj;
        }
        $xref_offset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref_offset}\n%%EOF";

        file_put_contents($file_path, $pdf);
        return $file_path;
    } catch (Throwable $e) {
        error_log('Invoice PDF generation failed: ' . $e->getMessage());
        return null;
    }
}

// 11. Load Global Settings Array & Maintenance Mode Redirect Check
try {
    $settings_stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $global_settings = $settings_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    $global_settings = [];
}

// Auto-ensure locale, multi-currency, tax, and discount_start_time columns exist (runs once per session)
if (isset($pdo) && $pdo instanceof PDO) {
    ensure_locale_currency_schema($pdo);
}

$db_maintenance = $global_settings['maintenance_mode'] ?? '0';

if ($db_maintenance === '1') {
    $is_admin_user = ($current_user && ($current_user['role'] ?? '') === 'admin');
    $request_uri = $_SERVER['SCRIPT_NAME'] ?? '';
    
    $is_maintenance_page = (strpos($request_uri, 'maintenance.php') !== false);
    $is_admin_area = (strpos($request_uri, '/admin/') !== false);
    $is_auth_area = (strpos($request_uri, '/auth/') !== false);
    $is_asset = (strpos($request_uri, '/assets/') !== false);

    if (!$is_admin_user && !$is_maintenance_page && !$is_admin_area && !$is_auth_area && !$is_asset) {
        header('Location: ' . app_base_url() . 'maintenance');
        exit;
    }
}
