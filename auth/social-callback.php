<?php
/**
 * Dameosai - Social Media OAuth 2.0 Callback Handler
 */
require_once dirname(__DIR__) . '/db/config.php';

$provider = strtolower(trim($_GET['provider'] ?? ($_SESSION['oauth_provider'] ?? '')));
$state = $_GET['state'] ?? '';
$code = $_GET['code'] ?? '';
$error = $_GET['error'] ?? '';

// Error from provider (e.g. user cancelled)
if (!empty($error)) {
    $_SESSION['toast_message'] = "Social sign-in was cancelled or denied.";
    $_SESSION['toast_type'] = "info";
    header("Location: login");
    exit;
}

// Anti-CSRF State Token Validation
$session_state = $_SESSION['oauth_state'] ?? '';
if (empty($state) || empty($session_state) || !hash_equals($session_state, $state)
    || !hash_equals((string)($_SESSION['oauth_provider'] ?? ''), $provider)) {
    $_SESSION['toast_message'] = "We couldn’t verify your sign-in request. Please try again.";
    $_SESSION['toast_type'] = "error";
    header("Location: login");
    exit;
}
unset($_SESSION['oauth_state']);

if (empty($code) || empty($provider) || !in_array($provider, ['google', 'github', 'facebook'])) {
    $_SESSION['toast_message'] = "The sign-in response was incomplete. Please try again.";
    $_SESSION['toast_type'] = "error";
    header("Location: login");
    exit;
}

$sp = get_social_provider($provider);
if (!$sp || empty($sp['client_id']) || empty($sp['client_secret'])) {
    $_SESSION['toast_message'] = ucfirst($provider) . " sign-in isn’t configured correctly. Please contact the administrator.";
    $_SESSION['toast_type'] = "error";
    header("Location: login");
    exit;
}

$site_root = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
$redirect_uri = !empty($sp['redirect_url']) ? $sp['redirect_url'] : rtrim($site_root, '/') . '/auth/social-callback?provider=' . $provider;
$oauth_action = $_SESSION['oauth_action'] ?? 'login';
if (!in_array($oauth_action, ['login', 'signup'], true)) {
    $oauth_action = 'login';
}

// Helper: HTTP request with cURL
function oauth_curl($url, $method = 'GET', $data = [], $headers = []) {
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The cURL extension is required for social sign-in.');
    }
    $ch = curl_init();
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($data) ? http_build_query($data) : $data);
    } else {
        if (!empty($data)) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($data);
        }
        curl_setopt($ch, CURLOPT_URL, $url);
    }
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    $res = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    if ($res === false || $status < 200 || $status >= 300) {
        error_log('OAuth provider request failed (HTTP ' . $status . '): ' . ($curl_error ?: 'non-success response'));
        throw new RuntimeException('Social sign-in provider request failed.');
    }
    return $res;
}

$user_email = '';
$user_name = '';
$first_name = '';
$last_name = '';
$provider_uid = '';
$profile_img = null;

