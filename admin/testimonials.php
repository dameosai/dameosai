<?php
/**
 * Dameosai - Admin Testimonials & Reviews Moderator
 */
$page_title = "Manage Testimonials";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

$error_message = '';
$success_message = '';

$tab = $_GET['tab'] ?? 'pending';

// Handle Moderation actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    }
    // Action 1: Approve testimonial
    elseif (isset($_POST['approve_testimonial_id'])) {
        $test_id = (int)$_POST['approve_testimonial_id'];
        try {
            $stmt = $pdo->prepare("UPDATE testimonials SET status = 1 WHERE id = ?");
            $stmt->execute([$test_id]);
            $success_message = "Review approved successfully and is now live on the website.";
            log_activity('system', 'Approved Customer Review', "ID: $test_id");
        } catch (PDOException $e) {
            $error_message = "Failed to approve review.";
        }
    }
    // Action 2: Disapprove / Move back to pending
    elseif (isset($_POST['reject_testimonial_id'])) {
        $test_id = (int)$_POST['reject_testimonial_id'];
        try {
            $stmt = $pdo->prepare("UPDATE testimonials SET status = 0 WHERE id = ?");
            $stmt->execute([$test_id]);
            $success_message = "Review disapproved and moved back to pending list.";
            log_activity('system', 'Disapproved Customer Review', "ID: $test_id");
        } catch (PDOException $e) {
            $error_message = "Failed to disapprove review.";
        }
    }
    // Action 3: Delete review
    elseif (isset($_POST['delete_testimonial_id'])) {
        $test_id = (int)$_POST['delete_testimonial_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM testimonials WHERE id = ?");
            $stmt->execute([$test_id]);
            $success_message = "Review removed completely.";
            log_activity('system', 'Deleted Customer Review', "ID: $test_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete review record.";
        }
    }
    // Action 4: Save custom review from admin
    elseif (isset($_POST['save_custom_review'])) {
        $name = trim($_POST['name'] ?? '');
        $designation = trim($_POST['designation'] ?? '');
        $comment = trim($_POST['comment'] ?? '');
        $rating = intval($_POST['rating'] ?? 5);
        $status = isset($_POST['status']) ? 1 : 0;

        if (empty($name) || empty($designation) || empty($comment)) {
            $error_message = "All text fields are required.";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO testimonials (name, designation, comment, rating, status) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$name, $designation, $comment, $rating, $status]);
                $success_message = "Manual review record inserted successfully.";
                log_activity('system', 'Created Manual Customer Review', "Name: $name\nStatus: " . ($status ? 'Live' : 'Pending'));
            } catch (PDOException $e) {
                $error_message = "Failed to insert custom review.";
            }
        }
    }
    
    // Clear homepage cache on successful modifications
    if (!empty($success_message)) {
        @unlink(dirname(__DIR__) . '/db/cache_homepage.json');
    }
}

// Fetch testimonials based on tab
try {
    if ($tab === 'approved') {
        $stmt = $pdo->prepare("SELECT * FROM testimonials WHERE status = 1 ORDER BY created_at DESC");
    } else {
        $stmt = $pdo->prepare("SELECT * FROM testimonials WHERE status = 0 ORDER BY created_at DESC");
        $tab = 'pending';
    }
    $stmt->execute();
    $reviews = $stmt->fetchAll();
} catch (PDOException $e) {
    $reviews = [];
}
?>

