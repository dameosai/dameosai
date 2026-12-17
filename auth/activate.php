<?php
/**
 * Dameosai - Account Activation Page
 */
require_once dirname(__DIR__) . '/db/config.php';
require_once dirname(__DIR__) . '/assets/helper/notice.php';
require_once dirname(__DIR__) . '/assets/helper/auth_log.php';

$token = trim($_GET['token'] ?? '');

// Redirect if no token provided
if (empty($token)) {
    log_auth_event('Account Activation Rejected', ['Reason' => 'Missing activation token']);
    header("Location: ../index");
    exit;
}

// Find user with matching activation token
$activation_lookup_failed = false;
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE activation_token = ? LIMIT 1");
    $stmt->execute([$token]);
    $user_row = $stmt->fetch();
} catch (PDOException $e) {
    $user_row = false;
    $activation_lookup_failed = true;
    log_auth_event('Account Activation Lookup Failed', ['Stage' => 'token lookup'], $e);
}

// If token is invalid or expired
if (!$user_row) {
    if (!$activation_lookup_failed) {
        log_auth_event('Account Activation Rejected', ['Reason' => 'Invalid, expired, or already consumed activation token']);
    }
    $_SESSION['toast_message'] = "Invalid or expired account activation link.";
    $_SESSION['toast_type'] = "error";
    header("Location: login");
    exit;
}

// Check if user is already active
if ($user_row['status'] === 'active') {
    log_auth_event('Account Activation Already Complete', [
        'User ID' => (string)$user_row['id'],
        'Email' => (string)$user_row['email'],
    ]);
    $_SESSION['toast_message'] = "Your account is already active. Please sign in.";
    $_SESSION['toast_type'] = "success";
    header("Location: login");
    exit;
}

// Redirect to login if user is not currently logged in as the matching account
if (!$current_user || (int)$current_user['id'] !== (int)$user_row['id']) {
    log_auth_event('Account Activation Access Denied', [
        'Target User ID' => (string)$user_row['id'],
        'Authenticated User ID' => (string)($current_user['id'] ?? 'anonymous'),
        'Reason' => 'Authenticated user does not match activation account',
    ]);
    // Redirect to login page and preserve the activation target path
    $redirect_target = "activate?token=" . urlencode($token);
    header("Location: login?redirect=" . urlencode($redirect_target));
    exit;
}

$error_message = '';
$flash_notice = consume_auth_notice();

// Handle activation confirmation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_activation'])) {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
        log_auth_event('Account Activation Failed', [
            'User ID' => (string)$user_row['id'],
            'Stage' => 'CSRF validation',
            'Reason' => 'Invalid CSRF token',
        ]);
    } else {
        try {
            // Activate account and wipe the single-use token
            $act_stmt = $pdo->prepare("UPDATE users SET status = 'active', activation_token = NULL WHERE id = ?");
            $act_stmt->execute([$user_row['id']]);
            
            log_auth_event('User Account Activated', [
                'User ID' => (string)$user_row['id'],
                'Email' => (string)$user_row['email'],
                'Role' => (string)$user_row['role'],
            ]);
            
            // Set success toast and redirect based on role
            $_SESSION['toast_message'] = "Congratulations! Your account has been verified and activated successfully.";
            $_SESSION['toast_type'] = "success";
            
            if ($user_row['role'] === 'admin') {
                header("Location: ../admin/dashboard");
            } else {
                header("Location: ../index");
            }
            exit;
        } catch (PDOException $e) {
            log_auth_event('Account Activation Failed', [
                'User ID' => (string)$user_row['id'],
                'Stage' => 'database update',
            ], $e);
            $error_message = "Failed to activate your account. Please try again later.";
        }
    }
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
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activate Account - Dameosai</title>
    <link rel="icon" type="image/png" href="../<?php echo h($favicon_path); ?>" />
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Outfit:wght@500;600;700&display=swap" rel="stylesheet" />

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
      tailwind.config = {
        darkMode: ['class', '[data-theme="dark"]'],
        theme: {
          extend: {
            fontFamily: {
              sans: ['Inter', 'sans-serif'],
              display: ['Outfit', 'sans-serif'],
            }
          }
        }
      }
    </script>
    <link rel="stylesheet" href="../assets/css/style.css" />
    <script src="https://code.iconify.design/3/3.1.0/iconify.min.js"></script>
    <link href="https://fonts.cdnfonts.com/css/sreda" rel="stylesheet" />
    <style>html,body{font-family:'Sreda','Roboto Slab','Inter',sans-serif;}</style>
    <link rel="preload" href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" rel="stylesheet"></noscript>
    <script defer src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
    <noscript><style>.site-loading-skeleton{display:none!important}[data-aos]{opacity:1!important;transform:none!important}</style></noscript>
