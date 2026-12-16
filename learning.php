<?php
/**
 * Dameosai - Learning Programs & Application Portal
 */
require_once 'db/config.php';

$error_message = '';
$success_message = '';

// Handle AJAX send verification code (Step 1)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_code') {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Security validation failed. Please refresh and try again.']);
        exit;
    }
    
    // reCAPTCHA verification (except if local/disabled)
    if (!verify_recaptcha('learning')) {
        echo json_encode(['success' => false, 'message' => 'reCAPTCHA verification failed. Please verify you are not a robot.']);
        exit;
    }
    
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $program_id = (int)($_POST['program_id'] ?? 0);
    $cover_letter = trim($_POST['cover_letter'] ?? '');

    if (empty($name) || empty($email) || $program_id <= 0 || empty($cover_letter)) {
        echo json_encode(['success' => false, 'message' => 'All fields are required.']);
        exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Please enter a valid email address.']);
        exit;
    }

    // Verify program exists and fetch its details
    try {
        $stmt = $pdo->prepare("SELECT * FROM learning_programs WHERE id = ?");
        $stmt->execute([$program_id]);
        $program = $stmt->fetch();
    } catch (PDOException $e) {
        $program = false;
    }

    if (!$program) {
        echo json_encode(['success' => false, 'message' => 'Selected learning track is invalid.']);
        exit;
    }

    // Generate 6 digit verification code
    $verification_code = strval(rand(100000, 999999));

    // Determine active price
    $active_price = $program['original_price'];
    if (!empty($program['discount_end_time']) && strtotime($program['discount_end_time']) > time() && $program['discounted_price'] > 0 && $program['discounted_price'] < $program['original_price']) {
        $active_price = $program['discounted_price'];
    }

    // Store in Session for verification in Step 2
    $_SESSION['learning_app'] = [
        'name' => $name,
        'email' => $email,
        'program_id' => $program_id,
        'cover_letter' => $cover_letter,
        'verification_code' => $verification_code,
        'price' => $active_price
    ];

    // Send SMTP Email
    $subject = "Your Dameosai Academy Verification Code";
    $message_body = '
    <div style="font-family: \'Outfit\', Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 30px; border: 1px solid #e0e0e0; border-radius: 18px; background-color: #ffffff;">
        <div style="text-align: center; margin-bottom: 25px;">
            <h2 style="color: #0066cc; margin: 0; font-size: 24px; font-weight: bold; tracking-tight: -0.5px;">DAMEOSAI ACADEMY</h2>
            <p style="color: #7a7a7a; font-size: 12px; margin: 5px 0 0 0; text-transform: uppercase; tracking-widest: 1px;">Application Verification</p>
        </div>
        <hr style="border: 0; border-top: 1px solid #eeeeee;">
        <div style="margin: 25px 0; text-align: center;">
            <p style="font-size: 16px; color: #1d1d1f; font-weight: 600; text-align: left;">Hello ' . h($name) . ',</p>
            <p style="font-size: 14px; color: #333333; line-height: 1.6; text-align: left;">
                Thank you for applying to the <strong>' . h($program['title']) . '</strong> course. To complete Step 1 of your application, please use the following 6-digit verification code:
            </p>
            <div style="margin: 30px auto; background-color: #f5f5f7; border-radius: 12px; padding: 15px 30px; display: inline-block; border: 1px dashed #0066cc;">
                <span style="font-size: 32px; font-weight: 800; color: #0066cc; letter-spacing: 5px;">' . $verification_code . '</span>
            </div>
            <p style="font-size: 12px; color: #7a7a7a; text-align: left;">
                This code will expire shortly. Please do not share this code with anyone.
            </p>
        </div>
        <hr style="border: 0; border-top: 1px solid #eeeeee;">
        <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
            <p>Thank you for choosing Dameosai!</p>
            <p style="font-size: 10px; margin-top: 5px;">This is an automated email from an unmonitored mailbox. Please do not reply directly.</p>
        </div>
    </div>';

    $debug = '';
    $mail_sent = send_smtp_email($email, $subject, $message_body, 'no-reply@dameosai.com', 'Dameosai Academy', $debug);

    if ($mail_sent) {
        // Fetch Bank Details
        $bank_details = 'Bank Details Unavailable';
        $bank_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'bank_details' LIMIT 1");
        $bank_stmt->execute();
        $bank_row = $bank_stmt->fetch();
        if ($bank_row) {
            $bank_details = $bank_row['setting_value'];
        }

        $has_discount = false;
        if (!empty($program['discount_end_time']) && strtotime($program['discount_end_time']) > time() && $program['discounted_price'] > 0 && $program['discounted_price'] < $program['original_price']) {
            $has_discount = true;
        }

        echo json_encode([
            'success' => true,
            'message' => 'Verification code sent successfully.',
            'original_price' => number_format($program['original_price'], 2),
            'discounted_price' => number_format($program['discounted_price'], 2),
            'has_discount' => $has_discount,
            'bank_details' => $bank_details
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to send verification code. Please check your email configuration.']);
    }
    exit;
}

// Handle AJAX verify code (Step 2)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'verify_code') {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Security validation failed. Please refresh and try again.']);
        exit;
    }
    
    $code = trim($_POST['code'] ?? '');
    $session_data = $_SESSION['learning_app'] ?? null;
    
    if (!$session_data) {
        echo json_encode(['success' => false, 'message' => 'Session expired. Please start over from Step 1.']);
    } elseif (empty($code)) {
        echo json_encode(['success' => false, 'message' => 'Verification code is required.']);
    } elseif ($code !== $session_data['verification_code']) {
        echo json_encode(['success' => false, 'message' => 'The verification code you entered is incorrect.']);
    } else {
        echo json_encode(['success' => true]);
    }
    exit;
}

