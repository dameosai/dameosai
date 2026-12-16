<?php
/**
 * Dameosai - Admin Promotions & Subscriber Manager
 */
require_once '../db/config.php';

$page_title = "Promotions & Subscribers";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

$error_message = '';
$success_message = '';

$tab = $_GET['tab'] ?? 'subscribers';

// Handle Action Submissions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token check failed. Please refresh.";
    } 
    // Action 1: Delete Subscriber
    elseif (isset($_POST['delete_sub_id'])) {
        $sub_id = (int)$_POST['delete_sub_id'];
        try {
            // Fetch email for logging
            $stmt = $pdo->prepare("SELECT email FROM subscribers WHERE id = ?");
            $stmt->execute([$sub_id]);
            $sub = $stmt->fetch();
            $email = $sub ? $sub['email'] : 'Unknown';

            $stmt = $pdo->prepare("DELETE FROM subscribers WHERE id = ?");
            $stmt->execute([$sub_id]);
            $success_message = "Subscriber deleted successfully.";
            log_activity('system', 'Deleted Subscriber', "Subscriber ID: $sub_id\nEmail: $email");
        } catch (PDOException $e) {
            $error_message = "Failed to delete subscriber record.";
        }
    }
    // Action 2: Add / Edit Promo Code
    elseif (isset($_POST['save_coupon'])) {
        $coupon_id = (int)($_POST['coupon_id'] ?? 0);
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $discount = (int)($_POST['discount_percent'] ?? 0);
        $description = trim($_POST['description'] ?? '');
        $status = isset($_POST['status']) ? 1 : 0;

        if (empty($code) || $discount <= 0 || $discount > 100) {
            $error_message = "Please enter a valid coupon code and discount percentage (1-100).";
        } else {
            try {
                if ($coupon_id > 0) {
                    // Update
                    $stmt = $pdo->prepare("UPDATE coupons SET code = ?, discount_percent = ?, description = ?, status = ? WHERE id = ?");
                    $stmt->execute([$code, $discount, $description, $status, $coupon_id]);
                    $success_message = "Promo code updated successfully.";
                    log_activity('system', 'Updated Promo Code', "Coupon ID: $coupon_id\nCode: $code\nDiscount: $discount%");
                } else {
                    // Insert
                    $stmt = $pdo->prepare("INSERT INTO coupons (code, discount_percent, description, status) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$code, $discount, $description, $status]);
                    $success_message = "Promo code created successfully.";
                    log_activity('system', 'Created Promo Code', "Code: $code\nDiscount: $discount%");
                }
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $error_message = "A promo code with this name already exists.";
                } else {
                    $error_message = "Database error. Failed to save promo code.";
                }
            }
        }
    }
    // Action 3: Toggle Promo Status
    elseif (isset($_POST['toggle_coupon_id'])) {
        $coupon_id = (int)$_POST['toggle_coupon_id'];
        try {
            $stmt = $pdo->prepare("UPDATE coupons SET status = NOT status WHERE id = ?");
            $stmt->execute([$coupon_id]);
            $success_message = "Promo code status updated.";
        } catch (PDOException $e) {
            $error_message = "Failed to toggle status.";
        }
    }
    // Action 4: Delete Promo Code
    elseif (isset($_POST['delete_coupon_id'])) {
        $coupon_id = (int)$_POST['delete_coupon_id'];
        try {
            // Fetch code for logging
            $stmt = $pdo->prepare("SELECT code FROM coupons WHERE id = ?");
            $stmt->execute([$coupon_id]);
            $code = $stmt->fetchColumn();

            $stmt = $pdo->prepare("DELETE FROM coupons WHERE id = ?");
            $stmt->execute([$coupon_id]);
            $success_message = "Promo code deleted successfully.";
            log_activity('system', 'Deleted Promo Code', "Coupon ID: $coupon_id\nCode: $code");
        } catch (PDOException $e) {
            $error_message = "Failed to delete promo code.";
        }
    }
}

// Fetch Records based on active tab
$subscribers = [];
$coupons = [];

