<?php
/**
 * Dameosai - Admin Tech Stack Manager
 */
require_once dirname(__DIR__) . '/assets/php/admin_pagination.php';
$page_title = "Manage Tech Stack";
require_once dirname(__DIR__) . '/db/config.php';
require_admin();

$error_message = $_SESSION['flash_admin_technologies_error'] ?? '';
$success_message = $_SESSION['flash_admin_technologies_success'] ?? '';
unset($_SESSION['flash_admin_technologies_error'], $_SESSION['flash_admin_technologies_success']);

// Handle actions (CRUD)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    }
    // Delete action
    elseif (isset($_POST['delete_tech_id'])) {
        $tech_id = (int)$_POST['delete_tech_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM technologies WHERE id = ?");
            $stmt->execute([$tech_id]);
            $success_message = "Technology removed successfully.";
            log_activity('system', 'Deleted Tech Stack Item', "ID: $tech_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete technology from database.";
        }
    }
    // Add/Update action
    elseif (isset($_POST['save_tech'])) {
        $tech_id = (int)($_POST['tech_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $icon = trim($_POST['icon'] ?? '');
        $sort_order = (int)($_POST['sort_order'] ?? 0);
        $status = isset($_POST['status']) ? 1 : 0;

        if (empty($name) || empty($icon)) {
            $error_message = "Name and Iconify class are required.";
        } else {
            try {
                if ($tech_id > 0) {
                    // Update
                    $stmt = $pdo->prepare("UPDATE technologies SET name = ?, icon = ?, sort_order = ?, status = ? WHERE id = ?");
                    $stmt->execute([$name, $icon, $sort_order, $status, $tech_id]);
                    $success_message = "Technology updated successfully.";
                    log_activity('system', 'Updated Tech Stack Item', "ID: $tech_id\nName: $name\nIcon: $icon");
                } else {
                    // Insert
                    $stmt = $pdo->prepare("INSERT INTO technologies (name, icon, sort_order, status) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$name, $icon, $sort_order, $status]);
                    $success_message = "New technology added successfully.";
                    log_activity('system', 'Created Tech Stack Item', "Name: $name\nIcon: $icon");
                }
            } catch (PDOException $e) {
                $error_message = "Failed to save technology item details.";
            }
        }
    }
    admin_prg_redirect('flash_admin_technologies', $success_message, $error_message);
}
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

// Fetch all technologies
try {
    $stmt = $pdo->query("SELECT * FROM technologies ORDER BY sort_order ASC, name ASC");
    $tech_items = $stmt->fetchAll();
} catch (PDOException $e) {
    $tech_items = [];
}
$technologies_pagination = admin_paginate_items($tech_items, 'technologies_page');
$tech_items = $technologies_pagination['items'];
?>

<main class="admin-workspace space-y-6">
    <div class="mx-auto space-y-6">
        
        <!-- Header -->
        <div class="workspace-heading settings-heading flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div>
                <span class="mb-2 inline-flex rounded-full border border-[#0066ff]/20 bg-[#0066ff]/5 px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-[#0066ff]">Site content</span>
                <h1 class="text-2xl font-bold tracking-tight text-[#0a0a0a]">Technologies</h1>
                <p class="text-xs text-slate-500 mt-1">Manage the technologies listed in the main landing page scrolling marquee.</p>
            </div>
            <button onclick="openAddModal()" class="flex items-center gap-2 bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all active-scale">
                <span class="iconify text-lg" data-icon="solar:add-circle-bold"></span> Add Technology
            </button>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="bg-red-50 border border-red-100 text-red-600 p-4 rounded-xl text-sm flex items-start gap-3">
                <span class="iconify text-xl shrink-0 mt-0.5" data-icon="solar:danger-bold"></span>
                <span><?php echo h($error_message); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_message)): ?>
            <div class="bg-emerald-50 border border-emerald-100 text-emerald-600 p-4 rounded-xl text-sm flex items-start gap-3">
                <span class="iconify text-xl shrink-0 mt-0.5" data-icon="solar:check-circle-bold"></span>
                <span><?php echo h($success_message); ?></span>
            </div>
        <?php endif; ?>

        <!-- Table Card -->
        <div class="workspace-card bg-white border border-slate-200/60 rounded-2xl shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="workspace-table w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="bg-slate-50 text-slate-500 border-b border-slate-100">
                            <th class="py-4 px-6 font-semibold">Icon</th>
                            <th class="py-4 px-6 font-semibold">Tech Name</th>
                            <th class="py-4 px-6 font-semibold">Iconify Class</th>
                            <th class="py-4 px-6 font-semibold text-center">Sort Order</th>
                            <th class="py-4 px-6 font-semibold text-center">Status</th>
                            <th class="py-4 px-6 font-semibold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (count($tech_items) > 0): ?>
                            <?php foreach ($tech_items as $item): ?>
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="py-4 px-6">
                                        <div class="w-10 h-10 bg-slate-100 rounded-lg flex items-center justify-center text-2xl">
                                            <span class="iconify" data-icon="<?php echo h($item['icon']); ?>"></span>
                                        </div>
                                    </td>
                                    <td class="py-4 px-6 font-semibold text-slate-900"><?php echo h($item['name']); ?></td>
                                    <td class="py-4 px-6 font-mono text-xs text-slate-500"><?php echo h($item['icon']); ?></td>
                                    <td class="py-4 px-6 text-center font-medium"><?php echo h($item['sort_order']); ?></td>
                                    <td class="py-4 px-6 text-center">
                                        <?php if ($item['status'] == 1): ?>
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-250">
                                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Active
                                            </span>
                                        <?php else: ?>
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-50 text-slate-600 border border-slate-200">
                                                <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span> Inactive
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-4 px-6 text-right">
                                        <div class="flex items-center justify-end gap-3">
                                            <!-- Edit button -->
                                            <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($item)); ?>)" class="text-indigo-600 hover:text-indigo-900 font-semibold text-xs flex items-center gap-1">
                                                <span class="iconify text-lg" data-icon="solar:pen-bold"></span> Edit
                                            </button>
                                            
                                            <!-- Delete Form -->
                                            <form action="" method="POST" onsubmit="return adminConfirmForm(event, this, 'Are you sure you want to delete this technology?', 'Delete Technology');" class="inline">
                                                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                                                <input type="hidden" name="delete_tech_id" value="<?php echo $item['id']; ?>">
                                                <button type="submit" class="text-rose-600 hover:text-rose-900 font-semibold text-xs flex items-center gap-1">
                                                    <span class="iconify text-lg" data-icon="solar:trash-bin-trash-bold"></span> Delete
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="py-12 px-6 text-center text-slate-400">No technology records found in the database.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php admin_render_pagination($technologies_pagination); ?>
    </div>