// Handle final enrollment application submission (Step 3 POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply_learning_verify'])) {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security validation failed. Please refresh and try again.";
    } else {
        $code_entered = trim($_POST['verification_code'] ?? '');
        $session_data = $_SESSION['learning_app'] ?? null;

        if (!$session_data) {
            $error_message = "Application session expired. Please start over from Step 1.";
        } elseif (empty($code_entered)) {
            $error_message = "Verification code is required.";
        } elseif ($code_entered !== $session_data['verification_code']) {
            $error_message = "The 6-digit verification code you entered is incorrect.";
        } else {
            // Upload screenshot
            $screenshot_path = null;
            if (isset($_FILES['screenshot']) && $_FILES['screenshot']['error'] === UPLOAD_ERR_OK) {
                $file_tmp = $_FILES['screenshot']['tmp_name'];
                $file_name = basename($_FILES['screenshot']['name']);
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                
                $allowed_exts = ['jpg', 'jpeg', 'png', 'pdf'];
                if (!in_array($file_ext, $allowed_exts)) {
                    $error_message = "Only JPG, JPEG, PNG, and PDF files are allowed for the payment screenshot.";
                } else {
                    $upload_dir = __DIR__ . '/uploads/learning/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $new_filename = uniqid('learning_ss_', true) . '.' . $file_ext;
                    $screenshot_path = 'uploads/learning/' . $new_filename;
                    
                    if (!move_uploaded_file($file_tmp, $upload_dir . $new_filename)) {
                        $error_message = "Failed to upload payment screenshot. Please try again.";
                        $screenshot_path = null;
                    }
                }
            } else {
                $error_message = "Payment screenshot is required to complete Step 2.";
            }

            if (empty($error_message)) {
                // Insert into DB
                try {
                    $stmt = $pdo->prepare("INSERT INTO learning_applications (program_id, name, email, cover_letter, payment_screenshot, verification_code, is_verified, status) VALUES (?, ?, ?, ?, ?, ?, 1, 'pending')");
                    $stmt->execute([
                        $session_data['program_id'],
                        $session_data['name'],
                        $session_data['email'],
                        $session_data['cover_letter'],
                        $screenshot_path,
                        $session_data['verification_code']
                    ]);
                    
                    $success_message = "Your enrollment application has been submitted successfully! We will review your payment and application details soon.";
                    log_activity('system', 'Received Verified Learning Program Application', "Applicant: {$session_data['name']} ({$session_data['email']})\nProgram ID: {$session_data['program_id']}");
                    
                    // Clear Session
                    unset($_SESSION['learning_app']);
                } catch (PDOException $e) {
                    $error_message = "A database error occurred during submission. Please try again later.";
                }
            }
        }
    }
}

// Fetch all active learning programs
try {
    $stmt = $pdo->query("SELECT * FROM learning_programs ORDER BY id ASC");
    $programs = $stmt->fetchAll();
} catch (PDOException $e) {
    $programs = [];
    $error_message = "Failed to load learning programs: " . $e->getMessage();
}

$page_title = "Learning Portal & Courses";
include 'assets/php/header.php';
?>
<?php if (is_recaptcha_enabled('learning')): ?>
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>

