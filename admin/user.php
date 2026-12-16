<?php
/**
 * Dameosai - Admin Users Manager
 */
$page_title = "Manage Users";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

$error_message = '';
$success_message = '';

// Handle actions (Delete user / Edit user)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token check failed. Please refresh.";
    } 
    // Action 1: Delete User
    elseif (isset($_POST['delete_user_id'])) {
        $user_id = trim($_POST['delete_user_id'] ?? '');
        
        // Prevent deleting oneself
        if ($user_id === $current_user['id']) {
            $error_message = "Deletion blocked. You cannot delete your own active administrator profile.";
        } else {
            try {
                // Fetch user info for logging
                $stmt = $pdo->prepare("SELECT name, email FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $usr_info = $stmt->fetch();
                $usr_details = $usr_info ? "Name: {$usr_info['name']}\nEmail: {$usr_info['email']}" : "Unknown User";

                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $success_message = "User deleted successfully.";
                log_activity('system', 'Deleted User Profile', "User ID: $user_id\n$usr_details");
            } catch (PDOException $e) {
                $error_message = "Failed to delete user record. Verify foreign constraints.";
            }
        }
    }
    // Action 2: Update User Profile Details
    elseif (isset($_POST['save_user'])) {
        $user_id = trim($_POST['edit_user_id'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $company_name = trim($_POST['company_name'] ?? '');
        $role = $_POST['role'] ?? 'user';
        $password = $_POST['password'] ?? '';

        if (empty($name) || empty($email)) {
            $error_message = "Name and Email are required fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = "Please enter a valid email address.";
        } elseif (!in_array($role, ['admin', 'user'])) {
            $error_message = "Invalid role value selected.";
        } elseif ($user_id === $current_user['id'] && $role !== 'admin') {
            $error_message = "You cannot demote yourself from admin privileges.";
        } else {
            try {
                // Update basic fields
                $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, first_name = ?, last_name = ?, company_name = ?, role = ? WHERE id = ?");
                $stmt->execute([$name, $email, $first_name ?: null, $last_name ?: null, $company_name ?: null, $role, $user_id]);

                // Update password if provided
                if (!empty($password)) {
                    $hashed_pw = password_hash($password, PASSWORD_DEFAULT);
                    $pw_stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $pw_stmt->execute([$hashed_pw, $user_id]);
                }

                $success_message = "User profile details updated successfully.";
                log_activity('system', 'Updated User Profile', "User ID: $user_id\nName: $name\nEmail: $email\nRole: $role");
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $error_message = "The email address is already in use by another account.";
                } else {
                    $error_message = "Failed to update user profile details.";
                }
            }
        }
    }
}

// Fetch all users list
try {
    $stmt = $pdo->query("SELECT * FROM users ORDER BY id ASC");
    $users = $stmt->fetchAll();
} catch (PDOException $e) {
    $users = [];
}
?>

<main class="flex-grow ml-0 transition-all duration-300 min-h-screen text-slate-800 dark:text-slate-200">
    <div class="max-w-7xl mx-auto space-y-6">
        
        <!-- Header -->
        <div class="flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Users Manager</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Manage user account details, credentials, and privilege permissions.</p>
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

        <!-- Users Table list -->
        <div class="bg-white dark:bg-[#151D30] rounded-2xl border border-slate-200/50 dark:border-slate-800/50 overflow-hidden shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900/10 font-bold uppercase tracking-wider text-slate-450 text-xs">
                            <th class="p-5">User ID</th>
                            <th class="p-5">Full Name</th>
                            <th class="p-5">Email Address</th>
                            <th class="p-5">Company / Name Details</th>
                            <th class="p-5">Privilege Role</th>
                            <th class="p-5">Joined Date</th>
                            <th class="p-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($users) > 0): ?>
                            <?php foreach ($users as $usr): ?>
                                <tr class="border-b border-slate-100 dark:border-slate-800/30 hover:bg-slate-50/20 last:border-none transition-colors">
                                    <td class="p-5 font-mono text-slate-400">#<?php echo h($usr['id']); ?></td>
                                    <td class="p-5 font-bold text-slate-900 dark:text-white"><?php echo h($usr['name']); ?></td>
                                    <td class="p-5 text-slate-550 dark:text-slate-350"><?php echo h($usr['email']); ?></td>
                                    <td class="p-5">
                                        <div class="font-medium text-slate-800 dark:text-slate-200"><?php echo h($usr['first_name'] . ' ' . $usr['last_name']); ?></div>
                                        <div class="text-[10px] text-slate-400 mt-0.5"><?php echo h($usr['company_name'] ?: 'No Company'); ?></div>
                                    </td>
                                    <td class="p-5">
                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase border <?php echo $usr['role'] === 'admin' ? 'bg-red-50 text-red-500 border-red-200 dark:bg-red-950/20 dark:border-red-900' : 'bg-indigo-50 text-indigo-500 border-indigo-200 dark:bg-indigo-950/20 dark:border-indigo-900'; ?>">
                                            <?php echo h($usr['role']); ?>
                                        </span>
                                    </td>
                                    <td class="p-5 text-slate-455 dark:text-slate-400 font-mono"><?php echo date('Y-m-d H:i', strtotime($usr['created_at'])); ?></td>
                                    <td class="p-5 text-right">
                                        <div class="flex items-center justify-end gap-3.5">
                                            <!-- Edit User Button -->
                                            <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($usr)); ?>)" class="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-350 font-semibold text-xs flex items-center gap-1 cursor-pointer">
                                                <span class="iconify text-lg" data-icon="solar:pen-bold"></span>
                                            </button>

                                            <!-- Delete button (Custom Modal Trigger) -->
                                            <?php if ($usr['id'] !== $current_user['id']): ?>
                                                <button type="button" onclick="openDeleteModal('<?php echo $usr['id']; ?>', '<?php echo h(addslashes($usr['name'])); ?>')" class="text-rose-600 hover:text-rose-900 p-1 flex items-center justify-center cursor-pointer" title="Delete User">
                                                    <span class="iconify text-lg" data-icon="solar:trash-bin-trash-bold"></span>
                                                </button>
                                            <?php else: ?>
                                                <span class="text-[10px] bg-slate-100 dark:bg-slate-800 text-slate-400 dark:text-slate-500 font-bold px-2 py-0.5 rounded-md border border-slate-200/40 dark:border-slate-800/40 select-none" title="You cannot delete your own logged-in admin account.">Active Self</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                 </tr>
                             <?php endforeach; ?>
                         <?php else: ?>
                             <tr>
                                 <td colspan="7" class="text-center py-10 text-slate-400">No users found.</td>
                             </tr>
                         <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<!-- Custom Delete User Confirmation Modal -->