try {
    if ($tab === 'subscribers') {
        $stmt = $pdo->query("SELECT * FROM subscribers ORDER BY id DESC");
        $subscribers = $stmt->fetchAll();
    } else {
        $stmt = $pdo->query("SELECT * FROM coupons ORDER BY id DESC");
        $coupons = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    // Fail silently
}

// Generate comma-separated emails list for copy/paste
$emails_array = array_map(function($sub) {
    return $sub['email'];
}, $subscribers);
$emails_list_str = implode(', ', $emails_array);
?>

<div class="space-y-6">
    <div class="flex justify-between items-center">
        <div>
            <h1 class="font-heading font-extrabold text-2xl text-slate-900 dark:text-white">Promotions & Campaigns</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Manage newsletter subscribers, promo codes, and campaign metrics.</p>
        </div>
        
        <div>
            <?php if ($tab === 'subscribers'): ?>
                <button type="button" onclick="openEmailsListModal()" class="btn-primary flex items-center gap-2 text-xs font-semibold py-2.5 rounded-xl cursor-pointer">
                    <span class="iconify" data-icon="solar:users-group-two-rounded-bold"></span> Get Emails List
                </button>
            <?php else: ?>
                <button type="button" onclick="openCouponModal()" class="btn-primary flex items-center gap-2 text-xs font-semibold py-2.5 rounded-xl cursor-pointer">
                    <span class="iconify" data-icon="solar:plus-bold"></span> Add Promo Code
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Alert banners -->
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-error text-xs mb-4 p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl"><?php echo h($error_message); ?></div>
    <?php endif; ?>
    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success text-xs mb-4 p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl"><?php echo h($success_message); ?></div>
    <?php endif; ?>

    <!-- Navigation Tabs -->
    <div class="flex border-b border-slate-200 dark:border-slate-800">
        <a href="promotion?tab=subscribers" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors <?php echo $tab === 'subscribers' ? 'border-indigo-600 text-indigo-650 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-450 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-300' ?>">Newsletter Subscribers (<?php echo count($subscribers); ?>)</a>
        <a href="promotion?tab=coupons" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors <?php echo $tab === 'coupons' ? 'border-indigo-600 text-indigo-650 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-450 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-300' ?>">Promo Codes & Coupons</a>
    </div>

    <!-- TAB 1: SUBSCRIBERS LIST -->
    <?php if ($tab === 'subscribers'): ?>
        <div class="bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-400">
                            <th class="p-5 w-16">ID</th>
                            <th class="p-5">Subscriber Email</th>
                            <th class="p-5">Subscription Date</th>
                            <th class="p-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($subscribers) > 0): ?>
                            <?php $sn = count($subscribers); foreach ($subscribers as $sub): ?>
                                <tr class="border-b border-slate-100 dark:border-slate-800/30 hover:bg-slate-50/20 last:border-none transition-colors">
                                    <td class="p-5 font-mono text-slate-455"><?php echo $sn--; ?></td>
                                    <td class="p-5 font-bold text-slate-900 dark:text-white">
                                        <a href="mailto:<?php echo h($sub['email']); ?>" class="hover:underline hover:text-indigo-600 dark:hover:text-violet-400"><?php echo h($sub['email']); ?></a>
                                    </td>
                                    <td class="p-5 text-slate-455 dark:text-slate-400 font-mono"><?php echo date('Y-m-d H:i:s', strtotime($sub['created_at'])); ?></td>
                                    <td class="p-5 text-right">
                                         <div class="flex items-center justify-end gap-2.5">
                                             <!-- Send Direct Email marketing campaign -->
                                             <button type="button" onclick="openMailModal('<?php echo h(addslashes($sub['email'])); ?>', 'Special Offer from Dameosai!', 'promotion@dameosai.com')" class="text-slate-400 hover:text-indigo-600 dark:hover:text-violet-400 transition-colors p-1 cursor-pointer" title="Send Email">
                                                 <span class="iconify text-lg" data-icon="solar:letter-bold"></span>
                                             </button>
                                             <!-- Delete button -->
                                             <button type="button" onclick="openDeleteModal('<?php echo $sub['id']; ?>', '<?php echo h($sub['email']); ?>')" class="text-red-550 hover:text-red-700 p-1 cursor-pointer" title="Remove Subscriber">
                                                 <span class="iconify text-lg" data-icon="tabler:trash"></span>
                                             </button>
                                         </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="text-center py-12 text-slate-400">
                                    <div class="flex flex-col items-center justify-center space-y-2">
                                        <span class="iconify text-3xl text-slate-350" data-icon="solar:letter-opened-bold"></span>
                                        <span>No subscribers registered yet.</span>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- TAB 2: PROMO CODES -->
    <?php if ($tab === 'coupons'): ?>
        <div class="bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-400">
                            <th class="p-5">Promo Code</th>
                            <th class="p-5">Discount</th>
                            <th class="p-5">Description</th>
                            <th class="p-5 text-center">Status</th>
                            <th class="p-5">Created At</th>
                            <th class="p-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($coupons) > 0): ?>
                            <?php foreach ($coupons as $coupon): ?>
                                <tr class="border-b border-slate-100 dark:border-slate-800/30 hover:bg-slate-50/20 last:border-none transition-colors">
                                    <td class="p-5 font-mono font-bold text-indigo-600 dark:text-violet-400 text-sm">
                                        <?php echo h($coupon['code']); ?>
                                    </td>
                                    <td class="p-5 font-bold text-slate-900 dark:text-white"><?php echo $coupon['discount_percent']; ?>% OFF</td>
                                    <td class="p-5 text-slate-500 dark:text-slate-400 font-light"><?php echo h($coupon['description'] ?: 'No description provided.'); ?></td>
                                    <td class="p-5 text-center">
                                        <form method="POST" action="" class="inline-block">
                                            <input type="hidden" name="toggle_coupon_id" value="<?php echo $coupon['id']; ?>">
                                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                            <button type="submit" class="cursor-pointer transition-all">
                                                <?php if ($coupon['status'] == 1): ?>
                                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/20 dark:text-emerald-400 border border-emerald-250 dark:border-emerald-900/50">
                                                        Active
                                                    </span>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-50 text-slate-600 dark:bg-slate-800/40 dark:text-slate-455 border border-slate-200 dark:border-slate-800">
                                                        Inactive
                                                    </span>
                                                <?php endif; ?>
                                            </button>
                                        </form>
                                    </td>
                                    <td class="p-5 text-slate-455 dark:text-slate-400 font-mono"><?php echo date('Y-m-d H:i', strtotime($coupon['created_at'])); ?></td>
                                    <td class="p-5 text-right">
                                         <div class="flex items-center justify-end gap-3">
                                             <!-- Copy Auto-Apply promo link -->
                                             <button type="button" onclick="copyPromoLink('<?php echo h(addslashes($coupon['code'])); ?>')" class="text-slate-400 hover:text-indigo-600 dark:hover:text-violet-400 transition-colors p-1 cursor-pointer" title="Copy Auto-Apply Link">
                                                 <span class="iconify text-lg" data-icon="solar:link-bold"></span>
                                             </button>
                                             <!-- Edit coupon -->
                                             <button type="button" onclick="openCouponModal(<?php echo $coupon['id']; ?>, '<?php echo h(addslashes($coupon['code'])); ?>', <?php echo $coupon['discount_percent']; ?>, '<?php echo h(addslashes($coupon['description'])); ?>', <?php echo $coupon['status']; ?>)" class="text-slate-400 hover:text-indigo-600 dark:hover:text-violet-400 transition-colors p-1 cursor-pointer" title="Edit Promo Code">
                                                 <span class="iconify text-lg" data-icon="solar:pen-bold"></span>
                                             </button>
                                             <!-- Delete coupon -->
                                             <button type="button" onclick="openDeleteCouponModal('<?php echo $coupon['id']; ?>', '<?php echo h($coupon['code']); ?>')" class="text-red-550 hover:text-red-700 p-1 cursor-pointer" title="Remove Promo Code">
                                                 <span class="iconify text-lg" data-icon="tabler:trash"></span>
                                             </button>
                                         </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-12 text-slate-400">
                                    <div class="flex flex-col items-center justify-center space-y-2">
                                        <span class="iconify text-3xl text-slate-350" data-icon="solar:ticket-bold"></span>
                                        <span>No coupons / promo codes configured.</span>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Modal 1: Delete Subscriber Modal -->
<div id="delete-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <button type="button" onclick="closeDeleteModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50 animate-pulse">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Remove Subscriber?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to delete <strong id="delete-sub-email" class="font-semibold text-slate-900 dark:text-white"></strong> from the newsletter database? They will no longer receive updates.
                </p>
            </div>
        </div>
        <form method="POST" action="" id="delete-subscriber-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_sub_id" id="delete-sub-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <button type="button" onclick="closeDeleteModal()" class="w-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer transition-colors">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-755 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors border border-red-200/50 dark:border-red-900/55">Yes, Remove</button>
        </form>
    </div>
</div>

<!-- Modal 2: Get Emails List Modal -->
<div id="emails-list-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-lg w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <button type="button" onclick="closeEmailsListModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        <div class="space-y-4">
            <div class="w-16 h-16 bg-indigo-50 dark:bg-indigo-950/20 text-[#0066cc] dark:text-[#2997ff] rounded-full flex items-center justify-center text-3xl mx-auto border border-indigo-100 dark:border-indigo-900/50">
                <span class="iconify" data-icon="solar:users-group-two-rounded-bold"></span>
            </div>
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Subscribers Email List</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 font-light">
                    Copy these comma-separated email addresses directly into your newsletter campaign outbox (e.g. Mailchimp, SendGrid).
                </p>
            </div>
        </div>
        
        <div class="space-y-4">
            <textarea id="emails-textarea" readonly class="w-full h-32 p-3 text-xs font-mono border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900/40 rounded-xl outline-none select-all text-slate-700 dark:text-slate-350"><?php echo h($emails_list_str); ?></textarea>
            <div class="flex gap-3">
                <button type="button" onclick="closeEmailsListModal()" class="w-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer transition-colors">Close</button>
                <button type="button" onclick="copyEmailsToClipboard()" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors">Copy List</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal 3: Add / Edit Promo Code Modal -->
<div id="coupon-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-left animate-fade-in">
        <button type="button" onclick="closeCouponModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div>
            <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white" id="coupon-modal-title">Create Promo Code</h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Configure active discount codes for shopping carts.</p>
        </div>
        
        <form method="POST" action="" class="space-y-4">
            <input type="hidden" name="coupon_id" id="coupon-id-input" value="0">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="save_coupon" value="1">
            
            <div class="space-y-1.5">
                <label for="coupon-code" class="block text-[10px] font-bold uppercase tracking-widest text-slate-400">Coupon Code</label>
                <input type="text" name="code" id="coupon-code" required placeholder="e.g. SUMMER30" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#2a2a2c] text-xs font-mono uppercase outline-none focus:border-indigo-500 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="coupon-discount" class="block text-[10px] font-bold uppercase tracking-widest text-slate-400">Discount Percent (%)</label>
                <input type="number" name="discount_percent" id="coupon-discount" required min="1" max="100" placeholder="e.g. 30" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#2a2a2c] text-xs outline-none focus:border-indigo-500 dark:text-white">
            </div>

            <div class="space-y-1.5">
                <label for="coupon-desc" class="block text-[10px] font-bold uppercase tracking-widest text-slate-400">Campaign Description</label>
                <input type="text" name="description" id="coupon-desc" placeholder="e.g. 30% off summer campaign" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#2a2a2c] text-xs outline-none focus:border-indigo-500 dark:text-white">
            </div>

            <div class="flex items-center gap-2.5 pt-2">
                <input type="checkbox" name="status" id="coupon-status" value="1" checked class="w-4 h-4 rounded text-indigo-600 accent-indigo-600 border-slate-200 dark:border-slate-800 cursor-pointer">
                <label for="coupon-status" class="text-xs text-slate-700 dark:text-slate-350 cursor-pointer select-none">Mark Coupon as Active & Valid immediately</label>
            </div>
            
            <div class="flex gap-3 pt-4 border-t border-slate-200/50 dark:border-slate-800/50">
                <button type="button" onclick="closeCouponModal()" class="w-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer transition-colors">Cancel</button>
                <button type="submit" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors text-center">Save Promo</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 4: Delete Coupon Modal -->
<div id="delete-coupon-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <button type="button" onclick="closeDeleteCouponModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50 animate-pulse">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Promo Code?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete the promo code <strong id="delete-coupon-code" class="font-semibold text-slate-900 dark:text-white"></strong>? Active shopping carts referencing this code will lose the discount.
                </p>
            </div>
        </div>
        <form method="POST" action="" id="delete-coupon-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_coupon_id" id="delete-coupon-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <button type="button" onclick="closeDeleteCouponModal()" class="w-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer transition-colors">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-755 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors border border-red-200/50 dark:border-red-900/55">Yes, Delete</button>
        </form>
    </div>
</div>

<script>
// Tab 1: Subscribers list copy modal functions
function openEmailsListModal() {
    const modal = document.getElementById('emails-list-modal');
    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeEmailsListModal() {
    const modal = document.getElementById('emails-list-modal');
    if (modal) {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }
}

function copyEmailsToClipboard() {
    const textarea = document.getElementById('emails-textarea');
    if (textarea) {
        textarea.select();
        document.execCommand('copy');
        if (window.showToast) {
            window.showToast("Subscribers email list copied to clipboard!", "success");
        } else {
            alert("Copied to clipboard!");
        }
        closeEmailsListModal();
    }
}

// Delete Subscriber functions
function openDeleteModal(id, email) {
    const modal = document.getElementById('delete-confirm-modal');
    const emailEl = document.getElementById('delete-sub-email');
    const inputEl = document.getElementById('delete-sub-id-input');
    
    if (modal && emailEl && inputEl) {
        emailEl.textContent = email;
        inputEl.value = id;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeDeleteModal() {
    const modal = document.getElementById('delete-confirm-modal');
    if (modal) {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }
}

// Tab 2: Coupon form modal functions
function openCouponModal(id = 0, code = '', discount = '', desc = '', status = 1) {
    const modal = document.getElementById('coupon-modal');
    const titleEl = document.getElementById('coupon-modal-title');
    const idInput = document.getElementById('coupon-id-input');
    const codeInput = document.getElementById('coupon-code');
    const discountInput = document.getElementById('coupon-discount');
    const descInput = document.getElementById('coupon-desc');
    const statusCheckbox = document.getElementById('coupon-status');
    
    if (modal && titleEl && idInput && codeInput && discountInput && descInput && statusCheckbox) {
        idInput.value = id;
        codeInput.value = code;
        discountInput.value = discount;
        descInput.value = desc;
        statusCheckbox.checked = (status == 1);
        
        if (id > 0) {
            titleEl.textContent = "Edit Promo Code";
            codeInput.readOnly = true; // Lock code editing to avoid integrity issues
        } else {
            titleEl.textContent = "Create Promo Code";
            codeInput.readOnly = false;
        }
        
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeCouponModal() {
    const modal = document.getElementById('coupon-modal');
    if (modal) {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }
}

// Delete Coupon Modal functions
function openDeleteCouponModal(id, code) {
    const modal = document.getElementById('delete-coupon-modal');
    const codeEl = document.getElementById('delete-coupon-code');
    const inputEl = document.getElementById('delete-coupon-id-input');
    
    if (modal && codeEl && inputEl) {
        codeEl.textContent = code;
        inputEl.value = id;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeDeleteCouponModal() {
    const modal = document.getElementById('delete-coupon-modal');
    if (modal) {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }
}

// Copy auto-apply promotion cart link
function copyPromoLink(code) {
    // Generate full URL utilizing absolute siteUrl with trailing slash enforcement
    let baseSiteUrl = window.siteUrl || (window.location.origin + '/');
    if (!baseSiteUrl.endsWith('/')) {
        baseSiteUrl += '/';
    }
    const url = baseSiteUrl + "cart?coupon=" + encodeURIComponent(code);
    
    // Copy using temporary input
    const tempInput = document.createElement("input");
    tempInput.value = url;
    document.body.appendChild(tempInput);
    tempInput.select();
    document.execCommand("copy");
    document.body.removeChild(tempInput);
    
    if (window.showToast) {
        window.showToast("Auto-apply URL copied: " + code, "success");
    } else {
        alert("Link copied: " + url);
    }
}

// Close modals when clicking backdrop overlay
document.addEventListener('click', function(e) {
    const subDeleteModal = document.getElementById('delete-confirm-modal');
    const emailsModal = document.getElementById('emails-list-modal');
    const couponModal = document.getElementById('coupon-modal');
    const couponDeleteModal = document.getElementById('delete-coupon-modal');
    
    if (e.target === subDeleteModal) closeDeleteModal();
    if (e.target === emailsModal) closeEmailsListModal();
    if (e.target === couponModal) closeCouponModal();
    if (e.target === couponDeleteModal) closeDeleteCouponModal();
});
</script>

<?php
include '../assets/php/admin_footer.php';
?>
