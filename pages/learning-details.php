<?php
/**
 * Dameosai - Secure Personal Details Submission Form
 */
require_once dirname(__DIR__) . '/assets/helper/helper.php';

ensure_learning_details_token_columns($pdo);

$error_message = '';
$success_message = $_SESSION['flash_learning_details_success'] ?? '';
unset($_SESSION['flash_learning_details_success']);
$app_id = (int)($_GET['app'] ?? 0);
$token = trim($_GET['token'] ?? '');

$app = null;
if ($app_id > 0) {
    try {
        $stmt = lms_db()->prepare("SELECT a.*, p.title AS program_title FROM learning_applications a JOIN learning_programs p ON a.program_id = p.id WHERE a.id = ?");
        $stmt->execute([$app_id]);
        $app = $stmt->fetch();
    } catch (PDOException $e) {
        $error_message = "Failed to load application record.";
    }
}

// Verify secure token to prevent tampering
$is_valid_token = false;
if ($app && preg_match('/^[a-f0-9]{64}$/', $token) && $app['status'] === 'reviewed' && empty($app['details_submitted']) && !empty($app['details_token_hash']) && hash_equals((string)$app['details_token_hash'], hash('sha256', $token)) && !empty($app['details_token_expires_at']) && strtotime($app['details_token_expires_at']) > time()) {
    $is_valid_token = true;
} else {
    if ($success_message === '') $error_message = "Invalid, expired, or already used personal-details link.";
}

// Handle details submission POST request
if ($is_valid_token && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh and try again.";
    } else {
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $dob = trim($_POST['dob'] ?? '');
        $residential_address = trim($_POST['residential_address'] ?? '');
        $permanent_address = trim($_POST['permanent_address'] ?? '');
        $cnic = trim($_POST['cnic'] ?? '');
        $guardian_name = trim($_POST['guardian_name'] ?? '');
        $gender = trim($_POST['gender'] ?? '');
        $blood_group = trim($_POST['blood_group'] ?? '');

        // Validation constraints
        if (empty($first_name) || empty($last_name) || empty($dob) || empty($residential_address) || empty($permanent_address) || empty($cnic) || empty($guardian_name) || empty($gender) || empty($blood_group)) {
            $error_message = "All fields are required to process your academic onboarding details.";
        } elseif (!preg_match('/^[A-Za-z\s]{1,15}$/', $first_name)) {
            $error_message = "First name must contain only characters and be at most 15 characters long.";
        } elseif (!preg_match('/^[A-Za-z\s]{1,15}$/', $last_name)) {
            $error_message = "Last name must contain only characters and be at most 15 characters long.";
        } elseif (!preg_match('/^[0-9]{1,13}$/', $cnic)) {
            $error_message = "CNIC must contain only numbers and must not exceed 13 digits.";
        } else {
            // Handle Profile Image Upload
            $profile_image_path = null;
            if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['profile_image'];
                $file_name = $file['name'];
                $file_size = $file['size'];
                $file_tmp = $file['tmp_name'];
                
                $allowed_exts = ['jpg', 'jpeg', 'png'];
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                
                if (!in_array($file_ext, $allowed_exts)) {
                    $error_message = "Only JPG, JPEG, and PNG images are allowed for the profile picture.";
                } elseif ($file_size > 5 * 1024 * 1024) { // 5MB limit
                    $error_message = "Profile image size must be below 5MB.";
                } else {
                    $upload_dir = upload_subdir('avatars');
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    $new_filename = 'profile_' . $app_id . '_' . time() . '.' . $file_ext;
                    $dest_path = $upload_dir . $new_filename;
                    
                    if (move_uploaded_file($file_tmp, $dest_path)) {
                        $profile_image_path = 'uploads/avatars/' . $new_filename;
                    } else {
                        $error_message = "Failed to upload profile image. Please try again.";
                    }
                }
            } else {
                $error_message = "Profile image is required.";
            }

            if (empty($error_message)) {
                try {
                    $stmt = lms_db()->prepare("UPDATE learning_applications SET first_name = ?, last_name = ?, dob = ?, residential_address = ?, permanent_address = ?, cnic = ?, guardian_name = ?, gender = ?, blood_group = ?, profile_image = ?, details_submitted = 1, details_token_hash = NULL, details_token_expires_at = NULL WHERE id = ? AND status = 'reviewed' AND details_submitted = 0 AND details_token_hash = ? AND details_token_expires_at > NOW()");
                    $stmt->execute([$first_name, $last_name, $dob, $residential_address, $permanent_address, $cnic, $guardian_name, $gender, $blood_group, $profile_image_path, $app_id, hash('sha256', $token)]);
                    if ($stmt->rowCount() !== 1) {
                        @unlink($dest_path);
                        $error_message = 'This link was already used or expired.';
                    } else {
                        log_activity('system', 'Student Submitted Learning Details', "Application ID: $app_id");
                        $_SESSION['flash_learning_details_success'] = "Your personal details have been submitted successfully.";
                        header('Location: ' . app_base_url() . 'learning-details', true, 303);
                        exit;
                    }
                } catch (PDOException $e) {
                    error_log('Learning details save error: ' . $e->getMessage()); $error_message = "Failed to save your details. Please try again later.";
                }
            }
        }
    }
}

