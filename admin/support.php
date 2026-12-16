<?php
/**
 * Dameosai - Admin Support Tickets Manager
 */
require_once dirname(__DIR__) . '/db/config.php';
require_admin();

// Run auto-close ticket cleanup: auto-close replied tickets older than 24 hours
try {
    $pdo->exec("UPDATE support_tickets SET status = 'closed', updated_at = CURRENT_TIMESTAMP WHERE status = 'replied' AND updated_at < NOW() - INTERVAL 1 DAY");
} catch (PDOException $e) {
    // Fail silently
}

// AJAX Fetch replies handler
if (isset($_GET['action']) && $_GET['action'] === 'get_replies') {
    header('Content-Type: application/json');
    $ticket_id = trim($_GET['ticket_id'] ?? '');
    $replies_list = [];
    if (!empty($ticket_id)) {
        try {
            $stmt = $pdo->prepare("SELECT sender, message, created_at FROM support_ticket_replies WHERE ticket_id = ? ORDER BY id ASC");
            $stmt->execute([$ticket_id]);
            $replies_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            // Fail silently
        }
    }
    echo json_encode($replies_list);
    exit;
}

$error_message = '';
$success_message = '';

// Handle actions (Delete Ticket, Update Ticket Status & Response)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token check failed. Please refresh.";
    }
    // Action 1: Delete Ticket
    elseif (isset($_POST['delete_ticket_id'])) {
        $ticket_id = (int)$_POST['delete_ticket_id'];
        try {
            $stmt = $pdo->prepare("SELECT ticket_id, name, email FROM support_tickets WHERE id = ?");
            $stmt->execute([$ticket_id]);
            $ticket = $stmt->fetch();
            $log_desc = $ticket ? "Ticket Tracker: {$ticket['ticket_id']}\nFrom: {$ticket['name']} ({$ticket['email']})" : "Unknown Ticket";

            $stmt = $pdo->prepare("DELETE FROM support_tickets WHERE id = ?");
            $stmt->execute([$ticket_id]);
            $success_message = "Support ticket record deleted successfully.";
            log_activity('system', 'Deleted Support Ticket', "ID: $ticket_id\n$log_desc");
        } catch (PDOException $e) {
            $error_message = "Failed to delete support ticket record.";
        }
    }
    // Action 2: Update Ticket Status & Optional Reply Message
    elseif (isset($_POST['update_ticket_action'])) {
        $ticket_id = (int)$_POST['update_ticket_id'];
        $manual_status = $_POST['manual_status'] ?? 'open';
        $reply_message = trim($_POST['reply_message'] ?? '');
        
        try {
            // Fetch ticket details first
            $t_stmt = $pdo->prepare("SELECT ticket_id, name, email, subject FROM support_tickets WHERE id = ?");
            $t_stmt->execute([$ticket_id]);
            $ticket_info = $t_stmt->fetch();
            
            if ($ticket_info) {
                $tracker_id = $ticket_info['ticket_id'];
                
                // Update manual status in support_tickets table and explicitly set updated_at
                $stmt = $pdo->prepare("UPDATE support_tickets SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                $stmt->execute([$manual_status, $ticket_id]);
                
                if (!empty($reply_message)) {
                    // Insert into replies table
                    $stmt = $pdo->prepare("INSERT INTO support_ticket_replies (ticket_id, sender, message) VALUES (?, 'admin', ?)");
                    $stmt->execute([$tracker_id, $reply_message]);
                    
                    // Automatically override status to 'replied' if it was closed or open, unless manual status was manually changed specifically
                    if ($manual_status === 'open') {
                        $manual_status = 'replied';
                        $stmt = $pdo->prepare("UPDATE support_tickets SET status = 'replied', updated_at = CURRENT_TIMESTAMP WHERE id = ?");
                        $stmt->execute([$ticket_id]);
                    }
                }
                
                // Send email notification to user
                $user_email = $ticket_info['email'];
                $user_name = $ticket_info['name'];
                $support_email = $_ENV['SMTP_USER_SUPPORT'] ?? 'support@dameosai.com';
                $site_url = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
                
                $subject_email = "Support Ticket Update - " . $tracker_id;
                
                $reply_html = '';
                if (!empty($reply_message)) {
                    $reply_html = '
                    <div style="background-color: #fafafc; border: 1px solid #e0e0e0; padding: 20px; border-radius: 12px; margin: 20px 0;">
                        <strong style="font-size: 11px; color: #7a7a7a; text-transform: uppercase; display: block; margin-bottom: 8px;">New Reply from Support Representative:</strong>
                        <div style="white-space: pre-wrap; font-size: 13px; color: #1d1d1f;">' . h($reply_message) . '</div>
                    </div>';
                }
                
                $message_body = '
                <div style="font-family: \'Outfit\', Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 30px; border: 1px solid #e0e0e0; border-radius: 18px; background-color: #ffffff;">
                    <div style="text-align: center; margin-bottom: 25px;">
                        <h2 style="color: #0066cc; margin: 0; font-size: 24px; font-weight: bold;">DAMEOSAI</h2>
                        <p style="color: #7a7a7a; font-size: 12px; margin: 5px 0 0 0; text-transform: uppercase; tracking-widest: 1px;">Support Center Update</p>
                    </div>
                    <hr style="border: 0; border-top: 1px solid #eeeeee;">
                    <div style="margin: 25px 0; font-size: 14px; color: #333333; line-height: 1.6;">
                        <p>Dear <strong>' . h($user_name) . '</strong>,</p>
                        <p>Your support ticket <strong>#' . h($tracker_id) . '</strong> has been updated.</p>
                        
                        <p style="margin-top: 15px;"><strong>Current Status:</strong> <span style="text-transform: uppercase; color: #0066cc; font-weight: bold;">' . h(strtoupper($manual_status)) . '</span></p>
                        
                        ' . $reply_html . '
                        
                        <p style="margin-top: 25px;">You can view the full conversation history and respond to this ticket at any time by visiting our tracking portal:</p>
                        <div style="text-align: center; margin: 30px 0;">
                            <a href="' . $site_url . 'support?tab=track&search_id=' . urlencode($tracker_id) . '" style="background-color: #0066cc; color: #ffffff; padding: 12px 28px; text-decoration: none; border-radius: 9999px; font-weight: bold; display: inline-block;">Track Support Ticket</a>
                        </div>
                    </div>
                    <hr style="border: 0; border-top: 1px solid #eeeeee;">
                    <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #7a7a7a;">
                        <p>Thank you for choosing Dameosai!</p>
                    </div>
                </div>';
                
                $debug_out = '';
                send_smtp_email($user_email, $subject_email, $message_body, $support_email, 'Dameosai Support', $debug_out);
                
                $success_message = "Ticket updated successfully and notification email sent to user.";
                log_activity('system', 'Updated Support Ticket', "ID: $ticket_id\nStatus set to: $manual_status");
            } else {
                $error_message = "Ticket record not found.";
            }
        } catch (Exception $e) {
            $error_message = "Failed to update ticket: " . $e->getMessage();
        }
    }
}

