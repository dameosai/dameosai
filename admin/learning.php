<?php
/**
 * Dameosai - Admin Learning Portal & Applications Manager
 */
require_once dirname(__DIR__) . '/db/config.php';
require_admin();

$error_message = '';
$success_message = '';

// Handle all actions (CRUD and Status change)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    }
    // Action 1: Update application status
    elseif (isset($_POST['update_application_status_id'])) {
        $app_id = (int)$_POST['update_application_status_id'];
        $new_status = $_POST['status'] ?? '';
        
        $allowed_statuses = ['pending', 'reviewed', 'accepted', 'rejected'];
        if (!in_array($new_status, $allowed_statuses)) {
            $error_message = "Invalid status value chosen.";
        } else {
            try {
                // Fetch application details first
                $app_stmt = $pdo->prepare("SELECT a.*, p.title AS program_title FROM learning_applications a JOIN learning_programs p ON a.program_id = p.id WHERE a.id = ?");
                $app_stmt->execute([$app_id]);
                $app_info = $app_stmt->fetch();
                
                if ($app_info) {
                    $stmt = $pdo->prepare("UPDATE learning_applications SET status = ? WHERE id = ?");
                    $stmt->execute([$new_status, $app_id]);
                    
                    $learn_email = $_ENV['SMTP_USER_LEARNING'] ?? 'learn@dameosai.com';
                    $site_url = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
                    
                    // 1. Status: Reviewed - Ask for Personal Details
                    if ($new_status === 'reviewed') {
                        $token = sha1($app_info['email'] . 'lms_details');
                        $details_url = $site_url . "learning-details?app=" . $app_id . "&token=" . $token;
                        
                        $subject_email = "Application Reviewed - Personal Details Required";
                        $message_body = '
                        <div style="font-family: \'Outfit\', Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 30px; border: 1px solid #e0e0e0; border-radius: 18px; background-color: #ffffff;">
                            <div style="text-align: center; margin-bottom: 25px;">
                                <h2 style="color: #0066cc; margin: 0; font-size: 24px; font-weight: bold;">DAMEOSAI</h2>
                                <p style="color: #7a7a7a; font-size: 12px; margin: 5px 0 0 0; text-transform: uppercase; tracking-widest: 1px;">Learning Portal</p>
                            </div>
                            <hr style="border: 0; border-top: 1px solid #eeeeee;">
                            <div style="margin: 25px 0; font-size: 14px; color: #333333; line-height: 1.6;">
                                <p>Dear <strong>' . h($app_info['name']) . '</strong>,</p>
                                <p>We are pleased to inform you that your application for the program track <strong>' . h($app_info['program_title']) . '</strong> has been **reviewed**.</p>
                                <p>To finalize your academic onboarding, our coordinators require additional personal credentials. Please click the link below to securely submit your details:</p>
                                
                                <div style="text-align: center; margin: 30px 0;">
                                    <a href="' . $details_url . '" style="background-color: #0066cc; color: #ffffff; padding: 12px 28px; text-decoration: none; border-radius: 9999px; font-weight: bold; display: inline-block;">Submit Personal Details</a>
                                </div>
                                
                                <p style="font-size: 12px; color: #7a7a7a; margin-top: 15px;">You will need to provide: First name, last name, date of birth, residential/permanent addresses, CNIC, and father/guardian name.</p>
                            </div>
                            <hr style="border: 0; border-top: 1px solid #eeeeee;">
                            <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                                <p>Thank you for choosing Dameosai!</p>
                            </div>
                        </div>';
                        
                        $debug_out = '';
                        send_smtp_email($app_info['email'], $subject_email, $message_body, $learn_email, 'Dameosai Learning', $debug_out);
                    }
                    // 2. Status: Accepted - Auto-generate credentials & Send Approval email
                    elseif ($new_status === 'accepted') {
                        // Use student's original email from application instead of creating a new one
                        $lms_email = $app_info['email'];
                        
                        // Generate 8-character random password containing upper, lower, special char, and number
                        $uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
                        $lowercase = 'abcdefghijklmnopqrstuvwxyz';
                        $numbers = '0123456789';
                        $special = '!@#$%^&*()_+-=[]{}|;:,.<>?';

                        $password_chars = [];
                        $password_chars[] = $uppercase[rand(0, strlen($uppercase) - 1)];
                        $password_chars[] = $lowercase[rand(0, strlen($lowercase) - 1)];
                        $password_chars[] = $numbers[rand(0, strlen($numbers) - 1)];
                        $password_chars[] = $special[rand(0, strlen($special) - 1)];

                        $all_chars = $uppercase . $lowercase . $numbers . $special;
                        for ($i = 0; $i < 4; $i++) {
                            $password_chars[] = $all_chars[rand(0, strlen($all_chars) - 1)];
                        }

                        shuffle($password_chars);
                        $lms_pass = implode('', $password_chars);
                        
                        // Save credentials to database
                        $upd_stmt = $pdo->prepare("UPDATE learning_applications SET lms_email = ?, lms_password = ? WHERE id = ?");
                        $upd_stmt->execute([$lms_email, $lms_pass, $app_id]);
                        
                        $subject_email = "Application Approved - LMS Login Credentials";
                        $message_body = '
                        <div style="font-family: \'Outfit\', Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 30px; border: 1px solid #e0e0e0; border-radius: 18px; background-color: #ffffff;">
                            <div style="text-align: center; margin-bottom: 25px;">
                                <h2 style="color: #0066cc; margin: 0; font-size: 24px; font-weight: bold;">DAMEOSAI</h2>
                                <p style="color: #7a7a7a; font-size: 12px; margin: 5px 0 0 0; text-transform: uppercase; tracking-widest: 1px;">LMS Portal</p>
                            </div>
                            <hr style="border: 0; border-top: 1px solid #eeeeee;">
                            <div style="margin: 25px 0; font-size: 14px; color: #333333; line-height: 1.6;">
                                <p>Dear <strong>' . h($app_info['name']) . '</strong>,</p>
                                <p>Congratulations! Your application for the program track <strong>' . h($app_info['program_title']) . '</strong> has been **approved**.</p>
                                <p>Your student account has been created on our LMS platform. Use the credentials below to log in:</p>
                                
                                <div style="background-color: #fafafc; border: 1px solid #e0e0e0; padding: 20px; border-radius: 12px; font-family: monospace; margin: 20px 0;">
                                    <strong style="color: #7a7a7a; font-size: 10px; text-transform: uppercase; display: block; margin-bottom: 5px;">LMS Login Coordinates</strong>
                                    <div style="font-size: 13px; color: #1d1d1f; margin-bottom: 5px;"><strong>LMS Email:</strong> ' . h($lms_email) . '</div>
                                    <div style="font-size: 13px; color: #1d1d1f;"><strong>LMS Password:</strong> ' . h($lms_pass) . '</div>
                                </div>
                                
                                <div style="text-align: center; margin: 30px 0;">
                                    <a href="https://lms.dameosai.com" style="background-color: #0066cc; color: #ffffff; padding: 12px 28px; text-decoration: none; border-radius: 9999px; font-weight: bold; display: inline-block;">Access LMS Platform</a>
                                </div>
                            </div>
                            <hr style="border: 0; border-top: 1px solid #eeeeee;">
                            <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                                <p>Thank you for choosing Dameosai!</p>
                            </div>
                        </div>';
                        
                        $debug_out = '';
                        send_smtp_email($app_info['email'], $subject_email, $message_body, $learn_email, 'Dameosai Learning', $debug_out);
                    }
                    
                    $success_message = "Application status updated successfully.";
                    log_activity('system', 'Updated Learning Application Status', "Application ID: $app_id\nStatus: $new_status");
                } else {
                    $error_message = "Application record not found.";
                }
            } catch (Exception $e) {
                $error_message = "Failed to update application status: " . $e->getMessage();
            }
        }
    }
    // Action 2: Delete student application record
    elseif (isset($_POST['delete_application_id'])) {
        $app_id = (int)$_POST['delete_application_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM learning_applications WHERE id = ?");
            $stmt->execute([$app_id]);
            $success_message = "Application record removed successfully.";
            log_activity('system', 'Deleted Learning Application', "Application ID: $app_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete application record.";
        }
    }
    // Action 3: Delete learning program track
    elseif (isset($_POST['delete_program_id'])) {
        $prog_id = (int)$_POST['delete_program_id'];
        try {
            // Delete image file from server first
            $img_stmt = $pdo->prepare("SELECT image FROM learning_programs WHERE id = ?");
            $img_stmt->execute([$prog_id]);
            $img_path = $img_stmt->fetchColumn();
            
            if ($img_path && file_exists(dirname(__DIR__) . '/' . $img_path)) {
                // Avoid deleting default seeded image paths
                if (strpos($img_path, 'project_') === false) {
                    unlink(dirname(__DIR__) . '/' . $img_path);
                }
            }

            $stmt = $pdo->prepare("DELETE FROM learning_programs WHERE id = ?");
            $stmt->execute([$prog_id]);
            $success_message = "Learning program deleted successfully.";
            log_activity('system', 'Deleted Learning Program', "Program ID: $prog_id");
            
            // Redirect to list view
            header("Location: learning?tab=programs&success=" . urlencode($success_message));
            exit;
        } catch (PDOException $e) {
            $error_message = "Failed to delete program. Ensure no active applications depend on it.";
        }
    }
    // Action 4: Save / Update learning program
    elseif (isset($_POST['save_program'])) {
        $prog_id = (int)($_POST['program_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $duration = trim($_POST['duration'] ?? '');
        $existing_image = $_POST['existing_image'] ?? '';
        $original_price = (float)($_POST['original_price'] ?? 0);
        $discounted_price = (float)($_POST['discounted_price'] ?? 0);
        $discount_end_time = !empty($_POST['discount_end_time']) ? trim($_POST['discount_end_time']) : null;
        $total_seats = (int)($_POST['total_seats'] ?? 50);
        $last_date = !empty($_POST['last_date']) ? trim($_POST['last_date']) : null;

        if (empty($title) || empty($description) || empty($duration)) {
            $error_message = "Please fill in all required fields.";
        } else {
            $image_path = $existing_image;

            // Handle program banner image upload
            if (isset($_FILES['program_image']) && $_FILES['program_image']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['program_image'];
                $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'];
                $file_info = pathinfo($file['name']);
                $file_ext = strtolower($file_info['extension'] ?? '');

                if (in_array($file_ext, $allowed_exts)) {
                    $upload_dir = dirname(__DIR__) . '/uploads/learning/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }

                    $new_filename = 'program_' . time() . '.' . $file_ext;
                    $dest_path = $upload_dir . $new_filename;

                    if (move_uploaded_file($file['tmp_name'], $dest_path)) {
                        // Delete old image if updating and not seed image
                        if ($prog_id > 0 && $existing_image && file_exists(dirname(__DIR__) . '/' . $existing_image)) {
                            if (strpos($existing_image, 'project_') === false) {
                                unlink(dirname(__DIR__) . '/' . $existing_image);
                            }
                        }
                        $image_path = 'uploads/learning/' . $new_filename;
                    } else {
                        $error_message = "Failed to save the uploaded image.";
                    }
                } else {
                    $error_message = "Invalid image format. Allowed: JPG, JPEG, PNG, WEBP.";
                }
            }

            if (empty($error_message)) {
                try {
                    if ($prog_id > 0) {
                        // Update existing track
                        $stmt = $pdo->prepare("UPDATE learning_programs SET title = ?, description = ?, duration = ?, image = ?, price = ?, original_price = ?, discounted_price = ?, discount_end_time = ?, total_seats = ?, last_date = ? WHERE id = ?");
                        $stmt->execute([$title, $description, $duration, $image_path ?: null, $original_price, $original_price, $discounted_price, $discount_end_time, $total_seats, $last_date, $prog_id]);
                        $success_message = "Learning program updated successfully.";
                        log_activity('system', 'Updated Learning Program', "Program ID: $prog_id\nTitle: $title");
                    } else {
                        // Insert new track
                        $stmt = $pdo->prepare("INSERT INTO learning_programs (title, description, duration, image, price, original_price, discounted_price, discount_end_time, total_seats, last_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$title, $description, $duration, $image_path ?: null, $original_price, $original_price, $discounted_price, $discount_end_time, $total_seats, $last_date]);
                        $success_message = "Learning program added successfully.";
                        log_activity('system', 'Created Learning Program', "Title: $title");
                    }
                    
                    header("Location: learning?tab=programs&success=" . urlencode($success_message));
                    exit;
                } catch (PDOException $e) {
                    $error_message = "Database action failed: " . $e->getMessage();
                }
            }
        }
    }
}

$page_title = "Manage Learning Portal";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

$tab = $_GET['tab'] ?? 'applications';

// Read URL Success parameters if redirected
if (isset($_GET['success'])) {
    $success_message = $_GET['success'];
}

// Fetch single program details if editing
$edit_program = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    try {
        $stmt = $pdo->prepare("SELECT * FROM learning_programs WHERE id = ?");
        $stmt->execute([$edit_id]);
        $edit_program = $stmt->fetch();
    } catch (PDOException $e) {
        $error_message = "Failed to load program for editing.";
    }
}

// Query relevant tab records
$applications = [];
$programs = [];
$submitted_details = [];

try {
    if ($tab === 'applications') {
        $stmt = $pdo->query("SELECT a.*, p.title AS program_title FROM learning_applications a JOIN learning_programs p ON a.program_id = p.id ORDER BY a.id DESC");
        $applications = $stmt->fetchAll();
    } elseif ($tab === 'details') {
        $stmt = $pdo->query("SELECT a.*, p.title AS program_title FROM learning_applications a JOIN learning_programs p ON a.program_id = p.id WHERE a.details_submitted = 1 ORDER BY a.id DESC");
        $submitted_details = $stmt->fetchAll();
    } else {
        $stmt = $pdo->query("SELECT * FROM learning_programs ORDER BY id DESC");
        $programs = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    // Fail silently or assign empty array
}
?>

<div class="space-y-6">
    <div class="flex justify-between items-center">
        <h1 class="font-heading font-extrabold text-2xl text-slate-900 dark:text-white">Learning Portal Admin</h1>
        <?php if ($tab === 'programs'): ?>
            <button type="button" onclick="openAddProgramModal()" class="btn-primary flex items-center gap-2 text-xs font-semibold py-2.5 rounded-xl cursor-pointer">
                <span class="iconify" data-icon="solar:plus-bold"></span> Add Program
            </button>
        <?php endif; ?>
    </div>

    <!-- Feedback banners -->
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-error text-xs mb-4"><?php echo h($error_message); ?></div>
    <?php endif; ?>
    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success text-xs mb-4"><?php echo h($success_message); ?></div>
    <?php endif; ?>

    <!-- Navigation Tabs headers -->
    <div class="flex border-b border-slate-200 dark:border-slate-800">
        <a href="learning?tab=applications" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors <?php echo $tab === 'applications' ? 'border-indigo-600 text-indigo-650 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-450 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-300' ?>">Student Applications</a>
        <a href="learning?tab=details" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors <?php echo $tab === 'details' ? 'border-indigo-600 text-indigo-650 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-450 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-300' ?>">Credentials & LMS Accounts</a>
        <a href="learning?tab=programs" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors <?php echo $tab === 'programs' ? 'border-indigo-600 text-indigo-650 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-450 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-300' ?>">Manage Programs</a>
    </div>

    <!-- TAB 1: STUDENT APPLICATIONS -->
    <?php if ($tab === 'applications'): ?>
        <div class="bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-455">
                            <th class="p-5">Student Details</th>
                            <th class="p-5">Applied Track</th>
                            <th class="p-5">Statement / Notes</th>
                            <th class="p-5">Payment Proof</th>
                            <th class="p-5">Status</th>
                            <th class="p-5">Submission Date</th>
                            <th class="p-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($applications) > 0): ?>
                            <?php foreach ($applications as $app): ?>
                                <tr class="border-b border-slate-100 dark:border-slate-800/30 hover:bg-slate-50/20 last:border-none transition-colors">
                                    <td class="p-5">
                                        <div class="font-bold text-slate-900 dark:text-white"><?php echo h($app['name']); ?></div>
                                        <div class="text-slate-400 mt-0.5"><?php echo h($app['email']); ?></div>
                                    </td>
                                    <td class="p-5 font-semibold text-slate-750 dark:text-slate-300"><?php echo h($app['program_title']); ?></td>
                                    <td class="p-5">
                                        <button type="button" onclick="openDetailsModal('<?php echo h(addslashes($app['name'])); ?>', '<?php echo h(addslashes($app['cover_letter'])); ?>')" class="text-indigo-600 hover:underline font-semibold cursor-pointer">View Statement</button>
                                    </td>
                                    <td class="p-5">
                                        <?php if (!empty($app['payment_screenshot'])): ?>
                                            <a href="<?php echo '../' . h($app['payment_screenshot']); ?>" target="_blank" class="text-emerald-600 hover:text-emerald-700 dark:text-emerald-400 dark:hover:text-emerald-300 hover:underline font-bold flex items-center gap-1">
                                                <span class="iconify text-base" data-icon="solar:bill-list-bold"></span>
                                                <span>View Receipt</span>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-slate-400 italic">No receipt</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-5">
                                        <?php
                                        $status_classes = '';
                                        switch ($app['status']) {
                                            case 'pending': $status_classes = 'bg-amber-50 text-amber-600 border-amber-200 dark:bg-amber-950/20 dark:border-amber-900'; break;
                                            case 'reviewed': $status_classes = 'bg-blue-50 text-blue-600 border-blue-200 dark:bg-blue-950/20 dark:border-blue-900'; break;
                                            case 'accepted': $status_classes = 'bg-emerald-50 text-emerald-600 border-emerald-200 dark:bg-emerald-950/20 dark:border-emerald-900'; break;
                                            case 'rejected': $status_classes = 'bg-rose-50 text-rose-600 border-rose-200 dark:bg-rose-950/20 dark:border-rose-900'; break;
                                        }
                                        ?>
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase border <?php echo $status_classes; ?>">
                                            <?php echo h($app['status']); ?>
                                        </span>
                                    </td>
                                    <td class="p-5 text-slate-400 font-mono"><?php echo date('Y-m-d H:i', strtotime($app['created_at'])); ?></td>
                                    <td class="p-5 text-right">
                                        <div class="flex items-center justify-end gap-3.5">
                                            <!-- Inline Status Updater -->
                                            <form method="POST" action="" class="inline-block">
                                                <input type="hidden" name="update_application_status_id" value="<?php echo $app['id']; ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                                <select name="status" onchange="this.form.submit()" class="bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-[10px] font-semibold rounded-lg px-2 py-1 cursor-pointer text-slate-700 dark:text-slate-300">
                                                    <option value="pending" <?php echo $app['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                    <option value="reviewed" <?php echo $app['status'] === 'reviewed' ? 'selected' : ''; ?>>Reviewed</option>
                                                    <option value="accepted" <?php echo $app['status'] === 'accepted' ? 'selected' : ''; ?>>Accepted</option>
                                                    <option value="rejected" <?php echo $app['status'] === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                                </select>
                                            </form>

                                            <!-- Reply via Email Outbox link -->
                                            <button type="button" onclick="openMailModal('<?php echo h(addslashes($app['email'])); ?>', '<?php echo h(addslashes('Dameosai Academy - Application for ' . $app['program_title'])); ?>', 'learn@dameosai.com')" class="text-slate-400 hover:text-indigo-600 dark:hover:text-violet-400 transition-colors p-1 cursor-pointer" title="Reply via Email">
                                                <span class="iconify text-base" data-icon="solar:letter-bold"></span>
                                            </button>

                                            <!-- Delete Application Action (Custom Modal Trigger) -->
                                            <button type="button" onclick="openDeleteModal('<?php echo $app['id']; ?>', '<?php echo h(addslashes($app['name'])); ?>', 'application')" class="text-slate-400 hover:text-red-500 transition-colors p-1 cursor-pointer" title="Delete Application">
                                                <span class="iconify text-lg" data-icon="tabler:trash"></span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-10 text-slate-400">No applications received yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <!-- TAB 2: SUBMITTED STUDENT DETAILS & LMS -->
    <?php elseif ($tab === 'details'): ?>
        <div class="bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50 overflow-hidden shadow-sm animate-fade-in">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-455">
                            <th class="p-5">Student Name / Guardian</th>
                            <th class="p-5">CNIC & DOB</th>
                            <th class="p-5">Residential & Permanent Addresses</th>
                            <th class="p-5">Applied Track</th>
                            <th class="p-5">LMS Account Info</th>
                            <th class="p-5 font-mono">Date Submitted</th>
                            <th class="p-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($submitted_details) > 0): ?>
                            <?php foreach ($submitted_details as $det): ?>
                                <tr class="border-b border-slate-100 dark:border-slate-800/30 hover:bg-slate-50/20 last:border-none transition-colors">
                                    <td class="p-5">
                                        <div class="flex items-center gap-3">
                                            <?php if (!empty($det['profile_image'])): ?>
                                                <img src="../<?php echo h($det['profile_image']); ?>" alt="Profile" class="w-10 h-10 rounded-full object-cover border border-slate-200 dark:border-slate-800">
                                            <?php else: ?>
                                                <div class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-450 dark:text-slate-400 font-bold uppercase text-[10px]">
                                                    <?php echo substr(h($det['first_name']), 0, 1) . substr(h($det['last_name']), 0, 1); ?>
                                                </div>
                                            <?php endif; ?>
                                            <div>
                                                <div class="font-bold text-slate-900 dark:text-white text-sm"><?php echo h($det['first_name'] . ' ' . $det['last_name']); ?></div>
                                                <div class="text-[10px] text-slate-450 mt-0.5">S/O, D/O: <?php echo h($det['guardian_name']); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="p-5">
                                        <div class="font-semibold text-slate-850 dark:text-slate-300 font-mono"><?php echo h($det['cnic']); ?></div>
                                        <div class="text-[10px] text-slate-400 mt-0.5 flex flex-wrap gap-x-2">
                                            <span>DOB: <?php echo h($det['dob']); ?></span>
                                            <span class="text-slate-300 dark:text-slate-700">|</span>
                                            <span>Gender: <?php echo h($det['gender'] ?? 'N/A'); ?></span>
                                            <span class="text-slate-300 dark:text-slate-700">|</span>
                                            <span>Blood: <?php echo h($det['blood_group'] ?? 'N/A'); ?></span>
                                        </div>
                                    </td>
                                    <td class="p-5">
                                        <div class="text-slate-700 dark:text-slate-350 max-w-xs leading-normal">
                                            <div><strong>Res:</strong> <?php echo h($det['residential_address']); ?></div>
                                            <div class="mt-1"><strong>Perm:</strong> <?php echo h($det['permanent_address']); ?></div>
                                        </div>
                                    </td>
                                    <td class="p-5 font-semibold text-slate-750 dark:text-slate-355"><?php echo h($det['program_title']); ?></td>
                                    <td class="p-5">
                                        <?php if (!empty($det['lms_email'])): ?>
                                            <div class="bg-indigo-50/50 dark:bg-indigo-950/20 border border-indigo-100 dark:border-indigo-900/50 p-2.5 rounded-xl text-[11px] font-mono leading-relaxed space-y-0.5 text-slate-800 dark:text-slate-200">
                                                <div><strong>Email:</strong> <?php echo h($det['lms_email']); ?></div>
                                                <div><strong>Pass:</strong> <?php echo h($det['lms_password']); ?></div>
                                            </div>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-50 text-amber-600 border border-amber-200 dark:bg-amber-950/20 dark:border-amber-900/50">
                                                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span> Pending Approval
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-5 text-slate-400 font-mono"><?php echo date('Y-m-d H:i', strtotime($det['created_at'])); ?></td>
                                    <td class="p-5 text-right">
                                         <button type="button" onclick="openDeleteModal('<?php echo $det['id']; ?>', '<?php echo h(addslashes($det['first_name'] . ' ' . $det['last_name'])); ?>', 'application')" class="text-slate-400 hover:text-red-500 transition-colors p-1 cursor-pointer" title="Delete Onboarding Details & Application">
                                             <span class="iconify text-base" data-icon="solar:trash-bin-trash-bold"></span>
                                         </button>
                                     </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-12 text-slate-400">No personal onboarding credentials submitted by students yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <!-- TAB 3: MANAGE PROGRAMS -->
    <?php else: ?>

        <div class="bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-455">
                            <th class="p-5">Banner</th>
                            <th class="p-5">Title</th>
                            <th class="p-5">Duration</th>
                            <th class="p-5">Pricing</th>
                            <th class="p-5">Seats & Apply By</th>
                            <th class="p-5">Date Created</th>
                            <th class="p-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($programs) > 0): ?>
                            <?php foreach ($programs as $prog): ?>
                                <tr class="border-b border-slate-100 dark:border-slate-800/30 hover:bg-slate-50/20 last:border-none transition-colors">
                                    <td class="p-5">
                                        <?php if ($prog['image']): ?>
                                            <img src="<?php echo '../' . h($prog['image']); ?>" class="w-14 h-9 object-cover rounded-lg border border-slate-200/50 dark:border-slate-800/30 shadow-sm" alt="Banner">
                                        <?php else: ?>
                                            <span class="w-14 h-9 flex items-center justify-center bg-slate-100 dark:bg-slate-800 rounded-lg text-slate-400">
                                                <span class="iconify text-base" data-icon="solar:notebook-bold"></span>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-5 font-bold text-slate-900 dark:text-white text-sm"><?php echo h($prog['title']); ?></td>
                                    <td class="p-5 font-semibold text-slate-700 dark:text-slate-350"><?php echo h($prog['duration']); ?></td>
                                    <td class="p-5">
                                        <div class="font-bold text-slate-900 dark:text-white text-xs">PKR <?php echo number_format($prog['discounted_price'], 2); ?></div>
                                        <div class="text-[10px] text-slate-400 line-through mt-0.5">PKR <?php echo number_format($prog['original_price'], 2); ?></div>
                                    </td>
                                    <td class="p-5">
                                        <div class="font-semibold text-slate-700 dark:text-slate-350 text-xs"><?php echo h($prog['total_seats']); ?> Seats</div>
                                        <div class="text-[10px] text-slate-400 mt-0.5">Apply by: <?php echo $prog['last_date'] ? date('Y-m-d', strtotime($prog['last_date'])) : 'N/A'; ?></div>
                                    </td>
                                    <td class="p-5 text-slate-400 font-mono"><?php echo date('Y-m-d', strtotime($prog['created_at'])); ?></td>
                                    <td class="p-5 text-right">
                                        <div class="flex items-center justify-end gap-3.5">
                                            <!-- Edit icon button -->
                                            <button type="button" onclick='openEditProgramModal(<?php echo htmlspecialchars(json_encode($prog), ENT_QUOTES, "UTF-8"); ?>)' class="text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300 p-1 cursor-pointer" title="Edit Program">
                                                <span class="iconify text-lg" data-icon="solar:pen-bold"></span>
                                            </button>
                                            <!-- Delete icon button -->
                                            <button type="button" onclick="openDeleteModal('<?php echo $prog['id']; ?>', '<?php echo h(addslashes($prog['title'])); ?>', 'program')" class="text-red-550 hover:text-red-700 p-1 cursor-pointer" title="Delete Program">
                                                <span class="iconify text-lg" data-icon="solar:trash-can-bold"></span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center py-10 text-slate-400">No programs registered. Click 'Add Program' to publish one.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Program Edit/Add Popup modal dialog -->
<div id="program-form-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-2xl w-full relative shadow-2xl space-y-6 max-h-[90vh] overflow-y-auto animate-fade-in">
        
        <!-- Close button icon -->
        <button type="button" onclick="closeProgramModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="border-b border-slate-100 dark:border-slate-800/40 pb-4">
            <h3 class="font-heading font-extrabold text-lg text-slate-900 dark:text-white" id="program-modal-title">
                Register New Academy Track
            </h3>
        </div>

        <form method="POST" action="learning?tab=programs" enctype="multipart/form-data" class="space-y-5">
            <input type="hidden" name="save_program" value="1">
            <input type="hidden" name="program_id" id="modal-program-id" value="0">
            <input type="hidden" name="existing_image" id="modal-existing-image" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">

            <!-- Program Title -->
            <div class="space-y-1">
                <label for="prog-title" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Program / Course Title</label>
                <input type="text" id="prog-title" name="title" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter course title" required>
            </div>

            <!-- Program Description -->
            <div class="space-y-1">
                <label for="prog-desc" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Detailed Description</label>
                <textarea id="prog-desc" name="description" rows="5" class="w-full px-4 py-3 rounded-xl border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter program description" required></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <!-- Duration -->
                <div class="space-y-1">
                    <label for="prog-duration" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Duration (e.g. 10 Weeks)</label>
                    <input type="text" id="prog-duration" name="duration" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="e.g. 10 Weeks" required>
                </div>
                <!-- Last Date to Apply -->
                <div class="space-y-1">
                    <label for="prog-last-date" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Last Date to Apply</label>
                    <input type="date" id="prog-last-date" name="last_date" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <!-- Original Price -->
                <div class="space-y-1">
                    <label for="prog-orig-price" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Actual Price (PKR)</label>
                    <input type="number" step="0.01" id="prog-orig-price" name="original_price" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="e.g. 15000" required>
                </div>
                <!-- Discounted Price -->
                <div class="space-y-1">
                    <label for="prog-disc-price" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Discounted Price (PKR)</label>
                    <input type="number" step="0.01" id="prog-disc-price" name="discounted_price" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="e.g. 12000" required>
                </div>
                <!-- Total Seats -->
                <div class="space-y-1">
                    <label for="prog-seats" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Total Seats Limit</label>
                    <input type="number" id="prog-seats" name="total_seats" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="e.g. 50" required>
                </div>
            </div>

            <!-- Discount End Time -->
            <div class="space-y-1">
                <label for="prog-discount-end" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Discount Timer End Time (Discount Limit)</label>
                <input type="datetime-local" id="prog-discount-end" name="discount_end_time" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]">
                <p class="text-[10px] text-slate-400 mt-1 font-light">Set this to trigger a real-time countdown timer banner on the learning page details/apply view.</p>
            </div>

            <!-- Program Image Upload -->
            <div class="space-y-2">
                <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Program Banner Image (JPG, PNG, WEBP)</label>
                <input type="file" id="prog-image" name="program_image" class="w-full px-4 py-2.5 border border-dashed border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] rounded-xl text-xs focus:outline-none file:mr-4 file:py-1 file:px-2 file:border-0 file:text-xs file:font-semibold file:bg-[#0066cc]/10 file:text-[#0066cc] dark:file:bg-[#2997ff]/10 dark:file:text-[#2997ff] hover:file:opacity-80 transition-all">
            </div>

            <!-- Current image preview container -->
            <div id="modal-program-image-preview-container" class="hidden space-y-2">
                <label class="block text-[10px] font-bold uppercase tracking-widest text-slate-455">Current Banner Preview</label>
                <div class="flex items-center gap-4 p-3 bg-slate-50 dark:bg-slate-900/40 border border-slate-200/50 dark:border-slate-800/55 rounded-xl max-w-sm">
                    <img src="" id="modal-program-image-preview" class="w-16 h-10 object-cover rounded-lg" alt="Current image">
                    <div class="text-[10px] text-slate-400 truncate flex-1 font-mono" id="modal-program-image-preview-text"></div>
                </div>
            </div>

            <!-- Submit action button -->
            <button type="submit" class="btn-primary w-full py-3.5 rounded-xl font-semibold shadow-lg shadow-[#0066cc]/10 cursor-pointer">
                Save Program Track
            </button>
        </form>
    </div>
</div>

<!-- Custom Cover Letter View Modal -->
<div id="details-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-lg w-full relative shadow-2xl space-y-4">
        <!-- Close icon button -->
        <button type="button" onclick="closeDetailsModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="border-b border-slate-150 dark:border-slate-800/40 pb-3">
            <span class="text-[10px] font-bold uppercase tracking-widest text-indigo-650 dark:text-violet-400">Statement of Purpose</span>
            <h3 class="font-heading font-extrabold text-lg text-slate-900 dark:text-white" id="details-modal-title">Applicant Statement</h3>
        </div>
        
        <div class="text-xs sm:text-sm text-slate-650 dark:text-slate-350 font-light leading-relaxed max-h-60 overflow-y-auto whitespace-pre-wrap" id="details-modal-content">
            <!-- Dynamic Content -->
        </div>
        
        <div class="pt-2 text-right">
            <button type="button" onclick="closeDetailsModal()" class="btn-secondary px-5 py-2.5 rounded-xl text-xs font-bold cursor-pointer">Close</button>
        </div>
    </div>
</div>

<!-- Custom Unified Delete Confirmation Modal -->
<div id="delete-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <!-- Close icon button -->
        <button type="button" onclick="closeDeleteModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <!-- Alert Warning icon -->
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50 animate-pulse">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white" id="delete-modal-title">Delete Record?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed" id="delete-modal-desc">
                    Are you sure you want to permanently delete this? This cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" id="delete-confirm-form" class="flex gap-3 pt-2">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="" id="delete-confirm-id-input" value="">
            
            <button type="button" onclick="closeDeleteModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors border border-red-200/50 dark:border-red-900/55">Yes, Delete</button>
        </form>
    </div>
</div>

<script>
function openAddProgramModal() {
    document.getElementById('modal-program-id').value = 0;
    document.getElementById('modal-existing-image').value = '';
    document.getElementById('prog-title').value = '';
    document.getElementById('prog-desc').value = '';
    document.getElementById('prog-duration').value = '';
    document.getElementById('prog-image').required = false;
    document.getElementById('prog-orig-price').value = '';
    document.getElementById('prog-disc-price').value = '';
    document.getElementById('prog-discount-end').value = '';
    document.getElementById('prog-seats').value = 50;
    document.getElementById('prog-last-date').value = '';
    
    document.getElementById('program-modal-title').textContent = 'Register New Academy Track';
    document.getElementById('modal-program-image-preview-container').classList.add('hidden');
    
    const modal = document.getElementById('program-form-modal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function openEditProgramModal(program) {
    document.getElementById('modal-program-id').value = program.id;
    document.getElementById('modal-existing-image').value = program.image || '';
    document.getElementById('prog-title').value = program.title;
    document.getElementById('prog-desc').value = program.description;
    document.getElementById('prog-duration').value = program.duration;
    document.getElementById('prog-image').required = false;
    
    document.getElementById('prog-orig-price').value = program.original_price || 0;
    document.getElementById('prog-disc-price').value = program.discounted_price || 0;
    
    if (program.discount_end_time) {
        let dt = new Date(program.discount_end_time);
        let year = dt.getFullYear();
        let month = String(dt.getMonth() + 1).padStart(2, '0');
        let day = String(dt.getDate()).padStart(2, '0');
        let hours = String(dt.getHours()).padStart(2, '0');
        let minutes = String(dt.getMinutes()).padStart(2, '0');
        document.getElementById('prog-discount-end').value = `${year}-${month}-${day}T${hours}:${minutes}`;
    } else {
        document.getElementById('prog-discount-end').value = '';
    }
    
    document.getElementById('prog-seats').value = program.total_seats || 50;
    document.getElementById('prog-last-date').value = program.last_date || '';
    
    document.getElementById('program-modal-title').textContent = 'Modify Program Parameters';
    
    const previewContainer = document.getElementById('modal-program-image-preview-container');
    const previewImage = document.getElementById('modal-program-image-preview');
    const previewText = document.getElementById('modal-program-image-preview-text');
    
    if (program.image) {
        previewImage.src = '../' + program.image;
        previewText.textContent = program.image;
        previewContainer.classList.remove('hidden');
    } else {
        previewContainer.classList.add('hidden');
    }
    
    const modal = document.getElementById('program-form-modal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closeProgramModal() {
    const modal = document.getElementById('program-form-modal');
    if (modal) {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }
}

function openDetailsModal(applicantName, content) {
    const modal = document.getElementById('details-modal');
    const titleEl = document.getElementById('details-modal-title');
    const contentEl = document.getElementById('details-modal-content');
    if (modal && titleEl && contentEl) {
        titleEl.textContent = applicantName + "'s Statement";
        contentEl.textContent = content;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeDetailsModal() {
    const modal = document.getElementById('details-modal');
    if (modal) {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }
}

function openDeleteModal(id, title, type) {
    const modal = document.getElementById('delete-confirm-modal');
    const titleEl = document.getElementById('delete-modal-title');
    const descEl = document.getElementById('delete-modal-desc');
    const inputEl = document.getElementById('delete-confirm-id-input');
    
    if (modal && titleEl && descEl && inputEl) {
        if (type === 'application') {
            titleEl.textContent = 'Delete Student Application?';
            descEl.innerHTML = `Are you sure you want to permanently delete the student application from <strong class="font-semibold text-slate-900 dark:text-white">${title}</strong>? This action cannot be undone.`;
            inputEl.name = 'delete_application_id';
        } else {
            titleEl.textContent = 'Delete Academy Program?';
            descEl.innerHTML = `Are you sure you want to permanently delete program <strong class="font-semibold text-slate-900 dark:text-white">${title}</strong>? All student applications for this program track will be deleted. This cannot be undone.`;
            inputEl.name = 'delete_program_id';
        }
        inputEl.value = id;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeDeleteModal() {
    const modal = document.getElementById('delete-confirm-modal');
    if (modal) {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }
}

// Close modals when clicking overlay backdrop
document.getElementById('program-form-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeProgramModal();
    }
});
document.getElementById('details-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeDetailsModal();
    }
});
document.getElementById('delete-confirm-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeDeleteModal();
    }
});
</script>

<?php
include '../assets/php/admin_footer.php';
?>
