<?php
/**
 * Dameosai - Under Scheduled Maintenance Page (UI-Based, Zero Tailwind CDN)
 */
require_once dirname(__DIR__) . '/assets/helper/helper.php';
$base_url = function_exists('dai_site_url') ? dai_site_url() : app_base_url();
$settings = function_exists('dameos_load_site_settings') ? dameos_load_site_settings() : [];

if ((string) ($settings['maintenance_mode'] ?? '0') !== '1') {
    header('Location: ' . $base_url, true, 302);
    exit;
}

if (!headers_sent()) {
    http_response_code(503);
    header('Retry-After: 1800');
}

$site_name     = trim((string) ($settings['site_name'] ?? 'Dameosai')) ?: 'Dameosai';
$favicon_path  = trim((string) ($settings['favicon_path'] ?? ''));
$logo_path     = trim((string) ($settings['logo_path'] ?? ''));
$contact_email = trim((string) ($settings['contact_email'] ?? 'support@dameosai.com'));
$auth_login    = function_exists('dai_auth_url') ? dai_auth_url('login') : 'https://auth.dameosai.com/login';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Scheduled Maintenance - <?php echo h($site_name); ?></title>
    <?php if ($favicon_path !== ''): ?>
        <link rel="icon" type="image/png" href="<?php echo h(rtrim($base_url, '/') . '/' . ltrim($favicon_path, '/')); ?>" />
    <?php endif; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Inter', system-ui, sans-serif;
            min-height: 100vh;
            background: #f8fafc;
            background-image:
                radial-gradient(at 10% 10%, rgba(0, 102, 255, 0.09) 0, transparent 45%),
                radial-gradient(at 90% 90%, rgba(0, 102, 255, 0.06) 0, transparent 45%),
                radial-gradient(#dbe3ee 1px, transparent 1px);
            background-size: 100% 100%, 100% 100%, 28px 28px;
            color: #0a0a0a;
            display: flex;
            flex-direction: column;
        }
        .m-nav { max-width: 1120px; width: 100%; margin: 0 auto; padding: 20px 24px; display: flex; align-items: center; justify-content: space-between; }
        .m-brand { display: inline-flex; align-items: center; gap: 10px; text-decoration: none; color: #0a0a0a; font-weight: 800; font-size: 16px; }
        .m-brand img { height: 32px; width: auto; }
        .m-pill { font-size: 11px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #b45309; background: #fffbeb; border: 1px solid #fde68a; padding: 6px 14px; border-radius: 999px; }
        .m-stage { flex: 1; display: flex; align-items: center; justify-content: center; padding: 24px; }
        .m-card { max-width: 560px; width: 100%; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 28px; padding: clamp(32px, 5vw, 52px); box-shadow: 0 24px 60px -20px rgba(15, 23, 42, 0.12); text-align: center; }
        .m-icon { width: 72px; height: 72px; margin: 0 auto 22px; border-radius: 22px; background: #eff6ff; color: #0066ff; display: flex; align-items: center; justify-content: center; }
        h1 { font-size: clamp(24px, 4vw, 34px); font-weight: 800; letter-spacing: -0.025em; margin-bottom: 12px; }
        p { font-size: 15px; line-height: 1.65; color: #64748b; margin-bottom: 26px; }
        .m-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 11px 24px; border-radius: 999px; font-size: 13px; font-weight: 700; text-decoration: none; }
        .btn-primary { background: #0066ff; color: #fff; }
        .btn-primary:hover { background: #0052cc; }
        .btn-outline { background: #fff; color: #0a0a0a; border: 1px solid #e2e8f0; }
        .btn-outline:hover { border-color: #0066ff; color: #0066ff; }
        .m-foot { text-align: center; padding: 18px 24px; font-size: 12px; color: #94a3b8; }
    </style>
</head>
<body>
    <header class="m-nav">
        <a href="<?php echo h($base_url); ?>" class="m-brand">
            <?php if ($logo_path !== ''): ?>
                <img src="<?php echo h(rtrim($base_url, '/') . '/' . ltrim($logo_path, '/')); ?>" alt="<?php echo h($site_name); ?>">
            <?php else: ?>
                <span><?php echo h($site_name); ?></span>
            <?php endif; ?>
        </a>
        <span class="m-pill">Scheduled Maintenance</span>
    </header>

    <main class="m-stage">
        <div class="m-card">
            <div class="m-icon" aria-hidden="true">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
            </div>
            <h1>We’re Upgrading Systems</h1>
            <p>We’re performing scheduled maintenance to improve speed, security, and reliability. We’ll be back online shortly.</p>
            <div class="m-actions">
                <a href="mailto:<?php echo h($contact_email); ?>" class="btn btn-primary">Contact Support</a>
                <a href="<?php echo h($auth_login); ?>" class="btn btn-outline">Admin Sign In</a>
            </div>
        </div>
    </main>

    <footer class="m-foot">&copy; <?php echo date('Y'); ?> <?php echo h($site_name); ?>. All rights reserved.</footer>
</body>
</html>
