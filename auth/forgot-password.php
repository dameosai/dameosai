<?php
/**
 * Dameosai - Recover Password Portal
 */
require_once dirname(__DIR__) . '/db/config.php';
require_once dirname(__DIR__) . '/assets/helper/notice.php';
require_once dirname(__DIR__) . '/assets/helper/auth_log.php';

$error_message = '';
$success_message = '';
$simulated_link = '';
$flash_notice = consume_auth_notice();

try {
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh and try again.";
        log_auth_event('Password Reset Failed', ['Stage' => 'CSRF validation', 'Reason' => 'Invalid CSRF token']);
    } elseif (!verify_recaptcha('forgot')) {
        $error_message = "reCAPTCHA verification failed. Please verify you are not a robot.";
        log_auth_event('Password Reset Failed', ['Stage' => 'reCAPTCHA validation', 'Reason' => 'Verification failed', 'Email' => (string)($_POST['email'] ?? '')]);
    } else {
        $email = trim($_POST['email'] ?? '');
    
    if (empty($email)) {
        $error_message = "Please enter your email address.";
        log_auth_event('Password Reset Failed', ['Stage' => 'input validation', 'Reason' => 'Email is required']);
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Please enter a valid email address.";
        log_auth_event('Password Reset Failed', ['Stage' => 'input validation', 'Reason' => 'Email format is invalid']);
    } else {
        // Check if email exists
        [$email_local, $email_domain] = array_pad(explode('@', $email, 2), 2, '');
        $masked_email = $email_domain !== ''
            ? substr($email_local, 0, 1) . '***@' . $email_domain
            : '[invalid address]';
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if ($user) {
            // Generate recovery token
            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour expiration
            
            // Delete old tokens for this email
            $stmt = $pdo->prepare("DELETE FROM password_resets WHERE email = ?");
            $stmt->execute([$email]);
            
            // Insert token
            $stmt = $pdo->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)");
            $stmt->execute([$email, $token, $expires]);
            
            $site_url = rtrim((string)($_ENV['SITE_URL'] ?? 'https://dameosai.com/'), '/') . '/';
            $reset_link = $site_url . "auth/forgot-password?token=" . rawurlencode($token);
            try {
                    $subject = "Reset Your Dameosai Password";
                    $message_body = '
                        <div style="font-family: \'SF Pro Display\', -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, sans-serif; max-width: 500px; margin: 0 auto; padding: 30px; border: 1px solid #e0e0e0; border-radius: 18px; background: #ffffff;">
                            <div style="text-align: center; margin-bottom: 25px;">
                                <h2 style="margin: 0; color: #1d1d1f; font-size: 24px; font-weight: 600; letter-spacing: -0.5px;">DAMEOSAI</h2>
                            </div>
                            <h3 style="color: #1d1d1f; font-size: 18px; font-weight: 600; margin-top: 0; margin-bottom: 10px;">Password Reset Request</h3>
                            <p style="color: #515154; font-size: 14px; line-height: 1.5; margin-bottom: 20px;">You requested a password reset for your account. Click the button below to set a new password. This link is valid for 1 hour.</p>
                            <div style="text-align: center; margin: 30px 0;">
                                <a href="' . $reset_link . '" style="background: #0066cc; color: #ffffff; text-decoration: none; padding: 12px 30px; border-radius: 9999px; font-size: 14px; font-weight: 600; display: inline-block;">Reset Password</a>
                            </div>
                            <p style="color: #7a7a7a; font-size: 12px; line-height: 1.5; margin-bottom: 0;">If you did not request this, please ignore this email or contact support if you have concerns.</p>
                            <hr style="border: 0; border-top: 1px solid #eeeeee; margin: 25px 0;">
                            <p style="text-align: center; font-size: 10px; color: #7a7a7a; margin: 0;">This is an automated email from an unmonitored mailbox. Please do not reply directly.</p>
                        </div>
                    ';
                    $debug = '';
                    $mail_sent = send_smtp_email($email, $subject, $message_body, 'no-reply@dameosai.com', 'Dameosai Security', $debug);
                    if (!$mail_sent) {
                        throw new RuntimeException($debug !== '' ? $debug : 'SMTP configuration is incomplete for password recovery.');
                    }
                    log_auth_event('Password Reset Email Sent', ['Recipient' => $masked_email, 'Sender' => 'no-reply@dameosai.com']);
                    $success_message = "We’ve sent password reset instructions to your email address.";
            } catch (Throwable $e) {
                $mail_error_detail = $e->getPrevious()
                    ? $e->getPrevious()->getMessage()
                    : ($debug !== '' ? $debug : $e->getMessage());
                $mail_error_detail = preg_replace('/[\r\n]+/', ' ', (string)$mail_error_detail);
                log_auth_event('Password Reset Email Delivery Failed', [
                    'Recipient' => $masked_email,
                    'Sender' => 'no-reply@dameosai.com',
                    'Transport' => 'SMTP',
                    'Diagnostic' => $mail_error_detail !== ''
                        ? $mail_error_detail
                        : 'The mailer did not provide diagnostic details.',
                ]);
                $pdo->prepare("DELETE FROM password_resets WHERE email = ? AND token = ?")->execute([$email, $token]);
                $error_message = "We couldn’t send the reset email right now. Please try again shortly.";
            }
            log_auth_event('Password Reset Requested', ['Email' => $masked_email, 'Account Found' => true]);
        } else {
            $error_message = "We couldn’t find an account with that email address. Check the address or create an account.";
            log_auth_event('Password Reset Requested', [
                'Email' => $masked_email,
                'Account Found' => false,
            ]);
        }
    }
}
}
} catch (Throwable $request_error) {
    log_auth_event('Password Reset Processing Failed', ['Stage' => 'request processing'], $request_error);
    $error_message = 'We couldn’t process your password reset request right now. Please try again shortly.';
}

