<?php
/**
 * Dameosai - Admin Panel Header
 */
ob_start();
// Include database config and force admin privileges
require_once dirname(__DIR__, 2) . '/db/config.php';
require_admin();

// Determine base URL relative to admin directory
$base_url = "../";

// Active page helper
$current_page = basename($_SERVER['SCRIPT_NAME'], '.php');
function is_admin_active($page, $current_page) {
    return $current_page === $page 
        ? 'bg-indigo-600 text-white shadow-lg shadow-indigo-600/20' 
        : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800/60 hover:text-slate-900 dark:hover:text-white';
}
// Fetch favicon from settings
$favicon_path = 'assets/logo/favicon.png';
try {
    $fav_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'favicon_path' LIMIT 1");
    $fav_stmt->execute();
    $favicon_path = $fav_stmt->fetchColumn() ?: 'assets/logo/favicon.png';
} catch (PDOException $e) {
    // Fail silently
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="<?php echo $base_url . h($favicon_path); ?>" />
    <title><?php echo isset($page_title) ? $page_title . " - Dameosai Admin" : "Dameosai - Admin Control Panel"; ?></title>
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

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
    <link rel="stylesheet" href="<?php echo $base_url; ?>assets/css/style.css" />
    
    <!-- Iconify & Chart JS Icons -->
    <script src="https://code.iconify.design/3/3.1.0/iconify.min.js"></script>
    <script src="https://code.iconify.design/iconify-icon/1.0.8/iconify-icon.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <script>
        window.baseUrl = "<?php echo $base_url; ?>";
        window.isLoggedIn = true;
    </script>
</head>
<body class="bg-slate-50 dark:bg-[#1d1d1f] text-slate-900 dark:text-[#f5f5f7] font-sans min-h-screen transition-colors duration-300">

    <!-- Skeleton Loading Overlay -->
    <div id="preloader" class="fixed inset-0 z-[9999] bg-slate-50 dark:bg-zinc-950 transition-opacity duration-300 overflow-hidden p-6">
      <div class="max-w-7xl mx-auto space-y-6 animate-pulse">
        <div class="flex items-center justify-between h-12">
          <div class="h-7 w-36 bg-slate-200 dark:bg-zinc-800 rounded-lg"></div>
          <div class="h-9 w-28 bg-slate-200 dark:bg-zinc-800 rounded-full"></div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
          <div class="h-28 bg-white dark:bg-zinc-900 rounded-2xl border border-slate-200/60 dark:border-zinc-800"></div>
          <div class="h-28 bg-white dark:bg-zinc-900 rounded-2xl border border-slate-200/60 dark:border-zinc-800"></div>
          <div class="h-28 bg-white dark:bg-zinc-900 rounded-2xl border border-slate-200/60 dark:border-zinc-800"></div>
          <div class="h-28 bg-white dark:bg-zinc-900 rounded-2xl border border-slate-200/60 dark:border-zinc-800"></div>
        </div>
        <div class="h-64 bg-white dark:bg-zinc-900 rounded-2xl border border-slate-200/60 dark:border-zinc-800"></div>
      </div>
    </div>
    <script>
      function hidePreloader() {
        const loader = document.getElementById('preloader');
        if (loader && loader.style.display !== 'none') {
          loader.style.opacity = '0';
          setTimeout(() => {
            loader.style.display = 'none';
          }, 300);
        }
      }
      // Hide when window loads fully
      window.addEventListener('load', hidePreloader);
      // Safety fallback: Hide preloader after 1 second anyway to prevent getting stuck
      setTimeout(hidePreloader, 1000);
    </script>

    <!-- Admin Wrapper Grid -->
    <div class="flex min-h-screen relative overflow-hidden" id="admin-viewport">
        <!-- Sidebar and Content go here -->