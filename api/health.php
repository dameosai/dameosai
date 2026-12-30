<?php
/**
 * Dameosai - Health Check Endpoint
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$db_ok = false;
try {
    require_once dirname(__DIR__) . '/assets/helper/helper.php';
    if (isset($pdo) && $pdo instanceof PDO) {
        $db_ok = ((int)$pdo->query('SELECT 1')->fetchColumn() === 1);
    }
} catch (Throwable $e) {
    $db_ok = false;
}

http_response_code($db_ok ? 200 : 503);
echo json_encode([
    'status' => $db_ok ? 'ok' : 'degraded',
    'db' => $db_ok,
    'timestamp' => gmdate('c'),
]);
