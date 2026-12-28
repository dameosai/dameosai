<?php
/**
 * Dameosai - Global Header Partial
 */
// Include database configuration on every page
require_once dirname(__DIR__, 2) . '/db/config.php';

// Reuse loaded settings; only validated provider IDs reach script contexts.
$google_analytics_id = (string)($global_settings['google_analytics_id'] ?? '');
if (!preg_match('/^G-[A-Z0-9]{4,32}$/D', $google_analytics_id)) $google_analytics_id = '';
$microsoft_clarity_id = (string)($global_settings['microsoft_clarity_id'] ?? '');
if (!preg_match('/^[a-z0-9]{4,32}$/D', $microsoft_clarity_id)) $microsoft_clarity_id = '';

// Resolve app root so moved pages and clean routes use correct asset/link paths.
if (!isset($base_url)) {
    $base_url = app_base_url();
}
$profile_avatar_value = trim((string)($current_user['profile_image'] ?? ''));
$profile_avatar_is_remote = filter_var($profile_avatar_value, FILTER_VALIDATE_URL) && strtolower((string)parse_url($profile_avatar_value, PHP_URL_SCHEME)) === 'https';
$profile_avatar_src = $profile_avatar_is_remote
    ? $profile_avatar_value
    : $base_url . implode('/', array_map('rawurlencode', explode('/', ltrim(str_replace('\\', '/', $profile_avatar_value), '/'))));

// Fetch header navigation links from database
$header_menus = [];
if (isset($pdo)) {
    try {
        $header_menus = $pdo->query("SELECT * FROM navigation_menus WHERE position = 'header' ORDER BY sort_order ASC, id ASC")->fetchAll();
    } catch (PDOException $e) {
        // Fail silently
    }
}

// Active navigation helper
$current_page = basename($_SERVER['SCRIPT_NAME'], '.php');
function is_active($page, $current_page) {
    return $current_page === $page ? 'text-indigo-600 font-semibold' : 'text-slate-600 hover:text-indigo-600 font-medium';
}

// Fetch Page-Specific SEO Metadata & Favicon
$seo_title = "";
$seo_keywords = "laravel, react, flutter, mobile apps";
$seo_description = "Modern software engineering and premium digital products store.";
$seo_robots = "index, follow";
$favicon_path = "";
$site_name = "Dameosai";

