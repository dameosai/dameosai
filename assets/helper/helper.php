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
 * 3. Page & Profile PHP Handlers (DB-Split Aware)
 * ------------------------------------------------------------ */
if (!function_exists('dai_handle_contact_submit')) {
    /**
     * Handles POST contact form submission into support_db.messages.
     * @return array{error: string, success: string}
     */
    function dai_handle_contact_submit(): array
    {
        $error   = '';
        $success = (string) ($_SESSION['flash_contact_success'] ?? '');
        unset($_SESSION['flash_contact_success']);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return ['error' => $error, 'success' => $success];
        }

        if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
            return ['error' => 'Security token validation failed. Please refresh and try again.', 'success' => ''];
        }
        if (!verify_recaptcha('contact')) {
            return ['error' => 'reCAPTCHA verification failed. Please verify you are not a robot.', 'success' => ''];
        }

        $name    = trim((string) ($_POST['name'] ?? ''));
        $email   = trim((string) ($_POST['email'] ?? ''));
        $subject = trim((string) ($_POST['subject'] ?? ''));
        $message = trim((string) ($_POST['message'] ?? ''));

        if ($name === '' || $email === '' || $subject === '' || $message === '') {
            return ['error' => 'All fields are required.', 'success' => ''];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['error' => 'Please enter a valid email address.', 'success' => ''];
        }

        try {
            $stmt = support_db()->prepare('INSERT INTO messages (name, email, subject, message) VALUES (?, ?, ?, ?)');
            $stmt->execute([$name, $email, $subject, $message]);
            dai_log('contact', 'info', 'contact_received', 'Saved contact inquiry.', ['subject' => $subject]);
            $_SESSION['flash_contact_success'] = 'Thank you! Your message has been sent successfully. We will get back to you shortly.';
            header('Location: ' . app_base_url() . 'contact', true, 303);
            exit;
        } catch (Throwable $e) {
            dai_log('contact', 'error', 'contact_save_failed', 'Failed saving contact inquiry.', ['error' => $e->getMessage()]);
            return ['error' => 'An error occurred while saving your message. Please try again later.', 'success' => ''];
        }
    }
}

if (!function_exists('dai_get_contact_page_data')) {
    /** @return array{contact_email: string, contact_phone: string, contact_address: string, map_embed_link: string, contact_socials: array<int, array<string, mixed>>} */
    function dai_get_contact_page_data(): array
    {
        $settings = function_exists('dameos_load_site_settings') ? dameos_load_site_settings() : [];
        return [
            'contact_email'   => (string) ($settings['contact_email'] ?? ''),
            'contact_phone'   => (string) ($settings['contact_phone'] ?? ''),
            'contact_address' => (string) ($settings['contact_address'] ?? ''),
            'map_embed_link'  => (string) ($settings['map_embed_link'] ?? ''),
            'contact_socials' => function_exists('dameos_load_social_links') ? dameos_load_social_links() : [],
        ];
    }
}

if (!function_exists('dai_handle_quote_submit')) {
    /**
     * Handles POST service quote submission into dai_db.quote_requests.
     * @return array{error: string, success: string}
     */
    function dai_handle_quote_submit(): array
    {
        $error   = '';
        $success = (string) ($_SESSION['flash_services_success'] ?? '');
        unset($_SESSION['flash_services_success']);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !isset($_POST['submit_quote'])) {
            return ['error' => $error, 'success' => $success];
        }

        if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
            return ['error' => 'Security token validation failed. Please refresh.', 'success' => ''];
        }
        if (!verify_recaptcha('services')) {
            return ['error' => 'reCAPTCHA verification failed. Please verify you are not a robot.', 'success' => ''];
        }

        $name    = trim((string) ($_POST['name'] ?? ''));
        $email   = trim((string) ($_POST['email'] ?? ''));
        $service = trim((string) ($_POST['service'] ?? ''));
        $details = trim((string) ($_POST['details'] ?? ''));

        if ($name === '' || $email === '' || $service === '' || $details === '') {
            return ['error' => 'All form fields are required.', 'success' => ''];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['error' => 'Please enter a valid email address.', 'success' => ''];
        }

        try {
            $stmt = dai_db()->prepare('INSERT INTO quote_requests (name, email, service, details) VALUES (?, ?, ?, ?)');
            $stmt->execute([$name, $email, $service, $details]);
            dai_log('services', 'info', 'quote_received', 'Saved service quote request.', ['service' => $service]);
            $_SESSION['flash_services_success'] = 'Thank you! Your quote request has been submitted successfully. We will get back to you within 24 hours.';
            header('Location: ' . app_base_url() . 'services', true, 303);
            exit;
        } catch (Throwable $e) {
            dai_log('services', 'error', 'quote_save_failed', 'Failed saving quote request.', ['error' => $e->getMessage()]);
            return ['error' => 'An error occurred while saving your request. Please try again.', 'success' => ''];
        }
    }
}

if (!function_exists('dai_get_custom_services')) {
    /** @return array<int, array<string, mixed>> */
    function dai_get_custom_services(): array
    {
        try {
            return dai_db()->query('SELECT * FROM custom_services WHERE status = 1 ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            dai_log('services', 'warning', 'services_load_failed', 'Failed loading custom services.', ['error' => $e->getMessage()]);
            return [];
        }
    }
}

if (!function_exists('dai_get_companies_grouped')) {
    /** @return array{parent: array<int, array<string, mixed>>, sister: array<int, array<string, mixed>>, child: array<int, array<string, mixed>>} */
    function dai_get_companies_grouped(): array
    {
        $grouped = ['parent' => [], 'sister' => [], 'child' => []];
        try {
            $rows = admin_db()->query('SELECT * FROM companies ORDER BY sort_order ASC, name ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $row) {
                $type = strtolower(trim((string) ($row['type'] ?? '')));
                if (isset($grouped[$type])) {
                    $grouped[$type][] = $row;
                }
            }
        } catch (Throwable $e) {
            dai_log('companies', 'warning', 'companies_load_failed', 'Failed loading companies from admin DB.', ['error' => $e->getMessage()]);
        }
        return $grouped;
    }
}

/* ------------------------------------------------------------
 * 4. Direct Endpoint Dispatcher (When Called via .htaccess)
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
