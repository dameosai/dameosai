<?php
/**
 * Dameosai - Learning Programs & Application Portal
 */
require_once dirname(__DIR__) . '/assets/helper/helper.php';

$error_message = '';
$success_message = $_SESSION['flash_learning_success'] ?? '';
unset($_SESSION['flash_learning_success']);

// Keep enrollment fields in sync with the learning application table.
$learning_columns = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'learning_applications' AND COLUMN_NAME IN ('mobile', 'verification_channel', 'payment_method')")->fetchAll(PDO::FETCH_COLUMN);
foreach (['mobile' => 'VARCHAR(30) NULL', 'verification_channel' => 'VARCHAR(12) NULL', 'payment_method' => 'VARCHAR(20) NULL'] as $column => $definition) {
    if (!in_array($column, $learning_columns, true)) $pdo->exec("ALTER TABLE learning_applications ADD COLUMN $column $definition");
}

function learning_open_program(PDO $pdo, int $program_id): ?array {
    $stmt = lms_db()->prepare("SELECT * FROM learning_programs WHERE id = ? AND (last_date IS NULL OR last_date >= CURRENT_DATE()) LIMIT 1");
    $stmt->execute([$program_id]);
    $program = $stmt->fetch();
    if (!$program) return null;
    $seats = (int)($program['total_seats'] ?: 50);
    $count = lms_db()->prepare("SELECT COUNT(*) FROM learning_applications WHERE program_id = ? AND status IN ('pending', 'reviewed', 'accepted')");
    $count->execute([$program_id]);
    return (int)$count->fetchColumn() < $seats ? $program : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send_code') {
    header('Content-Type: application/json; charset=utf-8');
    if (!verify_csrf_token($_POST['csrf_token'] ?? '') || !verify_recaptcha('learning')) {
        echo json_encode(['success' => false, 'message' => 'Security validation failed. Refresh and try again.']); exit;
    }
    $name = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $mobile = trim((string)($_POST['mobile'] ?? ''));
    $program_id = (int)($_POST['program_id'] ?? 0);
    $cover_letter = trim((string)($_POST['cover_letter'] ?? ''));
    $channel = (string)($_POST['verification_channel'] ?? '');
    if ($name === '' || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/^[1-9][0-9]{7,14}$/', $mobile) !== 1 || !in_array($channel, ['email', 'whatsapp', 'both'], true) || strlen($cover_letter) > 10000) {
        echo json_encode(['success' => false, 'message' => 'Enter your name, valid email and mobile number with country code, then choose where to receive codes.']); exit;
    }
    try { $program = learning_open_program($pdo, $program_id); } catch (PDOException $e) { $program = null; }
    if (!$program) { echo json_encode(['success' => false, 'message' => 'This course is no longer accepting applications.']); exit; }

    $ip_rl = check_rate_limit($pdo, 'learning_otp_ip', client_ip_address(), 5, 900);
    $email_rl = check_rate_limit($pdo, 'learning_otp_email', strtolower($email), 3, 900);
    if (!$ip_rl['allowed'] || !$email_rl['allowed']) {
        respond_rate_limited(max($ip_rl['retry_after'], $email_rl['retry_after']), true, 'Too many verification code requests. Please try again later.');
    }

    $email_code = in_array($channel, ['email', 'both'], true) ? (string)random_int(100000, 999999) : null;
    $whatsapp_code = in_array($channel, ['whatsapp', 'both'], true) ? (string)random_int(100000, 999999) : null;
    if ($email_code !== null) {
        $sender = trim((string)($_ENV['SMTP_USER_NO_REPLY'] ?? ''));
        $body = auth_mfa_email_html($email_code, 'Use this code to verify your application for ' . $program['title']);
        if ($channel === 'both') $body = str_replace('valid for 5 minutes', 'valid for 10 minutes', $body);
        $debug = '';
        try { $sent = filter_var($sender, FILTER_VALIDATE_EMAIL) && send_smtp_email($email, 'Dameosai Learning Application Code', $body, $sender, 'Dameosai Learning', $debug); }
        catch (Throwable $e) { $sent = false; error_log('Learning verification email failed: ' . $e->getMessage()); }
        if (!$sent) { echo json_encode(['success' => false, 'message' => 'We could not send the email code. Try again shortly.']); exit; }
    }
    if ($whatsapp_code !== null && !send_whatsapp_verification_code($mobile, $whatsapp_code, 'learning')) {
        echo json_encode(['success' => false, 'message' => 'We could not send the WhatsApp code. Check your number and try again.']); exit;
    }
    $active_price = $program['original_price'];
    $has_discount = !empty($program['discount_end_time']) && strtotime($program['discount_end_time']) > time() && $program['discounted_price'] > 0 && $program['discounted_price'] < $program['original_price'];
    if ($has_discount) $active_price = $program['discounted_price'];
    $_SESSION['learning_app'] = [
        'name' => $name, 'email' => $email, 'mobile' => $mobile, 'program_id' => $program_id,
        'cover_letter' => $cover_letter, 'channel' => $channel,
        'email_hash' => $email_code !== null ? password_hash($email_code, PASSWORD_DEFAULT) : null,
        'whatsapp_hash' => $whatsapp_code !== null ? password_hash($whatsapp_code, PASSWORD_DEFAULT) : null,
        'expires' => time() + ($whatsapp_code !== null ? 600 : 300), 'attempts' => 0, 'verified' => false, 'price' => $active_price,
        'last_sent_at' => time(), 'resend_count' => 0,
    ];
    $bank_stmt = admin_db()->prepare("SELECT setting_value FROM settings WHERE setting_key = 'bank_details' LIMIT 1");
    $bank_stmt->execute();
    echo json_encode(['success' => true, 'original_price' => number_format((float)$program['original_price'], 2), 'discounted_price' => number_format((float)$active_price, 2), 'has_discount' => $has_discount, 'bank_details' => (string)($bank_stmt->fetchColumn() ?: 'Bank details unavailable')]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'resend_code') {
    header('Content-Type: application/json; charset=utf-8');
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        echo json_encode(['success' => false, 'message' => 'Security validation failed. Refresh and try again.']); exit;
    }
    $app = $_SESSION['learning_app'] ?? null;
    if (!$app || !in_array($app['channel'] ?? '', ['email', 'whatsapp', 'both'], true) || !empty($app['verified']) || time() >= (int)($app['expires'] ?? 0)) {
        echo json_encode(['success' => false, 'message' => 'Verification expired. Start the application again.']); exit;
    }
    $wait = max(0, 30 - (time() - (int)($app['last_sent_at'] ?? 0)));
    if ($wait > 0) { echo json_encode(['success' => false, 'message' => 'Please wait before resending.', 'retry_after' => $wait]); exit; }
    if ((int)($app['resend_count'] ?? 0) >= 5) {
        echo json_encode(['success' => false, 'message' => 'Resend limit reached. Start the application again.']); exit;
    }
    $resend_ip_rl = check_rate_limit($pdo, 'learning_resend_ip', client_ip_address(), 10, 900);
    if (!$resend_ip_rl['allowed']) {
        respond_rate_limited($resend_ip_rl['retry_after'], true, 'Too many resend requests. Please try again later.');
    }
    $email_code = in_array($app['channel'], ['email', 'both'], true) ? (string)random_int(100000, 999999) : null;
    $whatsapp_code = in_array($app['channel'], ['whatsapp', 'both'], true) ? (string)random_int(100000, 999999) : null;
    if ($email_code !== null) {
        $sender = trim((string)($_ENV['SMTP_USER_NO_REPLY'] ?? ''));
        $body = auth_mfa_email_html($email_code, 'Use this code to verify your learning application');
        if ($app['channel'] === 'both') $body = str_replace('valid for 5 minutes', 'valid for 10 minutes', $body);
        try { $debug = ''; $sent = filter_var($sender, FILTER_VALIDATE_EMAIL) && send_smtp_email($app['email'], 'Dameosai Learning Application Code', $body, $sender, 'Dameosai Learning', $debug); }
        catch (Throwable $e) { $sent = false; error_log('Learning resend email failed: ' . $e->getMessage()); }
        if (!$sent) { echo json_encode(['success' => false, 'message' => 'Could not resend the email code. Try again.']); exit; }
    }
    if ($whatsapp_code !== null && !send_whatsapp_verification_code($app['mobile'], $whatsapp_code, 'learning')) {
        echo json_encode(['success' => false, 'message' => 'Could not resend the WhatsApp code. Try again.']); exit;
    }
    $_SESSION['learning_app']['email_hash'] = $email_code !== null ? password_hash($email_code, PASSWORD_DEFAULT) : null;
    $_SESSION['learning_app']['whatsapp_hash'] = $whatsapp_code !== null ? password_hash($whatsapp_code, PASSWORD_DEFAULT) : null;
    $_SESSION['learning_app']['last_sent_at'] = time();
    $_SESSION['learning_app']['resend_count'] = (int)($app['resend_count'] ?? 0) + 1;
    $_SESSION['learning_app']['attempts'] = 0;
    $_SESSION['learning_app']['expires'] = time() + ($whatsapp_code !== null ? 600 : 300);
    echo json_encode(['success' => true, 'message' => 'A new verification code has been sent.']); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'verify_code') {
    header('Content-Type: application/json; charset=utf-8');
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) { echo json_encode(['success' => false, 'message' => 'Security validation failed.']); exit; }
    $app = $_SESSION['learning_app'] ?? null;
    if (!$app || time() >= (int)($app['expires'] ?? 0) || (int)($app['attempts'] ?? 0) >= 5) {
        echo json_encode(['success' => false, 'message' => 'The verification session expired. Start again.']); exit;
    }
    $email_code = trim((string)($_POST['email_code'] ?? ''));
    $whatsapp_code = trim((string)($_POST['whatsapp_code'] ?? ''));
    $email_ok = !in_array($app['channel'], ['email', 'both'], true) || (preg_match('/^[0-9]{6}$/', $email_code) === 1 && password_verify($email_code, (string)$app['email_hash']));
    $whatsapp_ok = !in_array($app['channel'], ['whatsapp', 'both'], true) || (preg_match('/^[0-9]{6}$/', $whatsapp_code) === 1 && password_verify($whatsapp_code, (string)$app['whatsapp_hash']));
    $_SESSION['learning_app']['attempts']++;
    if (!$email_ok || !$whatsapp_ok) { echo json_encode(['success' => false, 'message' => 'One or more codes are incorrect. Please try again.']); exit; }
    $_SESSION['learning_app']['verified'] = true;
    echo json_encode(['success' => true]); exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply_learning_verify'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error_message = 'Security validation failed. Refresh and try again.';
    } else {
        $app = $_SESSION['learning_app'] ?? null;
        if (!$app || empty($app['verified']) || time() >= (int)($app['expires'] ?? 0)) {
            $error_message = 'Application verification expired. Start again.';
        } elseif (($_POST['payment_method'] ?? '') !== 'bank') {
            $error_message = 'Select bank transfer to complete the application.';
        } elseif (!learning_open_program($pdo, (int)$app['program_id'])) {
            $error_message = 'This course is no longer accepting applications.';
        } elseif (!isset($_FILES['screenshot']) || $_FILES['screenshot']['error'] !== UPLOAD_ERR_OK || $_FILES['screenshot']['size'] > 5 * 1024 * 1024) {
            $error_message = 'Upload a payment screenshot or PDF up to 5 MB.';
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['screenshot']['tmp_name']);
            $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'][$mime] ?? null;
            if ($extension === null) {
                $error_message = 'Only JPG, PNG, or PDF payment proof is accepted.';
            } else {
                $upload_dir = upload_subdir('learning');
                if (!is_dir($upload_dir)) @mkdir($upload_dir, 0755, true);
                $file_name = 'payment_' . bin2hex(random_bytes(12)) . '.' . $extension;
                $screenshot_path = 'uploads/learning/' . $file_name;
                if (!move_uploaded_file($_FILES['screenshot']['tmp_name'], $upload_dir . $file_name)) {
                    $error_message = 'Could not save the payment proof. Try again.';
                } else {
                    try {
                        $stmt = lms_db()->prepare("INSERT INTO learning_applications (program_id, name, email, mobile, cover_letter, payment_screenshot, verification_channel, payment_method, verification_code, is_verified, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'bank', NULL, 1, 'pending')");
                        $stmt->execute([$app['program_id'], $app['name'], $app['email'], $app['mobile'], $app['cover_letter'], $screenshot_path, $app['channel']]);
                        unset($_SESSION['learning_app']);
                        log_activity('system', 'Received Verified Learning Program Application', 'Application ID: ' . $pdo->lastInsertId());
                        $learning_sender = trim((string)($_ENV['SMTP_USER_LEARNING'] ?? 'learn@dameosai.com'));
                        if (filter_var($learning_sender, FILTER_VALIDATE_EMAIL)) {
                            $thanks_body = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:auto;padding:32px;border:1px solid #dbeafe;border-radius:20px;background:#fff;color:#0f172a">' . auth_email_logo_html() . '<span style="display:inline-block;padding:6px 12px;border-radius:20px;background:#eff6ff;color:#0066ff;font-size:12px;font-weight:bold">APPLICATION RECEIVED</span><h1 style="font-size:26px;margin:18px 0 10px">Thank you for applying, ' . h($app['name']) . '!</h1><p style="line-height:1.7;color:#475569">We received your learning application and bank transfer proof. Our team will review your details and contact you by email.</p><p style="color:#64748b;font-size:13px">Dameosai Learning Team</p></div>';
                            try { $debug = ''; send_smtp_email($app['email'], 'Thank you for applying to Dameosai Learning', $thanks_body, $learning_sender, 'Dameosai Learning', $debug); }
                            catch (Throwable $e) { error_log('Learning thank-you email failed: ' . $e->getMessage()); }
                        }
                        $_SESSION['flash_learning_success'] = 'Application submitted. Thank you for applying!';
                        header('Location: ' . app_base_url() . 'learning', true, 303); exit;
                    } catch (PDOException $e) {
                        @unlink($upload_dir . $file_name);
                        error_log('Learning application insert failed: ' . $e->getMessage());
                        $error_message = 'Could not submit the application. Try again.';
                    }
                }
            }
        }
    }
}

