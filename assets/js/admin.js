/* --------------------------------------------------
   Dameosai - Admin Panel Core Interactions Script
   -------------------------------------------------- */

// Responsive sidebar and native Blog/Settings disclosure menus.
function initSidebarCollapse() {
    const sidebar = document.getElementById('admin-sidebar');
    const toggle = document.getElementById('sidebar-toggle-btn');
    const main = document.getElementById('admin-main-content');
    const mobileToggle = document.getElementById('admin-mobile-menu');
    const backdrop = document.getElementById('admin-sidebar-backdrop');
    if (!sidebar || !toggle || !main || !mobileToggle || !backdrop) return;
    const desktop = window.matchMedia('(min-width: 1024px)');
    let compact = false;
    try { compact = localStorage.getItem('admin_sidebar_collapsed') === '1'; } catch (_) {}
    function setCompact(value) {
        compact = value;
        sidebar.classList.toggle('collapsed', desktop.matches && compact);
        main.classList.toggle('sidebar-compact', desktop.matches && compact);
        toggle.setAttribute('aria-expanded', String(!desktop.matches || !compact));
        const label = desktop.matches ? (compact ? 'Expand sidebar' : 'Collapse sidebar') : 'Close navigation';
        toggle.setAttribute('aria-label', label);
        toggle.title = label;
        try { localStorage.setItem('admin_sidebar_collapsed', compact ? '1' : '0'); } catch (_) {}
    }
    function setMobile(open, restoreFocus = false) {
        sidebar.classList.toggle('mobile-open', open);
        backdrop.hidden = !open;
        document.body.classList.toggle('admin-nav-open', open);
        mobileToggle.setAttribute('aria-expanded', String(open));
        sidebar.inert = !desktop.matches && !open;
        main.inert = !desktop.matches && open;
        if (open) toggle.focus();
        else if (restoreFocus) mobileToggle.focus();
    }
    toggle.addEventListener('click', () => desktop.matches ? setCompact(!compact) : setMobile(false, true));
    mobileToggle.addEventListener('click', () => setMobile(true));
    backdrop.addEventListener('click', () => setMobile(false, true));
    sidebar.querySelectorAll('.admin-nav-disclosure').forEach(details => {
        details.querySelector('summary').addEventListener('click', event => {
            if (desktop.matches && compact) {
                event.preventDefault();
                setCompact(false);
                details.open = true;
            }
        });
    });
    sidebar.addEventListener('keydown', event => {
        if (desktop.matches || !sidebar.classList.contains('mobile-open')) return;
        if (event.key === 'Escape') { event.preventDefault(); setMobile(false, true); }
        if (event.key === 'Tab') {
            const focusable = Array.from(sidebar.querySelectorAll('a,button,summary')).filter(el => el.getClientRects().length);
            const first = focusable[0], last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
    function updateViewport() { setCompact(compact); setMobile(false); }
    desktop.addEventListener('change', updateViewport);
    updateViewport();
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

    initSidebarCollapse();
    initAdminTheme();
    initConsoleOpenDialog();
    initInactivityLogout();
});
