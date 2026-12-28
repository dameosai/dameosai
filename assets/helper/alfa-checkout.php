<?php
require_once dirname(__DIR__, 2) . '/db/config.php';
require_login();
ensure_rapid_gateway_order_columns($pdo);
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
    log_activity('system', 'Alfa Payment Gateway Error', [
        'stage' => 'csrf_or_method',
        'method' => $_SERVER['REQUEST_METHOD'] ?? '',
        'user_id' => $current_user['id'] ?? null,
    ]);
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Alfa Payment Gateway got an error.']);
    exit;
}

$config = alfa_gateway_config($pdo);
$required = ['merchant_id', 'store_id', 'merchant_username', 'merchant_password', 'merchant_hash', 'key1', 'key2'];
$missing = [];
foreach ($required as $key) {
    if (trim((string)($config[$key] ?? '')) === '') {
        $missing[] = $key;
    }
}
if (empty($config['enabled']) || !empty($missing)) {
    log_activity('system', 'Alfa Payment Gateway Error', [
        'stage' => 'configuration',
        'enabled' => !empty($config['enabled']),
        'missing_fields' => $missing,
        'user_id' => $current_user['id'] ?? null,
    ]);
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Alfa Payment Gateway got an error.']);
    exit;
}

// Compute authoritative order amount strictly server-side from cart + services.
$cart_stmt = $pdo->prepare('SELECT c.service_id, c.quantity, s.price FROM cart c JOIN services s ON s.id = c.service_id WHERE c.user_id = ?');
$cart_stmt->execute([$current_user['id']]);
$cart_items = $cart_stmt->fetchAll();
if (!$cart_items) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Your cart is empty.']);
    exit;
}

$subtotal = 0.0;
foreach ($cart_items as $item) {
    $subtotal += max(0.0, (float)$item['price']) * max(1, (int)$item['quantity']);
}
$amount = round($subtotal, 2);
if ($amount <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Alfa Payment Gateway got an error.']);
    exit;
}

$amount_str = number_format($amount, 2, '.', '');
$order_no = generate_unique_order_no($pdo);
$environment = $config['environment'] ?? 'TEST';
$endpoints = alfa_gateway_endpoints($environment);
$app_url = app_absolute_url();

// Must match the exact Return URL registered in the Bank Alfalah APG portal (no extra query string appended).
$return_url = trim((string)($config['return_url'] ?? ''));
if ($return_url === '' || !preg_match('#^https?://#i', $return_url)) {
    $return_url = $app_url . '/checkout';
}

// Step 1: Handshake request (exact PDF V1.1 Page Redirection parameter order, p.22)
$hs_fields = [
    'HS_IsRedirectionRequest' => '1',
    'HS_ChannelId' => (string)$config['channel_id'], // 1001 for Page Redirection
    'HS_ReturnURL' => $return_url,
    'HS_MerchantId' => (string)$config['merchant_id'],
    'HS_StoreId' => (string)$config['store_id'],
    'HS_MerchantHash' => (string)$config['merchant_hash'],
    'HS_MerchantUsername' => (string)$config['merchant_username'],
    'HS_MerchantPassword' => (string)$config['merchant_password'],
    'HS_TransactionReferenceNumber' => $order_no,
];
$hs_pairs = [];
foreach ($hs_fields as $k => $v) {
    $hs_pairs[] = $k . '=' . $v;
}
$hs_fields['HS_RequestHash'] = alfa_gateway_encrypt(implode('&', $hs_pairs), (string)$config['key1'], (string)$config['key2']);

$ch = curl_init($endpoints['handshake']);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
    CURLOPT_POSTFIELDS => http_build_query($hs_fields),
]);
$hs_raw = (string)curl_exec($ch);
$hs_status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$hs_err = curl_error($ch);
curl_close($ch);

