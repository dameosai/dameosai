<?php
/**
 * Dameosai - Admin License API logs and tester page
 */
require_once dirname(__DIR__) . '/db/config.php';
require_admin();

// Handle AJAX actions
if (isset($_GET['action'])) {
    header('Content-Type: application/json');
    $action = $_GET['action'];
    $success = false;

    if ($action === 'delink_key') {
        $key_id = (int)($_GET['key_id'] ?? 0);
        if ($key_id > 0) {
            try {
                $stmt = $pdo->prepare("SELECT product_key, domain FROM product_keys WHERE id = ?");
                $stmt->execute([$key_id]);
                $key_info = $stmt->fetch();
                if ($key_info) {
                    $stmt = $pdo->prepare("UPDATE product_keys SET domain = NULL WHERE id = ?");
                    $stmt->execute([$key_id]);
                    $success = true;
                    log_activity('system', 'Delinked License Key Domain', "Key: " . $key_info['product_key'] . " (unlinked from " . ($key_info['domain'] ?: 'None') . ")");
                }
            } catch (PDOException $e) {}
        }
        echo json_encode(['success' => $success]);
        exit;
    }

    if ($action === 'generate_api_key') {
        $api_key = '';
        try {
            $attempts = 0;
            do {
                // Generate a 40-character unique hexadecimal API key
                $api_key = bin2hex(random_bytes(20));
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM api_keys WHERE api_key = ?");
                $stmt->execute([$api_key]);
                $exists = (int)$stmt->fetchColumn() > 0;
                $attempts++;
            } while ($exists && $attempts < 10);

            if (!$exists) {
                $stmt = $pdo->prepare("INSERT INTO api_keys (api_key, status) VALUES (?, 'active')");
                $stmt->execute([$api_key]);
                $success = true;
                log_activity('system', 'Generated API Key', "Key: $api_key");
            }
        } catch (PDOException $e) {}
        echo json_encode(['success' => $success, 'api_key' => $api_key]);
        exit;
    }

    if ($action === 'toggle_api_key') {
        $key_id = (int)($_GET['key_id'] ?? 0);
        if ($key_id > 0) {
            try {
                $stmt = $pdo->prepare("SELECT api_key, status FROM api_keys WHERE id = ?");
                $stmt->execute([$key_id]);
                $info = $stmt->fetch();
                if ($info) {
                    $new_status = $info['status'] === 'active' ? 'inactive' : 'active';
                    $upd = $pdo->prepare("UPDATE api_keys SET status = ? WHERE id = ?");
                    $upd->execute([$new_status, $key_id]);
                    $success = true;
                    log_activity('system', 'Toggled API Key Status', "Key: " . $info['api_key'] . " set to $new_status");
                }
            } catch (PDOException $e) {}
        }
        echo json_encode(['success' => $success]);
        exit;
    }

    if ($action === 'delete_api_key') {
        $key_id = (int)($_GET['key_id'] ?? 0);
        if ($key_id > 0) {
            try {
                $stmt = $pdo->prepare("SELECT api_key FROM api_keys WHERE id = ?");
                $stmt->execute([$key_id]);
                $info = $stmt->fetch();
                if ($info) {
                    $del = $pdo->prepare("DELETE FROM api_keys WHERE id = ?");
                    $del->execute([$key_id]);
                    $success = true;
                    log_activity('system', 'Deleted API Key', "Key: " . $info['api_key']);
                }
            } catch (PDOException $e) {}
        }
        echo json_encode(['success' => $success]);
        exit;
    }
}

$error_message = '';
$success_message = '';

$filter = $_GET['filter'] ?? 'all';
$allowed_filters = ['all', 'success', 'failed'];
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
                $stmt = $pdo->prepare("DELETE FROM license_verification_logs WHERE status = ?");
                $stmt->execute([$filter]);
                $success_message = "Verification logs with status '" . h($filter) . "' cleared successfully.";
                log_activity('system', 'Cleared License Logs', "Status filter: $filter");
            } else {
                $pdo->exec("DELETE FROM license_verification_logs");
                $success_message = "All license verification logs cleared successfully.";
                log_activity('system', 'Cleared License Logs', "All verification logs cleared");
            }
        } catch (PDOException $e) {
            $error_message = "Failed to clear logs from the database.";
        }
    }
}

// Fetch stats counts
try {
    // Total hits
    $stmt = $pdo->query("SELECT COUNT(*) FROM license_verification_logs");
    $stat_total_hits = (int)$stmt->fetchColumn();

    // Success logs
    $stmt = $pdo->query("SELECT COUNT(*) FROM license_verification_logs WHERE status = 'success'");
    $stat_success_hits = (int)$stmt->fetchColumn();

    // Failed logs
    $stmt = $pdo->query("SELECT COUNT(*) FROM license_verification_logs WHERE status = 'failed'");
    $stat_failed_hits = (int)$stmt->fetchColumn();

    // Active domains (keys that have domain linked)
    $stmt = $pdo->query("SELECT COUNT(*) FROM product_keys WHERE domain IS NOT NULL AND domain != ''");
    $stat_active_domains = (int)$stmt->fetchColumn();
} catch (PDOException $e) {
    $stat_total_hits = $stat_success_hits = $stat_failed_hits = $stat_active_domains = 0;
}