// Fetch all support tickets
try {
    $tickets = $pdo->query("SELECT * FROM support_tickets ORDER BY id DESC")->fetchAll();
} catch (PDOException $e) {
    $tickets = [];
}

$page_title = "Support Tickets Inbox";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';
?>

<main class="flex-grow p-4 ml-0 transition-all duration-300 min-h-screen text-slate-800 dark:text-slate-200">
    <div class="max-w-7xl mx-auto space-y-6">
        
        <!-- Header -->
        <div class="flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Support Tickets Tracker</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Review diagnostic logs filed by users, post replies, and manually override status indicators.</p>
            </div>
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

        <!-- Tickets Table -->
        <div class="bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-450 text-xs">
                            <th class="p-5">Ticket ID</th>
                            <th class="p-5">Sender Details</th>
                            <th class="p-5">Subject</th>
                            <th class="p-5 text-center">Status</th>
                            <th class="p-5">Filed Date</th>
                            <th class="p-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($tickets) > 0): ?>
                            <?php foreach ($tickets as $ticket): ?>
                                <tr class="border-b border-slate-100 dark:border-slate-800/30 hover:bg-slate-50/20 last:border-none transition-colors">
                                    <td class="p-5">
                                        <span class="font-mono font-bold text-indigo-600 dark:text-[#2997ff]">
                                            <?php echo h($ticket['ticket_id']); ?>
                                        </span>
                                    </td>
                                    <td class="p-5">
                                        <div class="font-bold text-slate-900 dark:text-white"><?php echo h($ticket['name']); ?></div>
                                        <div class="text-slate-400 mt-0.5 text-xs"><?php echo h($ticket['email']); ?></div>
                                    </td>
                                    <td class="p-5">
                                        <div class="font-semibold text-slate-800 dark:text-slate-200"><?php echo h($ticket['subject']); ?></div>
                                        <div class="text-[11px] text-slate-400 mt-1 max-w-xs truncate leading-relaxed"><?php echo h($ticket['message']); ?></div>
                                    </td>
                                    <td class="p-5 text-center">
                                        <?php if ($ticket['status'] === 'open'): ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-50 text-amber-600 border border-amber-200 dark:bg-amber-950/20 dark:border-amber-900/50">
                                                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span> Open
                                            </span>
                                        <?php elseif ($ticket['status'] === 'replied'): ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-600 border border-emerald-200 dark:bg-emerald-950/20 dark:border-emerald-900/50">
                                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Replied
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-slate-50 text-slate-500 border border-slate-250 dark:bg-slate-800/40 dark:border-slate-800">
                                                <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span> Closed
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-5 text-slate-450 dark:text-slate-400 font-mono text-xs"><?php echo date('Y-m-d H:i', strtotime($ticket['created_at'])); ?></td>
                                    <td class="p-5 text-right">
                                        <div class="flex items-center justify-end gap-3">
                                            <!-- View details & Reply -->
                                            <button onclick="openReplyModal(<?php echo htmlspecialchars(json_encode($ticket)); ?>)" class="text-indigo-650 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-305 font-bold text-xs flex items-center gap-1 cursor-pointer">
                                                <span class="iconify text-lg" data-icon="solar:letter-bold"></span>
                                            </button>

                                             <!-- Delete Action Button -->
                                             <button type="button" onclick="openDeleteTicketModal(<?php echo $ticket['id']; ?>, '<?php echo h(addslashes($ticket['ticket_id'])); ?>', '<?php echo h(addslashes($ticket['name'])); ?>')" class="text-rose-600 hover:text-rose-900 p-1 cursor-pointer" title="Delete Ticket">
                                                 <span class="iconify text-lg" data-icon="solar:trash-bin-trash-bold"></span>
                                             </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-12 text-slate-400">No support tickets found.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</main>