// Post/Redirect/Get prevents browser refresh from resending a reset email.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email']) && !isset($_POST['reset_submit'])) {
    $notice_message = $error_message !== '' ? $error_message : $success_message;
    $_SESSION['toast_message'] = $notice_message !== ''
        ? $notice_message
        : 'We could not process your password reset request. Please try again.';
    $_SESSION['toast_type'] = $error_message !== '' ? 'error' : 'success';
    header('Location: forgot-password', true, 303);
    exit;
}

// Handle Password Reset Form (when token is in URL)
$token = $_GET['token'] ?? '';
$token_valid = false;
$email_to_reset = '';

if (!empty($token)) {
    // Check if token exists and is valid
    $now = date('Y-m-d H:i:s');
    try {
        $stmt = $pdo->prepare("SELECT email FROM password_resets WHERE token = ? AND expires_at > ?");
        $stmt->execute([$token, $now]);
        $reset = $stmt->fetch();
    } catch (Throwable $lookup_error) {
        $reset = false;
        $error_message = 'We couldn’t verify this reset link right now. Please try again shortly.';
        log_auth_event('Password Reset Token Lookup Failed', ['Stage' => 'token lookup'], $lookup_error);
    }
    
    if ($reset) {
        $token_valid = true;
        $email_to_reset = $reset['email'];
        
        // Handle actual reset password submission
        if (isset($_POST['reset_submit'])) {
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            
            if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
                $error_message = "Security token validation failed. Please refresh and try again.";
                log_auth_event('Password Reset Failed', ['Stage' => 'new password CSRF validation', 'Reason' => 'Invalid CSRF token', 'Email' => $email_to_reset]);
            } elseif (strlen($new_password) < 8) {
                $error_message = "Password must be at least 8 characters long.";
                log_auth_event('Password Reset Failed', ['Stage' => 'new password validation', 'Reason' => 'Password is below the minimum length', 'Email' => $email_to_reset]);
            } elseif (strlen($new_password) > 72) {
                $error_message = "Password must be no longer than 72 bytes.";
                log_auth_event('Password Reset Failed', ['Stage' => 'new password validation', 'Reason' => 'Password exceeds the maximum byte length', 'Email' => $email_to_reset]);
            } elseif ($new_password !== $confirm_password) {
                $error_message = "Passwords do not match.";
                log_auth_event('Password Reset Failed', ['Stage' => 'new password validation', 'Reason' => 'Password confirmation does not match', 'Email' => $email_to_reset]);
            } else {
                try {
                    $pdo->beginTransaction();
                    $consume_stmt = $pdo->prepare("SELECT email FROM password_resets WHERE token = ? AND expires_at > ? FOR UPDATE");
                    $consume_stmt->execute([$token, $now]);
                    $locked_reset = $consume_stmt->fetch();
                    if (!$locked_reset) {
                        $pdo->rollBack();
                        $token_valid = false;
                        $error_message = "This password reset token has already been used or expired. Please request a new one.";
                        log_auth_event('Password Reset Token Rejected', ['Reason' => 'Token expired or already consumed during password update', 'Email' => $email_to_reset]);
                    } else {
                        $reset_email = $locked_reset['email'];
                        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                        $update_stmt = $pdo->prepare("UPDATE users SET password = ?, failed_attempts = 0, locked_until = NULL WHERE email = ?");
                        $update_stmt->execute([$hashed_password, $reset_email]);

                        $session_stmt = $pdo->prepare("DELETE FROM user_sessions WHERE user_id = (SELECT id FROM users WHERE email = ? LIMIT 1)");
                        $session_stmt->execute([$reset_email]);
                        $delete_stmt = $pdo->prepare("DELETE FROM password_resets WHERE token = ?");
                        $delete_stmt->execute([$token]);
                        $pdo->commit();

                        log_auth_event('Password Reset Completed', ['Email' => $reset_email]);
                        $_SESSION['toast_message'] = "Your password has been reset successfully! You can now sign in.";
                        $_SESSION['toast_type'] = "success";
                        header("Location: login", true, 303);
                        exit;
                    }
                } catch (Throwable $reset_error) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Password reset transaction failed: ' . $reset_error->getMessage());
                    log_auth_event('Password Reset Failed', [
                        'Stage' => 'password update transaction',
                        'Email' => $email_to_reset,
                    ], $reset_error);
                    $error_message = "We couldn’t reset your password right now. Please try again.";
                }
            }
        }
    } else {
        $error_message = "This password reset token has expired or is invalid. Please request a new one.";
        log_auth_event('Password Reset Token Rejected', ['Reason' => 'Invalid, expired, or consumed token']);
    }
}

