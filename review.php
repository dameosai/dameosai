<?php
/**
 * Dameosai - Public Testimonial Submission Form
 */
require_once 'db/config.php';

$email = $_GET['email'] ?? '';
$token = $_GET['token'] ?? '';
$secret = "dameosai_review_secret_2026";
$expected_token = md5($email . $secret);

$authorized = false;
$already_submitted = false;

if (!empty($email) && !empty($token) && $token === $expected_token) {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM testimonials WHERE review_token = ?");
        $stmt->execute([$token]);
        if ($stmt->fetchColumn() > 0) {
            $already_submitted = true;
        } else {
            $authorized = true;
        }
    } catch (PDOException $e) {
        // Table or database error
    }
}

if (!$authorized && !$already_submitted) {
    // Redirect completely unauthorized users to homepage
    header('Location: index.php');
    exit;
}

$page_title = "Submit a Review";
include 'assets/php/header.php';

$error_message = '';
$success_message = '';

if ($already_submitted) {
    $error_message = "This secure review submission link has already been used to write a review. Thank you for your feedback!";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $authorized) {
    // CSRF verification
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh and try again.";
    } else {
        $name = trim($_POST['name'] ?? '');
        if (empty($name)) {
            $name = 'Anonymous';
        }
        $designation = trim($_POST['designation'] ?? '');
        if (empty($designation)) {
            $designation = 'Verified Client';
        }
        $comment = trim($_POST['comment'] ?? '');
        $rating = intval($_POST['rating'] ?? 5);

        if (empty($comment)) {
            $error_message = "The review comment field is required.";
        } elseif ($rating < 1 || $rating > 5) {
            $error_message = "Please select a rating between 1 and 5 stars.";
        } else {
            try {
                // Anonymous review defaults to status = 0 (Pending)
                $stmt = $pdo->prepare("INSERT INTO testimonials (name, designation, comment, rating, status, review_token) VALUES (?, ?, ?, ?, 0, ?)");
                $stmt->execute([$name, $designation, $comment, $rating, $token]);

                $success_message = "Thank you! Your review has been submitted and is pending administrator approval before it appears on the website.";
                log_activity('system', 'Received Customer Review', "From: $name ($designation)\nRating: $rating stars");
                
                // Clear homepage cache file on new review submissions
                @unlink(__DIR__ . '/db/cache_homepage.json');

                $authorized = false;
                $_POST = [];
            } catch (PDOException $e) {
                $error_message = "An error occurred while saving your review. Please try again later.";
            }
        }
    }
}
?>

<!-- Title Banner (Parchment Tile) -->
<section class="py-20 bg-[#f5f5f7] dark:bg-[#1d1d1f] text-center border-b border-[#e0e0e0] dark:border-[#333333] font-text">
    <div class="max-w-4xl mx-auto px-4 space-y-4">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Share Your Experience</span>
        <h1 class="font-display font-semibold text-4xl sm:text-5xl text-[#1d1d1f] dark:text-white tracking-apple-tight leading-tight mt-6">
            Write a Review
        </h1>
        <p class="text-[#7a7a7a] dark:text-[#cccccc] text-xs sm:text-sm font-normal max-w-md mx-auto leading-relaxed">
            Your feedback helps us continuously refine our code architectures and customer support layers.
        </p>
    </div>
</section>

