<?php
/**
 * Dameosai - Admin Activity Log Panel
 */
$page_title = "Activity Logs";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

$error_message = '';
$success_message = '';

$filter = $_GET['filter'] ?? 'all';
$allowed_filters = ['all', 'email', 'auth', 'system'];
if (!in_array($filter, $allowed_filters)) {
    $filter = 'all';
}

// Handle Clear Logs POST action
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    } elseif (isset($_POST['clear_logs'])) {
        try {
            if ($filter !== 'all') {
                $stmt = $pdo->prepare("DELETE FROM activity_logs WHERE log_type = ?");
                $stmt->execute([$filter]);
                $success_message = "Logs of type '" . h($filter) . "' cleared successfully.";
                log_activity('system', 'Cleared Activity Logs', "Log type: $filter");
            } else {
                $pdo->exec("DELETE FROM activity_logs");
                $success_message = "All activity logs cleared successfully.";
                log_activity('system', 'Cleared Activity Logs', "All log categories cleared");
            }
        } catch (PDOException $e) {
            $error_message = "Failed to clear logs from the database.";
        }
    }
}

// Fetch logs count and compute pagination offset
$limit = 10;
$current_page = (int)($_GET['page'] ?? 1);
if ($current_page < 1) {
    $current_page = 1;
}
$offset = ($current_page - 1) * $limit;

$total_records = 0;
try {
    if ($filter !== 'all') {
        $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs WHERE log_type = ?");
        $count_stmt->execute([$filter]);
    } else {
        $count_stmt = $pdo->query("SELECT COUNT(*) FROM activity_logs");
    }
    $total_records = (int)$count_stmt->fetchColumn();
} catch (PDOException $e) {
    // Fail silently
}

$total_pages = ceil($total_records / $limit);
if ($current_page > $total_pages && $total_pages > 0) {
    $current_page = $total_pages;
    $offset = ($current_page - 1) * $limit;
}