<!-- Title Banner -->
<section class="py-20 bg-[#f5f5f7] dark:bg-[#1d1d1f] text-center border-b border-[#e0e0e0] dark:border-[#333333]">
    <div class="max-w-4xl mx-auto px-4 space-y-4">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Academy of Code</span>
        <h1 class="font-display font-semibold text-4xl sm:text-5xl text-[#1d1d1f] dark:text-white tracking-apple-tight leading-tight mt-6">Dameosai Learning Programs</h1>
        <p class="text-sm sm:text-base text-[#7a7a7a] dark:text-slate-400 max-w-2xl mx-auto leading-relaxed font-normal">
            Accelerate your professional engineering credentials. Enroll in our intensive, project-driven learning tracks designed by industry specialists.
        </p>
    </div>
</section>

<!-- Main Programs Catalog Grid -->
<section class="py-16 bg-white dark:bg-[#1d1d1f] font-text">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Alerts Feedback -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-error text-xs mb-8 max-w-3xl mx-auto"><?php echo h($error_message); ?></div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success text-xs mb-8 max-w-3xl mx-auto"><?php echo h($success_message); ?></div>
        <?php endif; ?>

        <?php if (empty($programs)): ?>
            <div class="max-w-md mx-auto text-center py-16 px-6 space-y-4 bg-white dark:bg-[#272729]/50 border border-[#e0e0e0] dark:border-[#333333] rounded-[24px] shadow-sm">
                <span class="text-5xl block animate-bounce">📚</span>
                <h3 class="font-display font-semibold text-lg text-[#1d1d1f] dark:text-white tracking-apple-tight">No Active Learning Tracks Available</h3>
                <p class="text-xs sm:text-sm text-[#7a7a7a] dark:text-slate-400 leading-relaxed">
                    We don't have any open learning programs at the moment. Please check back later or subscribe to our newsletter for academy updates!
                </p>
            </div>
        <?php else: ?>              <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                <?php foreach ($programs as $program): ?>
                    <div class="bg-white dark:bg-[#1d1d1f] border border-[#e0e0e0] dark:border-[#333333] rounded-[18px] overflow-hidden hover:scale-[1.02] transition-all duration-300 flex flex-col justify-between group shadow-sm">
                        
                        <!-- Program Image Banner -->
                        <div class="relative h-56 bg-[#f5f5f7] dark:bg-[#2a2a2c] overflow-hidden border-b border-[#e0e0e0] dark:border-[#333333]">
                            <?php if (!empty($program['image']) && file_exists($program['image'])): ?>
                                <img src="<?php echo h($program['image']); ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500 shadow-apple-product" alt="<?php echo h($program['title']); ?>">
                            <?php else: ?>
                                <!-- Premium fallback -->
                                <div class="w-full h-full bg-[#f5f5f7] dark:bg-[#2a2a2c] flex items-center justify-center p-6 relative">
                                    <div class="text-center space-y-2 z-10">
                                        <span class="iconify text-[#0066cc] text-5xl mx-auto" data-icon="solar:notebook-bold"></span>
                                        <div class="text-[#7a7a7a] text-[10px] font-mono tracking-widest uppercase">Academy Track</div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Live seats / status badge -->
                            <div class="absolute top-3 left-3 flex flex-col gap-1.5 z-20">
                                <?php
                                $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM learning_applications WHERE program_id = ? AND status IN ('pending', 'reviewed', 'accepted')");
                                $count_stmt->execute([$program['id']]);
                                $taken_seats = $count_stmt->fetchColumn();
                                $total_seats = (int)($program['total_seats'] ?: 50);
                                $remaining_seats = max(0, $total_seats - $taken_seats);
                                
                                $is_closed = false;
                                if ($program['last_date'] && strtotime($program['last_date'] . ' 23:59:59') < time()) {
                                    $is_closed = true;
                                }
                                
                                if ($is_closed):
                                ?>
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-rose-50 text-rose-600 border border-rose-200 dark:bg-rose-950/20 dark:border-rose-900 shadow-sm">Applications Closed</span>
                                <?php elseif ($remaining_seats === 0): $is_closed = true; ?>
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-rose-50 text-rose-600 border border-rose-200 dark:bg-rose-950/20 dark:border-rose-900 shadow-sm">Seats Full</span>
                                <?php elseif ($remaining_seats <= 5): ?>
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-50 text-amber-600 border border-amber-200 dark:bg-amber-950/20 dark:border-amber-900 shadow-sm animate-pulse">Only <?php echo $remaining_seats; ?> Seats Left!</span>
                                <?php else: ?>
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-50 text-emerald-600 border border-emerald-200 dark:bg-emerald-950/20 dark:border-emerald-900 shadow-sm"><?php echo $remaining_seats; ?> Seats Available</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Real-time countdown timer banner for discount -->
                        <?php 
                        $has_active_discount = false;
                        if (!empty($program['discount_end_time']) && strtotime($program['discount_end_time']) > time() && $program['discounted_price'] > 0 && $program['discounted_price'] < $program['original_price']) {
                            $has_active_discount = true;
                        }
                        if ($has_active_discount && !$is_closed): 
                        ?>
                            <div class="bg-indigo-600 text-white py-2 px-4 text-xs font-semibold text-center flex items-center justify-between tracking-wide shadow-inner shrink-0">
                                <span class="flex items-center gap-1.5">
                                    <span class="iconify text-sm text-yellow-300 animate-bounce" data-icon="solar:fire-bold"></span>
                                    <span>Discount Price Limit Offer!</span>
                                </span>
                                <span class="font-mono text-[11px] bg-indigo-750 px-2 py-0.5 rounded font-bold countdown-timer text-yellow-250" data-endtime="<?php echo date('Y-m-d\TH:i:s', strtotime($program['discount_end_time'])); ?>">
                                    Loading...
                                </span>
                            </div>
                        <?php endif; ?>

                        <!-- Card Info Contents -->
                        <div class="p-6 flex-grow space-y-4 flex flex-col justify-between font-text">
                            <div class="space-y-2">
                                <h3 class="font-display font-semibold text-xl text-[#1d1d1f] dark:text-white tracking-apple-tight leading-snug group-hover:text-[#0066cc] dark:group-hover:text-[#2997ff] transition-colors"><?php echo h($program['title']); ?></h3>
                                <p class="text-[#7a7a7a] text-xs sm:text-sm font-normal leading-relaxed">
                                    <?php echo h($program['description']); ?>
                                </p>
                            </div>

                            <div class="pt-4 border-t border-[#e0e0e0] dark:border-[#333333] flex flex-wrap gap-y-2 justify-between items-center">
                                <div class="flex flex-col gap-1">
                                    <div class="flex items-center gap-1.5 text-xs text-[#7a7a7a]">
                                        <span class="iconify text-sm text-[#0066cc]" data-icon="solar:clock-circle-bold"></span>
                                        <span>Duration: <strong class="font-semibold text-[#1d1d1f] dark:text-[#f5f5f7]"><?php echo h($program['duration']); ?></strong></span>
                                    </div>
                                    <div class="flex items-center gap-1.5 text-xs text-[#7a7a7a]">
                                        <span class="iconify text-sm text-[#10e36c]" data-icon="solar:tag-price-bold"></span>
                                        <span>Fee: 
                                            <?php if ($has_active_discount): ?>
                                                <strong class="font-semibold text-emerald-600 dark:text-emerald-400"><?php echo number_format($program['discounted_price'], 2); ?> PKR</strong>
                                                <span class="text-[10px] text-slate-400 line-through ml-1"><?php echo number_format($program['original_price'], 2); ?> PKR</span>
                                            <?php else: ?>
                                                <strong class="font-semibold text-[#1d1d1f] dark:text-[#f5f5f7]"><?php echo number_format($program['original_price'], 2); ?> PKR</strong>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <?php if ($program['last_date']): ?>
                                        <div class="flex items-center gap-1.5 text-[10px] text-slate-450 mt-0.5">
                                            <span class="iconify text-xs text-[#0066cc]" data-icon="solar:calendar-bold"></span>
                                            <span>Apply by: <strong class="font-semibold"><?php echo date('Y-m-d', strtotime($program['last_date'])); ?></strong></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($is_closed): ?>
                                    <button disabled class="bg-slate-100 text-slate-400 font-semibold px-4 py-1.5 rounded-full text-xs cursor-not-allowed shadow-none">Closed</button>
                                <?php else: ?>
                                    <button onclick="openApplyModal(<?php echo $program['id']; ?>, '<?php echo h($program['title']); ?>')" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold px-4 py-1.5 rounded-full text-xs transition-all active-scale cursor-pointer">Apply Now</button>
                                <?php endif; ?>
                            </div>
                        </div>

                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </div>
