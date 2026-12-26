<?php
/**
 * Dameosai - Shared Error Page Renderer
 */
function render_error_page(
    int $code,
    string $title,
    string $message,
    string $icon_svg,
    string $cta_label = 'Back to home',
    string $cta_href = '/',
    ?string $secondary_label = null,
    ?string $secondary_href = null
): void {
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }

    $digits = str_split((string)$code);
    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $safe_title = $esc($title);
    $safe_msg = $esc($message);
    $safe_cta = $esc($cta_label);
    $safe_href = $esc($cta_href);

    $middle_is_zero = (count($digits) === 3 && $digits[1] === '0');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo $code . ' — ' . $safe_title; ?> | Dameosai</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { height: 100%; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background-color: #ffffff;
            background-image: radial-gradient(#dbe3ee 1px, transparent 1px);
            background-size: 28px 28px;
            color: #0a0a0a;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            -webkit-font-smoothing: antialiased;
        }
        .wrap {
            max-width: 620px;
            width: 100%;
            text-align: center;
        }
        .code {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: clamp(8px, 2vw, 18px);
            margin-bottom: 24px;
            user-select: none;
            line-height: 1;
        }
        .digit {
            font-size: clamp(92px, 22vw, 178px);
            font-weight: 800;
            letter-spacing: -0.04em;
            color: #0a0a0a;
        }
        .ring {
            width: clamp(86px, 20vw, 154px);
            height: clamp(86px, 20vw, 154px);
            border-radius: 9999px;
            border: clamp(16px, 3.6vw, 28px) solid #0066ff;
            background: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .ring svg {
            width: 56%;
            height: 56%;
            color: #0a0a0a;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 18px;
            padding: 6px 14px;
            border-radius: 9999px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #0066ff;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.04em;
        }
        .badge svg { width: 16px; height: 16px; }
        h1 {
            font-size: clamp(28px, 5vw, 44px);
            font-weight: 800;
            letter-spacing: -0.025em;
            color: #0a0a0a;
            margin-bottom: 14px;
        }
        p {
            font-size: clamp(14px, 2vw, 16px);
            line-height: 1.65;
            color: #64748b;
            max-width: 460px;
            margin: 0 auto 30px;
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
            padding: 13px 28px;
            border-radius: 9999px;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            transition: transform 0.15s ease, background-color 0.15s ease, border-color 0.15s ease;
        }
        .btn:active { transform: scale(0.97); }
        .btn-primary {
            background: #0066ff;
            color: #ffffff;
        }
        .btn-primary:hover { background: #0052cc; }
        .btn-secondary {
            background: #ffffff;
            color: #0a0a0a;
            border: 1px solid #e2e8f0;
        }
        .btn-secondary:hover { border-color: #0066ff; color: #0066ff; }
    </style>
</head>
<body>
    <main class="wrap" role="main">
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

        <h1><?php echo $safe_title; ?></h1>
        <p><?php echo $safe_msg; ?></p>

        <div class="actions">
            <a href="<?php echo $safe_href; ?>" class="btn btn-primary"><?php echo $safe_cta; ?></a>
            <?php if ($secondary_label !== null && $secondary_href !== null): ?>
                <a href="<?php echo $esc($secondary_href); ?>" class="btn btn-secondary"><?php echo $esc($secondary_label); ?></a>
            <?php endif; ?>
        </div>
    </main>
</body>
</html>
<?php
    exit;
}
