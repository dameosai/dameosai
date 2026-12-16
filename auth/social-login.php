<?php
/**
 * Dameosai - Social Media OAuth 2.0 Login Dispatcher
 */
require_once dirname(__DIR__) . '/db/config.php';

$provider = strtolower(trim($_GET['provider'] ?? ''));
$action = strtolower(trim($_GET['action'] ?? 'login')); // 'login' or 'signup'

if (empty($provider) || !in_array($provider, ['google', 'github', 'facebook'])) {
    $_SESSION['toast_message'] = "Invalid authentication provider specified.";
    $_SESSION['toast_type'] = "error";
    header("Location: " . ($action === 'signup' ? 'signup' : 'login'));
    exit;
}

$sp = get_social_provider($provider);

if (!$sp || empty($sp['client_id']) || empty($sp['client_secret'])) {
    $_SESSION['toast_message'] = ucfirst($provider) . " sign-in isn’t available right now. Please contact the administrator.";
    $_SESSION['toast_type'] = "error";
    header("Location: " . ($action === 'signup' ? 'signup' : 'login'));
    exit;
}

if ($action === 'signup' && empty($sp['enabled_signup'])) {
    $_SESSION['toast_message'] = "Sign-up with " . ucfirst($provider) . " is currently unavailable. Please use another sign-up method.";
    $_SESSION['toast_type'] = "error";
    header("Location: signup");
    exit;
}

if ($action === 'login' && empty($sp['enabled_login'])) {
    $_SESSION['toast_message'] = "Sign-in with " . ucfirst($provider) . " is currently unavailable. Please use another sign-in method.";
    $_SESSION['toast_type'] = "error";
    header("Location: login");
    exit;
}

// Generate secure anti-CSRF state token
$state = bin2hex(random_bytes(24));
$_SESSION['oauth_state'] = $state;
$_SESSION['oauth_provider'] = $provider;
$_SESSION['oauth_action'] = $action;

// Compute redirect URI
$site_root = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
$redirect_uri = !empty($sp['redirect_url']) ? $sp['redirect_url'] : rtrim($site_root, '/') . '/auth/social-callback?provider=' . $provider;

$auth_url = '';

if ($provider === 'google') {
    $params = [
        'response_type' => 'code',
        'client_id'     => $sp['client_id'],
        'redirect_uri'  => $redirect_uri,
        'scope'         => 'openid email profile',
        'state'         => $state,
        'access_type'   => 'online',
        'prompt'        => 'select_account'
    ];
    $auth_url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
} elseif ($provider === 'github') {
    $params = [
        'client_id'    => $sp['client_id'],
        'redirect_uri' => $redirect_uri,
        'scope'        => 'user:email read:user',
        'state'        => $state
    ];
    $auth_url = 'https://github.com/login/oauth/authorize?' . http_build_query($params);
} elseif ($provider === 'facebook') {
    $params = [
        'client_id'    => $sp['client_id'],
        'redirect_uri' => $redirect_uri,
        'scope'        => 'email,public_profile',
        'state'        => $state
    ];
    $auth_url = 'https://www.facebook.com/v18.0/dialog/oauth?' . http_build_query($params);
}

if (!empty($auth_url)) {
    header("Location: " . $auth_url);
    exit;
}

$_SESSION['toast_message'] = "Unable to construct OAuth authorization endpoint.";
$_SESSION['toast_type'] = "error";
header("Location: " . ($action === 'signup' ? 'signup' : 'login'));
exit;