<div id="delete-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <!-- Close icon button -->
        <button type="button" onclick="closeDeleteModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50 animate-pulse">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete User Profile?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete user <strong id="delete-user-name" class="font-semibold text-slate-900 dark:text-white"></strong>? All their profile credentials, applications, and access logs will be deleted. This cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" id="delete-user-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_user_id" id="delete-user-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeDeleteModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-650 dark:text-slate-400 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-2.5 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors border border-red-200/50 dark:border-red-900/55">Yes, Delete</button>
        </form>
    </div>
</div>

<!-- Edit User Modal -->
<div id="edit-user-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden flex flex-col max-h-[90vh]">
        
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between shrink-0">
            <h3 class="font-bold text-slate-900 dark:text-white">Edit User Profile</h3>
            <button onclick="closeEditModal()" type="button" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer">
                <span class="iconify text-xl" data-icon="material-symbols:close"></span>
            </button>
        </div>
        
        <form action="" method="POST" class="p-6 space-y-4 overflow-y-auto flex-1 pr-2">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="edit_user_id" id="edit-user-id" value="0">
            
            <div class="space-y-1.5">
                <label for="form-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Full Name</label>
                <input type="text" name="name" id="form-name" required placeholder="e.g. Zainab Fatima"
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
            </div>

            <div class="space-y-1.5">
                <label for="form-email" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Email Address</label>
                <input type="email" name="email" id="form-email" required placeholder="e.g. zainab@example.com"
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label for="form-first-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">First Name</label>
                    <input type="text" name="first_name" id="form-first-name" placeholder="First Name"
                        class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
                </div>
                <div class="space-y-1.5">
                    <label for="form-last-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Last Name</label>
                    <input type="text" name="last_name" id="form-last-name" placeholder="Last Name"
                        class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
                </div>
            </div>

            <div class="space-y-1.5">
                <label for="form-company-name" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Company Name</label>
                <input type="text" name="company_name" id="form-company-name" placeholder="e.g. ApexAuto Studios"
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
            </div>

            <div class="space-y-1.5">
                <label for="form-role" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Privilege Permission Role</label>
                <select name="role" id="form-role"
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
                    <option value="user">User (Standard Profile)</option>
                    <option value="admin">Administrator (Full Control)</option>
                </select>
            </div>

            <div class="space-y-1.5">
                <label for="form-password" class="block text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Reset Password</label>
                <input type="password" name="password" id="form-password" placeholder="Leave blank to keep current password"
                    class="w-full bg-[#fafafc] dark:bg-[#202022]/40 border border-[#e0e0e0] dark:border-zinc-800 rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors dark:text-white">
                <p class="text-[10px] text-slate-400 mt-1">If specified, the user's password will be immediately hashed and updated.</p>
            </div>
            
            <div class="pt-4 flex items-center justify-end gap-3 shrink-0">
                <button type="button" onclick="closeEditModal()" class="px-4 py-2 rounded-xl text-xs font-semibold border border-slate-200 dark:border-slate-800 text-slate-650 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-900/40 transition-all">Cancel</button>
                <button type="submit" name="save_user" class="bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2 rounded-xl text-xs font-semibold shadow-sm transition-all">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
