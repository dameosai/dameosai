<?php
/**
 * Dameosai - Admin Dashboard Overview
 */
$page_title = "Admin Dashboard";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

// Sales Filter Logic
$sales_filter = $_GET['sales_filter'] ?? '30days';
$sales_labels = [];
$sales_data = [];
$total_sales_period = 0;

// Fetch metrics from Database using PDO
try {
    $total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $total_services = $pdo->query("SELECT COUNT(*) FROM services")->fetchColumn();
    $total_messages = $pdo->query("SELECT COUNT(*) FROM messages")->fetchColumn();
    $total_internships = $pdo->query("SELECT COUNT(*) FROM internships")->fetchColumn();
    $total_carts = $pdo->query("SELECT COUNT(*) FROM cart")->fetchColumn();
    
    // Total approved sales revenue
    $total_sales_revenue = $pdo->query("SELECT SUM(grand_total) FROM orders WHERE status IN ('Approved', 'Completed')")->fetchColumn() ?: 0;

    // Query categories distribution for doughnut representation
    $cat_stmt = $pdo->query("SELECT category, COUNT(*) as count FROM services GROUP BY category");
    $cat_data = $cat_stmt->fetchAll();
    
    // Format categories for ChartJS
    $cat_labels = [];
    $cat_counts = [];
    foreach ($cat_data as $row) {
        $cat_labels[] = uppercase_cat($row['category']);
        $cat_counts[] = (int)$row['count'];
    }
    
    // Fetch recent feedback messages
    $msg_stmt = $pdo->query("SELECT * FROM messages ORDER BY id DESC LIMIT 5");
    $recent_messages = $msg_stmt->fetchAll();

    // Query daily/monthly sales details based on filter
    if ($sales_filter === '7days') {
        $days = 7;
        $temp_data = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $temp_data[$date] = 0;
        }
        $stmt = $pdo->prepare("
            SELECT DATE(created_at) as sale_date, SUM(grand_total) as daily_total 
            FROM orders 
            WHERE status IN ('Approved', 'Completed') AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY DATE(created_at)
        ");
        $stmt->execute([$days]);
        foreach ($stmt->fetchAll() as $row) {
            $temp_data[$row['sale_date']] = (float)$row['daily_total'];
        }
        foreach ($temp_data as $date => $amt) {
            $sales_labels[] = date('M d', strtotime($date));
            $sales_data[] = $amt;
            $total_sales_period += $amt;
        }
    } elseif ($sales_filter === 'this_month') {
        $days = (int)date('d');
        $temp_data = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $temp_data[$date] = 0;
        }
        $stmt = $pdo->prepare("
            SELECT DATE(created_at) as sale_date, SUM(grand_total) as daily_total 
            FROM orders 
            WHERE status IN ('Approved', 'Completed') AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY DATE(created_at)
        ");
        $stmt->execute([$days]);
        foreach ($stmt->fetchAll() as $row) {
            $temp_data[$row['sale_date']] = (float)$row['daily_total'];
        }
        foreach ($temp_data as $date => $amt) {
            $sales_labels[] = date('M d', strtotime($date));
            $sales_data[] = $amt;
            $total_sales_period += $amt;
        }
    } elseif ($sales_filter === 'this_year') {
        $temp_data = [];
        for ($m = 1; $m <= 12; $m++) {
            $month_key = date('Y') . '-' . str_pad($m, 2, '0', STR_PAD_LEFT);
            $temp_data[$month_key] = 0;
        }
        $stmt = $pdo->query("
            SELECT DATE_FORMAT(created_at, '%Y-%m') as sale_month, SUM(grand_total) as monthly_total 
            FROM orders 
            WHERE status IN ('Approved', 'Completed') AND YEAR(created_at) = YEAR(NOW())
            GROUP BY DATE_FORMAT(created_at, '%Y-%m')
        ");
        foreach ($stmt->fetchAll() as $row) {
            $temp_data[$row['sale_month']] = (float)$row['monthly_total'];
        }
        foreach ($temp_data as $month_key => $amt) {
            $sales_labels[] = date('F', strtotime($month_key . '-01'));
            $sales_data[] = $amt;
            $total_sales_period += $amt;
        }
    } else {
        // 30 days default
        $sales_filter = '30days';
        $days = 30;
        $temp_data = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-$i days"));
            $temp_data[$date] = 0;
        }
        $stmt = $pdo->prepare("
            SELECT DATE(created_at) as sale_date, SUM(grand_total) as daily_total 
            FROM orders 
            WHERE status IN ('Approved', 'Completed') AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY DATE(created_at)
        ");
        $stmt->execute([$days]);
        foreach ($stmt->fetchAll() as $row) {
            $temp_data[$row['sale_date']] = (float)$row['daily_total'];
        }
        foreach ($temp_data as $date => $amt) {
            $sales_labels[] = date('M d', strtotime($date));
            $sales_data[] = $amt;
            $total_sales_period += $amt;
        }
    }

} catch (PDOException $e) {
    $total_users = $total_services = $total_messages = $total_internships = $total_carts = $total_sales_revenue = 0;
    $cat_labels = $cat_counts = [];
    $recent_messages = [];
}

// Category capitalization formatter
function uppercase_cat($cat) {
    switch ($cat) {
        case 'fullstack': return 'Full-Stack SaaS';
        case 'web-templates': return 'Web Templates';
        case 'mobile': return 'Mobile Apps';
        case 'scripts': return 'Backend Scripts';
        default: return ucfirst($cat);
    }
}
?>

<main class="admin-workspace workspace-dashboard space-y-6">
<header class="workspace-heading settings-heading flex flex-wrap items-center justify-between gap-5">
    <div><span class="workspace-eyebrow">Workspace overview</span><h1>Dashboard</h1><p>Monitor sales, customers and the latest activity across your website.</p></div>
    <a href="services?section=projects&amp;view=add" class="workspace-primary"><span class="iconify" data-icon="solar:add-circle-linear" aria-hidden="true"></span> Add project</a>
</header>
<!-- Metrics Summary Grid -->
<section class="workspace-metrics">
    <!-- Total Revenue -->
    <div class="workspace-card bg-white border border-slate-200/50 p-5 rounded-2xl flex items-center gap-4 shadow-sm">
        <div class="w-12 h-12 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center text-xl shrink-0">
            <span class="iconify" data-icon="solar:card-transfer-bold"></span>
        </div>
        <div>
            <div class="text-lg font-extrabold text-slate-900 tracking-tight">Rs. <?php echo number_format($total_sales_revenue); ?></div>
            <div class="text-[9px] text-slate-400 font-bold uppercase tracking-widest mt-1">Total Sales</div>
        </div>
    </div>

    <!-- Total Users -->
    <div class="workspace-card bg-white border border-slate-200/50 p-5 rounded-2xl flex items-center gap-4 shadow-sm">
        <div class="w-12 h-12 rounded-xl bg-indigo-100 text-indigo-650 flex items-center justify-center text-xl shrink-0">
            <span class="iconify" data-icon="solar:users-group-two-rounded-bold"></span>
        </div>
        <div>
            <div class="text-lg font-extrabold text-slate-900 tracking-tight"><?php echo $total_users; ?></div>
            <div class="text-[9px] text-slate-400 font-bold uppercase tracking-widest mt-1">Total Users</div>
        </div>
    </div>
    
    <!-- Total Services -->
    <div class="workspace-card bg-white border border-slate-200/50 p-5 rounded-2xl flex items-center gap-4 shadow-sm">
        <div class="w-12 h-12 rounded-xl bg-amber-100 text-amber-500 flex items-center justify-center text-xl shrink-0">
            <span class="iconify" data-icon="solar:box-bold"></span>
        </div>
        <div>
            <div class="text-lg font-extrabold text-slate-900 tracking-tight"><?php echo $total_services; ?></div>
            <div class="text-[9px] text-slate-400 font-bold uppercase tracking-widest mt-1">Catalog</div>
        </div>
    </div>
    
    <!-- Total Messages -->
    <div class="workspace-card bg-white border border-slate-200/50 p-5 rounded-2xl flex items-center gap-4 shadow-sm">
        <div class="w-12 h-12 rounded-xl bg-sky-100 text-sky-500 flex items-center justify-center text-xl shrink-0">
            <span class="iconify" data-icon="solar:letter-bold"></span>
        </div>
        <div>
            <div class="text-lg font-extrabold text-slate-900 tracking-tight"><?php echo $total_messages; ?></div>
            <div class="text-[9px] text-slate-400 font-bold uppercase tracking-widest mt-1">Inquiries</div>
        </div>
    </div>

    <!-- Total Internships -->
    <div class="workspace-card bg-white border border-slate-200/50 p-5 rounded-2xl flex items-center gap-4 shadow-sm">
        <div class="w-12 h-12 rounded-xl bg-violet-100 text-violet-600 flex items-center justify-center text-xl shrink-0">
            <span class="iconify" data-icon="solar:square-academic-cap-bold"></span>
        </div>
        <div>
            <div class="text-lg font-extrabold text-slate-900 tracking-tight"><?php echo $total_internships; ?></div>
            <div class="text-[9px] text-slate-400 font-bold uppercase tracking-widest mt-1">Interns</div>
        </div>
    </div>

    <!-- Total Cart requests -->
    <div class="workspace-card bg-white border border-slate-200/50 p-5 rounded-2xl flex items-center gap-4 shadow-sm">
        <div class="w-12 h-12 rounded-xl bg-pink-100 text-pink-500 flex items-center justify-center text-xl shrink-0">
            <span class="iconify" data-icon="solar:bag-bold"></span>
        </div>
        <div>
            <div class="text-lg font-extrabold text-slate-900 tracking-tight"><?php echo $total_carts; ?></div>
            <div class="text-[9px] text-slate-400 font-bold uppercase tracking-widest mt-1">Carts</div>
        </div>
    </div>
</section>

<!-- Visual Charts Section -->
<section class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-10">
    
    <!-- LINE GRAPH: Total Sales Performance (takes 2 columns) -->
    <div class="workspace-card bg-white border border-slate-200/50 p-6 rounded-2xl shadow-sm space-y-4 lg:col-span-2">
        <div class="flex flex-wrap justify-between items-center gap-4 pb-2 border-b border-slate-50">
            <div>
                <h3 class="font-heading font-extrabold text-sm text-slate-900">Sales Performance Trend</h3>
                <span class="text-[10px] text-slate-400">Total in period: Rs. <?php echo number_format($total_sales_period); ?></span>
            </div>
            
            <!-- Filters form -->
            <form method="GET" action="" class="flex items-center gap-2">
                <select name="sales_filter" onchange="this.form.submit()" class="text-[10px] font-bold uppercase tracking-wider bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1.5 outline-none text-slate-600 focus:border-indigo-500">
                    <option value="7days" <?php echo $sales_filter === '7days' ? 'selected' : ''; ?>>Last 7 Days</option>
                    <option value="30days" <?php echo $sales_filter === '30days' ? 'selected' : ''; ?>>Last 30 Days</option>
                    <option value="this_month" <?php echo $sales_filter === 'this_month' ? 'selected' : ''; ?>>This Month</option>
                    <option value="this_year" <?php echo $sales_filter === 'this_year' ? 'selected' : ''; ?>>This Year</option>
                </select>
            </form>
        </div>
        <div class="relative h-[250px] w-full">
            <canvas id="totalSalesChart"></canvas>
        </div>
    </div>

    <!-- Chart: Category distribution (Donut) (takes 1 column) -->
    <div class="workspace-card bg-white border border-slate-200/50 p-6 rounded-2xl shadow-sm space-y-4 lg:col-span-1">
        <h3 class="font-heading font-bold text-sm text-slate-900 border-b border-slate-50 pb-2">Services Distribution</h3>
        <div class="relative h-[240px] flex items-center justify-center">
            <?php if (count($cat_counts) > 0): ?>
                <canvas id="categoryDistributionChart" class="max-h-[220px]"></canvas>
            <?php else: ?>
                <p class="text-slate-400 text-xs font-light">No catalog data available to map.</p>
            <?php endif; ?>
        </div>
    </div>

</section>

<!-- Secondary Section: Inquiries -->
<section class="grid grid-cols-1 gap-8 mb-10">
    <!-- Recent Inquiries Table -->
    <div class="workspace-card bg-white border border-slate-200/50 p-6 rounded-2xl shadow-sm space-y-4">
        <h3 class="font-heading font-bold text-sm text-slate-900 pb-2 border-b border-slate-50">Recent Customer Messages</h3>
        <div class="overflow-x-auto">
            <table class="workspace-table w-full text-left text-xs border-collapse">
                <thead>
                    <tr class="border-b border-slate-100 pb-3 font-bold uppercase text-slate-400">
                        <th class="pb-2.5">Name</th>
                        <th class="pb-2.5">Subject</th>
                        <th class="pb-2.5">Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($recent_messages) > 0): ?>
                        <?php foreach ($recent_messages as $msg): ?>
                            <tr class="border-b border-slate-50 hover:bg-slate-50/20 last:border-none transition-colors">
                                <td class="py-3 font-bold text-slate-850"><?php echo h($msg['name']); ?></td>
                                <td class="py-3 text-slate-550"><?php echo h($msg['subject']); ?></td>
                                <td class="py-3 text-slate-400 font-mono"><?php echo date('M d, Y', strtotime($msg['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3" class="text-center py-6 text-slate-400">No contact messages received yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

</main>

<!-- Chart Setup Scripts -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    document.addEventListener("DOMContentLoaded", () => {
        if (typeof Chart === 'undefined') return;
        // 1. Doughnut Chart: Category Distribution
        <?php if (count($cat_counts) > 0): ?>
        const catCtx = document.getElementById('categoryDistributionChart').getContext('2d');
        new Chart(catCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode($cat_labels); ?>,
                datasets: [{
                    data: <?php echo json_encode($cat_counts); ?>,
                    backgroundColor: [
                        '#0066ff', // Indigo
                        '#60a5fa', // Violet
                        '#F59E0B', // Amber
                        '#10B981', // Emerald
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#94A3B8',
                            boxWidth: 12,
                            font: { size: 10 }
                        }
                    }
                }
            }
        });
        <?php endif; ?>

        // 2. Line Chart: Sales Performance Trend
        const salesCtx = document.getElementById('totalSalesChart').getContext('2d');
        
        // Dynamic grid/text color based on theme
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        const labelColor = isDark ? '#94A3B8' : '#64748B';
        const gridColor = isDark ? '#334155' : '#E2E8F0';

        new Chart(salesCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($sales_labels); ?>,
                datasets: [{
                    label: 'Sales (PKR)',
                    data: <?php echo json_encode($sales_data); ?>,
                    borderColor: '#0066ff', // Emerald green
                    backgroundColor: 'rgba(0, 102, 255, 0.07)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.3,
                    pointBackgroundColor: '#0066ff',
                    pointHoverRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        mode: 'index',
                        intersect: false,
                        callbacks: {
                            label: function(context) {
                                return 'Rs. ' + context.raw.toLocaleString();
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            color: labelColor,
                            font: { size: 9 }
                        }
                    },
                    y: {
                        grid: {
                            color: gridColor
                        },
                        ticks: {
                            color: labelColor,
                            font: { size: 9 },
                            callback: function(value) {
                                return 'Rs. ' + value.toLocaleString();
                            }
                        }
                    }
                }
            }
        });
    });
</script>

<?php
include '../assets/php/admin_footer.php';
?>
