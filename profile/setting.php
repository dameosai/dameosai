<?php
/**
 * Dameosai - Account Preferences & Settings Panel
 */
require_once dirname(__DIR__) . '/assets/helper/helper.php';
require_login(); // Route guard: enforce user login

$page_title = "Account Settings";

$tab = $_GET['tab'] ?? 'notifications';
if (!in_array($tab, ['notifications', 'password', 'devices', 'twofactor'])) {
    $tab = 'notifications';
}
$requested_device_page = filter_var($_GET['devices_page'] ?? 1, FILTER_VALIDATE_INT);
$device_page = max(1, $requested_device_page === false ? 1 : (int)$requested_device_page);
$device_page_size = 5;

if ($tab === 'twofactor' && !isset($_SESSION['temp_2fa_secret'])) {
    $_SESSION['temp_2fa_secret'] = generate_totp_secret();
}

$current_session_token = '';
$jwt_cookie_name = 'dameosai_jwt';
$active_session_cookie = $_COOKIE[$jwt_cookie_name] ?? null;
if ($active_session_cookie) {
    $decoded = verify_jwt($active_session_cookie);
    if ($decoded && isset($decoded['session_token'])) {
        $current_session_token = $decoded['session_token'];
    }
}
$current_session_id = $_SESSION['user_session_id'] ?? null;
if (!$current_session_id && $current_session_token !== '') {
    try {
        $current_session_stmt = auth_db()->prepare("SELECT id FROM user_sessions WHERE (session_token = ? OR session_token = ?) AND user_id = ? LIMIT 1");
        $current_session_stmt->execute([$current_session_token, hash('sha256', $current_session_token), $current_user['id']]);
        $current_session_id = $current_session_stmt->fetchColumn() ?: null;
    } catch (PDOException $e) {}
}

$success_message = $_SESSION['flash_setting_success'] ?? '';
unset($_SESSION['flash_setting_success']);
$error_message = $_SESSION['flash_setting_error'] ?? '';
unset($_SESSION['flash_setting_error']);
$reopen_authenticator_modal = !empty($_SESSION['setting_reopen_authenticator']);
unset($_SESSION['setting_reopen_authenticator']);

// Load preferences from DB for user notifications preferences
$newsletter_pref = 0;
$alerts_pref = 0;
$user_email = $current_user['email'];
$user_phone = trim((string)($current_user['phone'] ?? ''));
$tfa_method = null;
$tfa_secret = null;
$verified_email = '';
$verified_whatsapp_phone = '';

function next_enabled_mfa_method(string $email, string $whatsapp_phone, ?string $authenticator_secret): ?string {
    if ($email !== '') return 'email';
    if ($whatsapp_phone !== '') return 'whatsapp';
    if (!empty($authenticator_secret)) return 'authenticator';
    return null;
}

try {
    $pref_stmt = auth_db()->prepare("SELECT newsletter_enabled, security_alerts_enabled, email, phone, two_factor_method, two_factor_email, two_factor_whatsapp_phone, two_factor_secret FROM users WHERE id = ?");
    $pref_stmt->execute([$current_user['id']]);
    $user_prefs = $pref_stmt->fetch();
    if ($user_prefs) {
        $newsletter_pref = (int)$user_prefs['newsletter_enabled'];
        $alerts_pref = (int)$user_prefs['security_alerts_enabled'];
        $user_email = $user_prefs['email'];
        $user_phone = trim((string)($user_prefs['phone'] ?? ''));
        $tfa_method = $user_prefs['two_factor_method'];
        $tfa_secret = $user_prefs['two_factor_secret'];
        $verified_email = trim((string)($user_prefs['two_factor_email'] ?? ''));
        $verified_whatsapp_phone = trim((string)($user_prefs['two_factor_whatsapp_phone'] ?? ''));
    }
} catch (PDOException $e) {}

