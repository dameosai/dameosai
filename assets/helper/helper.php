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
 * Portal URL Variables (Strictly From Centralized .env — No Fallbacks)
 * ------------------------------------------------------------ */
$dai_urls     = function_exists('dameos_portal_urls') ? dameos_portal_urls() : [];
$site_url     = (string) ($dai_urls['site'] ?? '');
$auth_url     = (string) ($dai_urls['auth'] ?? '');
$policies_url = (string) ($dai_urls['policies'] ?? '');
$lms_url      = (string) ($dai_urls['lms'] ?? '');
$pms_url      = (string) ($dai_urls['pms'] ?? '');
$hrms_url     = (string) ($dai_urls['hrms'] ?? '');
$support_url  = (string) ($dai_urls['support'] ?? '');
$admin_url    = (string) ($dai_urls['admin'] ?? '');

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