// Delete modal confirmations
function openDeleteModal(id, name) {
    const modal = document.getElementById('delete-confirm-modal');
    const nameEl = document.getElementById('delete-user-name');
    const inputEl = document.getElementById('delete-user-id-input');
    
    if (modal && nameEl && inputEl) {
        nameEl.textContent = name;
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

// Edit User modal handlers
const editModal = document.getElementById('edit-user-modal');
const formUserId = document.getElementById('edit-user-id');
const formName = document.getElementById('form-name');
const formEmail = document.getElementById('form-email');
const formFirstName = document.getElementById('form-first-name');
const formLastName = document.getElementById('form-last-name');
const formCompanyName = document.getElementById('form-company-name');
const formRole = document.getElementById('form-role');
const formPassword = document.getElementById('form-password');

function openEditModal(usr) {
    formUserId.value = usr.id;
    formName.value = usr.name || '';
    formEmail.value = usr.email || '';
    formFirstName.value = usr.first_name || '';
    formLastName.value = usr.last_name || '';
    formCompanyName.value = usr.company_name || '';
    formRole.value = usr.role || 'user';
    formPassword.value = ''; // Reset password field
    
    editModal.classList.remove('hidden');
    editModal.classList.add('flex');
}

function closeEditModal() {
    editModal.classList.remove('flex');
    editModal.classList.add('hidden');
}

// Backdrops click closing trigger
document.getElementById('delete-confirm-modal').addEventListener('click', function(e) {
    if (e.target === this) { closeDeleteModal(); }
});
editModal.addEventListener('click', function(e) {
    if (e.target === this) { closeEditModal(); }
});
</script>

<?php
include '../assets/php/admin_footer.php';
?>