// Invalid reset submissions also redirect so refresh never repeats a POST.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_submit'])) {
    if ($token === '') {
        log_auth_event('Password Reset Failed', ['Stage' => 'token validation', 'Reason' => 'Reset form submitted without a token']);
    }
    $_SESSION['toast_message'] = $error_message !== ''
        ? $error_message
        : 'We could not reset your password. Please try again.';
    $_SESSION['toast_type'] = 'error';
    $reset_target = $token !== '' ? 'forgot-password?token=' . rawurlencode($token) : 'forgot-password';
    header('Location: ' . $reset_target, true, 303);
    exit;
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
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
      tailwind.config = {
        darkMode: ['class', '[data-theme="dark"]'],
        theme: {
          extend: {
            colors: {
              brand: {
                primary: '#0066cc', // Action Blue
                brandsec: '#0071e3', // Focus Blue
              }
            },
            fontFamily: {
              sans: ['Inter', 'sans-serif'],
              heading: ['SF Pro Display', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'],
            }
          }
        }
      }
    </script>
    
    <link rel="stylesheet" href="../assets/css/style.css" />
    <script src="https://code.iconify.design/iconify-icon/1.0.8/iconify-icon.min.js"></script>
    <script src="https://code.iconify.design/3/3.1.0/iconify.min.js"></script>
    <?php if (is_recaptcha_enabled('forgot')): ?>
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
                <p class="mt-6 text-base leading-7 text-white/70">We’ll help you get back into your account securely.</p>
            </div>
            <div class="relative z-10 text-xs text-white/50">© <?php echo date('Y'); ?> Dameosai. All rights reserved.</div>
        </aside>
        <!-- Forgot Password Card -->
        <div class="auth-card w-full max-w-md bg-white rounded-[18px] border border-[#e0e0e0] shadow-apple-product p-8 relative animate-fade-in">
            <!-- Logo -->
            <div class="text-center font-text">
                <h1 class="text-3xl font-semibold text-center mt-4 mb-2 text-[#1d1d1f] font-display tracking-apple-tight">
                    <?php echo $token_valid ? 'Reset Password' : 'Reset Password'; ?>
                </h1>
                <p class="text-center text-[#7a7a7a] mb-6 text-sm font-normal">
                    <?php echo $token_valid ? 'Enter your new password details below.' : 'Enter your email to receive recovery steps.'; ?>
                </p>
            </div>

            <!-- Server Toast Alerts -->
            <?php if (!empty($error_message)): ?>
                <?php render_auth_notice($error_message, 'error'); ?>
            <?php endif; ?>
            <?php if (!empty($success_message)): ?>
                <?php render_auth_notice($success_message, 'success'); ?>
            <?php endif; ?>
            <?php if ($flash_notice['message'] !== ''): render_auth_notice($flash_notice['message'], $flash_notice['type']); endif; ?>

            <?php if (!empty($simulated_link)): ?>
                <!-- Localhost testing assistance box -->
                <div class="p-3 bg-amber-50 border border-amber-200 rounded-[12px] text-xs text-amber-800 mt-2 mb-4 leading-relaxed font-normal">
                    <strong class="font-bold block mb-1">Local Testing Mode:</strong>
                    Copy and visit this link to reset password:<br>
                    <a href="<?php echo $simulated_link; ?>" class="underline font-mono text-[#0066cc] break-all"><?php echo $simulated_link; ?></a>
                </div>
            <?php endif; ?>

            <?php if ($token_valid): ?>
                <!-- Reset Form (Token exists in URL) -->
                <form id="reset-password-form" method="POST" action="" class="space-y-4">
                    <input type="hidden" name="reset_submit" value="1">
                    <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">
                    
                    <div class="space-y-1 relative">
                        <label for="reset-pass" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">New Password</label>
                        <input id="reset-pass" name="new_password" type="password" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter new password" required minlength="6">
                        <span class="password-toggle" title="Show/Hide Password">
                            <iconify-icon icon="mdi:eye-off" class="text-lg"></iconify-icon>
                        </span>
                    </div>

                    <div class="space-y-1 relative">
                        <label for="reset-confirm" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Confirm Password</label>
                        <input id="reset-confirm" name="confirm_password" type="password" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a]" placeholder="Confirm new password" required minlength="6">
                        <span class="password-toggle" title="Show/Hide Password">
                            <iconify-icon icon="mdi:eye-off" class="text-lg"></iconify-icon>
                        </span>
                    </div>

                    <button type="submit" class="w-full bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold py-3 rounded-full text-sm transition-all active-scale mt-2">Save Password</button>
                </form>
            <?php else: ?>
                <!-- Request Reset Link Form -->
                <form id="forgot-form" method="POST" action="" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">
                    <div class="space-y-1">
                        <label for="forgot-email" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Email Address</label>
                        <input id="forgot-email" name="email" type="email" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter email address" required autocomplete="email">
                    </div>

                    <?php if (is_recaptcha_enabled('forgot')): ?>
                    <!-- Google reCAPTCHA widget -->
                    <div class="py-2 flex justify-center">
                        <div class="g-recaptcha" data-sitekey="<?php echo h(get_recaptcha_site_key()); ?>"></div>
                    </div>
                    <?php endif; ?>

                    <button type="submit" class="w-full bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold py-3 rounded-full text-sm transition-all active-scale mt-2">Send Instructions</button>
                </form>
            <?php endif; ?>

            <div class="text-center mt-6 text-xs text-[#7a7a7a] font-text">
                Remember your password? 
                <a href="login" class="text-[#0066cc] font-semibold hover:underline font-text">Sign In Here</a>
            </div>
        </div>
    </div>

    <script>
        // Set local storage theme
        const theme = localStorage.getItem("dameosai_theme") || "light";
        document.documentElement.setAttribute("data-theme", theme);
        if (theme === "dark") {
            document.documentElement.classList.add("dark");
        } else {
            document.documentElement.classList.remove("dark");
        }
    </script>
    <script src="../assets/js/auth.js"></script>

<script>
(function(){function initAuthMotion(){var reduced=window.matchMedia('(prefers-reduced-motion: reduce)').matches;if(window.AOS&&!reduced)window.AOS.init({duration:400,once:true,offset:20,easing:'ease-out-cubic'});if(reduced)document.querySelectorAll('[data-aos]').forEach(function(el){el.removeAttribute('data-aos')});var skeleton=document.querySelector('.site-loading-skeleton');if(skeleton){requestAnimationFrame(function(){skeleton.classList.add('site-loading-skeleton-hidden');setTimeout(function(){skeleton.remove()},180)})}setTimeout(function(){if(!window.AOS)document.querySelectorAll('[data-aos]').forEach(function(el){el.removeAttribute('data-aos')})},1200)}if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initAuthMotion,{once:true});else initAuthMotion()})();
</script>
</body>
</html>
