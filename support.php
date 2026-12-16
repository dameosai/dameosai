<?php
/**
 * Dameosai - Support Tickets Portal
 */
require_once 'db/config.php';

// Run auto-close ticket cleanup: auto-close replied tickets older than 24 hours
try {
    $pdo->exec("UPDATE support_tickets SET status = 'closed', updated_at = CURRENT_TIMESTAMP WHERE status = 'replied' AND updated_at < NOW() - INTERVAL 1 DAY");
} catch (PDOException $e) {
    // Fail silently
}

$page_title = "Customer Support Portal";
include 'assets/php/header.php';
?>
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php

$error_message = '';
$success_message = '';
$success_ticket_id = '';
$searched_ticket = null;
$search_ticket_id = trim($_REQUEST['search_id'] ?? '');

$tab = $_GET['tab'] ?? 'file';
if (!empty($search_ticket_id)) {
    $tab = 'track';
}

function generate_support_ticket_id() {
    $chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $random = '';
    for ($i = 0; $i < 6; $i++) {
        $random .= $chars[rand(0, strlen($chars) - 1)];
    }
    return 'dev' . $random;
}

function generate_unique_ticket_id($pdo) {
    do {
        $ticket_id = generate_support_ticket_id();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM support_tickets WHERE ticket_id = ?");
        $stmt->execute([$ticket_id]);
        $count = $stmt->fetchColumn();
    } while ($count > 0);
    return $ticket_id;
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token check failed. Please refresh and try again.";
    } 
    // Action 1: File Ticket (with up to 5 images)
    elseif (isset($_POST['file_ticket'])) {
        if (!verify_recaptcha()) {
            $error_message = "reCAPTCHA verification failed. Please verify you are not a robot.";
        } else {
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $subject = trim($_POST['subject'] ?? '');
            $message = trim($_POST['message'] ?? '');

            if (empty($name) || empty($email) || empty($subject) || empty($message)) {
                $error_message = "All text fields are required.";
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error_message = "Please enter a valid email address.";
            } else {
                // Handle file attachments (max 5 images)
                $attachments = [];
                $file_count = 0;
                
                if (isset($_FILES['attachments']['name']) && is_array($_FILES['attachments']['name'])) {
                    $file_count = count(array_filter($_FILES['attachments']['name']));
                }
                
                if ($file_count > 5) {
                    $error_message = "You can upload a maximum of 5 images.";
                } else {
                    $upload_success = true;
                    if ($file_count > 0) {
                        $upload_dir = __DIR__ . '/uploads/support/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0755, true);
                        }
                        
                        $allowed_exts = ['jpg', 'jpeg', 'png'];
                        $allowed_mimes = ['image/jpeg', 'image/png', 'image/jpg'];
                        
                        for ($i = 0; $i < $file_count; $i++) {
                            if ($_FILES['attachments']['error'][$i] !== UPLOAD_ERR_OK) {
                                $error_message = "Error uploading one or more files.";
                                $upload_success = false;
                                break;
                            }
                            
                            $file_size = $_FILES['attachments']['size'][$i];
                            $file_tmp = $_FILES['attachments']['tmp_name'][$i];
                            $file_orig_name = $_FILES['attachments']['name'][$i];
                            
                            $file_info = pathinfo($file_orig_name);
                            $file_ext = strtolower($file_info['extension'] ?? '');
                            
                            // Check mime
                            $finfo = finfo_open(FILEINFO_MIME_TYPE);
                            $mime_type = finfo_file($finfo, $file_tmp);
                            finfo_close($finfo);
                            
                            if ($file_size > 2 * 1024 * 1024) {
                                $error_message = "Each attachment image size must be less than 2MB.";
                                $upload_success = false;
                                break;
                            } elseif (!in_array($file_ext, $allowed_exts) || !in_array($mime_type, $allowed_mimes)) {
                                $error_message = "Invalid file type. Only JPG, JPEG, and PNG images are accepted.";
                                $upload_success = false;
                                break;
                            }
                            
                            $new_filename = 'support_' . time() . '_' . $i . '_' . rand(100, 999) . '.' . $file_ext;
                            $dest_path = $upload_dir . $new_filename;
                            
                            if (move_uploaded_file($file_tmp, $dest_path)) {
                                $attachments[] = 'uploads/support/' . $new_filename;
                            } else {
                                $error_message = "Failed to save uploaded attachments.";
                                $upload_success = false;
                                break;
                            }
                        }
                    }
                    
                    if ($upload_success) {
                        try {
                            $ticket_id = generate_unique_ticket_id($pdo);
                            $attachments_json = !empty($attachments) ? json_encode($attachments) : null;
                            
                            $stmt = $pdo->prepare("INSERT INTO support_tickets (ticket_id, name, email, subject, message, attachments, status) VALUES (?, ?, ?, ?, ?, ?, 'open')");
                            $stmt->execute([$ticket_id, $name, $email, $subject, $message, $attachments_json]);
                            
                            $success_ticket_id = $ticket_id;
                            log_activity('system', 'Created Support Ticket', "Ticket ID: $ticket_id\nFrom: $name ($email)\nSubject: $subject");
                            
                            // Send confirmation email to user
                            $support_email = $_ENV['SMTP_USER_SUPPORT'] ?? 'support@dameosai.com';
                            $site_url = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
                            $subject_email = "Support Ticket Created - " . $ticket_id;
                            $message_body = '
                            <div style="font-family: \'Outfit\', Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 30px; border: 1px solid #e0e0e0; border-radius: 18px; background-color: #ffffff;">
                                <div style="text-align: center; margin-bottom: 25px;">
                                    <h2 style="color: #0066cc; margin: 0; font-size: 24px; font-weight: bold;">DAMEOSAI</h2>
                                    <p style="color: #7a7a7a; font-size: 12px; margin: 5px 0 0 0; text-transform: uppercase; tracking-widest: 1px;">Support Center</p>
                                </div>
                                <hr style="border: 0; border-top: 1px solid #eeeeee;">
                                <div style="margin: 25px 0; font-size: 14px; color: #333333; line-height: 1.6;">
                                    <p>Dear <strong>' . h($name) . '</strong>,</p>
                                    <p>Your support ticket has been successfully created: <strong>#' . h($ticket_id) . '</strong>.</p>
                                    <p>Our support team will review your request and get back to you shortly.</p>
                                    
                                    <p style="margin-top: 15px;"><strong>Details of your Ticket:</strong></p>
                                    <ul style="list-style-type: none; padding-left: 0; margin-top: 5px;">
                                        <li><strong>Ticket ID:</strong> ' . h($ticket_id) . '</li>
                                        <li><strong>Subject:</strong> ' . h($subject) . '</li>
                                        <li><strong>Status:</strong> <span style="color: #0066cc; font-weight: bold;">OPEN</span></li>
                                    </ul>
                                    
                                    <p style="margin-top: 25px;">You can track the progress of your ticket and respond to replies on our support portal:</p>
                                    <div style="text-align: center; margin: 30px 0;">
                                        <a href="' . $site_url . 'support?tab=track&search_id=' . urlencode($ticket_id) . '" style="background-color: #0066cc; color: #ffffff; padding: 12px 28px; text-decoration: none; border-radius: 9999px; font-weight: bold; display: inline-block;">Track Support Ticket</a>
                                    </div>
                                </div>
                                <hr style="border: 0; border-top: 1px solid #eeeeee;">
                                <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                                    <p>Thank you for choosing Dameosai!</p>
                                </div>
                            </div>';
                            
                            $debug_out = '';
                            send_smtp_email($email, $subject_email, $message_body, $support_email, 'Dameosai Support', $debug_out);
                        } catch (Exception $ex_email) {
                            $success_ticket_id = $ticket_id;
                        }
                    }
                }
            }
        }
    }
    // Action 2: User responds to existing ticket conversation
    elseif (isset($_POST['user_ticket_reply'])) {
        $reply_message = trim($_POST['reply_message'] ?? '');
        $ticket_id = trim($_POST['search_id'] ?? '');
        
        if (empty($reply_message)) {
            $error_message = "Reply message cannot be empty.";
        } else {
            try {
                // Verify ticket exists
                $stmt = $pdo->prepare("SELECT id FROM support_tickets WHERE ticket_id = ?");
                $stmt->execute([$ticket_id]);
                $ticket = $stmt->fetch();
                
                if ($ticket) {
                    // Insert response message into support_ticket_replies
                    $ins = $pdo->prepare("INSERT INTO support_ticket_replies (ticket_id, sender, message) VALUES (?, 'user', ?)");
                    $ins->execute([$ticket_id, $reply_message]);
                    
                    // Mark ticket status as 'open' again so admin sees new replies
                    $upd = $pdo->prepare("UPDATE support_tickets SET status = 'open', updated_at = CURRENT_TIMESTAMP WHERE ticket_id = ?");
                    $upd->execute([$ticket_id]);
                    
                    $success_message = "Your reply has been added successfully.";
                    log_activity('system', 'User Replied to Support Ticket', "Ticket Tracker: $ticket_id");
                } else {
                    $error_message = "Invalid ticket reference.";
                }
            } catch (PDOException $e) {
                $error_message = "Database error. Failed to send reply.";
            }
        }
    }
    // Action 3: Reopen ticket as a new ticket carrying over last details
    elseif (isset($_POST['reopen_ticket'])) {
        $closed_id = trim($_POST['closed_ticket_id'] ?? '');
        try {
            // Fetch closed ticket details
            $stmt = $pdo->prepare("SELECT * FROM support_tickets WHERE ticket_id = ? AND status = 'closed'");
            $stmt->execute([$closed_id]);
            $old_ticket = $stmt->fetch();
            
            if ($old_ticket) {
                $new_id = generate_unique_ticket_id($pdo);
                
                $new_subject = $old_ticket['subject'];
                if (strpos($new_subject, '[Reopened]') === false) {
                    $new_subject = '[Reopened] ' . $new_subject;
                }
                
                $attachments_json = $old_ticket['attachments'];
                
                $ins = $pdo->prepare("INSERT INTO support_tickets (ticket_id, name, email, subject, message, attachments, status) VALUES (?, ?, ?, ?, ?, ?, 'open')");
                $ins->execute([$new_id, $old_ticket['name'], $old_ticket['email'], $new_subject, $old_ticket['message'], $attachments_json]);
                
                // Add initial system message log reply
                $rep_stmt = $pdo->prepare("INSERT INTO support_ticket_replies (ticket_id, sender, message) VALUES (?, 'admin', ?)");
                $rep_stmt->execute([$new_id, "System: This support ticket has been reopened from closed ticket #" . $closed_id . "."]);
                
                log_activity('system', 'Reopened Support Ticket', "Old Ticket: $closed_id\nNew Ticket: $new_id");
                
                // Send email to user
                $user_email = $old_ticket['email'];
                $user_name = $old_ticket['name'];
                $support_email = $_ENV['SMTP_USER_SUPPORT'] ?? 'support@dameosai.com';
                $site_url = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
                
                $subject_email = "Reopened Support Ticket Created - " . $new_id;
                $message_body = '
                <div style="font-family: \'Outfit\', Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 30px; border: 1px solid #e0e0e0; border-radius: 18px; background-color: #ffffff;">
                    <div style="text-align: center; margin-bottom: 25px;">
                        <h2 style="color: #0066cc; margin: 0; font-size: 24px; font-weight: bold;">DAMEOSAI</h2>
                        <p style="color: #7a7a7a; font-size: 12px; margin: 5px 0 0 0; text-transform: uppercase; tracking-widest: 1px;">Support Center</p>
                    </div>
                    <hr style="border: 0; border-top: 1px solid #eeeeee;">
                    <div style="margin: 25px 0; font-size: 14px; color: #333333; line-height: 1.6;">
                        <p>Dear <strong>' . h($user_name) . '</strong>,</p>
                        <p>Your support ticket has been successfully **reopened** as a new support ticket: <strong>#' . h($new_id) . '</strong>.</p>
                        <p>Our team has been notified and will review your request shortly.</p>
                        
                        <p style="margin-top: 15px;"><strong>Details of the Ticket:</strong></p>
                        <ul style="list-style-type: none; padding-left: 0; margin-top: 5px;">
                            <li><strong>Ticket ID:</strong> ' . h($new_id) . '</li>
                            <li><strong>Subject:</strong> ' . h($new_subject) . '</li>
                            <li><strong>Status:</strong> <span style="color: #0066cc; font-weight: bold;">OPEN</span></li>
                        </ul>
                        
                        <p style="margin-top: 25px;">You can track the progress of your ticket and respond to replies on our support portal:</p>
                        <div style="text-align: center; margin: 30px 0;">
                            <a href="' . $site_url . 'support?tab=track&search_id=' . urlencode($new_id) . '" style="background-color: #0066cc; color: #ffffff; padding: 12px 28px; text-decoration: none; border-radius: 9999px; font-weight: bold; display: inline-block;">Track Support Ticket</a>
                        </div>
                    </div>
                    <hr style="border: 0; border-top: 1px solid #eeeeee;">
                    <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                        <p>Thank you for choosing Dameosai!</p>
                    </div>
                </div>';
                
                $debug_out = '';
                send_smtp_email($user_email, $subject_email, $message_body, $support_email, 'Dameosai Support', $debug_out);
                
                $success_ticket_id = $new_id;
                $search_ticket_id = $new_id;
                $searched_ticket = null;
                $replies = [];
                $success_message = "Ticket reopened successfully as new ticket tracker #" . $new_id;
            } else {
                $error_message = "Closed ticket not found.";
            }
        } catch (Exception $e) {
            $error_message = "Failed to reopen ticket: " . $e->getMessage();
        }
    }
}

