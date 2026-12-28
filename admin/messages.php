<?php
/**
 * Dameosai - Admin Contact Inquiries Inbox
 */
$page_title = "Inquiries Inbox";
require_once dirname(__DIR__) . '/db/config.php';
require_admin();

$error_message = $_SESSION['flash_admin_messages_error'] ?? '';
$success_message = $_SESSION['flash_admin_messages_success'] ?? '';
unset($_SESSION['flash_admin_messages_error'], $_SESSION['flash_admin_messages_success']);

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
    admin_prg_redirect('flash_admin_messages', $success_message, $error_message);
}
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

// Fetch all messages
try {
    $stmt = $pdo->query("SELECT * FROM messages ORDER BY id DESC");
    $messages = $stmt->fetchAll();
} catch (PDOException $e) {
    $messages = [];
}
?>

<main class="admin-workspace space-y-6">
    <section class="workspace-heading settings-heading grid gap-5 lg:grid-cols-[minmax(0,1fr)_240px] lg:items-end" aria-labelledby="inquiries-heading">
        <div class="space-y-3">
            <span class="inline-flex items-center rounded-full border border-[#0066ff]/20 bg-[#0066ff]/5 px-3 py-1 text-[11px] font-semibold uppercase tracking-wider text-[#0066ff]">Contact inbox</span>
            <div>
                <h1 id="inquiries-heading" class="font-heading font-extrabold text-2xl sm:text-3xl tracking-tight text-[#0a0a0a]">Customer inquiries</h1>
                <p class="mt-2 max-w-2xl text-sm leading-relaxed text-slate-500">Messages submitted through the public contact page. Reply to visitors by email or remove a message when it has been handled.</p>
            </div>
        </div>
        <div class="workspace-card flex items-center gap-4 rounded-2xl border border-[#0066ff]/15 bg-white p-4 shadow-sm">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#0066ff]/10 text-[#0066ff]"><span class="iconify text-2xl" data-icon="solar:letter-unread-bold" aria-hidden="true"></span></span>
            <div><p class="text-xs font-medium text-slate-500">Total messages</p><p class="mt-0.5 text-2xl font-bold leading-none text-[#0a0a0a]"><?php echo count($messages); ?></p></div>
        </div>
    </section>

    <!-- Alert triggers -->
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-error text-xs mb-4"><?php echo h($error_message); ?></div>
    <?php endif; ?>
    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success text-xs mb-4"><?php echo h($success_message); ?></div>
    <?php endif; ?>

    <!-- Contact submissions -->
    <section class="space-y-4" aria-label="Contact messages">
        <?php if (count($messages) > 0): ?>
            <?php foreach ($messages as $msg): ?>
                <article class="workspace-card overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm transition-shadow hover:shadow-md">
                    <div class="flex flex-col gap-4 border-b border-slate-100 p-4 sm:flex-row sm:items-start sm:justify-between sm:p-5">
                        <div class="flex min-w-0 items-start gap-3">
                            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-[#0066ff]/10 font-bold text-[#0066ff]" aria-hidden="true"><?php echo h(strtoupper(substr(trim($msg['name']), 0, 1))); ?></span>
                            <div class="min-w-0">
                                <h2 class="truncate font-bold text-[#0a0a0a]"><?php echo h($msg['name']); ?></h2>
                                <a href="mailto:<?php echo h($msg['email']); ?>" class="break-all text-sm text-slate-500 transition-colors hover:text-[#0066ff]"><?php echo h($msg['email']); ?></a>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 sm:justify-end">
                            <span class="rounded-full border border-[#0066ff]/15 bg-[#0066ff]/5 px-3 py-1 text-[11px] font-semibold text-[#0066ff]"><?php echo h($msg['subject']); ?></span>
                            <time class="text-xs text-slate-400" datetime="<?php echo h(date('c', strtotime($msg['created_at']))); ?>"><?php echo h(date('M j, Y · g:i a', strtotime($msg['created_at']))); ?></time>
                        </div>
                    </div>
                    <div class="flex flex-col gap-5 p-4 sm:p-5 lg:flex-row lg:items-end lg:justify-between">
                        <p class="min-w-0 flex-1 whitespace-pre-wrap break-words text-sm leading-6 text-slate-600"><?php echo h($msg['message']); ?></p>
                        <div class="flex shrink-0 items-center gap-2 border-t border-slate-100 pt-4 lg:border-0 lg:pt-0">
                            <button type="button" onclick="openMailModal('<?php echo h(addslashes($msg['email'])); ?>', '<?php echo h(addslashes('Dameosai Support - Re: ' . $msg['subject'])); ?>', 'support@dameosai.com')" class="inline-flex min-h-10 items-center gap-2 rounded-full bg-[#0066ff] px-4 text-xs font-semibold text-white transition-colors hover:bg-[#0052cc]" aria-label="Reply to <?php echo h($msg['name']); ?> by email">
                                <span class="iconify text-base" data-icon="solar:letter-bold" aria-hidden="true"></span>Reply
                            </button>
                            <button type="button" onclick="openDeleteModal('<?php echo (int)$msg['id']; ?>', '<?php echo h(addslashes($msg['name'])); ?>')" class="inline-flex h-10 w-10 items-center justify-center rounded-full border border-red-100 text-red-500 transition-colors hover:bg-red-50 hover:text-red-700" aria-label="Delete inquiry from <?php echo h($msg['name']); ?>">
                                <span class="iconify text-lg" data-icon="solar:trash-bin-trash-bold" aria-hidden="true"></span>
                            </button>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="workspace-card rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center">
                <span class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-[#0066ff]/10 text-[#0066ff]"><span class="iconify text-2xl" data-icon="solar:letter-unread-bold" aria-hidden="true"></span></span>
                <h2 class="font-heading text-lg font-bold text-[#0a0a0a]">Your inbox is clear</h2>
                <p class="mt-1 text-sm text-slate-500">New messages from the contact page will appear here.</p>
            </div>
        <?php endif; ?>
    </section>
</main>

<!-- Custom Delete Inquiry Confirmation Modal -->
<div id="delete-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="workspace-card bg-white border border-slate-200/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <!-- Close icon button -->
        <button type="button" onclick="closeDeleteModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>
        
        <div class="space-y-4">
            <!-- Alert Warning icon -->
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 animate-pulse">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900">Delete Inquiry Message?</h3>
                <p class="text-xs sm:text-sm text-slate-500 font-light leading-relaxed">
                    Are you sure you want to permanently delete the inquiry message log from <strong id="delete-sender-name" class="font-semibold text-slate-900"></strong>? This action cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" id="delete-inquiry-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_msg_id" id="delete-msg-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeDeleteModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors border border-red-200/50">Yes, Delete</button>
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
