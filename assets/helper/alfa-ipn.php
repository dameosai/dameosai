<?php
require_once dirname(__DIR__, 2) . '/db/config.php';
ensure_rapid_gateway_order_columns($pdo);

$config = alfa_gateway_config($pdo);
if (empty($config['merchant_id']) || empty($config['store_id'])) {
    http_response_code(200);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Alfa IPN endpoint ready';
    exit;
}

// Extract order reference from Alfa IPN query/body (never trust incoming URL host directly).
$order_no = trim((string)($_GET['order'] ?? $_POST['order'] ?? $_GET['O'] ?? $_POST['O'] ?? $_GET['TransactionReferenceNumber'] ?? $_POST['TransactionReferenceNumber'] ?? ''));

// Bank Alfalah sometimes passes ?url=.../MerchantId/StoreId/OrderNo — extract ONLY the trailing order reference.
$raw_ipn_url = trim((string)($_GET['url'] ?? $_POST['url'] ?? ''));
if ($order_no === '' && $raw_ipn_url !== '') {
    $path = (string)(parse_url($raw_ipn_url, PHP_URL_PATH) ?? '');
    $segments = array_values(array_filter(explode('/', $path)));
    if (!empty($segments)) {
        $candidate = (string)end($segments);
        if (preg_match('/^[A-Za-z0-9_-]{3,64}$/', $candidate)) {
            $order_no = $candidate;
        }
    }
}

// Simple readiness ping when no order parameter is present.
if ($order_no === '' || !preg_match('/^[A-Za-z0-9_-]{3,64}$/', $order_no)) {
    http_response_code(200);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Alfa IPN endpoint ready';
    exit;
}

$order_stmt = $pdo->prepare("SELECT id, user_id, grand_total, status, payment_method FROM orders WHERE order_no = ? AND payment_method = 'alfa' LIMIT 1");
$order_stmt->execute([$order_no]);
$order = $order_stmt->fetch();
if (!$order) {
    http_response_code(404);
    echo 'Order not found';
    exit;
}

// Authoritative server-side status check against Bank Alfalah's official OrderStatus endpoint.
$endpoints = alfa_gateway_endpoints((string)($config['environment'] ?? 'TEST'));
$status_url = $endpoints['ipn_status']
    . '/' . rawurlencode((string)$config['merchant_id'])
    . '/' . rawurlencode((string)$config['store_id'])
    . '/' . rawurlencode($order_no);

$ch = curl_init($status_url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
    CURLOPT_HTTPHEADER => ['Accept: application/json'],
]);
$raw = (string)curl_exec($ch);
$http_code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_err = curl_error($ch);
curl_close($ch);

if ($curl_err !== '' || $http_code < 200 || $http_code >= 300) {
    error_log("Alfa IPN verify failed [{$order_no}]: HTTP {$http_code} {$curl_err}");
    http_response_code(502);
    exit;
}

$data = json_decode($raw, true);
if (!is_array($data)) {
    http_response_code(200);
    exit;
}

$tx_status = strtoupper(trim((string)($data['TransactionStatus'] ?? $data['transactionStatus'] ?? '')));
$raw_amount = $data['TransactionAmount'] ?? $data['transactionAmount'] ?? null;
$tx_amount = is_numeric($raw_amount) ? (float)$raw_amount : null;
$tx_ref = trim((string)($data['TransactionId'] ?? $data['TransactionReferenceNumber'] ?? $order_no));

if ($tx_status === 'PAID') {
    if ($tx_amount === null || $tx_amount <= 0 || abs($tx_amount - (float)$order['grand_total']) > 0.01) {
        error_log("Alfa IPN amount mismatch [{$order_no}]: expected {$order['grand_total']}, got " . ($tx_amount ?? 'null'));
        http_response_code(200);
        exit;
    }
    if (in_array((string)$order['status'], ['Pending', 'Pending Payment', 'Payment Failed'], true)) {
        $upd = $pdo->prepare("UPDATE orders SET status = 'Paid', payment_reference = ? WHERE id = ? AND payment_method = 'alfa' AND status IN ('Pending', 'Pending Payment', 'Payment Failed')");
        $upd->execute([$tx_ref, (int)$order['id']]);
        if ($upd->rowCount() > 0) {
            $pdo->prepare('DELETE FROM cart WHERE user_id = ?')->execute([(int)$order['user_id']]);
            send_order_paid_receipt_email($pdo, (int)$order['id'], $tx_ref, 'Alfa Payment Gateway');
        }
    }
} elseif (in_array($tx_status, ['FAILED', 'CANCELLED', 'REJECTED'], true) && in_array((string)$order['status'], ['Pending', 'Pending Payment'], true)) {
    $pdo->prepare("UPDATE orders SET status = 'Payment Failed', payment_reference = COALESCE(NULLIF(?, ''), payment_reference) WHERE id = ? AND payment_method = 'alfa' AND status IN ('Pending', 'Pending Payment')")
        ->execute([$tx_ref, (int)$order['id']]);
}

http_response_code(200);
header('Content-Type: text/plain; charset=utf-8');
echo 'OK';
