<?php
/**
 * Dameosai - Admin Portal Google Analytics Configuration
 */
require_once dirname(__DIR__) . '/db/config.php';
require_once dirname(__DIR__) . '/assets/php/admin_pagination.php';
require_admin();

$error_message = '';
$success_message = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    } elseif (isset($_POST['save_analytics_id'])) {
        $analytics_id = trim($_POST['google_analytics_id'] ?? '');
        
        try {
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('google_analytics_id', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$analytics_id, $analytics_id]);
            
            $success_message = "Google Analytics Tracking ID updated successfully.";
            log_activity('system', 'Updated Google Analytics ID', $analytics_id);
        } catch (PDOException $e) {
            $error_message = "Failed to save the Tracking ID in the database.";
        }
    }
}

// Fetch current Google Analytics ID
try {
    $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'google_analytics_id' LIMIT 1");
    $stmt->execute();
    $ga_id = $stmt->fetchColumn() ?: '';
} catch (PDOException $e) {
    $ga_id = '';
}

// First-party order reporting; Google Analytics traffic is not imported here.
$report_available = true;
$monthly_sales = [];
for ($i = 5; $i >= 0; $i--) {
    $monthly_sales[date('Y-m', strtotime("first day of -$i month"))] = 0.0;
}
$order_statuses = [];
try {
    $report = $pdo->prepare("SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, SUM(grand_total) AS revenue
        FROM orders WHERE status IN ('Approved', 'Completed') AND created_at >= ? GROUP BY month ORDER BY month");
    $report->execute([array_key_first($monthly_sales) . '-01']);
    foreach ($report->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (array_key_exists($row['month'], $monthly_sales)) $monthly_sales[$row['month']] = (float)$row['revenue'];
    }
    $order_statuses = $pdo->query("SELECT status, COUNT(*) AS total FROM orders GROUP BY status ORDER BY total DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $report_available = false;
}
$period_revenue = array_sum($monthly_sales);
$total_orders = array_sum(array_column($order_statuses, 'total'));
$chart_max = max(1, ...array_values($monthly_sales));

$page_title = "Google Analytics Integration";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';
?>

<div class="admin-workspace workspace-analytics space-y-6">
    
    <div class="workspace-heading settings-heading flex justify-between items-center border-b border-slate-150 pb-4">
        <div>
            <span class="mb-2 inline-flex rounded-full border border-[#0066ff]/20 bg-[#0066ff]/5 px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-[#0066ff]">Tracking</span>
            <h1 class="font-heading font-extrabold text-2xl text-slate-900">Analytics</h1>
            <p class="text-xs text-slate-550 mt-1">Review order performance and manage your website tracking configuration.</p>
        </div>
        
        <!-- Separate Configuration Button (Matches Internship page styling) -->
        <button onclick="openAnalyticsModal()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 px-5 rounded-xl text-xs shadow-md transition-all cursor-pointer flex items-center gap-1.5">
            <span class="iconify text-base" data-icon="solar:settings-bold"></span> Configure Analytics ID
        </button>
    </div>

    <!-- Alert triggers -->
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-error text-xs p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl"><?php echo h($error_message); ?></div>
    <?php endif; ?>
    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success text-xs p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl"><?php echo h($success_message); ?></div>
    <?php endif; ?>

    <section class="dashboard-finance" aria-label="Analytics summary">
        <article class="finance-card finance-card-primary"><div class="finance-card-top">Revenue / six months <span class="iconify" data-icon="solar:wallet-money-linear" aria-hidden="true"></span></div><div class="finance-value"><?php echo $report_available ? 'PKR ' . number_format($period_revenue) : 'Unavailable'; ?></div><div class="finance-card-bottom">Approved &amp; completed orders only</div></article>
        <article class="finance-card"><div class="finance-card-top">Total orders <span class="iconify" data-icon="solar:bag-check-linear" aria-hidden="true"></span></div><div class="finance-value"><?php echo $report_available ? number_format($total_orders) : 'Unavailable'; ?></div><div class="finance-card-bottom">All statuses / all time</div></article>
        <article class="finance-card"><div class="finance-card-top">Google Analytics <span class="iconify" data-icon="solar:chart-2-linear" aria-hidden="true"></span></div><div class="finance-value analytics-tracking-state"><?php echo $ga_id ? 'Configured' : 'Not configured'; ?></div><div class="finance-card-bottom"><?php echo $ga_id ? h($ga_id) : 'Add your GA4 Measurement ID'; ?> &middot; Data collection not verified</div></article>
    </section>
    <?php if (!$report_available): ?>
    <p role="status" class="alert alert-error">Order reporting is temporarily unavailable. Please try again shortly.</p>
    <?php else: ?>
    <section class="analytics-charts" aria-label="Order reports">
        <article class="finance-card">
            <div class="dashboard-section-heading"><h2>Revenue performance</h2><span>PKR / last six months</span></div>
            <p class="analytics-caption">Monthly revenue from approved and completed orders.</p>
            <div class="analytics-bars" role="list" aria-label="Monthly revenue">
            <?php foreach ($monthly_sales as $month => $revenue): ?>
                <div class="analytics-bar-column" role="listitem">
                    <span class="analytics-bar-value"><?php echo number_format($revenue); ?></span>
                    <div class="analytics-bar-track"><div class="analytics-bar-fill" style="height:<?php echo max(0, min(100, $revenue / $chart_max * 100)); ?>%"></div></div>
                    <span><?php echo date('M Y', strtotime($month . '-01')); ?></span>
                </div>
            <?php endforeach; ?>
            </div>
            <?php if ($period_revenue == 0): ?><p class="analytics-caption">No approved or completed revenue recorded in this period.</p><?php endif; ?>
        </article>
        <article class="finance-card">
            <div class="dashboard-section-heading"><h2>Order breakdown</h2><span>All time</span></div>
            <p class="analytics-caption">Share of orders by current status.</p>
            <div class="analytics-status-list">
            <?php foreach ($order_statuses as $row): $share = $total_orders ? (int)$row['total'] / $total_orders * 100 : 0; ?>
                <div><div class="analytics-status-label"><span><?php echo h($row['status'] ?: 'Unspecified'); ?></span><strong><?php echo number_format((int)$row['total']); ?> <small>(<?php echo round($share); ?>%)</small></strong></div><div class="analytics-status-track"><div style="width:<?php echo $share; ?>%"></div></div></div>
            <?php endforeach; ?>
            <?php if (!$order_statuses): ?><p class="analytics-caption">No orders recorded yet.</p><?php endif; ?>
            </div>
        </article>
    </section>
    <?php endif; ?>

    <!-- Instructions Panel -->
    <div class="workspace-card bg-white border border-slate-200/50 p-6 rounded-2xl shadow-sm space-y-4">
        <h3 class="font-heading font-bold text-base text-slate-900 border-b border-slate-100 pb-2">How It Works</h3>
        <div class="text-xs text-slate-600 space-y-3 leading-relaxed font-light">
            <p>1. Ensure you have created a web data stream inside your <strong>Google Analytics 4 (GA4)</strong> property console.</p>
            <p>2. Retrieve your GA4 Measurement ID (in the format <code>G-XXXXXXXXXX</code>) from your Google Analytics Admin -> Data Streams settings panel.</p>
            <p>3. Click the <strong>"Configure Analytics ID"</strong> button above, paste the ID, and save.</p>
            <p>4. The portal automatically injects the official Google Global Site Tag (<code>gtag.js</code>) scripting blocks into the global site header, for configured page tracking. Verify incoming events in Google Analytics; these reports use your local order database.</p>
        </div>
    </div>

</div>

<!-- Configuration Modal -->
<div id="analytics-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="workspace-card bg-white border border-slate-200 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 class="font-bold text-slate-900">Configure Google Analytics</h3>
            <button onclick="closeAnalyticsModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
            </button>
        </div>
        
        <form action="" method="POST" class="p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="save_analytics_id" value="1">
            
            <div class="space-y-1.5">
                <label for="ga-id-input" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Measurement ID *</label>
                <input type="text" name="google_analytics_id" id="ga-id-input" required placeholder="e.g. G-1234567890" value="<?php echo h($ga_id); ?>"
                    class="w-full bg-[#fafafc] border border-[#e0e0e0] rounded-xl px-4 py-2.5 text-sm outline-none focus:border-indigo-500 text-slate-800">
            </div>
            
            <div class="pt-4 flex items-center justify-end gap-3 border-t border-slate-100 mt-6">
                <button type="button" onclick="closeAnalyticsModal()" class="px-4 py-2 rounded-xl text-xs font-semibold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">Cancel</button>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2 rounded-xl text-xs font-semibold shadow-sm transition-all cursor-pointer">Save Tag ID</button>
            </div>
        </form>
    </div>
</div>

<script>
const analyticsModal = document.getElementById('analytics-modal');

function openAnalyticsModal() {
    if (analyticsModal) {
        analyticsModal.classList.remove('hidden');
        analyticsModal.classList.add('flex');
    }
}

function closeAnalyticsModal() {
    if (analyticsModal) {
        analyticsModal.classList.remove('flex');
        analyticsModal.classList.add('hidden');
    }
}

document.addEventListener('click', function(e) {
    if (e.target === analyticsModal) closeAnalyticsModal();
});
</script>

<?php
include '../assets/php/admin_footer.php';
?>
