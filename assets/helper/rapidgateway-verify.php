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

$session_id = trim((string)($_POST['session_id'] ?? ''));
if (!preg_match('/^[A-Za-z0-9_-]{6,120}$/', $session_id)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid session ID.']);
    exit;
}

$order_stmt = $pdo->prepare("SELECT id, user_id, order_no, grand_total, status FROM orders WHERE gateway_session_id = ? AND user_id = ? AND payment_method = 'gateway' LIMIT 1");
$order_stmt->execute([$session_id, $current_user['id']]);
$order = $order_stmt->fetch();
if (!$order) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Order not found.']);
    exit;
}

$config = rapid_gateway_config($pdo);
$token_res = rapid_gateway_get_access_token($config);
if ($token_res['status'] < 200 || $token_res['status'] >= 300 || $token_res['token'] === '') {
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Gateway verification unavailable.']);
    exit;
}

$environment = $config['environment'] ?? 'TEST';
$verify = rapid_gateway_request(
    'GET',
    '/v1/checkout-sessions/' . rawurlencode($session_id),
    $config,
    $token_res['token'],
    [],
    ['X-Environment: ' . $environment]
);
if ($verify['status'] < 200 || $verify['status'] >= 300) {
    http_response_code(502);
    echo json_encode(['success' => false, 'message' => 'Unable to verify payment status.']);
    exit;
}

$remote_status = strtoupper(trim((string)($verify['data']['status'] ?? 'PROCESSING')));
$remote_amount = isset($verify['data']['amount']) && is_numeric($verify['data']['amount']) ? (float)$verify['data']['amount'] : null;
$remote_currency = strtoupper(trim((string)($verify['data']['currency'] ?? '')));
$gateway_ref = (string)($verify['data']['gatewayTxnRef'] ?? $verify['data']['transactionId'] ?? '');

if ($remote_status === 'SUCCEEDED' && in_array((string)$order['status'], ['Pending', 'Pending Payment', 'Payment Failed'], true)) {
    if ($remote_currency !== 'PKR') {
        error_log("RapidGateway verify currency mismatch [{$order['order_no']}]: {$remote_currency}");
    } elseif ($remote_amount === null || $remote_amount <= 0 || abs($remote_amount - (float)$order['grand_total']) > 0.01) {
        error_log("RapidGateway verify amount mismatch [{$order['order_no']}]: expected {$order['grand_total']}, got " . ($remote_amount ?? 'null'));
    } else {
        $upd = $pdo->prepare("UPDATE orders SET status = 'Paid', payment_reference = COALESCE(NULLIF(?, ''), payment_reference) WHERE id = ? AND payment_method = 'gateway' AND status IN ('Pending', 'Pending Payment', 'Payment Failed')");
        $upd->execute([$gateway_ref, (int)$order['id']]);
        if ($upd->rowCount() > 0) {
            $pdo->prepare('DELETE FROM cart WHERE user_id = ?')->execute([(int)$order['user_id']]);
            send_order_paid_receipt_email($pdo, (int)$order['id'], $gateway_ref, 'Rapid Gateway');
        }
        $order['status'] = 'Paid';
    }
} elseif (in_array($remote_status, ['FAILED', 'EXPIRED'], true) && in_array((string)$order['status'], ['Pending', 'Pending Payment'], true)) {
    $pdo->prepare("UPDATE orders SET status = 'Payment Failed' WHERE id = ? AND payment_method = 'gateway' AND status IN ('Pending', 'Pending Payment')")
        ->execute([(int)$order['id']]);
    $order['status'] = 'Payment Failed';
}

echo json_encode([
    'success' => true,
    'status' => $remote_status,
    'order_status' => $order['status'],
    'order_no' => $order['order_no'],
]);
