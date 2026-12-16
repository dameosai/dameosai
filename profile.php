<?php
/**
 * Dameosai - User Profile Panel
 */
require_once 'db/config.php';
require_login(); // Route guard: enforce user login

$page_title = "My Profile";
include 'assets/php/header.php';

$error_message = '';
$success_message = '';

// Handle Profile Updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token check failed. Please refresh.";
    } 
    // Action 1: Update Bio details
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
                    // Update session/current user data cache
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
    // Action 2: Upload Profile Avatar
    elseif (isset($_POST['upload_avatar'])) {
        if (!isset($_FILES['avatar_image']) || $_FILES['avatar_image']['error'] !== UPLOAD_ERR_OK) {
            $error_message = "Please select a valid image file to upload.";
        } else {
            $file = $_FILES['avatar_image'];
            $max_size = 2 * 1024 * 1024; // 2MB
            $allowed_exts = ['jpg', 'jpeg', 'png'];
            
            $file_info = pathinfo($file['name']);
            $file_ext = strtolower($file_info['extension'] ?? '');
            
            // Check mime
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            $allowed_mimes = ['image/jpeg', 'image/png', 'image/jpg'];
            
            if ($file['size'] > $max_size) {
                $error_message = "Avatar image size must be less than 2MB.";
            } elseif (!in_array($file_ext, $allowed_exts) || !in_array($mime_type, $allowed_mimes)) {
                $error_message = "Invalid file type. Only JPG, JPEG, and PNG images are accepted.";
            } else {
                // Ensure directory exists
                $upload_dir = __DIR__ . '/uploads/avatars/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                // Create unique filename
                $new_filename = 'avatar_' . $current_user['id'] . '_' . time() . '.' . $file_ext;
                $dest_path = $upload_dir . $new_filename;
                
                // Move file
                if (move_uploaded_file($file['tmp_name'], $dest_path)) {
                    $db_path = 'uploads/avatars/' . $new_filename;
                    
                    // Delete old profile picture if exists on disk
                    if ($current_user['profile_image'] && strpos($current_user['profile_image'], 'default') === false) {
                        $old_file = __DIR__ . '/' . $current_user['profile_image'];
                        if (file_exists($old_file)) {
                            unlink($old_file);
                        }
                    }
                    
                    // Save to database
                    $stmt = $pdo->prepare("UPDATE users SET profile_image = ? WHERE id = ?");
                    $stmt->execute([$db_path, $current_user['id']]);
                    
                    $current_user['profile_image'] = $db_path;
                    $success_message = "Avatar picture uploaded successfully.";
                    log_activity('auth', 'Avatar Picture Updated', "Path: $db_path");
                } else {
                    $error_message = "Failed to save the avatar file.";
                }
            }
        }
    }
}
?>

<!-- Title Banner -->
<section class="py-16 bg-slate-100 dark:bg-[#151D30]/20 text-center border-b border-slate-200/50 dark:border-slate-800/50">
    <div class="max-w-4xl mx-auto px-4">
        <span class="text-xs font-bold uppercase tracking-widest text-indigo-600 dark:text-violet-400">Control Panel</span>
        <h1 class="font-heading font-extrabold text-4xl text-slate-900 dark:text-white mt-1">My Account Profile</h1>
    </div>
</section>

