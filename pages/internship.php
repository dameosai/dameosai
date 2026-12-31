<?php
/**
 * Dameosai - Engineering Internship Application Portal
 */
require_once dirname(__DIR__) . '/assets/helper/helper.php';

$error_message = '';
$success_message = $_SESSION['flash_internship_success'] ?? '';
unset($_SESSION['flash_internship_success']);

$compensation_column = hrms_db()->query("SHOW COLUMNS FROM internship_positions LIKE 'compensation_type'")->fetch();
if (!$compensation_column) $pdo->exec("ALTER TABLE internship_positions ADD COLUMN compensation_type ENUM('paid','unpaid') NOT NULL DEFAULT 'unpaid'");

// Handle Career/Internship application upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply_career'])) {
    // CSRF verification
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security validation failed. Please refresh and try again.";
    } elseif (!verify_recaptcha('internship')) {
        $error_message = "reCAPTCHA verification failed. Please verify you are not a robot.";
    } else {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $position_id = (int)($_POST['position'] ?? 0);
        $position = '';
        $cover_letter = trim($_POST['cover_letter'] ?? '');
        
        // Basic fields check
        if (empty($name) || empty($email) || empty($phone) || $position_id < 1) {
            $error_message = "All core fields are required.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = "Please enter a valid email address.";
        } elseif (!($position_stmt = hrms_db()->prepare("SELECT title FROM internship_positions WHERE id = ? AND last_date >= CURRENT_DATE() LIMIT 1")) || !$position_stmt->execute([$position_id]) || !($position = (string)$position_stmt->fetchColumn())) {
            $error_message = "This internship is no longer accepting applications.";
        } elseif (!isset($_FILES['resume']) || $_FILES['resume']['error'] !== UPLOAD_ERR_OK) {
            $error_message = "Please upload your resume file.";
        } else {
            // Resume file validation
            $file = $_FILES['resume'];
            $max_size = 5 * 1024 * 1024; // 5MB
            $allowed_exts = ['pdf', 'doc', 'docx'];
            $file_info = pathinfo($file['name']);
            $file_ext = strtolower($file_info['extension'] ?? '');
            
            // Check file type
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime_type = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            $allowed_mimes = [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
            ];
            
            if ($file['size'] > $max_size) {
                $error_message = "The resume file size must be less than 5MB.";
            } elseif (!in_array($file_ext, $allowed_exts) || !in_array($mime_type, $allowed_mimes)) {
                $error_message = "Invalid file type. Only PDF and Word (.doc, .docx) formats are accepted.";
            } else {
                // Ensure upload folder exists
                $upload_dir = upload_subdir('resumes');
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                // Create unique filename
                $new_filename = 'resume_' . uniqid() . '.' . $file_ext;
                $dest_path = $upload_dir . $new_filename;
                
                // Move file
                if (move_uploaded_file($file['tmp_name'], $dest_path)) {
                    $db_resume_path = 'uploads/resumes/' . $new_filename;
                    
                    // Save to Database
                    try {
                        $stmt = hrms_db()->prepare("INSERT INTO internships (name, email, phone, position, resume_path, cover_letter, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')");
                        $stmt->execute([$name, $email, $phone, $position, $db_resume_path, $cover_letter]);
                        
                        log_activity('system', 'Received Internship Application', "Applicant: $name ($email)\nPosition: $position");
                        $_SESSION['flash_internship_success'] = "Your internship application has been submitted successfully! Our HR team will contact you.";
                        header('Location: ' . app_base_url() . 'internship', true, 303);
                        exit;
                    } catch (PDOException $e) {
                        // Cleanup uploaded file on DB fail
                        if (file_exists($dest_path)) {
                            unlink($dest_path);
                        }
                        $error_message = "A database error occurred. Please try again later.";
                    }
                } else {
                    $error_message = "Failed to save the uploaded file. Please verify directory permissions.";
                }
            }
        }
    }
}

$page_title = "Engineering Internship Portal";
include dirname(__DIR__) . '/assets/php/header.php';
?>
<?php if (is_recaptcha_enabled('internship')): ?>
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>
<?php

