<?php
/**
 * Dameosai - Admin Profile Panel
 */
$page_title = "Admin Profile";
require_once dirname(__DIR__) . '/db/config.php';
require_admin();

$error_message = $_SESSION['flash_admin_profile_error'] ?? '';
$success_message = $_SESSION['flash_admin_profile_success'] ?? '';
unset($_SESSION['flash_admin_profile_error'], $_SESSION['flash_admin_profile_success']);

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
        $phone = trim($_POST['phone'] ?? '');
        $phone = preg_replace('/[\s().-]+/', '', $phone);
        
        if (empty($name) || empty($email)) {
            $error_message = "Username and email fields cannot be empty.";
        } elseif ($phone !== '' && preg_match('/^\+[1-9][0-9]{7,14}$/', $phone) !== 1) {
            $error_message = "Enter a valid phone number with country code.";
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
                    $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, phone = ?, first_name = ?, last_name = ?, company_name = ? WHERE id = ?");
                    $stmt->execute([$name, $email, $phone ?: null, $first_name ?: null, $last_name ?: null, $company_name ?: null, $current_user['id']]);
                    
                    $success_message = "Profile details updated successfully.";
                    
                    // Update cache variables for session/layout
                    $current_user['name'] = $name;
                    $current_user['email'] = $email;
                    $current_user['phone'] = $phone;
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
                    $upload_dir = upload_subdir('avatars');
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    
                    $new_filename = 'avatar_' . $current_user['id'] . '_' . time() . '.' . $file_ext;
                    $dest_path = $upload_dir . $new_filename;
                    
                    if (move_uploaded_file($file['tmp_name'], $dest_path)) {
                        $db_path = 'uploads/avatars/' . $new_filename;
                        
                        // Delete old picture if not default
                        if ($current_user['profile_image'] && strpos($current_user['profile_image'], 'default') === false) {
                            $old_file = resolve_upload_path((string)$current_user['profile_image'], 'avatars');
                            if ($old_file !== null) {
                                @unlink($old_file);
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
    admin_prg_redirect('flash_admin_profile', $success_message, $error_message);
}
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

$profile_image_value = trim((string)($current_user['profile_image'] ?? ''));
$is_remote_profile_image = $profile_image_value !== ''
    && filter_var($profile_image_value, FILTER_VALIDATE_URL) !== false
    && strtolower((string)parse_url($profile_image_value, PHP_URL_SCHEME)) === 'https';
$profile_image_path = ltrim(str_replace('\\', '/', $profile_image_value), '/');
$profile_image_url = $is_remote_profile_image
    ? $profile_image_value
    : '../' . implode('/', array_map('rawurlencode', explode('/', $profile_image_path)));

$address_page_value = filter_var($_GET['addresses_page'] ?? 1, FILTER_VALIDATE_INT);
$addresses_page = max(1, $address_page_value === false ? 1 : (int)$address_page_value);
$address_page_size = 5;
$addresses_total = 0;
$address_pages = 1;
$address_offset = 0;
$saved_addresses = [];
try {
    $address_count_stmt = $pdo->prepare("SELECT COUNT(*) FROM addresses WHERE user_id = ?");
    $address_count_stmt->execute([$current_user['id']]);
    $addresses_total = (int)$address_count_stmt->fetchColumn();
    $address_pages = max(1, (int)ceil($addresses_total / $address_page_size));
    $addresses_page = min($addresses_page, $address_pages);
    $address_offset = ($addresses_page - 1) * $address_page_size;
    $address_stmt = $pdo->prepare("SELECT id, address_type, name, street, city, state, phone, created_at FROM addresses WHERE user_id = ? ORDER BY id DESC LIMIT $address_page_size OFFSET $address_offset");
    $address_stmt->execute([$current_user['id']]);
    $saved_addresses = $address_stmt->fetchAll();
} catch (PDOException $e) {
    $saved_addresses = [];
}
?>

<main class="admin-workspace space-y-6">
    <div class="mx-auto space-y-6">
        
        <!-- Header -->
        <div class="workspace-heading settings-heading flex justify-between items-center">
            <div>
                <span class="workspace-eyebrow">Your account</span>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">My profile</h1>
                <p class="text-xs text-slate-500 mt-1">Review and modify your administrator profile details or profile image directly.</p>
            </div>
            <!-- Edit Profile Button -->
            <button type="button" id="edit-profile-trigger" onclick="enableProfileEditing()" class="flex items-center gap-2 bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all active-scale">
                <span class="iconify text-base" data-icon="solar:pen-bold"></span> Edit Profile
            </button>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="bg-red-50 border border-red-100 text-red-600 p-4 rounded-xl text-sm flex items-start gap-3">
                <span class="iconify text-xl shrink-0 mt-0.5" data-icon="solar:danger-bold"></span>
                <span><?php echo h($error_message); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_message)): ?>
            <div class="bg-emerald-50 border border-emerald-100 text-emerald-600 p-4 rounded-xl text-sm flex items-start gap-3">
                <span class="iconify text-xl shrink-0 mt-0.5" data-icon="solar:check-circle-bold"></span>
                <span><?php echo h($success_message); ?></span>
            </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 items-start">
            <!-- Left panel: Avatar card and upload form -->
            <div class="workspace-card bg-white border border-slate-200/50 p-8 rounded-2xl text-center space-y-5 shadow-sm relative group">
                <div class="relative w-32 h-32 mx-auto rounded-full overflow-hidden border-4 border-[#0066ff]/20 shadow-inner">
                    <?php if (!empty($profile_image_value)): ?>
                        <img loading="lazy" decoding="async" src="<?php echo h($profile_image_url); ?>" class="w-full h-full object-cover" alt="Avatar" onerror="this.hidden=true;this.nextElementSibling.classList.remove('hidden')">
                        <div class="hidden w-full h-full bg-[#eff6ff] text-[#0066ff] flex items-center justify-center text-5xl">
                            <span class="iconify" data-icon="solar:user-circle-bold"></span>
                        </div>
                    <?php else: ?>
                        <div class="w-full h-full bg-[#eff6ff] text-[#0066ff] flex items-center justify-center text-5xl">
                            <span class="iconify" data-icon="solar:user-circle-bold"></span>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="space-y-1">
                    <h3 class="font-heading font-bold text-lg text-slate-900"><?php echo h($current_user['name']); ?></h3>
                    <div class="flex items-center justify-center gap-1.5 mt-1">
                        <span class="px-2.5 py-0.5 rounded-full text-[9px] font-bold uppercase tracking-wider font-mono bg-red-50 text-red-500 border border-red-200"><?php echo h($current_user['role']); ?> Privilege</span>
                    </div>
                </div>

                <!-- Profile picture form (hidden initially) -->
                <form id="avatar-upload-form" method="POST" action="" enctype="multipart/form-data" class="space-y-2 pt-2 border-t border-slate-100 hidden">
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
            <div class="workspace-card md:col-span-2 bg-white border border-slate-200/50 p-8 rounded-2xl shadow-sm space-y-6">
                <h3 class="font-heading font-bold text-lg text-slate-900 pb-3 border-b border-slate-100">Profile Credentials</h3>
                
                <form action="" method="POST" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="update_bio" value="1">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <div class="space-y-1.5">
                            <label for="form-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Username</label>
                            <input type="text" name="name" id="form-name" required value="<?php echo h($current_user['name']); ?>" readonly
                                class="w-full bg-[#fafafc]/60 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] transition-colors font-mono cursor-not-allowed">
                        </div>
                        
                        <div class="space-y-1.5">
                            <label for="form-email" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Email Address</label>
                            <input type="email" name="email" id="form-email" required value="<?php echo h($current_user['email']); ?>" readonly
                                class="w-full bg-[#fafafc]/60 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] transition-colors cursor-not-allowed">
                        </div>

                        <div class="space-y-1.5">
                            <label for="form-first-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">First Name</label>
                            <input type="text" name="first_name" id="form-first-name" value="<?php echo h($current_user['first_name']); ?>" placeholder="First name" readonly
                                class="w-full bg-[#fafafc]/60 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] transition-colors cursor-not-allowed">
                        </div>

                        <div class="space-y-1.5">
                            <label for="form-last-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Last Name</label>
                            <input type="text" name="last_name" id="form-last-name" value="<?php echo h($current_user['last_name']); ?>" placeholder="Last name" readonly
                                class="w-full bg-[#fafafc]/60 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] transition-colors cursor-not-allowed">
                        </div>

                        <div class="space-y-1.5">
                            <label for="form-phone-local" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Mobile number</label>
                            <div class="relative flex items-stretch gap-2" id="admin-phone-picker" data-phone-picker data-initial-editable="false">
                                <input type="hidden" name="phone" id="form-phone" data-phone-hidden value="<?php echo h($current_user['phone'] ?? ''); ?>">
                                <button type="button" data-phone-toggle disabled aria-label="Select country code"
                                    class="flex items-center gap-1.5 shrink-0 bg-[#fafafc]/60 border border-slate-200 rounded-xl px-3 py-2.5 text-sm text-slate-800 focus:outline-none focus:border-[#0066cc] transition-colors cursor-not-allowed">
                                    <span data-phone-flag class="flex items-center"></span>
                                    <span data-phone-code class="font-mono text-xs">+92</span>
                                    <span class="iconify text-slate-400 text-xs" data-icon="solar:alt-arrow-down-linear"></span>
                                </button>
                                <input type="tel" id="form-phone-local" data-phone-local placeholder="3001234567" autocomplete="tel-national" readonly
                                    class="w-full min-w-0 bg-[#fafafc]/60 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] transition-colors cursor-not-allowed">
                                <div data-phone-panel class="hidden absolute left-0 top-full mt-1.5 w-72 max-w-[calc(100vw-3rem)] bg-white border border-slate-200 rounded-xl shadow-xl z-50 overflow-hidden">
                                    <div class="p-2 border-b border-slate-100">
                                        <input type="text" data-phone-search placeholder="Search country or code..."
                                            class="w-full px-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:border-[#0066cc]">
                                    </div>
                                    <div data-phone-list class="max-h-56 overflow-y-auto divide-y divide-slate-50"></div>
                                </div>
                            </div>
                            <p class="text-[10px] text-slate-500">Select country code and enter your mobile number. Used for WhatsApp sign-in codes.</p>
                        </div>

                        <div class="sm:col-span-2 space-y-1.5">
                            <label for="form-company-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Company Name</label>
                            <input type="text" name="company_name" id="form-company-name" value="<?php echo h($current_user['company_name']); ?>" placeholder="e.g. Dameosai Devs" readonly
                                class="w-full bg-[#fafafc]/60 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] transition-colors cursor-not-allowed">
                        </div>
                    </div>

                    <!-- Actions Panel (Save & Cancel, hidden initially) -->
                    <div id="form-actions-group" class="pt-4 border-t border-slate-100 flex items-center justify-end gap-3 hidden">
                        <button type="button" onclick="disableProfileEditing()" class="px-4 py-2.5 rounded-xl text-xs font-semibold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">Cancel</button>
                        <button type="submit" class="bg-[#0066cc] hover:bg-[#0071e3] text-white px-6 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all active-scale cursor-pointer">Save Changes</button>
                    </div>
                </form>
            </div>

            <!-- Saved Addresses Card (matching profile/profile.php) -->
            <div class="workspace-card md:col-span-3 bg-white border border-slate-200/50 p-6 sm:p-8 rounded-2xl shadow-sm space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="font-heading font-bold text-lg text-slate-900">Saved Addresses</h3>
                        <p class="mt-1 text-xs text-slate-500">Shipping and billing addresses saved during checkout.</p>
                    </div>
                    <a href="../checkout" class="text-xs font-semibold text-[#0066ff] hover:underline">Manage at checkout</a>
                </div>
                <?php if ($saved_addresses): ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        <?php foreach ($saved_addresses as $address): ?>
                            <article class="rounded-xl border border-slate-200 bg-slate-50/60 p-4">
                                <div class="flex justify-between gap-3">
                                    <strong class="text-xs text-slate-900"><?php echo h($address['name']); ?></strong>
                                    <span class="rounded-full bg-[#0066ff]/10 px-2.5 py-1 text-[9px] font-semibold uppercase text-[#0066ff]"><?php echo h($address['address_type']); ?></span>
                                </div>
                                <p class="mt-2 text-xs leading-relaxed text-slate-600">
                                    <?php echo h($address['street']); ?><br>
                                    <?php echo h($address['city']); ?><?php echo $address['state'] ? ', ' . h($address['state']) : ''; ?><br>
                                    <?php echo h($address['phone']); ?>
                                </p>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="rounded-xl border border-dashed border-slate-300 p-4 text-xs text-slate-500">No saved addresses yet. Address details are saved after checkout.</p>
                <?php endif; ?>
                <?php if ($address_pages > 1): ?>
                    <nav aria-label="Saved address pagination" class="flex items-center justify-between border-t border-slate-100 pt-3 text-xs">
                        <span class="text-slate-500">Showing <?php echo $address_offset + 1; ?>–<?php echo min($addresses_total, $address_offset + count($saved_addresses)); ?> of <?php echo $addresses_total; ?></span>
                        <span class="flex gap-2">
                            <?php if ($addresses_page > 1): ?><a class="text-[#0066ff] hover:underline" href="?addresses_page=<?php echo $addresses_page - 1; ?>">Previous</a><?php endif; ?>
                            <?php if ($addresses_page < $address_pages): ?><a class="text-[#0066ff] hover:underline" href="?addresses_page=<?php echo $addresses_page + 1; ?>">Next</a><?php endif; ?>
                        </span>
                    </nav>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<script src="../assets/js/phone-country.js"></script>
<script>
// Cache original values
const originalProfileValues = {
    name: "<?php echo h(addslashes($current_user['name'])); ?>",
    email: "<?php echo h(addslashes($current_user['email'])); ?>",
    first_name: "<?php echo h(addslashes($current_user['first_name'])); ?>",
    last_name: "<?php echo h(addslashes($current_user['last_name'])); ?>",
    company_name: "<?php echo h(addslashes($current_user['company_name'])); ?>",
    phone: "<?php echo h(addslashes($current_user['phone'] ?? '')); ?>"
};

const profileInputs = [
    document.getElementById('form-name'),
    document.getElementById('form-email'),
    document.getElementById('form-first-name'),
    document.getElementById('form-last-name'),
    document.getElementById('form-company-name')
];
const phonePickerEl = document.getElementById('admin-phone-picker');

const editTrigger = document.getElementById('edit-profile-trigger');
const avatarForm = document.getElementById('avatar-upload-form');
const actionButtons = document.getElementById('form-actions-group');

function enableProfileEditing() {
    profileInputs.forEach(input => {
        if (input) {
            input.removeAttribute('readonly');
            input.classList.remove('cursor-not-allowed', 'bg-[#fafafc]/60');
            input.classList.add('cursor-text', 'bg-white');
        }
    });
    if (phonePickerEl && phonePickerEl.phonePicker) {
        phonePickerEl.phonePicker.setEditable(true);
    }
    if (editTrigger) editTrigger.classList.add('hidden');
    if (avatarForm) avatarForm.classList.remove('hidden');
    if (actionButtons) actionButtons.classList.remove('hidden');
}

function disableProfileEditing() {
    profileInputs.forEach(input => {
        if (input) {
            const field = input.name;
            input.value = originalProfileValues[field] || '';
            input.setAttribute('readonly', 'readonly');
            input.classList.remove('cursor-text', 'bg-white');
            input.classList.add('cursor-not-allowed', 'bg-[#fafafc]/60');
        }
    });
    if (phonePickerEl && phonePickerEl.phonePicker) {
        phonePickerEl.phonePicker.resetTo(originalProfileValues.phone);
        phonePickerEl.phonePicker.setEditable(false);
    }
    if (editTrigger) editTrigger.classList.remove('hidden');
    if (avatarForm) avatarForm.classList.add('hidden');
    if (actionButtons) actionButtons.classList.add('hidden');
}
</script>

<?php
include '../assets/php/admin_footer.php';
?>
