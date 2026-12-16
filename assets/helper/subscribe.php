<?php
/**
 * Dameosai - Newsletter Subscribe Handler
 */
require_once dirname(__DIR__, 2) . '/db/config.php';

$is_ajax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_GET['ajax']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    } else {
        header('Location: index');
    }
    exit;
}

$email = trim($_POST['email'] ?? '');

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Please provide a valid email address.']);
    } else {
        $referer = $_SERVER['HTTP_REFERER'] ?? 'index';
        header('Location: ' . strtok($referer, '?') . '?subscribe_error=invalid');
    }
    exit;
}

try {
    // Check if duplicate
    $stmt = $pdo->prepare("SELECT id FROM subscribers WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'You are already subscribed!']);
        } else {
            $referer = $_SERVER['HTTP_REFERER'] ?? 'index';
            header('Location: ' . strtok($referer, '?') . '?subscribe_error=duplicate');
        }
        exit;
    }
    
    // Insert into db
    $stmt = $pdo->prepare("INSERT INTO subscribers (email) VALUES (?)");
    $stmt->execute([$email]);
    
    log_activity('system', 'Newsletter Subscription Success', "Email: $email");
    
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'Thank you for subscribing!']);
    } else {
        $referer = $_SERVER['HTTP_REFERER'] ?? 'index';
        header('Location: ' . strtok($referer, '?') . '?subscribed=1');
    }
} catch (PDOException $e) {
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Database error. Please try again.']);
    } else {
        $referer = $_SERVER['HTTP_REFERER'] ?? 'index';
        header('Location: ' . strtok($referer, '?') . '?subscribe_error=db');
    }
}
exit;