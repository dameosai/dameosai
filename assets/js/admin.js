/* --------------------------------------------------
   Dameosai - Admin Panel Core Interactions Script
   -------------------------------------------------- */

// 1. Mobile Blocker System
function checkMobileViewport() {
    const mobileBlockId = "admin-mobile-blocker";
    let blocker = document.getElementById(mobileBlockId);
    
    // Check if device screen width is mobile (less than 1024px for tablet/desktop cutoff)
    if (window.innerWidth < 1024) {
        if (!blocker) {
            blocker = document.createElement("div");
            blocker.id = mobileBlockId;
            blocker.className = "fixed inset-0 z-[9999] bg-slate-900 text-white flex flex-col justify-center items-center p-6 text-center backdrop-blur-md";
            blocker.innerHTML = `
                <div class="space-y-6 max-w-md">
                    <span class="iconify text-indigo-500 text-6xl mx-auto block animate-bounce" data-icon="solar:laptop-minimalistic-bold"></span>
                    <h2 class="font-heading font-extrabold text-2xl tracking-tight">Admin Portal Locked</h2>
                    <p class="text-slate-400 text-sm leading-relaxed font-light">
                        Admin panel is only available on desktop devices. Please open this link on a PC or laptop monitor to manage settings.
                    </p>
                    <a href="../" class="inline-block bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-6 py-3 rounded-xl transition-all shadow-lg shadow-indigo-600/20">
                        Return to Homepage
                    </a>
                </div>
            `;
            document.body.appendChild(blocker);
            document.body.classList.add("overflow-hidden");
        }
    } else {
        if (blocker) {
            blocker.remove();
            document.body.classList.remove("overflow-hidden");
        }
    }
}

// 2. Collapsible Sidebar Logic
function initSidebarCollapse() {
    const toggleBtn = document.getElementById("sidebar-toggle-btn");
    const sidebar = document.getElementById("admin-sidebar");
    const mainContent = document.getElementById("admin-main-content");
    const sidebarLabels = document.querySelectorAll(".sidebar-label");
    const sidebarLogoText = document.getElementById("sidebar-logo-text");

    if (!toggleBtn || !sidebar || !mainContent) return;

    toggleBtn.addEventListener("click", () => {
        // Toggle collapsed class
        sidebar.classList.toggle("collapsed");

        // Toggle width classes
        sidebar.classList.toggle("w-64");
        sidebar.classList.toggle("w-24");

        // Toggle content padding margins
        mainContent.classList.toggle("lg:pl-64");
        mainContent.classList.toggle("lg:pl-20");

        // Toggle icon direction
        const toggleIcon = document.getElementById("sidebar-toggle-icon");
        const isCollapsed = sidebar.classList.contains("collapsed");
        if (toggleIcon) {
            if (isCollapsed) {
                toggleIcon.setAttribute("data-icon", "solar:round-alt-arrow-right-bold");
            } else {
                toggleIcon.setAttribute("data-icon", "solar:round-alt-arrow-left-bold");
            }
        }

        // Save preferences
        localStorage.setItem("admin_sidebar_collapsed", isCollapsed ? "1" : "0");
    });

    // Restore previous setting
    if (localStorage.getItem("admin_sidebar_collapsed") === "1") {
        sidebar.classList.add("collapsed");
        sidebar.classList.remove("w-64");
        sidebar.classList.add("w-20");
        mainContent.classList.remove("lg:pl-64");
        mainContent.classList.add("lg:pl-20");
        const toggleIcon = document.getElementById("sidebar-toggle-icon");
        if (toggleIcon) {
            toggleIcon.setAttribute("data-icon", "solar:round-alt-arrow-right-bold");
        }
    }
}

// 3. Admin Theme Controller (separate preference for Admin Panel optionally, or matching global)
function initAdminTheme() {
    const currentTheme = localStorage.getItem("dameosai_theme") || "light";
    document.documentElement.setAttribute("data-theme", currentTheme);
    if (currentTheme === "dark") {
        document.documentElement.classList.add("dark");
    } else {
        document.documentElement.classList.remove("dark");
    }

    // Update theme toggle button icon if present
    const themeIcon = document.querySelector("#theme-toggle .iconify, #theme-toggle [data-icon]");
    if (themeIcon) {
        if (currentTheme === "dark") {
            themeIcon.setAttribute("data-icon", "solar:sun-bold");
        } else {
            themeIcon.setAttribute("data-icon", "solar:moon-bold");
        }
    }
}

// 4. Inactivity Auto-Logout (30 Minutes)
function initInactivityLogout() {
    const timeoutDuration = 30 * 60 * 1000; // 30 minutes
    const checkInterval = 10000; // 10 seconds
    const activityEvents = ['mousedown', 'mousemove', 'keypress', 'scroll', 'touchstart'];
    
    // Set initial activity timestamp if not present
    if (!localStorage.getItem('dameosai_admin_last_activity')) {
        localStorage.setItem('dameosai_admin_last_activity', Date.now());
    }

    function resetActivityTimer() {
        localStorage.setItem('dameosai_admin_last_activity', Date.now());
    }

    // Add listeners to track interaction
    activityEvents.forEach(eventName => {
        document.addEventListener(eventName, resetActivityTimer, { passive: true });
    });

    // Check periodically for inactivity
    setInterval(() => {
        const lastActivity = parseInt(localStorage.getItem('dameosai_admin_last_activity') || Date.now(), 10);
        const timePassed = Date.now() - lastActivity;
        
        if (timePassed >= timeoutDuration) {
            // Auto logout redirect
            window.location.href = window.baseUrl + 'auth/login?logout=1';
        }
    }, checkInterval);
}

// Dom Initializer
document.addEventListener("DOMContentLoaded", () => {
    // Run mobile screen validation
    checkMobileViewport();
    window.addEventListener("resize", checkMobileViewport);

    // Sidebar & Layouts
    initSidebarCollapse();
    initAdminTheme();
    initInactivityLogout();
});