<!-- Ticket Details & Reply modal -->
<div id="reply-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-lg shadow-2xl relative overflow-hidden flex flex-col max-h-[90vh]">
        
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between shrink-0">
            <h3 class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                <span>Support Ticket</span>
                <span id="modal-ticket-id" class="font-mono text-[#0066cc] dark:text-[#2997ff] text-sm"></span>
            </h3>
            <button onclick="closeReplyModal()" type="button" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer">
                <span class="iconify text-xl" data-icon="material-symbols:close"></span>
            </button>
        </div>
        
        <div class="p-6 space-y-5 overflow-y-auto flex-1 pr-2">
            <!-- Ticket Info Header -->
            <div class="grid grid-cols-2 gap-4 bg-[#fafafc] dark:bg-[#1a2336]/60 border border-slate-200/50 dark:border-slate-800/60 p-4 rounded-xl text-xs">
                <div>
                    <span class="text-[#7a7a7a] uppercase font-semibold">Customer Name</span>
                    <div id="modal-sender-name" class="font-bold text-slate-900 dark:text-white mt-0.5"></div>
                </div>
                <div>
                    <span class="text-[#7a7a7a] uppercase font-semibold">Email Address</span>
                    <div id="modal-sender-email" class="font-medium text-slate-900 dark:text-white mt-0.5 truncate"></div>
                </div>
                <div class="col-span-2 border-t border-slate-200/50 dark:border-slate-800/40 pt-2">
                    <span class="text-[#7a7a7a] uppercase font-semibold">Subject Title</span>
                    <div id="modal-subject" class="font-semibold text-slate-900 dark:text-white mt-0.5"></div>
                </div>
            </div>

            <!-- Customer Message & Attachments -->
            <div class="space-y-2">
                <span class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Diagnostic Message</span>
                <div id="modal-message-body" class="bg-[#fafafc] dark:bg-[#1a2336]/30 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-3 text-xs leading-relaxed dark:text-slate-300 max-h-40 overflow-y-auto whitespace-pre-wrap"></div>
                
                <!-- Attachments List Container -->
                <div id="modal-attachments-container"></div>
            </div>

            <!-- Conversation Thread list -->
            <div class="space-y-2 pt-2 border-t border-slate-100 dark:border-slate-800/60">
                <span class="block text-xs font-semibold uppercase tracking-widest text-indigo-650 dark:text-violet-400">Conversation History</span>
                <div id="modal-replies-list" class="space-y-3 max-h-48 overflow-y-auto pr-1">
                    <!-- Loaded dynamically via AJAX -->
                </div>
            </div>

            <!-- Update Form (Reply & Manual Status Override) -->
            <form action="" method="POST" class="space-y-4 pt-3 border-t border-slate-100 dark:border-slate-800/60">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="update_ticket_action" value="1">
                <input type="hidden" name="update_ticket_id" id="form-update-ticket-id" value="0">
                
                <!-- Status Override Dropdown -->
                <div class="space-y-1">
                    <label for="form-manual-status" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Manual Status Override</label>
                    <select name="manual_status" id="form-manual-status" class="w-full px-4 py-2.5 rounded-xl border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-xs outline-none text-[#1d1d1f] dark:text-white">
                        <option value="open">Open</option>
                        <option value="replied">Replied</option>
                        <option value="closed">Closed</option>
                    </select>
                </div>
                
                <div class="space-y-1.5">
                    <label for="form-reply-message" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Add Response Message</label>
                    <textarea name="reply_message" id="form-reply-message" rows="4" placeholder="Write your reply or debugging diagnostics here..."
                        class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-xs focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white leading-relaxed"></textarea>
                </div>

                <div class="pt-2 flex items-center justify-end gap-3 shrink-0">
                    <button type="button" onclick="closeReplyModal()" class="px-4 py-2 rounded-xl text-xs font-semibold border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-900/40 transition-all">Cancel</button>
                    <button type="submit" class="bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2 rounded-xl text-xs font-semibold shadow-sm transition-all">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Custom Delete Confirmation Modal -->