if ($provider === 'google') {
    // 1. Exchange code for access token
    $token_url = 'https://oauth2.googleapis.com/token';
    $token_data = [
        'code'          => $code,
        'client_id'     => $sp['client_id'],
        'client_secret' => $sp['client_secret'],
        'redirect_uri'  => $redirect_uri,
        'grant_type'    => 'authorization_code'
    ];
    $token_res = oauth_curl($token_url, 'POST', $token_data);
    $token_json = json_decode($token_res, true);
    $access_token = $token_json['access_token'] ?? '';

    if (empty($access_token)) {
        $_SESSION['toast_message'] = "Google sign-in couldn’t be completed. Please try again.";
        $_SESSION['toast_type'] = "error";
        header("Location: login");
        exit;
    }

    // 2. Fetch User Profile
    $userinfo_res = oauth_curl('https://www.googleapis.com/oauth2/v3/userinfo', 'GET', [], [
        'Authorization: Bearer ' . $access_token
    ]);
    $userinfo = json_decode($userinfo_res, true);

    $provider_uid = $userinfo['sub'] ?? '';
    $user_email = strtolower(trim($userinfo['email'] ?? ''));
    if (empty($userinfo['email_verified'])) {
        $user_email = '';
    }
    $user_name = trim($userinfo['name'] ?? '');
    $first_name = trim($userinfo['given_name'] ?? '');
    $last_name = trim($userinfo['family_name'] ?? '');
    $profile_img = $userinfo['picture'] ?? null;

} elseif ($provider === 'github') {
    // 1. Exchange code for access token
    $token_url = 'https://github.com/login/oauth/access_token';
    $token_data = [
        'code'          => $code,
        'client_id'     => $sp['client_id'],
        'client_secret' => $sp['client_secret'],
        'redirect_uri'  => $redirect_uri
    ];
    $token_res = oauth_curl($token_url, 'POST', $token_data, [
        'Accept: application/json'
    ]);
    $token_json = json_decode($token_res, true);
    $access_token = $token_json['access_token'] ?? '';

    if (empty($access_token)) {
        $_SESSION['toast_message'] = "GitHub sign-in couldn’t be completed. Please try again.";
        $_SESSION['toast_type'] = "error";
        header("Location: login");
        exit;
    }

    // 2. Fetch User Profile
    $headers = [
        'Authorization: Bearer ' . $access_token,
        'User-Agent: Dameosai-Platform-OAuth'
    ];
    $user_res = oauth_curl('https://api.github.com/user', 'GET', [], $headers);
    $userinfo = json_decode($user_res, true);

    $provider_uid = (string)($userinfo['id'] ?? '');
    $user_email = strtolower(trim($userinfo['email'] ?? ''));
    $user_name = trim($userinfo['name'] ?? ($userinfo['login'] ?? ''));
    $profile_img = $userinfo['avatar_url'] ?? null;

    // If public email is not set, fetch private emails
    if (empty($user_email)) {
        $emails_res = oauth_curl('https://api.github.com/user/emails', 'GET', [], $headers);
        $emails = json_decode($emails_res, true);
        if (is_array($emails)) {
            foreach ($emails as $em) {
                if (!empty($em['primary']) && !empty($em['verified'])) {
                    $user_email = strtolower(trim($em['email']));
                    break;
                }
            }
        }
    }

} elseif ($provider === 'facebook') {
    // 1. Exchange code for access token
    $token_url = 'https://graph.facebook.com/v18.0/oauth/access_token';
    $token_data = [
        'code'          => $code,
        'client_id'     => $sp['client_id'],
        'client_secret' => $sp['client_secret'],
        'redirect_uri'  => $redirect_uri
    ];
    $token_res = oauth_curl($token_url, 'GET', $token_data);
    $token_json = json_decode($token_res, true);
    $access_token = $token_json['access_token'] ?? '';

    if (empty($access_token)) {
        $_SESSION['toast_message'] = "Facebook sign-in couldn’t be completed. Please try again.";
        $_SESSION['toast_type'] = "error";
        header("Location: login");
        exit;
    }

    // 2. Fetch User Profile
    $userinfo_res = oauth_curl('https://graph.facebook.com/me', 'GET', [
        'fields'       => 'id,name,first_name,last_name,email,picture.type(large)',
        'access_token' => $access_token
    ]);
    $userinfo = json_decode($userinfo_res, true);

    $provider_uid = (string)($userinfo['id'] ?? '');
    $user_email = strtolower(trim($userinfo['email'] ?? ''));
    $user_name = trim($userinfo['name'] ?? '');
    $first_name = trim($userinfo['first_name'] ?? '');
    $last_name = trim($userinfo['last_name'] ?? '');
    $profile_img = $userinfo['picture']['data']['url'] ?? null;
}

if (empty($provider_uid) || empty($user_email)) {
    $_SESSION['toast_message'] = "We couldn’t retrieve a verified email from " . ucfirst($provider) . ". Please try another sign-in method.";
    $_SESSION['toast_type'] = "error";
    header("Location: login");
    exit;
}

