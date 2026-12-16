<?php
/**
 * Dameosai - Admin Profile Panel
 */
$page_title = "Admin Profile";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

$error_message = '';
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token check failed. Please refresh.";
    } 
    // Action 1: Update Bio details (Name, Email, First/Last Name, Company)
    elseif (isset($_POST['update_bio'])) {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $company_name = trim($_POST['company_name'] ?? '');
        
        if (empty($name) || empty($email)) {
            $error_message = "Username and email fields cannot be empty.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = "Please enter a valid email address.";
        } else {
            // Check email uniqueness (excluding current user)
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $current_user['id']]);
            if ($stmt->fetch()) {
                $error_message = "This email is already in use by another user.";
            } else {
                try {
                    $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, first_name = ?, last_name = ?, company_name = ? WHERE id = ?");
                    $stmt->execute([$name, $email, $first_name ?: null, $last_name ?: null, $company_name ?: null, $current_user['id']]);
                    
                    $success_message = "Profile details updated successfully.";
                    
                    // Update cache variables for session/layout
                    $current_user['name'] = $name;
                    $current_user['email'] = $email;
                    $current_user['first_name'] = $first_name;
                    $current_user['last_name'] = $last_name;
                    $current_user['company_name'] = $company_name;
                    
                    log_activity('auth', 'Profile Details Updated', "User ID: {$current_user['id']}");
                } catch (PDOException $e) {
                    $error_message = "Failed to update profile details.";
                }
            }
        }
    }
    // Action 2: Update Profile Avatar Image
    elseif (isset($_POST['upload_avatar'])) {
        if (!isset($_FILES['avatar_image']) || $_FILES['avatar_image']['error'] !== UPLOAD_ERR_OK) {
            $error_message = "Please select a valid image file to upload.";
        } else {
            $file = $_FILES['avatar_image'];
            $max_size = 2 * 1024 * 1024; // 2MB
            $allowed_exts = ['jpg', 'jpeg', 'png'];
            
            $file_info = pathinfo($file['name']);
            $file_ext = strtolower($file_info['extension'] ?? '');
            
            // Check mime type
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            $allowed_mimes = ['image/jpeg', 'image/png', 'image/jpg'];
            
            if ($file['size'] > $max_size) {
                $error_message = "Avatar image size must be less than 2MB.";
            } elseif (!in_array($file_ext, $allowed_exts) || !in_array($mime_type, $allowed_mimes)) {
                $error_message = "Invalid file type. Only JPG, JPEG, and PNG images are accepted.";
            } else {
                try {
                    // Ensure upload directory exists
                    $upload_dir = dirname(__DIR__) . '/uploads/avatars/';
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    
                    $new_filename = 'avatar_' . $current_user['id'] . '_' . time() . '.' . $file_ext;
                    $dest_path = $upload_dir . $new_filename;
                    
                    if (move_uploaded_file($file['tmp_name'], $dest_path)) {
                        $db_path = 'uploads/avatars/' . $new_filename;
                        
                        // Delete old picture if not default
                        if ($current_user['profile_image'] && strpos($current_user['profile_image'], 'default') === false) {
                            $old_file = dirname(__DIR__) . '/' . $current_user['profile_image'];
                            if (file_exists($old_file)) {
                                unlink($old_file);
                            }
                        }
                        
                        $img_stmt = $pdo->prepare("UPDATE users SET profile_image = ? WHERE id = ?");
                        $img_stmt->execute([$db_path, $current_user['id']]);
                        
                        $current_user['profile_image'] = $db_path;
                        $success_message = "Profile image updated successfully.";
                        log_activity('auth', 'Avatar Picture Updated', "Path: $db_path");
                    } else {
                        $error_message = "Failed to save the avatar file.";
                    }
                } catch (PDOException $e) {
                    $error_message = "Database error while updating avatar.";
                }
            }
        }
    }
}
?>

