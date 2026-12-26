<?php
/**
 * Dameosai - Secure Account Signup
 */
require_once dirname(__DIR__) . '/db/config.php';
require_once dirname(__DIR__) . '/assets/helper/notice.php';
require_once dirname(__DIR__) . '/assets/helper/auth_log.php';

// Redirect if already logged in
if ($current_user) {
    $user_role = strtolower(trim($current_user['role'] ?? 'user'));
    if ($user_role === 'admin') {
        header("Location: ../admin/dashboard");
    } else {
        header("Location: ../index");
    }
    exit;
}

$error_message = '';
$success_message = '';
$flash_notice = consume_auth_notice();
$registration_failure_logged = false;

// Handle signup form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh and try again.";
        log_auth_event('User Registration Failed', ['Stage' => 'CSRF validation', 'Reason' => 'Invalid CSRF token']);
        $registration_failure_logged = true;
    } elseif (!verify_recaptcha('signup')) {
        $error_message = "reCAPTCHA verification failed. Please verify you are not a robot.";
        log_auth_event('User Registration Failed', [
            'Stage' => 'reCAPTCHA validation',
            'Reason' => 'Verification failed',
            'Email' => (string)($_POST['email'] ?? ''),
            'Username' => (string)($_POST['name'] ?? ''),
        ]);
        $registration_failure_logged = true;
    } else {
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $is_company = isset($_POST['is_company']) ? 1 : 0;
        $company_name = $is_company ? trim($_POST['company_name'] ?? '') : null;
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $first_name_length = function_exists('mb_strlen') ? mb_strlen($first_name, 'UTF-8') : strlen($first_name);
        $last_name_length = function_exists('mb_strlen') ? mb_strlen($last_name, 'UTF-8') : strlen($last_name);
        
        // Server-side validation
        if (empty($first_name) || empty($last_name) || empty($name) || empty($email) || empty($password) || empty($confirm_password)) {
            $error_message = "All fields are required.";
        } elseif ($first_name_length > 80 || $last_name_length > 80) {
            $error_message = "First and last names must be no longer than 80 characters.";
        } elseif (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,29}$/', $name)) {
            $error_message = "Username must be 3-30 characters and use letters, numbers, dots, underscores, or hyphens.";
        } elseif ($is_company && empty($company_name)) {
            $error_message = "Company name is required if registering on behalf of a company.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = "Please enter a valid email address.";
        } elseif (strlen($password) < 8) {
            $error_message = "Password must be at least 8 characters long.";
        } elseif (strlen($password) > 72) {
            $error_message = "Password must be no longer than 72 bytes.";
        } elseif ($password !== $confirm_password) {
            $error_message = "Passwords do not match.";
        } else {
            // Check if email already exists
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $error_message = "An account with this email address already exists.";
                log_auth_event('User Registration Failed', [
                    'Stage' => 'duplicate check',
                    'Reason' => 'Email already exists',
                    'Email' => $email,
                    'Username' => $name,
                ]);
                $registration_failure_logged = true;
            } else {
                // Check if name/username is taken
                $stmt = $pdo->prepare("SELECT id FROM users WHERE name = ?");
                $stmt->execute([$name]);
                if ($stmt->fetch()) {
                    $error_message = "This username is already taken. Please choose another one.";
                    log_auth_event('User Registration Failed', [
                        'Stage' => 'duplicate check',
                        'Reason' => 'Username already exists',
                        'Email' => $email,
                        'Username' => $name,
                    ]);
                    $registration_failure_logged = true;
                } else {
                    // Securely hash password using bcrypt
                    $hashed_password = hash_password_secure($password);
                    $activation_token = bin2hex(random_bytes(32));
                    
                    // Insert into DB
                    $account_created = false;
                    try {
                        $user_id = generate_user_id($pdo);
                        $stmt = $pdo->prepare("INSERT INTO users (id, name, email, password, role, first_name, last_name, company_name, status, activation_token) VALUES (?, ?, ?, ?, 'user', ?, ?, ?, 'inactive', ?)");
                        $stmt->execute([$user_id, $name, $email, $hashed_password, $first_name, $last_name, $company_name, $activation_token]);
                        $account_created = true;
                        
                        // Send activation email
                        $site_url = rtrim((string)($_ENV['SITE_URL'] ?? 'https://dameosai.com/'), '/') . '/';
                        $activation_link = $site_url . "auth/activate?token=" . $activation_token;
                        
                        $subject = "Activate Your Dameosai Account";
                        $message_body = '
                        <div style="font-family: \'Outfit\', Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 30px; border: 1px solid #e0e0e0; border-radius: 18px; background-color: #ffffff;">
                            <div style="text-align: center; margin-bottom: 25px;">
                                ' . auth_email_logo_html() . '
                                <p style="color: #7a7a7a; font-size: 12px; margin: 5px 0 0 0; text-transform: uppercase; letter-spacing: 1px;">Account Verification</p>
                            </div>
                            <hr style="border: 0; border-top: 1px solid #eeeeee;">
                            <div style="margin: 25px 0;">
                                <p style="font-size: 16px; color: #1d1d1f; font-weight: 600;">Welcome ' . h($name) . ',</p>
                                <p style="font-size: 14px; color: #333333; line-height: 1.6;">
                                    Thank you for registering at Dameosai. To complete your registration, click below. This secure activation link expires 24 hours after signup:
                                </p>
                                <div style="margin: 30px 0; text-align: center;">
                                    <a href="' . $activation_link . '" style="background-color: #10e36c; color: #ffffff; padding: 12px 28px; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 14px; display: inline-block;">Activate Account</a>
                                </div>
                                <p style="font-size: 12px; color: #7a7a7a; line-height: 1.6;">
                                    If the button above does not work, copy and paste this URL into your browser:<br>
                                    <a href="' . $activation_link . '" style="color: #0066cc;">' . $activation_link . '</a>
                                </p>
                            </div>
                            <hr style="border: 0; border-top: 1px solid #eeeeee;">
                            <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                                <p>Thank you for choosing Dameosai!</p>
                                <p style="font-size: 10px; margin-top: 5px;">This is an automated email from an unmonitored mailbox. Please do not reply directly.</p>
                            </div>
                        </div>';
                        
                        $debug = '';
                        $activation_email_sent = send_smtp_email($email, $subject, $message_body, 'no-reply@dameosai.com', 'Dameosai Outbox', $debug);
                        if (!$activation_email_sent) {
                            throw new RuntimeException($debug !== '' ? $debug : 'SMTP configuration is incomplete for account activation.');
                        }
                        log_auth_event('Account Activation Email Sent', [
                            'User ID' => (string)$user_id,
                            'Recipient' => $email,
                            'Sender' => 'no-reply@dameosai.com',
                        ]);
                        
                        // Store toast message and redirect
                        $_SESSION['toast_message'] = "Registration successful. An activation link has been sent to " . $email . ". Please check your inbox.";
                        $_SESSION['toast_type'] = "success";
                        
                        log_auth_event('User Registration Succeeded', [
                            'User ID' => (string)$user_id,
                            'Email' => $email,
                            'Username' => $name,
                            'Account Status' => 'inactive_pending_activation',
                        ]);
                        
                        header("Location: login");
                        exit;
                    } catch (PDOException $e) {
                        log_auth_event('User Registration Failed', [
                            'Stage' => $account_created ? 'post-registration database operation' : 'account database insert',
                            'Email' => $email,
                            'Username' => $name,
                        ], $e);
                        $registration_failure_logged = true;
                        $error_message = "An error occurred during registration. Please try again later.";
                    } catch (Throwable $e) {
                        error_log('Signup activation email failed: ' . $e->getMessage());
                        log_auth_event($account_created ? 'Account Activation Email Delivery Failed' : 'User Registration Failed', [
                            'Stage' => $account_created ? 'activation email delivery' : 'registration processing',
                            'User ID' => (string)($user_id ?? ''),
                            'Recipient' => (string)($email ?? ''),
                            'Sender' => 'no-reply@dameosai.com',
                        ], $e);
                        $registration_failure_logged = true;
                        $error_message = "Your account was created, but we could not send the activation email. Please contact support to activate it.";
                    }
                }
            }
        }
    }
    if ($error_message !== '' && !$registration_failure_logged) {
        log_auth_event('User Registration Failed', [
            'Stage' => 'input validation or initial lookup',
            'Reason' => $error_message,
            'Email' => (string)($_POST['email'] ?? ''),
            'Username' => (string)($_POST['name'] ?? ''),
        ]);
    }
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
    <meta name="description" content="Dameosai - Create Account to Code Marketplace">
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
    <?php if (is_recaptcha_enabled('signup')): ?>
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <?php endif; ?>
    <title>Create Account - Dameosai</title>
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
                    <h2 class="text-4xl xl:text-5xl font-extrabold tracking-tight uppercase leading-tight">Join <?php echo h($site_name); ?>.</h2>
                    <p class="text-sm xl:text-base text-white/75 leading-relaxed">Create your free account and start building with modern tools.</p>
                </div>

                <div class="space-y-5 pt-2">
                    <div class="flex items-start gap-4">
                        <span class="w-11 h-11 rounded-xl bg-white/90 text-[#052c44] flex items-center justify-center shrink-0 shadow-sm">
                            <span class="iconify text-xl" data-icon="solar:rocket-bold"></span>
                        </span>
                        <div>
                            <h3 class="text-sm font-bold text-white">Launch faster</h3>
                            <p class="text-xs text-white/70 mt-0.5 leading-relaxed">Ready-to-use digital products, templates, and licenses.</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-4">
                        <span class="w-11 h-11 rounded-xl bg-white/90 text-[#052c44] flex items-center justify-center shrink-0 shadow-sm">
                            <span class="iconify text-xl" data-icon="solar:lock-keyhole-bold"></span>
                        </span>
                        <div>
                            <h3 class="text-sm font-bold text-white">Secure by default</h3>
                            <p class="text-xs text-white/70 mt-0.5 leading-relaxed">Argon2id passwords, multi-factor security, and safe checkout.</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-4">
                        <span class="w-11 h-11 rounded-xl bg-white/90 text-[#052c44] flex items-center justify-center shrink-0 shadow-sm">
                            <span class="iconify text-xl" data-icon="solar:users-group-rounded-bold"></span>
                        </span>
                        <div>
                            <h3 class="text-sm font-bold text-white">Dedicated support</h3>
                            <p class="text-xs text-white/70 mt-0.5 leading-relaxed">Track orders, tickets, and updates directly from your dashboard.</p>
                        </div>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Right Form Panel -->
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

                <div class="text-center mb-6">
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0a0a0a] tracking-tight leading-tight">Create your<br><?php echo h($site_name); ?> account</h1>
                </div>

            <!-- Progress Bar / Step Indicators -->
            <div class="flex items-center justify-between mb-7 px-2 select-none">
                <div class="flex flex-col items-center space-y-1.5 flex-1 relative" id="indicator-step-1">
                    <span class="w-6 h-6 rounded-full bg-[#062a3e] text-white flex items-center justify-center text-xs font-semibold shadow-sm transition-all duration-300">1</span>
                    <span class="text-[9px] font-semibold uppercase tracking-widest text-[#062a3e] transition-all duration-300">Name</span>
                </div>
                <div class="h-0.5 bg-slate-200 flex-1 -mt-5 transition-all duration-300" id="line-step-1"></div>
                <div class="flex flex-col items-center space-y-1.5 flex-1 relative" id="indicator-step-2">
                    <span class="w-6 h-6 rounded-full bg-[#f3f4f6] text-slate-400 border border-slate-200 flex items-center justify-center text-xs font-semibold transition-all duration-300">2</span>
                    <span class="text-[9px] font-semibold uppercase tracking-widest text-slate-400 transition-all duration-300">Account</span>
                </div>
                <div class="h-0.5 bg-slate-200 flex-1 -mt-5 transition-all duration-300" id="line-step-2"></div>
                <div class="flex flex-col items-center space-y-1.5 flex-1 relative" id="indicator-step-3">
                    <span class="w-6 h-6 rounded-full bg-[#f3f4f6] text-slate-400 border border-slate-200 flex items-center justify-center text-xs font-semibold transition-all duration-300">3</span>
                    <span class="text-[9px] font-semibold uppercase tracking-widest text-slate-400 transition-all duration-300">Security</span>
                </div>
            </div>

            <?php if (!empty($error_message)): render_auth_notice($error_message, 'error'); endif; ?>
            <?php if ($flash_notice['message'] !== ''): render_auth_notice($flash_notice['message'], $flash_notice['type']); endif; ?>

            <!-- Registration Form -->
            <form id="signup-form" method="POST" action="signup" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">

                <!-- STEP 1: Personal Name -->
                <div id="step-1" class="signup-step space-y-4 transition-all duration-300">
                    <div class="space-y-1.5">
                        <label for="signup-firstname" class="block text-xs font-semibold text-slate-800">First name</label>
                        <input id="signup-firstname" name="first_name" type="text" class="w-full px-4 py-3 rounded-xl border border-transparent bg-[#f3f4f6] text-sm outline-none text-[#0a0a0a] focus:border-[#0066ff] focus:bg-white transition-colors placeholder:text-slate-400" placeholder="Enter first name"
                               autocomplete="given-name" value="<?php echo isset($_POST['first_name']) ? h($_POST['first_name']) : ''; ?>">
                    </div>
                    <div class="space-y-1.5">
                        <label for="signup-lastname" class="block text-xs font-semibold text-slate-800">Last name</label>
                        <input id="signup-lastname" name="last_name" type="text" class="w-full px-4 py-3 rounded-xl border border-transparent bg-[#f3f4f6] text-sm outline-none text-[#0a0a0a] focus:border-[#0066ff] focus:bg-white transition-colors placeholder:text-slate-400" placeholder="Enter last name"
                               autocomplete="family-name" value="<?php echo isset($_POST['last_name']) ? h($_POST['last_name']) : ''; ?>">
                    </div>
                    <button type="button" onclick="goToStep(2)" class="w-full bg-[#062a3e] hover:bg-[#0066ff] text-white font-semibold py-3.5 rounded-full text-sm transition-colors mt-2 inline-flex items-center justify-center gap-1.5 cursor-pointer">
                        <span>Next step</span>
                        <span class="iconify text-base" data-icon="solar:arrow-right-up-linear"></span>
                    </button>
                </div>

                <!-- STEP 2: Account Details & Optional Company info -->
                <div id="step-2" class="signup-step space-y-4 hidden transition-all duration-300">
                    <div class="space-y-1.5">
                        <label for="signup-name" class="block text-xs font-semibold text-slate-800">Username</label>
                        <input id="signup-name" name="name" type="text" class="w-full px-4 py-3 rounded-xl border border-transparent bg-[#f3f4f6] text-sm outline-none text-[#0a0a0a] focus:border-[#0066ff] focus:bg-white transition-colors placeholder:text-slate-400" placeholder="Choose username"
                               autocomplete="username" value="<?php echo isset($_POST['name']) ? h($_POST['name']) : ''; ?>">
                    </div>
                    <div class="space-y-1.5">
                        <label for="signup-email" class="block text-xs font-semibold text-slate-800">Email address</label>
                        <input id="signup-email" name="email" type="email" class="w-full px-4 py-3 rounded-xl border border-transparent bg-[#f3f4f6] text-sm outline-none text-[#0a0a0a] focus:border-[#0066ff] focus:bg-white transition-colors placeholder:text-slate-400" placeholder="you@example.com"
                               autocomplete="email" value="<?php echo isset($_POST['email']) ? h($_POST['email']) : ''; ?>">
                    </div>

                    <div class="flex items-center gap-2.5 py-1">
                        <input type="checkbox" id="is_company" name="is_company" value="1" class="w-4 h-4 rounded accent-[#062a3e] cursor-pointer" <?php echo isset($_POST['is_company']) ? 'checked' : ''; ?>>
                        <label for="is_company" class="text-xs text-slate-600 cursor-pointer select-none font-medium">I am registering on behalf of a company</label>
                    </div>

                    <div id="company-name-container" class="<?php echo isset($_POST['is_company']) ? '' : 'hidden'; ?> space-y-1.5 transition-all duration-300">
                        <label for="signup-company" class="block text-xs font-semibold text-slate-800">Company name</label>
                        <input id="signup-company" name="company_name" type="text" class="w-full px-4 py-3 rounded-xl border border-transparent bg-[#f3f4f6] text-sm outline-none text-[#0a0a0a] focus:border-[#0066ff] focus:bg-white transition-colors placeholder:text-slate-400" placeholder="Enter company name"
                               autocomplete="organization" value="<?php echo isset($_POST['company_name']) ? h($_POST['company_name']) : ''; ?>">
                    </div>

                    <div class="flex gap-2.5 pt-2">
                        <button type="button" onclick="goToStep(1)" class="w-1/3 border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold py-3.5 rounded-full text-sm transition-colors cursor-pointer">Back</button>
                        <button type="button" onclick="goToStep(3)" class="w-2/3 bg-[#062a3e] hover:bg-[#0066ff] text-white font-semibold py-3.5 rounded-full text-sm transition-colors inline-flex items-center justify-center gap-1.5 cursor-pointer">
                            <span>Next step</span>
                            <span class="iconify text-base" data-icon="solar:arrow-right-up-linear"></span>
                        </button>
                    </div>
                </div>

                <!-- STEP 3: Security & Verification -->
                <div id="step-3" class="signup-step space-y-4 hidden transition-all duration-300">
                    <div class="space-y-1.5 relative">
                        <label for="signup-password" class="block text-xs font-semibold text-slate-800">Password</label>
                        <input id="signup-password" name="password" type="password" class="w-full px-4 py-3 rounded-xl border border-transparent bg-[#f3f4f6] text-sm outline-none text-[#0a0a0a] focus:border-[#0066ff] focus:bg-white transition-colors placeholder:text-slate-400" placeholder="Create a password"
                               autocomplete="new-password">
                        <span class="password-toggle" title="Show/Hide Password">
                            <iconify-icon icon="mdi:eye-outline" class="text-lg"></iconify-icon>
                        </span>
                    </div>
                    <div class="space-y-1.5 relative">
                        <label for="signup-confirm" class="block text-xs font-semibold text-slate-800">Confirm password</label>
                        <input id="signup-confirm" name="confirm_password" type="password" class="w-full px-4 py-3 rounded-xl border border-transparent bg-[#f3f4f6] text-sm outline-none text-[#0a0a0a] focus:border-[#0066ff] focus:bg-white transition-colors placeholder:text-slate-400" placeholder="Confirm password"
                               autocomplete="new-password">
                        <span class="password-toggle" title="Show/Hide Password">
                            <iconify-icon icon="mdi:eye-outline" class="text-lg"></iconify-icon>
                        </span>
                    </div>

                    <?php if (is_recaptcha_enabled('signup')): ?>
                    <div class="py-1 flex justify-center">
                        <div id="signup-recaptcha-box" class="recaptcha-holder" data-sitekey="<?php echo h(get_recaptcha_site_key()); ?>"></div>
                    </div>
                    <?php endif; ?>

                    <div class="flex gap-2.5 pt-2">
                        <button type="button" onclick="goToStep(2)" class="w-1/3 border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-semibold py-3.5 rounded-full text-sm transition-colors cursor-pointer">Back</button>
                        <button type="submit" class="w-2/3 bg-[#062a3e] hover:bg-[#0066ff] text-white font-semibold py-3.5 rounded-full text-sm transition-colors inline-flex items-center justify-center gap-1.5 cursor-pointer">
                            <span>Create account</span>
                            <span class="iconify text-base" data-icon="solar:arrow-right-up-linear"></span>
                        </button>
                    </div>
                </div>
            </form>

            <?php
            $social_providers = get_social_providers();
            $enabled_social_signups = array_filter($social_providers, function($sp) {
                return !empty($sp['enabled_signup']) && !empty($sp['client_id']);
            });
            if (!empty($enabled_social_signups)):
            ?>
                <div class="relative my-6">
                    <div class="absolute inset-0 flex items-center"><div class="w-full border-t border-slate-200"></div></div>
                    <div class="relative flex justify-center text-[11px] font-medium">
                        <span class="bg-white px-3 text-slate-400">Or register with</span>
                    </div>
                </div>

                <div class="grid grid-cols-<?php echo count($enabled_social_signups) > 1 ? '2' : '1'; ?> gap-2.5">
                    <?php foreach ($enabled_social_signups as $esp):
                        $p_name = $esp['provider'];
                        $icon = 'logos:' . ($p_name === 'google' ? 'google-icon' : ($p_name === 'github' ? 'github-icon' : 'facebook'));
                        $lbl = ucfirst($p_name);
                    ?>
                        <a href="social-login?provider=<?php echo $p_name; ?>&action=signup" class="flex items-center justify-center gap-2 py-2.5 px-4 rounded-full border border-slate-200 hover:bg-slate-50 text-slate-800 font-semibold text-xs transition-colors">
                            <span class="iconify text-base shrink-0" data-icon="<?php echo $icon; ?>"></span>
                            <span class="truncate"><?php echo $lbl; ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <p class="text-center mt-6 text-xs text-slate-500">
                Already have an account?
                <a href="login" class="text-[#0a0a0a] font-bold underline hover:text-[#0066ff]">Sign in here</a>
            </p>
            </div>
        </section>
    </main>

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
    <script src="../assets/js/auth.js?v=<?php echo (int)@filemtime(dirname(__DIR__) . '/assets/js/auth.js'); ?>"></script>

<script>
(function(){function initAuthMotion(){var reduced=window.matchMedia('(prefers-reduced-motion: reduce)').matches;if(window.AOS&&!reduced)window.AOS.init({duration:400,once:true,offset:20,easing:'ease-out-cubic'});if(reduced)document.querySelectorAll('[data-aos]').forEach(function(el){el.removeAttribute('data-aos')});var skeleton=document.querySelector('.site-loading-skeleton');if(skeleton){requestAnimationFrame(function(){skeleton.classList.add('site-loading-skeleton-hidden');setTimeout(function(){skeleton.remove()},180)})}setTimeout(function(){if(!window.AOS)document.querySelectorAll('[data-aos]').forEach(function(el){el.removeAttribute('data-aos')})},1200)}if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initAuthMotion,{once:true});else initAuthMotion()})();
</script>
</body>
</html>