try {
    // 1. Fetch site settings
    $settings_stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $settings_hash = $settings_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    $site_name = $settings_hash['site_name'] ?? 'Dameosai';
    $favicon_path = $settings_hash['favicon_path'] ?? '';
    $logo_path = $settings_hash['logo_path'] ?? '';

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

$seo_canonical = '';
$seo_og_image = '';
if (!empty($custom_seo) && is_array($custom_seo)) {
    if (!empty($custom_seo['title'])) $seo_title = $custom_seo['title'];
    if (!empty($custom_seo['description'])) $seo_description = $custom_seo['description'];
    if (!empty($custom_seo['keywords'])) $seo_keywords = $custom_seo['keywords'];
    if (!empty($custom_seo['robots'])) $seo_robots = $custom_seo['robots'];
    if (!empty($custom_seo['canonical'])) $seo_canonical = $custom_seo['canonical'];
    if (!empty($custom_seo['og_image'])) $seo_og_image = $custom_seo['og_image'];
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="theme-color" content="#ffffff" />
    <meta name="description" content="<?php echo h($seo_description); ?>" />
    <meta name="keywords" content="<?php echo h($seo_keywords); ?>" />
    <meta name="robots" content="<?php echo h($seo_robots); ?>" />
    <?php
    $bing_verify_code = '';
    $bing_xml_path = dirname(__DIR__, 2) . '/BingSiteAuth.xml';
    if (is_file($bing_xml_path)) {
        $bing_xml = @file_get_contents($bing_xml_path);
        if ($bing_xml && preg_match('/<user>\s*([A-Za-z0-9]+)\s*<\/user>/', $bing_xml, $bm)) {
            $bing_verify_code = $bm[1];
        }
    }
    if ($bing_verify_code !== ''):
    ?>
    <meta name="msvalidate.01" content="<?php echo h($bing_verify_code); ?>" />
    <?php endif; ?>
    <?php if (!empty($seo_canonical)): ?>
    <link rel="canonical" href="<?php echo h($seo_canonical); ?>" />
    <?php endif; ?>
    <meta property="og:title" content="<?php echo h($seo_title); ?>" />
    <meta property="og:description" content="<?php echo h($seo_description); ?>" />
    <?php if (!empty($seo_og_image)): ?>
    <meta property="og:image" content="<?php echo h($seo_og_image); ?>" />
    <?php endif; ?>
    <?php if (!empty($favicon_path)): ?>
    <link rel="icon" type="image/png" href="<?php echo $base_url . h($favicon_path); ?>" />
    <?php endif; ?>
    
    <!-- Sreda Font (CDNFonts) & Google Fonts Fallback -->
    <link href="https://fonts.cdnfonts.com/css/sreda" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Roboto+Slab:wght@300;400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
      tailwind.config = {
        darkMode: ['class', '[data-theme="dark"]'],
        theme: {
          extend: {
            fontFamily: {
              sans: ['Sreda', 'Roboto Slab', 'Inter', 'sans-serif'],
              display: ['Sreda', 'Roboto Slab', 'Inter', 'sans-serif'],
              text: ['Sreda', 'Roboto Slab', 'Inter', 'sans-serif'],
            }
          }
        }
      }
    </script>
    <script>
      (function() {
        document.documentElement.setAttribute("data-theme", "light");
        document.documentElement.classList.remove("dark");
        try { localStorage.setItem("dameosai_theme", "light"); } catch (error) { /* Storage may be disabled. */ }
      })();
    </script>
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/style.css?v=<?php echo filemtime(dirname(__DIR__, 2) . '/assets/css/style.css'); ?>" />
    
    <!-- Iconify Icons -->
    <script src="https://code.iconify.design/iconify-icon/1.0.8/iconify-icon.min.js"></script>
    <script src="https://code.iconify.design/3/3.1.0/iconify.min.js"></script>

    <!-- Global Variables for Javascript -->
    <script>
        window.baseUrl = <?php echo json_encode($base_url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        window.siteUrl = <?php echo json_encode($_ENV['SITE_URL'] ?? 'https://dameosai.com/', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        window.isLoggedIn = <?php echo $current_user ? 'true' : 'false'; ?>;
    </script>

    <title><?php echo h($seo_title); ?></title>
    
    <?php if (!empty($google_analytics_id)): ?>
    <!-- Google tag (gtag.js) & Consent Mode Setup -->
    <script>
      window.dataLayer = window.dataLayer || [];
      function gtag(){dataLayer.push(arguments);}
      
      // Optional measurement and marketing remain disabled until the visitor opts in.
      gtag('consent', 'default', {
        'ad_storage': 'denied',
        'analytics_storage': 'denied',
        'ad_user_data': 'denied',
        'ad_personalization': 'denied',
        'functionality_storage': 'granted',
        'personalization_storage': 'denied',
        'security_storage': 'granted'
      });
    </script>
    <script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo h($google_analytics_id); ?>"></script>
    <script>
      gtag('js', new Date());
      gtag('config', <?php echo json_encode($google_analytics_id); ?>);
      window.dameosaiAnalyticsConfigured = true;
    </script>
    <?php endif; ?>
    <script type="text/javascript">
        (function(c,l,a,r,i,t,y){
            c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
            t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
            y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
        })(window, document, "clarity", "script", "100akgwotys");
    </script>
    <script>
    window.dameosaiClarityConsent = function(choice) {
        if (!window.clarity) return;
        const granted = choice && choice.analytics_storage === 'granted';
        window.clarity('consentv2', {
            analytics_Storage: granted ? 'granted' : 'denied',
            ad_Storage: choice && choice.ad_storage === 'granted' ? 'granted' : 'denied'
        });
    };
    </script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css">
    <script src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
    <script defer src="<?php echo $base_url; ?>assets/js/page-motion.js?v=<?php echo filemtime(dirname(__DIR__, 2) . '/assets/js/page-motion.js'); ?>"></script>
    <noscript><style>.site-loading-skeleton{display:none!important}[data-aos]{opacity:1!important;transform:none!important}</style></noscript>
</head>
<body class="bg-white text-[#0a0a0a] font-sans min-h-screen flex flex-col">
    <div class="site-loading-skeleton" aria-hidden="true"><span></span></div>
    <a class="site-skip-link" href="#main-content">Skip to content</a>

    <!-- Global Nav (Clean Light-First SaaS Header) -->
    <header class="site-global-header <?php echo $current_page === 'index' ? 'site-global-header-home' : 'sticky top-3'; ?> z-50 text-slate-700 flex items-center px-4 sm:px-6 lg:px-8">
        <div class="site-header-shell max-w-7xl mx-auto w-full px-5 sm:px-7 lg:px-8 flex items-center justify-between">
            <!-- Left: Brand Logo -->
            <a href="<?php echo h(localized_app_url()); ?>" aria-label="<?php echo h($site_name); ?> home" class="flex items-center gap-2 font-display text-base font-extrabold text-[#0a0a0a] tracking-tight active-scale">
                <?php if (!empty($logo_path)): ?>
                    <img src="<?php echo $base_url . h($logo_path); ?>" alt="<?php echo h($site_name); ?>" class="h-8 w-auto object-contain">
                <?php else: ?>
                    <span class="w-7 h-7 rounded-lg bg-[#0066ff] text-white flex items-center justify-center text-xs font-black shadow-sm">D</span>
                    <span><?php echo h($site_name); ?></span>
                <?php endif; ?>
            </a>

            <!-- Center: Pill Nav (Desktop) -->
            <nav class="desktop-site-nav hidden md:flex items-center space-x-6 text-[13px] font-medium text-slate-600 px-6 py-2" aria-label="Main navigation">
                <?php foreach ($header_menus as $menu): ?>
                    <?php 
                    $target_url = localized_app_url($menu['url']);
                    if (strpos($menu['url'], 'http://') === 0 || strpos($menu['url'], 'https://') === 0) {
                        $target_url = $menu['url'];
                    }
                    ?>
                    <a href="<?php echo h($target_url); ?>" <?php echo $current_page === $menu['url'] ? 'aria-current="page"' : ''; ?> class="hover:text-[#0066ff] transition-colors <?php echo $current_page === $menu['url'] ? 'text-[#0066ff] font-semibold' : ''; ?>"><?php echo h($menu['label']); ?></a>
                <?php endforeach; ?>
            </nav>

            <!-- Right: Actions -->
            <div class="flex items-center gap-4 text-slate-600 text-[14px]">
                <!-- Favorites button -->
                <button class="hover:text-[#0066ff] transition-colors relative active-scale cursor-pointer" id="wishlist-open-btn" aria-label="Favorites list">
                    <span class="iconify text-lg" data-icon="solar:heart-bold"></span>
                    <span class="wishlist-count absolute -top-1.5 -right-1.5 bg-[#0066ff] text-white text-[9px] font-bold w-4 h-4 flex items-center justify-center rounded-full border border-white" style="display: none;">0</span>
                </button>

                <!-- Cart button -->
                <button class="hover:text-[#0066ff] transition-colors relative active-scale cursor-pointer" id="cart-open-btn" aria-label="Shopping Cart">
                    <span class="iconify text-lg" data-icon="solar:bag-bold"></span>
                    <span class="cart-count absolute -top-1.5 -right-1.5 bg-[#0066ff] text-white text-[9px] font-bold w-4 h-4 flex items-center justify-center rounded-full border border-white" style="display: none;">0</span>
                </button>

                <!-- User Account Dropdown -->
                <div class="account-dropdown-wrapper relative inline-block">
                    <?php if ($current_user): ?>
                        <button type="button" aria-label="Account menu" aria-expanded="false" aria-controls="account-dropdown-menu" class="account-avatar-btn flex items-center justify-center rounded-full hover:ring-1 hover:ring-[#0066cc] transition-all" id="account-dropdown-btn">
                            <?php if (!empty($current_user['profile_image'])): ?>
                                <img src="<?php echo h($profile_avatar_src); ?>" class="w-6 h-6 rounded-full object-cover" alt="Profile" onerror="this.hidden=true;this.nextElementSibling.classList.remove('hidden')">
                                <span class="hidden iconify text-xl text-[#0066ff]" data-icon="solar:user-circle-bold" aria-hidden="true"></span>
                            <?php else: ?>
                                <span class="iconify text-xl text-[#0066ff]" data-icon="solar:user-circle-bold"></span>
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
                                <a href="<?php echo h(localized_app_url('profile')); ?>" class="flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium text-slate-700 hover:bg-slate-50">
                                    <span class="iconify" data-icon="solar:user-bold"></span> My Profile
                                </a>
                                <a href="<?php echo h(localized_app_url('setting')); ?>" class="flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium text-slate-700 hover:bg-slate-50">
                                    <span class="iconify" data-icon="solar:settings-bold"></span> Settings
                                </a>
                                <a href="<?php echo h(localized_app_url('track-order')); ?>" class="flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium text-slate-700 hover:bg-slate-50">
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
                        <button type="button" aria-label="Account menu" aria-expanded="false" aria-controls="account-dropdown-menu" class="account-avatar-btn hover:text-[#0066ff] transition-colors active-scale cursor-pointer" id="account-dropdown-btn">
                            <span class="iconify text-lg" data-icon="solar:user-bold"></span>
                        </button>
                        <!-- Guest Menu -->
                        <div class="absolute right-0 mt-2 w-52 bg-white border border-slate-200 rounded-xl shadow-xl z-50 py-1 hidden" id="account-dropdown-menu">
                            <div class="px-4 py-2 border-b border-slate-100 text-xs text-slate-800">
                                <strong class="font-bold text-slate-900 block text-left">Welcome Guest</strong>
                                <span class="text-slate-500 block mt-0.5 text-left">Explore Premium Code</span>
                            </div>
                            <div class="p-1">
                                <a href="<?php echo $base_url; ?>auth/login" class="flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium text-[#0066ff] hover:bg-[#0066ff]/5">
                                    <span class="iconify" data-icon="solar:login-bold"></span> Sign In / Signup
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Hamburger menu (Mobile) -->
                <button class="md:hidden hover:text-[#0066ff] transition-colors mobile-menu-btn active-scale cursor-pointer" aria-label="Open navigation menu" aria-expanded="false" aria-controls="site-mobile-nav" type="button">
                    <span class="iconify text-xl" data-icon="solar:hamburger-menu-linear"></span>
                </button>
            </div>
        </div>
    </div>
    <!-- Mobile Navigation Menu Dropdown -->
    <nav id="site-mobile-nav" aria-label="Mobile navigation" class="md:hidden nav-menu hidden border-b border-slate-200 bg-white/95 backdrop-blur-md px-4 py-3 space-y-2 z-30 absolute inset-x-0 top-full rounded-2xl shadow-lg">
        <?php foreach ($header_menus as $menu): ?>
            <?php 
            $target_url = $base_url . $menu['url'];
            if (strpos($menu['url'], 'http://') === 0 || strpos($menu['url'], 'https://') === 0) {
                $target_url = $menu['url'];
            }
            ?>
            <a href="<?php echo h($target_url); ?>" <?php echo $current_page === $menu['url'] ? 'aria-current="page"' : ''; ?> class="block px-3 py-2 rounded-lg text-sm font-medium hover:bg-white text-slate-700"><?php echo h($menu['label']); ?></a>
        <?php endforeach; ?>
    </nav>
    </header>

    <!-- Side Drawers Overlay backdrop -->
    <div id="drawer-overlay" class="drawer-overlay fixed inset-0 bg-slate-950/40 backdrop-blur-sm z-40 hidden transition-opacity duration-300"></div>

    <!-- Favorite side-drawer -->
    <div id="wishlist-drawer" class="drawer fixed top-0 right-0 h-full w-full max-w-sm bg-white z-50 border-l border-slate-200 shadow-2xl translate-x-full flex flex-col">
        <div class="p-5 border-b border-slate-200/50 flex items-center justify-between">
            <h3 class="font-heading font-bold text-lg text-slate-900 flex items-center gap-2"><span class="iconify text-violet-500" data-icon="solar:heart-bold"></span> Favorites</h3>
            <button class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-slate-100 transition-colors" id="wishlist-close-btn"><span class="iconify text-xl" data-icon="material-symbols:close"></span></button>
        </div>
        <div class="flex-grow overflow-y-auto p-4 space-y-3" id="wishlist-drawer-items">
            <!-- Dynamically populated via JS -->
            <div class="text-center py-12 space-y-3">
                <span class="iconify text-slate-300 text-5xl mx-auto block" data-icon="solar:heart-linear"></span>
                <p class="text-sm text-slate-400">No favorite projects yet.</p>
            </div>
        </div>
    </div>

    <!-- Shopping Cart side-drawer -->
    <div id="cart-drawer" class="drawer fixed top-0 right-0 h-full w-full max-w-sm bg-white z-50 border-l border-slate-200 shadow-2xl translate-x-full flex flex-col">
        <div class="p-5 border-b border-slate-200/50 flex items-center justify-between">
            <h3 class="font-heading font-bold text-lg text-slate-900 flex items-center gap-2"><span class="iconify text-indigo-600" data-icon="solar:bag-bold"></span> Shopping Cart</h3>
            <button class="w-8 h-8 flex items-center justify-center rounded-lg hover:bg-slate-100 transition-colors" id="cart-close-btn"><span class="iconify text-xl" data-icon="material-symbols:close"></span></button>
        </div>
        <div class="flex-grow overflow-y-auto p-4 space-y-3" id="cart-drawer-items">
            <!-- Dynamically populated via JS -->
            <div class="text-center py-12 space-y-3">
                <span class="iconify text-slate-300 text-5xl mx-auto block" data-icon="solar:bag-linear"></span>
                <p class="text-sm text-slate-400">Your cart is empty.</p>
            </div>
        </div>
        <div class="p-5 border-t border-slate-200/50 space-y-4 bg-slate-50/50 shrink-0">
            <div class="space-y-2 text-sm font-bold text-slate-700">
                <div class="flex justify-between items-center">
                    <span>Subtotal:</span>
                    <span id="cart-subtotal" class="font-heading text-base text-slate-900">Rs. 0</span>
                </div>
                <div id="cart-drawer-discount-row" class="flex justify-between items-center text-emerald-600 hidden">
                    <span>Discount (<span id="cart-drawer-discount-percent">0</span>%):</span>
                    <span>-<span id="cart-drawer-discount-amount">Rs. 0</span></span>
                </div>
                <div id="cart-drawer-tax-row" class="flex justify-between items-center text-slate-500 text-xs">
                    <span id="cart-drawer-tax-label">Tax (0%):</span>
                    <span id="cart-drawer-tax-amount">0</span>
                </div>
                <div id="cart-drawer-grand-total-row" class="flex justify-between items-center text-indigo-600 border-t border-slate-200/20 pt-2">
                    <span>Grand Total:</span>
                    <span id="cart-drawer-grand-total" class="font-heading text-base">Rs. 0</span>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <a href="<?php echo h(localized_app_url('cart')); ?>" class="btn-secondary w-full text-xs font-semibold py-3 flex items-center justify-center">View Cart</a>
                <button onclick="mockCheckout()" class="btn-primary w-full text-xs font-semibold py-3 flex items-center justify-center">Checkout</button>
            </div>
        </div>
    </div>

    <!-- Checkout Login Prompt Modal -->
    <div id="checkout-auth-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[999] items-center justify-center hidden p-4">
        <div class="bg-white border border-slate-200/50 p-6 sm:p-8 rounded-3xl max-w-sm w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
            <!-- Close icon button -->
            <button type="button" onclick="closeCheckoutAuthModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
                <span class="iconify text-xl" data-icon="material-symbols:close"></span>
            </button>
            
            <div class="space-y-4">
                <!-- User Lock icon -->
                <div class="w-16 h-16 bg-indigo-50 text-[#0066cc] rounded-full flex items-center justify-center text-3xl mx-auto border border-indigo-100">
                    <span class="iconify" data-icon="solar:lock-keyhole-bold"></span>
                </div>
                
                <div class="space-y-2">
                    <h3 class="font-heading font-extrabold text-xl text-slate-900">Authentication Required</h3>
                    <p class="text-xs sm:text-sm text-slate-500 font-light leading-relaxed">
                        Please log in or create a new account to complete your checkout and retrieve your digital licenses.
                    </p>
                </div>
            </div>
            
            <div class="flex flex-col gap-3 pt-2">
                <a href="<?php echo $base_url; ?>auth/login" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-bold py-3 rounded-xl text-xs text-center shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors active-scale">Sign In</a>
                <a href="<?php echo $base_url; ?>auth/register" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-3 rounded-xl text-xs text-center cursor-pointer transition-colors active-scale">Create Account</a>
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