// Fetch logs
$logs = [];
try {
    if ($filter !== 'all') {
        $stmt = $pdo->prepare("SELECT l.*, u.name as user_name FROM activity_logs l LEFT JOIN users u ON l.user_id = u.id WHERE l.log_type = ? ORDER BY l.id DESC LIMIT $limit OFFSET $offset");
        $stmt->execute([$filter]);
        $logs = $stmt->fetchAll();
    } else {
        $stmt = $pdo->query("SELECT l.*, u.name as user_name FROM activity_logs l LEFT JOIN users u ON l.user_id = u.id ORDER BY l.id DESC LIMIT $limit OFFSET $offset");
        $logs = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    // Fail silently
}
?>

<div class="space-y-6 animate-fade-in">
    <!-- Log Filter Buttons header -->
    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-4 rounded-2xl shadow-sm gap-4">
        <div class="flex flex-wrap items-center gap-2">
            <a href="logs?filter=all" class="px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all <?php echo $filter === 'all' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/20' : 'bg-slate-50 dark:bg-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-100' ?>">
                All Logs
            </a>
            <a href="logs?filter=email" class="px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all <?php echo $filter === 'email' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/20' : 'bg-slate-50 dark:bg-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-100' ?>">
                Email Logs
            </a>
            <a href="logs?filter=auth" class="px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all <?php echo $filter === 'auth' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/20' : 'bg-slate-50 dark:bg-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-100' ?>">
                Auth Logs
            </a>
            <a href="logs?filter=system" class="px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all <?php echo $filter === 'system' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/20' : 'bg-slate-50 dark:bg-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-100' ?>">
                System Logs
            </a>
        </div>
        
        <?php if (count($logs) > 0): ?>
            <button type="button" onclick="openClearLogsModal()" class="bg-red-50 hover:bg-red-100 dark:bg-red-950/20 dark:hover:bg-red-900/60 text-red-600 dark:text-red-400 py-2.5 px-4 rounded-xl text-xs font-bold transition-all border border-red-200/50 dark:border-red-900/50 cursor-pointer flex items-center gap-2">
                <span class="iconify" data-icon="solar:trash-can-bold"></span> Clear Displayed Logs
            </button>
        <?php endif; ?>
    </div>

    <!-- Alert triggers -->
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-error text-xs"><?php echo h($error_message); ?></div>
    <?php endif; ?>
    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success text-xs"><?php echo h($success_message); ?></div>
    <?php endif; ?>

    <!-- Logs Table list -->
    <div class="bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50 overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead>
                    <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-400">
                        <th class="p-5">Log ID</th>
                        <th class="p-5">Type</th>
                        <th class="p-5">Action Summary</th>
                        <th class="p-5">Triggered By</th>
                        <th class="p-5">IP Address</th>
                        <th class="p-5">Timestamp</th>
                        <th class="p-5 text-right">Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($logs) > 0): ?>
                        <?php foreach ($logs as $log): ?>
                            <tr class="border-b border-slate-100 dark:border-slate-800/30 hover:bg-slate-50/20 last:border-none transition-colors">
                                <td class="p-5 font-mono text-slate-400">#<?php echo $log['id']; ?></td>
                                <td class="p-5">
                                    <?php
                                    $badge_classes = '';
                                    switch (strtolower($log['log_type'])) {
                                        case 'email':
                                            $badge_classes = 'bg-indigo-50 text-indigo-600 border border-indigo-200 dark:bg-indigo-950/20 dark:border-indigo-900';
                                            break;
                                        case 'auth':
                                            $badge_classes = 'bg-rose-50 text-rose-600 border border-rose-200 dark:bg-rose-950/20 dark:border-rose-900';
                                            break;
                                        default: // system
                                            $badge_classes = 'bg-blue-50 text-blue-600 border border-blue-200 dark:bg-blue-950/20 dark:border-blue-900';
                                            break;
                                    }
                                    ?>
                                    <span class="px-2.5 py-0.5 rounded-full text-[9px] font-bold uppercase <?php echo $badge_classes; ?>">
                                        <?php echo h($log['log_type']); ?>
                                    </span>
                                </td>
                                <td class="p-5 font-semibold text-slate-850 dark:text-slate-200 text-sm"><?php echo h($log['action']); ?></td>
                                <td class="p-5 text-slate-600 dark:text-slate-400 font-medium">
                                    <?php echo $log['user_name'] ? h($log['user_name']) : '<span class="text-slate-400 italic">System Process</span>'; ?>
                                </td>
                                <td class="p-5 font-mono text-slate-450 dark:text-slate-400"><?php echo h($log['ip_address'] ?: 'N/A'); ?></td>
                                <td class="p-5 text-slate-400 font-mono"><?php echo date('Y-m-d H:i:s', strtotime($log['created_at'])); ?></td>
                                <td class="p-5 text-right">
                                    <button type="button" onclick="openLogModal(<?php echo htmlspecialchars(json_encode($log), ENT_QUOTES, 'UTF-8'); ?>)" class="bg-slate-50 hover:bg-slate-100 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 py-1.5 px-3 rounded-lg font-bold border border-slate-200/50 dark:border-slate-700/50 transition-colors text-[10px] cursor-pointer">
                                        View Details
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center py-10 text-slate-400">No logs matching this category found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Pagination Navigation Controls -->
    <?php if ($total_pages > 1): ?>
        <div class="flex flex-col sm:flex-row items-center justify-between bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-4 rounded-2xl shadow-sm gap-4">
            <div class="text-xs text-slate-450 dark:text-slate-500">
                Showing <strong class="font-semibold text-slate-800 dark:text-white"><?php echo min($total_records, $offset + 1); ?></strong> to <strong class="font-semibold text-slate-800 dark:text-white"><?php echo min($total_records, $offset + count($logs)); ?></strong> of <strong class="font-semibold text-slate-800 dark:text-white"><?php echo $total_records; ?></strong> logs
            </div>
            <div class="flex items-center gap-1">
                <!-- Previous Page Button -->
                <?php if ($current_page > 1): ?>
                    <a href="logs?filter=<?php echo urlencode($filter); ?>&page=<?php echo $current_page - 1; ?>" class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-100 transition-colors text-xs font-bold flex items-center gap-1 cursor-pointer">
                        <span class="iconify" data-icon="solar:arrow-left-bold"></span> Prev
                    </a>
                <?php else: ?>
                    <span class="px-3 py-1.5 rounded-lg border border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-850/50 text-slate-400 text-xs font-bold flex items-center gap-1 cursor-not-allowed opacity-50">
                        <span class="iconify" data-icon="solar:arrow-left-bold"></span> Prev
                    </span>
                <?php endif; ?>

                <!-- Page numbers list -->
                <?php
                $start_page = max(1, $current_page - 2);
                $end_page = min($total_pages, $start_page + 4);
                if ($end_page - $start_page < 4) {
                    $start_page = max(1, $end_page - 4);
                }
                
                for ($p = $start_page; $p <= $end_page; $p++):
                ?>
                    <a href="logs?filter=<?php echo urlencode($filter); ?>&page=<?php echo $p; ?>" class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all <?php echo $p === $current_page ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/10' : 'bg-slate-50 dark:bg-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-100' ?>">
                        <?php echo $p; ?>
                    </a>
                <?php endfor; ?>

                <!-- Next Page Button -->
                <?php if ($current_page < $total_pages): ?>
                    <a href="logs?filter=<?php echo urlencode($filter); ?>&page=<?php echo $current_page + 1; ?>" class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-100 transition-colors text-xs font-bold flex items-center gap-1 cursor-pointer">
                        Next <span class="iconify" data-icon="solar:arrow-right-bold"></span>
                    </a>
                <?php else: ?>
                    <span class="px-3 py-1.5 rounded-lg border border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-850/50 text-slate-400 text-xs font-bold flex items-center gap-1 cursor-not-allowed opacity-50">
                        Next <span class="iconify" data-icon="solar:arrow-right-bold"></span>
                    </span>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Log Details Modal Popup -->