// Fetch all active learning programs
try {
    $stmt = lms_db()->query("SELECT * FROM learning_programs ORDER BY id ASC");
    $programs = $stmt->fetchAll();
    $open_programs = [];
    foreach ($programs as $candidate) {
        if (learning_open_program($pdo, (int)$candidate['id'])) $open_programs[] = $candidate;
    }
} catch (PDOException $e) {
    $programs = [];
    $open_programs = [];
    error_log('Learning load error: ' . $e->getMessage()); $error_message = "Failed to load learning programs. Please try again later.";
}

$page_title = "Learning Portal & Courses";
include dirname(__DIR__) . '/assets/php/header.php';
?>
<?php if (is_recaptcha_enabled('learning')): ?>
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>

<!-- Title Banner -->
<section class="relative sky-hero-bg px-4 pb-16 pt-24 text-center sm:pb-20 lg:pt-28 lg:pb-24" data-aos="fade-up">
    <div class="max-w-4xl mx-auto space-y-4">
        <span class="home-eyebrow">Academy of Code</span>
        <h1 class="font-display font-extrabold text-4xl sm:text-5xl text-[#0a0a0a] tracking-apple-tight leading-tight home-hero-title">Dameosai Learning Programs</h1>
        <p class="text-base sm:text-lg text-slate-600 max-w-2xl mx-auto leading-relaxed font-normal">
            Accelerate your professional engineering credentials. Enroll in our intensive, project-driven learning tracks designed by industry specialists.
        </p>
    </div>
