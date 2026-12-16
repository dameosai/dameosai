<?php
/**
 * Dameosai - Recover Password Portal
 */
require_once dirname(__DIR__) . '/db/config.php';

$error_message = '';
$success_message = '';
$simulated_link = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    if (!verify_recaptcha('forgot')) {
        $error_message = "reCAPTCHA verification failed. Please verify you are not a robot.";
        log_activity('auth', 'Password Reset Failed', "Email: " . ($_POST['email'] ?? '') . "\nReason: reCAPTCHA verification failed");
    } else {
        $email = trim($_POST['email'] ?? '');
    
    if (empty($email)) {
        $error_message = "Please enter your email address.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = "Please enter a valid email address.";
    } else {
        // Check if email exists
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
            
            $success_message = "Instructions to reset your password have been generated.";
            $reset_link = ($_ENV['SITE_URL'] ?? 'https://dameosai.com/') . "auth/forgot-password?token=" . $token;
            // Generate a simulated link ONLY for local testing on XAMPP (not production)
            if (strpos($_ENV['SITE_URL'] ?? '', 'localhost') !== false) {
                $simulated_link = $reset_link;
            } else {
                // Send actual email in production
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
                    send_smtp_email($email, $subject, $message_body, 'no-reply@dameosai.com', 'Dameosai Security', $debug);
                    log_activity('email', 'Sent Password Reset Email', "To: $email");
                } catch (Exception $e) {
                    log_activity('system', 'Failed to Send Password Reset Email', "To: $email\nError: " . $e->getMessage());
                }
            }
            log_activity('auth', 'Password Reset Requested', "Email: $email");
        } else {
            // Secure response to prevent user enumeration
            $success_message = "If this email is registered, instructions to reset your password have been sent.";
            log_activity('auth', 'Password Reset Requested', "Email: $email (Not Registered)");
        }
    }
}
}

// Handle Password Reset Form (when token is in URL)
$token = $_GET['token'] ?? '';
$token_valid = false;
$email_to_reset = '';

if (!empty($token)) {
    // Check if token exists and is valid
    $now = date('Y-m-d H:i:s');
    $stmt = $pdo->prepare("SELECT email FROM password_resets WHERE token = ? AND expires_at > ?");
    $stmt->execute([$token, $now]);
    $reset = $stmt->fetch();
    
    if ($reset) {
        $token_valid = true;
        $email_to_reset = $reset['email'];
        
        // Handle actual reset password submission
        if (isset($_POST['reset_submit'])) {
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            
            if (strlen($new_password) < 6) {
                $error_message = "Password must be at least 6 characters long.";
            } elseif ($new_password !== $confirm_password) {
                $error_message = "Passwords do not match.";
            } else {
                // Update User password
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET password = ?, failed_attempts = 0, locked_until = NULL WHERE email = ?");
                $stmt->execute([$hashed_password, $email_to_reset]);
                
                // Clear reset token
                $stmt = $pdo->prepare("DELETE FROM password_resets WHERE email = ?");
                $stmt->execute([$email_to_reset]);
                
                log_activity('auth', 'Password Reset Completed', "User Email: $email_to_reset");
                
                $_SESSION['toast_message'] = "Your password has been reset successfully! You can now sign in.";
                $_SESSION['toast_type'] = "success";
                header("Location: login");
                exit;
            }
        }
    } else {
        $error_message = "This password reset token has expired or is invalid. Please request a new one.";
    }
}