<div id="log-details-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-2xl w-full relative shadow-2xl space-y-4 max-h-[85vh] overflow-y-auto">
        <!-- Close icon button -->
        <button type="button" onclick="closeLogModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="border-b border-slate-150 dark:border-slate-800/40 pb-3">
            <div class="flex items-center gap-3">
                <span class="text-[10px] font-bold uppercase tracking-widest text-indigo-650 dark:text-violet-400">Log Entry</span>
                <span id="modal-log-badge" class="px-2 py-0.5 rounded text-[8px] font-bold uppercase"></span>
            </div>
            <h3 class="font-heading font-extrabold text-lg text-slate-900 dark:text-white mt-1" id="modal-log-action">Action Title</h3>
            <div class="text-[10px] text-slate-400 mt-0.5">Logged: <span id="modal-log-time" class="font-mono"></span> | IP: <span id="modal-log-ip" class="font-mono"></span></div>
        </div>
        
        <div class="space-y-2">
            <h4 class="text-[10px] font-bold uppercase tracking-widest text-slate-400">Full Metadata & Details:</h4>
            <pre id="modal-log-details" class="bg-slate-50 dark:bg-slate-950/50 border border-slate-200 dark:border-slate-900 p-4 rounded-xl text-[11px] font-mono text-slate-650 dark:text-slate-350 overflow-x-auto whitespace-pre-wrap leading-relaxed max-h-60 overflow-y-auto"></pre>
        </div>
        
        <div class="pt-2 text-right">
            <button type="button" onclick="closeLogModal()" class="btn-secondary px-5 py-2.5 rounded-xl text-xs font-bold cursor-pointer">Close Details</button>
        </div>
    </div>
</div>

<!-- Custom Clear Logs Confirmation Modal -->
<div id="clear-logs-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 animate-fade-in font-sans">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center">
        <button type="button" onclick="closeClearLogsModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Clear Displayed Logs?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently clear all displayed log records of category <strong class="text-red-500 font-bold uppercase"><?php echo h($filter); ?></strong>? This action cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" id="clear-logs-form" class="flex gap-3 pt-2">
            <input type="hidden" name="clear_logs" value="1">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeClearLogsModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors border border-red-200/50 dark:border-red-900/50">Yes, Clear Logs</button>
        </form>
    </div>
</div>
<script>
function openLogModal(log) {
    const modal = document.getElementById('log-details-modal');
    const badgeEl = document.getElementById('modal-log-badge');
    const actionEl = document.getElementById('modal-log-action');
    const timeEl = document.getElementById('modal-log-time');
    const ipEl = document.getElementById('modal-log-ip');
    const detailsEl = document.getElementById('modal-log-details');
    
    if (modal && badgeEl && actionEl && timeEl && ipEl && detailsEl) {
        actionEl.textContent = log.action;
        timeEl.textContent = log.created_at;
        ipEl.textContent = log.ip_address || 'N/A';
        detailsEl.textContent = log.details;
        
        badgeEl.textContent = log.log_type;
        badgeEl.className = 'px-2 py-0.5 rounded text-[8px] font-bold uppercase ';
        if (log.log_type === 'email') {
            badgeEl.classList.add('bg-indigo-50', 'text-indigo-650', 'dark:bg-indigo-950/40', 'dark:text-indigo-400');
        } else if (log.log_type === 'auth') {
            badgeEl.classList.add('bg-rose-50', 'text-rose-650', 'dark:bg-rose-950/40', 'dark:text-rose-400');
        } else {
            badgeEl.classList.add('bg-blue-50', 'text-blue-650', 'dark:bg-blue-950/40', 'dark:text-blue-400');
        }
        
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeLogModal() {
    const modal = document.getElementById('log-details-modal');
    if (modal) {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }
}

// Close modal when clicking backdrop overlay
document.getElementById('log-details-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeLogModal();
    }
});

const clearLogsModal = document.getElementById('clear-logs-confirm-modal');

function openClearLogsModal() {
    clearLogsModal.classList.remove('hidden');
    clearLogsModal.classList.add('flex');
}

function closeClearLogsModal() {
    clearLogsModal.classList.remove('flex');
    clearLogsModal.classList.add('hidden');
}

clearLogsModal.addEventListener('click', function(e) {
    if (e.target === this) {
        closeClearLogsModal();
    }
});
</script>

<?php
include '../assets/php/admin_footer.php';
?>