// Search Ticket status if requested
$replies = [];
if ($tab === 'track' && !empty($search_ticket_id)) {
    try {
        $search_stmt = $pdo->prepare("SELECT * FROM support_tickets WHERE ticket_id = ?");
        $search_stmt->execute([$search_ticket_id]);
        $searched_ticket = $search_stmt->fetch();
        
        if ($searched_ticket) {
            // Load replies thread
            $replies_stmt = $pdo->prepare("SELECT * FROM support_ticket_replies WHERE ticket_id = ? ORDER BY id ASC");
            $replies_stmt->execute([$search_ticket_id]);
            $replies = $replies_stmt->fetchAll();
        } else {
            $error_message = "Ticket Tracker ID not found. Verify the ID (e.g. devA89K1L) and try again.";
        }
    } catch (PDOException $e) {
        $error_message = "Database query error. Try again.";
    }
}
?>

<!-- Title Banner -->
<section class="py-20 bg-[#f5f5f7] dark:bg-[#1d1d1f] text-center border-b border-[#e0e0e0] dark:border-[#333333]">
    <div class="max-w-4xl mx-auto px-4 space-y-4">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Help & Diagnostics</span>
        <h1 class="font-display font-semibold text-4xl sm:text-5xl text-[#1d1d1f] dark:text-white tracking-apple-tight leading-tight mt-6">
            Customer Support Center
        </h1>
    </div>
