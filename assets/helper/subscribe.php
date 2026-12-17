<?php
/**
 * Dameosai - Newsletter Subscribe Handler
 */
require_once dirname(__DIR__, 2) . '/db/config.php';

function subscribe_return_url(string $state): string
{
    $base_url = app_base_url();
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    $parts = is_string($referer) ? parse_url($referer) : false;
    $request_host = strtolower((string)parse_url('https://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
    $referer_host = is_array($parts) ? strtolower((string)($parts['host'] ?? '')) : '';
    $path = is_array($parts) ? (string)($parts['path'] ?? '') : '';
    if ($referer_host !== '' && $request_host !== '' && hash_equals($request_host, $referer_host)
        && strpos($path, $base_url) === 0) {
        return $path . '?' . $state;
    }
    return $base_url . 'index?' . $state;
}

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
        header('Location: ' . subscribe_return_url('subscribe_error=invalid'), true, 303);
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
            header('Location: ' . subscribe_return_url('subscribe_error=duplicate'), true, 303);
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
        header('Location: ' . subscribe_return_url('subscribed=1'), true, 303);
    }
} catch (PDOException $e) {
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Database error. Please try again.']);
    } else {
        header('Location: ' . subscribe_return_url('subscribe_error=db'), true, 303);
    }
}
exit;