// Fetch all active internship positions from the database
try {
    $stmt = hrms_db()->query("SELECT * FROM internship_positions ORDER BY id ASC");
    $internships_list = $stmt->fetchAll();
    $open_internships = array_values(array_filter($internships_list, static fn($item) => !empty($item['last_date']) && $item['last_date'] >= date('Y-m-d')));
} catch (PDOException $e) {
    $internships_list = [];
    $open_internships = [];
    error_log('Internship load error: ' . $e->getMessage()); $error_message = "Failed to load internship tracks. Please try again later.";
}
?>

<!-- Title Banner (Parchment Tile) -->
<section class="relative sky-hero-bg px-4 pb-16 pt-24 text-center sm:pb-20 lg:pt-28 lg:pb-24" data-aos="fade-up">
    <div class="max-w-4xl mx-auto space-y-4">
        <span class="home-eyebrow">Careers at Dameosai</span>
        <h1 class="font-display font-extrabold text-4xl sm:text-5xl text-[#0a0a0a] tracking-apple-tight leading-tight home-hero-title">Dameosai Internship Programs</h1>
        <p class="text-base sm:text-lg text-slate-600 max-w-2xl mx-auto leading-relaxed font-normal">
            Accelerate your professional engineering credentials. Apply to our intensive, project-driven internship tracks designed by industry specialists.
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

        <?php if (count($internships_list) > 0): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <div class="site-card-skeleton md:col-span-2 lg:col-span-3" data-card-skeleton aria-hidden="true" hidden>
                    <?php for ($skeleton_card = 0; $skeleton_card < 3; $skeleton_card++): ?>
                        <div class="site-card-skeleton-card"><span class="site-skeleton-block site-skeleton-image h-56"></span><span class="site-skeleton-block site-skeleton-line site-skeleton-line-medium"></span><span class="site-skeleton-block site-skeleton-line site-skeleton-line-long"></span><span class="site-skeleton-block site-skeleton-line site-skeleton-line-long"></span></div>
                    <?php endfor; ?>
                </div>
                <?php foreach ($internships_list as $internship): ?>
                    <div data-aos="fade-up" class="bg-white border border-slate-200/80 rounded-[18px] overflow-hidden hover:scale-[1.02] transition-all duration-300 flex flex-col justify-between group shadow-sm">
                        
                        <!-- Program Image Banner -->
                        <div class="relative h-56 bg-[#f8fafc] overflow-hidden border-b border-slate-200/80">
                            <?php if (!empty($internship['image']) && resolve_upload_path((string)$internship['image']) !== null): ?>
                                <img loading="lazy" decoding="async" src="<?php echo h($base_url . ltrim($internship['image'], '/')); ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500 shadow-apple-product" alt="<?php echo h($internship['title']); ?>">
                            <?php else: ?>
                                <!-- Premium fallback -->
                                <div class="w-full h-full bg-[#f8fafc] flex items-center justify-center p-6 relative">
                                    <div class="text-center space-y-2 z-10">
                                        <span class="iconify text-[#0066ff] text-5xl mx-auto" data-icon="solar:notebook-bold"></span>
                                        <div class="text-[#7a7a7a] text-[10px] font-mono tracking-widest uppercase">Internship Track</div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Card Info Contents -->
                        <div class="p-6 flex-grow space-y-4 flex flex-col justify-between font-text">
                            <div class="space-y-2">
                                <h3 class="font-display font-semibold text-xl text-[#1d1d1f] tracking-apple-tight leading-snug group-hover:text-[#0066ff] transition-colors"><?php echo h($internship['title']); ?></h3>
                                <p class="text-[#7a7a7a] text-xs sm:text-sm font-normal leading-relaxed">
                                    <?php echo h($internship['description']); ?>
                                </p>
                            </div>

                            <div class="pt-4 border-t border-slate-200/80 flex justify-between items-start gap-4">
                                <div class="space-y-1.5">
                                    <div class="flex items-center gap-1.5 text-xs text-[#7a7a7a]">
                                        <span class="iconify text-base text-[#0066ff]" data-icon="solar:clock-circle-bold"></span>
                                        <span>Duration: <strong class="font-semibold text-[#1d1d1f]"><?php echo h($internship['duration']); ?></strong></span>
                                    </div>
                                    <div class="flex items-center gap-1.5 text-xs text-[#7a7a7a]">
                                        <span class="iconify text-base text-[#10e36c]" data-icon="solar:wallet-money-bold"></span>
                                        <span class="font-semibold text-[#1d1d1f]"><?php echo ($internship['compensation_type'] ?? 'unpaid') === 'paid' ? 'Paid internship' : 'Unpaid internship'; ?></span>
                                    </div>
                                    <?php if (!empty($internship['last_date'])): ?>
                                        <div class="flex items-center gap-1.5 text-xs text-[#7a7a7a]">
                                            <span class="iconify text-base text-rose-500" data-icon="solar:calendar-bold"></span>
                                            <span>Apply By: <strong class="font-semibold text-[#1d1d1f]"><?php echo h(date('M d, Y', strtotime($internship['last_date']))); ?></strong></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php 
                                $is_expired = empty($internship['last_date']) || $internship['last_date'] < date('Y-m-d');
                                if ($is_expired):
                                ?>
                                    <button disabled class="bg-[#f8fafc] text-[#7a7a7a] font-semibold px-4 py-1.5 rounded-full text-xs cursor-not-allowed border border-slate-200/80 shrink-0">Closed</button>
                                <?php else: ?>
                                    <button onclick="openApplyModal(<?php echo (int)$internship['id']; ?>)" class="bg-[#0066ff] hover:bg-[#0052cc] text-white font-semibold px-4 py-1.5 rounded-full text-xs transition-all active-scale cursor-pointer shrink-0">Apply</button>
                                <?php endif; ?>
                            </div>
                        </div>

                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="max-w-md mx-auto text-center py-16 px-6 space-y-4 bg-white border border-slate-200/80 rounded-[24px] shadow-sm">
                <span class="text-5xl block animate-bounce">💼</span>
                <h3 class="font-display font-semibold text-lg text-[#1d1d1f] tracking-apple-tight">No Active Positions Available</h3>
                <p class="text-xs sm:text-sm text-[#7a7a7a] leading-relaxed">
                    We don't have any open internship tracks at the moment. Please check back later or subscribe to our newsletter for career updates!
                </p>
            </div>
        <?php endif; ?>

    </div>