</section>

<!-- Application submission Popup modal dialog (2-Step verification) -->
<div id="apply-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 font-text">
    <div class="bg-white dark:bg-[#272729] border border-[#e0e0e0] dark:border-[#333333] p-8 rounded-[18px] max-w-lg w-full relative shadow-apple-product flex flex-col max-h-[90vh]">
        
        <!-- Close button icon -->
        <button onclick="closeApplyModal()" class="absolute top-4 right-4 w-8 h-8 rounded-full hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-[#7a7a7a] cursor-pointer z-10">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="text-center space-y-2 mb-4 shrink-0">
            <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] block">Enrollment Application</span>
            <h3 class="font-display font-semibold text-2xl text-[#1d1d1f] dark:text-white tracking-apple-tight" id="modal-title">Academy Application</h3>
            <p class="text-xs text-[#7a7a7a] font-normal" id="modal-subtitle">Step 1: Tell us about your background and coding career goals.</p>
        </div>

        <!-- AJAX step 1 error display box -->
        <div id="step-1-error" class="hidden mb-4 p-3 bg-red-100 dark:bg-red-950/40 border border-red-200 dark:border-red-900/50 text-red-700 dark:text-red-400 text-xs rounded-xl text-center"></div>

        <form id="learning-application-form" method="POST" action="" enctype="multipart/form-data" class="space-y-4 pt-2 overflow-y-auto pr-2 flex-1 scrollbar-thin">
            <input type="hidden" name="apply_learning_verify" value="1">
            <input type="hidden" name="csrf_token" id="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <!-- STEP 1 CONTAINER -->
            <div id="step-1-container" class="space-y-4">
                <!-- Full Name field -->
                <div class="space-y-1">
                    <label for="apply-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Full Name</label>
                    <input type="text" id="apply-name" name="name" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter name" required value="<?php echo isset($_POST['name']) ? h($_POST['name']) : ''; ?>">
                </div>
                
                <!-- Email field -->
                <div class="space-y-1">
                    <label for="apply-email" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Email Address</label>
                    <input type="email" id="apply-email" name="email" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter email" required value="<?php echo isset($_POST['email']) ? h($_POST['email']) : ''; ?>">
                </div>

                <!-- Program Selector dropdown -->
                <div class="space-y-1">
                    <label for="apply-program-select" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Selected Learning Track</label>
                    <select id="apply-program-select" name="program_id" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors h-[46px]" required>
                        <option value="" disabled selected class="dark:bg-[#1d1d1f]">Select Track</option>
                        <?php foreach ($programs as $prog): 
                            $active_price = $prog['original_price'];
                            if (!empty($prog['discount_end_time']) && strtotime($prog['discount_end_time']) > time() && $prog['discounted_price'] > 0 && $prog['discounted_price'] < $prog['original_price']) {
                                $active_price = $prog['discounted_price'];
                            }
                        ?>
                            <option value="<?php echo $prog['id']; ?>" class="dark:bg-[#1d1d1f]" data-price="<?php echo number_format($active_price, 2); ?>"><?php echo h($prog['title']); ?> (<?php echo number_format($active_price, 2); ?> PKR)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Statement / Cover Letter text box -->
                <div class="space-y-1">
                    <label for="apply-cover" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Statement of Purpose / Cover Letter</label>
                    <textarea id="apply-cover" name="cover_letter" rows="4" class="w-full px-4 py-3 rounded-xl border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Describe why you want to join this program..." required><?php echo isset($_POST['cover_letter']) ? h($_POST['cover_letter']) : ''; ?></textarea>
                </div>

                <?php if (is_recaptcha_enabled('learning')): ?>
                <!-- Google reCAPTCHA widget -->
                <div class="py-2 flex justify-center">
                    <div class="g-recaptcha" id="modal-g-recaptcha" data-sitekey="<?php echo h(get_recaptcha_site_key()); ?>"></div>
                </div>
                <?php endif; ?>

                <button type="button" id="next-btn" onclick="goToStep2()" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold w-full py-3.5 rounded-full transition-all active-scale mt-2 text-sm cursor-pointer shadow-sm flex items-center justify-center gap-2">
                    <span>Next: Email Verification & Payment</span>
                    <span class="iconify" data-icon="solar:arrow-right-bold"></span>
                </button>
            </div>

            <!-- STEP 2 CONTAINER (Initially Hidden) -->
            <div id="step-2-container" class="hidden space-y-4">
                <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] block">Verify Email Code</span>

                <!-- Code input -->
                <div class="space-y-1">
                    <label for="verification_code" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">6-Digit Verification Code</label>
                    <input type="text" id="verification_code" name="verification_code" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a] text-center tracking-[4px] font-bold" placeholder="123456" maxlength="6">
                    <p class="text-[9px] text-[#7a7a7a] mt-1 text-center">We sent a 6-digit confirmation code to your email. Enter it above to continue.</p>
                </div>

                <div class="flex gap-3 pt-2">
                    <button type="button" onclick="backToStep1()" class="bg-gray-500 hover:bg-gray-600 text-white font-semibold py-3.5 px-4 rounded-full transition-all active-scale text-sm cursor-pointer w-1/3 flex items-center justify-center gap-1">
                        <span class="iconify" data-icon="solar:arrow-left-bold"></span>
                        <span>Back</span>
                    </button>
                    <button type="button" id="step-2-next-btn" onclick="verifyAndGoToStep3()" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold py-3.5 px-4 rounded-full transition-all active-scale text-sm cursor-pointer flex-1 flex items-center justify-center gap-1">
                        <span>Next: Select Payment</span>
                        <span class="iconify" data-icon="solar:arrow-right-bold"></span>
                    </button>
                </div>
            </div>

            <!-- STEP 3 CONTAINER (Payment Option - Initially Hidden) -->
            <div id="step-3-container" class="hidden space-y-4">
                <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] block">Choose Payment Method</span>
                
                <!-- Price Display Box -->
                <div class="bg-indigo-50 dark:bg-indigo-950/20 p-4 rounded-xl border border-indigo-250 dark:border-indigo-900/30 text-left space-y-1">
                    <div class="flex justify-between items-center text-xs text-[#1d1d1f] dark:text-gray-300">
                        <span>Actual Course Fee:</span>
                        <span id="step-3-original-price" class="font-semibold line-through"></span>
                    </div>
                    <div class="flex justify-between items-center text-sm font-bold">
                        <span>Discounted/Final Price:</span>
                        <span class="text-emerald-600 dark:text-emerald-400"><span id="step-3-discounted-price"></span> PKR</span>
                    </div>
                </div>

                <!-- Payment Method Radios -->
                <div class="space-y-2">
                    <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Select Payment Method</label>
                    <div class="grid grid-cols-1 gap-2">
                        <!-- Bank Transfer Radio Option -->
                        <label class="flex items-center gap-3 p-3.5 rounded-xl border border-[#0066cc] bg-[#0066cc]/5 dark:bg-[#0066cc]/10 cursor-pointer transition-all">
                            <input type="radio" name="payment_method" value="bank" checked class="w-4 h-4 text-[#0066cc] focus:ring-[#0066cc] accent-[#0066cc]">
                            <div class="text-left">
                                <span class="block text-xs font-bold text-[#1d1d1f] dark:text-white">Bank Account Transfer / Deposit</span>
                                <span class="block text-[10px] text-[#7a7a7a] mt-0.5">Upload bank receipt screenshot or deposit slip proof.</span>
                            </div>
                        </label>
                        <!-- Gateway Radio Option (Disabled) -->
                        <label class="flex items-center gap-3 p-3.5 rounded-xl border border-dashed border-[#e0e0e0] dark:border-[#333333] opacity-60 cursor-not-allowed transition-all">
                            <input type="radio" name="payment_method" value="gateway" disabled class="w-4 h-4 text-slate-400 accent-slate-400">
                            <div class="text-left">
                                <span class="block text-xs font-bold text-[#7a7a7a]">Online Card Payment (Visa, Mastercard, Stripe)</span>
                                <span class="block text-[10px] text-amber-600 dark:text-amber-450 mt-0.5">Offline / Coming Soon.</span>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Bank Transfer Account Details Info Box -->
                <div id="bank-transfer-details-box" class="bg-[#fafafc] dark:bg-[#2a2a2c] p-4 rounded-xl border border-[#e0e0e0] dark:border-[#333333] space-y-2 text-left">
                    <span class="text-[9px] font-bold text-[#7a7a7a] uppercase tracking-wider block">Company Bank Account Details</span>
                    <div id="step-3-bank-details" class="text-xs text-[#1d1d1f] dark:text-gray-300 font-mono whitespace-pre-wrap leading-relaxed"></div>
                </div>
                
                <!-- Payment Receipt Upload Screenshot Field -->
                <div id="payment-screenshot-box" class="space-y-1">
                    <label for="screenshot" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Upload Payment Screenshot / Proof</label>
                    <input type="file" id="screenshot" name="screenshot" accept="image/*,.pdf" class="w-full px-4 py-2.5 rounded-xl border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#7a7a7a] focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors">
                    <p class="text-[9px] text-[#7a7a7a] mt-1">Upload a screenshot of your digital transaction receipt or paper deposit slip.</p>
                </div>

                <!-- Submit / Back buttons -->
                <div class="flex gap-3 pt-2">
                    <button type="button" onclick="backToStep2()" class="bg-gray-500 hover:bg-gray-600 text-white font-semibold py-3.5 px-4 rounded-full transition-all active-scale text-sm cursor-pointer w-1/3 flex items-center justify-center gap-1">
                        <span class="iconify" data-icon="solar:arrow-left-bold"></span>
                        <span>Back</span>
                    </button>
                    <button type="submit" class="bg-green-500 hover:bg-green-600 text-white font-semibold py-3.5 px-4 rounded-full transition-all active-scale text-sm cursor-pointer flex-1">
                        Confirm & Submit
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
function openApplyModal(programId, programTitle) {
    const modal = document.getElementById("apply-modal");
    const select = document.getElementById("apply-program-select");
    if (modal && select) {
        select.value = programId;
        backToStep1(); // Always start on Step 1
        modal.classList.remove("hidden");
        modal.classList.add("flex");
    }
}