$hs_data = json_decode($hs_raw, true);
$auth_token = is_array($hs_data) ? trim((string)($hs_data['AuthToken'] ?? '')) : '';
$hs_success = is_array($hs_data) ? strtolower((string)($hs_data['success'] ?? '')) : '';

if ($hs_err !== '' || $hs_status < 200 || $hs_status >= 300 || $auth_token === '' || $hs_success === 'false') {
    log_activity('system', 'Alfa Payment Gateway Error', [
        'stage' => 'handshake',
        'environment' => $environment,
        'endpoint' => $endpoints['handshake'],
        'merchant_id' => $config['merchant_id'] ?? '',
        'store_id' => $config['store_id'] ?? '',
        'channel_id' => $config['channel_id'] ?? '',
        'return_url' => $return_url,
        'order_no' => $order_no,
        'http_status' => $hs_status,
        'curl_error' => $hs_err,
        'response_body' => substr($hs_raw, 0, 2000),
        'user_id' => $current_user['id'] ?? null,
    ]);
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Alfa Payment Gateway got an error.']);
    exit;
}

// Step 2: Signed Page Redirection SSO payload (exact PDF V1.1 parameter order, pp.24-25)
$redirect_fields = [
    'AuthToken' => $auth_token,
    'ChannelId' => (string)$config['channel_id'], // 1001
    'Currency' => 'PKR',
    'ReturnURL' => $return_url,
    'MerchantId' => (string)$config['merchant_id'],
    'StoreId' => (string)$config['store_id'],
    'MerchantHash' => (string)$config['merchant_hash'],
    'MerchantUsername' => (string)$config['merchant_username'],
    'MerchantPassword' => (string)$config['merchant_password'],
    'TransactionTypeId' => (string)$config['transaction_type_id'], // 3 = Debit/Credit Card
    'TransactionReferenceNumber' => $order_no,
    'TransactionAmount' => $amount_str,
];
$rd_pairs = [];
foreach ($redirect_fields as $k => $v) {
    $rd_pairs[] = $k . '=' . $v;
}
$redirect_fields['RequestHash'] = alfa_gateway_encrypt(implode('&', $rd_pairs), (string)$config['key1'], (string)$config['key2']);

// Step 3: Persist Pending Payment order atomically before redirecting browser
try {
    $pdo->beginTransaction();
    $alfa_country = get_active_country_code();
    $alfa_currency = 'PKR'; // Bank Alfalah APG settles in PKR
    $order_stmt = $pdo->prepare(
        "INSERT INTO orders (user_id, order_no, subtotal, discount, grand_total, currency_code, country_code, exchange_rate, subtotal_base, shipping_address, billing_address, status, payment_method, gateway_session_id)
         VALUES (?, ?, ?, 0, ?, ?, ?, 1.000000, ?, '', '', 'Pending Payment', 'alfa', ?)"
    );
    $order_stmt->execute([$current_user['id'], $order_no, $amount, $amount, $alfa_currency, $alfa_country, $amount, $auth_token]);
    $order_id = (int)$pdo->lastInsertId();

    $item_stmt = $pdo->prepare('INSERT INTO order_items (order_id, service_id, quantity, price) VALUES (?, ?, ?, ?)');
    foreach ($cart_items as $item) {
        $item_stmt->execute([$order_id, (int)$item['service_id'], max(1, (int)$item['quantity']), (float)$item['price']]);
    }
    $pdo->commit();
    send_order_placed_email($pdo, $order_id, 'Alfa Payment Gateway');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    log_activity('system', 'Alfa Payment Gateway Error', [
        'stage' => 'order_insert',
        'order_no' => $order_no,
        'error' => $e->getMessage(),
        'user_id' => $current_user['id'] ?? null,
    ]);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Alfa Payment Gateway got an error.']);
    exit;
}

echo json_encode([
    'success' => true,
    'action_url' => $endpoints['sso'],
    'fields' => $redirect_fields,
    'basket_id' => $order_no,
    'amount' => $amount,
    'environment' => $environment,
]);
