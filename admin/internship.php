<?php
/**
 * Dameosai - Admin Careers & Internships Manager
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
                $stmt = $pdo->prepare("UPDATE internships SET status = ? WHERE id = ?");
                $stmt->execute([$new_status, $app_id]);
                $success_message = "Application status updated successfully.";
                log_activity('system', 'Updated Internship Application Status', "Application ID: $app_id\nStatus: $new_status");
            } catch (PDOException $e) {
                $error_message = "Failed to update application status.";
            }
        }
    }
    // Action 2: Delete applicant record
    elseif (isset($_POST['delete_application_id'])) {
        $app_id = (int)$_POST['delete_application_id'];
        try {
            // Delete resume file if exists
            $res_stmt = $pdo->prepare("SELECT resume_path FROM internships WHERE id = ?");
            $res_stmt->execute([$app_id]);
            $res_path = $res_stmt->fetchColumn();
            if ($res_path && file_exists(dirname(__DIR__) . '/' . $res_path)) {
                unlink(dirname(__DIR__) . '/' . $res_path);
            }

            $stmt = $pdo->prepare("DELETE FROM internships WHERE id = ?");
            $stmt->execute([$app_id]);
            $success_message = "Application record removed successfully.";
            log_activity('system', 'Deleted Internship Application', "Application ID: $app_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete application record.";
        }
    }
    // Action 3: Delete internship position track
    elseif (isset($_POST['delete_position_id'])) {
        $prog_id = (int)$_POST['delete_position_id'];
        try {
            // Delete image file from server first
            $img_stmt = $pdo->prepare("SELECT image FROM internship_positions WHERE id = ?");
            $img_stmt->execute([$prog_id]);
            $img_path = $img_stmt->fetchColumn();
            
            if ($img_path && file_exists(dirname(__DIR__) . '/' . $img_path)) {
                // Avoid deleting default seeded image paths
                if (strpos($img_path, 'project_') === false) {
                    unlink(dirname(__DIR__) . '/' . $img_path);
                }
            }

            $stmt = $pdo->prepare("DELETE FROM internship_positions WHERE id = ?");
            $stmt->execute([$prog_id]);
            $success_message = "Internship position deleted successfully.";
            log_activity('system', 'Deleted Internship Position', "Position ID: $prog_id");
            
            header("Location: internship?tab=positions&success=" . urlencode($success_message));
            exit;
        } catch (PDOException $e) {
            $error_message = "Failed to delete position. Ensure no applications depend on it.";
        }
    }
    // Action 4: Save / Update internship position
    elseif (isset($_POST['save_position'])) {
        $prog_id = (int)($_POST['position_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $duration = trim($_POST['duration'] ?? '');
        $last_date = trim($_POST['last_date'] ?? '');
        $original_price = floatval($_POST['original_price'] ?? 0);
        $discounted_price = floatval($_POST['discounted_price'] ?? 0);
        $existing_image = $_POST['existing_image'] ?? '';

        if (empty($title) || empty($description) || empty($duration)) {
            $error_message = "Please fill in all required fields.";
        } else {
            $image_path = $existing_image;

            // Handle position banner image upload
            if (isset($_FILES['position_image']) && $_FILES['position_image']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['position_image'];
                $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'];
                $file_info = pathinfo($file['name']);
                $file_ext = strtolower($file_info['extension'] ?? '');

                if (in_array($file_ext, $allowed_exts)) {
                    $upload_dir = dirname(__DIR__) . '/uploads/internship/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }

                    $new_filename = 'position_' . time() . '.' . $file_ext;
                    $dest_path = $upload_dir . $new_filename;

                    if (move_uploaded_file($file['tmp_name'], $dest_path)) {
                        // Delete old image if updating and not seed image
                        if ($prog_id > 0 && $existing_image && file_exists(dirname(__DIR__) . '/' . $existing_image)) {
                            if (strpos($existing_image, 'project_') === false) {
                                unlink(dirname(__DIR__) . '/' . $existing_image);
                            }
                        }
                        $image_path = 'uploads/internship/' . $new_filename;
                    } else {
                        $error_message = "Failed to save the uploaded image.";
                    }
                } else {
                    $error_message = "Invalid image format. Allowed: JPG, JPEG, PNG, WEBP.";
                }
            }

            if (empty($error_message)) {
                try {
                    $db_last_date = !empty($last_date) ? $last_date : null;
                    if ($prog_id > 0) {
                        // Update existing track
                        $stmt = $pdo->prepare("UPDATE internship_positions SET title = ?, description = ?, duration = ?, image = ?, last_date = ?, original_price = ?, discounted_price = ? WHERE id = ?");
                        $stmt->execute([$title, $description, $duration, $image_path ?: null, $db_last_date, $original_price, $discounted_price, $prog_id]);
                        $success_message = "Internship position updated successfully.";
                        log_activity('system', 'Updated Internship Position', "Position ID: $prog_id\nTitle: $title");
                    } else {
                        // Insert new track
                        $stmt = $pdo->prepare("INSERT INTO internship_positions (title, description, duration, image, last_date, original_price, discounted_price) VALUES (?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$title, $description, $duration, $image_path ?: null, $db_last_date, $original_price, $discounted_price]);
                        $success_message = "Internship position added successfully.";
                        log_activity('system', 'Created Internship Position', "Title: $title");
                    }
                    
                    header("Location: internship?tab=positions&success=" . urlencode($success_message));
                    exit;
                } catch (PDOException $e) {
                    $error_message = "Database action failed: " . $e->getMessage();
                }
            }
        }
    }
}

$page_title = "Manage Internships";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

$tab = $_GET['tab'] ?? 'applications';

// Read URL Success parameters if redirected
if (isset($_GET['success'])) {
    $success_message = $_GET['success'];
}

// Fetch single position details if editing
$edit_position = null;
if (isset($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    try {
        $stmt = $pdo->prepare("SELECT * FROM internship_positions WHERE id = ?");
        $stmt->execute([$edit_id]);
        $edit_position = $stmt->fetch();
    } catch (PDOException $e) {
        $error_message = "Failed to load position for editing.";
    }
}

// Query relevant tab records
$applications = [];
$positions = [];

try {
    if ($tab === 'applications') {
        $stmt = $pdo->query("SELECT * FROM internships ORDER BY id DESC");
        $applications = $stmt->fetchAll();
    } else {
        $stmt = $pdo->query("SELECT * FROM internship_positions ORDER BY id DESC");
        $positions = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    // Fail silently
}
?>

<div class="space-y-6">
    <div class="flex justify-between items-center">
        <h1 class="font-heading font-extrabold text-2xl text-slate-900 dark:text-white">Internships Admin</h1>
        <?php if ($tab === 'positions'): ?>
            <button type="button" onclick="openAddPositionModal()" class="btn-primary flex items-center gap-2 text-xs font-semibold py-2.5 rounded-xl cursor-pointer">
                <span class="iconify" data-icon="solar:plus-bold"></span> Add Position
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
        <a href="internship?tab=applications" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors <?php echo $tab === 'applications' ? 'border-indigo-600 text-indigo-650 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-450 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-300' ?>">Internship Applications</a>
        <a href="internship?tab=positions" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors <?php echo $tab === 'positions' ? 'border-indigo-600 text-indigo-650 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-450 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-300' ?>">Manage Positions</a>
    </div>

    <!-- TAB 1: INTERNSHIP APPLICATIONS -->
    <?php if ($tab === 'applications'): ?>
        <div class="bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-450">
                            <th class="p-5">Applicant Details</th>
                            <th class="p-5">Applied Position</th>
                            <th class="p-5">Resume</th>
                            <th class="p-5">Cover Letter</th>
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
                                        <div class="text-slate-400 font-mono text-[10px] mt-0.5"><?php echo h($app['phone']); ?></div>
                                    </td>
                                    <td class="p-5 font-semibold text-slate-750 dark:text-slate-300"><?php echo h($app['position']); ?></td>
                                    <td class="p-5">
                                        <a href="<?php echo '../' . h($app['resume_path']); ?>" target="_blank" class="text-indigo-600 dark:text-violet-400 hover:underline flex items-center gap-1 font-semibold">
                                            <span class="iconify" data-icon="solar:document-bold"></span> Download CV
                                        </a>
                                    </td>
                                    <td class="p-5">
                                        <?php if ($app['cover_letter']): ?>
                                            <button type="button" onclick="openDetailsModal('<?php echo h(addslashes($app['name'])); ?>', '<?php echo h(addslashes($app['cover_letter'])); ?>')" class="text-indigo-600 hover:underline font-semibold cursor-pointer">View Cover Note</button>
                                        <?php else: ?>
                                            <span class="text-slate-400 italic">None provided</span>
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
                                            <button type="button" onclick="openMailModal('<?php echo h(addslashes($app['email'])); ?>', '<?php echo h(addslashes('Dameosai Careers - Internship Application for ' . $app['position'])); ?>', 'internship@dameosai.com')" class="text-slate-400 hover:text-indigo-600 dark:hover:text-violet-400 transition-colors p-1 cursor-pointer" title="Reply via Email">
                                                <span class="iconify text-base" data-icon="solar:letter-bold"></span>
                                            </button>
                                            <!-- Delete Application Action (Custom Modal Trigger) -->
                                            <button type="button" onclick="openDeleteModal('<?php echo $app['id']; ?>', '<?php echo h(addslashes($app['name'])); ?>', 'application')" class="text-slate-400 hover:text-red-500 transition-colors p-1 cursor-pointer" title="Delete Application">
                                                <span class="iconify text-base" data-icon="tabler:trash"></span>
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

    <!-- TAB 2: MANAGE POSITIONS -->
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
                            <th class="p-5">Last Date to Apply</th>
                            <th class="p-5">Date Created</th>
                            <th class="p-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($positions) > 0): ?>
                            <?php foreach ($positions as $prog): ?>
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
                                    <td class="p-5 text-slate-700 dark:text-slate-350 font-semibold">
                                        <?php if ($prog['discounted_price'] < $prog['original_price'] && $prog['discounted_price'] > 0): ?>
                                            <span class="line-through text-rose-500 mr-1"><?php echo number_format($prog['original_price'], 2); ?></span>
                                            <span class="text-emerald-600 dark:text-emerald-400 font-bold"><?php echo number_format($prog['discounted_price'], 2); ?></span> PKR
                                        <?php else: ?>
                                            <span><?php echo number_format($prog['original_price'], 2); ?></span> PKR
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-5 font-semibold text-slate-700 dark:text-slate-350">
                                        <?php echo !empty($prog['last_date']) ? h(date('Y-m-d', strtotime($prog['last_date']))) : '<span class="text-slate-400 italic">No deadline</span>'; ?>
                                    </td>
                                    <td class="p-5 text-slate-450 font-mono"><?php echo date('Y-m-d', strtotime($prog['created_at'])); ?></td>
                                    <td class="p-5 text-right">
                                        <div class="flex items-center justify-end gap-3.5">
                                            <!-- Edit icon button -->
                                            <button type="button" onclick='openEditPositionModal(<?php echo htmlspecialchars(json_encode($prog), ENT_QUOTES, "UTF-8"); ?>)' class="text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300 p-1 cursor-pointer" title="Edit Position">
                                                <span class="iconify text-lg" data-icon="solar:pen-bold"></span>
                                            </button>
                                            <!-- Delete icon button -->
                                            <button type="button" onclick="openDeleteModal('<?php echo $prog['id']; ?>', '<?php echo h(addslashes($prog['title'])); ?>', 'position')" class="text-red-550 hover:text-red-700 p-1 cursor-pointer" title="Delete Position">
                                                <span class="iconify text-lg" data-icon="tabler:trash"></span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-10 text-slate-400">No positions registered. Click 'Add Position' to publish one.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Position Edit/Add Popup modal dialog -->
<div id="position-form-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-2xl w-full relative shadow-2xl space-y-6 max-h-[90vh] overflow-y-auto animate-fade-in">
        
        <!-- Close button icon -->
        <button type="button" onclick="closePositionModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="border-b border-slate-100 dark:border-slate-800/40 pb-4">
            <h3 class="font-heading font-extrabold text-lg text-slate-900 dark:text-white" id="position-modal-title">
                Register New Internship Track
            </h3>
        </div>

        <form method="POST" action="internship?tab=positions" enctype="multipart/form-data" class="space-y-5">
            <input type="hidden" name="save_position" value="1">
            <input type="hidden" name="position_id" id="modal-position-id" value="0">
            <input type="hidden" name="existing_image" id="modal-existing-image" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">

            <!-- Position Title -->
            <div class="space-y-1">
                <label for="pos-title" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Position Title</label>
                <input type="text" id="pos-title" name="title" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter position title" required>
            </div>

            <!-- Position Description -->
            <div class="space-y-1">
                <label for="pos-desc" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Detailed Description</label>
                <textarea id="pos-desc" name="description" rows="5" class="w-full px-4 py-3 rounded-xl border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter position description" required></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <!-- Duration -->
                <div class="space-y-1">
                    <label for="pos-duration" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Duration (e.g. 12 Weeks)</label>
                    <input type="text" id="pos-duration" name="duration" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="e.g. 12 Weeks" required>
                </div>

                <!-- Last Date to Apply -->
                <div class="space-y-1">
                    <label for="pos-last-date" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Last Date to Apply</label>
                    <input type="date" id="pos-last-date" name="last_date" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors h-[46px] cursor-pointer">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <!-- Original Price -->
                <div class="space-y-1">
                    <label for="pos-original-price" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Original Price (PKR)</label>
                    <input type="number" step="0.01" id="pos-original-price" name="original_price" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="e.g. 15000.00" required>
                </div>

                <!-- Discounted Price -->
                <div class="space-y-1">
                    <label for="pos-discounted-price" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Discounted Price (PKR)</label>
                    <input type="number" step="0.01" id="pos-discounted-price" name="discounted_price" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="e.g. 12000.00" required>
                </div>
            </div>

            <!-- Position Image Upload -->
            <div class="space-y-2">
                <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Position Banner Image (JPG, PNG, WEBP)</label>
                <input type="file" id="pos-image" name="position_image" class="w-full px-4 py-2.5 border border-dashed border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] rounded-xl text-xs focus:outline-none file:mr-4 file:py-1 file:px-2 file:border-0 file:text-xs file:font-semibold file:bg-[#0066cc]/10 file:text-[#0066cc] dark:file:bg-[#2997ff]/10 dark:file:text-[#2997ff] hover:file:opacity-80 transition-all">
            </div>

            <!-- Current image preview container -->
            <div id="modal-position-image-preview-container" class="hidden space-y-2">
                <label class="block text-[10px] font-bold uppercase tracking-widest text-slate-455">Current Banner Preview</label>
                <div class="flex items-center gap-4 p-3 bg-slate-50 dark:bg-slate-900/40 border border-slate-200/50 dark:border-slate-800/55 rounded-xl max-w-sm">
                    <img src="" id="modal-position-image-preview" class="w-16 h-10 object-cover rounded-lg" alt="Current image">
                    <div class="text-[10px] text-slate-400 truncate flex-1 font-mono" id="modal-position-image-preview-text"></div>
                </div>
            </div>

            <!-- Submit action button -->
            <button type="submit" class="btn-primary w-full py-3.5 rounded-xl font-semibold shadow-lg shadow-[#0066cc]/10 cursor-pointer">
                Save Position Track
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
            <span class="text-[10px] font-bold uppercase tracking-widest text-indigo-650 dark:text-violet-400">Cover Letter</span>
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
function openAddPositionModal() {
    document.getElementById('modal-position-id').value = 0;
    document.getElementById('modal-existing-image').value = '';
    document.getElementById('pos-title').value = '';
    document.getElementById('pos-desc').value = '';
    document.getElementById('pos-duration').value = '';
    document.getElementById('pos-last-date').value = '';
    document.getElementById('pos-original-price').value = '';
    document.getElementById('pos-discounted-price').value = '';
    document.getElementById('pos-image').required = false;
    
    document.getElementById('position-modal-title').textContent = 'Register New Internship Track';
    document.getElementById('modal-position-image-preview-container').classList.add('hidden');
    
    const modal = document.getElementById('position-form-modal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function openEditPositionModal(position) {
    document.getElementById('modal-position-id').value = position.id;
    document.getElementById('modal-existing-image').value = position.image || '';
    document.getElementById('pos-title').value = position.title;
    document.getElementById('pos-desc').value = position.description;
    document.getElementById('pos-duration').value = position.duration;
    document.getElementById('pos-last-date').value = position.last_date || '';
    document.getElementById('pos-original-price').value = position.original_price;
    document.getElementById('pos-discounted-price').value = position.discounted_price;
    document.getElementById('pos-image').required = false;
    
    document.getElementById('position-modal-title').textContent = 'Modify Position Parameters';
    
    const previewContainer = document.getElementById('modal-position-image-preview-container');
    const previewImage = document.getElementById('modal-position-image-preview');
    const previewText = document.getElementById('modal-position-image-preview-text');
    
    if (position.image) {
        previewImage.src = '../' + position.image;
        previewText.textContent = position.image;
        previewContainer.classList.remove('hidden');
    } else {
        previewContainer.classList.add('hidden');
    }
    
    const modal = document.getElementById('position-form-modal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closePositionModal() {
    const modal = document.getElementById('position-form-modal');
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
        titleEl.textContent = applicantName + "'s Cover Note";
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
            titleEl.textContent = 'Delete Internship Application?';
            descEl.innerHTML = `Are you sure you want to permanently delete the internship application from <strong class="font-semibold text-slate-900 dark:text-white">${title}</strong>? This action cannot be undone.`;
            inputEl.name = 'delete_application_id';
        } else {
            titleEl.textContent = 'Delete Internship Position?';
            descEl.innerHTML = `Are you sure you want to permanently delete position <strong class="font-semibold text-slate-900 dark:text-white">${title}</strong>? All applications for this position track will be preserved, but the position track listing itself will be removed. This cannot be undone.`;
            inputEl.name = 'delete_position_id';
        }
        inputEl.value = id;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

// Close modal dialogs
function closeDeleteModal() {
    const modal = document.getElementById('delete-confirm-modal');
    if (modal) {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }
}

// Close modals when clicking overlay backdrop
document.getElementById('position-form-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closePositionModal();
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
