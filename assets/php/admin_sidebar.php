<?php
/**
 * Dameosai - Admin Panel Collapsible Sidebar
 */
if (!isset($base_url)) {
    $base_url = "../";
}
if (!isset($current_page)) {
    $current_page = basename($_SERVER['SCRIPT_NAME'], '.php');
}

// Fallback helper if admin_header wasn't included
if (!function_exists('is_admin_active')) {
    function is_admin_active($page, $current_page) {
        return $current_page === $page 
            ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/20' 
            : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800/60 hover:text-slate-900 dark:hover:text-white';
    }
}
?>
<!-- Sidebar Navigation Panel -->
<aside id="admin-sidebar" class="fixed top-0 bottom-0 left-0 z-40 w-64 bg-white dark:bg-[#151D30] border-r border-slate-200/50 dark:border-slate-800/50 flex flex-col p-5 transition-all duration-300 shadow-md dark:shadow-2xl dark:shadow-black/20 shrink-0">
    
    <!-- Branding Header -->
    <div class="branding-container flex items-center justify-between pb-6 border-b border-slate-100 dark:border-slate-800">
        <a href="<?php echo $base_url; ?>" class="flex items-center gap-2 font-heading font-extrabold text-xl tracking-tight text-slate-900 dark:text-white shrink-0">
            <span class="bg-gradient-to-r from-indigo-600 to-violet-500 dark:from-indigo-400 dark:to-violet-400 text-transparent bg-clip-text shrink-0">D<span class="sidebar-logo-text-rest">AMEOSAI</span></span>
            <span id="sidebar-logo-text" class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-red-100 dark:bg-red-950/40 text-red-600 dark:text-red-400 border border-transparent dark:border-red-900/30 shrink-0">ADMIN</span>
        </a>
        <button id="sidebar-toggle-btn" class="w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white focus:outline-none transition-colors shrink-0" aria-label="Collapse Menu">
            <span id="sidebar-toggle-icon" class="iconify text-xl" data-icon="solar:round-alt-arrow-left-bold"></span>
        </button>
    </div>
    
    <!-- Navigation Lists -->
    <nav class="flex-grow mt-6 overflow-y-auto">
        <ul class="space-y-1.5">
            <li>
                <a href="<?php echo $base_url; ?>admin/dashboard" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('dashboard', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:chart-square-bold"></span>
                    <span class="sidebar-label">Dashboard</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/user" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('user', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:users-group-two-rounded-bold"></span>
                    <span class="sidebar-label">Users Manager</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/services" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('services', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:box-bold"></span>
                    <span class="sidebar-label">Projects CRUD</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/service_quotes" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('service_quotes', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:checklist-bold"></span>
                    <span class="sidebar-label">Services & Quotes</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/internship" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('internship', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:square-academic-cap-bold"></span>
                    <span class="sidebar-label">Internships</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/learning" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('learning', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:notebook-bold"></span>
                    <span class="sidebar-label">Learning Portal</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/messages" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('messages', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:letter-bold"></span>
                    <span class="sidebar-label">Inquiries Inbox</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/support" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('support', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:question-square-bold"></span>
                    <span class="sidebar-label">Support Tickets</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/cart" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('cart', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:cart-bold"></span>
                    <span class="sidebar-label">Cart Details</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/promotion" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('promotion', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:volume-loud-bold"></span>
                    <span class="sidebar-label">Promotions List</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/technologies" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('technologies', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:code-square-bold"></span>
                    <span class="sidebar-label">Tech Stack</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/testimonials" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('testimonials', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:dialog-bold"></span>
                    <span class="sidebar-label">Client Reviews</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/companies" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('companies', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:structure-bold"></span>
                    <span class="sidebar-label">Companies CRUD</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/profile" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('profile', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:user-bold"></span>
                    <span class="sidebar-label">Profile Info</span>
                </a>
            </li>

            <li>
                <a href="<?php echo $base_url; ?>admin/license_api" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('license_api', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:key-bold"></span>
                    <span class="sidebar-label">License API</span>
                </a>
            </li>

            <li>
                <a href="<?php echo $base_url; ?>admin/logs" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('logs', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:library-bold"></span>
                    <span class="sidebar-label">Activity Logs</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/analytics" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('analytics', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:chart-bold"></span>
                    <span class="sidebar-label">Google Analytics</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/blog" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('blog', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:notebook-bookmark-bold"></span>
                    <span class="sidebar-label">Blog Manager</span>
                </a>
            </li>
            <li>
                <a href="<?php echo $base_url; ?>admin/setting" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('setting', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:settings-bold"></span>
                    <span class="sidebar-label">Portal Settings</span>
                </a>
            </li>
        </ul>
    </nav>
    
    <!-- Collapsed footer actions -->
    <div class="border-t border-slate-100 dark:border-slate-800 pt-4 space-y-1.5">
        <a href="<?php echo $base_url; ?>" class="flex items-center gap-3.5 px-4 py-2.5 rounded-xl text-sm text-slate-500 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-slate-800/60 hover:text-slate-900 dark:hover:text-white transition-colors font-medium">
            <span class="iconify text-xl shrink-0" data-icon="solar:shop-bold"></span>
            <span class="sidebar-label">Back to Site</span>
        </a>
        <a href="<?php echo $base_url; ?>auth/login?logout=1" class="flex items-center gap-3.5 px-4 py-2.5 rounded-xl text-sm text-red-500 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/30 hover:text-red-600 dark:hover:text-red-300 transition-colors font-bold">
            <span class="iconify text-xl shrink-0" data-icon="solar:logout-outline"></span>
            <span class="sidebar-label">Log Out</span>
        </a>
    </div>
</aside>

<!-- Content Container Offset Wrapper -->
<div id="admin-main-content" class="flex-grow flex flex-col min-h-screen lg:pl-64 transition-all duration-300">
    <!-- Top Header bar -->
    <header class="h-16 border-b border-slate-200/50 dark:border-slate-800/50 px-6 sm:px-10 flex items-center justify-between bg-white dark:bg-[#151D30]/80 backdrop-blur-md z-10 shrink-0">
        <div>
            <h2 class="font-heading font-extrabold text-sm sm:text-base text-slate-900 dark:text-white uppercase tracking-wider">Control Panel</h2>
        </div>
        
        <!-- Header Actions -->
        <div class="flex items-center gap-4">
            <!-- Theme Toggle button -->
            <button class="w-9 h-9 flex items-center justify-center rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800/80 transition-colors text-slate-600 dark:text-slate-400 dark:hover:text-white" id="theme-toggle" aria-label="Toggle Theme">
                <span class="iconify text-lg" data-icon="solar:moon-bold"></span>
            </button>
            
            <!-- User Status Info -->
            <div class="flex items-center gap-3">
                <?php if ($current_user['profile_image']): ?>
                    <img src="<?php echo $base_url . $current_user['profile_image']; ?>" class="w-9 h-9 rounded-full object-cover border-2 border-indigo-500/20 dark:border-indigo-500/40" alt="Admin avatar">
                <?php else: ?>
                    <img src="<?php echo $base_url; ?>assets/images/default_avatar.png" class="w-9 h-9 rounded-full object-cover border-2 border-indigo-500/20 dark:border-indigo-500/40" alt="Admin avatar">
                <?php endif; ?>
                <div class="hidden sm:block text-left">
                    <div class="text-xs font-bold text-slate-900 dark:text-white leading-tight"><?php echo h($current_user['name']); ?></div>
                    <span class="text-[9px] text-slate-400 dark:text-slate-500 uppercase tracking-wider font-bold"><?php echo h(ucfirst($current_user['role'])); ?></span>
                </div>
            </div>
        </div>
    </header>

    <!-- Main inner section content wrapper -->
    <div class="flex-grow p-6 sm:p-10">