</section>

<!-- Application submission Popup modal dialog -->
<div id="apply-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 font-text">
    <div data-aos="fade-up" class="bg-white border border-slate-200/80 p-8 rounded-[18px] max-w-lg w-full relative shadow-apple-product flex flex-col max-h-[90vh]">
        
        <!-- Close button icon -->
        <button onclick="closeApplyModal()" class="absolute top-4 right-4 w-8 h-8 rounded-full hover:bg-slate-100 flex items-center justify-center text-[#7a7a7a] cursor-pointer z-10">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="text-center space-y-2 mb-4 shrink-0">
            <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] block">Internship Application</span>
            <h3 class="font-display font-semibold text-2xl text-[#1d1d1f] tracking-apple-tight">Apply for Internship</h3>
            <p class="text-xs text-[#7a7a7a] font-normal">Tell us about your background and upload your resume.</p>
        </div>

        <form id="internship-application-form" method="POST" action="" enctype="multipart/form-data" class="space-y-4 pt-2 overflow-y-auto pr-2 flex-1 scrollbar-thin">
            <input type="hidden" name="apply_career" value="1">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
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

            <!-- Contact Number field -->
            <div class="space-y-1">
                <label for="apply-phone" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Contact Number <span class="text-red-500">*</span></label>
                <input type="text" id="apply-phone" name="phone" class="w-full px-4 py-2.5 rounded-2xl border border-slate-200 bg-white shadow-sm text-sm outline-none text-[#1d1d1f] focus:border-blue-600 focus:ring-4 focus:ring-blue-100 transition-all placeholder:text-[#7a7a7a]" placeholder="Enter phone number" required value="<?php echo isset($_POST['phone']) ? h($_POST['phone']) : ''; ?>">
            </div>

            <!-- Position Selector dropdown -->
            <div class="space-y-1">
                <label for="apply-position-select" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Internship Position <span class="text-red-500">*</span></label>
                <div class="relative">
                    <select id="apply-position-select" name="position" class="appearance-none w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 pr-11 text-sm font-semibold text-slate-900 shadow-sm outline-none transition-all focus:border-blue-600 focus:ring-4 focus:ring-blue-100" required>
                        <option value="" disabled selected>Select an open internship</option>
                        <?php foreach ($open_internships as $internship): ?>
                            <option value="<?php echo (int)$internship['id']; ?>"><?php echo h($internship['title']); ?> · <?php echo ($internship['compensation_type'] ?? 'unpaid') === 'paid' ? 'Paid' : 'Unpaid'; ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="iconify pointer-events-none absolute right-4 top-1/2 -translate-y-1/2 text-blue-600" data-icon="solar:alt-arrow-down-linear"></span>
                </div>
            </div>

            <!-- Resume File Upload -->
            <div class="space-y-1 font-text">
                <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Upload Resume (PDF, DOC, DOCX - Max 5MB)</label>
                <label for="applicant-resume" class="flex flex-col items-center gap-2 rounded-2xl border-2 border-dashed border-blue-200 bg-blue-50/50 p-5 text-center cursor-pointer hover:border-blue-500 hover:bg-blue-50 transition-colors focus-within:ring-4 focus-within:ring-blue-100">
                    <span class="iconify text-2xl text-blue-600" data-icon="solar:cloud-upload-bold"></span>
                    <span id="resume-file-name" class="text-xs font-semibold text-slate-700">Choose your resume</span>
                    <span class="text-[10px] text-slate-500">PDF, DOC or DOCX · up to 5 MB</span>
                    <input type="file" id="applicant-resume" name="resume" accept=".pdf,.doc,.docx" class="sr-only" required>
                </label>
            </div>

            <!-- Cover Letter text box -->
            <div class="space-y-1">
                <label for="apply-cover" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Cover Letter / Note (Optional)</label>
                <textarea id="apply-cover" name="cover_letter" rows="3" class="w-full px-4 py-3 rounded-xl border border-slate-200/80 bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-blue-600 focus:ring-4 focus:ring-blue-100 transition-all placeholder:text-[#7a7a7a]" placeholder="Introduce yourself or paste cover letter..."><?php echo isset($_POST['cover_letter']) ? h($_POST['cover_letter']) : ''; ?></textarea>
            </div>

            <?php if (is_recaptcha_enabled('internship')): ?>
            <!-- Google reCAPTCHA widget -->
            <div class="py-2 flex justify-center">
                <div class="g-recaptcha" data-sitekey="<?php echo h(get_recaptcha_site_key()); ?>"></div>
            </div>
            <?php endif; ?>

            <button type="submit" class="bg-[#0066ff] hover:bg-[#0052cc] text-white font-semibold w-full py-3.5 rounded-full transition-all active-scale mt-2 text-sm cursor-pointer shadow-sm">Submit Application</button>
        </form>
    </div>
</div>

<script>
document.getElementById("applicant-resume").addEventListener("change", function () {
    document.getElementById("resume-file-name").textContent = this.files?.[0]?.name || "Choose your resume";
});
function openApplyModal(positionId) {
    const modal = document.getElementById("apply-modal");
    const select = document.getElementById("apply-position-select");
    if (modal && select) {
        const option = [...select.options].find(item => item.value === String(positionId));
        if (!option) return;
        select.value = option.value;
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

// Close modal when clicking outside form box
document.getElementById("apply-modal").addEventListener("click", function(e) {
    if (e.target === this) {
        closeApplyModal();
    }
});
</script>




<?php include dirname(__DIR__) . '/assets/php/footer.php'; ?>
