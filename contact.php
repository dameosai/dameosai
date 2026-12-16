<?php
/**
 * Dameosai - Contact Information & Messaging Portal
 */
require_once 'db/config.php';

$page_title = "Contact Us";
include 'assets/php/header.php';
?>
<?php if (is_recaptcha_enabled('contact')): ?>
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>
<?php

$error_message = '';
$success_message = '';

// Handle Contact Form Submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF verification
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh and try again.";
    } elseif (!verify_recaptcha('contact')) {
        $error_message = "reCAPTCHA verification failed. Please verify you are not a robot.";
    } else {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $subject = trim($_POST['subject'] ?? '');
        $message = trim($_POST['message'] ?? '');
        
        if (empty($name) || empty($email) || empty($subject) || empty($message)) {
            $error_message = "All fields are required.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = "Please enter a valid email address.";
        } else {
            // Save to MySQL DB
            try {
                $stmt = $pdo->prepare("INSERT INTO messages (name, email, subject, message) VALUES (?, ?, ?, ?)");
                $stmt->execute([$name, $email, $subject, $message]);
                
                $success_message = "Thank you! Your message has been sent successfully. We will get back to you shortly.";
                log_activity('system', 'Received Contact Inquiry', "From: $name ($email)\nSubject: $subject");
                // Clear inputs
                $_POST = [];
            } catch (PDOException $e) {
                $error_message = "An error occurred while saving your message. Please try again later.";
            }
        }
    }
}

// Fetch site contact settings from database
try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('contact_email', 'contact_phone', 'contact_address', 'map_embed_link')");
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    $settings = [];
}

$contact_email = $settings['contact_email'] ?? 'info@dameosai.com';
$contact_phone = $settings['contact_phone'] ?? '+92 370 0643983';
$contact_address = $settings['contact_address'] ?? 'Small Industrial Estate DHA, Lahore, Pakistan';
$map_embed_link = $settings['map_embed_link'] ?? '';
?>

