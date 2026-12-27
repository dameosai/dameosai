<?php
/**
 * Dameosai - User Profile Panel
 */
require_once dirname(__DIR__) . '/db/config.php';
require_login(); // Route guard: enforce user login
$phone_stmt = $pdo->prepare('SELECT phone FROM users WHERE id = ?');
$phone_stmt->execute([$current_user['id']]);
$current_user['phone'] = $phone_stmt->fetchColumn() ?: '';

$page_title = "My Profile";
$error_message = '';
$success_message = $_SESSION['flash_profile_success'] ?? '';
unset($_SESSION['flash_profile_success']);
$base_url = app_base_url();
$profile_image_value = trim((string)($current_user['profile_image'] ?? ''));
$is_remote_profile_image = preg_match('#^https://#i', $profile_image_value) === 1;
$profile_image_path = $is_remote_profile_image ? '' : ltrim(str_replace('\\', '/', $profile_image_value), '/');
$profile_image_url = $is_remote_profile_image
    ? $profile_image_value
    : $base_url . implode('/', array_map('rawurlencode', explode('/', $profile_image_path)));
$address_page_value = filter_var($_GET['addresses_page'] ?? 1, FILTER_VALIDATE_INT);
$addresses_page = max(1, $address_page_value === false ? 1 : (int)$address_page_value);
$address_page_size = 5;
$address_offset = ($addresses_page - 1) * $address_page_size;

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
    $addresses_total = 0;
    $address_pages = 1;
}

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
                    // Update session/current user data cache
                    $current_user['name'] = $name;
                    $current_user['email'] = $email;
                    $current_user['phone'] = $phone;
                    $current_user['first_name'] = $first_name;
                    $current_user['last_name'] = $last_name;
                    $current_user['company_name'] = $company_name;
                    
                    log_activity('auth', 'Profile Details Updated', "User ID: {$current_user['id']}");
                    $_SESSION['flash_profile_success'] = $success_message;
                    header('Location: ' . app_base_url() . 'profile', true, 303);
                    exit;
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
            
            $allowed_mimes = ['image/jpeg', 'image/png'];
            
            if ($file['size'] > $max_size) {
                $error_message = "Avatar image size must be less than 2MB.";
            } elseif (!in_array($file_ext, $allowed_exts) || !in_array($mime_type, $allowed_mimes)) {
                $error_message = "Invalid file type. Only JPG, JPEG, and PNG images are accepted.";
            } else {
                // Ensure directory exists
                $upload_dir = upload_subdir('avatars');
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                // Create unique filename
                $file_ext = $mime_type === 'image/png' ? 'png' : 'jpg';
                $new_filename = 'avatar_' . $current_user['id'] . '_' . bin2hex(random_bytes(8)) . '.' . $file_ext;
                $dest_path = $upload_dir . $new_filename;
                
                // Move file
                if (move_uploaded_file($file['tmp_name'], $dest_path)) {
                    $db_path = 'uploads/avatars/' . $new_filename;
                    
                    // Delete old profile picture if exists on disk
                    // Save to database
                    $stmt = $pdo->prepare("UPDATE users SET profile_image = ? WHERE id = ?");
                    $stmt->execute([$db_path, $current_user['id']]);

                    if ($current_user['profile_image'] && strpos($current_user['profile_image'], 'default') === false) {
                        $old_file_real = resolve_upload_path((string)$current_user['profile_image'], 'avatars');
                        if ($old_file_real !== null) {
                            @unlink($old_file_real);
                        }
                    }
                    
                    $current_user['profile_image'] = $db_path;
                    $success_message = "Avatar picture uploaded successfully.";
                    log_activity('auth', 'Avatar Picture Updated', "Path: $db_path");
                    $_SESSION['dameosai_user']['profile_image'] = $db_path;
                    $_SESSION['flash_profile_success'] = $success_message;
                    header('Location: ' . app_base_url() . 'profile', true, 303);
                    exit;
                } else {
                    $error_message = "Failed to save the avatar file.";
                }
            }
        }
    }
}
include dirname(__DIR__) . '/assets/php/header.php';
?>

