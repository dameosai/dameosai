<?php
/**
 * Dameosai - Branded UI Error Page Renderer (100% Standalone & Crash-Proof)
 * Used centrally by all portals via https://dameosai.com/system/errors/{code}
 * NEVER requires config.php unconditionally so 500/503 pages always render even if DB/config fails.
 */
if (!function_exists('dameos_error_read_env_value')) {
    function dameos_error_read_env_value(string $key, string $default = ''): string
    {
        if (function_exists('dameos_env')) {
            $v = trim((string) (dameos_env($key, '') ?? ''));
            if ($v !== '') {
                return $v;
            }
        }
        if (!empty($_ENV[$key])) {
            return trim((string) $_ENV[$key]);
        }
        static $parsed = null;
        if ($parsed === null) {
            $parsed = [];
            $candidates = [
                '/home/sites/31a/f/ff536b85a5/.env',
                dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . '.env',
            ];
            foreach ($candidates as $envFile) {
                if (!is_file($envFile) || !is_readable($envFile)) {
                    continue;
                }
                $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                if (!is_array($lines)) {
                    continue;
                }
                foreach ($lines as $line) {
                    $line = trim($line);
                    if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                        continue;
                    }
                    [$k, $val] = explode('=', $line, 2);
                    $k = trim($k);
                    $val = trim($val);
                    if ((str_starts_with($val, '"') && str_ends_with($val, '"')) || (str_starts_with($val, "'") && str_ends_with($val, "'"))) {
                        $val = substr($val, 1, -1);
                    }
                    $parsed[$k] = $val;
                }
                break;
            }
        }
        return isset($parsed[$key]) && $parsed[$key] !== '' ? $parsed[$key] : $default;
    }
}