// Fetch bound active license keys
$bound_keys = [];
try {
    $stmt = $pdo->query("
        SELECT pk.*, s.title as service_title, o.order_no, u.name as user_name 
        FROM product_keys pk 
        JOIN services s ON pk.service_id = s.id 
        LEFT JOIN orders o ON pk.order_id = o.id 
        LEFT JOIN users u ON o.user_id = u.id 
        WHERE pk.domain IS NOT NULL AND pk.domain != '' 
        ORDER BY pk.assigned_at DESC, pk.id DESC
    ");
    $bound_keys = $stmt->fetchAll();
} catch (PDOException $e) {}

// Fetch all generated API Keys
$api_keys = [];
try {
    $stmt = $pdo->query("SELECT * FROM api_keys ORDER BY id DESC");
    $api_keys = $stmt->fetchAll();
} catch (PDOException $e) {}

// Pagination setup for logs
$limit = 10;
$current_page = (int)($_GET['page'] ?? 1);
if ($current_page < 1) {
    $current_page = 1;
}
$offset = ($current_page - 1) * $limit;

$total_records = 0;
try {
    if ($filter !== 'all') {
        $count_stmt = $pdo->prepare("SELECT COUNT(*) FROM license_verification_logs WHERE status = ?");
        $count_stmt->execute([$filter]);
    } else {
        $count_stmt = $pdo->query("SELECT COUNT(*) FROM license_verification_logs");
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
        $stmt = $pdo->prepare("
            SELECT lvl.*, pk.status as key_status, s.title as service_title 
            FROM license_verification_logs lvl 
            LEFT JOIN product_keys pk ON lvl.license_key = pk.product_key 
            LEFT JOIN services s ON pk.service_id = s.id 
            WHERE lvl.status = ? 
            ORDER BY lvl.id DESC 
            LIMIT $limit OFFSET $offset
        ");
        $stmt->execute([$filter]);
        $logs = $stmt->fetchAll();
    } else {
        $stmt = $pdo->query("
            SELECT lvl.*, pk.status as key_status, s.title as service_title 
            FROM license_verification_logs lvl 
            LEFT JOIN product_keys pk ON lvl.license_key = pk.product_key 
            LEFT JOIN services s ON pk.service_id = s.id 
            ORDER BY lvl.id DESC 
            LIMIT $limit OFFSET $offset
        ");
        $logs = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    // Fail silently
}

// Get the first active API key for documentation snippet preview
$demo_api_key = 'YOUR_API_KEY_HERE';
foreach ($api_keys as $ak) {
    if ($ak['status'] === 'active') {
        $demo_api_key = $ak['api_key'];
        break;
    }
}

// Set page headers
$page_title = "License API Manager";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';
?>

<div class="space-y-6 animate-fade-in font-sans">
    <!-- Page Header Title -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div class="flex items-center gap-3">
            <h1 class="text-2xl font-extrabold text-slate-900 dark:text-white font-heading">License Verification API</h1>
            <!-- Setup Guide Icon Button -->
            <button type="button" onclick="openSetupModal()" class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 hover:bg-indigo-100 dark:hover:bg-indigo-950/70 flex items-center justify-center text-indigo-600 dark:text-indigo-400 border border-indigo-200/50 dark:border-indigo-900/40 cursor-pointer transition-colors shadow-sm" title="How to Setup API">
                <span class="iconify text-lg" data-icon="solar:info-circle-bold"></span>
            </button>
        </div>
        <div class="bg-indigo-50 dark:bg-indigo-950/20 text-indigo-650 dark:text-indigo-400 font-mono text-[10px] font-bold py-2 px-4 rounded-xl border border-indigo-200/50 dark:border-indigo-900/50 flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-ping"></span>
            API Endpoint: /api/verify_license.php
        </div>
    </div>

    <!-- Alert Notifications -->
    <?php if (!empty($error_message)): ?>
        <div class="bg-rose-50 border border-rose-250 text-rose-700 px-4 py-3 rounded-xl text-xs flex items-center gap-2">
            <span class="iconify text-lg" data-icon="solar:danger-bold"></span>
            <?php echo h($error_message); ?>
        </div>
    <?php endif; ?>
    <?php if (!empty($success_message)): ?>
        <div class="bg-emerald-50 border border-emerald-250 text-emerald-700 px-4 py-3 rounded-xl text-xs flex items-center gap-2">
            <span class="iconify text-lg" data-icon="solar:shield-check-bold"></span>
            <?php echo h($success_message); ?>
        </div>
    <?php endif; ?>

    <!-- Summary Metrics Dashboard Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        <!-- Card 1: Total Hits -->
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-5 rounded-3xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-2xl bg-indigo-50 dark:bg-indigo-950/30 text-indigo-600 dark:text-indigo-405 flex items-center justify-center text-2xl shrink-0">
                <span class="iconify" data-icon="solar:checklist-bold"></span>
            </div>
            <div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest block">Total API Hits</span>
                <span class="text-2xl font-extrabold text-slate-900 dark:text-white mt-1 block"><?php echo number_format($stat_total_hits); ?></span>
            </div>
        </div>

        <!-- Card 2: Successful Verifications -->
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-5 rounded-3xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-2xl bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600 dark:text-emerald-405 flex items-center justify-center text-2xl shrink-0">
                <span class="iconify" data-icon="solar:shield-check-bold"></span>
            </div>
            <div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest block">Success Hits</span>
                <span class="text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1 block"><?php echo number_format($stat_success_hits); ?></span>
            </div>
        </div>

        <!-- Card 3: Failed Attempts -->
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-5 rounded-3xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-2xl bg-rose-50 dark:bg-rose-950/30 text-rose-600 dark:text-rose-455 flex items-center justify-center text-2xl shrink-0">
                <span class="iconify" data-icon="solar:shield-warning-bold"></span>
            </div>
            <div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest block">Failed Attempts</span>
                <span class="text-2xl font-extrabold text-rose-600 dark:text-rose-455 mt-1 block"><?php echo number_format($stat_failed_hits); ?></span>
            </div>
        </div>

        <!-- Card 4: Generated API Keys Count -->
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-5 rounded-3xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-2xl bg-amber-50 dark:bg-amber-950/30 text-amber-600 dark:text-amber-405 flex items-center justify-center text-2xl shrink-0">
                <span class="iconify" data-icon="solar:code-square-bold"></span>
            </div>
            <div>
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest block">API Keys</span>
                <span class="text-2xl font-extrabold text-amber-600 dark:text-amber-400 mt-1 block"><?php echo number_format(count($api_keys)); ?></span>
            </div>
        </div>
    </div>

    <!-- Main Workspace Section (Full Width) -->
    <div class="w-full space-y-6">
        
        <!-- API logs, Active Keys & API Keys Tab Card -->
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 rounded-3xl shadow-sm overflow-hidden flex flex-col">
            
            <!-- Tab Headers -->
            <div class="flex border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 overflow-x-auto scrollbar-none">
                <button type="button" onclick="switchMainTab('logs')" id="tab-btn-logs" class="px-6 py-3.5 text-xs font-bold uppercase tracking-wider border-b-2 border-indigo-600 text-indigo-600 dark:text-indigo-400 dark:border-indigo-400 transition-colors cursor-pointer shrink-0">
                    API Verification Logs
                </button>
                <button type="button" onclick="switchMainTab('active-keys')" id="tab-btn-active-keys" class="px-6 py-3.5 text-xs font-bold uppercase tracking-wider border-b-2 border-transparent text-slate-450 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 transition-colors cursor-pointer shrink-0">
                    Active Bound Licenses (<?php echo count($bound_keys); ?>)
                </button>
                <button type="button" onclick="switchMainTab('api-keys')" id="tab-btn-api-keys" class="px-6 py-3.5 text-xs font-bold uppercase tracking-wider border-b-2 border-transparent text-slate-450 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 transition-colors cursor-pointer shrink-0">
                    API Access Keys (<?php echo count($api_keys); ?>)
                </button>
            </div>

            <!-- Panel 1: API Logs View -->
            <div id="main-panel-logs" class="p-6 space-y-5">
                <!-- Filters & Actions -->
                <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="license_api.php?filter=all" class="px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all <?php echo $filter === 'all' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/20' : 'bg-slate-50 dark:bg-slate-800 text-slate-655 dark:text-slate-400 hover:bg-slate-100' ?>">
                            All Hits
                        </a>
                        <a href="license_api.php?filter=success" class="px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all <?php echo $filter === 'success' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/20' : 'bg-slate-50 dark:bg-slate-800 text-slate-655 dark:text-slate-400 hover:bg-slate-100' ?>">
                            Success
                        </a>
                        <a href="license_api.php?filter=failed" class="px-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider transition-all <?php echo $filter === 'failed' ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/20' : 'bg-slate-50 dark:bg-slate-800 text-slate-655 dark:text-slate-400 hover:bg-slate-100' ?>">
                            Failures
                        </a>
                    </div>
                    
                    <?php if (count($logs) > 0): ?>
                        <button type="button" onclick="openClearLogsModal()" class="bg-red-50 hover:bg-red-100 dark:bg-red-950/20 dark:hover:bg-red-900/60 text-red-600 dark:text-red-400 py-2 px-3.5 rounded-xl text-[10px] font-bold uppercase tracking-wider transition-all border border-red-200/50 dark:border-red-900/50 cursor-pointer flex items-center gap-1.5 shrink-0">
                            <span class="iconify" data-icon="solar:trash-can-bold"></span> Clear Displayed Logs
                        </button>
                    <?php endif; ?>
                </div>

                <!-- Logs Table -->
                <div class="border border-slate-200/50 dark:border-slate-855/50 rounded-2xl overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-400 text-[10px]">
                                    <th class="p-4">Log ID</th>
                                    <th class="p-4">License Key</th>
                                    <th class="p-4">Domain Address</th>
                                    <th class="p-4">Status</th>
                                    <th class="p-4">IP / Time</th>
                                    <th class="p-4 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800/40">
                                <?php if (count($logs) > 0): ?>
                                    <?php foreach ($logs as $log): ?>
                                        <tr class="hover:bg-slate-50/20 last:border-none transition-colors text-[11px]">
                                            <td class="p-4 font-mono text-slate-400">#<?php echo $log['id']; ?></td>
                                            <td class="p-4">
                                                <span class="font-mono font-bold text-slate-700 dark:text-slate-300 block select-all"><?php echo h($log['license_key']); ?></span>
                                                <?php if ($log['service_title']): ?>
                                                    <span class="text-[9px] text-indigo-500 font-semibold"><?php echo h($log['service_title']); ?></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-4 text-slate-800 dark:text-slate-200 font-medium select-all break-all"><?php echo h($log['domain']); ?></td>
                                            <td class="p-4">
                                                <?php if ($log['status'] === 'success'): ?>
                                                    <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-600 border border-emerald-250 text-[9px] font-bold uppercase dark:bg-emerald-950/20">Success</span>
                                                <?php else: ?>
                                                    <span class="px-2 py-0.5 rounded bg-rose-50 text-rose-600 border border-rose-250 text-[9px] font-bold uppercase dark:bg-rose-950/20">Failed</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-4 text-slate-455 dark:text-slate-400 font-mono">
                                                <span class="block"><?php echo h($log['ip_address'] ?: 'N/A'); ?></span>
                                                <span class="text-[9px] text-slate-400"><?php echo date('Y-m-d H:i:s', strtotime($log['created_at'])); ?></span>
                                            </td>
                                            <td class="p-4 text-right">
                                                <button type="button" onclick="openLogModal(<?php echo htmlspecialchars(json_encode($log), ENT_QUOTES, 'UTF-8'); ?>)" class="bg-slate-50 hover:bg-slate-100 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-655 dark:text-slate-300 py-1.5 px-2.5 rounded-lg font-bold border border-slate-200/50 dark:border-slate-700/50 transition-colors text-[10px] cursor-pointer">
                                                    Inspect
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center py-10 text-slate-400">No api logs matching this status found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Pagination Navigation Controls -->
                <?php if ($total_pages > 1): ?>
                    <div class="flex flex-col sm:flex-row items-center justify-between border-t border-slate-100 dark:border-slate-800/40 pt-4 gap-4">
                        <div class="text-xs text-slate-450 dark:text-slate-500">
                            Showing <strong class="font-semibold text-slate-800 dark:text-white"><?php echo min($total_records, $offset + 1); ?></strong> to <strong class="font-semibold text-slate-800 dark:text-white"><?php echo min($total_records, $offset + count($logs)); ?></strong> of <strong class="font-semibold text-slate-800 dark:text-white"><?php echo $total_records; ?></strong> API checks
                        </div>
                        <div class="flex items-center gap-1">
                            <?php if ($current_page > 1): ?>
                                <a href="license_api.php?filter=<?php echo urlencode($filter); ?>&page=<?php echo $current_page - 1; ?>" class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-100 transition-colors text-xs font-bold flex items-center gap-1 cursor-pointer">
                                    <span class="iconify" data-icon="solar:arrow-left-bold"></span> Prev
                                </a>
                            <?php endif; ?>

                            <?php
                            $start_page = max(1, $current_page - 2);
                            $end_page = min($total_pages, $start_page + 4);
                            for ($p = $start_page; $p <= $end_page; $p++):
                            ?>
                                <a href="license_api.php?filter=<?php echo urlencode($filter); ?>&page=<?php echo $p; ?>" class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all <?php echo $p === $current_page ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/10' : 'bg-slate-50 dark:bg-slate-800 text-slate-655 dark:text-slate-400 hover:bg-slate-100' ?>">
                                    <?php echo $p; ?>
                                </a>
                            <?php endfor; ?>

                            <?php if ($current_page < $total_pages): ?>
                                <a href="license_api.php?filter=<?php echo urlencode($filter); ?>&page=<?php echo $current_page + 1; ?>" class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-100 transition-colors text-xs font-bold flex items-center gap-1 cursor-pointer">
                                    Next <span class="iconify" data-icon="solar:arrow-right-bold"></span>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Panel 2: Active Bound Licenses View -->
            <div id="main-panel-active-keys" class="p-6 space-y-5 hidden">
                <!-- Search Header -->
                <div class="flex items-center bg-slate-50 dark:bg-[#1d1d1f] border border-[#e0e0e0] dark:border-[#333333] px-4 py-2.5 rounded-xl text-xs gap-3">
                    <span class="iconify text-lg text-slate-400" data-icon="solar:magnifer-bold"></span>
                    <input type="text" id="active-keys-search" oninput="filterActiveKeys()" class="w-full bg-transparent border-none outline-none text-slate-800 dark:text-white" placeholder="Search bound keys by license key value, domain name, or project title...">
                </div>

                <!-- Active Keys Table -->
                <div class="border border-slate-200/50 dark:border-slate-850/50 rounded-2xl overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-400 text-[10px]">
                                    <th class="p-4">License Key</th>
                                    <th class="p-4">Product / Item</th>
                                    <th class="p-4">Bound Domain</th>
                                    <th class="p-4">Assignment Info</th>
                                    <th class="p-4 text-right">Action</th>
                                </tr>
                            </thead>
                            <tbody id="active-keys-tbody" class="divide-y divide-slate-100 dark:divide-slate-800/40">
                                <?php if (count($bound_keys) > 0): ?>
                                    <?php foreach ($bound_keys as $bk): ?>
                                        <tr class="hover:bg-slate-50/20 last:border-none transition-colors text-[11px]">
                                            <td class="p-4 font-mono font-bold text-slate-700 dark:text-slate-350 col-key select-all">
                                                <?php echo h($bk['product_key']); ?>
                                            </td>
                                            <td class="p-4 col-product">
                                                <span class="font-bold text-slate-800 dark:text-slate-200 block"><?php echo h($bk['service_title']); ?></span>
                                                <span class="text-[9px] text-slate-400 uppercase tracking-wide">Key ID: #<?php echo $bk['id']; ?></span>
                                            </td>
                                            <td class="p-4 font-semibold text-indigo-650 dark:text-indigo-400 col-domain select-all">
                                                <div class="flex items-center gap-1">
                                                    <span class="iconify" data-icon="solar:globus-bold"></span>
                                                    <?php echo h($bk['domain']); ?>
                                                </div>
                                            </td>
                                            <td class="p-4">
                                                <?php if ($bk['order_no']): ?>
                                                    <span class="block font-medium text-slate-700 dark:text-slate-300">Order: <?php echo h($bk['order_no']); ?></span>
                                                    <span class="text-[10px] text-slate-400 block">User: <?php echo h($bk['user_name']); ?></span>
                                                <?php else: ?>
                                                    <span class="text-slate-400 italic">Manual Setup</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-4 text-right">
                                                <button type="button" onclick="openDelinkModal(<?php echo $bk['id']; ?>, '<?php echo h($bk['product_key']); ?>')" class="bg-red-50 hover:bg-red-100 dark:bg-red-950/20 dark:hover:bg-red-900/60 text-red-655 dark:text-red-400 py-1.5 px-3 rounded-lg font-bold border border-red-200/50 dark:border-red-900/50 transition-colors text-[10px] cursor-pointer flex items-center justify-center gap-1.5 ml-auto">
                                                    <span class="iconify" data-icon="solar:link-broken-bold"></span> Delink Domain
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr id="no-active-keys-row">
                                        <td colspan="5" class="text-center py-12 text-slate-400 italic">No license keys are currently bound to any domain addresses.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Panel 3: Authorized API Keys View -->
            <div id="main-panel-api-keys" class="p-6 space-y-5 hidden">
                <!-- Action Header -->
                <div class="flex flex-col sm:flex-row justify-between sm:items-center border-b border-slate-100 dark:border-slate-800/40 pb-4 gap-4">
                    <div class="space-y-1">
                        <h3 class="text-xs font-bold text-slate-800 dark:text-white uppercase tracking-wider">Authorized Installer API Keys</h3>
                        <p class="text-[11px] text-slate-400">Generate secure 40-character hexadecimal API keys to allow client wizards to hit the verify endpoint.</p>
                    </div>
                    <button type="button" onclick="generateNewApiKey()" class="bg-indigo-600 hover:bg-indigo-755 text-white font-bold text-xs py-2.5 px-4 rounded-xl shadow-md transition-all flex items-center justify-center gap-1.5 cursor-pointer shrink-0">
                        <span class="iconify text-base" data-icon="solar:add-circle-bold"></span> Generate API Key
                    </button>
                </div>

                <!-- API Keys Table -->
                <div class="border border-slate-200/50 dark:border-slate-850/50 rounded-2xl overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead>
                                <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-400 text-[10px]">
                                    <th class="p-4 w-16">Key ID</th>
                                    <th class="p-4">Hex API Key Value</th>
                                    <th class="p-4">Status</th>
                                    <th class="p-4">Generated Date</th>
                                    <th class="p-4 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800/40 font-mono">
                                <?php if (count($api_keys) > 0): ?>
                                    <?php foreach ($api_keys as $ak): ?>
                                        <tr class="hover:bg-slate-50/20 last:border-none transition-colors text-[11px]">
                                            <td class="p-4 text-slate-400">#<?php echo $ak['id']; ?></td>
                                            <td class="p-4 font-bold text-slate-800 dark:text-slate-250 select-all tracking-wider break-all">
                                                <?php echo h($ak['api_key']); ?>
                                            </td>
                                            <td class="p-4">
                                                <?php if ($ak['status'] === 'active'): ?>
                                                    <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-600 border border-emerald-250 text-[9px] font-bold uppercase dark:bg-emerald-950/20">Active</span>
                                                <?php else: ?>
                                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-500 border border-slate-200 text-[9px] font-bold uppercase dark:bg-slate-800/40 dark:border-slate-700">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="p-4 text-slate-400 font-sans">
                                                <?php echo date('Y-m-d H:i:s', strtotime($ak['created_at'])); ?>
                                            </td>
                                            <td class="p-4 text-right font-sans">
                                                <div class="flex items-center justify-end gap-2">
                                                    <!-- Toggle Status -->
                                                    <button type="button" onclick="openToggleApiKeyModal(<?php echo $ak['id']; ?>, '<?php echo h(substr($ak['api_key'], 0, 8)); ?>...', '<?php echo $ak['status']; ?>')" class="p-1 text-slate-400 hover:text-indigo-650 transition-colors cursor-pointer" title="Toggle Active Status">
                                                        <span class="iconify text-base" data-icon="solar:power-bold"></span>
                                                    </button>
                                                    <!-- Delete API Key -->
                                                    <button type="button" onclick="openDeleteApiKeyModal(<?php echo $ak['id']; ?>, '<?php echo h(substr($ak['api_key'], 0, 8)); ?>...')" class="p-1 text-slate-400 hover:text-red-500 transition-colors cursor-pointer" title="Delete API Key">
                                                        <span class="iconify text-base" data-icon="solar:trash-can-bold"></span>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr id="no-api-keys-row">
                                        <td colspan="5" class="text-center py-10 text-slate-405 font-sans italic">No custom API keys provisioned. Click "+ Generate API Key" to authorize wizard installations.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Clear Verification Logs Modal Confirmation -->
<div id="clear-logs-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 animate-fade-in font-sans">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-sm w-full relative shadow-2xl space-y-5 text-center">
        <div class="w-14 h-14 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center mx-auto text-2xl">
            <span class="iconify" data-icon="solar:trash-can-bold"></span>
        </div>
        <div class="space-y-2">
            <h3 class="font-heading font-extrabold text-base text-slate-900 dark:text-white font-bold">Clear API logs?</h3>
            <p class="text-xs text-slate-500 leading-relaxed">Are you sure you want to clear the logs with status "<span class="font-semibold uppercase"><?php echo h($filter); ?></span>"? This operation is irreversible.</p>
        </div>
        <form method="POST" action="license_api.php?filter=<?php echo urlencode($filter); ?>" class="flex gap-3">
            <input type="hidden" name="clear_logs" value="1">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <button type="button" onclick="closeClearLogsModal()" class="w-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-bold py-2.5 rounded-xl text-xs transition-colors cursor-pointer border border-slate-200/40 dark:border-slate-700/40">Cancel</button>
            <button type="submit" class="w-full bg-red-500 hover:bg-red-655 text-white font-bold py-2.5 rounded-xl text-xs transition-colors cursor-pointer shadow-md shadow-red-500/10">Delete Logs</button>
        </form>
    </div>
</div>

<!-- Delink Domain Modal Confirmation -->
<div id="delink-key-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 animate-fade-in font-sans">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-sm w-full relative shadow-2xl space-y-5 text-center">
        <div class="w-14 h-14 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center mx-auto text-2xl">
            <span class="iconify" data-icon="solar:link-broken-bold"></span>
        </div>
        <div class="space-y-2">
            <h3 class="font-heading font-extrabold text-base text-slate-900 dark:text-white font-bold">Unlink Domain?</h3>
            <p class="text-xs text-slate-500 leading-relaxed">Are you sure you want to unlink the domain from license key <span id="delink-modal-key-val" class="font-mono font-semibold break-all text-slate-850 dark:text-white"></span>?</p>
        </div>
        <div class="flex gap-3 w-full">
            <input type="hidden" id="delink-modal-key-id" value="">
            <button type="button" onclick="closeDelinkModal()" class="w-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-bold py-2.5 rounded-xl text-xs transition-colors cursor-pointer border border-slate-200/40 dark:border-slate-700/40">Cancel</button>
            <button type="button" onclick="confirmDelinkLicense()" class="w-full bg-red-500 hover:bg-red-655 text-white font-bold py-2.5 rounded-xl text-xs transition-colors cursor-pointer shadow-md shadow-red-500/10">Unlink</button>
        </div>
    </div>
</div>

<!-- Delete API Key Modal Confirmation -->
<div id="delete-apikey-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 animate-fade-in font-sans">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-sm w-full relative shadow-2xl space-y-5 text-center">
        <div class="w-14 h-14 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center mx-auto text-2xl">
            <span class="iconify" data-icon="solar:trash-can-bold"></span>
        </div>
        <div class="space-y-2">
            <h3 class="font-heading font-extrabold text-base text-slate-900 dark:text-white font-bold">Delete API Access Key?</h3>
            <p class="text-xs text-slate-500 leading-relaxed">Are you sure you want to permanently delete the API key starting with "<span id="delete-apikey-val" class="font-mono font-bold text-slate-855 dark:text-white"></span>"? Any software installations currently validating with this key will stop working.</p>
        </div>
        <div class="flex gap-3 w-full">
            <input type="hidden" id="delete-apikey-id" value="">
            <button type="button" onclick="closeDeleteApiKeyModal()" class="w-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-bold py-2.5 rounded-xl text-xs transition-colors cursor-pointer border border-slate-200/40 dark:border-slate-700/40">Cancel</button>
            <button type="button" onclick="confirmDeleteApiKey()" class="w-full bg-red-500 hover:bg-red-655 text-white font-bold py-2.5 rounded-xl text-xs transition-colors cursor-pointer shadow-md shadow-red-500/10">Delete Key</button>
        </div>
    </div>
</div>

<!-- Toggle API Key Modal Confirmation -->
<div id="toggle-apikey-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 animate-fade-in font-sans">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-sm w-full relative shadow-2xl space-y-5 text-center">
        <div id="toggle-apikey-icon-container" class="w-14 h-14 bg-indigo-50 dark:bg-indigo-950/20 text-indigo-500 rounded-full flex items-center justify-center mx-auto text-2xl">
            <span class="iconify" data-icon="solar:power-bold"></span>
        </div>
        <div class="space-y-2">
            <h3 id="toggle-apikey-title" class="font-heading font-extrabold text-base text-slate-900 dark:text-white font-bold">Toggle API Key?</h3>
            <p class="text-xs text-slate-500 leading-relaxed">Are you sure you want to <span id="toggle-apikey-action-text" class="font-bold text-slate-800 dark:text-white"></span> the API key <span id="toggle-apikey-val" class="font-mono font-bold text-slate-855 dark:text-white"></span>?</p>
        </div>
        <div class="flex gap-3 w-full">
            <input type="hidden" id="toggle-apikey-id" value="">
            <button type="button" onclick="closeToggleApiKeyModal()" class="w-full bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-bold py-2.5 rounded-xl text-xs transition-colors cursor-pointer border border-slate-200/40 dark:border-slate-700/40">Cancel</button>
            <button type="button" onclick="confirmToggleApiKey()" class="w-full bg-indigo-600 hover:bg-indigo-755 text-white font-bold py-2.5 rounded-xl text-xs transition-colors cursor-pointer shadow-md shadow-indigo-500/10">Confirm</button>
        </div>
    </div>
</div>

<!-- API Setup Instructions Modal Popup -->
<div id="api-setup-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 animate-fade-in font-sans">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-2xl w-full relative shadow-2xl space-y-5 max-h-[85vh] overflow-y-auto text-left">
        <!-- Close icon button -->
        <button type="button" onclick="closeSetupModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="border-b border-slate-150 dark:border-slate-800/40 pb-3 flex items-center gap-2">
            <span class="iconify text-2xl text-indigo-600 dark:text-indigo-400" data-icon="solar:info-circle-bold"></span>
            <div>
                <h3 class="font-heading font-extrabold text-base text-slate-900 dark:text-white font-bold">API Integration Reference</h3>
                <p class="text-[10px] text-slate-400 mt-0.5 font-sans font-normal">How to setup and integrate this license API inside your software installation wizard.</p>
            </div>
        </div>
        
        <div class="space-y-4 text-xs">
            <!-- Endpoint -->
            <div class="space-y-1.5">
                <span class="block text-[10px] font-bold uppercase tracking-widest text-slate-455 dark:text-slate-400">Endpoint URL</span>
                <div class="flex gap-2">
                    <input type="text" id="setup-api-url" readOnly value="https://dameosai.com/api/verify_license.php" class="w-full px-3.5 py-2 bg-slate-50 dark:bg-[#1d1d1f] border border-[#e0e0e0] dark:border-[#333333] rounded-xl text-xs outline-none font-mono text-slate-700 dark:text-slate-300">
                    <button type="button" onclick="copySetupUrl()" class="bg-indigo-600 hover:bg-indigo-755 text-white font-bold text-xs px-4 rounded-xl transition-all cursor-pointer flex items-center justify-center shrink-0">
                        <span class="iconify mr-1" data-icon="solar:copy-bold"></span> Copy
                    </button>
                </div>
            </div>

            <!-- Parameters Grid Table -->
            <div class="space-y-2">
                <span class="block text-[10px] font-bold uppercase tracking-widest text-slate-455 dark:text-slate-400 font-bold">Required Parameters</span>
                <div class="border border-slate-150 dark:border-slate-800/40 rounded-xl overflow-hidden">
                    <table class="w-full border-collapse text-[11px] text-left">
                        <thead>
                            <tr class="border-b border-slate-150 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 text-slate-455 font-bold uppercase tracking-wider text-[9px]">
                                <th class="p-3 w-1/4">Parameter</th>
                                <th class="p-3 w-1/5">Type</th>
                                <th class="p-3">Description</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/40 text-slate-655 dark:text-slate-350">
                            <tr>
                                <td class="p-3 font-mono font-bold text-slate-800 dark:text-slate-200">api_key</td>
                                <td class="p-3 font-light text-slate-500">string</td>
                                <td class="p-3 font-light">Your secure 40-char generated API Access Key. (Authorizes the request).</td>
                            </tr>
                            <tr>
                                <td class="p-3 font-mono font-bold text-slate-800 dark:text-slate-200">license_key</td>
                                <td class="p-3 font-light text-slate-500">string</td>
                                <td class="p-3 font-light">The license key entered by the client.</td>
                            </tr>
                            <tr>
                                <td class="p-3 font-mono font-bold text-slate-800 dark:text-slate-200">domain</td>
                                <td class="p-3 font-light text-slate-500">string</td>
                                <td class="p-3 font-light">The host domain of client installation website. Limits key to 1 domain.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- PHP Integration Code -->
            <div class="space-y-2">
                <span class="block text-[10px] font-bold uppercase tracking-widest text-slate-455 dark:text-slate-400 font-bold">Integration Snippet (PHP Copy-Paste)</span>
                <pre class="bg-slate-955 border border-slate-900 text-indigo-400 dark:text-indigo-300 font-mono text-[10px] p-4 rounded-xl overflow-x-auto whitespace-pre leading-relaxed max-h-52 overflow-y-auto scrollbar-thin">function verify_software_license($license_key) {
  $api_url = "https://dameosai.com/api/verify_license.php";
  $domain = $_SERVER['HTTP_HOST'] ?? 'unknown.com';
  
  $query = http_build_query([
    'api_key' => '<?php echo $demo_api_key; ?>',
    'license_key' => $license_key,
    'domain' => $domain
  ]);
  
  $res = @file_get_contents($api_url . "?" . $query);
  if (!$res) return ['status' => 'failed', 'message' => 'Connection failed.'];
  
  return json_decode($res, true);
}</pre>
            </div>
        </div>
        
        <div class="pt-2 text-right font-sans">
            <button type="button" onclick="closeSetupModal()" class="w-full sm:w-auto bg-indigo-600 hover:bg-indigo-755 text-white font-bold py-2.5 px-6 rounded-xl text-xs shadow-md transition-colors cursor-pointer">Close Reference</button>
        </div>
    </div>
</div>

<!-- Inspect Log Details Modal Popup -->
<div id="log-details-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 animate-fade-in font-sans">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-xl w-full relative shadow-2xl space-y-5 max-h-[85vh] overflow-y-auto text-left">
        <!-- Close icon button -->
        <button type="button" onclick="closeLogModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="border-b border-slate-150 dark:border-slate-800/40 pb-3">
            <div class="flex items-center gap-3">
                <span class="text-[10px] font-bold uppercase tracking-widest text-indigo-650 dark:text-violet-400">Log Entry Inspect</span>
                <span id="modal-log-badge" class="px-2 py-0.5 rounded text-[8px] font-bold uppercase"></span>
            </div>
            <h3 class="font-heading font-extrabold text-base text-slate-900 dark:text-white mt-2">API Verification Request Details</h3>
            <div class="text-[10px] text-slate-400 mt-1">Logged: <span id="modal-log-time" class="font-mono"></span> | IP: <span id="modal-log-ip" class="font-mono"></span></div>
        </div>
        
        <!-- Field Matrix details -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
            <div class="bg-slate-50 dark:bg-[#151D30] p-3 rounded-xl border border-slate-100 dark:border-slate-800/40">
                <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block mb-1">License Key</span>
                <span id="modal-log-key" class="font-mono font-bold text-slate-800 dark:text-slate-350 select-all block break-all text-left"></span>
            </div>
            
            <div class="bg-slate-50 dark:bg-[#151D30] p-3 rounded-xl border border-slate-100 dark:border-slate-800/40">
                <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block mb-1">Requesting Domain</span>
                <span id="modal-log-domain" class="font-medium text-slate-800 dark:text-slate-300 select-all block break-all text-left"></span>
            </div>

            <div class="bg-slate-50 dark:bg-[#151D30] p-3 rounded-xl border border-slate-100 dark:border-slate-800/40 sm:col-span-2">
                <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block mb-1">Project Name (Product)</span>
                <span id="modal-log-product" class="font-bold text-slate-800 dark:text-slate-300 text-left block"></span>
            </div>

            <div class="bg-slate-50 dark:bg-[#151D30] p-3 rounded-xl border border-slate-100 dark:border-slate-800/40 sm:col-span-2">
                <span class="text-[9px] font-bold text-slate-400 uppercase tracking-wider block mb-1">Response message / Detail</span>
                <p id="modal-log-message" class="text-slate-650 dark:text-slate-355 leading-relaxed font-medium text-left"></p>
            </div>
        </div>
        
        <div class="pt-2 text-right">
            <button type="button" onclick="closeLogModal()" class="w-full sm:w-auto bg-indigo-600 hover:bg-indigo-755 text-white font-bold py-2.5 px-6 rounded-xl text-xs shadow-md transition-colors cursor-pointer">Done</button>
        </div>
    </div>
</div>

<script>
// Tab Switching controller
function switchMainTab(tab) {
    const tabLogs = document.getElementById('tab-btn-logs');
    const tabKeys = document.getElementById('tab-btn-active-keys');
    const tabApiKeys = document.getElementById('tab-btn-api-keys');
    const panelLogs = document.getElementById('main-panel-logs');
    const panelKeys = document.getElementById('main-panel-active-keys');
    const panelApiKeys = document.getElementById('main-panel-api-keys');
    
    // De-activate all tab headers
    [tabLogs, tabKeys, tabApiKeys].forEach(el => {
        el.className = "px-6 py-3.5 text-xs font-bold uppercase tracking-wider border-b-2 border-transparent text-slate-450 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 transition-colors cursor-pointer shrink-0";
    });
    // Hide all panels
    [panelLogs, panelKeys, panelApiKeys].forEach(el => {
        el.classList.add('hidden');
    });

    if (tab === 'logs') {
        tabLogs.className = "px-6 py-3.5 text-xs font-bold uppercase tracking-wider border-b-2 border-indigo-600 text-indigo-600 dark:text-indigo-400 dark:border-indigo-400 transition-colors cursor-pointer shrink-0";
        panelLogs.classList.remove('hidden');
    } else if (tab === 'active-keys') {
        tabKeys.className = "px-6 py-3.5 text-xs font-bold uppercase tracking-wider border-b-2 border-indigo-600 text-indigo-600 dark:text-indigo-400 dark:border-indigo-400 transition-colors cursor-pointer shrink-0";
        panelKeys.classList.remove('hidden');
    } else if (tab === 'api-keys') {
        tabApiKeys.className = "px-6 py-3.5 text-xs font-bold uppercase tracking-wider border-b-2 border-indigo-600 text-indigo-600 dark:text-indigo-400 dark:border-indigo-400 transition-colors cursor-pointer shrink-0";
        panelApiKeys.classList.remove('hidden');
    }
}

// Active keys search filtering
function filterActiveKeys() {
    const q = document.getElementById('active-keys-search').value.toLowerCase().trim();
    const rows = document.querySelectorAll('#active-keys-tbody tr');
    
    rows.forEach(row => {
        if (row.id === 'no-active-keys-row') return;
        const key = row.querySelector('.col-key').textContent.toLowerCase();
        const domain = row.querySelector('.col-domain').textContent.toLowerCase();
        const product = row.querySelector('.col-product').textContent.toLowerCase();
        
        if (key.includes(q) || domain.includes(q) || product.includes(q)) {
            row.classList.remove('hidden');
        } else {
            row.classList.add('hidden');
        }
    });
}

// Delink Modal triggers
const delinkModal = document.getElementById('delink-key-modal');
function openDelinkModal(keyId, keyVal) {
    document.getElementById('delink-modal-key-id').value = keyId;
    document.getElementById('delink-modal-key-val').textContent = keyVal;
    delinkModal.classList.remove('hidden');
    delinkModal.classList.add('flex');
}
function closeDelinkModal() {
    delinkModal.classList.remove('flex');
    delinkModal.classList.add('hidden');
}

// Delink confirm AJAX handler
function confirmDelinkLicense() {
    const keyId = document.getElementById('delink-modal-key-id').value;
    fetch(`license_api.php?action=delink_key&key_id=${keyId}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                location.reload(); // Reload dashboard stats & active keys count
            } else {
                alert('Failed to unlink domain from license key.');
            }
        })
        .catch(() => alert('Network connection error.'))
        .finally(() => {
            closeDelinkModal();
        });
}

// API Key generation triggers
function generateNewApiKey() {
    fetch('license_api.php?action=generate_api_key')
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('Failed to generate a new API key.');
            }
        })
        .catch(() => alert('Network connection error.'));
}

// Toggle API Key Modal handlers
const toggleApiKeyModal = document.getElementById('toggle-apikey-modal');
function openToggleApiKeyModal(keyId, keyVal, currentStatus) {
    const actionText = currentStatus === 'active' ? 'suspend' : 'activate';
    const actionTitle = currentStatus === 'active' ? 'Suspend API Key?' : 'Activate API Key?';
    
    document.getElementById('toggle-apikey-id').value = keyId;
    document.getElementById('toggle-apikey-val').textContent = keyVal;
    document.getElementById('toggle-apikey-action-text').textContent = actionText;
    document.getElementById('toggle-apikey-title').textContent = actionTitle;
    
    const iconContainer = document.getElementById('toggle-apikey-icon-container');
    if (currentStatus === 'active') {
        iconContainer.className = "w-14 h-14 bg-amber-50 dark:bg-amber-955/20 text-amber-500 rounded-full flex items-center justify-center mx-auto text-2xl";
    } else {
        iconContainer.className = "w-14 h-14 bg-emerald-50 dark:bg-emerald-955/20 text-emerald-500 rounded-full flex items-center justify-center mx-auto text-2xl";
    }

    toggleApiKeyModal.classList.remove('hidden');
    toggleApiKeyModal.classList.add('flex');
}
function closeToggleApiKeyModal() {
    toggleApiKeyModal.classList.remove('flex');
    toggleApiKeyModal.classList.add('hidden');
}
function confirmToggleApiKey() {
    const keyId = document.getElementById('toggle-apikey-id').value;
    fetch(`license_api.php?action=toggle_api_key&key_id=${keyId}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('Failed to update API key status.');
            }
        })
        .catch(() => alert('Network connection error.'))
        .finally(() => {
            closeToggleApiKeyModal();
        });
}

// Delete API Key Modal handlers
const deleteApiKeyModal = document.getElementById('delete-apikey-modal');
function openDeleteApiKeyModal(keyId, keyVal) {
    document.getElementById('delete-apikey-id').value = keyId;
    document.getElementById('delete-apikey-val').textContent = keyVal;
    deleteApiKeyModal.classList.remove('hidden');
    deleteApiKeyModal.classList.add('flex');
}
function closeDeleteApiKeyModal() {
    deleteApiKeyModal.classList.remove('flex');
    deleteApiKeyModal.classList.add('hidden');
}
function confirmDeleteApiKey() {
    const keyId = document.getElementById('delete-apikey-id').value;
    fetch(`license_api.php?action=delete_api_key&key_id=${keyId}`)
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('Failed to delete API Access key.');
            }
        })
        .catch(() => alert('Network connection error.'))
        .finally(() => {
            closeDeleteApiKeyModal();
        });
}

