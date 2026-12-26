<?php
/** Dameosai - Account Activation */
require_once dirname(__DIR__) . '/db/config.php';
require_once dirname(__DIR__) . '/assets/helper/auth_log.php';

$token = trim((string)($_GET['token'] ?? ''));
$state = 'invalid';
$user = null;

if ($token !== '' && strlen($token) === 64 && ctype_xdigit($token)) {
    try {
        $stmt = $pdo->prepare("SELECT id, name, email, role, status FROM users WHERE activation_token = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) LIMIT 1");
        $stmt->execute([$token]);
        $user = $stmt->fetch();

        if ($user && strtolower((string)$user['status']) === 'active') {
            $state = 'already_active';
            log_auth_event('Account Activation Link Reopened', ['User ID' => (string)$user['id'], 'Result' => 'already active']);
        } elseif ($user) {
            $activate = $pdo->prepare("UPDATE users SET status = 'active', activation_token = NULL WHERE id = ? AND activation_token = ? AND status <> 'active' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)");
            $activate->execute([$user['id'], $token]);
            if ($activate->rowCount() === 1) {
                $state = 'activated';
                log_auth_event('User Account Activated', ['User ID' => (string)$user['id'], 'Email' => (string)$user['email'], 'Role' => (string)$user['role']]);
            } else {
                $check = $pdo->prepare('SELECT status FROM users WHERE id = ? LIMIT 1');
                $check->execute([$user['id']]);
                $state = strtolower((string)$check->fetchColumn()) === 'active' ? 'already_active' : 'invalid';
            }
        } else {
            // Expired activation tokens are made unusable when they are next visited.
            $expire = $pdo->prepare("UPDATE users SET activation_token = NULL WHERE activation_token = ? AND created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
            $expire->execute([$token]);
            log_auth_event('Account Activation Rejected', ['Reason' => 'Invalid or expired activation token']);
        }
    } catch (Throwable $e) {
        $state = 'error';
        log_auth_event('Account Activation Failed', ['Stage' => 'token validation or activation'], $e);
    }
} else {
    log_auth_event('Account Activation Rejected', ['Reason' => $token === '' ? 'Missing activation token' : 'Malformed activation token']);
}

$page = [
    'activated' => ['title' => 'Your account is ready', 'message' => 'Your email has been verified and your Dameosai account is now active.', 'icon' => '✓', 'tone' => 'success'],
    'already_active' => ['title' => 'Already activated', 'message' => 'This account has already been activated. You can sign in whenever you are ready.', 'icon' => '✓', 'tone' => 'success'],
    'invalid' => ['title' => 'Link expired or invalid', 'message' => 'This activation link is invalid or has expired. Activation links are valid for 24 hours. Please request a new link by contacting support.', 'icon' => '!', 'tone' => 'error'],
    'error' => ['title' => 'We could not activate your account', 'message' => 'A temporary server issue prevented activation. Please try again shortly or contact support.', 'icon' => '!', 'tone' => 'error'],
][$state];
$is_success = $page['tone'] === 'success';
$favicon_path = (string)get_setting('favicon_path', '');
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo h($page['title']); ?> - Dameosai</title>
    <?php if ($favicon_path !== ''): ?><link rel="icon" href="../<?php echo h(ltrim($favicon_path, '/')); ?>"><?php endif; ?>
    <link href="https://fonts.cdnfonts.com/css/sreda" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        html,body{font-family:'Sreda',Arial,sans-serif}
        .activation-card{width:min(100%,540px);border:1px solid #e2e8f0;border-radius:24px;background:#fff;box-shadow:0 24px 70px rgba(15,35,75,.12)}
        .activation-mark{background:<?php echo $is_success ? '#eaf2ff' : '#fff1f2'; ?>;color:<?php echo $is_success ? '#0066ff' : '#be123c'; ?>}
    </style>
</head>
<body class="min-h-screen bg-[#f5f7fb] text-[#0a0a0a] flex items-center justify-center p-5">
    <main class="activation-card p-7 sm:p-10 text-center">
        <a href="../" class="inline-flex items-center justify-center mb-8" aria-label="Dameosai home"><?php echo auth_email_logo_html(); ?></a>
        <div class="activation-mark mx-auto mb-5 flex h-14 w-14 items-center justify-center rounded-full text-2xl font-bold" aria-hidden="true"><?php echo h($page['icon']); ?></div>
        <p class="mb-2 text-xs font-semibold uppercase tracking-[.16em] text-[#0066ff]">Account verification</p>
        <h1 class="font-display text-2xl sm:text-3xl font-bold tracking-tight text-[#0a0a0a]"><?php echo h($page['title']); ?></h1>
        <p class="mx-auto mt-4 max-w-md text-sm leading-6 text-slate-600"><?php echo h($page['message']); ?></p>
        <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
            <?php if ($is_success): ?>
                <a href="login" class="rounded-full bg-[#0066ff] px-6 py-3 text-sm font-semibold text-white transition hover:bg-[#0052cc]">Sign in</a>
            <?php else: ?>
                <a href="../contact" class="rounded-full bg-[#0066ff] px-6 py-3 text-sm font-semibold text-white transition hover:bg-[#0052cc]">Contact support</a>
            <?php endif; ?>
            <a href="../" class="rounded-full border border-slate-200 px-6 py-3 text-sm font-semibold text-slate-700 transition hover:border-[#0066ff] hover:text-[#0066ff]">Back to home</a>
        </div>
        <p class="mt-8 text-xs text-slate-400">© <?php echo date('Y'); ?> Dameosai</p>
    </main>
</body>
</html>
