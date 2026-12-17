<?php
/**
 * Dameosai - Admin Portal Google Analytics Configuration
 */
require_once dirname(__DIR__) . '/db/config.php';
require_once dirname(__DIR__) . '/assets/php/admin_pagination.php';
require_admin();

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

$page_title = "Analytics";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';
?>

<div class="admin-workspace workspace-analytics space-y-6">
    
    <div class="workspace-heading settings-heading flex justify-between items-center border-b border-slate-150 pb-4">
        <div>
            <span class="mb-2 inline-flex rounded-full border border-[#0066ff]/20 bg-[#0066ff]/5 px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-[#0066ff]">Tracking</span>
            <h1 class="font-heading font-extrabold text-2xl text-slate-900">Analytics</h1>
            <p class="text-xs text-slate-550 mt-1">Review revenue performance and order activity from your website database.</p>
        </div>
        
    </div>

    <section class="dashboard-finance" aria-label="Analytics summary">
        <article class="finance-card finance-card-primary"><div class="finance-card-top">Revenue / six months <span class="iconify" data-icon="solar:wallet-money-linear" aria-hidden="true"></span></div><div class="finance-value"><?php echo $report_available ? 'PKR ' . number_format($period_revenue) : 'Unavailable'; ?></div><div class="finance-card-bottom">Approved &amp; completed orders only</div></article>
        <article class="finance-card"><div class="finance-card-top">Total orders <span class="iconify" data-icon="solar:bag-check-linear" aria-hidden="true"></span></div><div class="finance-value"><?php echo $report_available ? number_format($total_orders) : 'Unavailable'; ?></div><div class="finance-card-bottom">All statuses / all time</div></article>
        <article class="finance-card"><div class="finance-card-top">Reporting period</div><div class="finance-value analytics-tracking-state">Six months</div><div class="finance-card-bottom">Current month and previous five months</div></article>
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

</div>
<?php include '../assets/php/admin_footer.php'; ?>
