<?php
/**
 * Dameosai - Admin Contact Inquiries Inbox
 */
$page_title = "Inquiries Inbox";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

$error_message = '';
$success_message = '';

// Handle actions (Delete Message)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token check failed. Please refresh.";
    } elseif (isset($_POST['delete_msg_id'])) {
        $msg_id = (int)$_POST['delete_msg_id'];
        try {
            // Fetch message details for logging
            $stmt = $pdo->prepare("SELECT name, email, subject FROM messages WHERE id = ?");
            $stmt->execute([$msg_id]);
            $msg = $stmt->fetch();
            $msg_details = $msg ? "From: {$msg['name']} ({$msg['email']})\nSubject: {$msg['subject']}" : "Unknown Message";

            $stmt = $pdo->prepare("DELETE FROM messages WHERE id = ?");
            $stmt->execute([$msg_id]);
            $success_message = "Message log deleted successfully.";
            log_activity('system', 'Deleted Customer Inquiry', "Message ID: $msg_id\n$msg_details");
        } catch (PDOException $e) {
            $error_message = "Failed to delete message record.";
        }
    }
}

// Fetch all messages
try {
    $stmt = $pdo->query("SELECT * FROM messages ORDER BY id DESC");
    $messages = $stmt->fetchAll();
} catch (PDOException $e) {
    $messages = [];
}
?>

<div class="space-y-6">
    <div class="flex justify-between items-center">
        <h1 class="font-heading font-extrabold text-2xl text-slate-900 dark:text-white">Customer Inquiries Inbox</h1>
    </div>

    <!-- Alert triggers -->
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-error text-xs mb-4"><?php echo h($error_message); ?></div>
    <?php endif; ?>
    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success text-xs mb-4"><?php echo h($success_message); ?></div>
    <?php endif; ?>

    <!-- Messages list -->
    <div class="bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50 overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-400">
                        <th class="p-5">Sender</th>
                        <th class="p-5">Subject</th>
                        <th class="p-5">Message Body</th>
                        <th class="p-5">Submitted Date</th>
                        <th class="p-5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($messages) > 0): ?>
                        <?php foreach ($messages as $msg): ?>
                            <tr class="border-b border-slate-100 dark:border-slate-800/30 hover:bg-slate-50/20 last:border-none transition-colors">
                                <td class="p-5">
                                    <div class="font-bold text-slate-900 dark:text-white"><?php echo h($msg['name']); ?></div>
                                    <a href="mailto:<?php echo h($msg['email']); ?>" class="text-slate-450 hover:underline"><?php echo h($msg['email']); ?></a>
                                </td>
                                <td class="p-5 font-bold text-slate-705 dark:text-slate-300"><?php echo h($msg['subject']); ?></td>
                                <td class="p-5 text-slate-500 dark:text-slate-400 font-light leading-relaxed max-w-sm">
                                    <p class="break-all"><?php echo nl2br(h($msg['message'])); ?></p>
                                </td>
                                <td class="p-5 text-slate-450 dark:text-slate-400 font-mono"><?php echo date('Y-m-d H:i', strtotime($msg['created_at'])); ?></td>
                                <td class="p-5 text-right">
                                     <div class="flex items-center justify-end gap-2.5">
                                         <!-- Reply via Email Outbox link -->
                                         <button type="button" onclick="openMailModal('<?php echo h(addslashes($msg['email'])); ?>', '<?php echo h(addslashes('Dameosai Support - Re: ' . $msg['subject'])); ?>', 'support@dameosai.com')" class="text-slate-400 hover:text-indigo-600 dark:hover:text-violet-400 transition-colors p-1 cursor-pointer" title="Reply via Email">
                                             <span class="iconify text-lg" data-icon="solar:letter-bold"></span>
                                         </button>
                                         <!-- Delete button (Custom Modal Trigger) -->
                                         <button type="button" onclick="openDeleteModal('<?php echo $msg['id']; ?>', '<?php echo h(addslashes($msg['name'])); ?>')" class="text-red-550 hover:text-red-700 p-1 cursor-pointer" title="Delete Inquiry">
                                             <span class="iconify text-lg" data-icon="tabler:trash"></span>
                                         </button>
                                     </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-10 text-slate-400">Your inquiries inbox is empty.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Custom Delete Inquiry Confirmation Modal -->
<div id="delete-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <!-- Close icon button -->
        <button type="button" onclick="closeDeleteModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <!-- Alert Warning icon -->
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50 animate-pulse">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Inquiry Message?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete the inquiry message log from <strong id="delete-sender-name" class="font-semibold text-slate-900 dark:text-white"></strong>? This action cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" id="delete-inquiry-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_msg_id" id="delete-msg-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeDeleteModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors border border-red-200/50 dark:border-red-900/55">Yes, Delete</button>
        </form>
    </div>
</div>

<script>
function openDeleteModal(id, senderName) {
    const modal = document.getElementById('delete-confirm-modal');
    const nameEl = document.getElementById('delete-sender-name');
    const inputEl = document.getElementById('delete-msg-id-input');
    
    if (modal && nameEl && inputEl) {
        nameEl.textContent = senderName;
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

// Close modal when clicking overlay backdrop
document.getElementById('delete-confirm-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeDeleteModal();
    }
});
</script>

<?php
include '../assets/php/admin_footer.php';
?>
