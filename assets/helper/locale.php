<?php
/**
 * Dameosai - Country & Currency Preference Endpoint
 */
require_once dirname(__DIR__, 2) . '/db/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$catalog = get_country_currency_catalog();
$enabled_currencies = get_enabled_currencies();
$base_currency = get_base_currency();

$country = strtoupper(preg_replace('/[^A-Z]/i', '', (string)($_POST['country'] ?? '')));
$currency = strtoupper(preg_replace('/[^A-Z]/i', '', (string)($_POST['currency'] ?? '')));

if (!isset($catalog[$country])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please select a valid country.']);
    exit;
}

if (!isset($enabled_currencies[$currency])) {
    $mapped = $catalog[$country]['currency'];
    $currency = isset($enabled_currencies[$mapped]) ? $mapped : $base_currency['code'];
}

$_SESSION['user_country'] = $country;
$_SESSION['user_currency'] = $currency;

// Persist to DB for logged-in users
if (!empty($current_user['id'])) {
    try {
        $u_stmt = $pdo->prepare('UPDATE users SET country_code = ?, currency_code = ? WHERE id = ?');
        $u_stmt->execute([$country, $currency, $current_user['id']]);
    } catch (PDOException $e) {
        error_log('User locale save failed: ' . $e->getMessage());
    }
}

$cookie_opts = [
    'expires' => time() + (365 * 86400),
    'path' => '/',
    'secure' => function_exists('is_https_connection') ? is_https_connection() : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => false,
    'samesite' => 'Lax',
];
setcookie('dameosai_country', $country, $cookie_opts);
setcookie('dameosai_currency', $currency, $cookie_opts);
setcookie('dameosai_locale_chosen', '1', $cookie_opts);

$current_path = trim((string)($_POST['return_path'] ?? ''), '/');
// Strip existing leading 2-letter country code and trailing index/index.php
$current_path = preg_replace('#^[a-z]{2}(?:/|$)#i', '', $current_path);
if (preg_match('#^index(?:\.php)?$#i', $current_path)) {
    $current_path = '';
}
// Never rewrite admin/auth/api/assets/uploads paths with country code
$skip_prefix = (bool)preg_match('#^(admin|auth|api|assets|uploads|system|logs)(?:/|$)#i', $current_path);
$redirect_url = $skip_prefix
    ? app_base_url() . $current_path
    : localized_app_url($current_path, $country);

echo json_encode([
    'success' => true,
    'country' => $country,
    'country_name' => $catalog[$country]['name'],
    'currency' => $currency,
    'symbol' => $enabled_currencies[$currency]['symbol'] ?? $base_currency['symbol'],
    'redirect_url' => $redirect_url,
]);
