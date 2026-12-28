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

$sidebar_tab = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : '';
$sidebar_groups = [
    'Overview' => [
        ['dashboard', 'Dashboard', 'widget-2'], ['analytics', 'Analytics', 'chart-2'],
    ],
    'Marketplace' => [
        ['services', 'Projects', 'box', [['services?section=projects&view=view', 'All projects', 'projects-view'], ['services?section=projects&view=add', 'Add projects', 'projects-add'], ['services?section=projects&view=edit', 'Edit projects', 'projects-edit'], ['services?section=categories&view=view', 'All categories', 'categories-view'], ['services?section=categories&view=add', 'Add categories', 'categories-add'], ['services?section=categories&view=edit', 'Edit categories', 'categories-edit'], ['services?section=stacks&view=view', 'All tech stacks', 'stacks-view'], ['services?section=stacks&view=add', 'Add tech stacks', 'stacks-add'], ['services?section=stacks&view=edit', 'Edit tech stacks', 'stacks-edit']]],
        ['service_quotes', 'Services & quotes', 'checklist', [
            ['service_quotes?tab=quotes', 'Quote requests', 'quotes'],
            ['service_quotes?tab=services', 'Service plans', 'services'],
        ]],
        ['cart', 'Shopping carts', 'cart', [
            ['cart?tab=carts', 'Active carts', 'carts'],
            ['cart?tab=orders', 'Placed orders', 'orders'],
            ['cart?tab=bank', 'Bank details', 'bank'],
            ['cart?tab=gateways', 'Payment gateways', 'gateways'],
            ['cart?tab=invoice', 'Invoice template', 'invoice'],
        ]],
        ['promotion', 'Promotions', 'ticket-sale', [
            ['promotion?tab=subscribers', 'Subscribers', 'subscribers'],
            ['promotion?tab=coupons', 'Promo codes', 'coupons'],
        ]],
        ['license_api', 'License API', 'key'],
    ],
    'People & learning' => [
        ['user', 'Users', 'users-group-rounded'], ['messages', 'Inquiries', 'letter'],
        ['support', 'Support tickets', 'chat-round-dots'],
        ['internship', 'Internships', 'square-academic-cap', [
            ['internship?tab=applications', 'Applications', 'applications'],
            ['internship?tab=positions', 'Manage positions', 'positions'],
        ]],
        ['learning', 'Learning', 'notebook', [
            ['learning?tab=applications', 'Applications', 'applications'],
            ['learning?tab=details', 'Credentials & LMS', 'details'],
            ['learning?tab=programs', 'Manage programs', 'programs'],
        ]],
    ],
    'Website content' => [
        ['blog', 'Blog', 'notebook-bookmark', [
            ['blog?tab=posts', 'All posts', 'posts'], ['blog-editor', 'Create post', 'editor'],
            ['blog?tab=categories', 'Categories', 'categories'], ['blog?tab=tags', 'Tags', 'tags'],
        ]],
        ['companies', 'Companies', 'buildings-2', [
            ['companies?tab=companies', 'Group companies', 'companies'],
            ['companies?tab=team', 'Founders & board', 'team'],
        ]],
        ['technologies', 'Technologies', 'code-square'],
        ['testimonials', 'Testimonials', 'star', [
            ['testimonials?tab=pending', 'Pending moderation', 'pending'],
            ['testimonials?tab=approved', 'Approved reviews', 'approved'],
        ]],
    ],
    'Administration' => [
        ['setting', 'Settings', 'settings', [
            ['setting?tab=global', 'General settings', 'global'], ['setting?tab=currency-tax', 'Currency & tax', 'currency-tax'], ['setting?tab=social', 'Social sign-in', 'social'],
            ['setting?tab=captcha', 'Bot protection', 'captcha'], ['setting?tab=menus', 'Navigation menus', 'menus'],
            ['setting?tab=features', 'Feature highlights', 'features'], ['setting?tab=seo', 'Page SEO', 'seo'],
            ['setting?tab=robots', 'Crawlers & consent', 'robots'],
            ['setting?tab=google-analytics', 'Google Analytics', 'google-analytics'],
            ['setting?tab=microsoft-clarity', 'Microsoft Clarity', 'microsoft-clarity'],
        ]],
        ['logs', 'Activity logs', 'history'], ['profile', 'My profile', 'user-circle'],
    ],
];
?>
<button type="button" id="admin-sidebar-backdrop" class="admin-sidebar-backdrop" aria-label="Close navigation" hidden></button>
<aside id="admin-sidebar" aria-label="Admin sidebar">
    <div class="branding-container">
        <a href="<?php echo h($base_url); ?>admin/dashboard" class="admin-brand" aria-label="Dameosai admin home">
            <span class="admin-brand-compact" aria-hidden="true">D</span>
            <span class="admin-brand-full">
                <?php if (!empty($logo_path)): ?>
                    <img src="<?php echo h($base_url . $logo_path); ?>" alt="<?php echo h($site_name ?? 'Dameosai'); ?>">
                <?php else: ?><span class="admin-brand-name">Dameosai<span>.</span></span><?php endif; ?>
                <span class="admin-brand-caption">ADMIN WORKSPACE</span>
            </span>
        </a>
        <button type="button" id="sidebar-toggle-btn" aria-controls="admin-sidebar-nav" aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar">
            <span id="sidebar-toggle-icon" class="iconify" data-icon="solar:sidebar-minimalistic-linear" aria-hidden="true"></span>
        </button>
    </div>
    <nav id="admin-sidebar-nav" aria-label="Administration">
        <?php foreach ($sidebar_groups as $group_label => $items): ?>
            <div class="admin-nav-group">
                <p class="admin-nav-heading sidebar-label"><?php echo h($group_label); ?></p>
                <ul>
                    <?php foreach ($items as $item):
                        [$route, $label, $icon] = $item;
                        $children = $item[3] ?? [];
                        $active = $current_page === $route || ($route === 'blog' && $current_page === 'blog-editor');
                        $active_tab = $sidebar_tab;
                        if ($route === 'services') {
                            $project_section = is_string($_GET['section'] ?? null) && in_array($_GET['section'], ['projects','categories','stacks'], true) ? $_GET['section'] : 'projects';
                            $project_view = is_string($_GET['view'] ?? null) && in_array($_GET['view'], ['view','add','edit'], true) ? $_GET['view'] : 'view';
                            $active_tab = $project_section . '-' . $project_view;
                        }
                        if ($route === 'blog') $active_tab = $current_page === 'blog-editor' ? 'editor' : (in_array($sidebar_tab, ['posts','categories','tags'], true) ? $sidebar_tab : 'posts');
                        if ($children && $route !== 'services' && $route !== 'blog' && !in_array($active_tab, array_column($children, 2), true)) $active_tab = $children[0][2];
                    ?>
                    <li>
                        <?php if ($children): ?>
                            <details class="admin-nav-disclosure" <?php echo $active ? 'open' : ''; ?>>
                                <summary class="admin-nav-link <?php echo $active ? 'is-active' : ''; ?>" title="<?php echo h($label); ?>">
                                    <span class="admin-nav-icon iconify" data-icon="solar:<?php echo h($icon); ?>-linear" aria-hidden="true"></span>
                                    <span class="sidebar-label"><?php echo h($label); ?></span>
                                    <span class="admin-nav-chevron sidebar-label iconify" data-icon="solar:alt-arrow-down-linear" aria-hidden="true"></span>
                                </summary>
                                <ul class="sidebar-submenu">
                                    <?php foreach ($children as [$child_route, $child_label, $child_tab]): $child_active = $active && $active_tab === $child_tab; ?>
                                        <li><a href="<?php echo h($base_url . 'admin/' . $child_route); ?>" <?php echo $child_active ? 'aria-current="page"' : ''; ?>><?php echo h($child_label); ?></a></li>
                                    <?php endforeach; ?>
                                </ul>
                            </details>
                        <?php else: ?>
                            <a href="<?php echo h($base_url . 'admin/' . $route); ?>" class="admin-nav-link <?php echo $active ? 'is-active' : ''; ?>" title="<?php echo h($label); ?>" <?php echo $active ? 'aria-current="page"' : ''; ?>>
                                <span class="admin-nav-icon iconify" data-icon="solar:<?php echo h($icon); ?>-linear" aria-hidden="true"></span><span class="sidebar-label"><?php echo h($label); ?></span>
                            </a>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </nav>
    <div class="admin-sidebar-footer">
        <a class="admin-nav-link" href="<?php echo h($base_url); ?>" title="View website"><span class="admin-nav-icon iconify" data-icon="solar:global-linear" aria-hidden="true"></span><span class="sidebar-label">View website</span><span class="sidebar-label admin-nav-chevron iconify" data-icon="solar:arrow-right-up-linear" aria-hidden="true"></span></a>
        <a class="admin-nav-link admin-signout" href="<?php echo h($base_url); ?>auth/login?logout=1" title="Sign out"><span class="admin-nav-icon iconify" data-icon="solar:logout-2-linear" aria-hidden="true"></span><span class="sidebar-label">Sign out</span></a>
    </div>
</aside>

<!-- Content Container Offset Wrapper -->
<div id="admin-main-content" class="flex-grow flex flex-col min-h-screen">
    <!-- Top Header bar -->
    <header class="h-16 border-b border-slate-200/80 px-6 sm:px-10 flex items-center justify-between bg-white z-10 shrink-0">
        <div class="flex items-center gap-3">
            <button type="button" id="admin-mobile-menu" aria-controls="admin-sidebar" aria-expanded="false" aria-label="Open navigation"><span class="iconify" data-icon="solar:hamburger-menu-linear" aria-hidden="true"></span></button>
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