// Documentation setup modal triggers
const setupModal = document.getElementById('api-setup-modal');
function openSetupModal() {
    setupModal.classList.remove('hidden');
    setupModal.classList.add('flex');
}
function closeSetupModal() {
    setupModal.classList.remove('flex');
    setupModal.classList.add('hidden');
}

function copySetupUrl() {
    const setupInput = document.getElementById('setup-api-url');
    setupInput.select();
    setupInput.setSelectionRange(0, 99999);
    try {
        navigator.clipboard.writeText(setupInput.value);
        alert('API URL copied!');
    } catch (err) {
        document.execCommand('copy');
        alert('API URL copied!');
    }
}

// Clear Logs confirmation modal triggers
const clearLogsModal = document.getElementById('clear-logs-modal');
function openClearLogsModal() {
    clearLogsModal.classList.remove('hidden');
    clearLogsModal.classList.add('flex');
}
function closeClearLogsModal() {
    clearLogsModal.classList.remove('flex');
    clearLogsModal.classList.add('hidden');
}

// Log inspection popup triggers
const inspectModal = document.getElementById('log-details-modal');
function openLogModal(log) {
    document.getElementById('modal-log-key').textContent = log.license_key;
    document.getElementById('modal-log-domain').textContent = log.domain;
    document.getElementById('modal-log-product').textContent = log.service_title ? log.service_title : 'Unknown Service';
    document.getElementById('modal-log-message').textContent = log.message ? log.message : 'No message description available.';
    document.getElementById('modal-log-time').textContent = log.created_at;
    document.getElementById('modal-log-ip').textContent = log.ip_address ? log.ip_address : 'N/A';
    
    // Set status badge look
    const badge = document.getElementById('modal-log-badge');
    badge.textContent = log.status;
    if (log.status === 'success') {
        badge.className = "px-2.5 py-0.5 rounded text-[8px] font-bold uppercase bg-emerald-50 text-emerald-600 border border-emerald-250 dark:bg-emerald-950/20";
    } else {
        badge.className = "px-2.5 py-0.5 rounded text-[8px] font-bold uppercase bg-rose-50 text-rose-600 border border-rose-250 dark:bg-rose-950/20";
    }

    inspectModal.classList.remove('hidden');
    inspectModal.classList.add('flex');
}
function closeLogModal() {
    inspectModal.classList.remove('flex');
    inspectModal.classList.add('hidden');
}

// Close modals when clicking overlay backdrop
clearLogsModal.addEventListener('click', function(e) {
    if (e.target === this) closeClearLogsModal();
});
inspectModal.addEventListener('click', function(e) {
    if (e.target === this) closeLogModal();
});
delinkModal.addEventListener('click', function(e) {
    if (e.target === this) closeDelinkModal();
});
deleteApiKeyModal.addEventListener('click', function(e) {
    if (e.target === this) closeDeleteApiKeyModal();
});
toggleApiKeyModal.addEventListener('click', function(e) {
    if (e.target === this) closeToggleApiKeyModal();
});
setupModal.addEventListener('click', function(e) {
    if (e.target === this) closeSetupModal();
});
</script>

<?php
include '../assets/php/admin_footer.php';
?>