<main class="flex-grow p-4 md:p-8 ml-0 transition-all duration-300 min-h-screen text-slate-800 dark:text-slate-200">
    <div class="max-w-7xl mx-auto space-y-6">
        
        <!-- Header -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Customer Reviews</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Moderate testimonials submitted anonymously or create new manual reviews.</p>
            </div>
            <button onclick="openCustomReviewModal()" class="flex items-center gap-2 bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all active-scale">
                <span class="iconify text-lg" data-icon="solar:add-circle-bold"></span> Add Manual Review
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

        <!-- Tabs Headers -->
        <div class="flex border-b border-slate-200 dark:border-slate-800">
            <a href="?tab=pending" class="px-5 py-3 border-b-2 font-semibold text-xs uppercase tracking-wider transition-colors <?php echo $tab === 'pending' ? 'border-[#0066cc] text-[#0066cc] dark:border-[#2997ff] dark:text-[#2997ff]' : 'border-transparent text-slate-400 hover:text-slate-650 dark:hover:text-slate-200'; ?>">
                Pending Moderation
            </a>
            <a href="?tab=approved" class="px-5 py-3 border-b-2 font-semibold text-xs uppercase tracking-wider transition-colors <?php echo $tab === 'approved' ? 'border-[#0066cc] text-[#0066cc] dark:border-[#2997ff] dark:text-[#2997ff]' : 'border-transparent text-slate-400 hover:text-slate-650 dark:hover:text-slate-200'; ?>">
                Approved Reviews
            </a>
        </div>

        <!-- List reviews -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <?php if (count($reviews) > 0): ?>
                <?php foreach ($reviews as $rev): ?>
                    <div class="bg-white dark:bg-[#151D30] border border-slate-200/60 dark:border-slate-800/80 rounded-2xl p-6 shadow-sm flex flex-col justify-between space-y-4">
                        <div class="space-y-3">
                            <div class="flex justify-between items-start gap-4">
                                <div>
                                    <h4 class="font-bold text-slate-900 dark:text-white text-base"><?php echo h($rev['name']); ?></h4>
                                    <span class="text-[10px] text-slate-400 dark:text-slate-500 font-semibold uppercase tracking-wider block mt-0.5"><?php echo h($rev['designation']); ?></span>
                                </div>
                                <div class="text-[#0066cc] dark:text-[#2997ff] text-base flex gap-0.5">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <span class="iconify" data-icon="<?php echo $i <= $rev['rating'] ? 'solar:star-bold' : 'solar:star-linear'; ?>"></span>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            <p class="text-sm text-slate-600 dark:text-slate-350 leading-relaxed italic">
                                "<?php echo h($rev['comment']); ?>"
                            </p>
                        </div>
                        
                        <div class="flex items-center justify-between border-t border-slate-100 dark:border-slate-800 pt-4 text-xs">
                            <span class="text-slate-400">Submitted: <?php echo date('Y-m-d H:i', strtotime($rev['created_at'])); ?></span>
                            <div class="flex items-center gap-3">
                                <?php if ($rev['status'] == 0): ?>
                                    <!-- Approve button -->
                                    <form action="" method="POST" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                        <input type="hidden" name="approve_testimonial_id" value="<?php echo $rev['id']; ?>">
                                        <button type="submit" class="bg-emerald-500 hover:bg-emerald-600 text-white px-3 py-1.5 rounded-lg font-semibold text-[11px] transition-all">
                                            Approve
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <!-- Reject button -->
                                    <form action="" method="POST" class="inline">
                                        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                        <input type="hidden" name="reject_testimonial_id" value="<?php echo $rev['id']; ?>">
                                        <button type="submit" class="bg-amber-500 hover:bg-amber-600 text-white px-3 py-1.5 rounded-lg font-semibold text-[11px] transition-all">
                                            Disapprove
                                        </button>
                                    </form>
                                <?php endif; ?>
                                
                                <!-- Delete button -->
                                 <button type="button" onclick="openDeleteReviewModal(<?php echo $rev['id']; ?>, '<?php echo h(addslashes($rev['name'])); ?>')" class="text-rose-600 dark:text-rose-455 hover:underline font-semibold text-[11px] cursor-pointer">
                                     Delete
                                 </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-span-full bg-white dark:bg-[#151D30] border border-slate-200/60 dark:border-slate-800/80 rounded-2xl p-12 text-center text-slate-400">
                    No reviews in this list currently.
                </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<!-- Add custom review Modal -->
<div id="review-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden">
        
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="font-bold text-slate-900 dark:text-white">Add Manual Review</h3>
            <button onclick="closeModal()" type="button" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200">
                <span class="iconify text-xl" data-icon="material-symbols:close"></span>
            </button>
        </div>
        
        <form action="" method="POST" class="p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <div class="space-y-1.5">
                <label for="form-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Full Name</label>
                <input type="text" name="name" id="form-name" required placeholder="e.g. Daniel Kowalski"
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
            </div>

            <div class="space-y-1.5">
                <label for="form-designation" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Designation</label>
                <input type="text" name="designation" id="form-designation" required placeholder="e.g. Lead Developer"
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
            </div>

            <div class="space-y-1.5">
                <label for="form-comment" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Comment</label>
                <textarea name="comment" id="form-comment" rows="4" required placeholder="Paste review contents..."
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white leading-relaxed"></textarea>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label for="form-rating" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Rating</label>
                    <select name="rating" id="form-rating"
                        class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
                        <option value="5">5 Stars (Excellent)</option>
                        <option value="4">4 Stars (Good)</option>
                        <option value="3">3 Stars (Average)</option>
                        <option value="2">2 Stars (Fair)</option>
                        <option value="1">1 Star (Poor)</option>
                    </select>
                </div>
                
                <div class="flex flex-col justify-end pb-3">
                    <label class="relative inline-flex items-center cursor-pointer select-none">
                        <input type="checkbox" name="status" id="form-status" value="1" checked class="sr-only peer">
                        <div class="w-10 h-6 bg-slate-200 dark:bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-500"></div>
                        <span class="ml-3 text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-widest font-display">Approve?</span>
                    </label>
                </div>
            </div>
            
            <div class="pt-4 flex items-center justify-end gap-3">
                <button type="button" onclick="closeModal()" class="px-4 py-2 rounded-xl text-xs font-semibold border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-900/40 transition-all">Cancel</button>
                <button type="submit" name="save_custom_review" class="bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2 rounded-xl text-xs font-semibold shadow-sm transition-all">Save Review</button>
            </div>
        </form>
    </div>
</div>

<!-- Custom Delete Confirmation Modal -->
<div id="delete-review-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center">
        <button type="button" onclick="closeDeleteReviewModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Customer Review?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed font-sans">
                    Are you sure you want to permanently delete the review submitted by <strong id="delete-review-sender-name" class="font-semibold text-slate-800 dark:text-slate-200"></strong>? This action cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" id="delete-review-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_testimonial_id" id="delete-review-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeDeleteReviewModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors border border-red-200/50 dark:border-red-900/50">Yes, Delete</button>
        </form>
    </div>
</div>

<script>
const modal = document.getElementById('review-modal');
const deleteReviewModal = document.getElementById('delete-review-confirm-modal');

function openCustomReviewModal() {
    modal.classList.remove('hidden');
}

function closeModal() {
    modal.classList.add('hidden');
}

function openDeleteReviewModal(id, senderName) {
    document.getElementById('delete-review-sender-name').textContent = senderName;
    document.getElementById('delete-review-id-input').value = id;
    deleteReviewModal.classList.remove('hidden');
    deleteReviewModal.classList.add('flex');
}

function closeDeleteReviewModal() {
    deleteReviewModal.classList.remove('flex');
    deleteReviewModal.classList.add('hidden');
}

modal.addEventListener('click', (e) => {
    if (e.target === modal) {
        closeModal();
    }
});

deleteReviewModal.addEventListener('click', (e) => {
    if (e.target === deleteReviewModal) {
        closeDeleteReviewModal();
    }
});
</script>
<?php include '../assets/php/admin_footer.php'; ?>
