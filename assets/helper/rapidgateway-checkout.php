<?php
require_once dirname(__DIR__, 2) . '/db/config.php';
require_login();
ensure_rapid_gateway_order_columns($pdo);
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
    log_activity('system', 'Rapid Gateway Error', [
        'stage' => 'csrf_or_method',
        'method' => $_SERVER['REQUEST_METHOD'] ?? '',
        'user_id' => $current_user['id'] ?? null,
    ]);
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Rapid Gateway got an error.']);
    exit;
}

$config = rapid_gateway_config($pdo);
if (empty($config['enabled']) || empty($config['client_id']) || empty($config['client_secret']) || empty($config['merchant_id'])) {
    log_activity('system', 'Rapid Gateway Error', [
        'stage' => 'configuration',
        'enabled' => !empty($config['enabled']),
        'has_client_id' => !empty($config['client_id']),
        'has_client_secret' => !empty($config['client_secret']),
        'has_merchant_id' => !empty($config['merchant_id']),
        'user_id' => $current_user['id'] ?? null,
    ]);
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Rapid Gateway got an error.']);
    exit;
}

$cart_stmt = $pdo->prepare('SELECT c.service_id, c.quantity, s.price FROM cart c JOIN services s ON s.id = c.service_id WHERE c.user_id = ?');
$cart_stmt->execute([$current_user['id']]);
$cart_items = $cart_stmt->fetchAll();
if (!$cart_items) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Your cart is empty.']);
    exit;
}

// Compute authoritative amount server-side (never trust client-submitted totals).
$subtotal = 0.0;
foreach ($cart_items as $item) {
    $qty = max(1, (int)$item['quantity']);
    $price = max(0.0, (float)$item['price']);
    $subtotal += $price * $qty;
}
$amount = round($subtotal, 2);
if ($amount <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Rapid Gateway got an error.']);
    exit;
}

// Generate unique, URL-safe BASKET_ID matching site format: orddev + 6 random alphanumeric chars.
$basket = generate_unique_order_no($pdo);
$environment = strtoupper((string)($config['environment'] ?? 'TEST'));
if (!in_array($environment, ['LIVE', 'TEST'], true)) {
    $environment = 'TEST';
}

$raw_mobile = trim((string)($_POST['shipping_phone'] ?? ($current_user['phone'] ?? '')));
$mobile = rapid_gateway_normalize_mobile($raw_mobile);
if ($mobile === '') {
    $mobile = '03000000000';
}

// Step 1: Obtain OAuth2 Bearer token before creating the order record.
$token_res = rapid_gateway_get_access_token($config);
if ($token_res['status'] < 200 || $token_res['status'] >= 300 || $token_res['token'] === '') {
    log_activity('system', 'Rapid Gateway Error', [
        'stage' => 'oauth_token',
        'environment' => $environment,
        'base_url' => $config['base_url'] ?? '',
        'merchant_id' => $config['merchant_id'] ?? '',
        'http_status' => $token_res['status'],
        'curl_error' => $token_res['error'],
        'response' => $token_res['data'],
        'basket_id' => $basket,
        'user_id' => $current_user['id'] ?? null,
    ]);
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Rapid Gateway got an error.']);
    exit;
}

// Step 2: Submit transaction to hosted checkout endpoint and capture redirect URL.
$base_url = rtrim((string)($config['base_url'] ?? 'https://secure.rapid-gateway.com'), '/');
$endpoint = $environment === 'LIVE' ? '/rapid/process-transaction' : '/sandbox/process-transaction';
$app_url = app_absolute_url();

$payload = [
    'MERCHANT_ID' => (string)$config['merchant_id'],
    'MERCHANT_NAME' => 'Dameosai',
    'TXNAMT' => number_format($amount, 2, '.', ''),
    'CURRENCY_CODE' => 'PKR',
    'CUSTOMER_MOBILE_NO' => $mobile,
    'CUSTOMER_EMAIL_ADDRESS' => (string)$current_user['email'],
    'BASKET_ID' => $basket,
    'TXNDESC' => 'Dameosai Order ' . $basket,
    'ORDER_DATE' => date('Y-m-d'),
    'SUCCESS_URL' => $app_url . '/checkout?order=' . rawurlencode($basket) . '&payment=return',
    'FAILURE_URL' => $app_url . '/checkout?order=' . rawurlencode($basket) . '&payment=failed',
    'CHECKOUT_URL' => $app_url . '/checkout',
    'VERSION' => 'MY_VER_1.0',
    'PROCCODE' => '0',
];