// Fetch favicon from settings
$favicon_path = 'assets/logo/favicon.png';
try {
    $fav_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'favicon_path' LIMIT 1");
    $fav_stmt->execute();
    $favicon_path = $fav_stmt->fetchColumn() ?: 'assets/logo/favicon.png';
} catch (PDOException $e) {
    // Fail silently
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
</head>
<body class="bg-[#f5f5f7] dark:bg-[#1d1d1f] font-sans min-h-screen flex flex-col transition-colors duration-300">
    
    <div class="flex flex-col justify-center items-center min-h-screen px-4 sm:px-6 lg:px-8 py-8 sm:py-12">
        <!-- Forgot Password Card -->
        <div class="w-full max-w-md bg-white dark:bg-[#272729] rounded-[18px] border border-[#e0e0e0] dark:border-[#333333] shadow-apple-product p-8 relative animate-fade-in">
            
            <!-- Home Icon -->
            <a href="../" class="absolute top-6 right-6 text-[#7a7a7a] hover:text-[#0066cc] dark:hover:text-[#2997ff] text-xl transition-colors">
                <span class="iconify" data-icon="solar:home-bold"></span>
            </a>

            <!-- Logo -->
            <div class="text-center font-text">
                <a href="../" class="font-display font-semibold text-2xl tracking-apple-tight text-[#1d1d1f] dark:text-white inline-block">
                    <span>DAMEOSAI</span>
                </a>
                <h1 class="text-3xl font-semibold text-center mt-4 mb-2 text-[#1d1d1f] dark:text-white font-display tracking-apple-tight">
                    <?php echo $token_valid ? 'Reset Password' : 'Reset Password'; ?>
                </h1>
                <p class="text-center text-[#7a7a7a] mb-6 text-sm font-normal">
                    <?php echo $token_valid ? 'Enter your new password details below.' : 'Enter your email to receive recovery steps.'; ?>
                </p>
            </div>

            <!-- Server Toast Alerts -->
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-error text-xs mb-4 p-3 rounded-[12px] border border-red-200 bg-red-50 text-red-600"><?php echo h($error_message); ?></div>
            <?php endif; ?>
            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success text-xs mb-4 p-3 rounded-[12px] border border-emerald-200 bg-emerald-50 text-emerald-600"><?php echo h($success_message); ?></div>
            <?php endif; ?>

            <?php if (!empty($simulated_link)): ?>
                <!-- Localhost testing assistance box -->
                <div class="p-3 bg-amber-50 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-900 rounded-[12px] text-xs text-amber-800 dark:text-amber-300 mt-2 mb-4 leading-relaxed font-normal">
                    <strong class="font-bold block mb-1">Local Testing Mode:</strong>
                    Copy and visit this link to reset password:<br>
                    <a href="<?php echo $simulated_link; ?>" class="underline font-mono text-[#0066cc] dark:text-[#2997ff] break-all"><?php echo $simulated_link; ?></a>
                </div>
            <?php endif; ?>

            <?php if ($token_valid): ?>
                <!-- Reset Form (Token exists in URL) -->
                <form id="reset-password-form" method="POST" action="" class="space-y-4">
                    <input type="hidden" name="reset_submit" value="1">
                    
                    <div class="space-y-1 relative">
                        <label for="reset-pass" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">New Password</label>
                        <input id="reset-pass" name="new_password" type="password" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter new password" required minlength="6">
                        <span class="password-toggle" title="Show/Hide Password">
                            <iconify-icon icon="mdi:eye-off" class="text-lg"></iconify-icon>
                        </span>
                    </div>

                    <div class="space-y-1 relative">
                        <label for="reset-confirm" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Confirm Password</label>
                        <input id="reset-confirm" name="confirm_password" type="password" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Confirm new password" required minlength="6">
                        <span class="password-toggle" title="Show/Hide Password">
                            <iconify-icon icon="mdi:eye-off" class="text-lg"></iconify-icon>
                        </span>
                    </div>

                    <button type="submit" class="w-full bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold py-3 rounded-full text-sm transition-all active-scale mt-2">Save Password</button>
                </form>
            <?php else: ?>
                <!-- Request Reset Link Form -->
                <form id="forgot-form" method="POST" action="" class="space-y-4">
                    <div class="space-y-1">
                        <label for="forgot-email" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Email Address</label>
                        <input id="forgot-email" name="email" type="email" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter email address" required autocomplete="email">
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
                <a href="login" class="text-[#0066cc] dark:text-[#2997ff] font-semibold hover:underline font-text">Sign In Here</a>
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
</body>
</html>