</main>

<!-- Add / Edit Modal -->
<div id="tech-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="workspace-card bg-white border border-slate-200 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden">
        
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="modal-title" class="font-bold text-slate-900">Add Technology</h3>
            <button onclick="closeModal()" type="button" class="text-slate-400 hover:text-slate-600">
                <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
            </button>
        </div>
        
        <form action="" method="POST" class="p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="tech_id" id="form-tech-id" value="0">
            
            <div class="space-y-1.5">
                <label for="form-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Technology Name</label>
                <input type="text" name="name" id="form-name" required placeholder="e.g. Node.js"
                    class="w-full bg-[#fafafc] border border-[#e0e0e0] rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] transition-colors">
            </div>

            <div class="space-y-1.5">
                <label for="form-icon" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Iconify Class Name</label>
                <input type="text" name="icon" id="form-icon" required placeholder="e.g. logos:nodejs-icon"
                    class="w-full bg-[#fafafc] border border-[#e0e0e0] rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] transition-colors">
                <p class="text-[10px] text-slate-400 mt-1">Use public sets from Iconify (e.g., logos:php, logos:laravel, vscode-icons:file-type-js-official).</p>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label for="form-sort-order" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Sort Order</label>
                    <input type="number" name="sort_order" id="form-sort-order" value="0" required
                        class="w-full bg-[#fafafc] border border-[#e0e0e0] rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] transition-colors">
                </div>
                
                <div class="flex flex-col justify-end pb-3">
                    <label class="relative inline-flex items-center cursor-pointer select-none">
                        <input type="checkbox" name="status" id="form-status" value="1" checked class="sr-only peer">
                        <div class="workspace-card w-10 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-500"></div>
                        <span class="ml-3 text-xs font-semibold text-slate-500 uppercase tracking-widest">Active</span>
                    </label>
                </div>
            </div>
            
            <div class="pt-4 flex items-center justify-end gap-3">
                <button type="button" onclick="closeModal()" class="px-4 py-2 rounded-xl text-xs font-semibold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all">Cancel</button>
                <button type="submit" name="save_tech" class="bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2 rounded-xl text-xs font-semibold shadow-sm transition-all">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
const modal = document.getElementById('tech-modal');
const modalTitle = document.getElementById('modal-title');
const formTechId = document.getElementById('form-tech-id');
const formName = document.getElementById('form-name');
const formIcon = document.getElementById('form-icon');
const formSortOrder = document.getElementById('form-sort-order');
const formStatus = document.getElementById('form-status');

function openAddModal() {
    modalTitle.textContent = "Add Technology";
    formTechId.value = "0";
    formName.value = "";
    formIcon.value = "";
    formSortOrder.value = "0";
    formStatus.checked = true;
    modal.classList.remove('hidden');
}

function openEditModal(tech) {
    modalTitle.textContent = "Edit Technology";
    formTechId.value = tech.id;
    formName.value = tech.name;
    formIcon.value = tech.icon;
    formSortOrder.value = tech.sort_order;
    formStatus.checked = (tech.status == 1);
    modal.classList.remove('hidden');
}

function closeModal() {
    modal.classList.add('hidden');
}

// Close on outside click
modal.addEventListener('click', (e) => {
    if (e.target === modal) {
        closeModal();
    }
});
</script>

<?php include '../assets/php/admin_footer.php'; ?>