<main class="flex-grow p-4 md:p-8 ml-0 transition-all duration-300 min-h-screen text-slate-800 dark:text-slate-200">
    <div class="max-w-4xl mx-auto space-y-6">
        
        <!-- Header -->
        <div class="flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Admin Profile</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Review and modify your administrator profile details or profile image directly.</p>
            </div>
            <!-- Edit Profile Button -->
            <button type="button" id="edit-profile-trigger" onclick="enableProfileEditing()" class="flex items-center gap-2 bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all active-scale">
                <span class="iconify text-base" data-icon="solar:pen-bold"></span> Edit Profile
            </button>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="bg-red-50 dark:bg-red-950/20 border border-red-100 dark:border-red-900/50 text-red-600 dark:text-red-400 p-4 rounded-xl text-sm flex items-start gap-3">
                <span class="iconify text-xl shrink-0 mt-0.5" data-icon="solar:danger-bold"></span>
                <span><?php echo h($error_message); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_message)): ?>
            <div class="bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-100 dark:border-emerald-900/50 text-emerald-600 dark:text-emerald-455 p-4 rounded-xl text-sm flex items-start gap-3">
                <span class="iconify text-xl shrink-0 mt-0.5" data-icon="solar:check-circle-bold"></span>
                <span><?php echo h($success_message); ?></span>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 items-start">
            <!-- Left panel: Avatar card and upload form -->
            <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-8 rounded-2xl text-center space-y-5 shadow-sm relative group">
                <div class="relative w-32 h-32 mx-auto rounded-full overflow-hidden border-4 border-indigo-500/20 shadow-inner">
                    <?php if ($current_user['profile_image']): ?>
                        <img src="<?php echo '../' . h($current_user['profile_image']); ?>" class="w-full h-full object-cover" alt="Avatar">
                    <?php else: ?>
                        <img src="../assets/images/default_avatar.png" class="w-full h-full object-cover" alt="Avatar">
                    <?php endif; ?>
                </div>
                
                <div class="space-y-1">
                    <h3 class="font-heading font-bold text-lg text-slate-900 dark:text-white"><?php echo h($current_user['name']); ?></h3>
                    <div class="flex items-center justify-center gap-1.5 mt-1">
                        <span class="px-2.5 py-0.5 rounded-full text-[9px] font-bold uppercase tracking-wider font-mono bg-red-50 text-red-500 dark:bg-red-950/20 border border-red-200 dark:border-red-900/50"><?php echo h($current_user['role']); ?> Privilege</span>
                    </div>
                </div>

                <!-- Profile picture form (hidden initially) -->
                <form id="avatar-upload-form" method="POST" action="" enctype="multipart/form-data" class="space-y-2 pt-2 border-t border-slate-100 dark:border-slate-800/60 hidden">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="upload_avatar" value="1">
                    
                    <label class="block cursor-pointer bg-[#0066cc] hover:bg-[#0071e3] text-white text-xs py-2 px-3 rounded-xl transition-all font-semibold text-center select-none active-scale">
                        Upload Profile Picture
                        <input type="file" name="avatar_image" class="hidden" accept="image/*" onchange="this.form.submit()">
                    </label>
                    <p class="text-[9px] text-slate-400">JPG, JPEG, PNG (Max 2MB)</p>
                </form>
            </div>

            <!-- Right panel: Editable Text Details form directly on the page -->
            <div class="md:col-span-2 bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-8 rounded-2xl shadow-sm space-y-6">
                <h3 class="font-heading font-bold text-lg text-slate-900 dark:text-white pb-3 border-b border-slate-100 dark:border-slate-800/55">Profile Credentials</h3>
                
                <form action="" method="POST" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="update_bio" value="1">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <div class="space-y-1.5">
                            <label for="form-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Username</label>
                            <input type="text" name="name" id="form-name" required value="<?php echo h($current_user['name']); ?>" readonly
                                class="w-full bg-[#fafafc]/60 dark:bg-[#1a2336]/40 border border-slate-200 dark:border-slate-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white font-mono cursor-not-allowed">
                        </div>
                        
                        <div class="space-y-1.5">
                            <label for="form-email" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Email Address</label>
                            <input type="email" name="email" id="form-email" required value="<?php echo h($current_user['email']); ?>" readonly
                                class="w-full bg-[#fafafc]/60 dark:bg-[#1a2336]/40 border border-slate-200 dark:border-slate-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white cursor-not-allowed">
                        </div>

                        <div class="space-y-1.5">
                            <label for="form-first-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">First Name</label>
                            <input type="text" name="first_name" id="form-first-name" value="<?php echo h($current_user['first_name']); ?>" placeholder="First name" readonly
                                class="w-full bg-[#fafafc]/60 dark:bg-[#1a2336]/40 border border-slate-200 dark:border-slate-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white cursor-not-allowed">
                        </div>

                        <div class="space-y-1.5">
                            <label for="form-last-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Last Name</label>
                            <input type="text" name="last_name" id="form-last-name" value="<?php echo h($current_user['last_name']); ?>" placeholder="Last name" readonly
                                class="w-full bg-[#fafafc]/60 dark:bg-[#1a2336]/40 border border-slate-200 dark:border-slate-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white cursor-not-allowed">
                        </div>

                        <div class="sm:col-span-2 space-y-1.5">
                            <label for="form-company-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Company Name</label>
                            <input type="text" name="company_name" id="form-company-name" value="<?php echo h($current_user['company_name']); ?>" placeholder="e.g. Dameosai Devs" readonly
                                class="w-full bg-[#fafafc]/60 dark:bg-[#1a2336]/40 border border-slate-200 dark:border-slate-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white cursor-not-allowed">
                        </div>
                    </div>

                    <!-- Actions Panel (Save & Cancel, hidden initially) -->
                    <div id="form-actions-group" class="pt-4 border-t border-slate-100 dark:border-slate-800/60 flex items-center justify-end gap-3 hidden">
                        <button type="button" onclick="disableProfileEditing()" class="px-4 py-2.5 rounded-xl text-xs font-semibold border border-slate-200 dark:border-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-900/40 transition-all cursor-pointer">Cancel</button>
                        <button type="submit" class="bg-[#0066cc] hover:bg-[#0071e3] text-white px-6 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all active-scale cursor-pointer">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</main>