</head>
<body class="bg-[#f5f7fb] text-[#0a0a0a] font-sans min-h-screen flex items-center justify-center p-4">
    <div class="site-loading-skeleton" aria-hidden="true"><span></span><span></span><span></span><span></span></div>

    <!-- Activation Container Card -->
    <div data-aos="fade-up" class="auth-shell flex flex-col lg:flex-row items-stretch w-full max-w-6xl mx-auto">
    <aside class="auth-showcase hidden lg:flex flex-col justify-between w-full max-w-xl min-h-[560px] p-12 text-white relative overflow-hidden">
        <a href="../" class="relative z-10 font-semibold tracking-[.24em] text-sm">DAMEOSAI</a>
        <div class="relative z-10 max-w-md">
            <span class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-4 py-2 text-xs text-white/80"><span class="w-2 h-2 rounded-full bg-cyan-300"></span> One last step</span>
            <h2 class="mt-7 text-5xl leading-[1.05] font-semibold tracking-tight">Verify your<br><span class="text-cyan-200">new account.</span></h2>
            <p class="mt-6 text-base leading-7 text-white/70">Confirm your email to secure your account and get started.</p>
        </div>
        <div class="relative z-10 text-xs text-white/50">© <?php echo date('Y'); ?> Dameosai. All rights reserved.</div>
    </aside>
    <div class="auth-card max-w-xl w-full mx-auto bg-white rounded-xl overflow-hidden shadow-2xl border border-gray-200 animate-fade-in">
        
        <!-- Header status alert -->
        <?php if (!empty($error_message)): ?>
            <div class="px-5 pt-5">
                <?php render_auth_notice($error_message, 'error'); ?>
            </div>
        <?php endif; ?>
        <?php if ($flash_notice['message'] !== ''): ?><div class="px-5 pt-5"><?php render_auth_notice($flash_notice['message'], $flash_notice['type']); ?></div><?php endif; ?>

        <div class="max-w-md mx-auto pt-12 pb-14 px-5 text-center">
            <div class="inline-flex items-center justify-center w-12 h-12 mb-5 rounded-full">
                <svg
                  viewBox="0 0 48 48"
                  height="100"
                  width="100"
                  y="0px"
                  x="0px"
                  xmlns="http://www.w3.org/2000/svg"
                >
                  <linearGradient
                    gradientUnits="userSpaceOnUse"
                    y2="37.081"
                    y1="10.918"
                    x2="10.918"
                    x1="37.081"
                    id="SVGID_1__8tZkVc2cOjdg_gr1"
                  >
                    <stop stop-color="#60fea4" offset="0"></stop>
                    <stop stop-color="#6afeaa" offset=".033"></stop>
                    <stop stop-color="#97fec4" offset=".197"></stop>
                    <stop stop-color="#bdffd9" offset=".362"></stop>
                    <stop stop-color="#daffea" offset=".525"></stop>
                    <stop stop-color="#eefff5" offset=".687"></stop>
                    <stop stop-color="#fbfffd" offset=".846"></stop>
                    <stop stop-color="#fff" offset="1"></stop>
                  </linearGradient>
                  <circle
                    fill="url(#SVGID_1__8tZkVc2cOjdg_gr1)"
                    r="18.5"
                    cy="24"
                    cx="24"
                  ></circle>
                  <path
                    d="M35.401,38.773C32.248,41.21,28.293,42.66,24,42.66C13.695,42.66,5.34,34.305,5.34,24	c0-2.648,0.551-5.167,1.546-7.448"
                    stroke-width="3"
                    stroke-miterlimit="10"
                    stroke-linejoin="round"
                    stroke-linecap="round"
                    stroke="#10e36c"
                    fill="none"
                  ></path>
                  <path
                    d="M12.077,9.646C15.31,6.957,19.466,5.34,24,5.34c10.305,0,18.66,8.354,18.66,18.66	c0,2.309-0.419,4.52-1.186,6.561"
                    stroke-width="3"
                    stroke-miterlimit="10"
                    stroke-linejoin="round"
                    stroke-linecap="round"
                    stroke="#10e36c"
                    fill="none"
                  ></path>
                  <polyline
                    points="16.5,23.5 21.5,28.5 32,18"
                    stroke-width="3"
                    stroke-miterlimit="10"
                    stroke-linejoin="round"
                    stroke-linecap="round"
                    stroke="#10e36c"
                    fill="none"
                  ></polyline>
                </svg>
            </div>
            <h4 class="text-xl text-gray-100 font-semibold mb-5 font-display">
                Your account is activated!
            </h4>
            <p class="text-gray-300 font-medium text-sm leading-relaxed">
                Account has been verified Successfully.
            </p>
        </div>

        <form method="POST" action="" class="pt-5 pb-6 px-6 text-right bg-gray-800 -mb-2 flex justify-end gap-3.5">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="confirm_activation" value="1">
            
            <a
              href="../index"
              class="inline-block w-full sm:w-auto py-2.5 px-5 text-center font-semibold text-xs leading-6 text-gray-200 bg-gray-700 hover:bg-gray-600 rounded-lg transition duration-200 cursor-pointer"
              >Cancel</a
            >
            <button
              type="submit"
              class="inline-block w-full sm:w-auto py-2.5 px-5 text-center font-semibold text-xs leading-6 text-blue-50 bg-green-500 hover:bg-green-600 rounded-lg transition duration-200 cursor-pointer"
              >Confirm</button
            >
        </form>
    </div>
    </div>


<script>
(function(){function initAuthMotion(){var reduced=window.matchMedia('(prefers-reduced-motion: reduce)').matches;if(window.AOS&&!reduced)window.AOS.init({duration:400,once:true,offset:20,easing:'ease-out-cubic'});if(reduced)document.querySelectorAll('[data-aos]').forEach(function(el){el.removeAttribute('data-aos')});var skeleton=document.querySelector('.site-loading-skeleton');if(skeleton){requestAnimationFrame(function(){skeleton.classList.add('site-loading-skeleton-hidden');setTimeout(function(){skeleton.remove()},180)})}setTimeout(function(){if(!window.AOS)document.querySelectorAll('[data-aos]').forEach(function(el){el.removeAttribute('data-aos')})},1200)}if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initAuthMotion,{once:true});else initAuthMotion()})();
</script>
</body>
</html>