<main id="main-content" class="site-page-content">
<!-- Hero Banner (matching contact page design) -->
<section data-aos="fade-up" class="relative sky-hero-bg px-4 pb-12 pt-16 text-center sm:pb-14 sm:pt-20 font-text">
    <div class="mx-auto max-w-4xl space-y-4">
        <span class="home-eyebrow">Control Panel</span>
        <h1 class="home-hero-title font-display font-extrabold text-4xl text-[#0a0a0a] tracking-apple-tight sm:text-5xl">
            My Account Profile
        </h1>
        <span class="mx-auto block h-1 w-16 rounded-full bg-[#0066ff]" aria-hidden="true"></span>
    </div>
</section>

<!-- Main Profile Management Section (Full Width) -->
<section data-aos="fade-up" class="home-section bg-[#f8fafc] font-text">
    <div class="w-full max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Alerts Feedback -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-error text-xs mb-6"><?php echo h($error_message); ?></div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success text-xs mb-6"><?php echo h($success_message); ?></div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">

            <!-- Sidebar Navigation Links for Profile/Settings -->
            <div data-aos="fade-up" class="lg:col-span-3 bg-white border border-slate-200/80 p-5 sm:p-6 rounded-[18px] shadow-sm space-y-2">
                <a href="profile" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-semibold bg-[#0066ff] text-white shadow-md shadow-[#0066ff]/20">
                    <span class="iconify text-lg" data-icon="solar:user-bold"></span> Profile Details
                </a>
                <a href="setting" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-[#0a0a0a] transition-colors">
                    <span class="iconify text-lg" data-icon="solar:settings-bold"></span> Preferences Settings
                </a>
                <a href="track-order" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-[#0a0a0a] transition-colors">
                    <span class="iconify text-lg" data-icon="solar:clipboard-list-bold"></span> Track Order
                </a>
            </div>

            <!-- Content Area (Avatar upload & Forms) -->
            <div class="lg:col-span-9 grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">

                <!-- Left Panel: Avatar update -->
                <div data-aos="fade-up" class="lg:col-span-4 bg-white border border-slate-200/80 p-6 sm:p-8 rounded-[18px] shadow-sm text-center space-y-4">
                    <div class="relative w-32 h-32 mx-auto rounded-full overflow-hidden border-4 border-[#0066ff]/20 shadow-inner">
                        <?php if (!empty($current_user['profile_image'])): ?>
                            <img loading="lazy" decoding="async" src="<?php echo h($profile_image_url); ?><?php echo $is_remote_profile_image ? '' : '?v=' . rawurlencode((string)(@filemtime(dirname(__DIR__) . '/' . $profile_image_path) ?: time())); ?>" class="w-full h-full object-cover" alt="Avatar" onerror="this.hidden=true;this.nextElementSibling.classList.remove('hidden')">
                            <div class="hidden w-full h-full bg-[#eff6ff] text-[#0066ff] flex items-center justify-center text-5xl"><span class="iconify" data-icon="solar:user-circle-bold"></span></div>
                        <?php else: ?>
                            <div class="w-full h-full bg-[#eff6ff] text-[#0066ff] flex items-center justify-center text-5xl">
                                <span class="iconify" data-icon="solar:user-circle-bold"></span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div>
                        <h3 class="font-display font-bold text-lg text-[#0a0a0a]"><?php echo h($current_user['name']); ?></h3>
                        <span class="text-xs text-slate-400 uppercase font-mono tracking-wider"><?php echo h($current_user['role']); ?> Account</span>
                    </div>

                    <!-- Avatar File submit form (hidden initially) -->
                    <form id="avatar-upload-form" method="POST" action="" enctype="multipart/form-data" class="space-y-3 pt-3 border-t border-slate-100 hidden">
                        <input type="hidden" name="upload_avatar" value="1">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">

                        <label class="block cursor-pointer bg-white border border-slate-200 hover:border-[#0066ff] text-[#0066ff] text-xs py-2.5 px-4 rounded-xl transition-all font-semibold active-scale">
                            Select Avatar File
                            <input type="file" name="avatar_image" class="hidden" accept="image/*" onchange="this.form.submit()">
                        </label>
                        <p class="text-[10px] text-slate-400">JPG, PNG (Max 2MB)</p>
                    </form>
                </div>

                <!-- Right Panel: Profile Forms -->
                <div class="lg:col-span-8 bg-white border border-slate-200/80 p-6 sm:p-8 rounded-[18px] shadow-sm space-y-4">
                    <div class="flex justify-between items-center pb-3 border-b border-slate-100">
                        <h3 class="font-display font-bold text-xl text-[#0a0a0a]">Profile Details</h3>
                        <button type="button" id="edit-profile-trigger" onclick="enableProfileEditing()" class="flex items-center gap-1.5 bg-[#0066ff] hover:bg-[#0052cc] text-white px-4 py-2 rounded-full text-xs font-semibold shadow-md shadow-[#0066ff]/20 transition-all active-scale cursor-pointer">
                            <span class="iconify text-sm" data-icon="solar:pen-bold"></span> Edit Profile
                        </button>
                    </div>

                    <form action="" method="POST" class="space-y-4">
                        <input type="hidden" name="update_bio" value="1">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="space-y-1">
                            <label for="form-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Username</label>
                            <input type="text" id="form-name" name="name" required value="<?php echo h($current_user['name']); ?>" readonly
                                class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc]/60 text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a] font-mono cursor-not-allowed">
                        </div>
                        
                        <div class="space-y-1">
                            <label for="form-email" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Email Address</label>
                            <input type="email" id="form-email" name="email" required value="<?php echo h($current_user['email']); ?>" readonly
                                class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc]/60 text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a] cursor-not-allowed">
                        </div>

                        <div class="space-y-1">
                            <label for="form-first-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">First Name</label>
                            <input type="text" id="form-first-name" name="first_name" value="<?php echo h($current_user['first_name']); ?>" placeholder="First name" readonly
                                class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc]/60 text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a] cursor-not-allowed">
                        </div>

                        <div class="space-y-1">
                            <label for="form-last-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Last Name</label>
                            <input type="text" id="form-last-name" name="last_name" value="<?php echo h($current_user['last_name']); ?>" placeholder="Last name" readonly
                                class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc]/60 text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a] cursor-not-allowed">
                        </div>

                        <div class="space-y-1">
                            <label for="form-phone-local" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Mobile number</label>
                            <div class="relative flex items-stretch gap-2" id="user-phone-picker" data-phone-picker data-initial-editable="false">
                                <input type="hidden" id="form-phone" name="phone" data-phone-hidden value="<?php echo h($current_user['phone'] ?? ''); ?>">
                                <button type="button" data-phone-toggle disabled aria-label="Select country code"
                                    class="flex items-center gap-1.5 shrink-0 px-3.5 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc]/60 text-sm text-[#1d1d1f] outline-none focus:border-[#0066cc] transition-colors cursor-not-allowed">
                                    <span data-phone-flag class="flex items-center"></span>
                                    <span data-phone-code class="font-mono text-xs">+92</span>
                                    <span class="iconify text-slate-400 text-xs" data-icon="solar:alt-arrow-down-linear"></span>
                                </button>
                                <input type="tel" id="form-phone-local" data-phone-local placeholder="3001234567" autocomplete="tel-national" readonly
                                    class="w-full min-w-0 px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc]/60 text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors cursor-not-allowed">
                                <div data-phone-panel class="hidden absolute left-0 top-full mt-1.5 w-72 max-w-[calc(100vw-3rem)] bg-white border border-slate-200 rounded-2xl shadow-xl z-50 overflow-hidden">
                                    <div class="p-2 border-b border-slate-100">
                                        <input type="text" data-phone-search placeholder="Search country or code..."
                                            class="w-full px-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-[#0066cc]">
                                    </div>
                                    <div data-phone-list class="max-h-56 overflow-y-auto divide-y divide-slate-50"></div>
                                </div>
                            </div>
                            <p class="text-[10px] text-slate-500">Select your country code and enter your mobile number. Used for WhatsApp sign-in codes.</p>
                        </div>

                        <div class="space-y-1">
                            <label for="form-company-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Company Name</label>
                            <input type="text" id="form-company-name" name="company_name" value="<?php echo h($current_user['company_name']); ?>" placeholder="e.g. Dameosai Client" readonly
                                class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc]/60 text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a] cursor-not-allowed">
                        </div>
                        
                        <!-- Actions Panel (Save & Cancel, hidden initially) -->
                        <div id="form-actions-group" class="pt-4 border-t border-slate-100 flex items-center justify-end gap-3 hidden">
                            <button type="button" onclick="disableProfileEditing()" class="px-5 py-2.5 rounded-full text-xs font-semibold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">Cancel</button>
                            <button type="submit" class="bg-[#0066ff] hover:bg-[#0052cc] text-white px-6 py-2.5 rounded-full text-xs font-semibold shadow-md shadow-[#0066ff]/20 transition-all active-scale cursor-pointer">Save Changes</button>
                        </div>
                    </form>
                </div>

                <!-- Saved Addresses Card (Full Width of Content Column) -->
                <div data-aos="fade-up" class="lg:col-span-12 bg-white border border-slate-200/80 p-6 sm:p-8 rounded-[18px] shadow-sm space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3"><div><h3 class="font-display font-bold text-xl text-[#0a0a0a]">Saved Addresses</h3><p class="mt-1 text-xs text-slate-500">Shipping and billing addresses saved during checkout.</p></div><a href="checkout" class="text-xs font-semibold text-[#0066ff] hover:underline">Manage at checkout</a></div>
                    <?php if ($saved_addresses): ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            <?php foreach ($saved_addresses as $address): ?>
                                <article class="rounded-xl border border-slate-200 bg-slate-50/60 p-4"><div class="flex justify-between gap-3"><strong class="text-xs text-[#0a0a0a]"><?php echo h($address['name']); ?></strong><span class="rounded-full bg-[#0066ff]/10 px-2.5 py-1 text-[9px] font-semibold uppercase text-[#0066ff]"><?php echo h($address['address_type']); ?></span></div><p class="mt-2 text-xs leading-relaxed text-slate-600"><?php echo h($address['street']); ?><br><?php echo h($address['city']); ?><?php echo $address['state'] ? ', ' . h($address['state']) : ''; ?><br><?php echo h($address['phone']); ?></p></article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?><p class="rounded-xl border border-dashed border-slate-300 p-4 text-xs text-slate-500">No saved addresses yet. Address details are saved after checkout.</p><?php endif; ?>
                    <?php if ($address_pages > 1): ?><nav aria-label="Saved address pagination" class="flex items-center justify-between border-t border-slate-100 pt-3 text-xs"><span class="text-slate-500">Showing <?php echo $address_offset + 1; ?>–<?php echo min($addresses_total, $address_offset + count($saved_addresses)); ?> of <?php echo $addresses_total; ?></span><span class="flex gap-2"><?php if ($addresses_page > 1): ?><a class="text-[#0066ff]" href="?addresses_page=<?php echo $addresses_page - 1; ?>">Previous</a><?php endif; ?><?php if ($addresses_page < $address_pages): ?><a class="text-[#0066ff]" href="?addresses_page=<?php echo $addresses_page + 1; ?>">Next</a><?php endif; ?></span></nav><?php endif; ?>
                </div>
            </div> <!-- End of Content Area -->
        </div> <!-- End of Main Grid -->
    </div>
</section>
</main>

<!-- Forms toggler dependency hook -->
<script src="<?php echo h($base_url); ?>assets/js/auth.js"></script>
<script src="<?php echo h($base_url); ?>assets/js/phone-country.js"></script>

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
const phonePickerEl = document.getElementById('user-phone-picker');

const editTrigger = document.getElementById('edit-profile-trigger');
const avatarForm = document.getElementById('avatar-upload-form');
const actionButtons = document.getElementById('form-actions-group');

function enableProfileEditing() {
    profileInputs.forEach(input => {
        if (input) {
            input.removeAttribute('readonly');
            input.classList.remove('cursor-not-allowed', 'bg-[#fafafc]/60', 'dark:bg-[#2a2a2c]/40');
            input.classList.add('cursor-text', 'bg-[#fafafc]', 'dark:bg-[#2a2a2c]');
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
            input.classList.remove('cursor-text', 'bg-[#fafafc]', 'dark:bg-[#2a2a2c]');
            input.classList.add('cursor-not-allowed', 'bg-[#fafafc]/60', 'dark:bg-[#2a2a2c]/40');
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




<?php include dirname(__DIR__) . '/assets/php/footer.php'; ?>