function closeApplyModal() {
    const modal = document.getElementById("apply-modal");
    if (modal) {
        modal.classList.add("hidden");
        modal.classList.remove("flex");
    }
}

// Step navigation global data variables
let appOriginalPrice = "";
let appDiscountedPrice = "";
let appHasDiscount = false;
let appBankDetails = "";

function backToStep1() {
    document.getElementById("step-1-container").classList.remove("hidden");
    document.getElementById("step-2-container").classList.add("hidden");
    document.getElementById("step-3-container").classList.add("hidden");
    document.getElementById("modal-subtitle").innerText = "Step 1: Tell us about your background and coding career goals.";
    document.getElementById("verification_code").removeAttribute("required");
    document.getElementById("screenshot").removeAttribute("required");
}

function backToStep2() {
    document.getElementById("step-3-container").classList.add("hidden");
    document.getElementById("step-2-container").classList.remove("hidden");
    document.getElementById("modal-subtitle").innerText = "Step 2: Enter verification code to verify email address.";
    document.getElementById("screenshot").removeAttribute("required");
}

function goToStep2() {
    const name = document.getElementById("apply-name").value.trim();
    const email = document.getElementById("apply-email").value.trim();
    const programId = document.getElementById("apply-program-select").value;
    const coverLetter = document.getElementById("apply-cover").value.trim();
    const csrfToken = document.getElementById("csrf_token").value;
    const errorBox = document.getElementById("step-1-error");
    const nextBtn = document.getElementById("next-btn");

    errorBox.classList.add("hidden");
    errorBox.innerText = "";

    if (!name || !email || !programId || !coverLetter) {
        errorBox.innerText = "Please fill in all details first.";
        errorBox.classList.remove("hidden");
        return;
    }

    // Get reCAPTCHA response (only enforce if not bypassable)
    let recaptcha = "";
    if (typeof grecaptcha !== 'undefined') {
        recaptcha = grecaptcha.getResponse();
        // Check local environment or disabled flag
        const isBypass = <?php echo !is_recaptcha_enabled('learning') ? 'true' : 'false'; ?>;
        if (!recaptcha && !isBypass) {
            errorBox.innerText = "Please complete the reCAPTCHA verification.";
            errorBox.classList.remove("hidden");
            return;
        }
    }

    // Show loading state
    nextBtn.disabled = true;
    const originalText = nextBtn.innerHTML;
    nextBtn.innerHTML = `<span class="iconify animate-spin" data-icon="line-md:loading-loop"></span> Sending Code...`;

    // Make AJAX request
    const formData = new FormData();
    formData.append("action", "send_code");
    formData.append("name", name);
    formData.append("email", email);
    formData.append("program_id", programId);
    formData.append("cover_letter", coverLetter);
    formData.append("csrf_token", csrfToken);
    formData.append("g-recaptcha-response", recaptcha);

    fetch("learning.php", {
        method: "POST",
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        nextBtn.disabled = false;
        nextBtn.innerHTML = originalText;

        if (data.success) {
            // Save data for Step 3
            appOriginalPrice = data.original_price;
            appDiscountedPrice = data.discounted_price;
            appHasDiscount = data.has_discount;
            appBankDetails = data.bank_details;

            // Success: Switch to Step 2
            document.getElementById("step-1-container").classList.add("hidden");
            document.getElementById("step-2-container").classList.remove("hidden");
            document.getElementById("modal-subtitle").innerText = "Step 2: Enter verification code to verify email address.";
            
            document.getElementById("verification_code").setAttribute("required", "required");
        } else {
            errorBox.innerText = data.message;
            errorBox.classList.remove("hidden");
            // Reset reCAPTCHA on failure
            if (typeof grecaptcha !== 'undefined') {
                grecaptcha.reset();
            }
        }
    })
    .catch(error => {
        nextBtn.disabled = false;
        nextBtn.innerHTML = originalText;
        errorBox.innerText = "Connection lost. Please try again.";
        errorBox.classList.remove("hidden");
    });
}

