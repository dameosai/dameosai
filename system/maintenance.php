<?php
/**
 * Dameosai - Under Scheduled Maintenance Page
 * Self-contained file to prevent database query loops or header redirect conflicts.
 */
require_once dirname(__DIR__) . '/assets/helper/helper.php';
$base_url = app_base_url();

// If maintenance mode is turned off, redirect to index
try {
    $m_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'maintenance_mode' LIMIT 1");
    $m_stmt->execute();
    $db_maintenance = $m_stmt->fetchColumn();
} catch (PDOException $e) {
    $db_maintenance = '0';
}

if ($db_maintenance !== '1') {
    header('Location: ' . $base_url);
    exit;
}

$site_name = 'Dameosai';
try {
    $n_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'site_name' LIMIT 1");
    $n_stmt->execute();
    $db_name = $n_stmt->fetchColumn();
    if ($db_name) {
        $site_name = $db_name;
    }
} catch (PDOException $e) {
    // Fail silently
}

// Fetch favicon from settings
$favicon_path = '';
try {
    $fav_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'favicon_path' LIMIT 1");
    $fav_stmt->execute();
    $favicon_path = $fav_stmt->fetchColumn() ?: '';
} catch (PDOException $e) {
    // Fail silently
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scheduled Maintenance - <?php echo h($site_name); ?></title>
    <link rel="icon" type="image/png" href="<?php echo h($base_url . ltrim($favicon_path, '/')); ?>" />
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet" />

    <!-- Tailwind CSS -->
    <link rel="stylesheet" href="<?php echo h(app_base_url()); ?>assets/css/style.css" />
    <script>
      tailwind.config = {
        darkMode: 'class',
        theme: {
          extend: {
            fontFamily: {
              sans: ['Inter', 'sans-serif'],
              display: ['Outfit', 'sans-serif'],
            }
          }
        }
      }
    </script>
    
    <!-- Iconify Icons -->
    <script src="https://code.iconify.design/iconify-icon/1.0.8/iconify-icon.min.js"></script>
    <script src="https://code.iconify.design/3/3.1.0/iconify.min.js"></script>

    <style>
        body {
            background-color: #0b0f19;
            background-image: 
                radial-gradient(at 0% 0%, rgba(17, 24, 39, 0.9) 0, transparent 50%), 
                radial-gradient(at 50% 0%, rgba(0, 102, 204, 0.15) 0, transparent 50%),
                radial-gradient(at 100% 100%, rgba(109, 40, 217, 0.1) 0, transparent 50%);
        }
        .glass-card {
            background: rgba(17, 25, 40, 0.65);
            backdrop-filter: blur(16px) saturate(180%);
            -webkit-backdrop-filter: blur(16px) saturate(180%);
            border: 1px solid rgba(255, 255, 255, 0.08);
        }
        @keyframes float {
            0%, 100% { transform: translateY(0) scale(1); }
            50% { transform: translateY(-10px) scale(1.02); }
        }
        .floating-icon {
            animation: float 4s ease-in-out infinite;
        }
    </style>
    <link href="https://fonts.cdnfonts.com/css/sreda" rel="stylesheet" />
    <link rel="preload" href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" rel="stylesheet"></noscript>
    <script defer src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
    <noscript><style>.site-loading-skeleton{display:none!important}[data-aos]{opacity:1!important;transform:none!important}</style></noscript>
    <style>.site-loading-skeleton{position:fixed;z-index:9998;inset:0;display:grid;grid-template-columns:1fr 1fr;grid-template-rows:4rem minmax(10rem,1fr);gap:1rem;padding:1rem;background:#0a0f1c;transition:opacity .16s ease,visibility .16s ease;pointer-events:none}.site-loading-skeleton span{border-radius:1rem;background:linear-gradient(100deg,#172033 25%,#243a5a 42%,#172033 60%);background-size:220% 100%;animation:site-shimmer 1.2s linear infinite}.site-loading-skeleton span:first-child{grid-column:1/-1;border-radius:999px}.site-loading-skeleton-hidden{opacity:0;visibility:hidden}@keyframes site-shimmer{to{background-position-x:-220%}}@media(prefers-reduced-motion:reduce){.site-loading-skeleton span{animation:none}[data-aos]{opacity:1!important;transform:none!important}}html,body{font-family:'Sreda','Roboto Slab','Inter',sans-serif;}</style>
</head>
<body class="text-white font-sans min-h-screen flex flex-col items-center justify-between p-6">
    <div class="site-loading-skeleton" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
    <!-- Top Bar -->
    <header class="w-full max-w-7xl mx-auto flex items-center justify-between py-4">
        <div data-aos="fade-up" class="flex items-center gap-1.5 font-display text-[14px] font-semibold tracking-tight">
            <span class="bg-gradient-to-r from-[#0066cc] to-[#2997ff] text-transparent bg-clip-text">DAMEOSAI</span>
            <span class="text-[9px] font-bold px-1.5 py-0.2 bg-zinc-800 text-zinc-300 rounded-md border border-zinc-700">DEV</span>
        </div>
        <div class="text-[10px] uppercase tracking-widest text-slate-400 font-semibold bg-zinc-900/60 px-3 py-1.5 rounded-full border border-zinc-800/80">
            System Maintenance
        </div>
    </header>

    <!-- Main Content Card -->
    <main class="w-full max-w-xl mx-auto my-auto flex flex-col items-center text-center">
        <div class="glass-card w-full p-8 sm:p-12 rounded-[28px] shadow-2xl relative overflow-hidden space-y-8">
            <!-- Decorative gradient glow inside card -->
            <div class="absolute -top-16 -left-16 w-32 h-32 bg-blue-600/20 rounded-full blur-2xl pointer-events-none"></div>
            
            <!-- Animated Construction/Maintenance Icon -->
            <div class="floating-icon w-20 h-20 bg-blue-600/10 border border-blue-500/20 text-[#2997ff] rounded-2xl flex items-center justify-center text-4xl mx-auto shadow-lg shadow-blue-500/5">
                <span class="iconify" data-icon="solar:shield-warning-bold-duotone"></span>
            </div>

            <!-- Header Titles -->
            <div class="space-y-3">
                <h1 class="font-display font-bold text-3xl sm:text-4xl text-white tracking-tight">
                    We'll Be Right Back!
                </h1>
                <p class="text-xs sm:text-sm text-slate-400 font-normal leading-relaxed max-w-md mx-auto">
                    <?php echo h($site_name); ?> is currently undergoing scheduled systems optimization and infrastructure upgrades. We'll be back online shortly.
                </p>
            </div>

            <!-- Status Indicator -->
            <div class="flex items-center justify-center gap-3 bg-zinc-900/80 rounded-full px-5 py-2.5 max-w-xs mx-auto border border-zinc-800/60 text-xs">
                <span class="flex h-2.5 w-2.5 relative">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
                </span>
                <span class="text-slate-350 font-medium">Status: <strong class="text-emerald-400 font-semibold">Optimizing Core Database</strong></span>
            </div>

            <!-- Dynamic Progress bar (decorative) -->
            <div class="space-y-1.5 max-w-sm mx-auto text-left">
                <div class="flex justify-between text-[10px] text-slate-500 uppercase tracking-widest font-semibold">
                    <span>Progress</span>
                    <span>85%</span>
                </div>
                <div class="w-full bg-zinc-850 h-1.5 rounded-full overflow-hidden border border-zinc-800">
                    <div class="bg-gradient-to-r from-[#0066cc] to-[#2997ff] h-full w-[85%] rounded-full shadow-inner animate-pulse"></div>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer Area with subtle admin login option -->
    <footer class="w-full max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-4 py-6 border-t border-zinc-800/40 text-slate-500 text-xs">
        <div>
            &copy; <?php echo date('Y'); ?> <?php echo h($site_name); ?>. All rights reserved.
        </div>
        <div class="flex items-center gap-4">
            <a href="<?php echo h($base_url); ?>auth/login" class="hover:text-slate-300 transition-colors flex items-center gap-1">
                <span class="iconify" data-icon="solar:lock-keyhole-bold"></span> Administrator Portal
            </a>
        </div>
    </footer>

<script>document.addEventListener('DOMContentLoaded',function(){if(window.AOS&&!window.matchMedia('(prefers-reduced-motion: reduce)').matches)AOS.init({duration:450,once:true,offset:20});var s=document.querySelector('.site-loading-skeleton');if(s)requestAnimationFrame(function(){s.classList.add('site-loading-skeleton-hidden');setTimeout(function(){s.remove()},180)})});setTimeout(function(){if(!window.AOS)document.querySelectorAll('[data-aos]').forEach(function(el){el.removeAttribute('data-aos')})},1200)</script>
</body>
</html>