// Load active sessions
$sessions = [];
$devices_total = 0;
$devices_pages = 1;
try {
    if ($tab === 'devices') {
        $device_count_stmt = auth_db()->prepare("SELECT COUNT(*) FROM user_sessions WHERE user_id = ?");
        $device_count_stmt->execute([$current_user['id']]);
        $devices_total = (int)$device_count_stmt->fetchColumn();
        $devices_pages = max(1, (int)ceil($devices_total / $device_page_size));
        $device_page = min($device_page, $devices_pages);
    }
    $session_fetch_limit = $tab === 'devices' ? $device_page_size + 1 : 0;
    $session_offset = ($device_page - 1) * $device_page_size;
    $session_sql = "SELECT id, session_token, ip_address, device_info, location, last_active, created_at FROM user_sessions WHERE user_id = ? ORDER BY last_active DESC";
    if ($tab === 'devices') {
        $session_sql .= " LIMIT $session_fetch_limit OFFSET $session_offset";
    } else {
        $session_sql .= " LIMIT 1";
    }
    $sess_stmt = auth_db()->prepare($session_sql);
    $sess_stmt->execute([$current_user['id']]);
    $sessions = $sess_stmt->fetchAll();
    
} catch (PDOException $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF verification
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    } 
    // Action 1b: Update Country & Currency preference
    elseif (isset($_POST['update_locale'])) {
        $catalog = get_country_currency_catalog();
        $enabled_cur = get_enabled_currencies();
        $base_cur = get_base_currency();
        $chosen_cc = strtoupper(preg_replace('/[^A-Z]/i', '', (string)($_POST['country'] ?? 'PK')));
        $chosen_cur = strtoupper(preg_replace('/[^A-Z]/i', '', (string)($_POST['currency'] ?? $base_cur['code'])));
        if (!isset($catalog[$chosen_cc])) {
            $chosen_cc = 'PK';
        }
        if (!isset($enabled_cur[$chosen_cur])) {
            $chosen_cur = $catalog[$chosen_cc]['currency'];
            if (!isset($enabled_cur[$chosen_cur])) $chosen_cur = $base_cur['code'];
        }
        $_SESSION['user_country'] = $chosen_cc;
        $_SESSION['user_currency'] = $chosen_cur;
        try {
            $u_loc = auth_db()->prepare('UPDATE users SET country_code = ?, currency_code = ? WHERE id = ?');
            $u_loc->execute([$chosen_cc, $chosen_cur, $current_user['id']]);
        } catch (PDOException $e) {
            error_log('Profile locale DB save failed: ' . $e->getMessage());
        }
        $cookie_opts = [
            'expires' => time() + (365 * 86400),
            'path' => '/',
            'secure' => is_https_connection(),
            'httponly' => false,
            'samesite' => 'Lax',
        ];
        setcookie('dameosai_country', $chosen_cc, $cookie_opts);
        setcookie('dameosai_currency', $chosen_cur, $cookie_opts);
        setcookie('dameosai_locale_chosen', '1', $cookie_opts);
        $_SESSION['flash_setting_success'] = "Country and currency updated to {$catalog[$chosen_cc]['name']} ({$chosen_cur}).";
        header('Location: ' . localized_app_url('setting?tab=notifications', $chosen_cc), true, 303);
        exit;
    }
    // Action 1: Update preferences
    elseif (isset($_POST['update_prefs'])) {
        $newsletter_pref = isset($_POST['newsletter']) ? 1 : 0;
        $alerts_pref = isset($_POST['security_alerts']) ? 1 : 0;
        
        try {
            // Save to Database
            $upd_stmt = auth_db()->prepare("UPDATE users SET newsletter_enabled = ?, security_alerts_enabled = ? WHERE id = ?");
            $upd_stmt->execute([$newsletter_pref, $alerts_pref, $current_user['id']]);
            
            $_SESSION['newsletter_enabled'] = $newsletter_pref;
            $_SESSION['security_alerts_enabled'] = $alerts_pref;
            
            // Newsletter database sync
            if ($newsletter_pref === 1) {
                $sub_stmt = $pdo->prepare("SELECT id FROM subscribers WHERE email = ?");
                $sub_stmt->execute([$user_email]);
                if (!$sub_stmt->fetch()) {
                    $ins_stmt = $pdo->prepare("INSERT INTO subscribers (email) VALUES (?)");
                    $ins_stmt->execute([$user_email]);
                    log_activity('system', 'Newsletter Subscription (Settings)', "Email: $user_email");
                }
            } else {
                $del_stmt = $pdo->prepare("DELETE FROM subscribers WHERE email = ?");
                $del_stmt->execute([$user_email]);
                log_activity('system', 'Newsletter Unsubscription (Settings)', "Email: $user_email");
            }
            
            $success_message = "Your preferences have been saved successfully.";
            $_SESSION['flash_setting_success'] = $success_message;
            header('Location: ' . app_base_url() . 'setting?tab=notifications', true, 303);
            exit;
        } catch (PDOException $e) {
            error_log('Preferences update error: ' . $e->getMessage()); $error_message = "Failed to update preferences. Please try again later.";
        }
    }
    // Action 2: Change Password
    elseif (isset($_POST['change_password'])) {
        $old_pass = $_POST['old_password'] ?? '';
        $new_pass = $_POST['new_password'] ?? '';
        $confirm_pass = $_POST['confirm_password'] ?? '';
        
        if (empty($old_pass) || empty($new_pass) || empty($confirm_pass)) {
            $error_message = "All password fields are required.";
        } elseif (strlen($new_pass) < 6) {
            $error_message = "New password must be at least 6 characters long.";
        } elseif ($new_pass !== $confirm_pass) {
            $error_message = "Confirm password does not match new password.";
        } else {
            // Verify old password against database hash
            $stmt = auth_db()->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->execute([$current_user['id']]);
            $user_db = $stmt->fetch();
            
            if ($user_db && password_verify($old_pass, $user_db['password'])) {
                // Hash and save new password, then revoke all other active sessions
                $new_hash = hash_password_secure($new_pass);
                $current_token = (string)($_SESSION['user_session_token'] ?? ($_SESSION['auth_session_token'] ?? ''));
                $authPdo = auth_db();
                $authPdo->beginTransaction();
                $stmt = $authPdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->execute([$new_hash, $current_user['id']]);
                if ($current_token !== '') {
                    $rev = $authPdo->prepare("DELETE FROM user_sessions WHERE user_id = ? AND session_token <> ? AND session_token <> ?");
                    $rev->execute([$current_user['id'], $current_token, hash('sha256', $current_token)]);
                } else {
                    $rev = $authPdo->prepare("DELETE FROM user_sessions WHERE user_id = ?");
                    $rev->execute([$current_user['id']]);
                }
                $authPdo->commit();
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_regenerate_id(true);
                }
                
                $success_message = "Password updated successfully. Other active sessions have been signed out.";
                log_activity('auth', 'Password Changed', "User ID: " . $current_user['id']);
                $_SESSION['flash_setting_success'] = $success_message;
                header('Location: ' . app_base_url() . 'setting?tab=password', true, 303);
                exit;
            } else {
                $error_message = "Incorrect current password entered.";
            }
        }
    }
    // Action 3: Revoke Device Session
    elseif (isset($_POST['revoke_session'])) {
        $session_id = (int)($_POST['session_id'] ?? 0);
        if ($session_id > 0) {
            try {
                $del_stmt = auth_db()->prepare("DELETE FROM user_sessions WHERE id = ? AND user_id = ?");
                $del_stmt->execute([$session_id, $current_user['id']]);
                if ((string)$session_id === (string)$current_session_id) {
                    unset($_SESSION['user_session_id'], $_SESSION['user_session_token']);
                    clear_jwt_cookie();
                    unset($_SESSION['user_id'], $_SESSION['dameosai_user']);
                }
                $success_message = "Active session revoked successfully.";
                $_SESSION['flash_setting_success'] = $success_message;
                header('Location: ' . app_base_url() . 'setting?tab=devices&devices_page=' . $device_page, true, 303);
                exit;
            } catch (PDOException $e) {
                error_log('Session revoke error: ' . $e->getMessage()); $error_message = "Failed to revoke session. Please try again later.";
            }
        }
    }
    // Enroll each method independently; two_factor_method chooses the sign-in challenge.
    elseif (isset($_POST['start_email_2fa'])) {
        $cd_rl = check_rate_limit(auth_db(), 'mfa_email_cd', (string)$current_user['id'], 1, 60);
        $hr_rl = $cd_rl['allowed'] ? check_rate_limit(auth_db(), 'mfa_email_hr', (string)$current_user['id'], 5, 3600) : $cd_rl;
        if (!$cd_rl['allowed']) {
            $error_message = 'Please wait ' . $cd_rl['retry_after'] . ' seconds before requesting another email code.';
        } elseif (!$hr_rl['allowed']) {
            $error_message = 'Too many email code requests. Please try again later.';
        } else {
            $email_code = (string)random_int(100000, 999999);
            try {
                $sender = trim((string)($_ENV['SMTP_USER_NO_REPLY'] ?? ''));
                if ($sender === '' || !filter_var($sender, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('SMTP sender is unavailable.');
                }
                $debug = '';
                if (!send_smtp_email($user_email, 'Dameosai Two-Step Verification Code', auth_mfa_email_html($email_code, 'Use this 6-digit code to enable email verification'), $sender, 'Dameosai Security', $debug)) {
                    throw new RuntimeException('SMTP delivery did not complete.');
                }
                $_SESSION['pending_email_2fa_user'] = (string)$current_user['id'];
                $_SESSION['pending_email_2fa_email'] = $user_email;
                $_SESSION['pending_email_2fa_hash'] = password_hash($email_code, PASSWORD_DEFAULT);
                $_SESSION['pending_email_2fa_exp'] = time() + 300;
                $_SESSION['pending_email_2fa_attempts'] = 0;
                $_SESSION['flash_setting_success'] = 'We sent a confirmation code to your account email.';
                header('Location: ' . app_base_url() . 'setting?tab=twofactor', true, 303);
                exit;
            } catch (Throwable $e) {
                error_log('Email two-step setup code delivery failed: ' . $e->getMessage());
                $error_message = 'We could not send the confirmation code. Please try again.';
            }
        }
    }
    // Action: Master ON/OFF toggle for Two-Step Verification (preserves saved configuration)
    elseif (isset($_POST['toggle_2fa_master'])) {
        $desired_state = ($_POST['mfa_master_state'] ?? '') === '1';
        $has_configured = ($verified_email !== '' || $verified_whatsapp !== '' || !empty($tfa_secret));
        if ($desired_state) {
            if (!$has_configured) {
                $_SESSION['flash_setting_error'] = 'Configure at least one verification method first.';
            } else {
                $target_method = next_enabled_mfa_method($verified_email, $verified_whatsapp, (string)$tfa_secret);
                $stmt = auth_db()->prepare('UPDATE users SET two_factor_method = ? WHERE id = ?');
                $stmt->execute([$target_method, $current_user['id']]);
                $_SESSION['flash_setting_success'] = 'Two-Step Verification turned ON using ' . strtoupper($target_method) . '.';
                log_activity('auth', '2FA Master Toggled ON', 'Method: ' . $target_method);
            }
        } else {
            $stmt = auth_db()->prepare("UPDATE users SET two_factor_method = 'none' WHERE id = ?");
            $stmt->execute([$current_user['id']]);
            $_SESSION['flash_setting_success'] = 'Two-Step Verification turned OFF. Your saved setup is preserved so you can turn it back ON anytime.';
            log_activity('auth', '2FA Master Toggled OFF', 'Saved methods preserved');
        }
        header('Location: ' . app_base_url() . 'setting?tab=twofactor', true, 303);
        exit;
    }
    elseif (isset($_POST['disable_email_2fa'])) {
        $next_method = $tfa_method === 'email' ? next_enabled_mfa_method('', $verified_whatsapp_phone, $tfa_secret) : $tfa_method;
        auth_db()->prepare('UPDATE users SET two_factor_email = NULL, two_factor_method = ? WHERE id = ?')->execute([$next_method, $current_user['id']]);
        unset($_SESSION['pending_email_2fa_user'], $_SESSION['pending_email_2fa_email'], $_SESSION['pending_email_2fa_hash'], $_SESSION['pending_email_2fa_exp'], $_SESSION['pending_email_2fa_attempts']);
        $_SESSION['flash_setting_success'] = 'Email verification disabled.';
        header('Location: ' . app_base_url() . 'setting?tab=twofactor', true, 303);
        exit;
    }
    elseif (isset($_POST['verify_email_2fa'])) {
        $submitted_code = trim((string)($_POST['email_2fa_code'] ?? ''));
        $valid_pending = preg_match('/^[0-9]{6}$/', $submitted_code) === 1
            && hash_equals((string)($_SESSION['pending_email_2fa_user'] ?? ''), (string)$current_user['id'])
            && hash_equals((string)($_SESSION['pending_email_2fa_email'] ?? ''), (string)$user_email)
            && time() < (int)($_SESSION['pending_email_2fa_exp'] ?? 0)
            && (int)($_SESSION['pending_email_2fa_attempts'] ?? 0) < 5
            && password_verify($submitted_code, (string)($_SESSION['pending_email_2fa_hash'] ?? ''));
        if ($valid_pending) {
            $selected = $tfa_method ?: 'email';
            auth_db()->prepare('UPDATE users SET two_factor_email = ?, two_factor_method = ? WHERE id = ?')->execute([$user_email, $selected, $current_user['id']]);
            unset($_SESSION['pending_email_2fa_user'], $_SESSION['pending_email_2fa_email'], $_SESSION['pending_email_2fa_hash'], $_SESSION['pending_email_2fa_exp'], $_SESSION['pending_email_2fa_attempts']);
            $_SESSION['flash_setting_success'] = 'Email verification enabled. Choose your preferred sign-in method below.';
            header('Location: ' . app_base_url() . 'setting?tab=twofactor', true, 303);
            exit;
        }
        $_SESSION['pending_email_2fa_attempts'] = (int)($_SESSION['pending_email_2fa_attempts'] ?? 0) + 1;
        $error_message = 'The email code is invalid or expired. Request a new code.';
    }
    elseif (isset($_POST['enable_whatsapp_2fa'])) {
        $phone = trim((string)$user_phone);
        if ($phone === '') {
            $error_message = 'Add and save a mobile number in your profile first.';
        } else {
            $cd_rl = check_rate_limit(auth_db(), 'mfa_wa_cd', (string)$current_user['id'], 1, 60);
            $hr_rl = $cd_rl['allowed'] ? check_rate_limit(auth_db(), 'mfa_wa_hr', (string)$current_user['id'], 5, 3600) : $cd_rl;
            if (!$cd_rl['allowed']) {
                $error_message = 'Please wait ' . $cd_rl['retry_after'] . ' seconds before requesting another WhatsApp code.';
            } elseif (!$hr_rl['allowed']) {
                $error_message = 'Too many WhatsApp code requests. Please try again later.';
            } else {
                $setup_code = (string)random_int(100000, 999999);
                if (send_whatsapp_verification_code($phone, $setup_code, 'mfa_setup')) {
                    $_SESSION['pending_whatsapp_user'] = (string)$current_user['id'];
                    $_SESSION['pending_whatsapp_phone'] = $phone;
                    $_SESSION['pending_whatsapp_code_hash'] = password_hash($setup_code, PASSWORD_DEFAULT);
                    $_SESSION['pending_whatsapp_exp'] = time() + 600;
                    $_SESSION['pending_whatsapp_attempts'] = 0;
                    $_SESSION['flash_setting_success'] = 'A WhatsApp confirmation code was sent to your saved number.';
                    header('Location: ' . app_base_url() . 'setting?tab=twofactor', true, 303);
                    exit;
                }
                error_log('WhatsApp MFA enrollment delivery failed.');
                $error_message = 'We could not send a WhatsApp code. Check the saved number and try again.';
            }
        }
    }
    elseif (isset($_POST['disable_whatsapp_2fa'])) {
        $next_method = $tfa_method === 'whatsapp' ? next_enabled_mfa_method($verified_email, '', $tfa_secret) : $tfa_method;
        auth_db()->prepare('UPDATE users SET two_factor_whatsapp_phone = NULL, two_factor_method = ? WHERE id = ?')->execute([$next_method, $current_user['id']]);
        unset($_SESSION['pending_whatsapp_user'], $_SESSION['pending_whatsapp_phone'], $_SESSION['pending_whatsapp_code_hash'], $_SESSION['pending_whatsapp_exp'], $_SESSION['pending_whatsapp_attempts']);
        $_SESSION['flash_setting_success'] = 'WhatsApp verification disabled.';
        header('Location: ' . app_base_url() . 'setting?tab=twofactor', true, 303);
        exit;
    }
    elseif (isset($_POST['verify_whatsapp_2fa'])) {
        $submitted_code = trim((string)($_POST['whatsapp_2fa_code'] ?? ''));
        $pending_phone = (string)($_SESSION['pending_whatsapp_phone'] ?? '');
        $valid = preg_match('/^[0-9]{6}$/', $submitted_code) === 1
            && hash_equals((string)($_SESSION['pending_whatsapp_user'] ?? ''), (string)$current_user['id'])
            && $pending_phone !== '' && hash_equals($pending_phone, (string)$user_phone)
            && time() < (int)($_SESSION['pending_whatsapp_exp'] ?? 0)
            && (int)($_SESSION['pending_whatsapp_attempts'] ?? 0) < max(1, (int)($_ENV['WHATSAPP_OTP_MAX_ATTEMPTS'] ?? 5))
            && password_verify($submitted_code, (string)($_SESSION['pending_whatsapp_code_hash'] ?? ''));
        if ($valid) {
            $selected = $tfa_method ?: 'whatsapp';
            auth_db()->prepare('UPDATE users SET two_factor_whatsapp_phone = ?, two_factor_method = ? WHERE id = ?')->execute([$pending_phone, $selected, $current_user['id']]);
            unset($_SESSION['pending_whatsapp_user'], $_SESSION['pending_whatsapp_phone'], $_SESSION['pending_whatsapp_code_hash'], $_SESSION['pending_whatsapp_exp'], $_SESSION['pending_whatsapp_attempts']);
            $_SESSION['flash_setting_success'] = 'WhatsApp verification enabled. Choose your preferred sign-in method below.';
            header('Location: ' . app_base_url() . 'setting?tab=twofactor', true, 303);
            exit;
        }
        $_SESSION['pending_whatsapp_attempts'] = (int)($_SESSION['pending_whatsapp_attempts'] ?? 0) + 1;
        $error_message = 'The WhatsApp code is invalid or expired. Request a new code.';
    }
    elseif (isset($_POST['verify_authenticator'])) {
        $code = trim((string)($_POST['code'] ?? ''));
        $temp_secret = (string)($_SESSION['temp_2fa_secret'] ?? '');
        if ($temp_secret === '') {
            $error_message = 'Setup session expired. Refresh the page and try again.';
        } elseif (verify_totp_code($temp_secret, $code)) {
            $selected = $tfa_method ?: 'authenticator';
            auth_db()->prepare('UPDATE users SET two_factor_secret = ?, two_factor_method = ? WHERE id = ?')->execute([$temp_secret, $selected, $current_user['id']]);
            unset($_SESSION['temp_2fa_secret']);
            $_SESSION['flash_setting_success'] = 'Authenticator enabled. Choose your preferred sign-in method below.';
            header('Location: ' . app_base_url() . 'setting?tab=twofactor', true, 303);
            exit;
        } else {
            $error_message = 'Invalid 6-digit authenticator code. Please try again.';
        }
    }
    elseif (isset($_POST['disable_2fa'])) {
        $next_method = $tfa_method === 'authenticator' ? next_enabled_mfa_method($verified_email, $verified_whatsapp_phone, null) : $tfa_method;
        auth_db()->prepare('UPDATE users SET two_factor_secret = NULL, two_factor_method = ? WHERE id = ?')->execute([$next_method, $current_user['id']]);
        $_SESSION['flash_setting_success'] = 'Authenticator disabled.';
        header('Location: ' . app_base_url() . 'setting?tab=twofactor', true, 303);
        exit;
    }
    elseif (isset($_POST['select_2fa_method'])) {
        $selected = trim((string)($_POST['selected_2fa_method'] ?? ''));
        $enabled = [
            'email' => $verified_email !== '',
            'whatsapp' => $verified_whatsapp_phone !== '',
            'authenticator' => !empty($tfa_secret),
        ];
        if (empty($enabled[$selected])) {
            $error_message = 'Set up that verification method before selecting it.';
        } else {
            auth_db()->prepare('UPDATE users SET two_factor_method = ? WHERE id = ?')->execute([$selected, $current_user['id']]);
            $_SESSION['flash_setting_success'] = 'Sign-in verification method updated.';
            header('Location: ' . app_base_url() . 'setting?tab=twofactor', true, 303);
            exit;
        }
    }
}
// Redirect after every settings POST so refresh never resubmits a form.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($error_message !== '') {
        $_SESSION['flash_setting_error'] = $error_message;
    } elseif (empty($_SESSION['flash_setting_success'])) {
        $_SESSION['flash_setting_error'] = 'We could not process that settings request. Please try again.';
    }
    if (isset($_POST['verify_authenticator']) && $error_message !== '') {
        $_SESSION['setting_reopen_authenticator'] = true;
    }
    header('Location: ' . app_base_url() . 'setting?tab=' . rawurlencode($tab), true, 303);
    exit;
}
$devices_has_next = count($sessions) > $device_page_size;
if ($devices_has_next) {
    array_pop($sessions);
}
$devices_has_previous = $device_page > 1;
include dirname(__DIR__) . '/assets/php/header.php';
?>

