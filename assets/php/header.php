<?php
/**
 * Dameosai - Global Header Partial
 */
// Include database configuration on every page
require_once dirname(__DIR__, 2) . '/db/config.php';

// Fetch Google Analytics Measurement ID
$google_analytics_id = '';
try {
    $ga_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'google_analytics_id' LIMIT 1");
    $ga_stmt->execute();
    $google_analytics_id = $ga_stmt->fetchColumn() ?: '';
} catch (PDOException $e) {
    // Fail silently
}

// Calculate base URL relative to current script
if (!isset($base_url)) {
    $request_uri = $_SERVER['SCRIPT_NAME'];
    $base_url = "./";
    if (strpos($request_uri, '/auth/') !== false || strpos($request_uri, '/admin/') !== false || strpos($request_uri, '/policies/') !== false) {
        $base_url = "../";
    }
}

// Fetch header navigation links from database
$header_menus = [];
if (isset($pdo)) {
    try {
        $header_menus = $pdo->query("SELECT * FROM navigation_menus WHERE position = 'header' ORDER BY sort_order ASC, id ASC")->fetchAll();
    } catch (PDOException $e) {
        // Fail silently
    }
}
if (empty($header_menus)) {
    $header_menus = [
        ['label' => 'Home', 'url' => 'index'],
        ['label' => 'Services', 'url' => 'services'],
        ['label' => 'Projects', 'url' => 'projects'],
        ['label' => 'Internship', 'url' => 'internship'],
        ['label' => 'About Us', 'url' => 'about'],
        ['label' => 'Blog', 'url' => 'blog'],
        ['label' => 'Contact', 'url' => 'contact']
    ];
}

// Active navigation helper
$current_page = basename($_SERVER['SCRIPT_NAME'], '.php');
function is_active($page, $current_page) {
    return $current_page === $page ? 'text-indigo-600 dark:text-violet-400 font-semibold' : 'text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-violet-400 font-medium';
}

// Fetch Page-Specific SEO Metadata & Favicon
$seo_title = "";
$seo_keywords = "laravel, react, flutter, mobile apps";
$seo_description = "Modern software engineering and premium digital products store.";
$seo_robots = "index, follow";
$favicon_path = "assets/logo/favicon.png";
$site_name = "Dameosai";

