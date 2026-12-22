<?php
require_once dirname(__DIR__, 2) . '/db/config.php';
ensure_rapid_gateway_order_columns($pdo);
$config=rapid_gateway_config($pdo);
if ($_SERVER['REQUEST_METHOD'] === 'GET' || $_SERVER['REQUEST_METHOD'] === 'HEAD') { header('Content-Type: text/plain; charset=utf-8'); echo 'Rapid Gateway webhook endpoint ready'; exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
$raw=file_get_contents('php://input'); $timestamp=(string)($_SERVER['HTTP_X_RAPIDGATEWAY_TIMESTAMP']??''); $signature=(string)($_SERVER['HTTP_X_RAPIDGATEWAY_SIGNATURE']??''); $secrets=array_filter([(string)($config['webhook_secret']??''),(string)($config['previous_webhook_secret']??''),(string)($_ENV['RAPID_GATEWAY_PREVIOUS_WEBHOOK_SECRET']??'')]);
$valid=false; if (ctype_digit($timestamp) && abs(time()-(int)$timestamp)<=300) foreach($secrets as $secret) if (hash_equals(strtoupper(hash_hmac('sha256',$timestamp.'.'.$raw,$secret)),strtoupper($signature))) {$valid=true; break;}
if (!$valid) { http_response_code(401); exit; }
$event=json_decode($raw,true); if (!is_array($event)) { http_response_code(400); exit; }
if (($event['eventType'] ?? '') === 'webhook.test') { http_response_code(204); exit; }
$basket=(string)($event['merchantTransactionId']??''); $status=(string)($event['status']??''); if ($basket==='' || !in_array($status,['SUCCESS','FAILED'],true)) { http_response_code(204); exit; }
$order=$pdo->prepare('SELECT id FROM orders WHERE order_no=? LIMIT 1'); $order->execute([$basket]); $order_id=$order->fetchColumn(); if (!$order_id) { http_response_code(404); exit; }
$pdo->prepare("UPDATE orders SET status = ?, payment_reference = ? WHERE id = ?")->execute([$status==='SUCCESS'?'Paid':'Payment Failed',(string)($event['gatewayTxnRef']??''),$order_id]); if ($status === 'SUCCESS') { $u=$pdo->prepare('SELECT user_id FROM orders WHERE id=?'); $u->execute([$order_id]); if ($uid=$u->fetchColumn()) $pdo->prepare('DELETE FROM cart WHERE user_id=?')->execute([$uid]); } http_response_code(204);