<script>
// Cache original values
const originalProfileValues = {
    name: "<?php echo h(addslashes($current_user['name'])); ?>",
    email: "<?php echo h(addslashes($current_user['email'])); ?>",
    first_name: "<?php echo h(addslashes($current_user['first_name'])); ?>",
    last_name: "<?php echo h(addslashes($current_user['last_name'])); ?>",
    company_name: "<?php echo h(addslashes($current_user['company_name'])); ?>"
};

const profileInputs = [
    document.getElementById('form-name'),
    document.getElementById('form-email'),
    document.getElementById('form-first-name'),
    document.getElementById('form-last-name'),
    document.getElementById('form-company-name')
];

const editTrigger = document.getElementById('edit-profile-trigger');
const avatarForm = document.getElementById('avatar-upload-form');
const actionButtons = document.getElementById('form-actions-group');

function enableProfileEditing() {
    // 1. Enable input fields
    profileInputs.forEach(input => {
        if (input) {
            input.removeAttribute('readonly');
            input.classList.remove('cursor-not-allowed', 'bg-[#fafafc]/60', 'dark:bg-[#1a2336]/40');
            input.classList.add('cursor-text', 'bg-white', 'dark:bg-[#1a2336]');
        }
    });
    
    // 2. Toggle buttons visibility
    if (editTrigger) editTrigger.classList.add('hidden');
    if (avatarForm) avatarForm.classList.remove('hidden');
    if (actionButtons) actionButtons.classList.remove('hidden');
}

function disableProfileEditing() {
    // 1. Reset input values and disable
    profileInputs.forEach(input => {
        if (input) {
            const field = input.name;
            input.value = originalProfileValues[field] || '';
            input.setAttribute('readonly', 'readonly');
            input.classList.remove('cursor-text', 'bg-white', 'dark:bg-[#1a2336]');
            input.classList.add('cursor-not-allowed', 'bg-[#fafafc]/60', 'dark:bg-[#1a2336]/40');
        }
    });
    
    // 2. Toggle buttons visibility
    if (editTrigger) editTrigger.classList.remove('hidden');
    if (avatarForm) avatarForm.classList.add('hidden');
    if (actionButtons) actionButtons.classList.add('hidden');
}
</script>

<?php
include '../assets/php/admin_footer.php';
?>