// 3. User Matching and Registration
try {
    // A. Check by provider and provider UID
    $stmt = $pdo->prepare("SELECT * FROM users WHERE oauth_provider = ? AND oauth_uid = ? LIMIT 1");
    $stmt->execute([$provider, $provider_uid]);
    $user = $stmt->fetch();

    // B. Check by email if not found by provider UID
    if (!$user) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$user_email]);
        $user = $stmt->fetch();

        if ($user) {
            // Link this existing account with the social provider
            $update_stmt = $pdo->prepare("UPDATE users SET oauth_provider = ?, oauth_uid = ? WHERE id = ?");
            $update_stmt->execute([$provider, $provider_uid, $user['id']]);
            $user['oauth_provider'] = $provider;
            $user['oauth_uid'] = $provider_uid;
        }
    }

    // C. If user does NOT exist, handle registration
    if (!$user) {
        if ($oauth_action !== 'signup' || empty($sp['enabled_signup'])) {
            $_SESSION['toast_message'] = "Account not found. Registration with " . ucfirst($provider) . " is currently disabled. Please sign up with an email and password.";
            $_SESSION['toast_type'] = "error";
            header("Location: login");
            exit;
        }

        // Generate user ID and random placeholder password
        $user_id = generate_user_id($pdo);
        $random_password = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        
        if (empty($first_name) && !empty($user_name)) {
            $parts = explode(' ', $user_name, 2);
            $first_name = $parts[0];
            $last_name = $parts[1] ?? '';
        }

        $insert_stmt = $pdo->prepare("INSERT INTO users (id, name, email, password, role, oauth_provider, oauth_uid, first_name, last_name, profile_image, status) VALUES (?, ?, ?, ?, 'user', ?, ?, ?, ?, ?, 'active')");
        $insert_stmt->execute([$user_id, $user_name, $user_email, $random_password, $provider, $provider_uid, $first_name, $last_name, $profile_img]);

        // Retrieve created user
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();

        log_activity('auth', 'User Registered Via Social OAuth', "Provider: $provider\nEmail: $user_email\nID: $user_id");
    }

    // Check if account is active or locked
    if (($user['status'] ?? 'active') === 'inactive') {
        // Activate if verified by Google/OAuth
        $pdo->prepare("UPDATE users SET status = 'active', activation_token = NULL WHERE id = ?")->execute([$user['id']]);
        $user['status'] = 'active';
    }

    // Honor the account's configured MFA for social sign-ins too.
    if (!empty($user['two_factor_method'])) {
        $redirect = ($user['role'] === 'admin') ? '../admin/dashboard' : '../index';
        if ($user['two_factor_method'] === 'email') {
            $otp = (string)random_int(100000, 999999);
            $sender = trim((string)($_ENV['SMTP_USER_NO_REPLY'] ?? ''));
            if ($sender === '' || !filter_var($sender, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('SMTP_USER_NO_REPLY is missing or invalid.');
            }
            $body = '<p>Your 6-digit sign-in code is <strong>' . h($otp) . '</strong>. It expires in 5 minutes.</p>';
            if (!send_smtp_email($user['email'], 'Dameosai Two-Step Verification Code', $body, $sender, 'Dameosai Security')) {
                throw new RuntimeException('Email verification code delivery did not complete.');
            }
            $_SESSION['mfa_otp'] = $otp;
            $_SESSION['mfa_otp_exp'] = time() + 300;
        }
        $_SESSION['mfa_user_id'] = $user['id'];
        $_SESSION['mfa_method'] = $user['two_factor_method'];
        $_SESSION['mfa_exp_duration'] = strtolower(trim($user['role'] ?? 'user')) === 'admin' ? 1800 : 86400;
        $_SESSION['mfa_redirect_url'] = $redirect;
        unset($_SESSION['oauth_state'], $_SESSION['oauth_provider'], $_SESSION['oauth_action']);
        header('Location: login?mfa=1', true, 303);
        exit;
    }

    // Clear temporary OAuth session keys
    unset($_SESSION['oauth_state'], $_SESSION['oauth_provider'], $_SESSION['oauth_action']);

    // Log user in
    $_SESSION['toast_message'] = "Welcome back, " . ($user['name'] ?? 'there') . "!";
    $_SESSION['toast_type'] = "success";
    log_activity('auth', 'User Logged In Via Social OAuth', "Provider: $provider\nEmail: $user_email");

    $redirect = ($user['role'] === 'admin') ? '../admin/dashboard' : '../index';
    login_user_session($user, 86400, $redirect);

} catch (Throwable $e) {
    $_SESSION['toast_message'] = "We couldn’t complete social sign-in right now. Please try again.";
    error_log('Social sign-in processing failed: ' . $e->getMessage());
    $_SESSION['toast_type'] = "error";
    header("Location: login");
    exit;
}
