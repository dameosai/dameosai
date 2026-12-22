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

$order_stmt = $pdo->prepare('SELECT id, user_id, order_no, grand_total, status FROM orders WHERE gateway_session_id = ? AND user_id = ? LIMIT 1');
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
$remote_amount = isset($verify['data']['amount']) ? (float)$verify['data']['amount'] : null;
$gateway_ref = (string)($verify['data']['gatewayTxnRef'] ?? $verify['data']['transactionId'] ?? '');

if ($remote_status === 'SUCCEEDED' && $order['status'] !== 'Paid') {
    if ($remote_amount === null || abs($remote_amount - (float)$order['grand_total']) <= 0.01) {
        $upd = $pdo->prepare("UPDATE orders SET status = 'Paid', payment_reference = COALESCE(NULLIF(?, ''), payment_reference) WHERE id = ? AND status <> 'Paid'");
        $upd->execute([$gateway_ref, (int)$order['id']]);
        if ($upd->rowCount() > 0) {
            $pdo->prepare('DELETE FROM cart WHERE user_id = ?')->execute([(int)$order['user_id']]);
            send_order_paid_receipt_email($pdo, (int)$order['id'], $gateway_ref, 'Rapid Gateway');
        }
        $order['status'] = 'Paid';
    }
} elseif (in_array($remote_status, ['FAILED', 'EXPIRED'], true) && $order['status'] !== 'Paid') {
    $pdo->prepare("UPDATE orders SET status = 'Payment Failed' WHERE id = ? AND status <> 'Paid'")
        ->execute([(int)$order['id']]);
    $order['status'] = 'Payment Failed';
}

echo json_encode([
    'success' => true,
    'status' => $remote_status,
    'order_status' => $order['status'],
    'order_no' => $order['order_no'],
]);
