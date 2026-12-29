<?php
/**
 * Dameosai - Secure Login Portal
 */
require_once dirname(__DIR__) . '/db/config.php';
require_once dirname(__DIR__) . '/assets/helper/notice.php';
require_once dirname(__DIR__) . '/assets/helper/auth_log.php';

// Handle Logout
if (isset($_GET['logout'])) {
    if ($current_user) {
        log_auth_event('User Logout', [
            'User ID' => (string)$current_user['id'],
            'Role' => (string)($current_user['role'] ?? 'user'),
            'Email' => (string)($current_user['email'] ?? ''),
        ]);
    }
    // Revoke server-side session token & clear JWT Cookie
    $logout_jwt = $_COOKIE[$jwt_cookie_name] ?? $_COOKIE['dameosai_jwt_token'] ?? null;
    if ($logout_jwt) {
        $decoded_logout = verify_jwt($logout_jwt);
        if ($decoded_logout && !empty($decoded_logout['session_token'])) {
            try {
                $pdo->prepare("DELETE FROM user_sessions WHERE session_token = ?")->execute([$decoded_logout['session_token']]);
            } catch (PDOException $e) {
                log_auth_event('Logout Session Revocation Failed', ['Stage' => 'session record deletion'], $e);
            }
        }
    }
    clear_jwt_cookie();
    
    // Destroy Session
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();
    
    // Start a brand-new anonymous session so the next account never inherits
    // the prior user's session ID, CSRF token, or pending MFA state.
    session_id('');
    session_start();
    session_regenerate_id(true);
    $current_user = null;
    $_SESSION['toast_message'] = "Logged out successfully.";
    $_SESSION['toast_type'] = "success";
    header('Location: login', true, 303);
    exit;
}

// Redirect if already logged in
if ($current_user) {
    $user_role = strtolower(trim($current_user['role'] ?? 'user'));
    $redirect_url = ($user_role === 'admin') ? '../admin/dashboard' : '../index';
    if (!empty($_GET['redirect'])) {
        $parsed = parse_url($_GET['redirect']);
        if (!isset($parsed['host']) && !isset($parsed['scheme'])) {
            if (substr($_GET['redirect'], 0, 2) !== '//' && substr($_GET['redirect'], 0, 2) !== '\\\\') {
                $redirect_url = $_GET['redirect'];
            }
        }
    }
    header("Location: " . $redirect_url);
    exit;
}

$error_message = '';
$success_message = '';

$flash_notice = consume_auth_notice();
$is_mfa_request = isset($_GET['mfa']);