function verifyAndGoToStep3() {
    const code = document.getElementById("verification_code").value.trim();
    const csrfToken = document.getElementById("csrf_token").value;
    const errorBox = document.getElementById("step-1-error");
    const nextBtn = document.getElementById("step-2-next-btn");

    errorBox.classList.add("hidden");
    errorBox.innerText = "";

    if (!code || code.length !== 6) {
        errorBox.innerText = "Please enter the valid 6-digit code first.";
        errorBox.classList.remove("hidden");
        return;
    }

    nextBtn.disabled = true;
    const originalText = nextBtn.innerHTML;
    nextBtn.innerHTML = `<span class="iconify animate-spin" data-icon="line-md:loading-loop"></span> Verifying...`;

    const formData = new FormData();
    formData.append("action", "verify_code");
    formData.append("code", code);
    formData.append("csrf_token", csrfToken);

    fetch("learning.php", {
        method: "POST",
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        nextBtn.disabled = false;
        nextBtn.innerHTML = originalText;

        if (data.success) {
            // Switch to Step 3
            document.getElementById("step-2-container").classList.add("hidden");
            document.getElementById("step-3-container").classList.remove("hidden");
            document.getElementById("modal-subtitle").innerText = "Step 3: Select payment method and upload receipt.";
            
            // Populate step 3 data
            document.getElementById("step-3-bank-details").innerText = appBankDetails;
            document.getElementById("step-3-discounted-price").innerText = appDiscountedPrice;
            
            const origPriceSpan = document.getElementById("step-3-original-price");
            if (appHasDiscount) {
                origPriceSpan.innerText = appOriginalPrice + " PKR";
                origPriceSpan.parentElement.classList.remove("hidden");
            } else {
                origPriceSpan.innerText = "";
                origPriceSpan.parentElement.classList.add("hidden");
            }
            
            document.getElementById("screenshot").setAttribute("required", "required");
        } else {
            errorBox.innerText = data.message;
            errorBox.classList.remove("hidden");
        }
    })
    .catch(error => {
        nextBtn.disabled = false;
        nextBtn.innerHTML = originalText;
        errorBox.innerText = "Connection lost. Please try again.";
        errorBox.classList.remove("hidden");
    });
}