if (!function_exists('render_error_page')) {
function render_error_page(
    int $code,
    string $title,
    string $message,
    string $icon_svg,
    string $cta_label = 'Back to Home',
    string $cta_href = '/',
    ?string $secondary_label = null,
    ?string $secondary_href = null
): void {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }

    $siteUrl  = rtrim(dameos_error_read_env_value('SITE_URL', 'https://dameosai.com'), '/');
    $authBase = rtrim(dameos_error_read_env_value('AUTH_SITE_URL', 'https://auth.dameosai.com'), '/');
    $authUrl  = $authBase !== '' ? $authBase . '/login' : 'https://auth.dameosai.com/login';

    $settings = [];
    // Only touch DB settings when config is already safely loaded and this is not a 500/503 failure
    if (!in_array($code, [500, 503], true) && defined('DAMEOS_CENTRAL_CONFIG_LOADED') && function_exists('dameos_load_site_settings')) {
        try {
            $settings = dameos_load_site_settings();
        } catch (Throwable $e) {
            $settings = [];
        }
    }
    $siteName = trim((string) ($settings['site_name'] ?? 'Dameosai')) ?: 'Dameosai';
    $logoPath = trim((string) ($settings['logo_path'] ?? ''));
    $favPath  = trim((string) ($settings['favicon_path'] ?? ''));

    if ($cta_href === '/' && $siteUrl !== '') {
        $cta_href = $siteUrl . '/';
    } elseif (str_starts_with($cta_href, '/') && !str_starts_with($cta_href, '//') && $siteUrl !== '') {
        $cta_href = $siteUrl . $cta_href;
    }
    if ($secondary_href !== null && str_starts_with($secondary_href, '/') && !str_starts_with($secondary_href, '//') && $siteUrl !== '') {
        $secondary_href = $siteUrl . $secondary_href;
    }
    if ($secondary_label === null && in_array($code, [401, 403, 419], true)) {
        $secondary_label = 'Sign In';
        $secondary_href  = $authUrl;
    }

    $digits = str_split((string) $code);
    $esc    = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $middle_is_zero = (count($digits) === 3 && $digits[1] === '0');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo $code . ' — ' . $esc($title) . ' | ' . $esc($siteName); ?></title>
    <?php if ($favPath !== ''): ?>
        <link rel="icon" type="image/png" href="<?php echo $esc($siteUrl . '/' . ltrim($favPath, '/')); ?>">
    <?php endif; ?>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            min-height: 100vh;
            background: #f8fafc;
            background-image:
                radial-gradient(at 15% 15%, rgba(0, 102, 255, 0.08) 0, transparent 45%),
                radial-gradient(at 85% 85%, rgba(0, 102, 255, 0.06) 0, transparent 45%),
                radial-gradient(#dbe3ee 1px, transparent 1px);
            background-size: 100% 100%, 100% 100%, 28px 28px;
            color: #0a0a0a;
            display: flex;
            flex-direction: column;
            -webkit-font-smoothing: antialiased;
        }
        .err-nav {
            max-width: 1120px;
            width: 100%;
            margin: 0 auto;
            padding: 20px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .err-brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: #0a0a0a;
            font-weight: 800;
            font-size: 16px;
        }
        .err-brand img { height: 32px; width: auto; object-fit: contain; }
        .err-brand-dot {
            width: 30px; height: 30px; border-radius: 9px;
            background: #0066ff; color: #fff;
            display: inline-flex; align-items: center; justify-content: center;
            font-weight: 900; font-size: 13px;
        }
        .err-status-pill {
            font-size: 11px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase;
            color: #0066ff; background: #eff6ff; border: 1px solid #bfdbfe;
            padding: 6px 14px; border-radius: 999px;
        }
        .err-stage {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .err-card {
            max-width: 580px;
            width: 100%;
            background: rgba(255, 255, 255, 0.94);
            backdrop-filter: blur(12px);
            border: 1px solid #e2e8f0;
            border-radius: 28px;
            padding: clamp(32px, 5vw, 52px) clamp(24px, 5vw, 44px);
            box-shadow: 0 24px 60px -20px rgba(15, 23, 42, 0.12);
            text-align: center;
        }
        .code {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: clamp(8px, 2vw, 16px);
            margin-bottom: 22px;
            user-select: none;
            line-height: 1;
        }
        .digit {
            font-size: clamp(76px, 16vw, 136px);
            font-weight: 800;
            letter-spacing: -0.04em;
            color: #0a0a0a;
        }
        .ring {
            width: clamp(72px, 15vw, 120px);
            height: clamp(72px, 15vw, 120px);
            border-radius: 9999px;
            border: clamp(12px, 2.8vw, 22px) solid #0066ff;
            background: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-shadow: 0 12px 28px rgba(0, 102, 255, 0.18);
        }
        .ring svg { width: 52%; height: 52%; color: #0a0a0a; }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 14px;
            padding: 6px 14px;
            border-radius: 9999px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #0066ff;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.05em;
        }
        .badge svg { width: 15px; height: 15px; }
        h1 {
            font-size: clamp(24px, 4vw, 34px);
            font-weight: 800;
            letter-spacing: -0.025em;
            color: #0a0a0a;
            margin-bottom: 12px;
        }
        p {
            font-size: 15px;
            line-height: 1.65;
            color: #64748b;
            max-width: 440px;
            margin: 0 auto 28px;
        }
        .actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 12px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 11px 26px;
            border-radius: 9999px;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: transform 0.15s ease, background-color 0.15s ease, border-color 0.15s ease;
        }
        .btn:active { transform: scale(0.97); }
        .btn-primary {
            background: #0066ff;
            color: #ffffff;
            border: 1px solid #0066ff;
            box-shadow: 0 10px 24px -6px rgba(0, 102, 255, 0.35);
        }
        .btn-primary:hover { background: #0052cc; }
        .btn-secondary {
            background: #ffffff;
            color: #0a0a0a;
            border: 1px solid #e2e8f0;
        }
        .btn-secondary:hover { border-color: #0066ff; color: #0066ff; }
        .err-foot {
            text-align: center;
            padding: 18px 24px;
            font-size: 12px;
            color: #94a3b8;
        }
    </style>
</head>
<body>
    <header class="err-nav">
        <a href="<?php echo $esc($siteUrl . '/'); ?>" class="err-brand">
            <?php if ($logoPath !== ''): ?>
                <img src="<?php echo $esc($siteUrl . '/' . ltrim($logoPath, '/')); ?>" alt="<?php echo $esc($siteName); ?>">
            <?php else: ?>
                <span class="err-brand-dot">D</span>
                <span><?php echo $esc($siteName); ?></span>
            <?php endif; ?>
        </a>
        <span class="err-status-pill">Error <?php echo $code; ?></span>
    </header>

    <main class="err-stage" role="main">
        <div class="err-card">
            <?php if ($middle_is_zero): ?>
                <div class="code" aria-label="Error <?php echo $code; ?>">
                    <span class="digit"><?php echo $esc($digits[0]); ?></span>
                    <span class="ring" aria-hidden="true"><?php echo $icon_svg; ?></span>
                    <span class="digit"><?php echo $esc($digits[2]); ?></span>
                </div>
            <?php else: ?>
                <div class="badge" aria-hidden="true">
                    <?php echo $icon_svg; ?>
                    <span>HTTP <?php echo $code; ?></span>
                </div>
                <div class="code" aria-label="Error <?php echo $code; ?>">
                    <span class="digit"><?php echo $code; ?></span>
                </div>
            <?php endif; ?>

            <h1><?php echo $esc($title); ?></h1>
            <p><?php echo $esc($message); ?></p>

            <div class="actions">
                <a href="<?php echo $esc($cta_href); ?>" class="btn btn-primary"><?php echo $esc($cta_label); ?></a>
                <?php if ($secondary_label !== null && $secondary_href !== null): ?>
                    <a href="<?php echo $esc($secondary_href); ?>" class="btn btn-secondary"><?php echo $esc($secondary_label); ?></a>
                <?php else: ?>
                    <button type="button" onclick="history.back()" class="btn btn-secondary">Go Back</button>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <footer class="err-foot">&copy; <?php echo date('Y'); ?> <?php echo $esc($siteName); ?>. All rights reserved.</footer>
</body>
</html>
<?php
    exit;
}
}