<!-- Main Profile Management Section -->
<section class="py-16 bg-white dark:bg-[#0B0F19]">
    <div class="max-w-5xl mx-auto px-4">
        
        <!-- Alerts Feedback -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-error text-xs mb-6"><?php echo h($error_message); ?></div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success text-xs mb-6"><?php echo h($success_message); ?></div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 items-start">
            
            <!-- Sidebar Navigation Links for Profile/Settings -->
            <div class="bg-slate-50 dark:bg-[#151D30]/40 border border-slate-200/50 dark:border-slate-800/50 p-6 rounded-2xl space-y-2">
                <a href="profile" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-bold bg-indigo-600 text-white shadow-md shadow-indigo-600/10">
                    <span class="iconify text-lg" data-icon="solar:user-bold"></span> Profile Details
                </a>
                <a href="setting" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium text-slate-600 dark:text-slate-350 hover:bg-slate-100 dark:hover:bg-slate-800/60 hover:text-slate-900 dark:hover:text-white transition-colors">
                    <span class="iconify text-lg" data-icon="solar:settings-bold"></span> Preferences Settings
                </a>
                <a href="track-order" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium text-slate-600 dark:text-slate-350 hover:bg-slate-100 dark:hover:bg-slate-800/60 hover:text-slate-900 dark:hover:text-white transition-colors">
                    <span class="iconify text-lg" data-icon="solar:clipboard-list-bold"></span> Track Order
                </a>
            </div>

            <!-- Content Area (Avatar upload & Forms) -->
            <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-3 gap-8 items-start">
                
                <!-- Left Panel: Avatar update -->
                <div class="bg-slate-50 dark:bg-[#151D30]/40 border border-slate-200/50 dark:border-slate-800/50 p-6 rounded-2xl text-center space-y-4">
                    <div class="relative w-32 h-32 mx-auto rounded-full overflow-hidden border-4 border-indigo-500/20 shadow-inner">
                        <?php if ($current_user['profile_image']): ?>
                            <img src="<?php echo h($current_user['profile_image']); ?>" class="w-full h-full object-cover" alt="Avatar">
                        <?php else: ?>
                            <img src="assets/images/default_avatar.png" class="w-full h-full object-cover" alt="Avatar">
                        <?php endif; ?>
                    </div>
                    <div>
                        <h3 class="font-heading font-bold text-slate-900 dark:text-white"><?php echo h($current_user['name']); ?></h3>
                        <span class="text-xs text-slate-400 uppercase font-mono tracking-wider"><?php echo h($current_user['role']); ?> Account</span>
                    </div>
                    
                    <!-- Avatar File submit form (hidden initially) -->
                    <form id="avatar-upload-form" method="POST" action="" enctype="multipart/form-data" class="space-y-3 pt-2 border-t border-slate-200/50 dark:border-slate-800/55 hidden">
                        <input type="hidden" name="upload_avatar" value="1">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <label class="block cursor-pointer bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 hover:border-[#0066cc] text-[#0066cc] dark:text-[#2997ff] text-xs py-2 px-3 rounded-xl transition-all font-semibold active-scale">
                            Select Avatar File
                            <input type="file" name="avatar_image" class="hidden" accept="image/*" onchange="this.form.submit()">
                        </label>
                        <p class="text-[10px] text-slate-400">JPG, PNG (Max 2MB)</p>
                    </form>
                </div>

                <!-- Right Panel: Profile Forms -->
                <div class="md:col-span-2 bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 rounded-2xl space-y-4">
                    <div class="flex justify-between items-center pb-2 border-b border-slate-100 dark:border-slate-800/55">
                        <h3 class="font-heading font-bold text-lg text-slate-900 dark:text-white">Profile Details</h3>
                        <button type="button" id="edit-profile-trigger" onclick="enableProfileEditing()" class="flex items-center gap-1.5 bg-[#0066cc] hover:bg-[#0071e3] text-white px-3 py-1.5 rounded-xl text-[10px] font-bold shadow-sm transition-all active-scale">
                            <span class="iconify text-sm" data-icon="solar:pen-bold"></span> Edit Profile
                        </button>
                    </div>

                    <form action="" method="POST" class="space-y-4">
                        <input type="hidden" name="update_bio" value="1">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="space-y-1">
                            <label for="form-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Username</label>
                            <input type="text" id="form-name" name="name" required value="<?php echo h($current_user['name']); ?>" readonly
                                class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc]/60 dark:bg-[#2a2a2c]/40 text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a] font-mono cursor-not-allowed">
                        </div>
                        
                        <div class="space-y-1">
                            <label for="form-email" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Email Address</label>
                            <input type="email" id="form-email" name="email" required value="<?php echo h($current_user['email']); ?>" readonly
                                class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc]/60 dark:bg-[#2a2a2c]/40 text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a] cursor-not-allowed">
                        </div>

                        <div class="space-y-1">
                            <label for="form-first-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">First Name</label>
                            <input type="text" id="form-first-name" name="first_name" value="<?php echo h($current_user['first_name']); ?>" placeholder="First name" readonly
                                class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc]/60 dark:bg-[#2a2a2c]/40 text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a] cursor-not-allowed">
                        </div>

                        <div class="space-y-1">
                            <label for="form-last-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Last Name</label>
                            <input type="text" id="form-last-name" name="last_name" value="<?php echo h($current_user['last_name']); ?>" placeholder="Last name" readonly
                                class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc]/60 dark:bg-[#2a2a2c]/40 text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a] cursor-not-allowed">
                        </div>

                        <div class="space-y-1">
                            <label for="form-company-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Company Name</label>
                            <input type="text" id="form-company-name" name="company_name" value="<?php echo h($current_user['company_name']); ?>" placeholder="e.g. Dameosai Client" readonly
                                class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc]/60 dark:bg-[#2a2a2c]/40 text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a] cursor-not-allowed">
                        </div>
                        
                        <!-- Actions Panel (Save & Cancel, hidden initially) -->
                        <div id="form-actions-group" class="pt-4 border-t border-slate-100 dark:border-slate-800/60 flex items-center justify-end gap-3 hidden">
                            <button type="button" onclick="disableProfileEditing()" class="px-4 py-2.5 rounded-full text-xs font-semibold border border-slate-200 dark:border-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-900/40 transition-all cursor-pointer">Cancel</button>
                            <button type="submit" class="bg-[#0066cc] hover:bg-[#0071e3] text-white px-6 py-2.5 rounded-full text-xs font-semibold shadow-sm transition-all active-scale cursor-pointer">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div> <!-- End of Content Area -->
        </div> <!-- End of Main Grid -->
    </div>
</section>

<!-- Forms toggler dependency hook -->
<script src="assets/js/auth.js"></script>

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
            input.classList.remove('cursor-not-allowed', 'bg-[#fafafc]/60', 'dark:bg-[#2a2a2c]/40');
            input.classList.add('cursor-text', 'bg-[#fafafc]', 'dark:bg-[#2a2a2c]');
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
            input.classList.remove('cursor-text', 'bg-[#fafafc]', 'dark:bg-[#2a2a2c]');
            input.classList.add('cursor-not-allowed', 'bg-[#fafafc]/60', 'dark:bg-[#2a2a2c]/40');
        }
    });
    
    // 2. Toggle buttons visibility
    if (editTrigger) editTrigger.classList.remove('hidden');
    if (avatarForm) avatarForm.classList.add('hidden');
    if (actionButtons) actionButtons.classList.add('hidden');
}
</script>

<?php include 'assets/php/footer.php'; ?>
