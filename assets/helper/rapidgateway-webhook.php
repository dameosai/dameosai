<?php
require_once dirname(__DIR__, 2) . '/db/config.php';
ensure_rapid_gateway_order_columns($pdo);
$config = rapid_gateway_config($pdo);

// Readiness check for HTTPS GET / HEAD probes.
if ($_SERVER['REQUEST_METHOD'] === 'GET' || $_SERVER['REQUEST_METHOD'] === 'HEAD') {
    http_response_code(200);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Rapid Gateway webhook endpoint ready';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

// Hash the raw request body bytes (never re-serialize JSON first).
$raw = (string)file_get_contents('php://input');
$timestamp = (string)($_SERVER['HTTP_X_RAPIDGATEWAY_TIMESTAMP'] ?? '');
$signature = (string)($_SERVER['HTTP_X_RAPIDGATEWAY_SIGNATURE'] ?? '');
$header_event = (string)($_SERVER['HTTP_X_RAPIDGATEWAY_EVENT'] ?? '');
$header_delivery = (string)($_SERVER['HTTP_X_RAPIDGATEWAY_DELIVERY'] ?? '');

$secrets = array_values(array_filter([
    (string)($config['webhook_secret'] ?? ''),
    (string)($config['previous_webhook_secret'] ?? ''),
    (string)($_ENV['RAPID_GATEWAY_PREVIOUS_WEBHOOK_SECRET'] ?? ''),
], static fn(string $s): bool => $s !== ''));

$valid = false;
if ($secrets && $signature !== '' && ctype_digit($timestamp) && abs(time() - (int)$timestamp) <= 300) {
    $signed_payload = $timestamp . '.' . $raw;
    $provided_sig = strtoupper(trim($signature));
    foreach ($secrets as $secret) {
        $expected_sig = strtoupper(hash_hmac('sha256', $signed_payload, $secret));
        if (hash_equals($expected_sig, $provided_sig)) {
            $valid = true;
            break;
        }
    }
}

if (!$valid) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'invalid_signature']);
    exit;
}

$event = json_decode($raw, true);
if (!is_array($event)) {
    http_response_code(400);
    exit;
}

$event_id = trim((string)($event['eventId'] ?? $header_delivery));
$event_type = trim((string)($event['eventType'] ?? $header_event));
$merchant_txn_id = trim((string)($event['merchantTransactionId'] ?? ''));
$gateway_txn_ref = trim((string)($event['gatewayTxnRef'] ?? ''));
$environment = strtoupper(trim((string)($event['environment'] ?? '')));
$status = strtoupper(trim((string)($event['status'] ?? '')));
$currency = strtoupper(trim((string)($event['currency'] ?? '')));
$amount = isset($event['amount']) ? (float)$event['amount'] : null;

// Acknowledge signed webhook.test events immediately.
if ($event_type === 'webhook.test') {
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['received' => true, 'test' => true]);
    exit;
}

// Enforce configured LIVE/TEST environment before deduplication or any state mutation (including refunds).
$expected_env = strtoupper(trim((string)($config['environment'] ?? 'LIVE')));
if ($expected_env !== '' && $environment !== $expected_env) {
    error_log("RapidGateway webhook environment mismatch for {$merchant_txn_id}: expected {$expected_env}, got {$environment}");
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['received' => true, 'ignored' => 'environment_mismatch']);
    exit;
}

// De-duplicate on eventId (at-least-once delivery). Fail closed on DB errors so the gateway retries safely.
if ($event_id !== '') {
    try {
        $ins = $pdo->prepare(
            'INSERT IGNORE INTO rapid_gateway_webhook_events
                (event_id, event_type, merchant_transaction_id, gateway_txn_ref, environment, payload_json)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $event_id,
            $event_type,
            $merchant_txn_id !== '' ? $merchant_txn_id : null,
            $gateway_txn_ref !== '' ? $gateway_txn_ref : null,
            $environment !== '' ? $environment : null,
            $raw,
        ]);
        if ($ins->rowCount() === 0) {
            // Already processed eventId — acknowledge quickly.
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['received' => true, 'duplicate' => true]);
            exit;
        }
    } catch (Throwable $e) {
        error_log('RapidGateway webhook log error: ' . $e->getMessage());
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'dedup_storage_failed']);
        exit;
    }
}

// Refund, reversal, and payout events: acknowledge 200 (refund merchantTransactionId is refundRef, not basketId).
if (
    str_starts_with($event_type, 'refund.') ||
    str_starts_with($event_type, 'reversal.') ||
    str_starts_with($event_type, 'payout.')
) {
    $basket_ref = (string)($event['data']['basketId'] ?? '');
    if ($event_type === 'refund.succeeded' && $basket_ref !== '') {
        $pdo->prepare("UPDATE orders SET status = 'Refunded' WHERE order_no = ?")
            ->execute([$basket_ref]);
    }
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['received' => true]);
    exit;
}

// Only reconcile payment completion/failure events on merchantTransactionId (= BASKET_ID).
$is_completed = ($event_type === 'transaction.completed' || ($event_type === '' && $status === 'SUCCESS'));
$is_failed = ($event_type === 'transaction.failed' || ($event_type === '' && $status === 'FAILED'));

if ((!$is_completed && !$is_failed) || $merchant_txn_id === '') {
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['received' => true]);
    exit;
}

$order_stmt = $pdo->prepare('SELECT id, user_id, grand_total, status FROM orders WHERE order_no = ? LIMIT 1');
$order_stmt->execute([$merchant_txn_id]);
$order = $order_stmt->fetch();

if (!$order) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'order_not_found']);
    exit;
}

if ($is_completed && ($status === '' || $status === 'SUCCESS')) {
    if ($currency !== 'PKR') {
        error_log("RapidGateway currency mismatch for {$merchant_txn_id}: {$currency}");
        http_response_code(200);
        exit;
    }
    if ($amount === null || $amount <= 0 || abs($amount - (float)$order['grand_total']) > 0.01) {
        error_log("RapidGateway amount mismatch for {$merchant_txn_id}: expected {$order['grand_total']}, got " . ($amount ?? 'null'));
        http_response_code(200);
        exit;
    }
    if ($order['status'] !== 'Paid') {
        $upd = $pdo->prepare("UPDATE orders SET status = 'Paid', payment_reference = ? WHERE id = ? AND status <> 'Paid'");
        $upd->execute([$gateway_txn_ref, (int)$order['id']]);
        if ($upd->rowCount() > 0) {
            $pdo->prepare('DELETE FROM cart WHERE user_id = ?')->execute([(int)$order['user_id']]);
            send_order_paid_receipt_email($pdo, (int)$order['id'], $gateway_txn_ref, 'Rapid Gateway');
        }
    }
} elseif ($is_failed && $order['status'] !== 'Paid') {
    $pdo->prepare("UPDATE orders SET status = 'Payment Failed', payment_reference = COALESCE(NULLIF(?, ''), payment_reference) WHERE id = ? AND status <> 'Paid'")
        ->execute([$gateway_txn_ref, (int)$order['id']]);
}

http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['received' => true]);
