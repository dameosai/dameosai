<?php
/**
 * Dameosai - Admin Companies Manager
 */
$page_title = "Manage Group Companies";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

$error_message = '';
$success_message = '';

// Handle CRUD operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    }
    // Delete company
    elseif (isset($_POST['delete_company_id'])) {
        $company_id = (int)$_POST['delete_company_id'];
        try {
            // Fetch company details to delete logo
            $stmt = $pdo->prepare("SELECT logo FROM companies WHERE id = ?");
            $stmt->execute([$company_id]);
            $comp = $stmt->fetch();
            
            // Perform deletion
            $stmt = $pdo->prepare("DELETE FROM companies WHERE id = ?");
            $stmt->execute([$company_id]);
            
            // Delete logo file if it is stored in uploads and exists
            if ($comp && !empty($comp['logo']) && strpos($comp['logo'], 'uploads/companies/') !== false) {
                $logo_path = dirname(__DIR__) . '/' . $comp['logo'];
                if (file_exists($logo_path)) {
                    @unlink($logo_path);
                }
            }
            
            $success_message = "Company removed successfully.";
            log_activity('system', 'Deleted Group Company Item', "ID: $company_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete company from database.";
        }
    }
    // Delete team member
    elseif (isset($_POST['delete_team_member_id'])) {
        $member_id = (int)$_POST['delete_team_member_id'];
        try {
            // Fetch member details to delete image
            $stmt = $pdo->prepare("SELECT image FROM team_members WHERE id = ?");
            $stmt->execute([$member_id]);
            $member = $stmt->fetch();
            
            // Perform deletion
            $stmt = $pdo->prepare("DELETE FROM team_members WHERE id = ?");
            $stmt->execute([$member_id]);
            
            // Delete image file if it is stored in uploads and exists
            if ($member && !empty($member['image']) && strpos($member['image'], 'uploads/team/') !== false) {
                $image_path = dirname(__DIR__) . '/' . $member['image'];
                if (file_exists($image_path)) {
                    @unlink($image_path);
                }
            }
            
            $success_message = "Team member removed successfully.";
            log_activity('system', 'Deleted Team Member Item', "ID: $member_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete team member from database.";
        }
    }
    // Add/Update company
    elseif (isset($_POST['save_company'])) {
        $company_id = (int)($_POST['company_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $type = trim($_POST['type'] ?? 'sister');
        $role = trim($_POST['role'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $website_link = trim($_POST['website_link'] ?? '');
        $highlights = trim($_POST['highlights'] ?? '');
        $tech_stack = trim($_POST['tech_stack'] ?? '');
        $sort_order = (int)($_POST['sort_order'] ?? 0);
        $existing_logo = trim($_POST['existing_logo'] ?? 'assets/logo/favicon.png');

        if (empty($name) || empty($description)) {
            $error_message = "Name and Description are required.";
        } else {
            $logo_url = $existing_logo;
            
            // Handle logo file upload
            if (isset($_FILES['logo_file']) && $_FILES['logo_file']['error'] === UPLOAD_ERR_OK) {
                $file_tmp = $_FILES['logo_file']['tmp_name'];
                $file_name = $_FILES['logo_file']['name'];
                $file_size = $_FILES['logo_file']['size'];
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                
                $allowed_exts = ['jpg', 'jpeg', 'png', 'svg', 'webp'];
                
                if (!in_array($file_ext, $allowed_exts)) {
                    $error_message = "Invalid image file type. Allowed: JPG, PNG, WEBP, SVG.";
                } elseif ($file_size > 2 * 1024 * 1024) { // 2MB Limit
                    $error_message = "File size exceeds the 2MB upload limit.";
                } else {
                    $upload_dir = dirname(__DIR__) . '/uploads/companies/';
                    if (!is_dir($upload_dir)) {
                        @mkdir($upload_dir, 0755, true);
                    }
                    
                    $new_file_name = uniqid('logo_', true) . '.' . $file_ext;
                    $dest_path = $upload_dir . $new_file_name;
                    
                    if (move_uploaded_file($file_tmp, $dest_path)) {
                        $logo_url = 'uploads/companies/' . $new_file_name;
                        
                        // Clean up old uploaded logo file
                        if (!empty($existing_logo) && strpos($existing_logo, 'uploads/companies/') !== false) {
                            $old_logo_path = dirname(__DIR__) . '/' . $existing_logo;
                            if (file_exists($old_logo_path)) {
                                @unlink($old_logo_path);
                            }
                        }
                    } else {
                        $error_message = "Failed to upload logo image file.";
                    }
                }
            }

            if (empty($error_message)) {
                try {
                    if ($company_id > 0) {
                        // Update
                        $stmt = $pdo->prepare("UPDATE companies SET name = ?, type = ?, role = ?, description = ?, logo = ?, website_link = ?, highlights = ?, tech_stack = ?, sort_order = ? WHERE id = ?");
                        $stmt->execute([$name, $type, $role, $description, $logo_url, $website_link, $highlights, $tech_stack, $sort_order, $company_id]);
                        $success_message = "Company updated successfully.";
                        log_activity('system', 'Updated Group Company Item', "ID: $company_id\nName: $name\nType: $type");
                    } else {
                        // Insert
                        $stmt = $pdo->prepare("INSERT INTO companies (name, type, role, description, logo, website_link, highlights, tech_stack, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$name, $type, $role, $description, $logo_url, $website_link, $highlights, $tech_stack, $sort_order]);
                        $success_message = "New company added successfully.";
                        log_activity('system', 'Created Group Company Item', "Name: $name\nType: $type");
                    }
                } catch (PDOException $e) {
                    $error_message = "Failed to save company details: " . $e->getMessage();
                }
            }
        }
    }
    // Add/Update team member
    elseif (isset($_POST['save_team_member'])) {
        $member_id = (int)($_POST['member_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $role = trim($_POST['role'] ?? 'founder');
        $speciality = trim($_POST['speciality'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $sort_order = (int)($_POST['sort_order'] ?? 0);
        $existing_image = trim($_POST['existing_image'] ?? '');

        if (empty($name) || empty($speciality) || empty($description)) {
            $error_message = "Name, Speciality, and Description are required.";
        } else {
            $image_url = $existing_image;
            
            // Handle image file upload
            if (isset($_FILES['image_file']) && $_FILES['image_file']['error'] === UPLOAD_ERR_OK) {
                $file_tmp = $_FILES['image_file']['tmp_name'];
                $file_name = $_FILES['image_file']['name'];
                $file_size = $_FILES['image_file']['size'];
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                
                $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'];
                
                if (!in_array($file_ext, $allowed_exts)) {
                    $error_message = "Invalid image file type. Allowed: JPG, PNG, WEBP.";
                } elseif ($file_size > 2 * 1024 * 1024) { // 2MB Limit
                    $error_message = "File size exceeds the 2MB upload limit.";
                } else {
                    $upload_dir = dirname(__DIR__) . '/uploads/team/';
                    if (!is_dir($upload_dir)) {
                        @mkdir($upload_dir, 0755, true);
                    }
                    
                    $new_file_name = uniqid('team_', true) . '.' . $file_ext;
                    $dest_path = $upload_dir . $new_file_name;
                    
                    if (move_uploaded_file($file_tmp, $dest_path)) {
                        $image_url = 'uploads/team/' . $new_file_name;
                        
                        // Clean up old uploaded image
                        if (!empty($existing_image) && strpos($existing_image, 'uploads/team/') !== false) {
                            $old_img_path = dirname(__DIR__) . '/' . $existing_image;
                            if (file_exists($old_img_path)) {
                                @unlink($old_img_path);
                            }
                        }
                    } else {
                        $error_message = "Failed to upload profile image file.";
                    }
                }
            }

            if (empty($error_message)) {
                try {
                    if ($member_id > 0) {
                        // Update
                        $stmt = $pdo->prepare("UPDATE team_members SET name = ?, role = ?, speciality = ?, description = ?, image = ?, sort_order = ? WHERE id = ?");
                        $stmt->execute([$name, $role, $speciality, $description, $image_url ?: null, $sort_order, $member_id]);
                        $success_message = "Team member details updated successfully.";
                        log_activity('system', 'Updated Team Member Item', "ID: $member_id\nName: $name");
                    } else {
                        // Insert
                        $stmt = $pdo->prepare("INSERT INTO team_members (name, role, speciality, description, image, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$name, $role, $speciality, $description, $image_url ?: null, $sort_order]);
                        $success_message = "New team member added successfully.";
                        log_activity('system', 'Created Team Member Item', "Name: $name");
                    }
                } catch (PDOException $e) {
                    $error_message = "Failed to save team member details: " . $e->getMessage();
                }
            }
        }
    }
}

$tab = $_GET['tab'] ?? 'companies';

// Fetch relevant list
if ($tab === 'team') {
    try {
        $stmt = $pdo->query("SELECT * FROM team_members ORDER BY sort_order ASC, name ASC");
        $team_members = $stmt->fetchAll();
    } catch (PDOException $e) {
        $team_members = [];
    }
} else {
    try {
        $stmt = $pdo->query("SELECT * FROM companies ORDER BY sort_order ASC, name ASC");
        $companies = $stmt->fetchAll();
    } catch (PDOException $e) {
        $companies = [];
    }
}
?>

<main class="flex-grow ml-0 transition-all duration-300 min-h-screen text-slate-800 dark:text-slate-200">
    <div class="max-w-7xl mx-auto space-y-6">
        
        <!-- Header -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">
                    <?php echo $tab === 'team' ? 'Founders & Board Manager' : 'Group Companies Manager'; ?>
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    <?php echo $tab === 'team' ? 'Manage founders, co-founders, and board directors displayed on the about page.' : 'Manage Parent, Sister, and Child companies displayed on the public Companies directory page.'; ?>
                </p>
            </div>
            <?php if ($tab === 'team'): ?>
                <button onclick="openAddMemberModal()" class="flex items-center gap-2 bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all active-scale">
                    <span class="iconify text-lg" data-icon="solar:add-circle-bold"></span> Add Member
                </button>
            <?php else: ?>
                <button onclick="openAddModal()" class="flex items-center gap-2 bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all active-scale">
                    <span class="iconify text-lg" data-icon="solar:add-circle-bold"></span> Add Company
                </button>
            <?php endif; ?>
        </div>

        <!-- Navigation Tabs headers -->
        <div class="flex border-b border-slate-200 dark:border-slate-800">
            <a href="companies?tab=companies" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors <?php echo $tab === 'companies' ? 'border-indigo-600 text-indigo-650 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-450 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-300' ?>">Group Companies</a>
            <a href="companies?tab=team" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors <?php echo $tab === 'team' ? 'border-indigo-600 text-indigo-650 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-450 dark:text-slate-500 hover:text-slate-700 dark:hover:text-slate-300' ?>">Founders & Board</a>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="bg-red-50 dark:bg-red-950/20 border border-red-100 dark:border-red-900/50 text-red-600 dark:text-red-400 p-4 rounded-xl text-sm flex items-start gap-3">
                <span class="iconify text-xl shrink-0 mt-0.5" data-icon="solar:danger-bold"></span>
                <span><?php echo h($error_message); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_message)): ?>
            <div class="bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-100 dark:border-emerald-900/50 text-emerald-600 dark:text-emerald-450 p-4 rounded-xl text-sm flex items-start gap-3">
                <span class="iconify text-xl shrink-0 mt-0.5" data-icon="solar:check-circle-bold"></span>
                <span><?php echo h($success_message); ?></span>
            </div>
        <?php endif; ?>

        <!-- Table Card -->
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/60 dark:border-slate-800/80 rounded-2xl shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <?php if ($tab === 'team'): ?>
                    <table class="w-full text-left border-collapse text-sm">
                        <thead>
                            <tr class="bg-slate-50 dark:bg-slate-900/60 text-slate-500 dark:text-slate-400 border-b border-slate-100 dark:border-slate-800">
                                <th class="py-4 px-6 font-semibold">Avatar</th>
                                <th class="py-4 px-6 font-semibold">Name</th>
                                <th class="py-4 px-6 font-semibold">Role</th>
                                <th class="py-4 px-6 font-semibold">Speciality & Bio</th>
                                <th class="py-4 px-6 font-semibold text-center">Sort Order</th>
                                <th class="py-4 px-6 font-semibold text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <?php if (count($team_members) > 0): ?>
                                <?php foreach ($team_members as $member): ?>
                                    <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-900/20 transition-colors">
                                        <td class="py-4 px-6">
                                            <div class="w-12 h-12 bg-slate-50 dark:bg-slate-850 rounded-xl flex items-center justify-center border border-slate-100 dark:border-slate-800 overflow-hidden">
                                                <img src="<?php echo h($base_url . ($member['image'] ?: 'assets/logo/favicon.png')); ?>" alt="avatar" class="w-full h-full object-cover">
                                            </div>
                                        </td>
                                        <td class="py-4 px-6">
                                            <div class="font-semibold text-slate-900 dark:text-white"><?php echo h($member['name']); ?></div>
                                        </td>
                                        <td class="py-4 px-6">
                                            <?php if ($member['role'] === 'founder'): ?>
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/20 dark:text-indigo-400 border border-indigo-250 dark:border-indigo-900/50">
                                                    Founder
                                                </span>
                                            <?php elseif ($member['role'] === 'co-founder'): ?>
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/20 dark:text-emerald-400 border border-emerald-250 dark:border-emerald-900/50">
                                                    Co-Founder
                                                </span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 dark:bg-amber-950/20 dark:text-amber-400 border border-amber-250 dark:border-amber-900/50">
                                                    Director
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-4 px-6 text-slate-600 dark:text-slate-400">
                                            <div class="font-medium text-xs text-slate-700 dark:text-slate-300"><?php echo h($member['speciality']); ?></div>
                                            <div class="text-[11px] truncate max-w-xs mt-0.5"><?php echo h($member['description']); ?></div>
                                        </td>
                                        <td class="py-4 px-6 text-center font-medium"><?php echo h($member['sort_order']); ?></td>
                                        <td class="py-4 px-6 text-right">
                                            <div class="flex items-center justify-end gap-3">
                                                <!-- Edit button -->
                                                <button onclick="openEditMemberModal(<?php echo htmlspecialchars(json_encode($member)); ?>)" class="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300 font-semibold text-xs flex items-center gap-1">
                                                    <span class="iconify text-lg" data-icon="solar:pen-bold"></span>
                                                </button>
                                                
                                                <!-- Delete Trigger Button -->
                                                <button type="button" onclick="openConfirmDeleteMemberModal(<?php echo $member['id']; ?>, '<?php echo h(addslashes($member['name'])); ?>')" class="text-rose-600 hover:text-rose-900 dark:text-rose-455 dark:hover:text-rose-350 font-semibold text-xs flex items-center gap-1 cursor-pointer">
                                                    <span class="iconify text-lg" data-icon="solar:trash-bin-trash-bold"></span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="py-8 px-6 text-center text-slate-400">
                                        <div class="flex flex-col items-center gap-2">
                                            <span class="iconify text-4xl" data-icon="solar:users-group-two-rounded-bold-duotone"></span>
                                            <span>No team members registered in database.</span>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                <?php else: ?>
                    <table class="w-full text-left border-collapse text-sm">
                        <thead>
                            <tr class="bg-slate-50 dark:bg-slate-900/60 text-slate-500 dark:text-slate-400 border-b border-slate-100 dark:border-slate-800">
                                <th class="py-4 px-6 font-semibold">Logo</th>
                                <th class="py-4 px-6 font-semibold">Company Name</th>
                                <th class="py-4 px-6 font-semibold">Type</th>
                                <th class="py-4 px-6 font-semibold">Role / Service</th>
                                <th class="py-4 px-6 font-semibold text-center">Sort Order</th>
                                <th class="py-4 px-6 font-semibold text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <?php if (count($companies) > 0): ?>
                                <?php foreach ($companies as $comp): ?>
                                    <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-900/20 transition-colors">
                                        <td class="py-4 px-6">
                                            <div class="w-12 h-12 bg-slate-50 dark:bg-slate-850 rounded-xl flex items-center justify-center p-1.5 border border-slate-100 dark:border-slate-800 overflow-hidden">
                                                <img src="<?php echo h($base_url . $comp['logo']); ?>" alt="logo" class="max-w-full max-h-full object-contain">
                                            </div>
                                        </td>
                                        <td class="py-4 px-6">
                                            <div class="font-semibold text-slate-900 dark:text-white"><?php echo h($comp['name']); ?></div>
                                            <?php if (!empty($comp['website_link'])): ?>
                                                <a href="<?php echo h($comp['website_link']); ?>" target="_blank" class="text-[11px] text-[#0066cc] dark:text-[#2997ff] hover:underline font-mono inline-flex items-center gap-0.5 mt-0.5">
                                                    Visit Web <span class="iconify" data-icon="solar:arrow-to-top-right-linear"></span>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-4 px-6">
                                            <?php if ($comp['type'] === 'parent'): ?>
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/20 dark:text-indigo-400 border border-indigo-250 dark:border-indigo-900/50">
                                                    Parent Holding
                                                </span>
                                            <?php elseif ($comp['type'] === 'sister'): ?>
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/20 dark:text-emerald-400 border border-emerald-250 dark:border-emerald-900/50">
                                                    Sister Company
                                                </span>
                                            <?php else: ?>
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 dark:bg-amber-950/20 dark:text-amber-400 border border-amber-250 dark:border-amber-900/50">
                                                    Child Subsidiary
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-4 px-6 text-slate-600 dark:text-slate-400">
                                            <div class="font-medium text-xs text-slate-700 dark:text-slate-300"><?php echo h($comp['role']); ?></div>
                                            <div class="text-[11px] truncate max-w-xs mt-0.5"><?php echo h($comp['description']); ?></div>
                                        </td>
                                        <td class="py-4 px-6 text-center font-medium"><?php echo h($comp['sort_order']); ?></td>
                                        <td class="py-4 px-6 text-right">
                                            <div class="flex items-center justify-end gap-3">
                                                <!-- Edit button -->
                                                <button onclick="openEditModal(<?php echo htmlspecialchars(json_encode($comp)); ?>)" class="text-indigo-600 hover:text-indigo-900 dark:text-indigo-400 dark:hover:text-indigo-300 font-semibold text-xs flex items-center gap-1">
                                                    <span class="iconify text-lg" data-icon="solar:pen-bold"></span>
                                                </button>
                                                
                                                <!-- Delete Trigger Button -->
                                                <button type="button" onclick="openConfirmDeleteCompanyModal(<?php echo $comp['id']; ?>, '<?php echo h(addslashes($comp['name'])); ?>')" class="text-rose-600 hover:text-rose-900 dark:text-rose-455 dark:hover:text-rose-350 font-semibold text-xs flex items-center gap-1 cursor-pointer">
                                                    <span class="iconify text-lg" data-icon="solar:trash-bin-trash-bold"></span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="py-8 px-6 text-center text-slate-400">
                                        <div class="flex flex-col items-center gap-2">
                                            <span class="iconify text-4xl" data-icon="solar:structure-linear"></span>
                                            <span>No companies registered in database.</span>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<!-- Add/Edit Modal -->
<div id="company-modal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl flex flex-col max-h-[90vh]">
        <!-- Modal Header -->
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 id="modal-title" class="font-bold text-lg text-slate-900 dark:text-white">Add Company Details</h3>
            <button onclick="closeModal()" type="button" class="w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-500 dark:text-slate-400 flex items-center justify-center transition-colors">
                <span class="iconify text-xl" data-icon="material-symbols:close"></span>
            </button>
        </div>
        
        <!-- Modal Form -->
        <form action="" method="POST" enctype="multipart/form-data" class="flex-grow overflow-y-auto p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="save_company" value="1">
            <input type="hidden" name="company_id" id="form-company-id" value="0">
            <input type="hidden" name="existing_logo" id="form-existing-logo" value="">

            <!-- Company Name -->
            <div class="space-y-1">
                <label for="form-name" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Company Name</label>
                <input type="text" name="name" id="form-name" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors" placeholder="e.g. WP Arena">
            </div>

            <!-- Grid: Type & Sort Order -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-1">
                    <label for="form-type" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Company Type</label>
                    <select name="type" id="form-type" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors">
                        <option value="parent">Parent Holding</option>
                        <option value="sister">Sister Company</option>
                        <option value="child">Child Subsidiary</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label for="form-sort-order" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Sort Order</label>
                    <input type="number" name="sort_order" id="form-sort-order" value="0" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors">
                </div>
            </div>

            <!-- Role/Service -->
            <div class="space-y-1">
                <label for="form-role" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Corporate Role / Services Description</label>
                <input type="text" name="role" id="form-role" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors" placeholder="e.g. Managed WordPress Cloud Hosting & Infrastructure">
            </div>

            <!-- Website Link -->
            <div class="space-y-1">
                <label for="form-link" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Website URL</label>
                <input type="url" name="website_link" id="form-link" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors" placeholder="e.g. https://wp-arena.com">
            </div>

            <!-- Highlights -->
            <div class="space-y-1">
                <label for="form-highlights" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Key Highlights (Comma-separated)</label>
                <input type="text" name="highlights" id="form-highlights" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors" placeholder="e.g. 99.9% Uptime SLA, One-Click Deployments">
            </div>

            <!-- Tech Stack -->
            <div class="space-y-1">
                <label for="form-tech" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Technology Stack (Comma-separated)</label>
                <input type="text" name="tech_stack" id="form-tech" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors" placeholder="e.g. Nginx, Docker, Redis, Varnish">
            </div>

            <!-- Description -->
            <div class="space-y-1">
                <label for="form-desc" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Full Description</label>
                <textarea name="description" id="form-desc" rows="4" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors" placeholder="Describe the company's background and cooperation context..."></textarea>
            </div>

            <!-- Logo Upload -->
            <div class="space-y-1.5">
                <label class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Logo Image</label>
                <div class="flex items-center gap-4">
                    <div id="modal-logo-preview" class="w-16 h-16 bg-slate-50 dark:bg-slate-850 border border-slate-200 dark:border-slate-800 rounded-2xl flex items-center justify-center p-1.5 overflow-hidden">
                        <span class="iconify text-2xl text-slate-300" data-icon="solar:gallery-bold"></span>
                    </div>
                    <div class="flex-grow">
                        <input type="file" name="logo_file" id="form-logo-file" accept="image/*" class="w-full text-xs text-slate-500 dark:text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-600 dark:file:bg-indigo-950/20 dark:file:text-indigo-400 file:cursor-pointer hover:file:bg-indigo-100 dark:hover:file:bg-indigo-900/30">
                        <p class="text-[10px] text-slate-400 mt-1 leading-normal">Allowed formats: JPG, PNG, WEBP, SVG. Max file size: 2MB.</p>
                    </div>
                </div>
            </div>

            <!-- Modal Actions -->
            <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-3">
                <button type="button" onclick="closeModal()" class="px-5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-transparent text-slate-700 dark:text-slate-300 font-semibold text-xs transition-colors active-scale">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold text-xs shadow-sm transition-colors active-scale">Save Details</button>
            </div>
        </form>
    </div>
</div>

<!-- Team Member Modal -->
<div id="team-modal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center hidden p-4 animate-fade-in font-text">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-lg overflow-hidden shadow-2xl flex flex-col max-h-[90vh]">
        <!-- Modal Header -->
        <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 id="member-modal-title" class="font-bold text-lg text-slate-900 dark:text-white">Add Team Member</h3>
            <button onclick="closeMemberModal()" type="button" class="w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-500 dark:text-slate-400 flex items-center justify-center transition-colors">
                <span class="iconify text-xl" data-icon="material-symbols:close"></span>
            </button>
        </div>
        
        <!-- Modal Form -->
        <form action="" method="POST" enctype="multipart/form-data" class="flex-grow overflow-y-auto p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="save_team_member" value="1">
            <input type="hidden" name="member_id" id="form-member-id" value="0">
            <input type="hidden" name="existing_image" id="form-existing-image" value="">

            <!-- Member Name -->
            <div class="space-y-1">
                <label for="form-member-name" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Full Name</label>
                <input type="text" name="name" id="form-member-name" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors" placeholder="e.g. Talha Abdullah Bangyal">
            </div>

            <!-- Grid: Role & Sort Order -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-1">
                    <label for="form-member-role" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Corporate Role Group</label>
                    <select name="role" id="form-member-role" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors">
                        <option value="founder">Founder</option>
                        <option value="co-founder">Co-Founder</option>
                        <option value="director">Director</option>
                    </select>
                </div>
                <div class="space-y-1">
                    <label for="form-member-sort-order" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Sort Order</label>
                    <input type="number" name="sort_order" id="form-member-sort-order" value="0" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors">
                </div>
            </div>

            <!-- Speciality -->
            <div class="space-y-1">
                <label for="form-member-speciality" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Speciality / Designation Heading</label>
                <input type="text" name="speciality" id="form-member-speciality" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors" placeholder="e.g. Founder & Systems Architect">
            </div>

            <!-- Profile Description / Bio -->
            <div class="space-y-1">
                <label for="form-member-desc" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Professional Bio</label>
                <textarea name="description" id="form-member-desc" rows="4" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 text-sm outline-none text-slate-800 dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors" placeholder="Write a short summary of speciality..."></textarea>
            </div>

            <!-- Profile Image Upload -->
            <div class="space-y-1.5">
                <label class="block text-[10px] font-semibold uppercase tracking-widest text-slate-400">Profile Image</label>
                <div class="flex items-center gap-4">
                    <div id="modal-avatar-preview" class="w-16 h-16 bg-slate-50 dark:bg-slate-850 border border-slate-200 dark:border-slate-800 rounded-2xl flex items-center justify-center p-1.5 overflow-hidden">
                        <span class="iconify text-2xl text-slate-300" data-icon="solar:user-bold"></span>
                    </div>
                    <div class="flex-grow">
                        <input type="file" name="image_file" id="form-member-image-file" accept="image/*" class="w-full text-xs text-slate-500 dark:text-slate-400 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-600 dark:file:bg-indigo-950/20 dark:file:text-indigo-400 file:cursor-pointer hover:file:bg-indigo-100 dark:hover:file:bg-indigo-900/30">
                        <p class="text-[10px] text-slate-400 mt-1 leading-normal">Allowed formats: JPG, PNG, WEBP. Max size: 2MB.</p>
                    </div>
                </div>
            </div>

            <!-- Modal Actions -->
            <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex justify-end gap-3">
                <button type="button" onclick="closeMemberModal()" class="px-5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-transparent text-slate-700 dark:text-slate-300 font-semibold text-xs transition-colors active-scale">Cancel</button>
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold text-xs shadow-sm transition-colors active-scale">Save Member</button>
            </div>
        </form>
    </div>
</div>

<!-- Custom Delete Member Confirmation Modal -->
<div id="delete-member-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 animate-fade-in font-sans">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center">
        <button type="button" onclick="closeConfirmDeleteMemberModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Team Member?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete team member <strong id="delete-member-name-display" class="font-semibold text-slate-800 dark:text-slate-200"></strong>? This action cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" id="delete-member-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_team_member_id" id="delete-member-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeConfirmDeleteMemberModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors border border-red-200/50 dark:border-red-900/50">Yes, Delete</button>
        </form>
    </div>
</div>

<!-- Custom Delete Company Confirmation Modal -->
<div id="delete-company-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4 animate-fade-in font-sans">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center">
        <button type="button" onclick="closeConfirmDeleteCompanyModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Group Company?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete company <strong id="delete-company-name-display" class="font-semibold text-slate-800 dark:text-slate-200"></strong>? All logo assets will be deleted too. This action cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" id="delete-company-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_company_id" id="delete-company-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeConfirmDeleteCompanyModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors border border-red-200/50 dark:border-red-900/50">Yes, Delete</button>
        </form>
    </div>
</div>

<script>
    const modal = document.getElementById('company-modal');
    const modalTitle = document.getElementById('modal-title');
    const formCompanyId = document.getElementById('form-company-id');
    const formExistingLogo = document.getElementById('form-existing-logo');
    const formName = document.getElementById('form-name');
    const formType = document.getElementById('form-type');
    const formSortOrder = document.getElementById('form-sort-order');
    const formRole = document.getElementById('form-role');
    const formLink = document.getElementById('form-link');
    const formHighlights = document.getElementById('form-highlights');
    const formTech = document.getElementById('form-tech');
    const formDesc = document.getElementById('form-desc');
    const logoPreview = document.getElementById('modal-logo-preview');
    const logoFileInput = document.getElementById('form-logo-file');

    // Team member elements
    const memberModal = document.getElementById('team-modal');
    const memberModalTitle = document.getElementById('member-modal-title');
    const formMemberId = document.getElementById('form-member-id');
    const formExistingImage = document.getElementById('form-existing-image');
    const formMemberName = document.getElementById('form-member-name');
    const formMemberRole = document.getElementById('form-member-role');
    const formMemberSortOrder = document.getElementById('form-member-sort-order');
    const formMemberSpeciality = document.getElementById('form-member-speciality');
    const formMemberDesc = document.getElementById('form-member-desc');
    const avatarPreview = document.getElementById('modal-avatar-preview');
    const memberImageFileInput = document.getElementById('form-member-image-file');

    function openAddMemberModal() {
        memberModalTitle.textContent = "Add Team Member";
        formMemberId.value = "0";
        formExistingImage.value = "";
        formMemberName.value = "";
        formMemberRole.value = "founder";
        formMemberSortOrder.value = "0";
        formMemberSpeciality.value = "";
        formMemberDesc.value = "";
        avatarPreview.innerHTML = '<span class="iconify text-2xl text-slate-300" data-icon="solar:user-bold"></span>';
        memberImageFileInput.value = "";
        
        memberModal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function openEditMemberModal(member) {
        memberModalTitle.textContent = "Edit Team Member Details";
        formMemberId.value = member.id;
        formExistingImage.value = member.image || "";
        formMemberName.value = member.name;
        formMemberRole.value = member.role;
        formMemberSortOrder.value = member.sort_order;
        formMemberSpeciality.value = member.speciality;
        formMemberDesc.value = member.description;
        
        // Show current image in preview
        if (member.image) {
            avatarPreview.innerHTML = `<img src="${window.baseUrl + member.image}" class="w-full h-full object-cover">`;
        } else {
            avatarPreview.innerHTML = '<span class="iconify text-2xl text-slate-300" data-icon="solar:user-bold"></span>';
        }
        memberImageFileInput.value = "";

        memberModal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closeMemberModal() {
        memberModal.classList.add('hidden');
        document.body.style.overflow = '';
    }

    // Avatar preview file listener
    memberImageFileInput.addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(evt) {
                avatarPreview.innerHTML = `<img src="${evt.target.result}" class="w-full h-full object-cover">`;
            }
            reader.readAsDataURL(file);
        }
    });

    function openAddModal() {
        modalTitle.textContent = "Add Company Details";
        formCompanyId.value = "0";
        formExistingLogo.value = "assets/logo/favicon.png";
        formName.value = "";
        formType.value = "sister";
        formSortOrder.value = "0";
        formRole.value = "";
        formLink.value = "";
        formHighlights.value = "";
        formTech.value = "";
        formDesc.value = "";
        logoPreview.innerHTML = '<span class="iconify text-2xl text-slate-300" data-icon="solar:gallery-bold"></span>';
        logoFileInput.value = "";
        
        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function openEditModal(company) {
        modalTitle.textContent = "Edit Company Details";
        formCompanyId.value = company.id;
        formExistingLogo.value = company.logo;
        formName.value = company.name;
        formType.value = company.type;
        formSortOrder.value = company.sort_order;
        formRole.value = company.role || "";
        formLink.value = company.website_link || "";
        formHighlights.value = company.highlights || "";
        formTech.value = company.tech_stack || "";
        formDesc.value = company.description;
        
        // Show current logo in preview
        logoPreview.innerHTML = `<img src="${window.baseUrl + company.logo}" class="max-w-full max-h-full object-contain">`;
        logoFileInput.value = "";

        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() {
        modal.classList.add('hidden');
        document.body.style.overflow = '';
    }

    // Logo image file upload preview
    logoFileInput.addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (file) {
            const reader = new FileReader();
            reader.onload = function(evt) {
                logoPreview.innerHTML = `<img src="${evt.target.result}" class="max-w-full max-h-full object-contain">`;
            }
            reader.readAsDataURL(file);
        }
    });

    const deleteMemberModal = document.getElementById('delete-member-confirm-modal');
    const deleteCompanyModal = document.getElementById('delete-company-confirm-modal');

    function openConfirmDeleteMemberModal(id, name) {
        document.getElementById('delete-member-name-display').textContent = name;
        document.getElementById('delete-member-id-input').value = id;
        deleteMemberModal.classList.remove('hidden');
        deleteMemberModal.classList.add('flex');
    }

    function closeConfirmDeleteMemberModal() {
        deleteMemberModal.classList.remove('flex');
        deleteMemberModal.classList.add('hidden');
    }

    function openConfirmDeleteCompanyModal(id, name) {
        document.getElementById('delete-company-name-display').textContent = name;
        document.getElementById('delete-company-id-input').value = id;
        deleteCompanyModal.classList.remove('hidden');
        deleteCompanyModal.classList.add('flex');
    }

    function closeConfirmDeleteCompanyModal() {
        deleteCompanyModal.classList.remove('flex');
        deleteCompanyModal.classList.add('hidden');
    }

    deleteMemberModal.addEventListener('click', function(e) {
        if (e.target === this) closeConfirmDeleteMemberModal();
    });

    deleteCompanyModal.addEventListener('click', function(e) {
        if (e.target === this) closeConfirmDeleteCompanyModal();
    });
</script>

<?php include '../assets/php/admin_footer.php'; ?>