<main id="main-content" class="site-page-content">
<!-- Hero Banner (matching contact page design) -->
<section data-aos="fade-up" class="relative sky-hero-bg px-4 pb-12 pt-16 text-center sm:pb-14 sm:pt-20 font-text">
    <div class="mx-auto max-w-4xl space-y-4">
        <span class="home-eyebrow">Control Panel</span>
        <h1 class="home-hero-title font-display font-extrabold text-4xl text-[#0a0a0a] tracking-apple-tight sm:text-5xl">
            Account Settings
        </h1>
        <span class="mx-auto block h-1 w-16 rounded-full bg-[#0066ff]" aria-hidden="true"></span>
    </div>
</section>

<!-- Settings content section (Full Width) -->
<section data-aos="fade-up" class="home-section bg-[#f8fafc] font-text">
    <div class="w-full max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Alerts Feedback -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-error text-xs mb-6"><?php echo h($error_message); ?></div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success text-xs mb-6"><?php echo h($success_message); ?></div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">

            <!-- Sidebar Navigation Links for Profile/Settings -->
            <div data-aos="fade-up" class="lg:col-span-3 bg-white border border-slate-200/80 p-5 sm:p-6 rounded-[18px] shadow-sm space-y-2">
                <a href="profile" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-[#0a0a0a] transition-colors">
                    <span class="iconify text-lg" data-icon="solar:user-bold"></span> Profile Details
                </a>
                <a href="setting" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-semibold bg-[#0066ff] text-white shadow-md shadow-[#0066ff]/20">
                    <span class="iconify text-lg" data-icon="solar:settings-bold"></span> Preferences Settings
                </a>
                <a href="track-order" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-[#0a0a0a] transition-colors">
                    <span class="iconify text-lg" data-icon="solar:clipboard-list-bold"></span> Track Order
                </a>
            </div>

            <!-- Settings fields panels -->
            <div class="lg:col-span-9 space-y-6">
                <!-- Tabs Navigation -->
                <div class="bg-white border border-slate-200/80 rounded-[18px] px-5 pt-4 shadow-sm flex overflow-x-auto gap-6">
                    <a href="setting?tab=notifications" class="pb-3.5 text-xs font-bold uppercase tracking-wider border-b-2 whitespace-nowrap transition-colors <?php echo $tab === 'notifications' ? 'border-[#0066ff] text-[#0066ff]' : 'border-transparent text-slate-400 hover:text-[#0a0a0a]' ?>">Notifications</a>
                    <a href="setting?tab=password" class="pb-3.5 text-xs font-bold uppercase tracking-wider border-b-2 whitespace-nowrap transition-colors <?php echo $tab === 'password' ? 'border-[#0066ff] text-[#0066ff]' : 'border-transparent text-slate-400 hover:text-[#0a0a0a]' ?>">Change Password</a>
                    <a href="setting?tab=devices" class="pb-3.5 text-xs font-bold uppercase tracking-wider border-b-2 whitespace-nowrap transition-colors <?php echo $tab === 'devices' ? 'border-[#0066ff] text-[#0066ff]' : 'border-transparent text-slate-400 hover:text-[#0a0a0a]' ?>">Active Devices</a>
                    <a href="setting?tab=twofactor" class="pb-3.5 text-xs font-bold uppercase tracking-wider border-b-2 whitespace-nowrap transition-colors <?php echo $tab === 'twofactor' ? 'border-[#0066ff] text-[#0066ff]' : 'border-transparent text-slate-400 hover:text-[#0a0a0a]' ?>">Two-Step Verification</a>
                </div>

                <!-- Notifications Toggles -->
                <?php if ($tab === 'notifications'): ?>
                <div data-aos="fade-up" class="bg-white border border-slate-200/80 p-6 sm:p-8 rounded-[18px] shadow-sm space-y-4 animate-fade-in">
                    <h3 class="font-heading font-bold text-lg text-slate-900">Notification Preferences</h3>
                    <form method="POST" action="" class="space-y-4">
                        <input type="hidden" name="update_prefs" value="1">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <!-- Toggle 1: Newsletter -->
                        <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                            <div>
                                <h4 class="text-sm font-bold text-slate-900">Email Newsletter</h4>
                                <p class="text-xs text-slate-450 font-light mt-0.5">Receive notifications of new code drops, templates, and script packages.</p>
                            </div>
                            <input type="checkbox" name="newsletter" value="1" <?php echo $newsletter_pref ? 'checked' : ''; ?> class="w-5 h-5 rounded cursor-pointer accent-indigo-600">
                        </div>

                        <!-- Toggle 2: Security Alerts -->
                        <div class="flex items-center justify-between pb-2">
                            <div>
                                <h4 class="text-sm font-bold text-slate-900">Security & Login Alerts</h4>
                                <p class="text-xs text-slate-450 font-light mt-0.5">Get notified immediately upon logins from new browsers or password lockout attempts.</p>
                            </div>
                            <input type="checkbox" name="security_alerts" value="1" <?php echo $alerts_pref ? 'checked' : ''; ?> class="w-5 h-5 rounded cursor-pointer accent-indigo-600">
                        </div>
                        
                        <button type="submit" class="btn-primary py-2.5 rounded-xl text-xs font-semibold mt-2 cursor-pointer">Save Preferences</button>
                    </form>
                </div>

                <!-- Country & Currency Preferences -->
                <?php
                $ps_catalog = get_country_currency_catalog();
                $ps_currencies = get_enabled_currencies();
                $ps_active_cc = get_active_country_code();
                $ps_active_cur = get_active_currency();
                ?>
                <div data-aos="fade-up" class="bg-white border border-slate-200/80 p-6 sm:p-8 rounded-[18px] shadow-sm space-y-4 animate-fade-in">
                    <div>
                        <h3 class="font-heading font-bold text-lg text-slate-900">Country &amp; Currency</h3>
                        <p class="text-xs text-slate-500 mt-1">Choose your region and display currency across the marketplace, cart, and checkout.</p>
                    </div>
                    <form method="POST" action="" class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
                        <input type="hidden" name="update_locale" value="1">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        <div>
                            <label for="profile-country" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Country / Region</label>
                            <select id="profile-country" name="country" class="w-full px-4 py-2.5 rounded-xl border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066ff]">
                                <?php foreach ($ps_catalog as $cc => $meta): ?>
                                    <option value="<?php echo h($cc); ?>" <?php echo $ps_active_cc === $cc ? 'selected' : ''; ?>><?php echo h($meta['name']); ?> (<?php echo h($cc); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="profile-currency" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Currency</label>
                            <select id="profile-currency" name="currency" class="w-full px-4 py-2.5 rounded-xl border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066ff]">
                                <?php foreach ($ps_currencies as $code => $cur): ?>
                                    <option value="<?php echo h($code); ?>" <?php echo $ps_active_cur['code'] === $code ? 'selected' : ''; ?>><?php echo h($code); ?> — <?php echo h($cur['name']); ?> (<?php echo h($cur['symbol']); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <button type="submit" class="btn-primary py-2.5 px-6 rounded-xl text-xs font-semibold cursor-pointer">Save Country &amp; Currency</button>
                        </div>
                    </form>
                </div>
                <?php endif; ?>

                <!-- Form 2: Password Changer -->
                <?php if ($tab === 'password'): ?>
                <div data-aos="fade-up" class="bg-white border border-slate-200/80 p-6 sm:p-8 rounded-[18px] shadow-sm space-y-4 animate-fade-in">
                    <h3 class="font-heading font-bold text-lg text-slate-900">Change Password</h3>
                    <form method="POST" action="" class="space-y-4">
                        <input type="hidden" name="change_password" value="1">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="space-y-1 relative">
                            <label for="old-pass" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Current Password</label>
                            <input type="password" id="old-pass" name="old_password" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter current password" required>
                            <span class="password-toggle absolute right-4 top-9 text-slate-400 cursor-pointer" title="Show/Hide">
                                <iconify-icon icon="mdi:eye-off" class="text-lg"></iconify-icon>
                            </span>
                        </div>
                        
                        <div class="space-y-1 relative">
                            <label for="new-pass" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">New Password</label>
                            <input type="password" id="new-pass" name="new_password" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter new password" required minlength="6">
                            <span class="password-toggle absolute right-4 top-9 text-slate-400 cursor-pointer" title="Show/Hide">
                                <iconify-icon icon="mdi:eye-off" class="text-lg"></iconify-icon>
                            </span>
                        </div>

                        <div class="space-y-1 relative">
                            <label for="confirm-pass" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Confirm New Password</label>
                            <input type="password" id="confirm-pass" name="confirm_password" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a]" placeholder="Confirm new password" required minlength="6">
                            <span class="password-toggle absolute right-4 top-9 text-slate-400 cursor-pointer" title="Show/Hide">
                                <iconify-icon icon="mdi:eye-off" class="text-lg"></iconify-icon>
                            </span>
                        </div>
                        
                        <button type="submit" class="btn-primary py-2.5 rounded-xl text-xs font-semibold cursor-pointer">Update Password</button>
                    </form>
                </div>
                <?php endif; ?>

                <!-- Active Devices Tab Panel -->
                <?php if ($tab === 'devices'): ?>
                <div data-aos="fade-up" class="bg-white border border-slate-200/80 p-6 sm:p-8 rounded-[18px] shadow-sm space-y-6 animate-fade-in">
                    <div>
                        <h3 class="font-heading font-bold text-lg text-slate-900">Active Sessions</h3>
                        <p class="text-xs text-slate-450 mt-1 font-light leading-relaxed">Location is based on the network IP recorded at sign-in. Your device’s GPS location is not accessed.</p>
                    </div>

                    <div class="space-y-4">
                        <?php if (empty($sessions)): ?>
                            <p class="text-xs text-slate-400 font-light py-2">No active sessions tracked.</p>
                        <?php else: ?>
                            <?php foreach ($sessions as $sess): ?>
                                <?php 
                                    $is_current = ($sess['session_token'] === $current_session_token || (string)$sess['id'] === (string)$current_session_id);
                                    $device_label = $sess['device_info'] ?: 'Unknown Browser / OS';
                                    $ip_label = $sess['ip_address'] ?: 'Unknown IP';
                                    $raw_loc = trim((string)($sess['location'] ?? ''));
                                    $session_tz = '';
                                    if (preg_match('/\(([A-Za-z_]+\/[A-Za-z0-9_+\-]+)\)/', $raw_loc, $tz_match) && in_array($tz_match[1], timezone_identifiers_list(), true)) {
                                        $session_tz = $tz_match[1];
                                    } elseif (preg_match('/^Country:\s*([A-Z]{2})$/i', $raw_loc, $cc_match)) {
                                        $cname = country_code_to_name($cc_match[1]);
                                        if ($cname !== '') {
                                            $raw_loc = $cname;
                                        }
                                    }
                                    $loc_label = $raw_loc !== '' ? $raw_loc : 'Location unavailable';
                                    $ts = strtotime((string)$sess['last_active']);
                                    $iso_time = $ts ? gmdate('c', $ts) : '';
                                    if ($ts && $session_tz !== '') {
                                        $dt = new DateTimeImmutable('@' . $ts);
                                        $dt = $dt->setTimezone(new DateTimeZone($session_tz));
                                        $last_active_time = $dt->format('M d, Y H:i T');
                                    } else {
                                        $last_active_time = $ts ? date('M d, Y H:i T', $ts) : 'Unknown time';
                                    }
                                ?>
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between p-4 rounded-xl border <?php echo $is_current ? 'border-[#0066ff]/30 bg-[#0066ff]/5' : 'border-slate-100 bg-slate-50/40' ?> gap-4 transition-colors">
                                    <div class="flex items-start gap-3">
                                        <span class="iconify text-2xl mt-0.5 <?php echo $is_current ? 'text-[#0066ff]' : 'text-slate-400' ?>" data-icon="<?php echo strpos(strtolower($device_label), 'windows') !== false || strpos(strtolower($device_label), 'mac') !== false || strpos(strtolower($device_label), 'linux') !== false ? 'solar:laptop-bold' : 'solar:smartphone-bold' ?>"></span>
                                        <div>
                                            <div class="flex items-center gap-2">
                                                <h4 class="text-xs font-bold text-[#0a0a0a]"><?php echo h($device_label); ?></h4>
                                                <?php if ($is_current): ?>
                                                    <span class="text-[9px] font-semibold text-emerald-600 bg-emerald-100 px-2 py-0.5 rounded-full">Current Device</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-[11px] text-slate-500 mt-1 font-light space-y-0.5">
                                                <div>IP: <span class="font-mono"><?php echo h($ip_label); ?></span> &bull; Location: <span><?php echo h($loc_label); ?></span></div>
                                                <div>Last active: <span data-session-time="<?php echo h($iso_time); ?>" data-session-tz="<?php echo h($session_tz); ?>"><?php echo h($last_active_time); ?></span></div>
                                            </div>
                                        </div>
                                    </div>
                                    <form method="POST" action="" class="flex items-center">
                                        <input type="hidden" name="revoke_session" value="1">
                                        <input type="hidden" name="session_id" value="<?php echo $sess['id']; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                        <button type="submit" class="px-3.5 py-1.5 rounded-lg text-[10px] font-bold border transition-colors cursor-pointer <?php echo $is_current ? 'border-red-500/30 text-red-600 hover:bg-red-50' : 'border-slate-200 text-slate-500 hover:text-slate-800' ?>">
                                            <?php echo $is_current ? 'Log out' : 'Revoke Session' ?>
                                        </button>
                                    </form>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <?php if ($devices_has_next || $devices_has_previous): ?>
                    <nav aria-label="Device sessions pagination" class="flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-xs text-slate-500">Showing <?php echo min($devices_total, (($device_page - 1) * $device_page_size) + 1); ?>–<?php echo min($devices_total, ($device_page - 1) * $device_page_size + count($sessions)); ?> of <?php echo $devices_total; ?> devices</p>
                        <div class="flex items-center gap-1">
                            <?php if ($devices_has_previous): ?><a class="rounded-full border border-[#0066ff]/20 px-3 py-2 text-xs font-semibold text-[#0066ff]" href="?tab=devices&amp;devices_page=<?php echo $device_page - 1; ?>">Previous</a><?php endif; ?>
                            <?php if ($devices_has_next): ?><a class="rounded-full border border-[#0066ff]/20 px-3 py-2 text-xs font-semibold text-[#0066ff]" href="?tab=devices&amp;devices_page=<?php echo $device_page + 1; ?>">Next</a><?php endif; ?>
                        </div>
                    </nav>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

                <!-- Two-Step Verification Tab Panel -->
                <?php if ($tab === 'twofactor'): ?>
                <div data-aos="fade-up" class="bg-white border border-slate-200/80 p-6 sm:p-8 rounded-[18px] shadow-sm space-y-6 animate-fade-in">
                    <?php
                    $mfa_has_any = ($verified_email !== '' || $verified_whatsapp !== '' || !empty($tfa_secret));
                    $mfa_is_on = $mfa_has_any && $tfa_method !== 'none' && $tfa_method !== '';
                    ?>
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <div>
                            <h3 class="font-heading font-bold text-lg text-slate-900">Two-Step Verification (MFA)</h3>
                            <p class="text-xs text-slate-450 mt-1 font-light leading-relaxed">Protect your account from unauthorized entry by adding an additional layer of verification on login.</p>
                        </div>
                        <?php if ($mfa_has_any): ?>
                            <form method="POST" action="setting?tab=twofactor" class="shrink-0">
                                <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">
                                <input type="hidden" name="toggle_2fa_master" value="1">
                                <input type="hidden" name="mfa_master_state" value="<?php echo $mfa_is_on ? '0' : '1'; ?>">
                                <button type="submit" role="switch" aria-checked="<?php echo $mfa_is_on ? 'true' : 'false'; ?>" class="inline-flex items-center gap-2.5 rounded-full border px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer <?php echo $mfa_is_on ? 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100' : 'border-slate-200 bg-slate-100 text-slate-600 hover:bg-slate-200'; ?>" title="<?php echo $mfa_is_on ? 'Turn OFF (keeps saved setup)' : 'Turn ON'; ?>">
                                    <span class="relative inline-flex h-5 w-9 shrink-0 rounded-full transition-colors <?php echo $mfa_is_on ? 'bg-emerald-600' : 'bg-slate-400'; ?>">
                                        <span class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition-transform mt-0.5 <?php echo $mfa_is_on ? 'translate-x-4 ml-0.5' : 'translate-x-0.5'; ?>"></span>
                                    </span>
                                    <span><?php echo $mfa_is_on ? 'ON' : 'OFF (Paused)'; ?></span>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <div class="space-y-5">
                        <!-- Email verification -->
                        <div class="rounded-xl border border-slate-200 bg-slate-50/30 p-4">
                            <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                <div>
                                    <h4 class="flex items-center gap-2 text-sm font-semibold text-slate-900"><span class="iconify text-indigo-600" data-icon="solar:letter-bold" aria-hidden="true"></span>Email code <?php if ($verified_email !== ''): ?><span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] text-emerald-700">Set up</span><?php endif; ?></h4>
                                    <p class="mt-1 text-xs text-slate-500">Verified address: <?php echo $verified_email !== '' ? h($verified_email) : 'None'; ?>. Current account email: <?php echo h($user_email); ?>.</p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <?php if ($verified_email === '' || $verified_email !== $user_email): ?>
                                        <form method="POST" action="setting?tab=twofactor"><input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>"><button type="submit" name="start_email_2fa" value="1" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700">Verify email</button></form>
                                    <?php endif; ?>
                                    <?php if ($verified_email !== ''): ?>
                                        <form method="POST" action="setting?tab=twofactor"><input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>"><button type="submit" name="disable_email_2fa" value="1" class="rounded-xl border border-rose-200 px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">Disable</button></form>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if ((string)($_SESSION['pending_email_2fa_user'] ?? '') === (string)$current_user['id'] && time() < (int)($_SESSION['pending_email_2fa_exp'] ?? 0)): ?>
                                <form method="POST" action="setting?tab=twofactor" class="mt-4 border-t border-slate-200 pt-4">
                                    <input type="hidden" name="verify_email_2fa" value="1"><input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">
                                    <label for="email-2fa-code" class="block text-xs font-semibold text-slate-700">Enter the 6-digit email code</label>
                                    <input type="hidden" name="email_2fa_code" data-otp-value>
                                    <div class="mt-3 flex flex-wrap items-center gap-3"><div class="flex gap-2" data-otp-group role="group" aria-label="Six digit email confirmation code">
                                        <?php for ($digit_index = 0; $digit_index < 6; $digit_index++): ?>
                                            <input type="text" inputmode="numeric" pattern="[0-9]" maxlength="1" required id="<?php echo $digit_index === 0 ? 'email-2fa-code' : 'email-2fa-digit-' . $digit_index; ?>" aria-label="Email code digit <?php echo $digit_index + 1; ?>" autocomplete="<?php echo $digit_index === 0 ? 'one-time-code' : 'off'; ?>" class="h-11 w-9 rounded-xl border border-slate-200 bg-white text-center font-mono text-base font-bold text-slate-800 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 sm:w-10" data-otp-digit>
                                        <?php endfor; ?>
                                    </div><button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700">Confirm email</button></div>
                                    <p class="mt-2 text-xs text-slate-500">Code expires in 5 minutes.</p>
                                </form>
                            <?php endif; ?>
                        </div>

                        <!-- WhatsApp verification -->
                        <div class="rounded-xl border border-slate-200 bg-slate-50/30 p-4">
                            <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                <div>
                                    <h4 class="flex items-center gap-2 text-sm font-semibold text-slate-900"><span class="iconify text-emerald-600" data-icon="solar:phone-bold" aria-hidden="true"></span>WhatsApp code <?php if ($verified_whatsapp_phone !== ''): ?><span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] text-emerald-700">Set up</span><?php endif; ?></h4>
                                    <p class="mt-1 text-xs text-slate-500">Verified number: <?php echo $verified_whatsapp_phone !== '' ? h($verified_whatsapp_phone) : 'None'; ?>. Saved profile number: <?php echo $user_phone !== '' ? h($user_phone) : 'None'; ?>.</p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <?php if ($verified_whatsapp_phone === '' || $verified_whatsapp_phone !== $user_phone): ?>
                                        <form method="POST" action="setting?tab=twofactor"><input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>"><button type="submit" name="enable_whatsapp_2fa" value="1" <?php echo $user_phone === '' ? 'disabled' : ''; ?> class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50">Verify number</button></form>
                                    <?php endif; ?>
                                    <?php if ($verified_whatsapp_phone !== ''): ?>
                                        <form method="POST" action="setting?tab=twofactor"><input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>"><button type="submit" name="disable_whatsapp_2fa" value="1" class="rounded-xl border border-rose-200 px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">Disable</button></form>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if ((string)($_SESSION['pending_whatsapp_user'] ?? '') === (string)$current_user['id'] && time() < (int)($_SESSION['pending_whatsapp_exp'] ?? 0)): ?>
                                <form method="POST" action="setting?tab=twofactor" class="mt-4 border-t border-slate-200 pt-4">
                                    <input type="hidden" name="verify_whatsapp_2fa" value="1"><input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">
                                    <label for="whatsapp-2fa-code" class="block text-xs font-semibold text-slate-700">Enter the 6-digit WhatsApp code</label>
                                    <input type="hidden" name="whatsapp_2fa_code" data-otp-value>
                                    <div class="mt-3 flex flex-wrap items-center gap-3"><div class="flex gap-2" data-otp-group role="group" aria-label="Six digit WhatsApp confirmation code">
                                        <?php for ($digit_index = 0; $digit_index < 6; $digit_index++): ?>
                                            <input type="text" inputmode="numeric" pattern="[0-9]" maxlength="1" required id="<?php echo $digit_index === 0 ? 'whatsapp-2fa-code' : 'whatsapp-2fa-digit-' . $digit_index; ?>" aria-label="WhatsApp code digit <?php echo $digit_index + 1; ?>" autocomplete="<?php echo $digit_index === 0 ? 'one-time-code' : 'off'; ?>" class="h-11 w-9 rounded-xl border border-slate-200 bg-white text-center font-mono text-base font-bold text-slate-800 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 sm:w-10" data-otp-digit>
                                        <?php endfor; ?>
                                    </div><button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700">Confirm WhatsApp</button></div>
                                </form>
                            <?php endif; ?>
                        </div>

                        <!-- Authenticator app -->
                        <div class="rounded-xl border border-slate-200 bg-slate-50/30 p-4">
                            <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                <div>
                                    <h4 class="flex items-center gap-2 text-sm font-semibold text-slate-900"><span class="iconify text-indigo-600" data-icon="solar:shield-keyhole-bold" aria-hidden="true"></span>Authenticator app <?php if (!empty($tfa_secret)): ?><span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] text-emerald-700">Set up</span><?php endif; ?></h4>
                                    <p class="mt-1 text-xs text-slate-500">Generate codes with Google Authenticator or Microsoft Authenticator.</p>
                                </div>
                                <?php if (!empty($tfa_secret)): ?>
                                    <form method="POST" action="setting?tab=twofactor"><input type="hidden" name="disable_2fa" value="1"><input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>"><button type="submit" class="rounded-xl border border-rose-200 px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">Disable</button></form>
                                <?php else: ?>
                                    <button type="button" onclick="openAuthModal()" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700">Set up app</button>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if ($verified_email !== '' || $verified_whatsapp_phone !== '' || !empty($tfa_secret)): ?>
                            <form method="POST" action="setting?tab=twofactor" class="rounded-xl border border-blue-200 bg-blue-50/50 p-4">
                                <input type="hidden" name="select_2fa_method" value="1"><input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">
                                <fieldset>
                                    <legend class="text-sm font-semibold text-slate-900">Choose the method used at sign-in</legend>
                                    <p class="mt-1 text-xs text-slate-500">You can keep all three methods set up. One method sends or generates the code for each sign-in.</p>
                                    <div class="mt-3 flex flex-wrap gap-3">
                                        <?php if ($verified_email !== ''): ?><label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-800"><input type="radio" name="selected_2fa_method" value="email" <?php echo $tfa_method === 'email' ? 'checked' : ''; ?> required> Email</label><?php endif; ?>
                                        <?php if ($verified_whatsapp_phone !== ''): ?><label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-800"><input type="radio" name="selected_2fa_method" value="whatsapp" <?php echo $tfa_method === 'whatsapp' ? 'checked' : ''; ?> required> WhatsApp</label><?php endif; ?>
                                        <?php if (!empty($tfa_secret)): ?><label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-800"><input type="radio" name="selected_2fa_method" value="authenticator" <?php echo $tfa_method === 'authenticator' ? 'checked' : ''; ?> required> Authenticator</label><?php endif; ?>
                                    </div>
                                </fieldset>
                                <button type="submit" class="mt-4 rounded-xl bg-[#0066ff] px-4 py-2 text-xs font-semibold text-white hover:bg-[#0052cc]">Save sign-in method</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
</section>
</main>

<!-- Authenticator Setup Modal -->
<?php if ($tab === 'twofactor' && empty($tfa_secret)): ?>
    <?php
    $email_encoded = rawurlencode($current_user['email']);
    $secret_encoded = rawurlencode($_SESSION['temp_2fa_secret']);
    $otpauth_uri = "otpauth://totp/Dameosai:{$email_encoded}?secret={$secret_encoded}&issuer=Dameosai";
    ?>
    <div id="authenticatorModal" class="fixed inset-0 z-50 flex items-center justify-center hidden">
        <!-- Backdrop -->
        <div onclick="closeAuthModal()" class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm"></div>
        <!-- Card Container -->
        <div class="relative bg-white border border-slate-200 w-full max-w-md p-6 rounded-2xl shadow-xl animate-fade-in space-y-4 mx-4">
            <button onclick="closeAuthModal()" class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 transition-colors cursor-pointer">
                <span class="iconify text-xl" data-icon="solar:close-square-bold"></span>
            </button>
            <h3 class="font-heading font-bold text-lg text-slate-900 flex items-center gap-2">
                <span class="iconify text-xl text-indigo-600" data-icon="solar:shield-keyhole-bold"></span> Setup Authenticator
            </h3>
            
            <form method="POST" action="" class="space-y-4">
                <input type="hidden" name="verify_authenticator" value="1">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                
                <div class="space-y-1">
                    <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">1. Select Authenticator App</label>
                    <select name="app_type" required class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-xs outline-none text-slate-850">
                        <option value="google">Google Authenticator</option>
                        <option value="microsoft">Microsoft Authenticator</option>
                    </select>
                </div>
                
                <div class="space-y-2">
                    <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">2. Enter Key in Your Authenticator App</label>
                    <div class="flex flex-col items-center justify-center p-4 bg-slate-50 rounded-xl border border-slate-200/50 space-y-2">
                        <div class="text-center">
                            <span class="text-[9px] text-slate-400 block uppercase font-semibold">Manual Secret Key (Base32)</span>
                            <code class="text-xs font-bold font-mono tracking-wider select-all text-indigo-700 bg-slate-100 px-3 py-1.5 rounded mt-1 inline-block"><?php echo implode(' ', str_split($_SESSION['temp_2fa_secret'], 4)); ?></code>
                        </div>
                        <a href="<?php echo h($otpauth_uri); ?>" class="text-[11px] font-semibold text-indigo-600 hover:underline">Open in Authenticator App</a>
                        <p class="text-[10px] text-slate-500 text-center">For your security, this setup key is never sent to external QR services.</p>
                    </div>
                </div>
                
                <div class="space-y-1">
                    <label for="verification-code" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">3. Confirm Code from App</label>
                <input type="hidden" name="code" data-otp-value>
                <div class="flex justify-center gap-2" data-otp-group role="group" aria-label="Six digit authenticator code">
                    <?php for ($digit_index = 0; $digit_index < 6; $digit_index++): ?>
                        <input type="text" inputmode="numeric" pattern="[0-9]" maxlength="1" required id="<?php echo $digit_index === 0 ? 'verification-code' : 'authenticator-digit-' . $digit_index; ?>" aria-label="Authenticator code digit <?php echo $digit_index + 1; ?>" autocomplete="off" class="h-11 w-10 rounded-xl border border-slate-200 bg-[#fafafc] text-center font-mono text-base font-bold text-slate-800 outline-none focus:border-indigo-600 focus:ring-2 focus:ring-indigo-100" data-otp-digit>
                    <?php endfor; ?>
                </div>
                </div>
                
                <button type="submit" class="w-full btn-primary py-2.5 rounded-full text-xs font-semibold cursor-pointer">Verify & Enable</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<script>
    function openAuthModal() {
        const modal = document.getElementById('authenticatorModal');
        if (modal) modal.classList.remove('hidden');
    }
    
    function closeAuthModal() {
        const modal = document.getElementById('authenticatorModal');
        if (modal) modal.classList.add('hidden');
    }

    function initOtpGroups() {
        document.querySelectorAll('[data-otp-group]').forEach((group) => {
            const fields = Array.from(group.querySelectorAll('[data-otp-digit]'));
            const hidden = group.closest('form')?.querySelector('[data-otp-value]');
            if (!hidden || fields.length !== 6) return;
            const sync = () => { hidden.value = fields.map((field) => field.value).join(''); };
            const fill = (start, value) => {
                const digits = value.replace(/\D/g, '').slice(0, fields.length);
                digits.split('').forEach((digit, offset) => {
                    if (fields[start + offset]) fields[start + offset].value = digit;
                });
                sync();
                const next = fields.find((field) => !field.value);
                (next || fields[fields.length - 1]).focus();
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
                    } else if (event.key === 'ArrowLeft' && fields[index - 1]) {
                        fields[index - 1].focus();
                    } else if (event.key === 'ArrowRight' && fields[index + 1]) {
                        fields[index + 1].focus();
                    }
                });
                field.addEventListener('paste', (event) => {
                    const pasted = event.clipboardData?.getData('text') || '';
                    if (pasted) {
                        event.preventDefault();
                        fill(index, pasted);
                    }
                });
            });
            group.closest('form')?.addEventListener('submit', sync);
        });
    }

    document.addEventListener("DOMContentLoaded", () => {
        highlightActiveThemeCard();
        initOtpGroups();
        if (<?php echo $reopen_authenticator_modal ? 'true' : 'false'; ?>) openAuthModal();
    });

    function setThemePreference(mode) {
        localStorage.setItem("dameosai_theme", mode);
        document.documentElement.setAttribute("data-theme", mode);
        if (mode === "dark") {
            document.documentElement.classList.add("dark");
        } else {
            document.documentElement.classList.remove("dark");
        }
        highlightActiveThemeCard();
        // Update header icon if script.js loader is active
        if (typeof updateThemeIcon === "function") {
            updateThemeIcon(mode);
        }
        showToast(`Theme changed to ${mode} mode`, "success");
    }

    function highlightActiveThemeCard() {
        const currentTheme = localStorage.getItem("dameosai_theme") || "light";
        const lightCard = document.getElementById("theme-card-light");
        const darkCard = document.getElementById("theme-card-dark");
        
        if (lightCard && darkCard) {
            if (currentTheme === "dark") {
                darkCard.className = "border-2 border-indigo-600 bg-indigo-50/5 rounded-xl p-4 cursor-pointer text-center space-y-2";
                lightCard.className = "border-2 border-slate-200 rounded-xl p-4 cursor-pointer hover:border-indigo-500 transition-colors text-center space-y-2";
            } else {
                lightCard.className = "border-2 border-indigo-600 bg-indigo-50/5 rounded-xl p-4 cursor-pointer text-center space-y-2";
                darkCard.className = "border-2 border-slate-200 rounded-xl p-4 cursor-pointer hover:border-indigo-500 transition-colors text-center space-y-2";
            }
        }
    }

    // Format session timestamps into the session's country timezone (or browser local timezone).
    document.querySelectorAll('[data-session-time]').forEach((el) => {
        const iso = el.getAttribute('data-session-time');
        if (!iso) return;
        const d = new Date(iso);
        if (isNaN(d.getTime())) return;
        const tz = el.getAttribute('data-session-tz') || Intl.DateTimeFormat().resolvedOptions().timeZone;
        try {
            el.textContent = new Intl.DateTimeFormat('en-US', {
                month: 'short', day: '2-digit', year: 'numeric',
                hour: '2-digit', minute: '2-digit', hour12: false,
                timeZone: tz, timeZoneName: 'short'
            }).format(d);
        } catch (e) {}
    });
</script>




<?php include dirname(__DIR__) . '/assets/php/footer.php'; ?>
