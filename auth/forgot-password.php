<?php
/**
 * Dameosai - Multi-Step OTP Password Recovery Portal
 * Step 1: Username or Email lookup
 * Step 2: Send 6-digit OTP via Email or WhatsApp (no reset link)
 * Step 3: Verify 6-digit OTP (same 6-box input as login MFA, 60s resend timer)
 * Step 4: Enter New & Confirm Password
 */
require_once dirname(__DIR__) . '/db/config.php';
require_once dirname(__DIR__) . '/assets/helper/notice.php';
require_once dirname(__DIR__) . '/assets/helper/auth_log.php';

header('Cache-Control: private, no-store, max-age=0');
header('CDN-Cache-Control: no-store');

function pw_mask_email(string $email): string {
    [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return $domain !== '' ? substr($local, 0, 1) . '***@' . $domain : '[invalid]';
}

function pw_mask_phone(string $phone): string {
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    if (strlen($digits) < 6) return '***';
    return '+' . substr($digits, 0, 2) . str_repeat('*', max(3, strlen($digits) - 5)) . substr($digits, -3);
}

$flash_notice = consume_auth_notice();
$error_message = '';
$success_message = '';

// Cancel / restart flow cleanly
if (isset($_GET['restart'])) {
    unset($_SESSION['pw_reset']);
    header('Location: forgot-password', true, 303);
    exit;
}

// Expire stale reset sessions after 30 minutes
if (!empty($_SESSION['pw_reset']) && (time() - (int)($_SESSION['pw_reset']['started_at'] ?? 0)) > 1800) {
    unset($_SESSION['pw_reset']);
}

$reset = $_SESSION['pw_reset'] ?? null;
$redirect_with_notice = static function (string $message, string $type = 'error'): never {
    $_SESSION['toast_message'] = $message;
    $_SESSION['toast_type'] = $type;
    header('Location: forgot-password', true, 303);
    exit;
};

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string)($_POST['action'] ?? '');
        $csrf = (string)($_POST['csrf_token'] ?? '');
        if ($csrf === '' || !verify_csrf_token($csrf)) {
            log_auth_event('Password Reset Failed', ['Stage' => 'CSRF validation', 'Action' => $action]);
            $redirect_with_notice('Security token validation failed. Please refresh and try again.', 'error');
        }

        // STEP 1: Lookup user by Username OR Email
        if ($action === 'lookup') {
            if (!verify_recaptcha('forgot')) {
                log_auth_event('Password Reset Failed', ['Stage' => 'reCAPTCHA validation']);
                $redirect_with_notice('reCAPTCHA verification failed. Please verify you are not a robot.', 'error');
            }
            $identifier = trim((string)($_POST['identifier'] ?? ''));
            if ($identifier === '') {
                $redirect_with_notice('Please enter your username or email address.', 'error');
            }
            $stmt = $pdo->prepare('SELECT id, name, username, email, phone, two_factor_email, two_factor_whatsapp_phone FROM users WHERE LOWER(email) = LOWER(?) OR LOWER(username) = LOWER(?) LIMIT 1');
            $stmt->execute([$identifier, $identifier]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                log_auth_event('Password Reset Requested', ['Account Found' => false]);
                $redirect_with_notice("We couldn't find an account with that username or email address.", 'error');
            }

            $email_target = trim((string)($user['two_factor_email'] ?? '')) ?: trim((string)$user['email']);
            $phone_target = trim((string)($user['two_factor_whatsapp_phone'] ?? '')) ?: trim((string)($user['phone'] ?? ''));
            $has_whatsapp = strlen(preg_replace('/\D+/', '', $phone_target) ?? '') >= 8;

            $_SESSION['pw_reset'] = [
                'user_id' => $user['id'],
                'name' => (string)$user['name'],
                'email' => $email_target,
                'phone' => $has_whatsapp ? $phone_target : '',
                'has_whatsapp' => $has_whatsapp,
                'masked_email' => pw_mask_email($email_target),
                'masked_phone' => $has_whatsapp ? pw_mask_phone($phone_target) : '',
                'step' => 'send',
                'channel' => 'email',
                'otp_hash' => '',
                'otp_expires_at' => 0,
                'last_sent_at' => 0,
                'attempts' => 0,
                'verified' => false,
                'started_at' => time(),
            ];
            log_auth_event('Password Reset Lookup Succeeded', ['User ID' => (string)$user['id'], 'Has WhatsApp' => $has_whatsapp]);
            header('Location: forgot-password', true, 303);
            exit;
        }

        // STEP 2 / RESEND: Send 6-digit OTP via Email or WhatsApp (60s cooldown)
        if ($action === 'send_otp') {
            if (!$reset || empty($reset['user_id'])) {
                $redirect_with_notice('Your reset session expired. Please start again.', 'error');
            }
            $cooldown_left = 60 - (time() - (int)($reset['last_sent_at'] ?? 0));
            if ($cooldown_left > 0) {
                $redirect_with_notice("Please wait {$cooldown_left} seconds before requesting another OTP.", 'error');
            }
            $channel = strtolower(trim((string)($_POST['channel'] ?? 'email')));
            if (!in_array($channel, ['email', 'whatsapp'], true)) {
                $channel = 'email';
            }
            if ($channel === 'whatsapp' && empty($reset['has_whatsapp'])) {
                $redirect_with_notice('No WhatsApp number is linked to this account. Please choose Email.', 'error');
            }

            $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $sent = false;
            $expiry_minutes = max(1, min(60, (int)($_ENV['WHATSAPP_OTP_EXPIRY_MINUTES'] ?? 10)));

            if ($channel === 'whatsapp') {
                $sent = send_whatsapp_verification_code((string)$reset['phone'], $otp, 'password_recovery');
                if (!$sent) {
                    log_auth_event('Password Reset OTP Delivery Failed', ['User ID' => (string)$reset['user_id'], 'Channel' => 'whatsapp']);
                    $redirect_with_notice('We could not send your WhatsApp verification code. Please try Email or try again later.', 'error');
                }
            } else {
                try {
                    $subject = 'Your Dameosai Password Reset Code';
                    $body = '
                    <div style="font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; max-width: 500px; margin: 0 auto; padding: 30px; border: 1px solid #e0e0e0; border-radius: 18px; background: #ffffff;">
                        <div style="text-align: center; margin-bottom: 20px;">' . auth_email_logo_html() . '</div>
                        <h3 style="color: #1d1d1f; font-size: 18px; font-weight: 600; margin: 0 0 10px 0;">Password Reset Verification Code</h3>
                        <p style="color: #515154; font-size: 14px; line-height: 1.5; margin: 0 0 20px 0;">Use the 6-digit code below to verify your identity and reset your password. This code expires in ' . $expiry_minutes . ' minutes.</p>
                        <div style="text-align: center; margin: 25px 0; padding: 16px; background: #f5f7fb; border: 1px solid #dbe4f0; border-radius: 12px;">
                            <span style="font-family: monospace; font-size: 32px; font-weight: 800; letter-spacing: 8px; color: #0066cc;">' . h($otp) . '</span>
                        </div>
                        <p style="color: #7a7a7a; font-size: 12px; line-height: 1.5; margin: 0;">If you did not request this code, you can safely ignore this email.</p>
                    </div>';
                    $debug = '';
                    $sent = send_smtp_email((string)$reset['email'], $subject, $body, 'no-reply@dameosai.com', 'Dameosai Security', $debug);
                } catch (Throwable $mail_err) {
                    log_auth_event('Password Reset OTP Delivery Failed', ['User ID' => (string)$reset['user_id'], 'Channel' => 'email'], $mail_err);
                    $sent = false;
                }
                if (!$sent) {
                    $redirect_with_notice('We could not send the OTP email right now. Please try again shortly.', 'error');
                }
            }

            $_SESSION['pw_reset']['channel'] = $channel;
            $_SESSION['pw_reset']['otp_hash'] = password_hash($otp, PASSWORD_DEFAULT);
            $_SESSION['pw_reset']['otp_expires_at'] = time() + ($expiry_minutes * 60);
            $_SESSION['pw_reset']['last_sent_at'] = time();
            $_SESSION['pw_reset']['attempts'] = 0;
            $_SESSION['pw_reset']['step'] = 'verify';

            log_auth_event('Password Reset OTP Sent', ['User ID' => (string)$reset['user_id'], 'Channel' => $channel]);
            $dest = $channel === 'whatsapp' ? $reset['masked_phone'] : $reset['masked_email'];
            $redirect_with_notice("A 6-digit verification code has been sent to {$dest}.", 'success');
        }

        // STEP 3: Verify 6-digit OTP
        if ($action === 'verify_otp') {
            if (!$reset || empty($reset['otp_hash'])) {
                $redirect_with_notice('Please request a verification code first.', 'error');
            }
            $code = preg_replace('/\D+/', '', (string)($_POST['otp_code'] ?? '')) ?? '';
            if (strlen($code) !== 6) {
                $redirect_with_notice('Please enter the complete 6-digit verification code.', 'error');
            }
            if (time() > (int)($reset['otp_expires_at'] ?? 0)) {
                $redirect_with_notice('Your verification code has expired. Please request a new code.', 'error');
            }
            if ((int)($reset['attempts'] ?? 0) >= 5) {
                unset($_SESSION['pw_reset']['otp_hash']);
                $_SESSION['pw_reset']['step'] = 'send';
                $redirect_with_notice('Too many invalid attempts. Please request a new verification code.', 'error');
            }
            if (!password_verify($code, (string)$reset['otp_hash'])) {
                $_SESSION['pw_reset']['attempts'] = (int)($reset['attempts'] ?? 0) + 1;
                log_auth_event('Password Reset OTP Invalid', ['User ID' => (string)$reset['user_id'], 'Attempts' => $_SESSION['pw_reset']['attempts']]);
                $redirect_with_notice('Invalid verification code. Please try again.', 'error');
            }

            $_SESSION['pw_reset']['verified'] = true;
            $_SESSION['pw_reset']['otp_hash'] = '';
            $_SESSION['pw_reset']['step'] = 'reset';
            log_auth_event('Password Reset OTP Verified', ['User ID' => (string)$reset['user_id']]);
            $redirect_with_notice('Code verified. Please enter your new password.', 'success');
        }

        // STEP 4: Save New Password
        if ($action === 'reset_password') {
            if (!$reset || empty($reset['verified']) || empty($reset['user_id'])) {
                $redirect_with_notice('Please verify your OTP before resetting your password.', 'error');
            }
            $new_pass = (string)($_POST['new_password'] ?? '');
            $confirm_pass = (string)($_POST['confirm_password'] ?? '');
            if (strlen($new_pass) < 8 || strlen($new_pass) > 72) {
                $redirect_with_notice('Password must be between 8 and 72 characters.', 'error');
            }
            if ($new_pass !== $confirm_pass) {
                $redirect_with_notice('New password and confirm password do not match.', 'error');
            }

            $hash = password_hash($new_pass, PASSWORD_DEFAULT);
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$hash, $reset['user_id']]);
            $pdo->prepare('DELETE FROM user_sessions WHERE user_id = ?')->execute([$reset['user_id']]);
            $pdo->commit();

            log_auth_event('Password Reset Completed', ['User ID' => (string)$reset['user_id']]);
            unset($_SESSION['pw_reset']);
            $_SESSION['toast_message'] = 'Your password has been updated successfully. Please sign in.';
            $_SESSION['toast_type'] = 'success';
            header('Location: login', true, 303);
            exit;
        }
    }
} catch (Throwable $request_error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    log_auth_event('Password Reset Processing Failed', ['Stage' => 'request processing'], $request_error);
    $error_message = 'We could not process your password reset request right now. Please try again shortly.';
}