$page_title = "Onboarding Personal Details Form";
include dirname(__DIR__) . '/assets/php/header.php';
?>

<!-- Form UI -->
<section data-aos="fade-up" class="home-section bg-[#f8fafc] font-text font-light text-slate-800">
    <div class="max-w-3xl mx-auto px-4 sm:px-6">
        <div class="detail-content-skeleton detail-content-skeleton-single" data-detail-skeleton aria-hidden="true">
            <div class="detail-skeleton-copy"><span class="site-skeleton-block site-skeleton-line site-skeleton-line-short"></span><span class="site-skeleton-block detail-skeleton-heading"></span><span class="site-skeleton-block site-skeleton-line site-skeleton-line-long"></span><span class="site-skeleton-block detail-skeleton-form-row"></span><span class="site-skeleton-block detail-skeleton-form-row"></span><span class="site-skeleton-block detail-skeleton-form-row"></span><span class="site-skeleton-block detail-skeleton-action"></span></div>
        </div>
        <noscript><style>[data-detail-skeleton]{display:none!important}[data-learning-detail-content]{display:block!important}</style></noscript>
        <div data-learning-detail-content hidden>
        
        <?php if (!empty($error_message) && !$is_valid_token): ?>
            <!-- Error Banner for Invalid Token -->
            <div data-aos="fade-up" class="bg-red-50 border border-red-100 text-red-600 p-6 rounded-[18px] text-center space-y-4 shadow-sm">
                <span class="iconify text-4xl mx-auto block" data-icon="solar:danger-bold"></span>
                <h3 class="font-display font-semibold text-lg text-slate-900">Verification Failed</h3>
                <p class="text-xs max-w-sm mx-auto leading-relaxed"><?php echo h($error_message); ?></p>
                <div class="pt-2">
                    <a href="index" class="bg-slate-100 text-slate-700 px-5 py-2.5 rounded-full text-xs font-bold uppercase tracking-wider">Return Home</a>
                </div>
            </div>
            
        <?php else: ?>
            
            <div class="space-y-6">
                <!-- Header Title -->
                <div class="text-center space-y-3">
                    <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Academic Onboarding</span>
                    <h2 class="font-display font-semibold text-2xl sm:text-3xl text-[#1d1d1f] tracking-apple-tight">Enrollment Credentials Form</h2>
                    <p class="text-[#7a7a7a] text-xs sm:text-sm font-normal max-w-md mx-auto leading-relaxed">
                        Please provide your coordinates below to finalize your registration for the program track: <strong class="text-[#0066ff]"><?php echo h($app['program_title']); ?></strong>.
                    </p>
                </div>

                <?php if (!empty($error_message)): ?>
                    <div class="bg-red-50 border border-red-100 text-red-600 p-4 rounded-xl text-xs">
                        <?php echo h($error_message); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($success_message) || ($app && $app['details_submitted'] == 1)): ?>
                    <!-- Success Banner -->
                    <div class="bg-blue-50 border border-blue-100 text-[#0066ff] p-6 rounded-[18px] text-center space-y-4 shadow-sm animate-fade-in">
                        <span class="iconify text-4xl mx-auto block text-[#0066ff]" data-icon="solar:check-circle-bold"></span>
                        <h3 class="font-display font-semibold text-lg text-slate-900">Submission Complete</h3>
                        <p class="text-xs max-w-sm mx-auto leading-relaxed">
                            <?php echo !empty($success_message) ? h($success_message) : "You have already submitted your personal credentials form. Your application is under final processing by our learning portal coordinators."; ?>
                        </p>
                        <div class="pt-2">
                            <a href="index" class="bg-[#0066ff] hover:bg-[#0052cc] text-white px-6 py-2.5 rounded-full text-xs font-bold uppercase tracking-wider">Back to Dameosai</a>
                        </div>
                    </div>
                    
                <?php else: ?>
                    
                    <!-- Standard Form -->
                    <form data-aos="fade-up" method="POST" action="" enctype="multipart/form-data" class="bg-white border border-slate-200/80 p-5 sm:p-8 rounded-[18px] shadow-sm space-y-5">
                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                        
                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1">
                                <label for="first-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">First Name</label>
                                <input type="text" id="first-name" name="first_name" required placeholder="e.g. Ayesha" pattern="[A-Za-z\s]{1,15}" maxlength="15" title="First name must contain only characters and be at most 15 characters long"
                                    class="w-full px-4 py-2.5 rounded-full border border-slate-200/80 bg-white text-sm outline-none text-[#1d1d1f] focus:border-[#0066ff] transition-colors placeholder:text-[#7a7a7a]" autocomplete="given-name">
                            </div>
                            <div class="space-y-1">
                                <label for="last-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Last Name</label>
                                <input type="text" id="last-name" name="last_name" required placeholder="e.g. Siddiqa" pattern="[A-Za-z\s]{1,15}" maxlength="15" title="Last name must contain only characters and be at most 15 characters long"
                                    class="w-full px-4 py-2.5 rounded-full border border-slate-200/80 bg-white text-sm outline-none text-[#1d1d1f] focus:border-[#0066ff] transition-colors placeholder:text-[#7a7a7a]" autocomplete="family-name">
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1">
                                <label for="dob" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Date of Birth</label>
                                <input type="date" id="dob" name="dob" required
                                    class="w-full px-4 py-2.5 rounded-full border border-slate-200/80 bg-white text-sm outline-none text-[#1d1d1f] focus:border-[#0066ff] transition-colors" autocomplete="bday">
                            </div>
                            <div class="space-y-1">
                                <label for="cnic" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">CNIC / Passport No (Numbers only)</label>
                                <input type="text" id="cnic" name="cnic" required placeholder="e.g. 3740512345678" pattern="[0-9]{1,13}" maxlength="13" inputmode="numeric" title="CNIC must contain only numbers and be at most 13 digits long"
                                    class="w-full px-4 py-2.5 rounded-full border border-slate-200/80 bg-white text-sm outline-none text-[#1d1d1f] focus:border-[#0066ff] transition-colors placeholder:text-[#7a7a7a]" autocomplete="off">
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4">
                            <div class="space-y-1">
                                <label for="gender" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Gender</label>
                                <select id="gender" name="gender" required class="w-full px-4 py-2.5 rounded-full border border-slate-200/80 bg-white text-sm outline-none text-[#1d1d1f] focus:border-[#0066ff] transition-colors font-semibold">
                                    <option value="" disabled selected>Select Gender</option>
                                    <option value="Male">Male</option>
                                    <option value="Female">Female</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                            <div class="space-y-1">
                                <label for="blood-group" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Blood Group</label>
                                <select id="blood-group" name="blood_group" required class="w-full px-4 py-2.5 rounded-full border border-slate-200/80 bg-white text-sm outline-none text-[#1d1d1f] focus:border-[#0066ff] transition-colors font-semibold">
                                    <option value="" disabled selected>Select Blood Group</option>
                                    <option value="A+">A+</option>
                                    <option value="A-">A-</option>
                                    <option value="B+">B+</option>
                                    <option value="B-">B-</option>
                                    <option value="AB+">AB+</option>
                                    <option value="AB-">AB-</option>
                                    <option value="O+">O+</option>
                                    <option value="O-">O-</option>
                                </select>
                            </div>
                        </div>

                        <div class="space-y-1">
                            <label for="guardian-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Father / Guardian Name</label>
                            <input type="text" id="guardian-name" name="guardian_name" required placeholder="e.g. Muhammad Rasheed"
                                class="w-full px-4 py-2.5 rounded-full border border-slate-200/80 bg-white text-sm outline-none text-[#1d1d1f] focus:border-[#0066ff] transition-colors placeholder:text-[#7a7a7a]" autocomplete="name">
                        </div>

                        <div class="space-y-1">
                            <label for="residential-address" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Residential Address</label>
                            <textarea id="residential-address" name="residential_address" rows="3" required placeholder="Enter your current residential address details"
                                class="w-full px-4 py-3 rounded-xl border border-slate-200/80 bg-white text-sm outline-none text-[#1d1d1f] focus:border-[#0066ff] transition-colors placeholder:text-[#7a7a7a] leading-relaxed" autocomplete="street-address"></textarea>
                        </div>

                        <div class="space-y-1">
                            <label for="permanent-address" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Permanent Address</label>
                            <textarea id="permanent-address" name="permanent_address" rows="3" required placeholder="Enter your permanent address details (e.g. as on CNIC)"
                                class="w-full px-4 py-3 rounded-xl border border-slate-200/80 bg-white text-sm outline-none text-[#1d1d1f] focus:border-[#0066ff] transition-colors placeholder:text-[#7a7a7a] leading-relaxed" autocomplete="street-address"></textarea>
                        </div>

                        <div class="space-y-2">
                            <label for="profile-image" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Profile Image (Max 5MB)</label>
                            <div class="flex items-center gap-6">
                                <div class="flex-1">
                                    <input type="file" id="profile-image" name="profile_image" accept="image/png, image/jpeg, image/jpg" required
                                        class="w-full text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 cursor-pointer">
                                </div>
                                <div id="image-preview-container" class="w-[150px] h-[150px] border border-slate-200/80 rounded-[18px] overflow-hidden bg-slate-50 flex-shrink-0 flex items-center justify-center relative">
                                    <img loading="lazy" decoding="async" id="image-preview" src="#" alt="Preview" class="hidden w-full h-full object-cover">
                                    <span id="preview-placeholder" class="text-[10px] text-slate-400 text-center px-2">150x150 Preview</span>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="bg-[#0066ff] hover:bg-[#0052cc] text-white font-semibold w-full py-3.5 rounded-full transition-all active-scale text-sm cursor-pointer shadow-sm mt-3">Submit Credentials</button>
                        
                        <script>
                            document.getElementById('profile-image').addEventListener('change', function(event) {
                                const file = event.target.files[0];
                                if (file) {
                                    if (file.size > 5 * 1024 * 1024) {
                                        alert("File size exceeds 5MB limit!");
                                        event.target.value = '';
                                        return;
                                    }
                                    const reader = new FileReader();
                                    reader.onload = function(e) {
                                        const preview = document.getElementById('image-preview');
                                        const placeholder = document.getElementById('preview-placeholder');
                                        preview.src = e.target.result;
                                        preview.classList.remove('hidden');
                                        placeholder.classList.add('hidden');
                                    };
                                    reader.readAsDataURL(file);
                                }
                            });

                            // Restrict names to characters only (block digits/symbols)
                            document.getElementById('first-name').addEventListener('input', function(e) {
                                this.value = this.value.replace(/[^A-Za-z\s]/g, '');
                            });
                            document.getElementById('last-name').addEventListener('input', function(e) {
                                this.value = this.value.replace(/[^A-Za-z\s]/g, '');
                            });

                            // Restrict CNIC to numbers only (block characters/symbols)
                            document.getElementById('cnic').addEventListener('input', function(e) {
                                this.value = this.value.replace(/[^0-9]/g, '');
                            });
                        </script>
                    </form>
                    
				<?php endif; ?>
        <?php endif; ?>
        
        </div>
    </div>
</section>

<script>
(() => {
    const reveal = () => {
        const content = document.querySelector('[data-learning-detail-content]');
        const skeleton = document.querySelector('[data-detail-skeleton]');
        if (content) content.hidden = false;
        if (skeleton) skeleton.remove();
    };
    const start = performance.now();
    const onReady = () => window.setTimeout(reveal, Math.max(0, 350 - (performance.now() - start)));
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', onReady, { once: true });
    else onReady();
})();
</script>




<?php include dirname(__DIR__) . '/assets/php/footer.php'; ?>
