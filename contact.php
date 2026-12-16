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

<!-- Title Banner (Parchment Tile) -->
<section class="py-20 bg-[#f5f5f7] dark:bg-[#1d1d1f] text-center border-b border-[#e0e0e0] dark:border-[#333333]">
    <div class="max-w-4xl mx-auto px-4 space-y-4">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Get in Touch</span>
        <h1 class="font-display font-semibold text-4xl sm:text-5xl text-[#1d1d1f] dark:text-white tracking-apple-tight leading-tight mt-6">
            Contact Dameosai
        </h1>
    </div>
</section>

<!-- Content split Section -->
<section class="py-20 bg-white dark:bg-[#1d1d1f] font-text">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-16 items-start">
            
            <!-- Left Column: Contact details & Map -->
            <div class="space-y-10">
                <div class="space-y-6">
                    <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Headquarters</span>
                    <h2 class="font-display font-semibold text-3xl text-[#1d1d1f] dark:text-white tracking-apple-tight">Connect With Our Team</h2>
                    <p class="text-[#7a7a7a] text-sm sm:text-base font-normal leading-relaxed">
                        Have custom software specifications or queries about digital template licenses? Reach out directly and one of our representative will connect with you.
                    </p>
                </div>
                
                <!-- Detail cards list -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                    <!-- Email Card -->
                    <div class="bg-white dark:bg-[#2a2a2c]/40 border border-[#e0e0e0] dark:border-[#333333] p-6 rounded-[18px] flex items-start gap-4 shadow-sm">
                        <span class="w-10 h-10 rounded-full bg-[#fafafc] border border-[#e0e0e0] dark:bg-[#2a2a2c] dark:border-none text-[#0066cc] flex items-center justify-center text-xl shrink-0"><span class="iconify" data-icon="solar:letter-bold"></span></span>
                        <div class="min-w-0">
                            <h4 class="font-semibold text-sm text-[#1d1d1f] dark:text-white">Email Address</h4>
                            <a href="mailto:<?php echo h($contact_email); ?>" class="text-xs text-[#0066cc] dark:text-[#2997ff] hover:underline block mt-1 break-all"><?php echo h($contact_email); ?></a>
                        </div>
                    </div>

                    <!-- Phone Card -->
                    <div class="bg-white dark:bg-[#2a2a2c]/40 border border-[#e0e0e0] dark:border-[#333333] p-6 rounded-[18px] flex items-start gap-4 shadow-sm">
                        <span class="w-10 h-10 rounded-full bg-[#fafafc] border border-[#e0e0e0] dark:bg-[#2a2a2c] dark:border-none text-[#0066cc] flex items-center justify-center text-xl shrink-0"><span class="iconify" data-icon="solar:phone-bold"></span></span>
                        <div class="min-w-0">
                            <h4 class="font-semibold text-sm text-[#1d1d1f] dark:text-white">Phone Support</h4>
                            <span class="text-xs text-[#7a7a7a] block mt-1"><?php echo h($contact_phone); ?></span>
                        </div>
                    </div>

                    <!-- Address Card -->
                    <div class="col-span-full bg-white dark:bg-[#2a2a2c]/40 border border-[#e0e0e0] dark:border-[#333333] p-6 rounded-[18px] flex items-start gap-4 shadow-sm">
                        <span class="w-10 h-10 rounded-full bg-[#fafafc] border border-[#e0e0e0] dark:bg-[#2a2a2c] dark:border-none text-[#0066cc] flex items-center justify-center text-xl shrink-0"><span class="iconify" data-icon="solar:map-point-bold"></span></span>
                        <div class="min-w-0">
                            <h4 class="font-semibold text-sm text-[#1d1d1f] dark:text-white">Office Address</h4>
                            <p class="text-xs text-[#7a7a7a] mt-1 leading-relaxed"><?php echo h($contact_address); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Google Map Link -->
                <?php if (!empty($map_embed_link)): ?>
                    <div class="relative rounded-[18px] overflow-hidden shadow-sm aspect-video border border-[#e0e0e0] dark:border-[#333333]">
                        <iframe src="<?php echo h($map_embed_link); ?>" class="w-full h-full border-0" allowfullscreen="" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                    </div>
                <?php else: ?>
                    <!-- Google Map Placeholder -->
                    <div class="relative rounded-[18px] overflow-hidden shadow-sm aspect-video border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] flex items-center justify-center text-center text-[#7a7a7a]">
                        <div class="absolute inset-0 bg-cover bg-center" style="background-image: url('assets/images/map_placeholder.png'); opacity: 0.15;"></div>
                        <div class="relative z-10 space-y-2">
                            <span class="iconify text-4xl text-[#0066cc] mx-auto" data-icon="solar:map-point-bold"></span>
                            <h4 class="font-semibold text-sm text-[#1d1d1f] dark:text-[#f5f5f7]">Google Map Placeholder</h4>
                            <p class="text-xs max-w-xs mx-auto leading-relaxed">Map representation of Islamabad Software House office is loaded here in production.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Right Column: Contact form -->
            <div class="bg-white dark:bg-[#1d1d1f] border border-[#e0e0e0] dark:border-[#333333] p-8 sm:p-10 rounded-[18px] shadow-sm space-y-6">
                <div class="text-left">
                    <h3 class="font-display font-semibold text-xl text-[#1d1d1f] dark:text-white tracking-apple-tight">Send a Message</h3>
                    <p class="text-[#7a7a7a] text-xs font-normal mt-1">Please drop us your requests. We typically respond within 24 business hours.</p>
                </div>

                <!-- Alert Feedback messages -->
                <?php if (!empty($error_message)): ?>
                    <div class="alert alert-error text-xs"><?php echo h($error_message); ?></div>
                <?php endif; ?>
                <?php if (!empty($success_message)): ?>
                    <div class="alert alert-success text-xs"><?php echo h($success_message); ?></div>
                <?php endif; ?>

                <form id="contact-form" method="POST" action="" class="space-y-4">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    
                    <!-- Name -->
                    <div class="space-y-1">
                        <label for="contact-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Full Name</label>
                        <input type="text" id="contact-name" name="name" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter name" required value="<?php echo isset($_POST['name']) ? h($_POST['name']) : ''; ?>">
                    </div>

                    <!-- Email -->
                    <div class="space-y-1">
                        <label for="contact-email" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Email Address</label>
                        <input type="email" id="contact-email" name="email" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter email" required value="<?php echo isset($_POST['email']) ? h($_POST['email']) : ''; ?>">
                    </div>

                    <!-- Subject -->
                    <div class="space-y-1">
                        <label for="contact-subject" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Subject Title</label>
                        <input type="text" id="contact-subject" name="subject" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter subject" required value="<?php echo isset($_POST['subject']) ? h($_POST['subject']) : ''; ?>">
                    </div>

                    <!-- Message -->
                    <div class="space-y-1">
                        <label for="contact-body" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Message Body</label>
                        <textarea id="contact-body" name="message" rows="5" class="w-full px-4 py-3 rounded-xl border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Type details here..." required><?php echo isset($_POST['message']) ? h($_POST['message']) : ''; ?></textarea>
                    </div>

                    <?php if (is_recaptcha_enabled('contact')): ?>
                    <!-- Google reCAPTCHA widget -->
                    <div class="py-2 flex justify-center">
                        <div class="g-recaptcha" data-sitekey="<?php echo h(get_recaptcha_site_key()); ?>"></div>
                    </div>
                    <?php endif; ?>

                    <button type="submit" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold w-full py-3.5 rounded-full transition-all active-scale mt-2 text-sm cursor-pointer shadow-sm">Send Message</button>
                </form>
            </div>

        </div>
    </div>
</section>

<?php include 'assets/php/footer.php'; ?>