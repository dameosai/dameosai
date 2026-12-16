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

    <!-- Preloader -->
    <div id="preloader" class="fixed inset-0 z-[9999] flex flex-col gap-4 items-center justify-center bg-slate-50 dark:bg-[#1d1d1f] transition-opacity duration-300">
      <div class="flex-col gap-4 w-full flex items-center justify-center">
        <div class="w-28 h-28 border-8 text-blue-400 text-4xl animate-spin border-gray-300 dark:border-zinc-800 flex items-center justify-center border-t-blue-400 rounded-full">
          <svg viewBox="0 0 24 24" fill="currentColor" height="1em" width="1em" class="animate-ping">
            <path d="M12.001 4.8c-3.2 0-5.2 1.6-6 4.8 1.2-1.6 2.6-2.2 4.2-1.8.913.228 1.565.89 2.288 1.624C13.666 10.618 15.027 12 18.001 12c3.2 0 5.2-1.6 6-4.8-1.2 1.6-2.6 2.2-4.2 1.8-.913-.228-1.565-.89-2.288-1.624C16.337 6.182 14.976 4.8 12.001 4.8zm-6 7.2c-3.2 0-5.2 1.6-6 4.8 1.2-1.6 2.6-2.2 4.2-1.8.913.228 1.565.89 2.288 1.624 1.177 1.194 2.538 2.576 5.512 2.576 3.2 0 5.2-1.6 6-4.8-1.2 1.6-2.6 2.2-4.2 1.8-.913-.228-1.565-.89-2.288-1.624C10.337 13.382 8.976 12 6.001 12z"></path>
          </svg>
        </div>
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