</section>

<!-- Content split Section -->
<section class="py-20 bg-white dark:bg-[#1d1d1f] font-text">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-16 items-start">
            
            <!-- Left: Info Panel -->
            <div class="space-y-8">
                <div class="space-y-6">
                    <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Troubleshooting</span>
                    <h2 class="font-display font-semibold text-3xl text-[#1d1d1f] dark:text-white tracking-apple-tight">Diagnostic Support Portal</h2>
                    <p class="text-[#7a7a7a] text-sm sm:text-base font-normal leading-relaxed">
                        Encountering licence verification errors, script package issues, or hosting bugs? File a support ticket or enter your tracker ID to inspect response diagnostics asynchronously.
                    </p>
                </div>
                
                <div class="space-y-4 pt-2">
                    <div class="flex items-center gap-3.5 text-xs font-semibold text-slate-700 dark:text-slate-300">
                        <span class="w-8 h-8 rounded-full bg-indigo-50 dark:bg-indigo-950/20 text-[#0066cc] flex items-center justify-center text-sm shrink-0"><span class="iconify" data-icon="solar:shield-check-bold"></span></span>
                        <span>Asynchronous Diagnostic Tracking</span>
                    </div>
                    <div class="flex items-center gap-3.5 text-xs font-semibold text-slate-700 dark:text-slate-300">
                        <span class="w-8 h-8 rounded-full bg-indigo-50 dark:bg-indigo-950/20 text-[#0066cc] flex items-center justify-center text-sm shrink-0"><span class="iconify" data-icon="solar:clock-circle-bold"></span></span>
                        <span>24-Hour SLA Diagnostics response</span>
                    </div>
                </div>
            </div>

            <!-- Right: Support forms tab block -->
            <div class="bg-white dark:bg-[#1d1d1f] border border-[#e0e0e0] dark:border-[#333333] p-8 sm:p-10 rounded-[18px] shadow-sm space-y-6 text-left">
                
                <!-- Tab Headers -->
                <div class="flex border-b border-[#e0e0e0] dark:border-[#333333]">
                    <a href="?tab=file" class="flex-1 text-center pb-3 font-semibold text-xs uppercase tracking-wider transition-colors <?php echo $tab === 'file' ? 'border-b-2 border-[#0066cc] text-[#0066cc] dark:border-[#2997ff] dark:text-[#2997ff]' : 'text-slate-400 hover:text-slate-600 dark:hover:text-slate-200'; ?>">
                        File Support Ticket
                    </a>
                    <a href="?tab=track" class="flex-1 text-center pb-3 font-semibold text-xs uppercase tracking-wider transition-colors <?php echo $tab === 'track' ? 'border-b-2 border-[#0066cc] text-[#0066cc] dark:border-[#2997ff] dark:text-[#2997ff]' : 'text-slate-400 hover:text-slate-600 dark:hover:text-slate-200'; ?>">
                        Track Ticket Status
                    </a>
                </div>

                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-error text-xs"><?php echo h($error_message); ?></div>
                <?php endif; ?>
                
                <?php if (!empty($success_message)): ?>
                    <div class="alert alert-success text-xs"><?php echo h($success_message); ?></div>
                <?php endif; ?>

                <?php if ($tab === 'file'): ?>
                    <?php if (!empty($success_ticket_id)): ?>
                        <!-- Success Ticket Card -->
                        <div class="text-center space-y-6 py-6 animate-fade-in">
                            <div class="w-16 h-16 bg-emerald-50 dark:bg-emerald-950/20 text-emerald-600 dark:text-emerald-455 rounded-full flex items-center justify-center text-3xl mx-auto border border-emerald-100 dark:border-emerald-900/50">
                                <span class="iconify" data-icon="solar:check-circle-bold"></span>
                            </div>
                            
                            <div class="space-y-2">
                                <h3 class="font-display font-semibold text-2xl text-[#1d1d1f] dark:text-white">Ticket Filed Successfully!</h3>
                                <p class="text-xs text-[#7a7a7a] max-w-sm mx-auto leading-relaxed">
                                    Your support request has been catalogued. Please save your Support Ticket ID below to track queries:
                                </p>
                            </div>
                            
                            <!-- Monospace Tracker Box -->
                            <div class="bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl p-4 flex items-center justify-between gap-4 max-w-xs mx-auto">
                                <span id="support-ticket-id" class="font-mono font-bold text-lg text-[#0066cc] dark:text-[#2997ff] select-all"><?php echo h($success_ticket_id); ?></span>
                                <button onclick="copyTicketId()" type="button" class="text-slate-400 hover:text-slate-650 dark:hover:text-slate-200 transition-colors p-1 cursor-pointer" title="Copy Ticket ID">
                                    <span id="copy-icon" class="iconify text-lg" data-icon="solar:copy-bold"></span>
                                </button>
                            </div>
                            
                            <p class="text-[10px] text-slate-400">Our engineering representatives will review details and reply. Retrieve your status by clicking on the Track Status tab.</p>
                            <div class="flex gap-3 justify-center pt-2">
                                <a href="support?tab=file" class="bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:hover:bg-slate-750 dark:text-slate-300 font-bold px-4 py-2.5 rounded-full text-[10px] uppercase tracking-wider transition-all active-scale">File Another</a>
                                <a href="support?tab=track&search_id=<?php echo urlencode($success_ticket_id); ?>" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-bold px-4 py-2.5 rounded-full text-[10px] uppercase tracking-wider transition-all active-scale">Track Live Status</a>
                            </div>
                        </div>
                        
                        <script>
                        function copyTicketId() {
                            const idEl = document.getElementById('support-ticket-id');
                            const copyIcon = document.getElementById('copy-icon');
                            if (idEl) {
                                navigator.clipboard.writeText(idEl.textContent).then(() => {
                                    copyIcon.setAttribute('data-icon', 'solar:check-circle-bold');
                                    copyIcon.classList.add('text-emerald-500');
                                    setTimeout(() => {
                                        copyIcon.setAttribute('data-icon', 'solar:copy-bold');
                                        copyIcon.classList.remove('text-emerald-500');
                                    }, 2000);
                                });
                            }
                        }
                        </script>
                    <?php else: ?>
                        <!-- Ticket Submit form -->
                        <div class="text-left">
                            <h3 class="font-display font-semibold text-lg text-[#1d1d1f] dark:text-white tracking-apple-tight">File Support Ticket</h3>
                            <p class="text-[#7a7a7a] text-xs font-normal mt-1">Please provide accurate description details for bug replication.</p>
                        </div>

                        <form id="support-ticket-form" method="POST" action="" enctype="multipart/form-data" class="space-y-4">
                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                            <input type="hidden" name="file_ticket" value="1">
                            
                            <div class="space-y-1">
                                <label for="ticket-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Full Name</label>
                                <input type="text" id="ticket-name" name="name" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a] <?php echo $current_user ? 'bg-slate-100 dark:bg-slate-800/60 cursor-not-allowed' : ''; ?>" placeholder="Enter name" required value="<?php echo $current_user ? h($current_user['name']) : ''; ?>" <?php echo $current_user ? 'readonly' : ''; ?> autocomplete="name">
                            </div>

                            <div class="space-y-1">
                                <label for="ticket-email" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Email Address</label>
                                <input type="email" id="ticket-email" name="email" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a] <?php echo $current_user ? 'bg-slate-100 dark:bg-slate-800/60 cursor-not-allowed' : ''; ?>" placeholder="Enter email" required value="<?php echo $current_user ? h($current_user['email']) : ''; ?>" <?php echo $current_user ? 'readonly' : ''; ?> autocomplete="email">
                            </div>

                            <div class="space-y-1">
                                <label for="ticket-subject" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Subject Title</label>
                                <input type="text" id="ticket-subject" name="subject" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="e.g. Licensing activation error" required autocomplete="off">
                            </div>

                            <div class="space-y-1">
                                <label for="ticket-body" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Diagnostic Message</label>
                                <textarea id="ticket-body" name="message" rows="4" class="w-full px-4 py-3 rounded-xl border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Detail system errors, host setup, replication steps..." required></textarea>
                            </div>

                            <!-- Multi-image Upload input -->
                            <div class="space-y-1">
                                <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Upload Screenshots / Images (Max 5)</label>
                                <input type="file" name="attachments[]" multiple accept="image/*" class="w-full text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-[#0066cc] dark:file:bg-indigo-950/20 dark:file:text-[#2997ff] hover:file:bg-indigo-100 cursor-pointer">
                                <p class="text-[9px] text-slate-400">JPG, JPEG, PNG (Max 2MB per image, up to 5 images total)</p>
                            </div>

                            <div class="py-1 flex justify-center">
                                <div class="g-recaptcha" data-sitekey="<?php echo $_ENV['RECAPTCHA_SITE_KEY'] ?? '6LerPzAtAAAAAD_-iLk1Ntbvwf3xnXMES8sJseFr'; ?>"></div>
                            </div>

                            <button type="submit" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold w-full py-3.5 rounded-full transition-all active-scale mt-1 text-sm cursor-pointer shadow-sm">File Support Ticket</button>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <!-- Ticket Search & Tracking Status view -->
                    <div class="space-y-6">
                        <div class="text-left">
                            <h3 class="font-display font-semibold text-lg text-[#1d1d1f] dark:text-white tracking-apple-tight">Track Ticket Response</h3>
                            <p class="text-[#7a7a7a] text-xs font-normal mt-1">Enter your unique 9-character tracker ID to see replies.</p>
                        </div>

                        <!-- Search Form -->
                        <form method="GET" action="" class="flex gap-2">
                            <input type="hidden" name="tab" value="track">
                            <input type="text" name="search_id" required placeholder="e.g. devA89K1L" value="<?php echo h($search_ticket_id); ?>"
                                class="flex-grow px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] font-mono transition-colors placeholder:text-[#7a7a7a]">
                            <button type="submit" class="bg-[#0066cc] hover:bg-[#0071e3] text-white px-5 py-2.5 rounded-full text-xs font-bold transition-all active-scale shadow-sm shrink-0">Search</button>
                        </form>

                        <?php if ($searched_ticket): ?>
                            <!-- Search Result Summary Card -->
                            <div class="border border-slate-200 dark:border-slate-800 rounded-2xl p-6 bg-[#fafafc] dark:bg-[#1a2336]/30 space-y-5 animate-fade-in text-xs">
                                <div class="flex justify-between items-center pb-3 border-b border-slate-100 dark:border-slate-800/40">
                                    <div>
                                        <span class="text-[#7a7a7a] uppercase font-semibold text-[10px]">Support Ticket</span>
                                        <div class="font-mono font-bold text-sm text-[#0066cc] dark:text-[#2997ff] mt-0.5"><?php echo h($searched_ticket['ticket_id']); ?></div>
                                    </div>
                                    <div>
                                        <?php if ($searched_ticket['status'] === 'open'): ?>
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[9px] font-bold uppercase bg-amber-50 text-amber-600 border border-amber-200 dark:bg-amber-950/20 dark:border-amber-900/50">
                                                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span> Open
                                            </span>
                                        <?php elseif ($searched_ticket['status'] === 'replied'): ?>
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[9px] font-bold uppercase bg-emerald-50 text-emerald-600 border border-emerald-200 dark:bg-emerald-950/20 dark:border-emerald-900/50">
                                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Replied
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[9px] font-bold uppercase bg-slate-50 text-slate-500 border border-slate-250 dark:bg-slate-800/40 dark:border-slate-800">
                                                <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span> Closed
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <span class="text-[#7a7a7a] uppercase font-semibold text-[9px]">Subject</span>
                                        <div class="font-bold text-slate-800 dark:text-slate-200 mt-0.5"><?php echo h($searched_ticket['subject']); ?></div>
                                    </div>
                                    <div>
                                        <span class="text-[#7a7a7a] uppercase font-semibold text-[9px]">Submitted Date</span>
                                        <div class="font-medium text-slate-800 dark:text-slate-200 mt-0.5 font-mono"><?php echo date('Y-m-d H:i', strtotime($searched_ticket['created_at'])); ?></div>
                                    </div>
                                </div>

                                <div class="space-y-1.5">
                                    <span class="text-[#7a7a7a] uppercase font-semibold text-[9px] block">Your Message</span>
                                    <div class="text-slate-655 dark:text-slate-350 bg-white dark:bg-[#1a2336]/40 border border-slate-100 dark:border-slate-800 rounded-xl p-3 leading-relaxed max-h-32 overflow-y-auto whitespace-pre-wrap"><?php echo h($searched_ticket['message']); ?></div>
                                    
                                    <!-- Render attachments if any -->
                                    <?php if (!empty($searched_ticket['attachments'])): ?>
                                        <?php $files = json_decode($searched_ticket['attachments'], true); ?>
                                        <?php if (is_array($files) && count($files) > 0): ?>
                                            <div class="space-y-1">
                                                <span class="text-[9px] text-slate-400 font-semibold block">Attached Screenshots:</span>
                                                <div class="flex flex-wrap gap-2 pt-1">
                                                    <?php foreach ($files as $f): ?>
                                                        <a href="<?php echo h($f); ?>" target="_blank" class="block w-12 h-12 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden hover:border-[#0066cc] dark:hover:border-[#2997ff] transition-all shrink-0">
                                                            <img src="<?php echo h($f); ?>" class="w-full h-full object-cover" alt="attachment">
                                                        </a>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>

                                <!-- Response Conversation Thread Bubble list -->
                                <div class="pt-4 border-t border-slate-100 dark:border-slate-800/40 space-y-3">
                                    <span class="text-indigo-650 dark:text-[#2997ff] uppercase font-bold text-[10px] tracking-wider block">Conversation Thread</span>
                                    
                                    <div class="space-y-3 max-h-60 overflow-y-auto pr-1">
                                        <!-- Root Message -->
                                        <div class="flex flex-col items-end space-y-0.5 max-w-[85%] ml-auto">
                                            <div class="bg-indigo-600 text-white rounded-2xl rounded-tr-none px-4 py-2.5 leading-relaxed text-xs shadow-sm whitespace-pre-wrap">
                                                <?php echo h($searched_ticket['message']); ?>
                                            </div>
                                            <span class="text-[9px] text-slate-400 font-mono pr-1"><?php echo date('H:i', strtotime($searched_ticket['created_at'])); ?> (You)</span>
                                        </div>
                                        
                                        <!-- Thread Replies -->
                                        <?php if (count($replies) > 0): ?>
                                            <?php foreach ($replies as $rep): ?>
                                                <?php if ($rep['sender'] === 'admin'): ?>
                                                    <!-- Admin bubble (aligned left) -->
                                                    <div class="flex flex-col items-start space-y-0.5 max-w-[85%] mr-auto animate-fade-in">
                                                        <div class="bg-[#e2e8f0] dark:bg-[#1f293d] text-slate-900 dark:text-slate-100 rounded-2xl rounded-tl-none px-4 py-2.5 leading-relaxed text-xs shadow-sm whitespace-pre-wrap">
                                                            <?php echo h($rep['message']); ?>
                                                        </div>
                                                        <span class="text-[9px] text-slate-450 pl-1"><?php echo date('M d H:i', strtotime($rep['created_at'])); ?> (Support Representative)</span>
                                                    </div>
                                                <?php else: ?>
                                                    <!-- User bubble (aligned right) -->
                                                    <div class="flex flex-col items-end space-y-0.5 max-w-[85%] ml-auto animate-fade-in">
                                                        <div class="bg-indigo-600 text-white rounded-2xl rounded-tr-none px-4 py-2.5 leading-relaxed text-xs shadow-sm whitespace-pre-wrap">
                                                            <?php echo h($rep['message']); ?>
                                                        </div>
                                                        <span class="text-[9px] text-slate-400 font-mono pr-1"><?php echo date('M d H:i', strtotime($rep['created_at'])); ?> (You)</span>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <div class="bg-slate-50 dark:bg-slate-800/20 border border-slate-150 dark:border-slate-800/50 text-[#7a7a7a] dark:text-slate-400 rounded-xl p-3 leading-relaxed italic text-xs">
                                                Our support team has not responds to this ticket yet. You can append details using the form below.
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if ($searched_ticket['status'] !== 'closed'): ?>
                                        <!-- User Reply form -->
                                        <form method="POST" action="" class="space-y-3 pt-3 border-t border-slate-100 dark:border-slate-800/40">
                                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                            <input type="hidden" name="user_ticket_reply" value="1">
                                            <input type="hidden" name="search_id" value="<?php echo h($searched_ticket['ticket_id']); ?>">
                                            
                                            <textarea name="reply_message" rows="3" required placeholder="Type another response..." 
                                                class="w-full bg-white dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-xs focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] dark:text-white leading-relaxed"></textarea>
                                            <button type="submit" class="bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2 rounded-xl text-[10px] font-bold uppercase tracking-wider transition-all cursor-pointer">Submit Response</button>
                                        </form>
                                    <?php else: ?>
                                        <div class="pt-4 border-t border-slate-100 dark:border-slate-800/40 space-y-3 text-center">
                                            <p class="text-xs text-slate-500 dark:text-slate-400 italic font-light">This support ticket has been closed.</p>
                                            <form method="POST" action="">
                                                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                                <input type="hidden" name="reopen_ticket" value="1">
                                                <input type="hidden" name="closed_ticket_id" value="<?php echo h($searched_ticket['ticket_id']); ?>">
                                                <button type="submit" class="bg-indigo-600 hover:bg-indigo-750 text-white px-6 py-2.5 rounded-full text-xs font-bold uppercase tracking-wider transition-all cursor-pointer shadow-md">Re-open Support Ticket</button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
</section>


<script>
  document.addEventListener('DOMContentLoaded', function () {
    if (typeof AOS !== 'undefined') { AOS.init({ duration: 700, once: true, offset: 40, easing: 'ease-out-cubic' }); }
  });
  window.addEventListener('load', function () {
    if (typeof AOS !== 'undefined') { setTimeout(function () { AOS.refreshHard(); }, 350); }
  });
</script>

<?php include 'assets/php/footer.php'; ?>
