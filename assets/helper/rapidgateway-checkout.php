<?php
require_once dirname(__DIR__, 2) . '/db/config.php';
require_login();
ensure_rapid_gateway_order_columns($pdo);
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security validation failed.']);
    exit;
}

$config = rapid_gateway_config($pdo);
if (empty($config['enabled']) || empty($config['client_id']) || empty($config['client_secret']) || empty($config['merchant_id'])) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Payment gateway is not configured.']);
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
    echo json_encode(['success' => false, 'message' => 'Invalid cart total.']);
    exit;
}

// Generate unique, URL-safe BASKET_ID (<= 64 chars) per payment attempt.
$basket = 'DAI-' . gmdate('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(4)));
$environment = $config['environment'] ?? 'TEST';
$mobile = rapid_gateway_normalize_mobile((string)($current_user['phone'] ?? ''));

// Step 1: Obtain OAuth2 Bearer token before creating the order record.
$token_res = rapid_gateway_get_access_token($config);
if ($token_res['status'] < 200 || $token_res['status'] >= 300 || $token_res['token'] === '') {
    error_log('RapidGateway token failed: HTTP ' . $token_res['status'] . ' ' . $token_res['error']);
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Gateway authentication failed.']);
    exit;
}

// Step 2: Create embedded checkout session with X-Environment header.
$webhook_url = rtrim(app_base_url(), '/') . '/assets/helper/rapidgateway-webhook';
$session_payload = [
    'merchantId' => (int)$config['merchant_id'],
    'amount' => $amount,
    'currency' => 'PKR',
    'basketId' => $basket,
    'customerEmail' => (string)$current_user['email'],
    'customerMobile' => $mobile,
    'webhookUrl' => $webhook_url,
];
$session = rapid_gateway_request(
    'POST',
    '/v1/checkout-sessions',
    $config,
    $token_res['token'],
    $session_payload,
    ['X-Environment: ' . $environment]
);
if ($session['status'] < 200 || $session['status'] >= 300 || empty($session['data']['sessionId'])) {
    error_log('RapidGateway session failed: HTTP ' . $session['status'] . ' ' . $session['error']);
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Gateway checkout session could not be created.']);
    exit;
}

$session_id = (string)$session['data']['sessionId'];
$client_secret = (string)($session['data']['clientSecret'] ?? '');
$publishable_key = (string)($session['data']['publishableKey'] ?? ($config['publishable_key'] ?? ''));

// Step 3: Persist order atomically after gateway session succeeds.
try {
    $pdo->beginTransaction();
    $order_stmt = $pdo->prepare(
        "INSERT INTO orders (user_id, order_no, subtotal, discount, grand_total, shipping_address, billing_address, status, payment_method, gateway_session_id)
         VALUES (?, ?, ?, 0, ?, '', '', 'Pending Payment', 'gateway', ?)"
    );
    $order_stmt->execute([$current_user['id'], $basket, $amount, $amount, $session_id]);
    $order_id = (int)$pdo->lastInsertId();

    $item_stmt = $pdo->prepare('INSERT INTO order_items (order_id, service_id, quantity, price) VALUES (?, ?, ?, ?)');
    foreach ($cart_items as $item) {
        $item_stmt->execute([$order_id, (int)$item['service_id'], max(1, (int)$item['quantity']), (float)$item['price']]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('RapidGateway order insert failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to record order.']);
    exit;
}

echo json_encode([
    'success' => true,
    'session_id' => $session_id,
    'client_secret' => $client_secret,
    'publishable_key' => $publishable_key,
    'amount' => $amount,
    'basket_id' => $basket,
    'environment' => $environment,
]);
