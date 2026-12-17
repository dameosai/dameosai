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
$admin_avatar_value = trim((string)($current_user['profile_image'] ?? ''));
$admin_avatar_is_remote = filter_var($admin_avatar_value, FILTER_VALIDATE_URL) && strtolower((string)parse_url($admin_avatar_value, PHP_URL_SCHEME)) === 'https';
$admin_avatar_src = $admin_avatar_is_remote
    ? $admin_avatar_value
    : $base_url . implode('/', array_map('rawurlencode', explode('/', ltrim(str_replace('\\', '/', $admin_avatar_value), '/'))));

// Fallback helper if admin_header wasn't included
if (!function_exists('is_admin_active')) {
    function is_admin_active($page, $current_page) {
        return $current_page === $page 
            ? 'bg-[#0066ff] text-white shadow-md shadow-[#0066ff]/20' 
            : 'text-slate-600 hover:bg-slate-100 hover:text-[#0a0a0a]';
    }
}
?>
<!-- Sidebar Navigation Panel -->
<aside id="admin-sidebar" class="fixed top-0 bottom-0 left-0 z-40 w-64 bg-white border-r border-slate-200/80 flex flex-col p-5 transition-all duration-300 shadow-sm shrink-0">
    
    <!-- Branding Header -->
    <div class="branding-container flex items-center justify-between pb-6 border-b border-slate-100">
        <a href="<?php echo $base_url; ?>" class="flex items-center gap-2 font-heading font-extrabold text-xl tracking-tight text-[#0a0a0a] shrink-0">
            <?php if (!empty($logo_path)): ?>
                <img src="<?php echo $base_url . h($logo_path); ?>" alt="<?php echo h($site_name ?? 'Dameosai'); ?>" class="h-7 w-auto object-contain shrink-0">
            <?php else: ?>
                <span class="text-[#0066ff] shrink-0">D<span class="sidebar-logo-text-rest text-[#0a0a0a]">AMEOSAI</span></span>
            <?php endif; ?>
            <span id="sidebar-logo-text" class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-[#eff6ff] text-[#0066ff] border border-[#0066ff]/20 shrink-0">ADMIN</span>
        </a>
        <button id="sidebar-toggle-btn" class="w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 hover:text-[#0066ff] focus:outline-none transition-colors shrink-0" aria-label="Collapse Menu">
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
            <li class="sidebar-section-divider" aria-hidden="true"><div class="mx-4 my-3 border-t border-slate-200/80"></div><p class="sidebar-label px-4 pb-1 text-[9px] font-bold uppercase tracking-[.16em] text-slate-400">People &amp; Support</p></li>
            <li>
                <a href="<?php echo $base_url; ?>admin/user" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('user', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:users-group-two-rounded-bold"></span>
                    <span class="sidebar-label">Users Manager</span>
                </a>
            </li>
            <li class="sidebar-section-divider" aria-hidden="true"><div class="mx-4 my-3 border-t border-slate-200/80"></div><p class="sidebar-label px-4 pb-1 text-[9px] font-bold uppercase tracking-[.16em] text-slate-400">Marketplace</p></li>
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
            <li class="sidebar-section-divider" aria-hidden="true"><div class="mx-4 my-3 border-t border-slate-200/80"></div><p class="sidebar-label px-4 pb-1 text-[9px] font-bold uppercase tracking-[.16em] text-slate-400">Company &amp; Account</p></li>
            <li>
                <a href="<?php echo $base_url; ?>admin/profile" class="flex items-center gap-3.5 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo is_admin_active('profile', $current_page); ?>">
                    <span class="iconify text-xl shrink-0" data-icon="solar:user-bold"></span>
                    <span class="sidebar-label">Profile Info</span>
                </a>
            </li>

            <li class="sidebar-section-divider" aria-hidden="true"><div class="mx-4 my-3 border-t border-slate-200/80"></div><p class="sidebar-label px-4 pb-1 text-[9px] font-bold uppercase tracking-[.16em] text-slate-400">Insights &amp; Content</p></li>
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
            <?php $is_blog_section = in_array($current_page, ['blog', 'blog-editor']); ?>
            <li>
                <button type="button" onclick="document.getElementById('sidebar-blog-submenu').classList.toggle('hidden'); document.getElementById('sidebar-blog-chevron').classList.toggle('rotate-180');" class="w-full flex items-center justify-between gap-3 px-4 py-3 rounded-xl text-sm font-medium transition-all cursor-pointer <?php echo $is_blog_section ? 'bg-[#0066ff] text-white shadow-md shadow-[#0066ff]/20' : 'text-slate-600 hover:bg-slate-100 hover:text-[#0a0a0a]'; ?>">
                    <span class="flex items-center gap-3.5">
                        <span class="iconify text-xl shrink-0" data-icon="solar:notebook-bookmark-bold"></span>
                        <span class="sidebar-label">Blog Manager</span>
                    </span>
                    <span id="sidebar-blog-chevron" class="iconify text-sm shrink-0 transition-transform duration-200 sidebar-label <?php echo $is_blog_section ? 'rotate-180' : ''; ?>" data-icon="solar:alt-arrow-down-linear"></span>
                </button>
                <ul id="sidebar-blog-submenu" class="sidebar-submenu mt-1 ml-4 pl-3 border-l border-slate-200 space-y-1 <?php echo $is_blog_section ? '' : 'hidden'; ?>">
                    <li>
                        <a href="<?php echo $base_url; ?>admin/blog?tab=posts" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-medium transition-colors <?php echo ($current_page === 'blog' && (($_GET['tab'] ?? 'posts') === 'posts')) ? 'text-[#0066ff] bg-[#eff6ff] font-semibold' : 'text-slate-600 hover:text-[#0066ff] hover:bg-slate-50'; ?>">
                            <span class="iconify text-base shrink-0" data-icon="solar:documents-bold"></span>
                            <span>All Publications</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo $base_url; ?>admin/blog-editor" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-medium transition-colors <?php echo $current_page === 'blog-editor' ? 'text-[#0066ff] bg-[#eff6ff] font-semibold' : 'text-slate-600 hover:text-[#0066ff] hover:bg-slate-50'; ?>">
                            <span class="iconify text-base shrink-0" data-icon="solar:pen-new-square-bold"></span>
                            <span>Create Blog</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo $base_url; ?>admin/blog?tab=categories" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-medium transition-colors <?php echo ($current_page === 'blog' && (($_GET['tab'] ?? '') === 'categories')) ? 'text-[#0066ff] bg-[#eff6ff] font-semibold' : 'text-slate-600 hover:text-[#0066ff] hover:bg-slate-50'; ?>">
                            <span class="iconify text-base shrink-0" data-icon="solar:folder-with-files-bold"></span>
                            <span>Categories</span>
                        </a>
                    </li>
                    <li>
                        <a href="<?php echo $base_url; ?>admin/blog?tab=tags" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-medium transition-colors <?php echo ($current_page === 'blog' && (($_GET['tab'] ?? '') === 'tags')) ? 'text-[#0066ff] bg-[#eff6ff] font-semibold' : 'text-slate-600 hover:text-[#0066ff] hover:bg-slate-50'; ?>">
                            <span class="iconify text-base shrink-0" data-icon="solar:tag-bold"></span>
                            <span>Tags</span>
                        </a>
                    </li>
                </ul>
            </li>
            <li class="sidebar-section-divider" aria-hidden="true"><div class="mx-4 my-3 border-t border-slate-200/80"></div><p class="sidebar-label px-4 pb-1 text-[9px] font-bold uppercase tracking-[.16em] text-slate-400">Configuration</p></li>
            <?php
            $settings_links = ['global' => 'General settings', 'social' => 'Social sign-in', 'captcha' => 'Bot protection', 'menus' => 'Navigation menus', 'features' => 'Feature highlights', 'seo' => 'Page SEO', 'robots' => 'Crawlers & consent'];
            $settings_open = $current_page === 'setting';
            $settings_current = is_string($_GET['tab'] ?? null) && isset($settings_links[$_GET['tab']]) ? $_GET['tab'] : 'global';
            ?>
            <li>
                <button type="button" aria-controls="sidebar-settings-submenu" aria-expanded="<?php echo $settings_open ? 'true' : 'false'; ?>" onclick="const open = this.getAttribute('aria-expanded') !== 'true'; this.setAttribute('aria-expanded', String(open)); document.getElementById('sidebar-settings-submenu').classList.toggle('hidden', !open); this.querySelector('[data-chevron]').classList.toggle('rotate-180', open);" class="w-full flex items-center justify-between gap-3 px-4 py-3 rounded-xl text-sm font-medium transition-all cursor-pointer <?php echo is_admin_active('setting', $current_page); ?>">
                    <span class="flex items-center gap-3.5"><span class="iconify text-xl shrink-0" data-icon="solar:settings-bold"></span><span class="sidebar-label">Portal Settings</span></span>
                    <span data-chevron class="iconify sidebar-label transition-transform <?php echo $settings_open ? 'rotate-180' : ''; ?>" data-icon="solar:alt-arrow-down-linear"></span>
                </button>
                <ul id="sidebar-settings-submenu" class="sidebar-submenu mt-1 ml-4 pl-3 border-l border-slate-200 space-y-1 <?php echo $settings_open ? '' : 'hidden'; ?>">
                    <?php foreach ($settings_links as $settings_key => $settings_label): $settings_active = $settings_open && $settings_current === $settings_key; ?>
                        <li><a href="<?php echo $base_url; ?>admin/setting?tab=<?php echo h($settings_key); ?>" <?php echo $settings_active ? 'aria-current="page"' : ''; ?> class="flex items-center px-3 py-2 rounded-lg text-xs font-medium transition-colors <?php echo $settings_active ? 'text-[#0066ff] bg-[#eff6ff] font-semibold' : 'text-slate-600 hover:text-[#0066ff] hover:bg-slate-50'; ?>"><?php echo h($settings_label); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </li>
        </ul>
    </nav>
    
    <!-- Collapsed footer actions -->
    <div class="border-t border-slate-100 pt-4 space-y-1.5">
        <a href="<?php echo $base_url; ?>" class="flex items-center gap-3.5 px-4 py-2.5 rounded-xl text-sm text-slate-500 hover:bg-slate-50 hover:text-slate-900 transition-colors font-medium">
            <span class="iconify text-xl shrink-0" data-icon="solar:shop-bold"></span>
            <span class="sidebar-label">Back to Site</span>
        </a>
        <a href="<?php echo $base_url; ?>auth/login?logout=1" class="flex items-center gap-3.5 px-4 py-2.5 rounded-xl text-sm text-red-500 hover:bg-red-50 hover:text-red-600 transition-colors font-bold">
            <span class="iconify text-xl shrink-0" data-icon="solar:logout-bold"></span>
            <span class="sidebar-label">Log Out</span>
        </a>
    </div>
</aside>

<!-- Content Container Offset Wrapper -->
<div id="admin-main-content" class="flex-grow flex flex-col min-h-screen lg:pl-64 transition-all duration-300">
    <!-- Top Header bar -->
    <header class="h-16 border-b border-slate-200/80 px-6 sm:px-10 flex items-center justify-between bg-white z-10 shrink-0">
        <div>
            <h2 class="font-heading font-extrabold text-sm sm:text-base text-[#0a0a0a] uppercase tracking-wider">Control Panel</h2>
        </div>
        
        <!-- Header Actions -->
        <div class="flex items-center gap-4">
            <!-- User Status Info -->
            <div class="flex items-center gap-3">
                <?php if (!empty($current_user['profile_image'])): ?>
                    <img src="<?php echo h($admin_avatar_src); ?>" class="w-9 h-9 rounded-full object-cover border-2 border-[#0066ff]/20" alt="Admin avatar" onerror="this.hidden=true;this.nextElementSibling.classList.remove('hidden')">
                    <div class="hidden w-9 h-9 rounded-full bg-[#eff6ff] text-[#0066ff] items-center justify-center border border-[#0066ff]/20"><span class="iconify text-xl" data-icon="solar:user-circle-bold"></span></div>
                <?php else: ?>
                    <div class="w-9 h-9 rounded-full bg-[#eff6ff] text-[#0066ff] flex items-center justify-center border border-[#0066ff]/20">
                        <span class="iconify text-xl" data-icon="solar:user-circle-bold"></span>
                    </div>
                <?php endif; ?>
                <div class="hidden sm:block text-left">
                    <div class="text-xs font-bold text-[#0a0a0a] leading-tight"><?php echo h($current_user['name']); ?></div>
                    <span class="text-[9px] text-slate-500 uppercase tracking-wider font-bold"><?php echo h(ucfirst($current_user['role'])); ?></span>
                </div>
            </div>
        </div>
    </header>

    <!-- Main inner section content wrapper -->
    <div class="flex-grow p-6 sm:p-10">
