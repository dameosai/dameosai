<?php
/**
 * Dameosai - Admin Portal Google Analytics Configuration
 */
require_once dirname(__DIR__) . '/db/config.php';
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

$page_title = "Google Analytics Integration";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';
?>

<div class="space-y-6 max-w-4xl">
    
    <div class="flex justify-between items-center border-b border-slate-150 dark:border-slate-800 pb-4">
        <div>
            <h1 class="font-heading font-extrabold text-2xl text-slate-900 dark:text-white">Google Analytics Integration</h1>
            <p class="text-xs text-slate-550 dark:text-slate-400 mt-1">Configure and manage Google Analytics site tags tracking across your client portals.</p>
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

    <!-- Status Overview Panel -->
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 rounded-2xl shadow-sm space-y-4">
        <h3 class="font-heading font-bold text-base text-slate-900 dark:text-white border-b border-slate-100 dark:border-slate-800/50 pb-2">Tracking Status</h3>
        
        <div class="flex items-center gap-4">
            <?php if (!empty($ga_id)): ?>
                <div class="w-10 h-10 rounded-full bg-emerald-100 dark:bg-emerald-950/20 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-xl shrink-0">
                    <span class="iconify" data-icon="solar:check-circle-bold"></span>
                </div>
                <div>
                    <strong class="text-slate-850 dark:text-white text-sm block">Google Analytics Active</strong>
                    <span class="text-xs text-slate-450 font-mono mt-0.5">Tracking ID: <?php echo h($ga_id); ?></span>
                </div>
            <?php else: ?>
                <div class="w-10 h-10 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center text-xl shrink-0">
                    <span class="iconify" data-icon="solar:danger-bold"></span>
                </div>
                <div>
                    <strong class="text-slate-850 dark:text-white text-sm block">Google Analytics Inactive</strong>
                    <span class="text-xs text-slate-400 mt-0.5">No Measurement ID is currently configured for tracking.</span>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Instructions Panel -->
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 rounded-2xl shadow-sm space-y-4">
        <h3 class="font-heading font-bold text-base text-slate-900 dark:text-white border-b border-slate-100 dark:border-slate-800/50 pb-2">How It Works</h3>
        <div class="text-xs text-slate-600 dark:text-slate-350 space-y-3 leading-relaxed font-light">
            <p>1. Ensure you have created a web data stream inside your <strong>Google Analytics 4 (GA4)</strong> property console.</p>
            <p>2. Retrieve your GA4 Measurement ID (in the format <code>G-XXXXXXXXXX</code>) from your Google Analytics Admin -> Data Streams settings panel.</p>
            <p>3. Click the <strong>"Configure Analytics ID"</strong> button above, paste the ID, and save.</p>
            <p>4. The portal automatically injects the official Google Global Site Tag (<code>gtag.js</code>) scripting blocks into the global site header, mapping page views, clicks, and checkout events.</p>
        </div>
    </div>

</div>

<!-- Configuration Modal -->
<div id="analytics-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="font-bold text-slate-900 dark:text-white">Configure Google Analytics</h3>
            <button onclick="closeAnalyticsModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-xl" data-icon="material-symbols:close"></span>
            </button>
        </div>
        
        <form action="" method="POST" class="p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="save_analytics_id" value="1">
            
            <div class="space-y-1.5">
                <label for="ga-id-input" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Measurement ID *</label>
                <input type="text" name="google_analytics_id" id="ga-id-input" required placeholder="e.g. G-1234567890" value="<?php echo h($ga_id); ?>"
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="pt-4 flex items-center justify-end gap-3 border-t border-slate-100 dark:border-slate-800 mt-6">
                <button type="button" onclick="closeAnalyticsModal()" class="px-4 py-2 rounded-xl text-xs font-semibold border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-900/40 transition-all cursor-pointer">Cancel</button>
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