// Close modal when clicking outside form box
document.getElementById("apply-modal").addEventListener("click", function(e) {
    if (e.target === this) {
        closeApplyModal();
    }
});

// Real-time Countdown Timer for Discounts
document.addEventListener("DOMContentLoaded", function() {
    const timers = document.querySelectorAll(".countdown-timer");
    
    function updateTimers() {
        const now = new Date().getTime();
        timers.forEach(timer => {
            const endTimeStr = timer.getAttribute("data-endtime");
            if (!endTimeStr) return;
            
            const endTime = new Date(endTimeStr).getTime();
            const distance = endTime - now;
            
            if (distance < 0) {
                timer.innerHTML = "Expired";
                timer.classList.add("text-rose-500");
                return;
            }
            
            const days = Math.floor(distance / (1000 * 60 * 60 * 24));
            const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((distance % (1000 * 60)) / 1000);
            
            let displayStr = "";
            if (days > 0) displayStr += days + "d ";
            displayStr += String(hours).padStart(2, '0') + "h " + 
                          String(minutes).padStart(2, '0') + "m " + 
                          String(seconds).padStart(2, '0') + "s";
                          
            timer.innerHTML = displayStr;
        });
    }
    
    updateTimers();
    setInterval(updateTimers, 1000);
});
</script>

<?php include 'assets/php/footer.php'; ?>