<div id="delete-ticket-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <button type="button" onclick="closeDeleteTicketModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Ticket Tracker?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete ticket <strong id="delete-ticket-display-id" class="font-semibold text-indigo-600 dark:text-[#2997ff]"></strong> from <strong id="delete-ticket-sender-name" class="font-semibold text-slate-800 dark:text-slate-200"></strong>? This action cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" id="delete-ticket-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_ticket_id" id="delete-ticket-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeDeleteTicketModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors border border-red-200/50 dark:border-red-900/50">Yes, Delete</button>
        </form>
    </div>
</div>

<script>
const replyModal = document.getElementById('reply-modal');
const modalTicketId = document.getElementById('modal-ticket-id');
const modalSenderName = document.getElementById('modal-sender-name');
const modalSenderEmail = document.getElementById('modal-sender-email');
const modalSubject = document.getElementById('modal-subject');
const modalMessageBody = document.getElementById('modal-message-body');
const modalAttachmentsContainer = document.getElementById('modal-attachments-container');
const modalRepliesListContainer = document.getElementById('modal-replies-list');
const formUpdateTicketId = document.getElementById('form-update-ticket-id');
const formManualStatus = document.getElementById('form-manual-status');
const formReplyMessage = document.getElementById('form-reply-message');