$reset = $_SESSION['pw_reset'] ?? null;
$step = $reset['step'] ?? 'lookup';
$cooldown_remaining = 0;
if ($reset && !empty($reset['last_sent_at'])) {
    $cooldown_remaining = max(0, 60 - (time() - (int)$reset['last_sent_at']));
}

// Fetch favicon from settings
$favicon_path = '';
try {
    $fav_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'favicon_path' LIMIT 1");
    $fav_stmt->execute();
    $favicon_path = $fav_stmt->fetchColumn() ?: '';
} catch (PDOException $e) {
    log_auth_event('Authentication Page Settings Lookup Failed', ['Stage' => 'favicon settings lookup'], $e);
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="Dameosai - Recover Password">
    <link rel="icon" type="image/png" href="../<?php echo h($favicon_path); ?>" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
      tailwind.config = {
        darkMode: ['class', '[data-theme="dark"]'],
        theme: {
          extend: {
            colors: { brand: { primary: '#0066cc', brandsec: '#0071e3' } },
            fontFamily: { sans: ['Inter', 'sans-serif'], heading: ['SF Pro Display', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'] }
          }
        }
      }
    </script>
    <link rel="stylesheet" href="../assets/css/style.css" />
    <script src="https://code.iconify.design/iconify-icon/1.0.8/iconify-icon.min.js"></script>
    <script src="https://code.iconify.design/3/3.1.0/iconify.min.js"></script>
    <?php if ($step === 'lookup' && is_recaptcha_enabled('forgot')): ?>
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <?php endif; ?>
    <title>Recover Password - Dameosai</title>
    <link href="https://fonts.cdnfonts.com/css/sreda" rel="stylesheet" />
    <style>html,body{font-family:'Sreda','Roboto Slab','Inter',sans-serif;}</style>
    <link rel="preload" href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" rel="stylesheet"></noscript>
    <script defer src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
    <noscript><style>.site-loading-skeleton{display:none!important}[data-aos]{opacity:1!important;transform:none!important}</style></noscript>
</head>
<body class="bg-[#f5f5f7] font-sans min-h-screen flex flex-col transition-colors duration-300">
    <div class="site-loading-skeleton" aria-hidden="true"><span></span><span></span><span></span><span></span></div>

    <div data-aos="fade-up" class="auth-shell flex flex-col lg:flex-row justify-center items-stretch min-h-screen w-full max-w-6xl mx-auto px-4 sm:px-6 lg:px-10 py-8 sm:py-12">
        <aside class="auth-showcase hidden lg:flex flex-col justify-between w-full max-w-xl min-h-[680px] p-12 text-white relative overflow-hidden">
            <a href="../" class="relative z-10 font-semibold tracking-[.24em] text-sm">DAMEOSAI</a>
            <div class="relative z-10 max-w-md">
                <span class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-4 py-2 text-xs text-white/80"><span class="w-2 h-2 rounded-full bg-cyan-300"></span> Account recovery</span>
                <h2 class="mt-7 text-5xl xl:text-6xl leading-[1.05] font-semibold tracking-tight">A fresh start<br>is <span class="text-cyan-200">one step away.</span></h2>
                <p class="mt-6 text-base leading-7 text-white/70">Verify your identity with a one-time code via Email or WhatsApp and set a new password securely.</p>
            </div>
            <div class="relative z-10 text-xs text-white/50">© <?php echo date('Y'); ?> Dameosai. All rights reserved.</div>
        </aside>

        <div class="auth-card w-full max-w-md bg-white rounded-[18px] border border-[#e0e0e0] shadow-apple-product p-8 relative animate-fade-in">
            <!-- Step indicator -->
            <?php
            $step_num = ['lookup' => 1, 'send' => 2, 'verify' => 3, 'reset' => 4][$step] ?? 1;
            ?>
            <div class="flex items-center justify-center gap-2 mb-4" aria-label="Recovery progress">
                <?php for ($s = 1; $s <= 4; $s++): ?>
                    <span class="h-1.5 rounded-full transition-all <?php echo $s <= $step_num ? 'w-8 bg-[#0066cc]' : 'w-4 bg-[#e0e0e0]'; ?>"></span>
                <?php endfor; ?>
            </div>

            <div class="text-center font-text">
                <h1 class="text-3xl font-semibold text-center mt-2 mb-2 text-[#1d1d1f] font-display tracking-apple-tight">
                    <?php if ($step === 'lookup'): ?>Reset Password
                    <?php elseif ($step === 'send'): ?>Send OTP
                    <?php elseif ($step === 'verify'): ?>Verify Code
                    <?php else: ?>New Password<?php endif; ?>
                </h1>
                <p class="text-center text-[#7a7a7a] mb-6 text-sm font-normal">
                    <?php if ($step === 'lookup'): ?>Enter your username or email address to continue.
                    <?php elseif ($step === 'send'): ?>Choose where to receive your 6-digit verification code.
                    <?php elseif ($step === 'verify'): ?>Enter the 6-digit code sent to <?php echo h(($reset['channel'] ?? 'email') === 'whatsapp' ? ($reset['masked_phone'] ?? '') : ($reset['masked_email'] ?? '')); ?>.
                    <?php else: ?>Create a strong new password for your account.<?php endif; ?>
                </p>
            </div>

            <?php if (!empty($error_message)): render_auth_notice($error_message, 'error'); endif; ?>
            <?php if (!empty($success_message)): render_auth_notice($success_message, 'success'); endif; ?>
            <?php if ($flash_notice['message'] !== ''): render_auth_notice($flash_notice['message'], $flash_notice['type']); endif; ?>

            <?php if ($step === 'lookup'): ?>
                <!-- STEP 1: Username or Email -->
                <form method="POST" action="" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">
                    <input type="hidden" name="action" value="lookup">
                    <div class="space-y-1">
                        <label for="forgot-identifier" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Username or Email</label>
                        <input id="forgot-identifier" name="identifier" type="text" required autofocus autocomplete="username"
                            class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a]"
                            placeholder="Enter username or email">
                    </div>

                    <?php if (is_recaptcha_enabled('forgot')): ?>
                    <div class="py-2 flex justify-center">
                        <div class="g-recaptcha" data-sitekey="<?php echo h(get_recaptcha_site_key()); ?>"></div>
                    </div>
                    <?php endif; ?>

                    <button type="submit" class="w-full bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold py-3 rounded-full text-sm transition-all active-scale mt-2 cursor-pointer">Continue</button>
                </form>

            <?php elseif ($step === 'send'): ?>
                <!-- STEP 2: Send OTP with Channel Dropdown (Email / WhatsApp) -->
                <form method="POST" action="" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">
                    <input type="hidden" name="action" value="send_otp">
                    <div class="p-3.5 rounded-xl bg-[#f5f7fb] border border-[#e2e8f0] text-xs text-[#334155]">
                        <div class="font-semibold text-[#0f172a]">Account found: <?php echo h($reset['masked_email'] ?? ''); ?></div>
                        <?php if (!empty($reset['has_whatsapp'])): ?>
                            <div class="text-[#64748b] mt-0.5">WhatsApp: <?php echo h($reset['masked_phone'] ?? ''); ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="space-y-1">
                        <label for="otp-channel" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Send OTP via</label>
                        <select id="otp-channel" name="channel" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors">
                            <option value="email">Email (<?php echo h($reset['masked_email'] ?? ''); ?>)</option>
                            <?php if (!empty($reset['has_whatsapp'])): ?>
                                <option value="whatsapp">WhatsApp (<?php echo h($reset['masked_phone'] ?? ''); ?>)</option>
                            <?php endif; ?>
                        </select>
                    </div>

                    <button type="submit" class="w-full bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold py-3 rounded-full text-sm transition-all active-scale mt-2 cursor-pointer">Send OTP</button>
                    <div class="text-center pt-1">
                        <a href="forgot-password?restart=1" class="text-xs text-[#7a7a7a] hover:text-[#0066cc] hover:underline font-semibold">Use a different account</a>
                    </div>
                </form>

            <?php elseif ($step === 'verify'): ?>
                <!-- STEP 3: 6-Box OTP Input (Same structure as login MFA) + 60s Resend Timer -->
                <form method="POST" action="" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">
                    <input type="hidden" name="action" value="verify_otp">
                    <div class="space-y-2">
                        <label for="reset-otp-0" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Verification Code</label>
                        <input type="hidden" name="otp_code" data-otp-value>
                        <div class="flex justify-center gap-2" data-otp-group aria-label="Six digit verification code">
                            <?php for ($digit_index = 0; $digit_index < 6; $digit_index++): ?>
                                <input type="text" inputmode="numeric" pattern="[0-9]" maxlength="1" required
                                    id="reset-otp-<?php echo $digit_index; ?>"
                                    aria-label="Verification digit <?php echo $digit_index + 1; ?>"
                                    autocomplete="<?php echo $digit_index === 0 ? 'one-time-code' : 'off'; ?>"
                                    <?php echo $digit_index === 0 ? 'autofocus' : ''; ?>
                                    class="h-12 w-11 sm:h-14 sm:w-12 rounded-xl border border-[#e0e0e0] bg-[#fafafc] text-center text-lg font-bold text-[#1d1d1f] outline-none transition-colors focus:border-[#0066cc] focus:ring-2 focus:ring-[#0066cc]/10"
                                    data-otp-digit>
                            <?php endfor; ?>
                        </div>
                    </div>

                    <button type="submit" class="w-full bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold py-3.5 rounded-full text-sm transition-all active-scale cursor-pointer">Verify Code</button>
                </form>

                <!-- Resend OTP Dropdown + 60s Cooldown Timer -->
                <form method="POST" action="" class="mt-5 pt-4 border-t border-[#efefef] space-y-3">
                    <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">
                    <input type="hidden" name="action" value="send_otp">
                    <div class="flex items-center gap-2">
                        <select name="channel" aria-label="Resend OTP channel" class="flex-1 px-3 py-2 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-xs outline-none text-[#1d1d1f] focus:border-[#0066cc]">
                            <option value="email" <?php echo ($reset['channel'] ?? 'email') === 'email' ? 'selected' : ''; ?>>Email</option>
                            <?php if (!empty($reset['has_whatsapp'])): ?>
                                <option value="whatsapp" <?php echo ($reset['channel'] ?? '') === 'whatsapp' ? 'selected' : ''; ?>>WhatsApp</option>
                            <?php endif; ?>
                        </select>
                        <button type="submit" id="resend-otp-btn" data-cooldown="<?php echo (int)$cooldown_remaining; ?>"
                            <?php echo $cooldown_remaining > 0 ? 'disabled' : ''; ?>
                            class="px-4 py-2 rounded-full text-xs font-semibold border transition-colors <?php echo $cooldown_remaining > 0 ? 'border-[#e0e0e0] text-[#94a3b8] bg-[#f8fafc] cursor-not-allowed' : 'border-[#0066cc] text-[#0066cc] bg-white hover:bg-[#eff6ff] cursor-pointer'; ?>">
                            <?php echo $cooldown_remaining > 0 ? "Send OTP ({$cooldown_remaining}s)" : 'Send OTP'; ?>
                        </button>
                    </div>
                    <div class="text-center">
                        <a href="forgot-password?restart=1" class="text-xs text-[#7a7a7a] hover:text-[#0066cc] hover:underline font-semibold">Cancel &amp; Start Over</a>
                    </div>
                </form>

            <?php else: ?>
                <!-- STEP 4: New & Confirm Password -->
                <form method="POST" action="" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">
                    <input type="hidden" name="action" value="reset_password">
                    <div class="space-y-1 relative">
                        <label for="reset-pass" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">New Password</label>
                        <input id="reset-pass" name="new_password" type="password" required minlength="8" maxlength="72" autocomplete="new-password"
                            class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a]"
                            placeholder="Enter new password (8–72 chars)">
                        <span class="password-toggle" title="Show/Hide Password"><iconify-icon icon="mdi:eye-off" class="text-lg"></iconify-icon></span>
                    </div>

                    <div class="space-y-1 relative">
                        <label for="reset-confirm" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Confirm Password</label>
                        <input id="reset-confirm" name="confirm_password" type="password" required minlength="8" maxlength="72" autocomplete="new-password"
                            class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a]"
                            placeholder="Confirm new password">
                        <span class="password-toggle" title="Show/Hide Password"><iconify-icon icon="mdi:eye-off" class="text-lg"></iconify-icon></span>
                    </div>

                    <button type="submit" class="w-full bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold py-3 rounded-full text-sm transition-all active-scale mt-2 cursor-pointer">Save New Password</button>
                </form>
            <?php endif; ?>

            <div class="text-center mt-6 text-xs text-[#7a7a7a] font-text">
                Remember your password?
                <a href="login" class="text-[#0066cc] font-semibold hover:underline font-text">Sign In Here</a>
            </div>
        </div>
    </div>

    <script>
        const theme = localStorage.getItem("dameosai_theme") || "light";
        document.documentElement.setAttribute("data-theme", theme);
        document.documentElement.classList.toggle("dark", theme === "dark");

        // 6-box OTP input handler (same structure & UX as auth/login.php)
        document.querySelectorAll('[data-otp-group]').forEach((group) => {
            const fields = Array.from(group.querySelectorAll('[data-otp-digit]'));
            const hidden = group.closest('form')?.querySelector('[data-otp-value]');
            if (!hidden || fields.length !== 6) return;
            const sync = () => { hidden.value = fields.map((f) => f.value).join(''); };
            const fill = (start, value) => {
                value.replace(/\D/g, '').slice(0, fields.length - start).split('').forEach((digit, offset) => {
                    if (fields[start + offset]) fields[start + offset].value = digit;
                });
                sync();
                (fields.find((f) => !f.value) || fields[fields.length - 1]).focus();
            };
            fields.forEach((field, index) => {
                field.addEventListener('input', () => {
                    const digits = field.value.replace(/\D/g, '');
                    if (digits.length > 1) { fill(index, digits); return; }
                    field.value = digits;
                    sync();
                    if (digits && fields[index + 1]) fields[index + 1].focus();
                });
                field.addEventListener('keydown', (e) => {
                    if (e.key === 'Backspace' && !field.value && fields[index - 1]) {
                        fields[index - 1].focus();
                        fields[index - 1].value = '';
                        sync();
                    }
                });
                field.addEventListener('paste', (e) => {
                    e.preventDefault();
                    fill(0, (e.clipboardData || window.clipboardData).getData('text') || '');
                });
            });
        });

        // 60-second resend cooldown timer
        const resendBtn = document.getElementById('resend-otp-btn');
        if (resendBtn) {
            let remaining = parseInt(resendBtn.getAttribute('data-cooldown') || '0', 10);
            if (remaining > 0) {
                const timer = setInterval(() => {
                    remaining -= 1;
                    if (remaining <= 0) {
                        clearInterval(timer);
                        resendBtn.disabled = false;
                        resendBtn.textContent = 'Send OTP';
                        resendBtn.className = 'px-4 py-2 rounded-full text-xs font-semibold border transition-colors border-[#0066cc] text-[#0066cc] bg-white hover:bg-[#eff6ff] cursor-pointer';
                    } else {
                        resendBtn.textContent = 'Send OTP (' + remaining + 's)';
                    }
                }, 1000);
            }
        }
    </script>
    <script src="../assets/js/auth.js"></script>
    <script>
    (function(){function initAuthMotion(){var reduced=window.matchMedia('(prefers-reduced-motion: reduce)').matches;if(window.AOS&&!reduced)window.AOS.init({duration:400,once:true,offset:20,easing:'ease-out-cubic'});if(reduced)document.querySelectorAll('[data-aos]').forEach(function(el){el.removeAttribute('data-aos')});var skeleton=document.querySelector('.site-loading-skeleton');if(skeleton){requestAnimationFrame(function(){skeleton.classList.add('site-loading-skeleton-hidden');setTimeout(function(){skeleton.remove()},180)})}setTimeout(function(){if(!window.AOS)document.querySelectorAll('[data-aos]').forEach(function(el){el.removeAttribute('data-aos')})},1200)}if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initAuthMotion,{once:true});else initAuthMotion()})();
    </script>
</body>
</html>
