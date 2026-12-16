/* --------------------------------------------------
   Dameosai - Admin Panel Core Interactions Script
   -------------------------------------------------- */

// 1. Mobile Blocker System
function checkMobileViewport() {
    const mobileBlockId = "admin-mobile-blocker";
    let blocker = document.getElementById(mobileBlockId);
    
    if (window.innerWidth < 1024) {
        if (!blocker) {
            blocker = document.createElement("div");
            blocker.id = mobileBlockId;
            blocker.className = "fixed inset-0 z-[9999] bg-slate-900 text-white flex flex-col justify-center items-center p-6 text-center backdrop-blur-md";
            blocker.innerHTML = `
                <div class="space-y-6 max-w-md">
                    <span class="iconify text-[#0066ff] text-6xl mx-auto block animate-bounce" data-icon="solar:laptop-minimalistic-bold"></span>
                    <h2 class="font-heading font-extrabold text-2xl tracking-tight">Admin Portal Locked</h2>
                    <p class="text-slate-400 text-sm leading-relaxed font-light">
                        Admin panel is only available on desktop devices. Please open this link on a PC or laptop monitor to manage settings.
                    </p>
                    <a href="../" class="inline-block bg-[#0066ff] hover:bg-[#0052cc] text-white text-xs font-bold px-6 py-3 rounded-full transition-all shadow-lg shadow-[#0066ff]/20">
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

    if (!toggleBtn || !sidebar || !mainContent) return;

    toggleBtn.addEventListener("click", () => {
        sidebar.classList.toggle("collapsed");
        sidebar.classList.toggle("w-64");
        sidebar.classList.toggle("w-20");

        mainContent.classList.toggle("lg:pl-64");
        mainContent.classList.toggle("lg:pl-20");

        const toggleIcon = document.getElementById("sidebar-toggle-icon");
        const isCollapsed = sidebar.classList.contains("collapsed");
        if (toggleIcon) {
            toggleIcon.setAttribute(
                "data-icon",
                isCollapsed ? "solar:round-alt-arrow-right-bold" : "solar:round-alt-arrow-left-bold"
            );
        }

        localStorage.setItem("admin_sidebar_collapsed", isCollapsed ? "1" : "0");
    });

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

// 3. Light Theme Enforcer
function initAdminTheme() {
    document.documentElement.setAttribute("data-theme", "light");
    document.documentElement.classList.remove("dark");
    localStorage.setItem("dameosai_theme", "light");
}

// 4. Toast Notification Helper
window.showToast = function (message, type = "info") {
    const container = document.querySelector(".toast-container");
    if (!container) return;

    const palette = {
        success: { bg: "bg-white border-emerald-200 text-[#0a0a0a]", icon: "solar:check-circle-bold", iconColor: "text-emerald-600" },
        error:   { bg: "bg-white border-red-200 text-[#0a0a0a]",     icon: "solar:danger-triangle-bold", iconColor: "text-red-600" },
        warning: { bg: "bg-white border-amber-200 text-[#0a0a0a]",   icon: "solar:shield-warning-bold", iconColor: "text-amber-600" },
        info:    { bg: "bg-white border-blue-200 text-[#0a0a0a]",    icon: "solar:info-circle-bold", iconColor: "text-[#0066ff]" }
    };
    const style = palette[type] || palette.info;

    const toast = document.createElement("div");
    toast.className = `pointer-events-auto flex items-center gap-3 px-4 py-3 rounded-2xl border shadow-xl text-xs font-semibold transition-all duration-300 ${style.bg}`;
    toast.innerHTML = `
        <span class="iconify text-lg shrink-0 ${style.iconColor}" data-icon="${style.icon}"></span>
        <span class="flex-1 leading-snug"></span>
    `;
    toast.querySelector("span.flex-1").textContent = String(message || "");
    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = "0";
        toast.style.transform = "translateY(8px)";
        setTimeout(() => toast.remove(), 250);
    }, 3500);
};

// 5. Universal UI Pop-Up Dialog System (replaces native alert/confirm)
window.showAdminDialog = function ({ title = "Notice", message = "", type = "info", confirmText = "OK", cancelText = null, onConfirm = null } = {}) {
    const modal = document.getElementById("admin-ui-dialog");
    if (!modal) return;

    const iconWrap = document.getElementById("admin-dialog-icon-wrap");
    const iconEl = document.getElementById("admin-dialog-icon");
    const titleEl = document.getElementById("admin-dialog-title");
    const msgEl = document.getElementById("admin-dialog-message");
    const confirmBtn = document.getElementById("admin-dialog-confirm");
    const cancelBtn = document.getElementById("admin-dialog-cancel");
    const closeBtn = document.getElementById("admin-dialog-close");

    const styles = {
        info:    { wrap: "bg-[#eff6ff] text-[#0066ff]", icon: "solar:info-circle-bold",    btn: "bg-[#0066ff] hover:bg-[#0052cc]" },
        success: { wrap: "bg-emerald-50 text-emerald-600", icon: "solar:check-circle-bold", btn: "bg-emerald-600 hover:bg-emerald-700" },
        warning: { wrap: "bg-amber-50 text-amber-600",  icon: "solar:shield-warning-bold",  btn: "bg-amber-600 hover:bg-amber-700" },
        error:   { wrap: "bg-red-50 text-red-600",      icon: "solar:danger-triangle-bold", btn: "bg-red-600 hover:bg-red-700" }
    };
    const cfg = styles[type] || styles.info;

    iconWrap.className = `w-14 h-14 rounded-2xl flex items-center justify-center mx-auto text-3xl ${cfg.wrap}`;
    iconEl.setAttribute("data-icon", cfg.icon);
    titleEl.textContent = title;
    msgEl.textContent = message;

    confirmBtn.textContent = confirmText;
    confirmBtn.className = `px-6 py-2.5 rounded-full text-white text-xs font-semibold transition-colors shadow-md cursor-pointer ${cfg.btn}`;

    if (cancelText) {
        cancelBtn.textContent = cancelText;
        cancelBtn.classList.remove("hidden");
    } else {
        cancelBtn.classList.add("hidden");
    }

    const closeDialog = () => {
        modal.classList.remove("flex");
        modal.classList.add("hidden");
    };

    confirmBtn.onclick = () => {
        closeDialog();
        if (typeof onConfirm === "function") onConfirm();
    };
    cancelBtn.onclick = closeDialog;
    closeBtn.onclick = closeDialog;
    modal.onclick = (e) => {
        if (e.target === modal) closeDialog();
    };

    modal.classList.remove("hidden");
    modal.classList.add("flex");
};

window.adminAlert = function (message, type = "info", title = "Notice") {
    window.showAdminDialog({ title, message, type, confirmText: "OK" });
};

window.adminConfirmForm = function (event, form, message, title = "Confirm Action") {
    if (form.dataset.confirmed === "1") {
        return true;
    }
    event.preventDefault();
    window.showAdminDialog({
        title,
        message,
        type: "warning",
        confirmText: "Confirm",
        cancelText: "Cancel",
        onConfirm: () => {
            form.dataset.confirmed = "1";
            if (typeof form.requestSubmit === "function") {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }
    });
    return false;
};

// 6. JavaScript Console / DevTools Open UI Pop-Up Dialog
function initConsoleOpenDialog() {
    const showConsoleWarning = () => {
        window.showAdminDialog({
            title: "Security Alert: JavaScript Console Open",
            message: "Developer console activity was detected. Never paste or run untrusted JavaScript commands here, as it may expose your admin session or JWT credentials.",
            type: "warning",
            confirmText: "Understood"
        });
    };

    document.addEventListener("keydown", (e) => {
        const key = (e.key || "").toUpperCase();
        const isDevToolsShortcut =
            key === "F12" ||
            (e.ctrlKey && e.shiftKey && (key === "I" || key === "J" || key === "C")) ||
            (e.metaKey && e.altKey && (key === "I" || key === "J" || key === "C"));

        if (isDevToolsShortcut) {
            setTimeout(showConsoleWarning, 150);
        }
    });

    const detectDockedDevTools = () => {
        if (window.innerWidth < 1024) return;
        const widthGap = window.outerWidth - window.innerWidth;
        const heightGap = window.outerHeight - window.innerHeight;
        if ((widthGap > 170 || heightGap > 170) && sessionStorage.getItem("dameosai_console_dialog_shown") !== "1") {
            sessionStorage.setItem("dameosai_console_dialog_shown", "1");
            showConsoleWarning();
        }
    };

    detectDockedDevTools();
    window.addEventListener("resize", detectDockedDevTools);
}

// 7. Inactivity Auto-Logout (30 Minutes)
function initInactivityLogout() {
    const timeoutDuration = 30 * 60 * 1000;
    const checkInterval = 10000;
    const activityEvents = ['mousedown', 'mousemove', 'keypress', 'scroll', 'touchstart'];
    
    if (!localStorage.getItem('dameosai_admin_last_activity')) {
        localStorage.setItem('dameosai_admin_last_activity', Date.now());
    }

    function resetActivityTimer() {
        localStorage.setItem('dameosai_admin_last_activity', Date.now());
    }

    activityEvents.forEach(eventName => {
        document.addEventListener(eventName, resetActivityTimer, { passive: true });
    });

    setInterval(() => {
        const lastActivity = parseInt(localStorage.getItem('dameosai_admin_last_activity') || Date.now(), 10);
        if (Date.now() - lastActivity >= timeoutDuration) {
            window.location.href = window.baseUrl + 'auth/login?logout=1';
        }
    }, checkInterval);
}

// DOM Initializer
document.addEventListener("DOMContentLoaded", () => {
    checkMobileViewport();
    window.addEventListener("resize", checkMobileViewport);

    initSidebarCollapse();
    initAdminTheme();
    initConsoleOpenDialog();
    initInactivityLogout();
});