function escapeHtml(text) {
    if (!text) return '';
    return text
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function openReplyModal(ticket) {
    if (replyModal) {
        modalTicketId.textContent = "[" + ticket.ticket_id + "]";
        modalSenderName.textContent = ticket.name;
        modalSenderEmail.textContent = ticket.email;
        modalSubject.textContent = ticket.subject;
        modalMessageBody.textContent = ticket.message;
        formUpdateTicketId.value = ticket.id;
        if (formManualStatus) formManualStatus.value = ticket.status;
        
        // Reset reply textarea
        if (formReplyMessage) formReplyMessage.value = '';

        // Render attachments if exists
        if (modalAttachmentsContainer) {
            modalAttachmentsContainer.innerHTML = '';
            if (ticket.attachments) {
                try {
                    const files = JSON.parse(ticket.attachments);
                    if (Array.isArray(files) && files.length > 0) {
                        let html = '<span class="text-[9px] text-slate-400 font-semibold block mt-1">Uploaded Screenshots:</span><div class="flex flex-wrap gap-2 mt-1">';
                        files.forEach(f => {
                            html += `<a href="../${f}" target="_blank" class="block w-12 h-12 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden hover:border-[#0066cc] dark:hover:border-[#2997ff]"><img src="../${f}" class="w-full h-full object-cover"></a>`;
                        });
                        html += '</div>';
                        modalAttachmentsContainer.innerHTML = html;
                    }
                } catch(e) {}
            }
        }

        // Fetch replies via AJAX
        if (modalRepliesListContainer) {
            modalRepliesListContainer.innerHTML = '<div class="text-slate-400 text-xs italic">Loading conversation history...</div>';
            
            fetch(`support?action=get_replies&ticket_id=${ticket.ticket_id}`)
                .then(res => res.json())
                .then(data => {
                    modalRepliesListContainer.innerHTML = '';
                    if (data.length === 0) {
                        modalRepliesListContainer.innerHTML = '<div class="bg-slate-50 dark:bg-slate-800/20 border border-slate-150 dark:border-slate-800/50 text-[#7a7a7a] dark:text-slate-400 rounded-xl p-3 leading-relaxed italic text-xs">No conversation history yet.</div>';
                    } else {
                        data.forEach(rep => {
                            const isUser = rep.sender === 'user';
                            const bubbleClass = isUser 
                                ? 'bg-slate-100 dark:bg-slate-800/40 text-slate-900 dark:text-slate-100 rounded-2xl rounded-tl-none mr-auto'
                                : 'bg-indigo-600 text-white rounded-2xl rounded-tr-none ml-auto';
                            const alignClass = isUser ? 'items-start mr-auto' : 'items-end ml-auto';
                            const senderLabel = isUser ? 'Customer' : 'You';
                            
                            const bubbleHtml = `
                                <div class="flex flex-col ${alignClass} space-y-0.5 max-w-[85%]">
                                    <div class="${bubbleClass} px-3 py-2 leading-relaxed text-xs shadow-sm whitespace-pre-wrap">${escapeHtml(rep.message)}</div>
                                    <span class="text-[9px] text-slate-450 font-mono">${rep.created_at} (${senderLabel})</span>
                                </div>
                            `;
                            modalRepliesListContainer.insertAdjacentHTML('beforeend', bubbleHtml);
                        });
                    }
                })
                .catch(() => {
                    modalRepliesListContainer.innerHTML = '<div class="text-rose-500 text-xs italic">Failed to load conversation history.</div>';
                });
        }

        replyModal.classList.remove('hidden');
        replyModal.classList.add('flex');
    }
}

function closeReplyModal() {
    if (replyModal) {
        replyModal.classList.remove('flex');
        replyModal.classList.add('hidden');
    }
}
replyModal.addEventListener('click', function(e) {
    if (e.target === this) { closeReplyModal(); }
});

const deleteTicketModal = document.getElementById('delete-ticket-confirm-modal');

function openDeleteTicketModal(id, ticketId, senderName) {
    document.getElementById('delete-ticket-display-id').textContent = ticketId;
    document.getElementById('delete-ticket-sender-name').textContent = senderName;
    document.getElementById('delete-ticket-id-input').value = id;
    deleteTicketModal.classList.remove('hidden');
    deleteTicketModal.classList.add('flex');
}

function closeDeleteTicketModal() {
    deleteTicketModal.classList.remove('flex');
    deleteTicketModal.classList.add('hidden');
}

deleteTicketModal.addEventListener('click', function(e) {
    if (e.target === this) { closeDeleteTicketModal(); }
});
</script>
<?php
include '../assets/php/admin_footer.php';
?>