try {
    // 1. Fetch site settings
    $settings_stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $settings_hash = $settings_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    $site_name = $settings_hash['site_name'] ?? 'Dameosai';
    $favicon_path = $settings_hash['favicon_path'] ?? 'assets/logo/favicon.png';

    // 2. Fetch page meta
    $meta_stmt = $pdo->prepare("SELECT * FROM page_meta WHERE page_name = ? LIMIT 1");
    $meta_stmt->execute([$current_page]);
    $page_seo = $meta_stmt->fetch();
    
    if ($page_seo) {
        $seo_title = $page_seo['title'];
        $seo_keywords = $page_seo['keywords'] ?: $seo_keywords;
        $seo_description = $page_seo['description'] ?: $seo_description;
        $seo_robots = $page_seo['robots'] ?: $seo_robots;
    } else {
        $seo_title = isset($page_title) ? $page_title . " - " . $site_name : $site_name . " - Software House & Premium Code Shop";
    }
} catch (PDOException $e) {
    $seo_title = isset($page_title) ? $page_title . " - Dameosai" : "Dameosai - Software House & Premium Code Shop";
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="<?php echo h($seo_description); ?>" />
    <meta name="keywords" content="<?php echo h($seo_keywords); ?>" />
    <meta name="robots" content="<?php echo h($seo_robots); ?>" />
    <link rel="icon" type="image/png" href="<?php echo $base_url . h($favicon_path); ?>" />
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&family=Montserrat:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
      tailwind.config = {
        darkMode: ['class', '[data-theme="dark"]'],
      }
    </script>
    <script>
      (function() {
        const savedTheme = localStorage.getItem("dameosai_theme") || "light";
        document.documentElement.setAttribute("data-theme", savedTheme);
        if (savedTheme === "dark") {
          document.documentElement.classList.add("dark");
        } else {
          document.documentElement.classList.remove("dark");
        }
      })();
    </script>
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/style.css?v=<?php echo filemtime(dirname(__DIR__, 2) . '/assets/css/style.css'); ?>" />
    
    <!-- Iconify Icons -->
    <script src="https://code.iconify.design/iconify-icon/1.0.8/iconify-icon.min.js"></script>
    <script src="https://code.iconify.design/3/3.1.0/iconify.min.js"></script>

    <!-- Global Variables for Javascript -->
    <script>
        window.baseUrl = "<?php echo $base_url; ?>";
        window.siteUrl = "<?php echo $_ENV['SITE_URL'] ?? 'https://dameosai.com/'; ?>";
        window.isLoggedIn = <?php echo $current_user ? 'true' : 'false'; ?>;
    </script>

    <title><?php echo h($seo_title); ?></title>
    
    <?php if (!empty($google_analytics_id)): ?>
    <!-- Google tag (gtag.js) & Consent Mode Setup -->
    <script>
      window.dataLayer = window.dataLayer || [];
      function gtag(){dataLayer.push(arguments);}
      
      // Load saved consent settings or establish defaults
      var savedConsent = localStorage.getItem('dameosai_consent_mode');
      if (savedConsent) {
        try {
          var consentObj = JSON.parse(savedConsent);
          gtag('consent', 'default', consentObj);
        } catch (e) {
          // If parsing fails, fall back to defaults
          localStorage.removeItem('dameosai_consent_mode');
        }
      }
      
      // If no saved consent exists, define region-scoped defaults
      if (!localStorage.getItem('dameosai_consent_mode')) {
        // Set default consent state for all users
        gtag('consent', 'default', {
          'ad_storage': 'granted',
          'analytics_storage': 'granted',
          'ad_user_data': 'granted',
          'ad_personalization': 'granted',
          'functionality_storage': 'granted',
          'personalization_storage': 'granted',
          'security_storage': 'granted'
        });

        // Override default consent state for EEA regions + UK + Switzerland
        gtag('consent', 'default', {
          'ad_storage': 'denied',
          'analytics_storage': 'denied',
          'ad_user_data': 'denied',
          'ad_personalization': 'denied',
          'region': ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'GB', 'CH', 'NO', 'IS', 'LI']
        });
      }
    </script>
    <script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo h($google_analytics_id); ?>"></script>
    <script>
      gtag('js', new Date());
      gtag('config', '<?php echo h($google_analytics_id); ?>');
    </script>
    <?php endif; ?>
    <link href="https://unpkg.com/aos@2.3.4/dist/aos.css" rel="stylesheet">