// Handle POST Login Submit
try {
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted_csrf = $_POST['csrf_token'] ?? null;
    $csrf_valid = $is_mfa_request
        ? verify_mfa_csrf_token($submitted_csrf)
        : (is_string($submitted_csrf) && verify_csrf_token($submitted_csrf));
    if (!$csrf_valid) {
        $error_message = $is_mfa_request
            ? 'Your verification session expired. Refresh this page and try again.'
            : 'Security token validation failed. Please refresh and try again.';
        log_auth_event('User Login Failed', [
            'Stage' => $is_mfa_request ? 'MFA CSRF validation' : 'CSRF validation',
            'Reason' => 'Session-bound form check did not match',
            'Client Session Sent' => isset($_COOKIE[session_name()]),
            'MFA Challenge Exists' => isset($_SESSION['mfa_user_id']),
            'Stored Check Present' => $is_mfa_request
                ? isset($_SESSION['mfa_csrf_token'])
                : isset($_SESSION['csrf_token']),
            'Submitted Check Present' => is_string($submitted_csrf) && $submitted_csrf !== '',
            'Host' => (string)($_SERVER['HTTP_HOST'] ?? 'unknown'),
        ]);
    } elseif ($is_mfa_request) {
        if (!isset($_SESSION['mfa_user_id'])) {
            log_auth_event('MFA Verification Failed', ['Stage' => 'challenge lookup', 'Reason' => 'MFA session is missing']);
            header("Location: login");
            exit;
        }
        $mfa_code = trim($_POST['mfa_code'] ?? '');
        
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['mfa_user_id']]);
        $user = $stmt->fetch();
        
        if (!$user) {
            log_auth_event('MFA Verification Failed', ['Stage' => 'user lookup', 'Reason' => 'MFA account no longer exists']);
            header("Location: login");
            exit;
        }

        // Reject locked accounts during MFA
        if (!empty($user['locked_until']) && $user['locked_until'] > date('Y-m-d H:i:s')) {
            unset(
                $_SESSION['mfa_user_id'],
                $_SESSION['mfa_method'],
                $_SESSION['mfa_exp_duration'],
                $_SESSION['mfa_redirect_url'],
                $_SESSION['mfa_otp'],
                $_SESSION['mfa_otp_exp'],
                $_SESSION['mfa_csrf_token'],
                $_SESSION['mfa_failed_attempts']
            );
            $error_message = "Account is temporarily locked due to too many failed attempts. Please try again later.";
            log_auth_event('MFA Verification Failed', [
                'User ID' => (string)$user['id'],
                'Reason' => 'Account locked',
            ]);
            header("Location: login");
            exit;
        }
        
        $mfa_method_current = hash_equals((string)($user['two_factor_method'] ?? ''), (string)($_SESSION['mfa_method'] ?? ''));
        $mfa_valid = false;
        if ($_SESSION['mfa_method'] === 'email') {
            if (!empty($_SESSION['mfa_otp']) && time() < (int)($_SESSION['mfa_otp_exp'] ?? 0) && hash_equals((string)$_SESSION['mfa_otp'], $mfa_code)) {
                $mfa_valid = true;
            }
        } elseif ($_SESSION['mfa_method'] === 'whatsapp') {
            if (!empty($_SESSION['mfa_otp']) && time() < (int)($_SESSION['mfa_otp_exp'] ?? 0) && hash_equals((string)$_SESSION['mfa_otp'], $mfa_code)) $mfa_valid = true;
        } elseif ($_SESSION['mfa_method'] === 'authenticator') {
            if (!empty($user['two_factor_secret']) && verify_totp_code($user['two_factor_secret'], $mfa_code)) {
                $mfa_valid = true;
            }
        }
        
        if ($mfa_valid && $mfa_method_current) {
            log_auth_event('MFA Verification Succeeded', [
                'User ID' => (string)$user['id'],
                'Method' => (string)($_SESSION['mfa_method'] ?? 'unknown'),
            ]);
            $exp_duration = $_SESSION['mfa_exp_duration'];
            $redirect_url = $_SESSION['mfa_redirect_url'];
            
            // Clear MFA
            unset($_SESSION['mfa_user_id']);
            unset($_SESSION['mfa_method']);
            unset($_SESSION['mfa_exp_duration']);
            unset($_SESSION['mfa_redirect_url']);
            unset($_SESSION['mfa_otp']);
            unset($_SESSION['mfa_otp_exp']);
            unset($_SESSION['mfa_csrf_token']);
            unset($_SESSION['mfa_failed_attempts']);
            
            login_user_session($user, $exp_duration, $redirect_url);
        } else {
            $mfa_attempts = (int)($_SESSION['mfa_failed_attempts'] ?? 0) + 1;
            $_SESSION['mfa_failed_attempts'] = $mfa_attempts;
            if ($mfa_attempts >= 5) {
                $lock_until = date('Y-m-d H:i:s', time() + 900);
                try {
                    $pdo->prepare("UPDATE users SET failed_attempts = GREATEST(failed_attempts, 5), locked_until = ? WHERE id = ?")
                        ->execute([$lock_until, $user['id']]);
                } catch (PDOException $e) {}
                unset(
                    $_SESSION['mfa_user_id'],
                    $_SESSION['mfa_method'],
                    $_SESSION['mfa_exp_duration'],
                    $_SESSION['mfa_redirect_url'],
                    $_SESSION['mfa_otp'],
                    $_SESSION['mfa_otp_exp'],
                    $_SESSION['mfa_csrf_token'],
                    $_SESSION['mfa_failed_attempts']
                );
                $error_message = "Too many invalid verification attempts. Please sign in again after 15 minutes.";
                log_auth_event('MFA Challenge Invalidated', [
                    'User ID' => (string)$user['id'],
                    'Attempts' => $mfa_attempts,
                    'Locked Until' => $lock_until,
                ]);
            } else {
                $remaining = 5 - $mfa_attempts;
                $error_message = "Invalid or expired verification code. {$remaining} attempt(s) remaining.";
                log_auth_event('MFA Verification Failed', [
                    'User ID' => (string)$user['id'],
                    'Method' => (string)($_SESSION['mfa_method'] ?? 'unknown'),
                    'Reason' => 'Code invalid or expired',
                    'Attempt' => $mfa_attempts,
                ]);
            }
        }
    } else {
        if (!verify_recaptcha('login')) {
            $error_message = "reCAPTCHA verification failed. Please verify you are not a robot.";
            log_auth_event('User Login Failed', ['Stage' => 'reCAPTCHA validation', 'Reason' => 'Verification failed', 'Identity' => (string)($_POST['username'] ?? '')]);
        } else {
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            
            if (empty($username) || empty($password)) {
                $error_message = "Please enter both username/email and password.";
                log_auth_event('User Login Failed', ['Stage' => 'input validation', 'Reason' => 'Username/email or password is missing']);
            } else {
                $ip_rl = check_rate_limit($pdo, 'login_ip', client_ip_address(), 20, 900);
                if (!$ip_rl['allowed']) {
                    respond_rate_limited($ip_rl['retry_after'], false, 'Too many login attempts. Please wait and try again.');
                }
                // Query user by email or name
                $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? OR name = ?");
                $stmt->execute([$username, $username]);
                $user = $stmt->fetch();
                
                if ($user) {
                    $now = date('Y-m-d H:i:s');
                    
                    // Check Lockout Status
                    if ($user['locked_until'] && $user['locked_until'] > $now) {
                        $locked_seconds = strtotime($user['locked_until']) - time();
                        $locked_minutes = ceil($locked_seconds / 60);
                        $error_message = "This account is temporarily locked. Please try again in {$locked_minutes} minutes.";
                        log_auth_event('User Login Blocked', [
                            'User ID' => (string)$user['id'],
                            'Identity' => $username,
                            'Reason' => 'Account is locked',
                            'Lock Expires' => (string)$user['locked_until'],
                        ]);
                    } else {
                        // Verify Password (and transparently migrate legacy hashes to Argon2id)
                        if (password_verify($password, $user['password'])) {
                            $target_algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
                            if (password_needs_rehash((string)$user['password'], $target_algo)) {
                                try {
                                    $rehash = hash_password_secure($password);
                                    $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$rehash, $user['id']]);
                                    $user['password'] = $rehash;
                                } catch (Throwable $rh_ex) {}
                            }
                            // Check if active
                            $allow_login = true;
                            if (isset($user['status']) && $user['status'] === 'inactive') {
                                $allow_inactive_login = false;
                                $stored_token = (string)($user['activation_token'] ?? '');
                                if ($stored_token !== '' && !empty($_GET['redirect']) && (strpos($_GET['redirect'], 'activate') !== false || strpos($_GET['redirect'], 'auth/activate') !== false)) {
                                    $parsed_redirect = parse_url($_GET['redirect']);
                                    if (isset($parsed_redirect['query'])) {
                                        parse_str($parsed_redirect['query'], $query_params);
                                        $given_token = $query_params['token'] ?? '';
                                        if (is_string($given_token) && $given_token !== '' && hash_equals($stored_token, $given_token)) {
                                            $allow_inactive_login = true;
                                        }
                                    }
                                }
                                if (!$allow_inactive_login) {
                                    $allow_login = false;
                                    $error_message = "Your account is not activated yet. Please check your email for the activation link.";
                                    log_auth_event('User Login Blocked', [
                                        'User ID' => (string)$user['id'],
                                        'Identity' => $username,
                                        'Reason' => 'Account is inactive',
                                    ]);
                                }
                            }
                            
                            if ($allow_login) {
                                // Reset failed attempts
                                $stmt = $pdo->prepare("UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?");
                                $stmt->execute([$user['id']]);
                                
                                // Expiration calculation (remember me checkbox)
                                $is_remember = isset($_POST['remember']) && $_POST['remember'] === '1';
                                $exp_duration = $is_remember ? (30 * 86400) : 86400; // 30 days or 1 day
                                
                                // Limit the admin login session to 30 minutes (1800 seconds) to protect the admin panel
                                if ($user['role'] === 'admin') {
                                    $exp_duration = 1800;
                                }
                                
                                // Redirect based on user role & platform with open redirection defense
                                $user_role = strtolower(trim($user['role'] ?? 'user'));
                                $user_platform = strtolower(trim((string)($user['platform'] ?? ($user_role === 'admin' ? 'all' : 'dameosai'))));
                                if ($user_role !== 'admin' && ($user_platform === 'lms' || in_array($user_role, ['teacher', 'student'], true))) {
                                    $lms_url = rtrim((string)($_ENV['LMS_SITE_URL'] ?? 'https://lms.dameosai.com'), '/');
                                    $error_message = 'This account is for DameosAI LMS only. Please sign in at ' . $lms_url . '.';
                                    log_auth_event('User Login Blocked', [
                                        'User ID' => (string)$user['id'],
                                        'Role' => $user_role,
                                        'Platform' => $user_platform,
                                        'Reason' => 'LMS-only account attempted DameosAI portal login',
                                    ]);
                                } else {
                                $redirect_url = ($user_role === 'admin') ? '../admin/dashboard' : '../index';
                                if (!empty($_GET['redirect'])) {
                                    $parsed = parse_url($_GET['redirect']);
                                    if (!isset($parsed['host']) && !isset($parsed['scheme'])) {
                                        // Block protocol-relative redirection (e.g. //attacker.com)
                                        if (substr($_GET['redirect'], 0, 2) !== '//' && substr($_GET['redirect'], 0, 2) !== '\\\\') {
                                            $redirect_url = $_GET['redirect'];
                                        }
                                    }
                                }

                                // Check if 2FA is active
                                if (!empty($user['two_factor_method'])) {
                                    $email_code_sent = true;
                                    if ($user['two_factor_method'] === 'email') {
                                        $otp = (string)random_int(100000, 999999);
                                        
                                        $subject = "Dameosai Two-Step Verification Code";
                                        $body_html = auth_mfa_email_html($otp);
                                        $mfa_mail_debug = '';
                                        try {
                                            $no_reply_sender = trim((string)($_ENV['SMTP_USER_NO_REPLY'] ?? ''));
                                            if ($no_reply_sender === '' || !filter_var($no_reply_sender, FILTER_VALIDATE_EMAIL)) {
                                                throw new RuntimeException('SMTP_USER_NO_REPLY is missing or invalid.');
                                            }
                                            $email_code_sent = send_smtp_email((string)$user['two_factor_email'], $subject, $body_html, $no_reply_sender, 'Dameosai Security', $mfa_mail_debug);
                                            if (!$email_code_sent) {
                                                $error_message = 'We could not send your verification code. Please try again later.';
                                                log_auth_event('MFA Email Delivery Failed', [
                                                    'User ID' => (string)$user['id'],
                                                    'Recipient' => (string)($user['two_factor_email'] ?? ''),
                                                    'Stage' => 'SMTP send returned false',
                                                    'Diagnostic' => $mfa_mail_debug,
                                                ]);
                                            } else {
                                                log_auth_event('MFA Email Delivered', [
                                                    'User ID' => (string)$user['id'],
                                                    'Recipient' => (string)($user['two_factor_email'] ?? ''),
                                                    'Method' => 'email',
                                                ]);
                                            }
                                        } catch (Throwable $mail_error) {
                                            error_log('Login email verification delivery failed: ' . $mail_error->getMessage());
                                            log_auth_event('MFA Email Delivery Failed', [
                                                'User ID' => (string)$user['id'],
                                                'Recipient' => (string)($user['two_factor_email'] ?? ''),
                                                'Sender' => (string)($_ENV['SMTP_USER_NO_REPLY'] ?? 'no-reply@dameosai.com'),
                                                'Stage' => 'SMTP send exception',
                                                'Diagnostic' => $mfa_mail_debug,
                                            ], $mail_error);
                                            $email_code_sent = false;
                                            $error_message = 'We could not send your verification code. Please try again later.';
                                        }
                                    }

                                    if ($user['two_factor_method'] === 'whatsapp') {
                                        $otp = (string)random_int(100000, 999999);
                                        $email_code_sent = !empty($user['two_factor_whatsapp_phone']) && send_whatsapp_verification_code((string)$user['two_factor_whatsapp_phone'], $otp, 'mfa_login');
                                        if (!$email_code_sent) $error_message = 'We could not send your WhatsApp verification code. Please try again later.';
                                    }

                                    if ($email_code_sent) {
                                        $_SESSION['mfa_user_id'] = $user['id'];
                                        $_SESSION['mfa_method'] = $user['two_factor_method'];
                                        $_SESSION['mfa_exp_duration'] = $exp_duration;
                                        $_SESSION['mfa_redirect_url'] = $redirect_url;
                                        $_SESSION['mfa_csrf_token'] = generate_mfa_csrf_token();
                                        if (in_array($user['two_factor_method'], ['email', 'whatsapp'], true)) {
                                            $_SESSION['mfa_otp'] = (string)$otp;
                                            $_SESSION['mfa_otp_exp'] = time() + ($user['two_factor_method'] === 'whatsapp' ? 600 : 300);
                                        }
                                        log_auth_event('Login MFA Challenge Started', [
                                            'User ID' => (string)$user['id'],
                                            'Method' => (string)$user['two_factor_method'],
                                            'Email Code Sent' => $user['two_factor_method'] === 'email',
                                        ]);
                                        header("Location: login?mfa=1" . (!empty($_GET['redirect']) ? '&redirect=' . urlencode($_GET['redirect']) : ''), true, 303);
                                        exit;
                                    }
                                } else {
                                    log_auth_event('Primary Credentials Verified', [
                                        'User ID' => (string)$user['id'],
                                        'Role' => (string)($user['role'] ?? 'user'),
                                        'Second Factor' => 'none',
                                    ]);
                                    login_user_session($user, $exp_duration, $redirect_url);
                                }
                                }
                            }
                        } else {
                            // Password incorrect: Atomically increment failed attempts in SQL
                            $lock_until_candidate = date('Y-m-d H:i:s', time() + 1800);
                            $upd = $pdo->prepare("UPDATE users
                                SET failed_attempts = failed_attempts + 1,
                                    locked_until = IF(failed_attempts + 1 >= 5, ?, locked_until)
                                WHERE id = ?");
                            $upd->execute([$lock_until_candidate, $user['id']]);

                            $rf = $pdo->prepare("SELECT failed_attempts, locked_until FROM users WHERE id = ? LIMIT 1");
                            $rf->execute([$user['id']]);
                            $rf_row = $rf->fetch(PDO::FETCH_ASSOC);
                            $failed_attempts = (int)($rf_row['failed_attempts'] ?? ($user['failed_attempts'] + 1));
                            $locked_until = $rf_row['locked_until'] ?? null;

                            if ($failed_attempts >= 5) {
                                $error_message = "Too many failed attempts. Account locked for 30 minutes.";
                                log_auth_event('Account Locked Out', [
                                    'User ID' => (string)$user['id'],
                                    'Identity' => $username,
                                    'Failed Attempts' => (string)$failed_attempts,
                                    'Lock Expires' => (string)$locked_until,
                                ]);
                            } else {
                                $attempts_left = 5 - $failed_attempts;
                                $error_message = "Invalid password. {$attempts_left} attempts remaining before lockout.";
                            }

                            log_auth_event('User Login Failed', [
                                'User ID' => (string)$user['id'],
                                'Identity' => $username,
                                'Reason' => 'Incorrect password',
                                'Failed Attempts' => (string)$failed_attempts,
                                'Attempts Remaining' => (string)max(0, 5 - $failed_attempts),
                            ]);
                        }
                    }
                } else {
                    // User not found
                    $error_message = "Invalid username or email address.";
                    log_auth_event('User Login Failed', [
                        'Identity' => $username,
                        'Reason' => 'Account not found',
                    ]);
                }
            }
        }
    }
}
} catch (Throwable $login_error) {
    log_auth_event('Login Processing Failed', ['Stage' => isset($_GET['mfa']) ? 'MFA verification' : 'credential verification'], $login_error);
    $error_message = 'We couldn’t complete sign-in right now. Please try again shortly.';
}