<!-- Contact Split Section (Reference Layout + Dameosai Logo Colors) -->
<section class="py-16 lg:py-20 bg-white dark:bg-[#09090b] font-text">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-stretch">

            <!-- Left Column: Get in touch Form -->
            <div class="lg:col-span-7 flex flex-col justify-center" data-aos="fade-up">
                <div class="mb-8">
                    <h1 class="font-display font-bold text-3xl sm:text-4xl text-[#0a0a0a] dark:text-white tracking-tight">Get in touch</h1>
                    <p class="text-slate-500 dark:text-slate-400 text-sm mt-2">Have a question or need help? We're here for you.</p>
                </div>

                <!-- Alert Feedback messages -->
                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-error text-xs mb-4"><?php echo h($error_message); ?></div>
                <?php endif; ?>
                <?php if (!empty($success_message)): ?>
                    <div class="alert alert-success text-xs mb-4"><?php echo h($success_message); ?></div>
                <?php endif; ?>

                <form id="contact-form" method="POST" action="" class="space-y-5">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <input type="hidden" name="subject" value="General Inquiry">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="contact-name" class="block text-xs font-semibold text-[#0a0a0a] dark:text-slate-200 mb-1.5">Your Name <span class="text-red-500">*</span></label>
                            <input type="text" id="contact-name" name="name" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 text-sm outline-none text-[#0a0a0a] dark:text-white focus:border-[#0066ff] focus:ring-2 focus:ring-[#0066ff]/15 transition-all placeholder:text-slate-400" placeholder="Name" required value="<?php echo isset($_POST['name']) ? h($_POST['name']) : ''; ?>">
                        </div>
                        <div>
                            <label for="contact-email" class="block text-xs font-semibold text-[#0a0a0a] dark:text-slate-200 mb-1.5">Email <span class="text-red-500">*</span></label>
                            <input type="email" id="contact-email" name="email" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 text-sm outline-none text-[#0a0a0a] dark:text-white focus:border-[#0066ff] focus:ring-2 focus:ring-[#0066ff]/15 transition-all placeholder:text-slate-400" placeholder="Email" required value="<?php echo isset($_POST['email']) ? h($_POST['email']) : ''; ?>">
                        </div>
                    </div>

                    <div>
                        <label for="contact-body" class="block text-xs font-semibold text-[#0a0a0a] dark:text-slate-200 mb-1.5">Your Message <span class="text-red-500">*</span></label>
                        <textarea id="contact-body" name="message" rows="6" class="w-full px-4 py-3 rounded-xl border border-slate-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 text-sm outline-none text-[#0a0a0a] dark:text-white focus:border-[#0066ff] focus:ring-2 focus:ring-[#0066ff]/15 transition-all placeholder:text-slate-400" placeholder="Enter Here" required><?php echo isset($_POST['message']) ? h($_POST['message']) : ''; ?></textarea>
                    </div>

                    <?php if (is_recaptcha_enabled('contact')): ?>
                    <div class="py-1 flex justify-start">
                        <div class="g-recaptcha" data-sitekey="<?php echo h(get_recaptcha_site_key()); ?>"></div>
                    </div>
                    <?php endif; ?>

                    <button type="submit" class="inline-flex items-center justify-center bg-[#0066ff] hover:bg-[#0052cc] text-white font-semibold px-7 py-3 rounded-full transition-all active-scale text-sm cursor-pointer shadow-md shadow-[#0066ff]/20">
                        Submit Message
                    </button>
                </form>
            </div>

            <!-- Right Column: Dark Info Card (Dameosai Black + Electric Blue Accent) -->
            <div class="lg:col-span-5" data-aos="fade-left" data-aos-delay="100">
                <div class="h-full bg-[#0a0f1c] text-white rounded-3xl p-8 sm:p-10 flex flex-col justify-between space-y-8 border border-[#0066ff]/20 shadow-xl">
                    <div class="space-y-8">
                        <div>
                            <h3 class="font-display font-semibold text-xl text-white mb-2">Address</h3>
                            <p class="text-slate-300 text-sm leading-relaxed"><?php echo h($contact_address); ?></p>
                        </div>

                        <div>
                            <h3 class="font-display font-semibold text-xl text-white mb-2">Contact</h3>
                            <p class="text-slate-300 text-sm">Phone : <a href="tel:<?php echo h($contact_phone); ?>" class="hover:text-[#0066ff] transition-colors"><?php echo h($contact_phone); ?></a></p>
                            <p class="text-slate-300 text-sm mt-1">Email : <a href="mailto:<?php echo h($contact_email); ?>" class="hover:text-[#0066ff] transition-colors"><?php echo h($contact_email); ?></a></p>
                        </div>
                    </div>

                    <div>
                        <h3 class="font-display font-semibold text-xl text-white mb-3">Follow</h3>
                        <div class="flex items-center gap-3">
                            <a href="https://x.com/dameosai" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white text-[#0a0a0a] hover:bg-[#0066ff] hover:text-white flex items-center justify-center transition-colors" aria-label="X">
                                <span class="iconify text-base" data-icon="ri:twitter-x-fill"></span>
                            </a>
                            <a href="https://instagram.com/dameosai" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white text-[#0a0a0a] hover:bg-[#0066ff] hover:text-white flex items-center justify-center transition-colors" aria-label="Instagram">
                                <span class="iconify text-base" data-icon="ri:instagram-line"></span>
                            </a>
                            <a href="https://linkedin.com/company/dameosai" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white text-[#0a0a0a] hover:bg-[#0066ff] hover:text-white flex items-center justify-center transition-colors" aria-label="LinkedIn">
                                <span class="iconify text-base" data-icon="ri:linkedin-fill"></span>
                            </a>
                            <a href="https://facebook.com/dameosai" target="_blank" rel="noopener" class="w-9 h-9 rounded-full bg-white text-[#0a0a0a] hover:bg-[#0066ff] hover:text-white flex items-center justify-center transition-colors" aria-label="Facebook">
                                <span class="iconify text-base" data-icon="ri:facebook-fill"></span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</section>

<!-- Full-Width Map Section -->
<section class="w-full h-[380px] bg-slate-100 dark:bg-zinc-900 border-t border-slate-200/70 dark:border-zinc-800 relative overflow-hidden" data-aos="fade-up">
    <?php if (!empty($map_embed_link)): ?>
        <iframe src="<?php echo h($map_embed_link); ?>" class="w-full h-full border-0 grayscale-[20%]" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
    <?php else: ?>
        <div class="w-full h-full flex items-center justify-center text-center px-4 relative">
            <div class="absolute inset-0 bg-cover bg-center opacity-25" style="background-image: url('assets/images/map_placeholder.png');"></div>
            <div class="relative z-10 flex flex-col items-center gap-2">
                <span class="w-12 h-12 rounded-full bg-[#0066ff]/15 text-[#0066ff] flex items-center justify-center">
                    <span class="w-4 h-4 rounded-full bg-[#0066ff] ring-4 ring-[#0066ff]/30"></span>
                </span>
                <p class="font-display font-semibold text-sm text-[#0a0a0a] dark:text-white"><?php echo h($contact_address); ?></p>
            </div>
        </div>
    <?php endif; ?>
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