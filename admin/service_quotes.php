<?php
/**
 * Dameosai - Admin Service Quotes & Custom IT Services Manager
 */
require_once dirname(__DIR__) . '/db/config.php';
require_admin();

$error_message = '';
$success_message = '';

$tab = $_GET['tab'] ?? 'quotes';

// Handle actions (Delete Quote, Delete Service, Save Service)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    }
    // Action 1: Delete Quote Request
    elseif (isset($_POST['delete_quote_id'])) {
        $quote_id = (int)$_POST['delete_quote_id'];
        try {
            $stmt = $pdo->prepare("SELECT name, email, service FROM quote_requests WHERE id = ?");
            $stmt->execute([$quote_id]);
            $quote = $stmt->fetch();
            $quote_details = $quote ? "From: {$quote['name']} ({$quote['email']})\nService: {$quote['service']}" : "Unknown Quote Request";

            $stmt = $pdo->prepare("DELETE FROM quote_requests WHERE id = ?");
            $stmt->execute([$quote_id]);
            $success_message = "Quote request deleted successfully.";
            log_activity('system', 'Deleted Service Quote Request', "Quote ID: $quote_id\n$quote_details");
        } catch (PDOException $e) {
            $error_message = "Failed to delete quote request record.";
        }
    }
    // Action 2: Delete Custom Service
    elseif (isset($_POST['delete_service_id'])) {
        $service_id = (int)$_POST['delete_service_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM custom_services WHERE id = ?");
            $stmt->execute([$service_id]);
            $success_message = "Custom service plan deleted successfully.";
            log_activity('system', 'Deleted Custom IT Service', "ID: $service_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete custom service plan. Check database keys.";
        }
    }
    // Action 3: Save / Update Custom Service
    elseif (isset($_POST['save_service'])) {
        $service_id = (int)($_POST['service_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $icon = trim($_POST['icon'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $features = trim($_POST['features'] ?? '');
        $starting_price = (float)($_POST['starting_price'] ?? 0.00);
        $status = isset($_POST['status']) ? 1 : 0;

        if (empty($title) || empty($icon) || empty($description) || empty($features) || $starting_price <= 0) {
            $error_message = "All service details are required and price must be positive.";
        } else {
            try {
                if ($service_id > 0) {
                    // Update
                    $stmt = $pdo->prepare("UPDATE custom_services SET title = ?, icon = ?, description = ?, features = ?, starting_price = ?, status = ? WHERE id = ?");
                    $stmt->execute([$title, $icon, $description, $features, $starting_price, $status, $service_id]);
                    $success_message = "Custom IT service updated successfully.";
                    log_activity('system', 'Updated Custom IT Service', "ID: $service_id\nTitle: $title");
                } else {
                    // Insert
                    $stmt = $pdo->prepare("INSERT INTO custom_services (title, icon, description, features, starting_price, status) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$title, $icon, $description, $features, $starting_price, $status]);
                    $success_message = "New custom IT service added successfully.";
                    log_activity('system', 'Created Custom IT Service', "Title: $title");
                }
                
                header("Location: service_quotes?tab=services&success=" . urlencode($success_message));
                exit;
            } catch (PDOException $e) {
                $error_message = "Database operation failed: " . $e->getMessage();
            }
        }
    }
}

// Read URL Success parameters if redirected
if (isset($_GET['success'])) {
    $success_message = $_GET['success'];
}

// Fetch lists based on active tab
try {
    $quotes = $pdo->query("SELECT * FROM quote_requests ORDER BY id DESC")->fetchAll();
    $custom_services = $pdo->query("SELECT * FROM custom_services ORDER BY id ASC")->fetchAll();
} catch (PDOException $e) {
    $quotes = [];
    $custom_services = [];
}

$page_title = "Service Quotes & Settings";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';
?>

<main class="flex-grow p-4 ml-0 transition-all duration-300 min-h-screen text-slate-800 dark:text-slate-200">
    <div class="max-w-7xl mx-auto space-y-6">
        
        <!-- Header -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">IT Services & Quotes</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Review custom software proposal quote requests or manage front-end IT service details.</p>
            </div>
            <?php if ($tab === 'services'): ?>
                <button onclick="openServiceModal()" class="flex items-center gap-2 bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all active-scale">
                    <span class="iconify text-lg" data-icon="solar:add-circle-bold"></span> Add Service Plan
                </button>
            <?php endif; ?>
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

        <!-- Tabs Headers -->
        <div class="flex border-b border-slate-200 dark:border-slate-800">
            <a href="?tab=quotes" class="px-5 py-3 border-b-2 font-semibold text-xs uppercase tracking-wider transition-colors <?php echo $tab === 'quotes' ? 'border-[#0066cc] text-[#0066cc] dark:border-[#2997ff] dark:text-[#2997ff]' : 'border-transparent text-slate-400 hover:text-slate-650 dark:hover:text-slate-200'; ?>">
                Quote Requests inbox
            </a>
            <a href="?tab=services" class="px-5 py-3 border-b-2 font-semibold text-xs uppercase tracking-wider transition-colors <?php echo $tab === 'services' ? 'border-[#0066cc] text-[#0066cc] dark:border-[#2997ff] dark:text-[#2997ff]' : 'border-transparent text-slate-400 hover:text-slate-650 dark:hover:text-slate-200'; ?>">
                Manage Service Plans
            </a>
        </div>

        <?php if ($tab === 'quotes'): ?>
            <!-- Quotes list view -->
            <div class="bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50 overflow-hidden shadow-sm">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm border-collapse">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-450 text-xs">
                                <th class="p-5">Sender</th>
                                <th class="p-5">Requested Service</th>
                                <th class="p-5">Project Details</th>
                                <th class="p-5">Submitted Date</th>
                                <th class="p-5 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($quotes) > 0): ?>
                                <?php foreach ($quotes as $quote): ?>
                                    <tr class="border-b border-slate-100 dark:border-slate-800/30 hover:bg-slate-50/20 last:border-none transition-colors">
                                        <td class="p-5">
                                            <div class="font-bold text-slate-900 dark:text-white"><?php echo h($quote['name']); ?></div>
                                            <div class="text-slate-400 mt-0.5"><?php echo h($quote['email']); ?></div>
                                        </td>
                                        <td class="p-5">
                                            <span class="inline-block px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-400 font-semibold text-[10px]">
                                                <?php echo h($quote['service']); ?>
                                            </span>
                                        </td>
                                        <td class="p-5 text-slate-550 dark:text-slate-400 font-light leading-relaxed max-w-sm">
                                            <p class="truncate max-w-xs cursor-pointer hover:text-slate-900 dark:hover:text-white" onclick="alert('Sender: <?php echo addslashes(h($quote['name'])); ?>\nService: <?php echo addslashes(h($quote['service'])); ?>\n\nRequirements:\n<?php echo addslashes(h($quote['details'])); ?>')">
                                                <?php echo h($quote['details']); ?>
                                            </p>
                                            <button class="text-indigo-600 hover:text-indigo-805 dark:text-indigo-400 dark:hover:text-indigo-300 font-semibold mt-1 block cursor-pointer" onclick="alert('Sender: <?php echo addslashes(h($quote['name'])); ?>\nService: <?php echo addslashes(h($quote['service'])); ?>\n\nRequirements:\n<?php echo addslashes(h($quote['details'])); ?>')">
                                                View Full Details
                                            </button>
                                        </td>
                                        <td class="p-5 text-slate-450 dark:text-slate-400 font-mono"><?php echo date('Y-m-d H:i', strtotime($quote['created_at'])); ?></td>
                                        <td class="p-5 text-right">
                                             <div class="flex items-center justify-end gap-2.5">
                                                 <!-- Reply via Email Outbox link -->
                                                 <button type="button" onclick="openMailModal('<?php echo h(addslashes($quote['email'])); ?>', '<?php echo h(addslashes('Dameosai Services - Quote Request: ' . $quote['service'])); ?>', 'info@dameosai.com')" class="text-slate-400 hover:text-indigo-650 dark:hover:text-violet-400 transition-colors p-1 cursor-pointer" title="Reply via Email">
                                                     <span class="iconify text-lg" data-icon="solar:letter-bold"></span>
                                                 </button>
                                                 <!-- Delete button (Custom Modal Trigger) -->
                                                 <button type="button" onclick="openDeleteModal('<?php echo $quote['id']; ?>', '<?php echo h(addslashes($quote['name'])); ?>')" class="text-rose-600 hover:text-rose-900 p-1 cursor-pointer" title="Delete Quote Request">
                                                     <span class="iconify text-lg" data-icon="solar:trash-bin-trash-bold"></span>
                                                 </button>
                                             </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center py-10 text-slate-400">No custom service quote requests submitted yet.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <!-- Custom Services plans management view -->
            <div class="bg-white dark:bg-[#151D30] border border-slate-200/60 dark:border-slate-800/80 rounded-2xl shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-sm">
                        <thead>
                            <tr class="bg-slate-50 dark:bg-slate-900/60 text-slate-500 dark:text-slate-400 border-b border-slate-100 dark:border-slate-800 text-xs">
                                <th class="py-4 px-6 font-semibold">Icon</th>
                                <th class="py-4 px-6 font-semibold">Service Plan Title</th>
                                <th class="py-4 px-6 font-semibold">Starting Price</th>
                                <th class="py-4 px-6 font-semibold">Features Bullet Points</th>
                                <th class="py-4 px-6 font-semibold text-center">Status</th>
                                <th class="py-4 px-6 font-semibold text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <?php if (count($custom_services) > 0): ?>
                                <?php foreach ($custom_services as $service): ?>
                                    <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-900/20 transition-colors">
                                        <td class="py-4 px-6">
                                            <div class="w-10 h-10 bg-slate-100 dark:bg-slate-800 rounded-lg flex items-center justify-center text-2xl">
                                                <span class="iconify text-[#0066cc] dark:text-[#2997ff]" data-icon="<?php echo h($service['icon']); ?>"></span>
                                            </div>
                                        </td>
                                        <td class="py-4 px-6">
                                            <div class="font-bold text-slate-900 dark:text-white"><?php echo h($service['title']); ?></div>
                                            <div class="text-[11px] text-slate-400 mt-1 max-w-xs truncate"><?php echo h($service['description']); ?></div>
                                        </td>
                                        <td class="py-4 px-6 font-semibold text-slate-900 dark:text-white">Rs. <?php echo number_format($service['starting_price']); ?></td>
                                        <td class="py-4 px-6 text-xs text-slate-550 dark:text-slate-400">
                                            <ul class="list-disc pl-4 space-y-0.5">
                                                <?php foreach (explode("\n", $service['features']) as $feat): ?>
                                                    <?php if (!empty(trim($feat))): ?>
                                                        <li><?php echo h($feat); ?></li>
                                                    <?php endif; ?>
                                                <?php endforeach; ?>
                                            </ul>
                                        </td>
                                        <td class="py-4 px-6 text-center">
                                            <?php if ($service['status'] == 1): ?>
                                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/20 dark:text-emerald-400 border border-emerald-250 dark:border-emerald-900/50">
                                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Active
                                                </span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-50 text-slate-600 dark:bg-slate-800/40 dark:text-slate-455 border border-slate-200 dark:border-slate-800">
                                                    <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span> Inactive
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-4 px-6 text-right">
                                            <div class="flex items-center justify-end gap-3">
                                                <!-- Edit button -->
                                                <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($service)); ?>)" class="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300 font-semibold text-xs flex items-center gap-1">
                                                    <span class="iconify text-lg" data-icon="solar:pen-bold"></span>
                                                </button>
                                                
                                                <!-- Delete Form -->
                                                <form action="" method="POST" onsubmit="return confirm('Are you sure you want to delete this custom service plan?');" class="inline">
                                                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                                    <input type="hidden" name="delete_service_id" value="<?php echo $service['id']; ?>">
                                                    <button type="submit" class="text-rose-600 hover:text-rose-900 dark:text-rose-455 dark:hover:text-rose-350 font-semibold text-xs flex items-center gap-1">
                                                        <span class="iconify text-lg" data-icon="solar:trash-bin-trash-bold"></span>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="py-12 px-6 text-center text-slate-400">No custom IT services found in the database.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</main>

<!-- Delete Quote Request Confirmation Modal -->
<div id="delete-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center">
        <!-- Close icon button -->
        <button type="button" onclick="closeDeleteModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50 animate-pulse">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Quote Request?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete the custom service quote request from <strong id="delete-sender-name" class="font-semibold text-slate-900 dark:text-white"></strong>? This action cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" id="delete-quote-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_quote_id" id="delete-quote-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeDeleteModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-650 dark:text-slate-400 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-2.5 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors border border-red-200/50">Yes, Delete</button>
        </form>
    </div>
</div>

<!-- Add / Edit Service Modal -->
<div id="service-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden flex flex-col max-h-[90vh]">
        
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between shrink-0">
            <h3 id="modal-title" class="font-bold text-slate-900 dark:text-white">Add Custom Service</h3>
            <button onclick="closeServiceModal()" type="button" class="text-slate-400 hover:text-slate-650 dark:hover:text-slate-200">
                <span class="iconify text-xl" data-icon="material-symbols:close"></span>
            </button>
        </div>
        
        <form action="" method="POST" class="p-6 space-y-4 overflow-y-auto flex-1 pr-2">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="service_id" id="form-service-id" value="0">
            
            <div class="space-y-1.5">
                <label for="form-title" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Service Title</label>
                <input type="text" name="title" id="form-title" required placeholder="e.g. Mobile Application Dev"
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
            </div>

            <div class="space-y-1.5">
                <label for="form-icon" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Iconify Class Name</label>
                <input type="text" name="icon" id="form-icon" required placeholder="e.g. solar:iphone-bold"
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
                <p class="text-[10px] text-slate-400 mt-1">Use public sets from Iconify (e.g., solar:globus-bold, solar:cloud-bold).</p>
            </div>

            <div class="space-y-1.5">
                <label for="form-description" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Short Description</label>
                <textarea name="description" id="form-description" rows="2" required placeholder="Service layout description..."
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white leading-relaxed"></textarea>
            </div>

            <div class="space-y-1.5">
                <label for="form-features" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Features (one per line)</label>
                <textarea name="features" id="form-features" rows="3" required placeholder="Feature item 1&#10;Feature item 2&#10;Feature item 3"
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white leading-relaxed"></textarea>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label for="form-price" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Starting Price (Rs.)</label>
                    <input type="number" step="0.01" name="starting_price" id="form-price" required placeholder="e.g. 95000"
                        class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white font-mono">
                </div>
                
                <div class="flex flex-col justify-end pb-3">
                    <label class="relative inline-flex items-center cursor-pointer select-none">
                        <input type="checkbox" name="status" id="form-status" value="1" checked class="sr-only peer">
                        <div class="w-10 h-6 bg-slate-200 dark:bg-slate-800 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-500"></div>
                        <span class="ml-3 text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-widest font-display">Active</span>
                    </label>
                </div>
            </div>
            
            <div class="pt-4 flex items-center justify-end gap-3">
                <button type="button" onclick="closeServiceModal()" class="px-4 py-2 rounded-xl text-xs font-semibold border border-slate-200 dark:border-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-900/40 transition-all">Cancel</button>
                <button type="submit" name="save_service" class="bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2 rounded-xl text-xs font-semibold shadow-sm transition-all">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Email Modal Overlay (Already in head/JS variables but standard trigger logic matches pages) -->


<script>
// Quotes modal confirmation
function openDeleteModal(id, senderName) {
    const modal = document.getElementById('delete-confirm-modal');
    const nameEl = document.getElementById('delete-sender-name');
    const inputEl = document.getElementById('delete-quote-id-input');
    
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

// Services CRUD modal
const serviceModal = document.getElementById('service-modal');
const formServiceId = document.getElementById('form-service-id');
const formTitle = document.getElementById('form-title');
const formIcon = document.getElementById('form-icon');
const formDescription = document.getElementById('form-description');
const formFeatures = document.getElementById('form-features');
const formPrice = document.getElementById('form-price');
const formStatus = document.getElementById('form-status');
const modalTitle = document.getElementById('modal-title');

function openServiceModal() {
    modalTitle.textContent = "Add Custom Service";
    formServiceId.value = "0";
    formTitle.value = "";
    formIcon.value = "";
    formDescription.value = "";
    formFeatures.value = "";
    formPrice.value = "";
    formStatus.checked = true;
    serviceModal.classList.remove('hidden');
    serviceModal.classList.add('flex');
}

function openEditModal(service) {
    modalTitle.textContent = "Edit Custom Service";
    formServiceId.value = service.id;
    formTitle.value = service.title;
    formIcon.value = service.icon;
    formDescription.value = service.description;
    formFeatures.value = service.features;
    formPrice.value = service.starting_price;
    formStatus.checked = (service.status == 1);
    serviceModal.classList.remove('hidden');
    serviceModal.classList.add('flex');
}

function closeServiceModal() {
    serviceModal.classList.remove('flex');
    serviceModal.classList.add('hidden');
}

// Outside click closing handlers
document.getElementById('delete-confirm-modal').addEventListener('click', function(e) {
    if (e.target === this) { closeDeleteModal(); }
});
serviceModal.addEventListener('click', function(e) {
    if (e.target === this) { closeServiceModal(); }
});
</script>

<?php include '../assets/php/admin_footer.php'; ?>