// Fetch brand logos from DB settings
$brand = auth_brand_logos();
$site_name = $brand['site_name'];
$favicon_path = $brand['favicon'];
$logo_light = $brand['logo_light'];
$logo_dark = $brand['logo_dark'] !== '' ? $brand['logo_dark'] : $logo_light;
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="Dameosai - Sign In to Code Marketplace">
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
    <?php if (is_recaptcha_enabled('login')): ?>
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <?php endif; ?>
    <title>Sign In - Dameosai</title>
    <link href="https://fonts.cdnfonts.com/css/sreda" rel="stylesheet" />
    <style>html,body{font-family:'Sreda','Roboto Slab','Inter',sans-serif;}</style>
    <link rel="preload" href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" rel="stylesheet"></noscript>
    <script defer src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
    <noscript><style>.site-loading-skeleton{display:none!important}[data-aos]{opacity:1!important;transform:none!important}</style></noscript>
</head>
<body class="bg-white font-sans min-h-screen flex flex-col">
    <div class="site-loading-skeleton" aria-hidden="true"><span></span><span></span><span></span><span></span></div>

    <main data-aos="fade-up" class="min-h-screen w-full grid grid-cols-1 lg:grid-cols-12 p-3 sm:p-4 lg:p-5 gap-0 bg-white">
        <!-- Left Showcase Panel (Dark Logo from DB) -->
        <aside class="hidden lg:flex lg:col-span-6 xl:col-span-7 flex-col justify-center rounded-[24px] p-12 xl:p-16 text-white relative overflow-hidden"
               style="background: radial-gradient(circle at 82% 18%, #0066ff 0%, #073854 44%, #041f2e 100%);">
            <div class="max-w-lg space-y-8 relative z-10">
                <a href="../" class="inline-flex items-center gap-3 focus:outline-none">
                    <?php if ($logo_dark !== ''): ?>
                        <img src="../<?php echo h($logo_dark); ?>" alt="<?php echo h($site_name); ?>" class="h-9 sm:h-10 w-auto object-contain">
                    <?php else: ?>
                        <span class="font-bold tracking-wider text-xl text-white"><?php echo h($site_name); ?></span>
                    <?php endif; ?>
                </a>

                <div class="space-y-3">
                    <h2 class="text-4xl xl:text-5xl font-extrabold tracking-tight uppercase leading-tight">Welcome back.</h2>
                    <p class="text-sm xl:text-base text-white/75 leading-relaxed">Pick up where you left off and keep your projects moving forward.</p>
                </div>

                <div class="space-y-5 pt-2">
                    <div class="flex items-start gap-4">
                        <span class="w-11 h-11 rounded-xl bg-white/90 text-[#052c44] flex items-center justify-center shrink-0 shadow-sm">
                            <span class="iconify text-xl" data-icon="solar:layers-minimalistic-bold"></span>
                        </span>
                        <div>
                            <h3 class="text-sm font-bold text-white">Manage your workspace</h3>
                            <p class="text-xs text-white/70 mt-0.5 leading-relaxed">Orders, licenses, projects, and downloads in one place.</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-4">
                        <span class="w-11 h-11 rounded-xl bg-white/90 text-[#052c44] flex items-center justify-center shrink-0 shadow-sm">
                            <span class="iconify text-xl" data-icon="solar:shield-check-bold"></span>
                        </span>
                        <div>
                            <h3 class="text-sm font-bold text-white">Stay protected</h3>
                            <p class="text-xs text-white/70 mt-0.5 leading-relaxed">Email, WhatsApp, and Authenticator verification built right in.</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-4">
                        <span class="w-11 h-11 rounded-xl bg-white/90 text-[#052c44] flex items-center justify-center shrink-0 shadow-sm">
                            <span class="iconify text-xl" data-icon="solar:graph-up-bold"></span>
                        </span>
                        <div>
                            <h3 class="text-sm font-bold text-white">Keep shipping</h3>
                            <p class="text-xs text-white/70 mt-0.5 leading-relaxed">Access your tools and updates across every device seamlessly.</p>
                        </div>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Right Form Panel (Light Logo on Mobile/Tablet) -->
        <section class="lg:col-span-6 xl:col-span-5 flex items-center justify-center px-4 sm:px-8 lg:px-10 py-10 sm:py-12">
            <div class="w-full max-w-sm">
                <div class="flex justify-center mb-6 lg:hidden">
                    <a href="../" class="inline-flex items-center">
                        <?php if ($logo_light !== ''): ?>
                            <img src="../<?php echo h($logo_light); ?>" alt="<?php echo h($site_name); ?>" class="h-9 w-auto object-contain">
                        <?php else: ?>
                            <span class="font-bold tracking-wider text-xl text-[#062a3e]"><?php echo h($site_name); ?></span>
                        <?php endif; ?>
                    </a>
                </div>

                <div class="text-center mb-7">
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0a0a0a] tracking-tight leading-tight">Welcome back to<br><?php echo h($site_name); ?></h1>
                </div>

                <?php if (!empty($error_message)): render_auth_notice($error_message, 'error'); endif; ?>
                <?php if (!empty($success_message)): render_auth_notice($success_message, 'success'); endif; ?>
                <?php if ($flash_notice['message'] !== ''): render_auth_notice($flash_notice['message'], $flash_notice['type']); endif; ?>

                <?php if (isset($_GET['mfa']) && isset($_SESSION['mfa_user_id'])): ?>
                    <!-- MFA Verification Form -->
                    <form id="mfa-form" method="POST" action="login?mfa=1<?php echo !empty($_GET['redirect']) ? '&redirect=' . h(urlencode($_GET['redirect'])) : ''; ?>" class="space-y-5">
                        <input type="hidden" name="csrf_token" value="<?php echo h(generate_mfa_csrf_token()); ?>">
                        <div class="text-center pb-1">
                            <span class="iconify text-4xl text-[#0066ff] mx-auto block mb-2" data-icon="solar:shield-keyhole-bold-duotone"></span>
                            <h2 class="text-lg font-bold text-[#0a0a0a]">Two-Step Verification</h2>
                            <p class="text-xs text-slate-500 mt-1.5 leading-relaxed">
                                <?php if (in_array($_SESSION['mfa_method'], ['email', 'whatsapp'], true)): ?>
                                    <?php echo $_SESSION['mfa_method'] === 'whatsapp' ? 'We sent a 6-digit code to your saved WhatsApp number.' : 'We sent a 6-digit code to your registered email address.'; ?>
                                <?php else: ?>
                                    Enter the 6-digit code from your Authenticator app.
                                <?php endif; ?>
                            </p>
                        </div>

                        <div class="space-y-2">
                            <label for="mfa-code" class="block text-xs font-semibold text-slate-700 text-center">Verification code</label>
                            <input type="hidden" name="mfa_code" data-otp-value>
                            <div class="flex justify-center gap-2" data-otp-group aria-label="Six digit verification code">
                                <?php for ($digit_index = 0; $digit_index < 6; $digit_index++): ?>
                                    <input type="text" inputmode="numeric" pattern="[0-9]" maxlength="1" required id="<?php echo $digit_index === 0 ? 'mfa-code' : 'mfa-digit-' . $digit_index; ?>" aria-label="Verification digit <?php echo $digit_index + 1; ?>" autocomplete="<?php echo $digit_index === 0 ? 'one-time-code' : 'off'; ?>" <?php echo $digit_index === 0 ? 'autofocus' : ''; ?>
                                        class="h-12 w-11 sm:h-13 sm:w-12 rounded-xl border border-slate-200 bg-[#f3f4f6] text-center text-lg font-bold text-[#0a0a0a] outline-none transition-colors focus:border-[#0066ff] focus:bg-white focus:ring-2 focus:ring-[#0066ff]/15" data-otp-digit>
                                <?php endfor; ?>
                            </div>
                        </div>

                        <button type="submit" class="w-full bg-[#062a3e] hover:bg-[#0066ff] text-white font-semibold py-3.5 rounded-xl text-sm transition-colors cursor-pointer inline-flex items-center justify-center gap-1.5">
                            <span>Verify Code</span>
                            <span class="iconify text-base" data-icon="solar:arrow-right-up-linear"></span>
                        </button>

                        <div class="text-center pt-1">
                            <a href="login" class="text-xs text-slate-500 hover:text-[#0066ff] underline font-medium">Cancel &amp; Sign In again</a>
                        </div>
                    </form>
                <?php else: ?>
                    <!-- Single-Step Login Form -->
                    <form id="login-form" method="POST" action="login<?php echo !empty($_GET['redirect']) ? '?redirect=' . h(urlencode($_GET['redirect'])) : ''; ?>" class="space-y-4">
                        <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">

                        <div class="space-y-1.5">
                            <label for="login-email" class="block text-xs font-semibold text-slate-800">Email address or username</label>
                            <input id="login-email" name="username" type="text" class="w-full px-4 py-3 rounded-xl border border-transparent bg-[#f3f4f6] text-sm outline-none text-[#0a0a0a] focus:border-[#0066ff] focus:bg-white transition-colors placeholder:text-slate-400" placeholder="you@example.com"
                                   required maxlength="100" autocomplete="username" value="<?php echo isset($_POST['username']) ? h($_POST['username']) : ''; ?>">
                        </div>

                        <div class="space-y-1.5 relative">
                            <label for="login-password" class="block text-xs font-semibold text-slate-800">Password</label>
                            <input id="login-password" name="password" type="password" class="w-full px-4 py-3 rounded-xl border border-transparent bg-[#f3f4f6] text-sm outline-none text-[#0a0a0a] focus:border-[#0066ff] focus:bg-white transition-colors placeholder:text-slate-400" placeholder="Enter your password"
                                   required minlength="6" autocomplete="current-password">
                            <span class="password-toggle" title="Show/Hide Password">
                                <iconify-icon icon="mdi:eye-outline" class="text-lg"></iconify-icon>
                            </span>
                        </div>

                        <div class="flex items-center justify-between text-xs pt-0.5">
                            <label for="remember" class="flex items-center gap-2 text-slate-600 cursor-pointer select-none">
                                <input id="remember" name="remember" type="checkbox" value="1" class="w-4 h-4 rounded cursor-pointer accent-[#062a3e]">
                                <span>Remember me</span>
                            </label>
                            <a href="forgot-password" class="font-semibold text-[#0a0a0a] underline hover:text-[#0066ff]">Forgot password?</a>
                        </div>

                        <?php if (is_recaptcha_enabled('login')): ?>
                        <div class="py-1 flex justify-center">
                            <div id="login-recaptcha-box" class="recaptcha-holder" data-sitekey="<?php echo h(get_recaptcha_site_key()); ?>"></div>
                        </div>
                        <?php endif; ?>

                        <button type="submit" id="submitBtn" class="w-full bg-[#062a3e] hover:bg-[#0066ff] text-white font-semibold py-3.5 rounded-xl text-sm transition-colors inline-flex items-center justify-center gap-1.5 cursor-pointer mt-2">
                            <span>Sign in</span>
                            <span class="iconify text-base" data-icon="solar:arrow-right-up-linear"></span>
                        </button>
                    </form>

                    <?php
                    $social_providers = get_social_providers();
                    $enabled_social_logins = array_filter($social_providers, function($sp) {
                        return !empty($sp['enabled_login']) && !empty($sp['client_id']);
                    });
                    if (!empty($enabled_social_logins)):
                    ?>
                        <div class="relative my-6">
                            <div class="absolute inset-0 flex items-center"><div class="w-full border-t border-slate-200"></div></div>
                            <div class="relative flex justify-center text-[11px] font-medium">
                                <span class="bg-white px-3 text-slate-400">Or continue with</span>
                            </div>
                        </div>

                        <div class="grid grid-cols-<?php echo count($enabled_social_logins) > 1 ? '2' : '1'; ?> gap-2.5">
                            <?php foreach ($enabled_social_logins as $esp):
                                $p_name = $esp['provider'];
                                $icon = 'logos:' . ($p_name === 'google' ? 'google-icon' : ($p_name === 'github' ? 'github-icon' : 'facebook'));
                                $lbl = ucfirst($p_name);
                            ?>
                                <a href="social-login?provider=<?php echo $p_name; ?>&action=login" class="flex items-center justify-center gap-2 py-2.5 px-4 rounded-xl border border-slate-200 hover:bg-slate-50 text-slate-800 font-semibold text-xs transition-colors">
                                    <span class="iconify text-base shrink-0" data-icon="<?php echo $icon; ?>"></span>
                                    <span class="truncate"><?php echo $lbl; ?></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <p class="text-center mt-6 text-xs text-slate-500">
                        Don&rsquo;t have a <?php echo h($site_name); ?> account?
                        <a href="signup" class="text-[#0a0a0a] font-bold underline hover:text-[#0066ff]">Create your account</a>
                    </p>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <!-- Scripts -->
    <script src="../assets/js/auth.js"></script>
    <script>
        document.querySelectorAll('[data-otp-group]').forEach((group) => {
            const fields = Array.from(group.querySelectorAll('[data-otp-digit]'));
            const hidden = group.closest('form')?.querySelector('[data-otp-value]');
            if (!hidden || fields.length !== 6) return;
            const sync = () => { hidden.value = fields.map((field) => field.value).join(''); };
            const fill = (start, value) => {
                value.replace(/\D/g, '').slice(0, fields.length).split('').forEach((digit, offset) => {
                    if (fields[start + offset]) fields[start + offset].value = digit;
                });
                sync();
                (fields.find((field) => !field.value) || fields[fields.length - 1]).focus();
            };
            fields.forEach((field, index) => {
                field.addEventListener('input', () => {
                    const value = field.value.replace(/\D/g, '');
                    field.value = '';
                    fill(index, value);
                });
                field.addEventListener('keydown', (event) => {
                    if (event.key === 'Backspace' && !field.value && fields[index - 1]) {
                        fields[index - 1].value = '';
                        fields[index - 1].focus();
                        sync();
                    } else if (event.key === 'ArrowLeft' && fields[index - 1]) fields[index - 1].focus();
                    else if (event.key === 'ArrowRight' && fields[index + 1]) fields[index + 1].focus();
                });
                field.addEventListener('paste', (event) => {
                    const pasted = event.clipboardData?.getData('text') || '';
                    if (pasted) { event.preventDefault(); fill(index, pasted); }
                });
            });
            group.closest('form')?.addEventListener('submit', sync);
        });

        // Set local storage theme on body load
        const theme = localStorage.getItem("dameosai_theme") || "light";
        document.documentElement.setAttribute("data-theme", theme);
        if (theme === "dark") {
            document.documentElement.classList.add("dark");
        } else {
            document.documentElement.classList.remove("dark");
        }
    </script>

<script>
(function(){function initAuthMotion(){var reduced=window.matchMedia('(prefers-reduced-motion: reduce)').matches;if(window.AOS&&!reduced)window.AOS.init({duration:400,once:true,offset:20,easing:'ease-out-cubic'});if(reduced)document.querySelectorAll('[data-aos]').forEach(function(el){el.removeAttribute('data-aos')});var skeleton=document.querySelector('.site-loading-skeleton');if(skeleton){requestAnimationFrame(function(){skeleton.classList.add('site-loading-skeleton-hidden');setTimeout(function(){skeleton.remove()},180)})}setTimeout(function(){if(!window.AOS)document.querySelectorAll('[data-aos]').forEach(function(el){el.removeAttribute('data-aos')})},1200)}if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initAuthMotion,{once:true});else initAuthMotion()})();
</script>
</body>
</html>