$location_header = '';
$ch = curl_init($base_url . $endpoint);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $token_res['token'],
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json',
    ],
    CURLOPT_POSTFIELDS => http_build_query($payload),
    CURLOPT_HEADERFUNCTION => static function ($curl, string $header) use (&$location_header): int {
        $len = strlen($header);
        if (stripos($header, 'Location:') === 0) {
            $location_header = trim(substr($header, 9));
        }
        return $len;
    },
]);

$raw_response = (string)curl_exec($ch);
$http_status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$redirect_url = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
$curl_err = curl_error($ch);
curl_close($ch);

if ($redirect_url === '' && $location_header !== '') {
    $redirect_url = $location_header;
}
if ($redirect_url === '' && $raw_response !== '') {
    $json = json_decode($raw_response, true);
    if (is_array($json)) {
        $data_node = is_array($json['data'] ?? null) ? $json['data'] : [];
        $redirect_url = (string)(
            $json['redirectUrl'] ??
            $json['redirect_url'] ??
            $json['checkoutUrl'] ??
            $json['paymentUrl'] ??
            $json['url'] ??
            $data_node['redirectUrl'] ??
            $data_node['redirect_url'] ??
            $data_node['checkoutUrl'] ??
            ''
        );
    }
}

// Resolve relative Location/redirect paths against Rapid Gateway base URL.
if ($redirect_url !== '' && str_starts_with($redirect_url, '/')) {
    $redirect_url = $base_url . $redirect_url;
}

$parsed_redirect = $redirect_url !== '' ? parse_url($redirect_url) : false;
if (
    $curl_err !== '' ||
    $http_status < 200 ||
    $http_status >= 400 ||
    !$parsed_redirect ||
    strtolower((string)($parsed_redirect['scheme'] ?? '')) !== 'https' ||
    empty($parsed_redirect['host'])
) {
    log_activity('system', 'Rapid Gateway Error', [
        'stage' => 'process_transaction',
        'environment' => $environment,
        'endpoint' => $base_url . $endpoint,
        'http_status' => $http_status,
        'curl_error' => $curl_err,
        'location_header' => $location_header,
        'response_body' => substr($raw_response, 0, 2000),
        'request_payload' => $payload,
        'user_id' => $current_user['id'] ?? null,
    ]);
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Rapid Gateway got an error.']);
    exit;
}

// Step 3: Persist order atomically after receiving the hosted checkout URL.
try {
    $pdo->beginTransaction();
    $rg_country = get_active_country_code();
    $rg_currency = 'PKR'; // Rapid Gateway checkout settles in PKR
    $order_stmt = $pdo->prepare(
        "INSERT INTO orders (user_id, order_no, subtotal, discount, grand_total, currency_code, country_code, exchange_rate, subtotal_base, shipping_address, billing_address, status, payment_method)
         VALUES (?, ?, ?, 0, ?, ?, ?, 1.000000, ?, '', '', 'Pending Payment', 'gateway')"
    );
    $order_stmt->execute([$current_user['id'], $basket, $amount, $amount, $rg_currency, $rg_country, $amount]);
    $order_id = (int)$pdo->lastInsertId();

    $item_stmt = $pdo->prepare('INSERT INTO order_items (order_id, service_id, quantity, price) VALUES (?, ?, ?, ?)');
    foreach ($cart_items as $item) {
        $item_stmt->execute([$order_id, (int)$item['service_id'], max(1, (int)$item['quantity']), (float)$item['price']]);
    }
    $pdo->commit();
    send_order_placed_email($pdo, $order_id, 'Rapid Gateway');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    log_activity('system', 'Rapid Gateway Error', [
        'stage' => 'order_insert',
        'basket_id' => $basket,
        'error' => $e->getMessage(),
        'user_id' => $current_user['id'] ?? null,
    ]);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Rapid Gateway got an error.']);
    exit;
}

echo json_encode([
    'success' => true,
    'redirect_url' => $redirect_url,
    'basket_id' => $basket,
    'amount' => $amount,
    'environment' => $environment,
]);
