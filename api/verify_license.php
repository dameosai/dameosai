<?php
/**
 * Dameosai - License Key Verification API
 * Endpoint: /api/verify_license.php
 * Methods: GET, POST
 * Input: api_key, license_key, domain
 */

// 1. Set headers
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight options requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// 2. Load database configuration
require_once dirname(__DIR__) . '/db/config.php';

// 3. Parse input parameters (support GET/POST and JSON body)
$api_key = '';
$license_key = '';
$domain = '';

// Check for JSON input body
$input_json = file_get_contents('php://input');
if (!empty($input_json)) {
    $data = json_decode($input_json, true);
    if (is_array($data)) {
        $api_key = $data['api_key'] ?? '';
        $license_key = $data['license_key'] ?? '';
        $domain = $data['domain'] ?? '';
    }
}

// Fallback to standard request parameters if JSON is empty
if (empty($api_key)) {
    $api_key = $_REQUEST['api_key'] ?? '';
}
if (empty($api_key) && isset($_SERVER['HTTP_AUTHORIZATION'])) {
    $auth_header = trim($_SERVER['HTTP_AUTHORIZATION']);
    if (preg_match('/Bearer\s(\S+)/i', $auth_header, $matches)) {
        $api_key = $matches[1];
    } else {
        $api_key = $auth_header;
    }
}

if (empty($license_key)) {
    $license_key = $_REQUEST['license_key'] ?? '';
}
if (empty($domain)) {
    $domain = $_REQUEST['domain'] ?? '';
}

// Trim whitespace
$api_key = trim($api_key);
$license_key = trim($license_key);
$domain = trim($domain);

// 4. Extract IP address
$ip_address = $_SERVER['REMOTE_ADDR'] ?? null;
if (isset($_SERVER['HTTP_X_FORWARDED_FOR']) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
    // Take the first IP if forwarded through multiple proxies
    $ip_list = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
    $ip_address = trim($ip_list[0]);
}

/**
 * Normalizes a URL/domain string to extract the base host.
 * e.g., 'https://www.example.com/path' => 'example.com'
 */
function clean_domain($url) {
    if (empty($url)) {
        return '';
    }
    // If it doesn't contain a protocol, prepend a dummy protocol so parse_url functions correctly
    if (strpos($url, '://') === false) {
        $url = 'http://' . $url;
    }
    $host = parse_url($url, PHP_URL_HOST);
    if (!$host) {
        $host = $url;
    }
    // Remove 'www.' prefix if it exists
    if (substr($host, 0, 4) === 'www.') {
        $host = substr($host, 4);
    }
    return strtolower(trim($host));
}

$normalized_domain = clean_domain($domain);

// 5. Helper function to return JSON response and log activity
function api_response($status, $message, $details = null, $db_log = true) {
    global $pdo, $license_key, $domain, $ip_address;
    
    if ($db_log && !empty($license_key)) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO license_verification_logs (license_key, domain, status, message, ip_address) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $license_key, 
                !empty($domain) ? $domain : 'Unknown Domain', 
                $status, 
                $message, 
                $ip_address
            ]);
        } catch (PDOException $e) {
            // Fail silently to ensure API returns response
        }
    }
    
    $response = [
        'status' => $status,
        'message' => $message
    ];
    if ($details !== null) {
        $response['details'] = $details;
    }
    
    echo json_encode($response);
    exit;
}

// 6. Validate inputs & enforce rate limits
if (empty($api_key)) {
    api_response('failed', 'Missing parameter: api_key', null, false);
}
if (empty($license_key)) {
    api_response('failed', 'Missing parameter: license_key', null, false);
}
if (empty($normalized_domain)) {
    api_response('failed', 'Missing parameter: domain', null, false);
}
$ip_rl = check_rate_limit($pdo, 'verify_license_ip', client_ip_address(), 60, 60);
$key_rl = check_rate_limit($pdo, 'verify_license_key', $api_key, 120, 60);
if (!$ip_rl['allowed'] || !$key_rl['allowed']) {
    respond_rate_limited(max($ip_rl['retry_after'], $key_rl['retry_after']), true, 'Too many license verification requests. Please slow down.');
}

// 7. Verify the administrative API Key in database
try {
    $api_check_stmt = $pdo->prepare("SELECT COUNT(*) FROM api_keys WHERE api_key = ? AND status = 'active'");
    $api_check_stmt->execute([$api_key]);
    if ((int)$api_check_stmt->fetchColumn() === 0) {
        api_response('failed', 'Invalid or inactive API Key.', null, false);
    }
} catch (PDOException $e) {
    error_log('License API authorization query failed: ' . $e->getMessage());
    api_response('failed', 'Authorization could not be completed. Please try again later.', null, false);
}

// 8. Verify the license key in the database
try {
    $stmt = $pdo->prepare("
        SELECT pk.*, s.title as service_title 
        FROM product_keys pk 
        JOIN services s ON pk.service_id = s.id 
        WHERE pk.product_key = ? 
        LIMIT 1
    ");
    $stmt->execute([$license_key]);
    $key_record = $stmt->fetch();
    
    if (!$key_record) {
        api_response('failed', 'Invalid license key.');
    }
    
    // Check key status (must be assigned/sold)
    if ($key_record['status'] !== 'assigned') {
        api_response('failed', 'License key has not been sold or activated yet.');
    }
    
    $stored_domain = $key_record['domain'] ? clean_domain($key_record['domain']) : '';
    
    // Case 1: First time activation (no domain is linked yet)
    if (empty($stored_domain)) {
        // Link this domain to the key
        $update_stmt = $pdo->prepare("UPDATE product_keys SET domain = ? WHERE id = ? AND (domain IS NULL OR domain = '')");
        $update_stmt->execute([$normalized_domain, $key_record['id']]);

        if ($update_stmt->rowCount() !== 1) {
            api_response('failed', 'This license was activated by another request. Retry verification.');
        }
        
        $details = [
            'license_key' => $license_key,
            'domain' => $normalized_domain,
            'project' => $key_record['service_title'],
            'activated_at' => date('Y-m-d H:i:s')
        ];
        
        api_response('success', 'License activated and linked to domain: ' . $normalized_domain, $details);
    }
    
    // Case 2: Domain is already linked - match the domain
    if ($stored_domain === $normalized_domain) {
        $details = [
            'license_key' => $license_key,
            'domain' => $normalized_domain,
            'project' => $key_record['service_title'],
            'activated_at' => $key_record['assigned_at'] ?? $key_record['created_at']
        ];
        api_response('success', 'License verified successfully.', $details);
    } else {
        // Domain mismatch
        api_response('failed', 'License key is already linked to another domain.');
    }
    
} catch (PDOException $e) {
    error_log('verify_license DB error: ' . $e->getMessage()); api_response('failed', 'Verification service temporarily unavailable.', null, false);
}
