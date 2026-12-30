<?php
declare(strict_types=1);

/* ============================================================
 * Dameosai - Country & Currency Preference Endpoint
 * Delegates catalog, validation, slug normalization, and cookie
 * handling to centralized components/components/countries.php.
 * ============================================================ */
require_once dirname(__DIR__, 2) . '/assets/helper/helper.php';

$liveRoot    = '/home/sites/31a/f/ff536b85a5';
$centralRoot = is_file($liveRoot . '/.env') ? $liveRoot : dirname(__DIR__, 3);
require_once $centralRoot . '/components/components/countries.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$enabled_currencies = get_enabled_currencies();
$base_currency      = get_base_currency();

$resolved = dameos_resolve_locale_preference(
    (string) ($_POST['country'] ?? ''),
    (string) ($_POST['currency'] ?? ''),
    $enabled_currencies,
    (string) $base_currency['code'],
    (string) $base_currency['symbol']
);

if ($resolved === null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Please select a valid country.']);
    exit;
}

$country  = $resolved['country'];
$currency = $resolved['currency'];

$_SESSION['user_country']  = $country;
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

$isSecure = function_exists('is_https_connection')
    ? is_https_connection()
    : (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

dameos_set_locale_cookies($country, $currency, $isSecure);

$normalized   = dameos_normalize_locale_return_path((string) ($_POST['return_path'] ?? ''));
$redirect_url = $normalized['skip_prefix']
    ? app_base_url() . $normalized['path']
    : localized_app_url($normalized['path'], $country);

echo json_encode([
    'success'      => true,
    'country'      => $country,
    'country_name' => $resolved['country_name'],
    'currency'     => $currency,
    'symbol'       => $resolved['symbol'],
    'redirect_url' => $redirect_url,
]);
