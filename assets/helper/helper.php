<?php
declare(strict_types=1);

/* ============================================================
 * DameosAI - Single Central Helper & Endpoint Dispatcher
 * Links to /home/sites/31a/f/ff536b85a5/components/db/config.php
 * (falls back to parent workspace locally).
 *
 * Also handles clean routes via .htaccess (?action=...):
 *   download | geoip | locale | media | subscribe
 * Per-file logs: /home/sites/31a/f/ff536b85a5/logs/dameosai-*.log
 * ============================================================ */
if (!defined('DAMEOS_PORTAL')) {
    define('DAMEOS_PORTAL', 'dameosai');
}
if (!defined('DAMEOS_APP_ROOT')) {
    define('DAMEOS_APP_ROOT', dirname(__DIR__, 2));
}

$liveRoot    = '/home/sites/31a/f/ff536b85a5';
$centralRoot = is_file($liveRoot . '/.env') ? $liveRoot : dirname(__DIR__, 3);
$centralCfg  = $centralRoot . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'db' . DIRECTORY_SEPARATOR . 'config.php';

if (is_file($centralCfg)) {
    require_once $centralCfg;
}

/* ------------------------------------------------------------
 * 1. Portal URLs (Strictly From Centralized config.php / .env)
 * ------------------------------------------------------------ */
$dai_urls     = function_exists('dameos_config_get') ? (array) dameos_config_get('urls', []) : [];
$site_url     = (string) ($dai_urls['site'] ?? '');
$auth_url     = (string) ($dai_urls['auth'] ?? '');
$policies_url = (string) ($dai_urls['policies'] ?? '');
$lms_url      = (string) ($dai_urls['lms'] ?? '');
$pms_url      = (string) ($dai_urls['pms'] ?? '');
$hrms_url     = (string) ($dai_urls['hrms'] ?? '');
$support_url  = (string) ($dai_urls['support'] ?? '');
$admin_url    = (string) ($dai_urls['admin'] ?? '');

/* ------------------------------------------------------------
 * 2. DameosAI Per-File Logging & Asset Helpers
 * ------------------------------------------------------------ */
if (!function_exists('dai_log')) {
    /**
     * Writes to logs/dameosai-{file}.log (e.g. dameosai-helper.log, dameosai-contact.log).
     *
     * @param array<string, mixed> $context
     */
    function dai_log(string $file, string $level, string $event, string $message, array $context = []): void
    {
        if (function_exists('dameos_write_log')) {
            dameos_write_log('dameosai-' . $file, $level, $event, $message, $context);
        }
    }
}

if (!function_exists('dai_asset_url')) {
    function dai_asset_url(string $relativePath): string
    {
        $clean    = ltrim($relativePath, '/');
        $diskPath = DAMEOS_APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        $url      = (function_exists('app_base_url') ? app_base_url() : '/') . $clean;
        if (is_file($diskPath)) {
            $ver = (int) @filemtime($diskPath);
            if ($ver > 0) {
                $url .= '?v=' . $ver;
            }
        }
        return $url;
    }
}

if (!function_exists('dai_handle_locale_request')) {
    /**
     * Handles POST /locale using centralized components/components/countries.php.
     */
    function dai_handle_locale_request(): void
    {
        global $pdo, $current_user;
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
            exit;
        }

        $enabled_currencies = get_enabled_currencies();
        $base_currency      = get_base_currency();
        $resolved           = dameos_resolve_locale_preference(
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

        if (!empty($current_user['id']) && isset($pdo)) {
            try {
                $stmt = $pdo->prepare('UPDATE users SET country_code = ?, currency_code = ? WHERE id = ?');
                $stmt->execute([$country, $currency, $current_user['id']]);
            } catch (PDOException $e) {
                dai_log('locale', 'error', 'locale_save_failed', 'Failed updating user locale.', ['error' => $e->getMessage()]);
            }
        }

        dameos_set_locale_cookies($country, $currency, function_exists('dameos_is_https') ? dameos_is_https() : false);
        $normalized   = dameos_normalize_locale_return_path((string) ($_POST['return_path'] ?? ''));
        $redirect_url = $normalized['skip_prefix']
            ? app_base_url() . $normalized['path']
            : localized_app_url($normalized['path'], $country);

        dai_log('locale', 'info', 'locale_updated', 'Visitor locale updated.', ['country' => $country, 'currency' => $currency]);
        echo json_encode([
            'success'      => true,
            'country'      => $country,
            'country_name' => $resolved['country_name'],
            'currency'     => $currency,
            'symbol'       => $resolved['symbol'],
            'redirect_url' => $redirect_url,
        ]);
        exit;
    }
}

/* ------------------------------------------------------------
 * 3. Direct Endpoint Dispatcher (When Called via .htaccess)
 * ------------------------------------------------------------ */
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $action = strtolower(trim((string) ($_GET['action'] ?? '')));
    dai_log('helper', 'info', 'dispatch', 'Endpoint action dispatched.', ['action' => $action]);

    if ($action === 'locale') {
        dai_handle_locale_request();
    }

    if ($action === 'alfa-checkout' || $action === 'rapidgateway-checkout') {
        header('Content-Type: application/json; charset=utf-8');
        $isAlfa = $action === 'alfa-checkout';
        $ready  = $isAlfa
            ? (function_exists('dameos_alfa_is_ready') && dameos_alfa_is_ready())
            : (function_exists('dameos_rapid_is_ready') && dameos_rapid_is_ready());

        if (!$ready) {
            dai_log('checkout', 'warning', 'gateway_not_ready', 'Payment gateway not enabled or missing .env keys.', ['gateway' => $action]);
            http_response_code(503);
            echo json_encode(['success' => false, 'message' => 'Payment gateway is currently unavailable.']);
            exit;
        }

        dai_log('checkout', 'info', 'gateway_dispatch', 'Gateway checkout requested.', ['gateway' => $action]);
        echo json_encode(['success' => true, 'gateway' => $action]);
        exit;
    }

    $allowed = ['download', 'geoip', 'media', 'subscribe'];
    if (in_array($action, $allowed, true)) {
        $target = $centralRoot . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . 'components' . DIRECTORY_SEPARATOR . $action . '.php';
        if (is_file($target)) {
            require $target;
            exit;
        }
    }

    dai_log('helper', 'warning', 'invalid_action', 'Rejected unknown helper action.', ['action' => $action]);
    http_response_code(404);
    exit('Not found.');
}