</head>
<body class="bg-white text-[#1d1d1f] font-sans min-h-screen flex flex-col transition-colors duration-300">

    <!-- Skeleton Loading Overlay -->
    <div id="preloader" class="fixed inset-0 z-[9999] bg-white dark:bg-zinc-950 transition-opacity duration-300 overflow-hidden">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-4 space-y-10 animate-pulse">
        <!-- Skeleton Header -->
        <div class="flex items-center justify-between h-12">
          <div class="h-7 w-28 bg-slate-200 dark:bg-zinc-800 rounded-lg"></div>
          <div class="hidden md:flex items-center gap-6 bg-slate-100 dark:bg-zinc-900 px-6 py-2.5 rounded-full">
            <div class="h-3 w-12 bg-slate-200 dark:bg-zinc-800 rounded-full"></div>
            <div class="h-3 w-14 bg-slate-200 dark:bg-zinc-800 rounded-full"></div>
            <div class="h-3 w-14 bg-slate-200 dark:bg-zinc-800 rounded-full"></div>
            <div class="h-3 w-12 bg-slate-200 dark:bg-zinc-800 rounded-full"></div>
          </div>
          <div class="h-9 w-28 bg-blue-100 dark:bg-zinc-800 rounded-full"></div>
        </div>
        <!-- Skeleton Hero -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 items-center pt-6">
          <div class="lg:col-span-6 space-y-5">
            <div class="h-6 w-44 bg-blue-50 dark:bg-zinc-800 rounded-full"></div>
            <div class="h-12 w-full bg-slate-200 dark:bg-zinc-800 rounded-2xl"></div>
            <div class="h-12 w-4/5 bg-slate-200 dark:bg-zinc-800 rounded-2xl"></div>
            <div class="h-4 w-3/4 bg-slate-100 dark:bg-zinc-900 rounded-full"></div>
            <div class="h-12 w-72 bg-slate-200 dark:bg-zinc-800 rounded-full mt-4"></div>
          </div>
          <div class="lg:col-span-6">
            <div class="h-80 w-full bg-blue-50/80 dark:bg-zinc-900 rounded-3xl"></div>
          </div>
        </div>
        <!-- Skeleton Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 pt-4">
          <div class="h-44 bg-slate-100 dark:bg-zinc-900 rounded-3xl"></div>
          <div class="h-44 bg-slate-100 dark:bg-zinc-900 rounded-3xl"></div>
          <div class="h-44 bg-slate-100 dark:bg-zinc-900 rounded-3xl"></div>
        </div>
      </div>
    </div>
    <script>
      window.addEventListener('load', function() {
        const loader = document.getElementById('preloader');
        if (loader) {
          loader.style.opacity = '0';
          setTimeout(() => {
            loader.style.display = 'none';
          }, 300);
        }
      });
    </script>

    <!-- Global Nav (Clean Light-First SaaS Header) -->
    <div class="sticky top-0 z-50 bg-white/90 dark:bg-zinc-950/90 backdrop-blur-md text-slate-700 dark:text-slate-300 h-16 flex items-center border-b border-slate-200/70 dark:border-zinc-800">
        <div class="max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 flex items-center justify-between">
            <!-- Left: Brand Logo -->
            <a href="<?php echo $base_url; ?>" class="flex items-center gap-2 font-display text-base font-extrabold text-slate-900 dark:text-white tracking-tight active-scale">
                <span class="w-7 h-7 rounded-lg bg-gradient-to-br from-indigo-600 to-violet-600 text-white flex items-center justify-center text-xs font-black shadow-sm">D</span>
                <span>Dameosai</span>
            </a>

            <!-- Center: Pill Nav (Desktop) -->
            <nav class="hidden md:flex items-center space-x-6 text-[13px] font-medium text-slate-600 dark:text-slate-300 bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 rounded-full px-6 py-2 shadow-sm">
                <?php foreach ($header_menus as $menu): ?>
                    <?php 
                    $target_url = $base_url . $menu['url'];
                    if (strpos($menu['url'], 'http://') === 0 || strpos($menu['url'], 'https://') === 0) {
                        $target_url = $menu['url'];
                    }
                    ?>
                    <a href="<?php echo h($target_url); ?>" class="hover:text-slate-900 dark:hover:text-white transition-colors <?php echo $current_page === $menu['url'] ? 'text-slate-900 dark:text-white font-semibold' : ''; ?>"><?php echo h($menu['label']); ?></a>
                <?php endforeach; ?>
            </nav>

            <!-- Right: Actions -->
            <div class="flex items-center gap-4 text-slate-500 dark:text-slate-400 text-[14px]">
                <!-- Favorites button -->
                <button class="hover:text-slate-900 dark:hover:text-white transition-colors relative active-scale" id="wishlist-open-btn" aria-label="Favorites list">
                    <span class="iconify text-lg" data-icon="solar:heart-bold"></span>
                    <span class="wishlist-count absolute -top-1.5 -right-1.5 bg-indigo-600 text-white text-[9px] font-bold w-4 h-4 flex items-center justify-center rounded-full border border-white dark:border-zinc-950" style="display: none;">0</span>
                </button>

                <!-- Cart button -->
                <button class="hover:text-white transition-colors relative active-scale" id="cart-open-btn" aria-label="Shopping Cart">
                    <span class="iconify text-lg" data-icon="solar:bag-bold"></span>
                    <span class="cart-count absolute -top-1.5 -right-1.5 bg-[#0066cc] text-white text-[9px] font-bold w-4 h-4 flex items-center justify-center rounded-full border border-black" style="display: none;">0</span>
                </button>

                <!-- User Account Dropdown -->
                <div class="account-dropdown-wrapper relative inline-block">
                    <?php if ($current_user): ?>
                        <button class="account-avatar-btn flex items-center justify-center rounded-full hover:ring-1 hover:ring-[#0066cc] transition-all focus:outline-none" id="account-dropdown-btn">
                            <?php if ($current_user['profile_image']): ?>
                                <img src="<?php echo $base_url . $current_user['profile_image']; ?>" class="w-6 h-6 rounded-full object-cover" alt="Profile">
                            <?php else: ?>
                                <img src="<?php echo $base_url; ?>assets/images/default_avatar.png" class="w-6 h-6 rounded-full object-cover" alt="Profile">
                            <?php endif; ?>
                        </button>
                        <!-- Logged-in Menu -->
                        <div class="absolute right-0 mt-2 w-52 bg-white border border-slate-200 rounded-xl shadow-xl z-50 py-1 hidden" id="account-dropdown-menu">
                            <div class="px-4 py-2 border-b border-slate-100 text-xs text-slate-800">
                                <div class="flex items-center justify-between gap-1.5">
                                    <strong class="font-bold text-slate-900 truncate text-left"><?php echo h($current_user['name']); ?></strong>
                                    <span class="px-1.5 py-0.2 text-[8px] font-bold uppercase rounded bg-indigo-50 text-indigo-600 border border-indigo-150 shrink-0"><?php echo h($current_user['role']); ?></span>
                                </div>
                                <span class="text-slate-500 truncate block mt-0.5 text-left"><?php echo h($current_user['email']); ?></span>
                            </div>
                            <div class="p-1 space-y-0.5">
                                <a href="<?php echo $base_url; ?>profile" class="flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium text-slate-700 hover:bg-slate-50">
                                    <span class="iconify" data-icon="solar:user-bold"></span> My Profile
                                </a>
                                <a href="<?php echo $base_url; ?>setting" class="flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium text-slate-700 hover:bg-slate-50">
                                    <span class="iconify" data-icon="solar:settings-bold"></span> Settings
                                </a>
                                <a href="<?php echo $base_url; ?>track-order" class="flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium text-slate-700 hover:bg-slate-50">
                                    <span class="iconify" data-icon="solar:clipboard-list-bold"></span> Track Order
                                </a>
                                <?php if ($current_user['role'] === 'admin'): ?>
                                    <a href="<?php echo $base_url; ?>admin/dashboard" class="flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium text-[#0066cc] hover:bg-[#0066cc]/5">
                                        <span class="iconify" data-icon="solar:key-bold"></span> Admin Panel
                                    </a>
                                <?php endif; ?>
                                <a href="<?php echo $base_url; ?>auth/login?logout=1" class="w-full flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium text-red-500 hover:bg-red-50 text-left">
                                    <span class="iconify" data-icon="solar:logout-bold"></span> Log Out
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <button class="account-avatar-btn hover:text-white transition-colors active-scale" id="account-dropdown-btn">
                            <span class="iconify text-lg" data-icon="solar:user-bold"></span>
                        </button>
                        <!-- Guest Menu -->
                        <div class="absolute right-0 mt-2 w-52 bg-white border border-slate-200 rounded-xl shadow-xl z-50 py-1 hidden" id="account-dropdown-menu">
                            <div class="px-4 py-2 border-b border-slate-100 text-xs text-slate-800">
                                <strong class="font-bold text-slate-900 block text-left">Welcome Guest</strong>
                                <span class="text-slate-500 block mt-0.5 text-left">Explore Premium Code</span>
                            </div>
                            <div class="p-1">
                                <a href="<?php echo $base_url; ?>auth/login" class="flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium text-[#0066cc] hover:bg-[#0066cc]/5">
                                    <span class="iconify" data-icon="solar:login-bold"></span> Sign In / Signup
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Hamburger menu (Mobile) -->
                <button class="md:hidden hover:text-white transition-colors mobile-menu-btn active-scale" aria-label="Mobile Navigation Menu">
                    <span class="iconify text-xl" data-icon="solar:hamburger-menu-linear"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Frosted Sub Nav (Sticks at top-11 / 44px) -->
    <div class="sticky top-11 z-40 bg-[#f5f5f7]/80 backdrop-blur-md border-b border-[#e0e0e0] h-[52px] flex items-center">
        <div class="max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 flex items-center justify-between">
            <!-- Left: Current Category Name -->
            <span class="font-display text-[21px] font-semibold text-[#1d1d1f] tracking-tight">
                <?php
                if ($current_page === 'index') echo 'Dameosai';
                elseif ($current_page === 'about') echo 'About Us';
                elseif ($current_page === 'services') echo 'Services';
                elseif ($current_page === 'projects') echo 'Projects';
                elseif ($current_page === 'internship') echo 'Internships';
                elseif ($current_page === 'learning') echo 'Learning';
                elseif ($current_page === 'contact') echo 'Contact';
                else echo 'Dameosai';
                ?>
            </span>

            <!-- Right: Sub-nav actions / CTA -->
            <div class="flex items-center gap-4 text-slate-650 text-xs">
                <?php if ($current_page === 'services'): ?>
                    <button onclick="openQuoteModal()" class="bg-[#0066cc] hover:bg-[#0071e3] text-white text-xs font-medium py-1.5 px-3 rounded-full transition-all active-scale">Get Quote</button>
                <?php elseif ($current_page === 'learning'): ?>
                    <button onclick="openApplyModal('Web Development')" class="bg-[#0066cc] hover:bg-[#0071e3] text-white text-xs font-medium py-1.5 px-3 rounded-full transition-all active-scale">Apply Now</button>
                <?php elseif ($current_page === 'internship'): ?>
                    <a href="#positions" class="bg-[#0066cc] hover:bg-[#0071e3] text-white text-xs font-medium py-1.5 px-3 rounded-full transition-all active-scale text-center">View Openings</a>
                <?php else: ?>
                    <a href="<?php echo $base_url; ?>contact" class="bg-[#0066cc] hover:bg-[#0071e3] text-white text-xs font-medium py-1.5 px-3 rounded-full transition-all active-scale text-center">Connect</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Mobile Navigation Menu Dropdown (under frosted bar) -->
    <div class="md:hidden nav-menu hidden border-b border-[#e0e0e0] bg-[#f5f5f7]/95 backdrop-blur-md px-4 py-3 space-y-2 z-30 sticky top-[96px]">
        <?php foreach ($header_menus as $menu): ?>
            <?php 
            $target_url = $base_url . $menu['url'];
            if (strpos($menu['url'], 'http://') === 0 || strpos($menu['url'], 'https://') === 0) {
                $target_url = $menu['url'];
            }
            ?>
            <a href="<?php echo h($target_url); ?>" class="block px-3 py-2 rounded-lg text-sm font-medium hover:bg-white text-slate-700"><?php echo h($menu['label']); ?></a>
        <?php endforeach; ?>
    </div>
    </header>

    <!-- Side Drawers Overlay backdrop -->
    <div id="drawer-overlay" class="drawer-overlay fixed inset-0 bg-slate-950/40 backdrop-blur-sm z-40 hidden transition-opacity duration-300"></div>

    <!-- Favorite side-drawer -->
    <div id="wishlist-drawer" class="drawer fixed top-0 right-0 h-full w-full max-w-sm bg-white dark:bg-[#151D30] z-50 border-l border-slate-200 dark:border-slate-850 shadow-2xl translate-x-full flex flex-col">
        <div class="p-5 border-b border-slate-200/50 dark:border-slate-800/50 flex items-center justify-between">
            <h3 class="font-heading font-bold text-lg text-slate-900 dark:text-white flex items-center gap-2"><span class="iconify text-violet-500" data-icon="solar:heart-bold"></span> Favorites</h3>
            <button class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800/80 transition-colors" id="wishlist-close-btn"><span class="iconify text-xl" data-icon="material-symbols:close"></span></button>
        </div>
        <div class="flex-grow overflow-y-auto p-4 space-y-3" id="wishlist-drawer-items">
            <!-- Dynamically populated via JS -->
            <div class="text-center py-12 space-y-3">
                <span class="iconify text-slate-300 dark:text-slate-600 text-5xl mx-auto block" data-icon="solar:heart-linear"></span>
                <p class="text-sm text-slate-400 dark:text-slate-500">No favorite projects yet.</p>
            </div>
        </div>
    </div>

    <!-- Shopping Cart side-drawer -->
    <div id="cart-drawer" class="drawer fixed top-0 right-0 h-full w-full max-w-sm bg-white dark:bg-[#151D30] z-50 border-l border-slate-200 dark:border-slate-850 shadow-2xl translate-x-full flex flex-col">
        <div class="p-5 border-b border-slate-200/50 dark:border-slate-800/50 flex items-center justify-between">
            <h3 class="font-heading font-bold text-lg text-slate-900 dark:text-white flex items-center gap-2"><span class="iconify text-indigo-600" data-icon="solar:bag-bold"></span> Shopping Cart</h3>
            <button class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800/80 transition-colors" id="cart-close-btn"><span class="iconify text-xl" data-icon="material-symbols:close"></span></button>
        </div>
        <div class="flex-grow overflow-y-auto p-4 space-y-3" id="cart-drawer-items">
            <!-- Dynamically populated via JS -->
            <div class="text-center py-12 space-y-3">
                <span class="iconify text-slate-300 dark:text-slate-600 text-5xl mx-auto block" data-icon="solar:bag-linear"></span>
                <p class="text-sm text-slate-400 dark:text-slate-500">Your cart is empty.</p>
            </div>
        </div>
        <div class="p-5 border-t border-slate-200/50 dark:border-slate-800/50 space-y-4 bg-slate-50/50 dark:bg-[#0B0F19]/40 shrink-0">
            <div class="space-y-2 text-sm font-bold text-slate-700 dark:text-slate-300">
                <div class="flex justify-between items-center">
                    <span>Subtotal:</span>
                    <span id="cart-subtotal" class="font-heading text-base text-slate-900 dark:text-white">Rs. 0</span>
                </div>
                <div id="cart-drawer-discount-row" class="flex justify-between items-center text-emerald-600 dark:text-emerald-400 hidden">
                    <span>Discount (<span id="cart-drawer-discount-percent">0</span>%):</span>
                    <span>-<span id="cart-drawer-discount-amount">Rs. 0</span></span>
                </div>
                <div id="cart-drawer-grand-total-row" class="flex justify-between items-center text-indigo-600 dark:text-violet-400 border-t border-slate-200/20 dark:border-slate-800/20 pt-2 hidden">
                    <span>Grand Total:</span>
                    <span id="cart-drawer-grand-total" class="font-heading text-base">Rs. 0</span>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <a href="<?php echo $base_url; ?>cart" class="btn-secondary w-full text-xs font-semibold py-3 flex items-center justify-center">View Cart</a>
                <button onclick="mockCheckout()" class="btn-primary w-full text-xs font-semibold py-3 flex items-center justify-center">Checkout</button>
            </div>
        </div>
    </div>

    <!-- Checkout Login Prompt Modal -->
    <div id="checkout-auth-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[999] items-center justify-center hidden p-4">
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-sm w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
            <!-- Close icon button -->
            <button type="button" onclick="closeCheckoutAuthModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
                <span class="iconify text-xl" data-icon="material-symbols:close"></span>
            </button>
            
            <div class="space-y-4">
                <!-- User Lock icon -->
                <div class="w-16 h-16 bg-indigo-50 dark:bg-indigo-950/20 text-[#0066cc] dark:text-[#2997ff] rounded-full flex items-center justify-center text-3xl mx-auto border border-indigo-100 dark:border-indigo-900/50">
                    <span class="iconify" data-icon="solar:lock-keyhole-bold"></span>
                </div>
                
                <div class="space-y-2">
                    <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Authentication Required</h3>
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                        Please log in or create a new account to complete your checkout and retrieve your digital licenses.
                    </p>
                </div>
            </div>
            
            <div class="flex flex-col gap-3 pt-2">
                <a href="<?php echo $base_url; ?>auth/login" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-bold py-3 rounded-xl text-xs text-center shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors active-scale">Sign In</a>
                <a href="<?php echo $base_url; ?>auth/register" class="bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-750 text-slate-700 dark:text-slate-350 font-bold py-3 rounded-xl text-xs text-center cursor-pointer transition-colors active-scale">Create Account</a>
            </div>
        </div>
    </div>

    <script>
    function openCheckoutAuthModal() {
        const modal = document.getElementById('checkout-auth-modal');
        if (modal) {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }
    }

    function closeCheckoutAuthModal() {
        const modal = document.getElementById('checkout-auth-modal');
        if (modal) {
            modal.classList.remove('flex');
            modal.classList.add('hidden');
        }
    }

    function mockCheckout() {
        if (window.isLoggedIn) {
            window.location.href = window.baseUrl + 'checkout';
        } else {
            openCheckoutAuthModal();
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const modal = document.getElementById('checkout-auth-modal');
        if (modal) {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    closeCheckoutAuthModal();
                }
            });
        }
    });
    </script>