</section>

<!-- Main Programs Catalog Grid -->
<section data-aos="fade-up" class="home-section bg-[#f8fafc] font-text">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Alerts Feedback -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-error text-xs mb-8 max-w-3xl mx-auto"><?php echo h($error_message); ?></div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success text-xs mb-8 max-w-3xl mx-auto"><?php echo h($success_message); ?></div>
        <?php endif; ?>

        <?php if (empty($programs)): ?>
            <div class="max-w-md mx-auto text-center py-16 px-6 space-y-4 bg-white border border-slate-200/80 rounded-[24px] shadow-sm">
                <span class="text-5xl block animate-bounce">📚</span>
                <h3 class="font-display font-semibold text-lg text-[#1d1d1f] tracking-apple-tight">No Active Learning Tracks Available</h3>
                <p class="text-xs sm:text-sm text-[#7a7a7a] leading-relaxed">
                    We don't have any open learning programs at the moment. Please check back later or subscribe to our newsletter for academy updates!
                </p>
            </div>
        <?php else: ?>              <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <div class="site-card-skeleton md:col-span-2 lg:col-span-3" data-card-skeleton aria-hidden="true" hidden>
                    <?php for ($skeleton_card = 0; $skeleton_card < 3; $skeleton_card++): ?>
                        <div class="site-card-skeleton-card"><span class="site-skeleton-block site-skeleton-image h-56"></span><span class="site-skeleton-block site-skeleton-line site-skeleton-line-medium"></span><span class="site-skeleton-block site-skeleton-line site-skeleton-line-long"></span><span class="site-skeleton-block site-skeleton-line site-skeleton-line-long"></span></div>
                    <?php endfor; ?>
                </div>
                <?php foreach ($programs as $program): ?>
                    <div data-aos="fade-up" class="bg-white border border-slate-200/80 rounded-[18px] overflow-hidden hover:scale-[1.02] transition-all duration-300 flex flex-col justify-between group shadow-sm">
                        
                        <!-- Program Image Banner -->
                        <div class="relative h-56 bg-[#f8fafc] overflow-hidden border-b border-slate-200/80">
                            <?php if (!empty($program['image']) && resolve_upload_path((string)$program['image']) !== null): ?>
                                <img loading="lazy" decoding="async" src="<?php echo h($base_url . ltrim($program['image'], '/')); ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500 shadow-apple-product" alt="<?php echo h($program['title']); ?>">
                            <?php else: ?>
                                <!-- Premium fallback -->
                                <div class="w-full h-full bg-[#f8fafc] flex items-center justify-center p-6 relative">
                                    <div class="text-center space-y-2 z-10">
                                        <span class="iconify text-[#0066ff] text-5xl mx-auto" data-icon="solar:notebook-bold"></span>
                                        <div class="text-[#7a7a7a] text-[10px] font-mono tracking-widest uppercase">Academy Track</div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Live seats / status badge -->
                            <div class="absolute top-3 left-3 flex flex-col gap-1.5 z-20">
                                <?php
                                $count_stmt = lms_db()->prepare("SELECT COUNT(*) FROM learning_applications WHERE program_id = ? AND status IN ('pending', 'reviewed', 'accepted')");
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
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-rose-50 text-rose-600 border border-rose-200 shadow-sm">Applications Closed</span>
                                <?php elseif ($remaining_seats === 0): $is_closed = true; ?>
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-rose-50 text-rose-600 border border-rose-200 shadow-sm">Seats Full</span>
                                <?php elseif ($remaining_seats <= 5): ?>
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-50 text-amber-600 border border-amber-200 shadow-sm animate-pulse">Only <?php echo $remaining_seats; ?> Seats Left!</span>
                                <?php else: ?>
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-emerald-50 text-emerald-600 border border-emerald-200 shadow-sm"><?php echo $remaining_seats; ?> Seats Available</span>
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
                                <h3 class="font-display font-semibold text-xl text-[#1d1d1f] tracking-apple-tight leading-snug group-hover:text-[#0066ff] transition-colors"><?php echo h($program['title']); ?></h3>
                                <p class="text-[#7a7a7a] text-xs sm:text-sm font-normal leading-relaxed">
                                    <?php echo h($program['description']); ?>
                                </p>
                            </div>

                            <div class="pt-4 border-t border-slate-200/80 flex flex-wrap gap-y-2 justify-between items-center">
                                <div class="flex flex-col gap-1">
                                    <div class="flex items-center gap-1.5 text-xs text-[#7a7a7a]">
                                        <span class="iconify text-sm text-[#0066ff]" data-icon="solar:clock-circle-bold"></span>
                                        <span>Duration: <strong class="font-semibold text-[#1d1d1f]"><?php echo h($program['duration']); ?></strong></span>
                                    </div>
                                    <div class="flex items-center gap-1.5 text-xs text-[#7a7a7a]">
                                        <span class="iconify text-sm text-[#10e36c]" data-icon="solar:tag-price-bold"></span>
                                        <span>Fee: 
                                            <?php if ($has_active_discount): ?>
                                                <strong class="font-semibold text-emerald-600"><?php echo number_format($program['discounted_price'], 2); ?> PKR</strong>
                                                <span class="text-[10px] text-slate-400 line-through ml-1"><?php echo number_format($program['original_price'], 2); ?> PKR</span>
                                            <?php else: ?>
                                                <strong class="font-semibold text-[#1d1d1f]"><?php echo number_format($program['original_price'], 2); ?> PKR</strong>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <?php if ($program['last_date']): ?>
                                        <div class="flex items-center gap-1.5 text-[10px] text-slate-450 mt-0.5">
                                            <span class="iconify text-xs text-[#0066ff]" data-icon="solar:calendar-bold"></span>
                                            <span>Apply by: <strong class="font-semibold"><?php echo date('Y-m-d', strtotime($program['last_date'])); ?></strong></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($is_closed): ?>
                                    <button disabled class="bg-slate-100 text-slate-400 font-semibold px-4 py-1.5 rounded-full text-xs cursor-not-allowed shadow-none">Closed</button>
                                <?php else: ?>
                                    <button onclick="openApplyModal(<?php echo (int)$program['id']; ?>)" class="bg-[#0066ff] hover:bg-[#0052cc] text-white font-semibold px-4 py-1.5 rounded-full text-xs transition-all active-scale cursor-pointer">Apply Now</button>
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
    <div data-aos="fade-up" class="bg-white border border-slate-200/80 p-8 rounded-[18px] max-w-lg w-full relative shadow-apple-product flex flex-col max-h-[90vh]">
        
        <!-- Close button icon -->
        <button onclick="closeApplyModal()" class="absolute top-4 right-4 w-8 h-8 rounded-full hover:bg-slate-100 flex items-center justify-center text-[#7a7a7a] cursor-pointer z-10">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="text-center space-y-2 mb-4 shrink-0">
            <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] block">Enrollment Application</span>
            <h3 class="font-display font-semibold text-2xl text-[#1d1d1f] tracking-apple-tight" id="modal-title">Academy Application</h3>
            <p class="text-xs text-[#7a7a7a] font-normal" id="modal-subtitle">Step 1: Tell us about your background and coding career goals.</p>
        </div>

        <!-- AJAX step 1 error display box -->
        <div id="step-1-error" class="hidden mb-4 p-3 bg-red-100 border border-red-200 text-red-700 text-xs rounded-xl text-center"></div>

        <form id="learning-application-form" method="POST" action="" enctype="multipart/form-data" class="space-y-4 pt-2 overflow-y-auto pr-2 flex-1 scrollbar-thin">
            <input type="hidden" name="apply_learning_verify" value="1">
            <input type="hidden" name="csrf_token" id="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <!-- STEP 1 CONTAINER -->
            <div id="step-1-container" class="space-y-4">
                <!-- Full Name field -->
                <div class="space-y-1">
                    <label for="apply-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Full Name <span class="text-red-500">*</span></label>
                    <input type="text" id="apply-name" name="name" class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 bg-white shadow-sm text-sm outline-none text-[#1d1d1f] focus:border-blue-600 focus:ring-4 focus:ring-blue-100 transition-all placeholder:text-[#7a7a7a]" placeholder="Enter name" required value="<?php echo isset($_POST['name']) ? h($_POST['name']) : ''; ?>">
                </div>
                
                <!-- Email field -->
                <div class="space-y-1">
                    <label for="apply-email" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Email Address <span class="text-red-500">*</span></label>
                    <input type="email" id="apply-email" name="email" class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 bg-white shadow-sm text-sm outline-none text-[#1d1d1f] focus:border-blue-600 focus:ring-4 focus:ring-blue-100 transition-all placeholder:text-[#7a7a7a]" placeholder="Enter email" required value="<?php echo isset($_POST['email']) ? h($_POST['email']) : ''; ?>">
                </div>

                <div class="space-y-1">
                    <label for="apply-mobile" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Mobile Number <span class="text-red-500">*</span></label>
                    <input type="tel" id="apply-mobile" name="mobile" autocomplete="tel" inputmode="numeric" pattern="[1-9][0-9]{7,14}" title="Enter country code and mobile number using digits only, for example 923001234567" class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 bg-white shadow-sm text-sm outline-none text-[#1d1d1f] focus:border-blue-600 focus:ring-4 focus:ring-blue-100 transition-all" placeholder="923001234567" required>
                    <p class="text-[10px] text-slate-500">Use country code and digits only, for example 923001234567.</p>
                </div>

                <!-- Program Selector dropdown -->
                <div class="space-y-1">
                    <label for="apply-program-select" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Learning Course <span class="text-red-500">*</span></label>
                    <div class="relative">
                    <select id="apply-program-select" name="program_id" class="appearance-none w-full px-4 pr-11 py-3 rounded-2xl border border-slate-200 bg-white text-sm font-medium outline-none text-[#1d1d1f] focus:border-[#0066ff] focus:ring-4 focus:ring-blue-100 transition-all shadow-sm" required>
                        <option value="" disabled selected>Select an open course</option>
                        <?php foreach ($open_programs as $prog):
                            $active_price = $prog['original_price'];
                            if (!empty($prog['discount_end_time']) && strtotime($prog['discount_end_time']) > time() && $prog['discounted_price'] > 0 && $prog['discounted_price'] < $prog['original_price']) {
                                $active_price = $prog['discounted_price'];
                            }
                        ?>
                            <option value="<?php echo (int)$prog['id']; ?>"><?php echo h($prog['title']); ?> · <?php echo number_format($active_price, 2); ?> PKR</option>
                        <?php endforeach; ?>
                    </select>
                    <span class="iconify pointer-events-none absolute right-4 top-1/2 -translate-y-1/2 text-blue-600" data-icon="solar:alt-arrow-down-linear"></span>
                    </div>
                    <?php if (!$open_programs): ?><p class="text-xs text-amber-700">No courses are currently accepting applications.</p><?php endif; ?>
                </div>

                <!-- Statement / Cover Letter text box -->
                <div class="space-y-1">
                    <label for="apply-cover" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Statement of Purpose / Cover Letter <span class="normal-case tracking-normal font-normal">(optional)</span></label>
                    <textarea id="apply-cover" name="cover_letter" rows="4" maxlength="10000" class="w-full px-4 py-3 rounded-xl border border-slate-200/80 bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-blue-600 focus:ring-4 focus:ring-blue-100 transition-all placeholder:text-[#7a7a7a]" placeholder="Tell us why you want to join..."><?php echo isset($_POST['cover_letter']) ? h($_POST['cover_letter']) : ''; ?></textarea>
                </div>

                <fieldset class="space-y-2">
                    <legend class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Send verification code via <span class="text-red-500">*</span></legend>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-3 text-xs font-semibold cursor-pointer hover:border-blue-400"><input type="radio" name="verification_channel" value="email" checked class="accent-blue-600"> Email</label>
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-3 text-xs font-semibold cursor-pointer hover:border-blue-400"><input type="radio" name="verification_channel" value="whatsapp" class="accent-blue-600"> WhatsApp</label>
                        <label class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-3 text-xs font-semibold cursor-pointer hover:border-blue-400"><input type="radio" name="verification_channel" value="both" class="accent-blue-600"> Both</label>
                    </div>
                </fieldset>

                <?php if (is_recaptcha_enabled('learning')): ?>
                <!-- Google reCAPTCHA widget -->
                <div class="py-2 flex justify-center">
                    <div class="g-recaptcha" id="modal-g-recaptcha" data-sitekey="<?php echo h(get_recaptcha_site_key()); ?>"></div>
                </div>
                <?php endif; ?>

                <button type="button" id="next-btn" onclick="goToStep2()" class="bg-[#0066ff] hover:bg-[#0052cc] text-white font-semibold w-full py-3.5 rounded-full transition-all active-scale mt-2 text-sm cursor-pointer shadow-sm flex items-center justify-center gap-2">
                    <span>Next: Verify contact</span>
                    <span class="iconify" data-icon="solar:arrow-right-bold"></span>
                </button>
            </div>

            <!-- STEP 2 CONTAINER (Initially Hidden) -->
            <div id="step-2-container" class="hidden space-y-4">
                <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] block">Verify your contact details</span>
                <?php foreach (['email' => 'Email', 'whatsapp' => 'WhatsApp'] as $kind => $label): ?>
                <div id="<?php echo $kind; ?>-code-group" class="hidden space-y-2 rounded-2xl border border-blue-100 bg-blue-50/40 p-4">
                    <label class="block text-xs font-semibold text-slate-800"><?php echo $label; ?> code <span class="text-red-500">*</span></label>
                    <div class="flex justify-center gap-2" data-otp-group="<?php echo $kind; ?>">
                        <?php for ($digit = 0; $digit < 6; $digit++): ?><input type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="1" aria-label="<?php echo $label; ?> digit <?php echo $digit + 1; ?>" class="otp-digit w-10 h-12 sm:w-12 rounded-xl border border-slate-200 bg-white text-center text-lg font-bold text-slate-900 focus:border-blue-600 focus:ring-2 focus:ring-blue-100 outline-none"><?php endfor; ?>
                    </div>
                    <p class="text-[10px] text-slate-500">Enter the six digit code sent to your <?php echo strtolower($label); ?>.</p>
                </div>
                <?php endforeach; ?>

                <div class="flex gap-3 pt-2">
                    <div class="text-center space-y-1 w-full">
                        <button type="button" id="resend-code-btn" onclick="resendLearningCodes()" disabled class="text-xs font-semibold text-blue-600 disabled:text-slate-400 disabled:cursor-not-allowed hover:underline">Resend code in 30s</button>
                        <p class="text-[10px] text-slate-500">You can request a new code every 30 seconds.</p>
                    </div>
                </div>
                <div class="flex gap-3 pt-2">
                    <button type="button" onclick="backToStep1()" class="bg-gray-500 hover:bg-gray-600 text-white font-semibold py-3.5 px-4 rounded-full transition-all active-scale text-sm cursor-pointer w-1/3 flex items-center justify-center gap-1">
                        <span class="iconify" data-icon="solar:arrow-left-bold"></span>
                        <span>Back</span>
                    </button>
                    <button type="button" id="step-2-next-btn" onclick="verifyAndGoToStep3()" class="bg-[#0066ff] hover:bg-[#0052cc] text-white font-semibold py-3.5 px-4 rounded-full transition-all active-scale text-sm cursor-pointer flex-1 flex items-center justify-center gap-1">
                        <span>Next: Select Payment</span>
                        <span class="iconify" data-icon="solar:arrow-right-bold"></span>
                    </button>
                </div>
            </div>

            <!-- STEP 3 CONTAINER (Payment Option - Initially Hidden) -->
            <div id="step-3-container" class="hidden space-y-4">
                <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] block">Choose Payment Method</span>
                
                <!-- Price Display Box -->
                <div class="bg-indigo-50 p-4 rounded-xl border border-indigo-250 text-left space-y-1">
                    <div class="flex justify-between items-center text-xs text-[#1d1d1f]">
                        <span>Actual Course Fee:</span>
                        <span id="step-3-original-price" class="font-semibold line-through"></span>
                    </div>
                    <div class="flex justify-between items-center text-sm font-bold">
                        <span>Discounted/Final Price:</span>
                        <span class="text-emerald-600"><span id="step-3-discounted-price"></span> PKR</span>
                    </div>
                </div>

                <!-- Payment Method Radios -->
                <div class="space-y-2">
                    <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Select Payment Method <span class="text-red-500">*</span></label>
                    <div class="grid grid-cols-1 gap-2">
                        <!-- Bank Transfer Radio Option -->
                        <label class="flex items-center gap-3 p-3.5 rounded-xl border border-[#0066cc] bg-[#0066ff]/5 cursor-pointer transition-all">
                            <input type="radio" name="payment_method" value="bank" checked class="w-4 h-4 text-[#0066ff] focus:ring-[#0066cc] accent-[#0066cc]">
                            <div class="text-left">
                                <span class="block text-xs font-bold text-[#1d1d1f]">Bank Account Transfer / Deposit</span>
                                <span class="block text-[10px] text-[#7a7a7a] mt-0.5">Upload bank receipt screenshot or deposit slip proof.</span>
                            </div>
                        </label>
                        <!-- Gateway Radio Option (Disabled) -->
                        <label class="flex items-center gap-3 p-3.5 rounded-xl border border-dashed border-slate-200/80 opacity-60 cursor-not-allowed transition-all">
                            <input type="radio" name="payment_method" value="gateway" disabled class="w-4 h-4 text-slate-400 accent-slate-400">
                            <div class="text-left">
                                <span class="block text-xs font-bold text-[#7a7a7a]">Online Card Payment (Visa, Mastercard, Stripe)</span>
                                <span class="block text-[10px] text-amber-600 mt-0.5">Offline / Coming Soon.</span>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Bank Transfer Account Details Info Box -->
                <div id="bank-transfer-details-box" class="bg-[#fafafc] p-4 rounded-xl border border-slate-200/80 space-y-2 text-left">
                    <span class="text-[9px] font-bold text-[#7a7a7a] uppercase tracking-wider block">Company Bank Account Details</span>
                    <div id="step-3-bank-details" class="text-xs text-[#1d1d1f] font-mono whitespace-pre-wrap leading-relaxed"></div>
                </div>
                
                <!-- Payment Receipt Upload Screenshot Field -->
                <div id="payment-screenshot-box" class="space-y-1">
                    <label for="screenshot" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Upload Payment Screenshot / Proof <span class="text-red-500">*</span></label>
                    <label for="screenshot" class="flex flex-col items-center gap-2 rounded-2xl border-2 border-dashed border-blue-200 bg-blue-50/50 p-5 text-center cursor-pointer hover:border-blue-500 hover:bg-blue-50 transition-colors focus-within:ring-4 focus-within:ring-blue-100">
                        <span class="iconify text-2xl text-blue-600" data-icon="solar:cloud-upload-bold"></span>
                        <span id="screenshot-file-name" class="text-xs font-semibold text-slate-700">Choose payment proof</span>
                        <span class="text-[10px] text-slate-500">JPG, PNG or PDF · up to 5 MB</span>
                        <input type="file" id="screenshot" name="screenshot" accept="image/jpeg,image/png,application/pdf" class="sr-only">
                    </label>
                </div>

                <!-- Submit / Back buttons -->
                <div class="flex gap-3 pt-2">
                    <button type="button" onclick="backToStep2()" class="bg-gray-500 hover:bg-gray-600 text-white font-semibold py-3.5 px-4 rounded-full transition-all active-scale text-sm cursor-pointer w-1/3 flex items-center justify-center gap-1">
                        <span class="iconify" data-icon="solar:arrow-left-bold"></span>
                        <span>Back</span>
                    </button>
                    <button type="submit" class="bg-green-500 hover:bg-green-600 text-white font-semibold py-3.5 px-4 rounded-full transition-all active-scale text-sm cursor-pointer flex-1">
                        Submit Application
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
function openApplyModal(programId) {
    const modal = document.getElementById("apply-modal");
    const select = document.getElementById("apply-program-select");
    if (modal && select && [...select.options].some(option => option.value === String(programId))) {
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

function showLearningStep(step) {
    for (let i = 1; i <= 3; i++) document.getElementById("step-" + i + "-container").classList.toggle("hidden", i !== step);
    document.getElementById("screenshot").required = step === 3;
    document.getElementById("modal-subtitle").innerText = [
        "", "Step 1: Your details and preferred verification method.",
        "Step 2: Enter the code sent to your selected contact method.",
        "Step 3: Transfer the course fee and upload proof of payment."
    ][step];
    document.getElementById("step-1-error").classList.add("hidden");
}
function backToStep1() { showLearningStep(1); }
function backToStep2() { showLearningStep(2); }
function learningError(message) {
    const box = document.getElementById("step-1-error");
    box.textContent = message;
    box.classList.remove("hidden");
}
function learningCode(kind) {
    return [...document.querySelectorAll('[data-otp-group="' + kind + '"] .otp-digit')].map(input => input.value).join("");
}
function learningBusy(button, busy, label) {
    button.disabled = busy;
    button.textContent = busy ? label : button.dataset.label;
}
let learningResendTimer;
function startLearningResendTimer(seconds = 30) {
    const button = document.getElementById('resend-code-btn');
    clearInterval(learningResendTimer);
    let remaining = seconds;
    const update = () => {
        button.disabled = remaining > 0;
        button.textContent = remaining > 0 ? `Resend code in ${remaining}s` : 'Resend verification code';
    };
    update();
    learningResendTimer = setInterval(() => {
        remaining--;
        update();
        if (remaining <= 0) clearInterval(learningResendTimer);
    }, 1000);
}
async function resendLearningCodes() {
    const button = document.getElementById('resend-code-btn');
    button.disabled = true;
    button.textContent = 'Sending…';
    const data = new FormData();
    data.set('action', 'resend_code');
    data.set('csrf_token', document.getElementById('csrf_token').value);
    try {
        const response = await fetch(window.location.href, { method: 'POST', body: data });
        if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('The server returned an invalid response. Refresh and try again.');
        const result = await response.json();
        if (!result.success) {
            if (result.retry_after) startLearningResendTimer(result.retry_after);
            throw new Error(result.message || 'Could not resend the code.');
        }
        document.querySelectorAll('.otp-digit').forEach(input => input.value = '');
        startLearningResendTimer();
    } catch (error) {
        learningError(error.message || 'Could not resend the code.');
        if (!button.textContent.includes(' in ')) { button.disabled = false; button.textContent = 'Resend verification code'; }
    }
}
document.getElementById('screenshot').addEventListener('change', function () {
    document.getElementById('screenshot-file-name').textContent = this.files?.[0]?.name || 'Choose payment proof';
});
document.querySelectorAll('[data-otp-group]').forEach(group => {
    const inputs = [...group.querySelectorAll('.otp-digit')];
    inputs.forEach((input, index) => {
        input.addEventListener('input', () => {
            input.value = input.value.replace(/\D/g, '').slice(-1);
            if (input.value && index < 5) inputs[index + 1].focus();
        });
        input.addEventListener('keydown', event => {
            if (event.key === 'Backspace' && !input.value && index > 0) inputs[index - 1].focus();
            if (event.key === 'ArrowLeft' && index > 0) inputs[index - 1].focus();
            if (event.key === 'ArrowRight' && index < 5) inputs[index + 1].focus();
        });
        input.addEventListener('paste', event => {
            const digits = (event.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 6);
            if (!digits) return;
            event.preventDefault();
            digits.split('').forEach((digit, offset) => { if (inputs[index + offset]) inputs[index + offset].value = digit; });
            inputs[Math.min(index + digits.length, 5)].focus();
        });
    });
});
async function goToStep2() {
    const form = document.getElementById("learning-application-form");
    const channel = form.querySelector('input[name="verification_channel"]:checked')?.value;
    const name = document.getElementById("apply-name");
    const email = document.getElementById("apply-email");
    const mobile = document.getElementById("apply-mobile");
    const program = document.getElementById("apply-program-select");
    if (!name.reportValidity() || !email.reportValidity() || !mobile.reportValidity() || !program.reportValidity()) return;
    if (!/^[1-9][0-9]{7,14}$/.test(mobile.value)) {
        learningError("Enter your mobile number with country code, for example 923001234567."); return;
    }
    let recaptcha = "";
    if (typeof grecaptcha !== 'undefined') recaptcha = grecaptcha.getResponse();
    if (<?php echo is_recaptcha_enabled('learning') ? 'true' : 'false'; ?> && !recaptcha) {
        learningError("Complete the reCAPTCHA verification."); return;
    }
    const button = document.getElementById("next-btn");
    button.dataset.label ||= button.textContent;
    learningBusy(button, true, "Sending codes…");
    const data = new FormData(form);
    data.set("action", "send_code");
    data.set("verification_channel", channel);
    data.set("g-recaptcha-response", recaptcha);
    try {
        const response = await fetch(window.location.href, { method: "POST", body: data });
        if (!response.headers.get("content-type")?.includes("application/json")) throw new Error("The server returned an invalid response. Refresh and try again.");
        const result = await response.json();
        if (!result.success) throw new Error(result.message || "Unable to send codes.");
        appOriginalPrice = result.original_price;
        appDiscountedPrice = result.discounted_price;
        appHasDiscount = result.has_discount;
        appBankDetails = result.bank_details;
        for (const kind of ["email", "whatsapp"]) {
            document.getElementById(kind + "-code-group").classList.toggle("hidden", channel !== kind && channel !== "both");
            document.querySelectorAll('[data-otp-group="' + kind + '"] .otp-digit').forEach(input => input.value = "");
        }
        showLearningStep(2);
        startLearningResendTimer();
        document.querySelector('#step-2-container > div:not(.hidden) .otp-digit')?.focus();
    } catch (error) {
        learningError(error.message || "Connection lost. Please try again.");
        if (typeof grecaptcha !== 'undefined') grecaptcha.reset();
    } finally { learningBusy(button, false); }
}
async function verifyAndGoToStep3() {
    const channel = document.querySelector('input[name="verification_channel"]:checked').value;
    const emailCode = learningCode("email"), whatsappCode = learningCode("whatsapp");
    if ((channel !== "whatsapp" && !/^\d{6}$/.test(emailCode)) || (channel !== "email" && !/^\d{6}$/.test(whatsappCode))) {
        learningError("Enter each six digit verification code."); return;
    }
    const button = document.getElementById("step-2-next-btn");
    button.dataset.label ||= button.textContent;
    learningBusy(button, true, "Verifying…");
    const data = new FormData();
    data.set("action", "verify_code");
    data.set("csrf_token", document.getElementById("csrf_token").value);
    data.set("email_code", emailCode);
    data.set("whatsapp_code", whatsappCode);
    try {
        const response = await fetch(window.location.href, { method: "POST", body: data });
        if (!response.headers.get("content-type")?.includes("application/json")) throw new Error("The server returned an invalid response. Refresh and try again.");
        const result = await response.json();
        if (!result.success) throw new Error(result.message || "Codes could not be verified.");
        document.getElementById("step-3-bank-details").textContent = appBankDetails;
        document.getElementById("step-3-discounted-price").textContent = appDiscountedPrice;
        const original = document.getElementById("step-3-original-price");
        original.textContent = appOriginalPrice + " PKR";
        original.parentElement.classList.toggle("hidden", !appHasDiscount);
        showLearningStep(3);
    } catch (error) { learningError(error.message || "Connection lost. Please try again."); }
    finally { learningBusy(button, false); }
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




<?php include dirname(__DIR__) . '/assets/php/footer.php'; ?>
