<?php
require_once dirname(__DIR__, 2) . '/db/config.php';
ensure_rapid_gateway_order_columns($pdo);
$raw=file_get_contents('php://input'); $config=rapid_gateway_config($pdo); $timestamp=(string)($_SERVER['HTTP_X_RAPIDGATEWAY_TIMESTAMP']??''); $signature=(string)($_SERVER['HTTP_X_RAPIDGATEWAY_SIGNATURE']??''); $secret=(string)($config['webhook_secret']??'');
if ($secret==='' || !ctype_digit($timestamp) || abs(time()-(int)$timestamp)>300 || !hash_equals(strtoupper(hash_hmac('sha256',$timestamp.'.'.$raw,$secret)),strtoupper($signature))) { http_response_code(401); exit; }
$event=json_decode($raw,true); $basket=(string)($event['merchantTransactionId']??''); $status=(string)($event['status']??''); if ($basket==='' || !in_array($status,['SUCCESS','FAILED'],true)) { http_response_code(400); exit; }
$order=$pdo->prepare('SELECT id FROM orders WHERE order_no=? LIMIT 1'); $order->execute([$basket]); $order_id=$order->fetchColumn(); if (!$order_id) { http_response_code(404); exit; }
$pdo->prepare("UPDATE orders SET status = ?, payment_reference = ? WHERE id = ?")->execute([$status==='SUCCESS'?'Paid':'Payment Failed',(string)($event['gatewayTxnRef']??''),$order_id]); if ($status === 'SUCCESS') { $u=$pdo->prepare('SELECT user_id FROM orders WHERE id=?'); $u->execute([$order_id]); if ($uid=$u->fetchColumn()) $pdo->prepare('DELETE FROM cart WHERE user_id=?')->execute([$uid]); } http_response_code(204);