<!-- Form Section -->
<section class="py-20 bg-white dark:bg-[#1d1d1f] font-text">
    <div class="max-w-2xl mx-auto px-4">
        <div class="bg-white dark:bg-[#272729]/50 border border-[#e0e0e0] dark:border-[#333333] rounded-[24px] p-8 sm:p-12 shadow-sm relative overflow-hidden">
            <!-- Decorative blur glow -->
            <div class="absolute -top-16 -left-16 w-32 h-32 bg-blue-600/5 rounded-full blur-2xl pointer-events-none"></div>

            <?php if (!empty($error_message)): ?>
                <div class="bg-red-50 dark:bg-red-950/20 border border-red-100 dark:border-red-900/50 text-red-600 dark:text-red-400 p-4 rounded-xl text-sm mb-6 flex items-start gap-3">
                    <span class="iconify text-xl shrink-0 mt-0.5" data-icon="solar:danger-bold"></span>
                    <span><?php echo h($error_message); ?></span>
                </div>
            <?php endif; ?>

            <?php if (!empty($success_message)): ?>
                <div class="bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-100 dark:border-emerald-900/50 text-emerald-600 dark:text-emerald-450 p-6 rounded-xl text-sm mb-6 flex items-start gap-3">
                    <span class="iconify text-2xl shrink-0 mt-0.5" data-icon="solar:check-circle-bold"></span>
                    <div>
                        <h4 class="font-semibold text-emerald-800 dark:text-emerald-400 mb-1">Submission Successful!</h4>
                        <p><?php echo h($success_message); ?></p>
                    </div>
                </div>
            <?php elseif ($authorized): ?>
                <form action="review.php?email=<?php echo urlencode($email); ?>&token=<?php echo urlencode($token); ?>" method="POST" class="space-y-6">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    
                    <!-- Rating selector -->
                    <div class="space-y-2">
                        <label class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Your Rating</label>
                        <div class="flex items-center gap-2">
                            <input type="hidden" name="rating" id="rating-input" value="5">
                            <div class="flex gap-1.5 text-3xl select-none" id="star-selector">
                                <span class="cursor-pointer transition-all hover:scale-110" data-rating="1">★</span>
                                <span class="cursor-pointer transition-all hover:scale-110" data-rating="2">★</span>
                                <span class="cursor-pointer transition-all hover:scale-110" data-rating="3">★</span>
                                <span class="cursor-pointer transition-all hover:scale-110" data-rating="4">★</span>
                                <span class="cursor-pointer transition-all hover:scale-110" data-rating="5">★</span>
                            </div>
                            <span class="text-xs text-slate-400 font-medium ml-2" id="rating-label">5 Stars (Excellent)</span>
                        </div>
                    </div>
 
                    <!-- Full Name -->
                    <div class="space-y-2">
                        <label for="name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Full Name <span class="text-slate-400 lowercase">(optional)</span></label>
                        <input type="text" name="name" id="name" placeholder="e.g. Leave blank for Anonymous" value="<?php echo h($_POST['name'] ?? ''); ?>"
                            class="w-full bg-[#fafafc] dark:bg-[#202022] border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
                    </div>
 
                    <!-- Designation -->
                    <div class="space-y-2">
                        <label for="designation" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Designation / Company Role <span class="text-slate-400 lowercase">(optional)</span></label>
                        <input type="text" name="designation" id="designation" placeholder="e.g. Verified Client" value="<?php echo h($_POST['designation'] ?? ''); ?>"
                            class="w-full bg-[#fafafc] dark:bg-[#202022] border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
                    </div>
 
                    <!-- Comment -->
                    <div class="space-y-2">
                        <label for="comment" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Review Comment</label>
                        <textarea name="comment" id="comment" rows="5" required placeholder="Write details about your experience working with Dameosai..."
                            class="w-full bg-[#fafafc] dark:bg-[#202022] border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-3 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white leading-relaxed"><?php echo h($_POST['comment'] ?? ''); ?></textarea>
                    </div>
 
                    <!-- Submit Button -->
                    <div class="pt-2">
                        <button type="submit" class="w-full bg-[#0066cc] hover:bg-[#0071e3] text-white py-3.5 rounded-xl font-semibold transition-all active-scale text-xs shadow-md shadow-blue-500/10 uppercase tracking-wider">
                            Submit Review for Moderation
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Interactive Rating stars handler -->
<script>
document.addEventListener('DOMContentLoaded', () => {
    const starSelector = document.getElementById('star-selector');
    if (!starSelector) return;
    
    const stars = starSelector.querySelectorAll('[data-rating]');
    const ratingInput = document.getElementById('rating-input');
    const ratingLabel = document.getElementById('rating-label');
    
    const labels = {
        1: "1 Star (Poor)",
        2: "2 Stars (Fair)",
        3: "3 Stars (Good)",
        4: "4 Stars (Very Good)",
        5: "5 Stars (Excellent)"
    };
    
    const updateStars = (rating) => {
        stars.forEach(star => {
            const starVal = parseInt(star.getAttribute('data-rating'));
            if (starVal <= rating) {
                star.style.color = '#fbbf24'; // beautiful amber color
            } else {
                star.style.color = '#e5e7eb'; // light grey
            }
        });
        ratingInput.value = rating;
        ratingLabel.textContent = labels[rating];
    };
    
    stars.forEach(star => {
        star.addEventListener('click', () => {
            const rating = parseInt(star.getAttribute('data-rating'));
            updateStars(rating);
        });
        
        star.addEventListener('mouseenter', () => {
            const rating = parseInt(star.getAttribute('data-rating'));
            // Visual preview hover
            stars.forEach(s => {
                const sVal = parseInt(s.getAttribute('data-rating'));
                if (sVal <= rating) {
                    s.style.color = '#fbbf24';
                } else {
                    s.style.color = '#e5e7eb';
                }
            });
        });
    });
    
    starSelector.addEventListener('mouseleave', () => {
        // Reset to actual input rating value
        const activeRating = parseInt(ratingInput.value);
        updateStars(activeRating);
    });
    
    // Initial display sync
    updateStars(parseInt(ratingInput.value || 5));
});
</script>

<?php include 'assets/php/footer.php'; ?>
