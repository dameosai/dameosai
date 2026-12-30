<?php
declare(strict_types=1);

/* ============================================================
 * DameosAI - Centralized Helper & Bootstrap
 * Links directly to /home/sites/31a/f/ff536b85a5/components/db/config.php
 * (falls back to parent workspace locally).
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
 * Convenience URL Wrappers (From Centralized .env)
 * ------------------------------------------------------------ */
$site_url     = function_exists('dai_site_url') ? dai_site_url() : '/';
$auth_url     = function_exists('dai_auth_url') ? dai_auth_url() : '/auth/';
$policies_url = function_exists('dai_policies_url') ? dai_policies_url() : '/policies/';
$lms_url      = function_exists('dai_lms_url') ? dai_lms_url() : 'https://lms.dameosai.com/';
$pms_url      = function_exists('dai_pms_url') ? dai_pms_url() : 'https://pms.dameosai.com/';
$hrms_url     = function_exists('dai_hrms_url') ? dai_hrms_url() : 'https://hrms.dameosai.com/';
$support_url  = function_exists('dai_support_url') ? dai_support_url() : 'https://support.dameosai.com/';
$admin_url    = function_exists('dai_admin_url') ? dai_admin_url() : 'https://admin.dameosai.com/';

if (!function_exists('dai_asset_url')) {
    function dai_asset_url(string $relativePath): string
    {
        $clean    = ltrim($relativePath, '/');
        $diskPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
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
