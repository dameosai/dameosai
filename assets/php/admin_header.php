<?php
/**
 * Dameosai - Admin Panel Header
 */
ob_start();
// Include database config and force admin privileges
require_once dirname(__DIR__, 2) . '/db/config.php';
require_admin();

// Determine base URL relative to admin directory
$base_url = app_base_url();

// Active page helper
$current_page = basename($_SERVER['SCRIPT_NAME'], '.php');
function is_admin_active($page, $current_page) {
    return $current_page === $page 
        ? 'bg-[#0066ff] text-white shadow-md shadow-[#0066ff]/20' 
        : 'text-slate-600 hover:bg-slate-100 hover:text-[#0a0a0a]';
}

// Read branding directly from already-loaded $global_settings (zero extra SQL queries)
$site_name = $global_settings['site_name'] ?? 'Dameosai';
$favicon_path = $global_settings['favicon_path'] ?? '';
$logo_path = $global_settings['logo_path'] ?? '';
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <script>
    (() => {
        const home = <?php echo json_encode($base_url . 'index', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const desktop = window.matchMedia('(min-width: 1024px)');
        function enforceDesktop() {
            if (!desktop.matches || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) {
                window.location.replace(home);
            }
        }
        enforceDesktop();
        desktop.addEventListener('change', enforceDesktop);
    })();
    </script>
    <?php if (!empty($favicon_path)): ?>
        <link rel="icon" type="image/png" href="<?php echo $base_url . h($favicon_path); ?>" />
    <?php endif; ?>
    <title><?php echo isset($page_title) ? h($page_title) . " - " . h($site_name) . " Admin" : h($site_name) . " - Admin Control Panel"; ?></title>
    <?php if (in_array($current_page, ['learning', 'internship', 'services'], true)): ?>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
        <link rel="stylesheet" href="<?php echo h($base_url); ?>assets/css/admin-date-picker.css">
        <script defer src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
        <script defer src="<?php echo h($base_url); ?>assets/js/admin-date-picker.js"></script>
    <?php endif; ?>
    
    <!-- Sreda Font & Google Fonts Fallback -->
    <link href="https://fonts.cdnfonts.com/css/sreda" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Roboto+Slab:wght@400;500;600;700&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
      tailwind.config = {
        theme: {
          extend: {
            fontFamily: {
              sans: ['Sreda', 'Roboto Slab', 'Inter', 'sans-serif'],
              display: ['Sreda', 'Roboto Slab', 'Inter', 'sans-serif'],
              heading: ['Sreda', 'Roboto Slab', 'Inter', 'sans-serif'],
            }
          }
        }
      }
    </script>
    <script>
      (function() {
        document.documentElement.setAttribute("data-theme", "light");
        document.documentElement.classList.remove("dark");
        localStorage.setItem("dameosai_theme", "light");
      })();
    </script>
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/style.css?v=<?php echo filemtime(dirname(__DIR__, 2) . '/assets/css/style.css'); ?>" />
    <link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/admin-settings.css?v=<?php echo filemtime(dirname(__DIR__, 2) . '/assets/css/admin-settings.css'); ?>" />
    <link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/admin-workspace.css?v=<?php echo filemtime(dirname(__DIR__, 2) . '/assets/css/admin-workspace.css'); ?>" />
    <link rel="preload" href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" rel="stylesheet"></noscript>
    <script defer src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
    <noscript><style>#preloader{display:none!important}[data-aos]{opacity:1!important;transform:none!important}</style></noscript>
    
    <!-- Iconify Icons (Deferred for faster first paint) -->
    <script defer src="https://code.iconify.design/3/3.1.0/iconify.min.js"></script>
    
    <script>
        window.baseUrl = "<?php echo $base_url; ?>";
        window.isLoggedIn = true;
    </script>
    <script type="text/javascript">
        (function(c,l,a,r,i,t,y){
            c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
            t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
            y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
        })(window, document, "clarity", "script", "100akgwotys");
    </script>
</head>
<body class="admin-modern bg-[#f8fafc] text-[#0a0a0a] font-sans min-h-screen">

    <!-- Skeleton Loading Overlay -->
    <div id="preloader" class="fixed inset-0 z-[9999] bg-[#f8fafc] transition-opacity duration-200 overflow-hidden p-6">
      <div class="max-w-7xl mx-auto space-y-6 animate-pulse">
        <div class="flex items-center justify-between h-12">
          <div class="h-7 w-36 bg-slate-200 rounded-lg"></div>
          <div class="h-9 w-28 bg-slate-200 rounded-full"></div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
          <div class="h-28 bg-white rounded-2xl border border-slate-200/80"></div>
          <div class="h-28 bg-white rounded-2xl border border-slate-200/80"></div>
          <div class="h-28 bg-white rounded-2xl border border-slate-200/80"></div>
          <div class="h-28 bg-white rounded-2xl border border-slate-200/80"></div>
        </div>
        <div class="h-64 bg-white rounded-2xl border border-slate-200/80"></div>
      </div>
    </div>
    <script>
      function hidePreloader() {
        const loader = document.getElementById('preloader');
        if (loader && loader.style.display !== 'none') {
          loader.style.opacity = '0';
          setTimeout(() => {
            loader.style.display = 'none';
          }, 200);
        }
      }
      document.addEventListener('DOMContentLoaded', hidePreloader);
      window.addEventListener('load', hidePreloader);
      setTimeout(hidePreloader, 400);
    </script>

    <!-- Admin Wrapper Grid -->
    <div class="flex min-h-screen relative overflow-hidden" id="admin-viewport">
        <!-- Sidebar and Content go here -->
