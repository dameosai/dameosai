<?php
/**
 * Dameosai - Blog Dashboard Diagnostic Tool
 */
header('Content-Type: text/html; charset=utf-8');
require_once '../db/config.php';

// Force admin check
if (!isset($current_user) || $current_user['role'] !== 'admin') {
    die("Access Denied: Admin privileges required.");
}

echo "<html><head><title>Dameosai - Blog Diagnostic Tool</title>";
echo "<script src='https://cdn.tailwindcss.com'></script></head>";
echo "<body class='bg-slate-50 p-6 font-sans text-sm text-slate-800'>";
echo "<div class='max-w-4xl mx-auto bg-white p-8 border border-slate-200 rounded-3xl shadow-md space-y-6'>";
echo "<h1 class='text-2xl font-bold text-slate-900 border-b pb-4'>Blog Admin Diagnostic Report</h1>";

// 1. PHP Server Configuration
echo "<div><h2 class='font-bold text-indigo-650 text-base mb-2'>1. PHP Configuration Check</h2><ul class='space-y-1 bg-slate-50 p-4 rounded-xl font-mono text-xs border border-slate-100'>";
echo "<li>PHP Version: " . PHP_VERSION . "</li>";
echo "<li>Memory Limit: " . ini_get('memory_limit') . "</li>";
echo "<li>Max Execution Time: " . ini_get('max_execution_time') . " seconds</li>";
echo "<li>Fileinfo Extension Enabled: " . (extension_loaded('fileinfo') ? "✅ YES" : "❌ NO (mime_content_type will fail on image uploads)") . "</li>";
echo "</ul></div>";

// 2. Database Connectivity & Table Checks
echo "<div><h2 class='font-bold text-indigo-650 text-base mb-2'>2. Database & Table Inspection</h2>";
echo "<div class='overflow-x-auto border border-slate-200 rounded-xl'><table class='w-full text-left text-xs border-collapse'>";
echo "<thead><tr class='bg-slate-55 border-b border-slate-200 font-bold'>
<th class='p-3'>Table Name</th>
<th class='p-3'>Status</th>
<th class='p-3'>Row Count</th>
<th class='p-3'>Index Analysis</th>
</tr></thead><tbody class='divide-y'>";

$tables = ['blog_categories', 'blog_tags', 'blog_posts', 'blog_post_tags'];
foreach ($tables as $t) {
    echo "<tr>";
    echo "<td class='p-3 font-semibold'>$t</td>";
    try {
        $count = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
        echo "<td class='p-3 text-emerald-600 font-bold'>✅ Table Exists</td>";
        echo "<td class='p-3'>$count rows</td>";
        
        // Check indexes
        $indexes = $pdo->query("SHOW INDEX FROM `$t`")->fetchAll();
        $index_names = array_unique(array_column($indexes, 'Key_name'));
        echo "<td class='p-3 font-mono text-[10px]'>" . implode(', ', $index_names) . "</td>";
    } catch (PDOException $e) {
        echo "<td class='p-3 text-red-600 font-bold'>❌ Table Missing / Query Failed</td>";
        echo "<td class='p-3 text-slate-400'>N/A</td>";
        echo "<td class='p-3 text-red-500 font-mono text-[10px]'>" . htmlspecialchars($e->getMessage()) . "</td>";
    }
    echo "</tr>";
}
echo "</tbody></table></div></div>";

// 3. Query Performance Profiling
echo "<div><h2 class='font-bold text-indigo-650 text-base mb-2'>3. SQL Query Performance Profiling</h2><ul class='space-y-2'>";

$queries = [
    "Load Posts List" => "SELECT p.*, c.name as category_name FROM blog_posts p LEFT JOIN blog_categories c ON p.category_id = c.id ORDER BY p.created_at DESC",
    "Load Post-Tag Mappings" => "SELECT pt.post_id, t.name FROM blog_post_tags pt JOIN blog_tags t ON pt.tag_id = t.id",
    "Load Tag IDs" => "SELECT post_id, tag_id FROM blog_post_tags",
    "Load Categories" => "SELECT * FROM blog_categories ORDER BY name ASC",
    "Load Tags" => "SELECT * FROM blog_tags ORDER BY name ASC"
];

foreach ($queries as $label => $sql) {
    $start = microtime(true);
    try {
        $stmt = $pdo->query($sql);
        $rows = count($stmt->fetchAll());
        $end = microtime(true);
        $time_ms = round(($end - $start) * 1000, 2);
        
        echo "<li class='bg-slate-50 p-4 rounded-xl border border-slate-100 flex justify-between items-center'>";
        echo "<div><strong class='block text-slate-800 text-xs'>$label</strong><code class='text-[10px] text-slate-500 font-mono block mt-1'>$sql</code></div>";
        echo "<div class='text-right shrink-0'>";
        echo "<span class='text-xs font-bold text-emerald-650 block'>$time_ms ms</span>";
        echo "<span class='text-[10px] text-slate-450 block'>$rows records fetched</span>";
        echo "</div></li>";
    } catch (PDOException $e) {
        echo "<li class='bg-red-50/50 p-4 rounded-xl border border-red-100/50 flex justify-between items-center'>";
        echo "<div><strong class='block text-red-800 text-xs'>$label (FAILED)</strong><code class='text-[10px] text-red-500 font-mono block mt-1'>$sql</code></div>";
        echo "<span class='text-xs font-bold text-red-600 shrink-0 font-mono'>" . htmlspecialchars($e->getCode()) . "</span>";
        echo "</li>";
    }
}
echo "</ul></div>";

// 4. htaccess Redirect Loop Test
echo "<div><h2 class='font-bold text-indigo-650 text-base mb-2'>4. Redirect Loop & Negotiation Diagnostics</h2>";
echo "<ul class='space-y-1 bg-slate-50 p-4 rounded-xl font-mono text-xs border border-slate-100'>";
echo "<li>HTTP_HOST: " . htmlspecialchars($_SERVER['HTTP_HOST'] ?? 'N/A') . "</li>";
echo "<li>REQUEST_URI: " . htmlspecialchars($_SERVER['REQUEST_URI'] ?? 'N/A') . "</li>";
echo "<li>SCRIPT_NAME: " . htmlspecialchars($_SERVER['SCRIPT_NAME'] ?? 'N/A') . "</li>";
echo "</ul>";
echo "<p class='text-xs text-slate-500 mt-2 leading-relaxed'>If your browser shows a <strong>'Too many redirects'</strong> error when loading <code>admin/blog</code>, it is because Apache <code>MultiViews</code> is enabled on the server. MultiViews intercepts the request for <code>admin/blog</code> and handles it as <code>admin/blog.php</code> internally, which conflicts with the <code>.htaccess</code> rule that forces non-php URLs and creates an infinite loop.</p>";
echo "</div>";

echo "<div class='text-center pt-6 border-t'><a href='blog' class='bg-indigo-600 text-white font-semibold px-6 py-2.5 rounded-xl shadow-lg hover:bg-indigo-700 transition-all'>Return to Blog Manager</a></div>";
echo "</div></body></html>";
?>
