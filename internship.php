<?php
/**
 * Dameosai - Engineering Internship Application Portal
 */
require_once 'db/config.php';

$error_message = '';
$success_message = '';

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
        $position = trim($_POST['position'] ?? '');
        $cover_letter = trim($_POST['cover_letter'] ?? '');
        
        // Basic fields check
        if (empty($name) || empty($email) || empty($phone) || empty($position)) {
            $error_message = "All core fields are required.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = "Please enter a valid email address.";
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
                $upload_dir = __DIR__ . '/uploads/resumes/';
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
                        $stmt = $pdo->prepare("INSERT INTO internships (name, email, phone, position, resume_path, cover_letter, status) VALUES (?, ?, ?, ?, ?, ?, 'pending')");
                        $stmt->execute([$name, $email, $phone, $position, $db_resume_path, $cover_letter]);
                        
                        $success_message = "Your internship application has been submitted successfully! Our HR team will contact you.";
                        log_activity('system', 'Received Internship Application', "Applicant: $name ($email)\nPosition: $position");
                        // Clear inputs
                        $_POST = [];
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
include 'assets/php/header.php';
?>
<?php if (is_recaptcha_enabled('internship')): ?>
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>
<?php

// Fetch all active internship positions from the database
try {
    $stmt = $pdo->query("SELECT * FROM internship_positions ORDER BY id ASC");
    $internships_list = $stmt->fetchAll();
} catch (PDOException $e) {
    $internships_list = [];
    $error_message = "Failed to load internship tracks: " . $e->getMessage();
}
?>

<!-- Title Banner (Parchment Tile) -->
<section data-aos="fade-up" class="py-20 bg-[#f5f5f7] dark:bg-[#1d1d1f] text-center border-b border-[#e0e0e0] dark:border-[#333333]">
    <div class="max-w-4xl mx-auto px-4 space-y-4">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Careers at Dameosai</span>
        <h1 class="font-display font-semibold text-4xl sm:text-5xl text-[#1d1d1f] dark:text-white tracking-apple-tight leading-tight mt-6">Dameosai Internship Programs</h1>
        <p class="text-sm sm:text-base text-[#7a7a7a] dark:text-slate-400 max-w-2xl mx-auto leading-relaxed font-normal">
            Accelerate your professional engineering credentials. Apply to our intensive, project-driven internship tracks designed by industry specialists.
        </p>
    </div>
</section>

<!-- Main Programs Catalog Grid -->
<section data-aos="fade-up" class="py-16 bg-white dark:bg-[#1d1d1f] font-text">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Alerts Feedback -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-error text-xs mb-8 max-w-3xl mx-auto"><?php echo h($error_message); ?></div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success text-xs mb-8 max-w-3xl mx-auto"><?php echo h($success_message); ?></div>
        <?php endif; ?>

        <?php if (count($internships_list) > 0): ?>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
                <?php foreach ($internships_list as $internship): ?>
                    <div class="bg-white dark:bg-[#1d1d1f] border border-[#e0e0e0] dark:border-[#333333] rounded-[18px] overflow-hidden hover:scale-[1.02] transition-all duration-300 flex flex-col justify-between group shadow-sm">
                        
                        <!-- Program Image Banner -->
                        <div class="relative h-56 bg-[#f5f5f7] dark:bg-[#2a2a2c] overflow-hidden border-b border-[#e0e0e0] dark:border-[#333333]">
                            <?php if (!empty($internship['image']) && file_exists($internship['image'])): ?>
                                <img src="<?php echo h($internship['image']); ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500 shadow-apple-product" alt="<?php echo h($internship['title']); ?>">
                            <?php else: ?>
                                <!-- Premium fallback -->
                                <div class="w-full h-full bg-[#f5f5f7] dark:bg-[#2a2a2c] flex items-center justify-center p-6 relative">
                                    <div class="text-center space-y-2 z-10">
                                        <span class="iconify text-[#0066cc] text-5xl mx-auto" data-icon="solar:notebook-bold"></span>
                                        <div class="text-[#7a7a7a] text-[10px] font-mono tracking-widest uppercase">Internship Track</div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Card Info Contents -->
                        <div class="p-6 flex-grow space-y-4 flex flex-col justify-between font-text">
                            <div class="space-y-2">
                                <h3 class="font-display font-semibold text-xl text-[#1d1d1f] dark:text-white tracking-apple-tight leading-snug group-hover:text-[#0066cc] dark:group-hover:text-[#2997ff] transition-colors"><?php echo h($internship['title']); ?></h3>
                                <p class="text-[#7a7a7a] text-xs sm:text-sm font-normal leading-relaxed">
                                    <?php echo h($internship['description']); ?>
                                </p>
                            </div>

                            <div class="pt-4 border-t border-[#e0e0e0] dark:border-[#333333] flex justify-between items-start gap-4">
                                <div class="space-y-1.5">
                                    <div class="flex items-center gap-1.5 text-xs text-[#7a7a7a]">
                                        <span class="iconify text-base text-[#0066cc]" data-icon="solar:clock-circle-bold"></span>
                                        <span>Duration: <strong class="font-semibold text-[#1d1d1f] dark:text-[#f5f5f7]"><?php echo h($internship['duration']); ?></strong></span>
                                    </div>
                                    <div class="flex items-center gap-1.5 text-xs text-[#7a7a7a]">
                                        <span class="iconify text-base text-[#10e36c]" data-icon="solar:tag-price-bold"></span>
                                        <span>Fee: 
                                            <?php if ($internship['discounted_price'] < $internship['original_price'] && $internship['discounted_price'] > 0): ?>
                                                <span class="line-through text-rose-500 mr-1"><?php echo number_format($internship['original_price'], 2); ?> PKR</span>
                                                <strong class="font-semibold text-[#1d1d1f] dark:text-[#f5f5f7]"><?php echo number_format($internship['discounted_price'], 2); ?> PKR</strong>
                                            <?php else: ?>
                                                <strong class="font-semibold text-[#1d1d1f] dark:text-[#f5f5f7]"><?php echo number_format($internship['original_price'], 2); ?> PKR</strong>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                    <?php if (!empty($internship['last_date'])): ?>
                                        <div class="flex items-center gap-1.5 text-xs text-[#7a7a7a]">
                                            <span class="iconify text-base text-rose-500" data-icon="solar:calendar-bold"></span>
                                            <span>Apply By: <strong class="font-semibold text-[#1d1d1f] dark:text-[#f5f5f7]"><?php echo h(date('M d, Y', strtotime($internship['last_date']))); ?></strong></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php 
                                $is_expired = false;
                                if (!empty($internship['last_date'])) {
                                    $is_expired = (strtotime($internship['last_date']) < strtotime(date('Y-m-d')));
                                }
                                if ($is_expired):
                                ?>
                                    <button disabled class="bg-[#f5f5f7] dark:bg-[#2a2a2c] text-[#7a7a7a] font-semibold px-4 py-1.5 rounded-full text-xs cursor-not-allowed border border-[#e0e0e0] dark:border-none shrink-0">Closed</button>
                                <?php else: ?>
                                    <button onclick="openApplyModal('<?php echo h($internship['title']); ?>')" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold px-4 py-1.5 rounded-full text-xs transition-all active-scale cursor-pointer shrink-0">Apply</button>
                                <?php endif; ?>
                            </div>
                        </div>

                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="max-w-md mx-auto text-center py-16 px-6 space-y-4 bg-white dark:bg-[#272729]/50 border border-[#e0e0e0] dark:border-[#333333] rounded-[24px] shadow-sm">
                <span class="text-5xl block animate-bounce">💼</span>
                <h3 class="font-display font-semibold text-lg text-[#1d1d1f] dark:text-white tracking-apple-tight">No Active Positions Available</h3>
                <p class="text-xs sm:text-sm text-[#7a7a7a] dark:text-slate-400 leading-relaxed">
                    We don't have any open internship tracks at the moment. Please check back later or subscribe to our newsletter for career updates!
                </p>
            </div>
        <?php endif; ?>

    </div>
</section>

<!-- Application submission Popup modal dialog -->
<div id="apply-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 font-text">
    <div class="bg-white dark:bg-[#272729] border border-[#e0e0e0] dark:border-[#333333] p-8 rounded-[18px] max-w-lg w-full relative shadow-apple-product flex flex-col max-h-[90vh]">
        
        <!-- Close button icon -->
        <button onclick="closeApplyModal()" class="absolute top-4 right-4 w-8 h-8 rounded-full hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-[#7a7a7a] cursor-pointer z-10">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="text-center space-y-2 mb-4 shrink-0">
            <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] block">Internship Application</span>
            <h3 class="font-display font-semibold text-2xl text-[#1d1d1f] dark:text-white tracking-apple-tight">Apply for Internship</h3>
            <p class="text-xs text-[#7a7a7a] font-normal">Tell us about your background and upload your resume.</p>
        </div>

        <form id="internship-application-form" method="POST" action="" enctype="multipart/form-data" class="space-y-4 pt-2 overflow-y-auto pr-2 flex-1 scrollbar-thin">
            <input type="hidden" name="apply_career" value="1">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <!-- Full Name field -->
            <div class="space-y-1">
                <label for="apply-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Full Name</label>
                <input type="text" id="apply-name" name="name" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter name" required value="<?php echo isset($_POST['name']) ? h($_POST['name']) : ''; ?>">
            </div>
            
            <!-- Email field -->
            <div class="space-y-1">
                <label for="apply-email" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Email Address</label>
                <input type="email" id="apply-email" name="email" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter email" required value="<?php echo isset($_POST['email']) ? h($_POST['email']) : ''; ?>">
            </div>

            <!-- Contact Number field -->
            <div class="space-y-1">
                <label for="apply-phone" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Contact Number</label>
                <input type="text" id="apply-phone" name="phone" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter phone number" required value="<?php echo isset($_POST['phone']) ? h($_POST['phone']) : ''; ?>">
            </div>

            <!-- Position Selector dropdown -->
            <div class="space-y-1">
                <label for="apply-position-select" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Selected Position Track</label>
                <select id="apply-position-select" name="position" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors h-[46px]" required>
                    <option value="" disabled selected class="dark:bg-[#1d1d1f]">Select Position</option>
                    <?php foreach ($internships_list as $internship): ?>
                        <option value="<?php echo h($internship['title']); ?>" class="dark:bg-[#1d1d1f]"><?php echo h($internship['title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Resume File Upload -->
            <div class="space-y-1 font-text">
                <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Upload Resume (PDF, DOC, DOCX - Max 5MB)</label>
                <input type="file" id="applicant-resume" name="resume" class="w-full px-4 py-2.5 rounded-xl border border-dashed border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-xs cursor-pointer focus:outline-none file:mr-4 file:py-1 file:px-3 file:rounded-full file:border-0 file:text-xs file:font-semibold file:bg-white dark:file:bg-[#1d1d1f] file:text-[#0066cc] hover:file:bg-slate-100" required>
            </div>

            <!-- Cover Letter text box -->
            <div class="space-y-1">
                <label for="apply-cover" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Cover Letter / Note (Optional)</label>
                <textarea id="apply-cover" name="cover_letter" rows="3" class="w-full px-4 py-3 rounded-xl border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Introduce yourself or paste cover letter..."><?php echo isset($_POST['cover_letter']) ? h($_POST['cover_letter']) : ''; ?></textarea>
            </div>

            <?php if (is_recaptcha_enabled('internship')): ?>
            <!-- Google reCAPTCHA widget -->
            <div class="py-2 flex justify-center">
                <div class="g-recaptcha" data-sitekey="<?php echo h(get_recaptcha_site_key()); ?>"></div>
            </div>
            <?php endif; ?>

            <button type="submit" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold w-full py-3.5 rounded-full transition-all active-scale mt-2 text-sm cursor-pointer shadow-sm">Submit Application</button>
        </form>
    </div>
</div>

<script>
function openApplyModal(positionTitle) {
    const modal = document.getElementById("apply-modal");
    const select = document.getElementById("apply-position-select");
    if (modal && select) {
        select.value = positionTitle;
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

<script>
  document.addEventListener('DOMContentLoaded', function () {
    if (typeof AOS !== 'undefined') { AOS.init({ duration: 700, once: true, offset: 40, easing: 'ease-out-cubic' }); }
  });
  window.addEventListener('load', function () {
    if (typeof AOS !== 'undefined') { setTimeout(function () { AOS.refreshHard(); }, 350); }
  });
</script>

<?php include 'assets/php/footer.php'; ?>
