<?php
/**
 * Dameosai - AJAX Outbox Email Dispatcher
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
ob_start();
register_shutdown_function(static function (): void {
    $response_body = ob_get_clean();
    json_decode(trim((string)$response_body), true);
    if (json_last_error() === JSON_ERROR_NONE) {
        echo $response_body;
        return;
    }

    $last_error = error_get_last();
    $fatal_types = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
    if ($last_error && in_array($last_error['type'], $fatal_types, true)) {
        http_response_code(500);
        error_log('Fatal error in admin email endpoint: ' . $last_error['message']);
    } elseif (http_response_code() < 400) {
        http_response_code(503);
    }
    echo json_encode(['success' => false, 'message' => 'Email service could not complete the request. Check server logs before retrying.']);
});
require_once dirname(__DIR__) . '/db/config.php';
try {
    require_admin();
} catch (Throwable $e) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Your admin session has expired. Sign in again and retry.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
    echo json_encode(['success' => false, 'message' => 'Security token check failed. Please refresh.']);
    exit;
}

$to = trim($_POST['to'] ?? '');
$subject = trim($_POST['subject'] ?? '');
$message_body = $_POST['message'] ?? '';
$from_email = trim($_POST['from'] ?? '');

// Validation
if (empty($to) || empty($subject) || empty($message_body) || empty($from_email)) {
    echo json_encode(['success' => false, 'message' => 'All fields (To, From, Subject, Message) are required.']);
    exit;
}

// Append review form link if requested
if (isset($_POST['include_review_link']) && $_POST['include_review_link'] === '1') {
    $secret = "dameosai_review_secret_2026";
    $token = md5($to . $secret);
    $site_url = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
    if (substr($site_url, -1) !== '/') {
        $site_url .= '/';
    }
    $review_link = $site_url . "review?email=" . urlencode($to) . "&token=" . $token;
    
    $message_body .= '
    <div style="margin-top: 30px; padding-top: 15px; border-top: 1px solid #eeeeee; font-family: sans-serif;">
        <p style="font-size: 13px; color: #555555; margin: 0 0 8px 0;">We would highly appreciate it if you could share your experience with us. Please write a review on our services:</p>
        <a href="' . $review_link . '" style="background-color: #0066cc; color: #ffffff; padding: 8px 18px; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 12px; display: inline-block;">Write a Review</a>
    </div>';
}

if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'Please provide a valid recipient email.']);
    exit;
}

// Select appropriate display name based on sender email
$from_name = 'Dameosai Support';
if (strpos($from_email, 'info@') !== false) {
    $from_name = 'Dameosai Services';
} elseif (strpos($from_email, 'internship@') !== false) {
    $from_name = 'Dameosai Careers';
} elseif (strpos($from_email, 'learn@') !== false) {
    $from_name = 'Dameosai Academy';
} elseif (strpos($from_email, 'message@') !== false) {
    $from_name = 'Dameosai Support';
}

$debug_log = "--- SMTP Dispatcher Log ---\n";
try {
    $success = send_smtp_email($to, $subject, $message_body, $from_email, $from_name, $debug_log);
    
    $status = $success ? 'success' : 'failed';
    
    // Save to sent_emails table in db
    try {
        $db_stmt = $pdo->prepare("INSERT INTO sent_emails (from_email, to_email, subject, message, status) VALUES (?, ?, ?, ?, ?)");
        $db_stmt->execute([$from_email, $to, $subject, $message_body, $status]);
    } catch (PDOException $pe) {
        // Fail silently or log error
    }
    
    if ($success) {
        // Log success to activity_logs table
        $details = "Sender: $from_email\nDisplay Name: $from_name\nSubject: $subject\nStatus: Success\nDebug Log:\n$debug_log";
        log_activity('email', "Sent email to $to", $details);
        
        echo json_encode(['success' => true, 'message' => 'Email dispatched successfully!']);
    } else {
        $message = strpos($debug_log, 'Email delivery is not configured') !== false
            ? 'Email delivery is not configured. Set SMTP_HOST, SMTP_USER, and SMTP_PASS in the server environment.'
            : 'Failed to dispatch email. Check the server email logs and SMTP configuration.';
        echo json_encode(['success' => false, 'message' => $message]);
    }
} catch (Throwable $e) {
    // Save failed email status
    try {
        $db_stmt = $pdo->prepare("INSERT INTO sent_emails (from_email, to_email, subject, message, status) VALUES (?, ?, ?, ?, 'failed')");
        $db_stmt->execute([$from_email, $to, $subject, $message_body]);
    } catch (PDOException $pe) {
        // Fail silently
    }

    // Log failure to activity_logs table
    $details = "Sender: $from_email\nDisplay Name: $from_name\nSubject: $subject\nStatus: Failed\nError: " . $e->getMessage() . "\nDebug Log:\n$debug_log";
    log_activity('email', "Email send failure to $to", $details);
    
    error_log('Admin email dispatch failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'The email could not be sent. Check SMTP configuration and server logs.']);
}
exit;
