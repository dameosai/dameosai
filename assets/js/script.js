/* --------------------------------------------------
   Dameosai - Web UI & E-commerce System Core Script
   -------------------------------------------------- */

// Helper: Format price using active selected currency (falls back to PKR)
function formatPKR(val) {
    if (typeof window.formatPrice === "function") {
        return window.formatPrice(val);
    }
    return "Rs. " + parseInt(val || 0).toLocaleString();
}

// Toast Notification Engine
function showToast(message, type = "success") {
    let container = document.querySelector(".toast-container");
    if (!container) {
        container = document.createElement("div");
        container.className = "toast-container fixed bottom-6 left-6 z-[999] flex flex-col gap-3 max-w-sm pointer-events-none";
        document.body.appendChild(container);
    }
    const toast = document.createElement("div");
    toast.className = `toast ${type === "error" ? "toast-error" : ""}`;
    
    let icon = `<span class="iconify text-lg" data-icon="clarity:success-standard-solid"></span>`;
    if (type === "error") {
        icon = `<span class="iconify text-lg" data-icon="bx:bxs-error-circle"></span>`;
    }
    
    toast.innerHTML = `${icon} <span>${message}</span>`;
    container.appendChild(toast);
    
    // Slide out and remove
    setTimeout(() => {
        toast.style.animation = "slideInLeft 0.3s ease-in reverse forwards";
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

// Theme Controller
function initTheme() {
    const themeToggleBtn = document.getElementById("theme-toggle");
    const currentTheme = "light";
    
    document.documentElement.setAttribute("data-theme", currentTheme);
    if (currentTheme === "dark") {
        document.documentElement.classList.add("dark");
    } else {
        document.documentElement.classList.remove("dark");
    }
    updateThemeIcon(currentTheme);

    if (themeToggleBtn) themeToggleBtn.hidden = true;
}

function updateThemeIcon(theme) {
    const themeIcon = document.querySelector("#theme-toggle .iconify");
    if (themeIcon) {
        if (theme === "dark") {
            themeIcon.setAttribute("data-icon", "solar:sun-bold");
        } else {
            themeIcon.setAttribute("data-icon", "solar:moon-bold");
        }
    }
}

// Get Local State (For Guest Mode)
function getLocalCart() { return JSON.parse(localStorage.getItem("dameosai_cart")) || []; }
function setLocalCart(cart) { localStorage.setItem("dameosai_cart", JSON.stringify(cart)); }
function getLocalWishlist() { return JSON.parse(localStorage.getItem("dameosai_wishlist")) || []; }
function setLocalWishlist(wl) { localStorage.setItem("dameosai_wishlist", JSON.stringify(wl)); }

// AJAX Request Wrapper
async function apiRequest(url, data) {
    try {
        const formData = new FormData();
        for (const key in data) {
            formData.append(key, data[key]);
        }
        const response = await fetch(url, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        });
        return await response.json();
    } catch (e) {
        console.error("API Error: ", e);
        return { success: false, message: "Server connection failed." };
    }
}

// Add To Cart
async function addToCart(serviceId, qty = 1) {
    if (window.isLoggedIn) {
        // Logged-in: Call backend
        const res = await apiRequest(window.baseUrl + 'cart?ajax=1', { action: 'add', service_id: serviceId, quantity: qty });
        if (res.success) {
            showToast(res.message, "success");
            updateCartUI(res.cart, res.subtotal);
        } else {
            showToast(res.message, "error");
        }
    } else {
        // Guest: LocalStorage
        let cart = getLocalCart();
        const existingIdx = cart.findIndex(item => item.id == serviceId);
        
        // Fetch service info from DOM if needed, or simple ID add
        if (existingIdx > -1) {
            cart[existingIdx].quantity += qty;
        } else {
            cart.push({ id: serviceId, quantity: qty });
        }
        setLocalCart(cart);
        showToast("Service added to cart!", "success");
        fetchAndRenderLocalCart();
    }
}

// Remove From Cart
async function removeFromCart(serviceId) {
    if (window.isLoggedIn) {
        const res = await apiRequest(window.baseUrl + 'cart?ajax=1', { action: 'remove', service_id: serviceId });
        if (res.success) {
            showToast(res.message, "success");
            updateCartUI(res.cart, res.subtotal);
            // If on cart page, refresh page to show clean status
            if (window.location.pathname.includes('cart')) {
                window.location.reload();
            }
        }
    } else {
        let cart = getLocalCart();
        cart = cart.filter(item => item.id != serviceId);
        setLocalCart(cart);
        showToast("Service removed from cart.", "success");
        fetchAndRenderLocalCart();
        if (window.location.pathname.includes('cart')) {
            window.location.reload();
        }
    }
}

// Update Cart Quantity
async function updateCartQty(serviceId, delta) {
    if (window.isLoggedIn) {
        const res = await apiRequest(window.baseUrl + 'cart?ajax=1', { action: 'update', service_id: serviceId, delta: delta });
        if (res.success) {
            updateCartUI(res.cart, res.subtotal);
            if (window.location.pathname.includes('cart')) {
                window.location.reload();
            }
        } else {
            showToast(res.message, "error");
        }
    } else {
        let cart = getLocalCart();
        const idx = cart.findIndex(item => item.id == serviceId);
        if (idx === -1) return;
        
        cart[idx].quantity += delta;
        if (cart[idx].quantity <= 0) {
            removeFromCart(serviceId);
            return;
        }
        setLocalCart(cart);
        fetchAndRenderLocalCart();
        if (window.location.pathname.includes('cart')) {
            window.location.reload();
        }
    }
}

// Toggle Favorite / Wishlist
async function toggleWishlist(serviceId) {
    if (window.isLoggedIn) {
        const res = await apiRequest(window.baseUrl + 'projects?ajax=1', { action: 'fav_toggle', service_id: serviceId });
        if (res.success) {
            showToast(res.message, "success");
            updateWishlistUI(res.favorites);
            updateWishlistButtons(serviceId, res.is_favorite);
        } else {
            showToast(res.message, "error");
        }
    } else {
        let wl = getLocalWishlist();
        let isFavorite = false;
        if (wl.includes(serviceId)) {
            wl = wl.filter(id => id != serviceId);
            showToast("Removed from favorites", "success");
        } else {
            wl.push(serviceId);
            showToast("Added to favorites!", "success");
            isFavorite = true;
        }
        setLocalWishlist(wl);
        fetchAndRenderLocalWishlist();
        updateWishlistButtons(serviceId, isFavorite);
    }
}

function updateWishlistButtons(serviceId, isFav) {
    const btns = document.querySelectorAll(`.product-wishlist-btn[data-id="${serviceId}"]`);
    btns.forEach(btn => {
        const icon = btn.querySelector(".iconify");
        if (isFav) {
            btn.classList.add("text-red-500");
            if (icon) icon.setAttribute("data-icon", "ph:heart-fill");
        } else {
            btn.classList.remove("text-red-500");
            if (icon) icon.setAttribute("data-icon", "ph:heart-bold");
        }
    });
}

// UI Cart Rendering
function updateCartUI(cart, subtotal) {
    const cartCountBadges = document.querySelectorAll(".cart-count");
    const cartDrawerItems = document.getElementById("cart-drawer-items");
    const cartSubtotalEl = document.getElementById("cart-subtotal");

    const totalQty = cart.reduce((sum, item) => sum + parseInt(item.quantity), 0);
    cartCountBadges.forEach(badge => {
        badge.textContent = totalQty;
        badge.style.display = totalQty > 0 ? "flex" : "none";
    });

    if (cartDrawerItems) {
        if (cart.length === 0) {
            cartDrawerItems.innerHTML = `
                <div class="text-center py-12 space-y-3">
                    <span class="iconify text-slate-300 dark:text-slate-600 text-5xl mx-auto block" data-icon="solar:bag-linear"></span>
                    <p class="text-sm text-slate-400 dark:text-slate-500">Your cart is empty.</p>
                </div>
            `;
            if (cartSubtotalEl) cartSubtotalEl.textContent = formatPKR(0);
            return;
        }

        cartDrawerItems.innerHTML = "";
        cart.forEach(item => {
            const itemRow = document.createElement("div");
            itemRow.className = "flex gap-4 p-4 rounded-[12px] bg-[#fafafc] dark:bg-[#2a2a2c]/40 border border-[#e0e0e0] dark:border-[#333333]/30 items-center justify-between";
            itemRow.innerHTML = `
                <img src="${window.baseUrl + item.image}" class="w-12 h-12 rounded-lg object-cover shrink-0 bg-slate-200 dark:bg-slate-800 border border-[#e0e0e0]" alt="${item.title}">
                <div class="flex-grow min-w-0 font-text">
                    <h5 class="text-sm font-semibold text-[#1d1d1f] dark:text-white truncate leading-tight">${item.title}</h5>
                    <div class="text-xs font-semibold text-[#0066cc] dark:text-[#2997ff] mt-0.5">${formatPKR(item.price)}</div>
                    <div class="flex items-center gap-2.5 mt-2 border border-[#e0e0e0] dark:border-[#333333] rounded-full px-2 py-0.5 w-fit bg-white dark:bg-[#272729]">
                        <button class="text-slate-400 hover:text-slate-700 dark:hover:text-white text-xs font-bold outline-none" onclick="updateCartQty('${item.service_id}', -1)">-</button>
                        <span class="text-xs font-bold">${item.quantity}</span>
                        <button class="text-slate-400 hover:text-slate-700 dark:hover:text-white text-xs font-bold outline-none" onclick="updateCartQty('${item.service_id}', 1)">+</button>
                    </div>
                </div>
                <button class="text-slate-400 hover:text-red-500 transition-colors text-lg p-1 shrink-0 focus:outline-none" onclick="removeFromCart('${item.service_id}')">
                    <span class="iconify" data-icon="solar:trash-can-bold"></span>
                </button>
            `;
            cartDrawerItems.appendChild(itemRow);
        });

        if (cartSubtotalEl) {
            cartSubtotalEl.textContent = formatPKR(subtotal);
        }

        const discountRowEl = document.getElementById("cart-drawer-discount-row");
        const discountAmountEl = document.getElementById("cart-drawer-discount-amount");
        const discountPercentEl = document.getElementById("cart-drawer-discount-percent");
        const grandTotalRowEl = document.getElementById("cart-drawer-grand-total-row");
        const grandTotalEl = document.getElementById("cart-drawer-grand-total");

        const taxCfg = window.DAMEOSAI_TAX || { name: 'Tax', rate: 0 };
        const taxRate = Math.max(0, parseFloat(taxCfg.rate) || 0);
        const taxLabelEl = document.getElementById("cart-drawer-tax-label");
        const taxAmountEl = document.getElementById("cart-drawer-tax-amount");
        const activeDisc = (typeof appliedDiscount !== 'undefined' && appliedDiscount > 0) ? appliedDiscount : 0;
        const discountAmount = activeDisc > 0 ? Math.round(subtotal * (activeDisc / 100)) : 0;
        const taxableAmount = Math.max(0, subtotal - discountAmount);
        const taxAmount = taxRate > 0 ? (taxableAmount * (taxRate / 100)) : 0;
        const grandTotal = taxableAmount + taxAmount;

        if (activeDisc > 0) {
            if (discountRowEl && discountAmountEl && discountPercentEl) {
                discountRowEl.classList.remove("hidden");
                discountPercentEl.textContent = activeDisc;
                discountAmountEl.textContent = formatPKR(discountAmount);
            }
        } else {
            if (discountRowEl) discountRowEl.classList.add("hidden");
        }
        if (taxLabelEl) taxLabelEl.textContent = `${taxCfg.name || 'Tax'} (${taxRate}%):`;
        if (taxAmountEl) taxAmountEl.textContent = formatPKR(taxAmount);
        if (grandTotalRowEl && grandTotalEl) {
            grandTotalRowEl.classList.remove("hidden");
            grandTotalEl.textContent = formatPKR(grandTotal);
        }
    }
}

// UI Wishlist Rendering
function updateWishlistUI(wl) {
    const wlCountBadges = document.querySelectorAll(".wishlist-count");
    const wlDrawerItems = document.getElementById("wishlist-drawer-items");

    const totalCount = wl.length;
    wlCountBadges.forEach(badge => {
        badge.textContent = totalCount;
        badge.style.display = totalCount > 0 ? "flex" : "none";
    });

    if (wlDrawerItems) {
        if (wl.length === 0) {
            wlDrawerItems.innerHTML = `
                <div class="text-center py-12 space-y-3">
                    <span class="iconify text-slate-300 dark:text-slate-600 text-5xl mx-auto block" data-icon="solar:heart-linear"></span>
                    <p class="text-sm text-slate-400 dark:text-slate-500">No favorite projects yet.</p>
                </div>
            `;
            return;
        }

        wlDrawerItems.innerHTML = "";
        wl.forEach(item => {
            const wlRow = document.createElement("div");
            wlRow.className = "flex gap-4 p-4 rounded-[12px] bg-[#fafafc] dark:bg-[#2a2a2c]/40 border border-[#e0e0e0] dark:border-[#333333]/30 items-center justify-between";
            wlRow.innerHTML = `
                <img src="${window.baseUrl + item.image}" class="w-12 h-12 rounded-lg object-cover shrink-0 bg-slate-200 dark:bg-slate-800 border border-[#e0e0e0]" alt="${item.title}">
                <div class="flex-grow min-w-0 font-text">
                    <h5 class="text-sm font-semibold text-[#1d1d1f] dark:text-white truncate leading-tight">${item.title}</h5>
                    <div class="text-xs font-semibold text-[#0066cc] dark:text-[#2997ff] mt-0.5">${formatPKR(item.price)}</div>
                    <div class="flex gap-2 mt-2">
                        <button class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold px-3 py-1 rounded-full text-[10px] transition-colors active-scale" onclick="addToCart('${item.service_id}')">Add to Cart</button>
                        <button class="text-[#7a7a7a] hover:text-red-500 text-xs font-medium focus:outline-none active-scale" onclick="toggleWishlist('${item.service_id}')">Remove</button>
                    </div>
                </div>
            `;
            wlDrawerItems.appendChild(wlRow);
        });
    }
}

// Fetch and Render Local Data (Guest mode)
async function fetchAndRenderLocalCart() {
    const cart = getLocalCart();
    if (cart.length === 0) {
        updateCartUI([], 0);
        return;
    }
    // Fetch products catalog from server dynamically
    try {
        const response = await fetch(window.baseUrl + 'projects?ajax=1&action=get_catalog');
        const data = await response.json();
        if (data.success) {
            const resolvedCart = [];
            let subtotal = 0;
            cart.forEach(localItem => {
                const srv = data.catalog.find(c => c.id == localItem.id);
                if (srv) {
                    resolvedCart.push({
                        service_id: srv.id,
                        title: srv.title,
                        price: srv.price,
                        image: srv.image,
                        quantity: localItem.quantity
                    });
                    subtotal += srv.price * localItem.quantity;
                }
            });
            updateCartUI(resolvedCart, subtotal);
        }
    } catch (e) {
        console.error("Local cart render failed", e);
    }
}

async function fetchAndRenderLocalWishlist() {
    const wl = getLocalWishlist();
    if (wl.length === 0) {
        updateWishlistUI([]);
        return;
    }
    try {
        const response = await fetch(window.baseUrl + 'projects?ajax=1&action=get_catalog');
        const data = await response.json();
        if (data.success) {
            const resolvedWL = [];
            wl.forEach(id => {
                const srv = data.catalog.find(c => c.id == id);
                if (srv) {
                    resolvedWL.push({
                        service_id: srv.id,
                        title: srv.title,
                        price: srv.price,
                        image: srv.image
                    });
                }
            });
            updateWishlistUI(resolvedWL);
        }
    } catch (e) {
        console.error("Local wishlist render failed", e);
    }
}

// Sync guest data to database on login detection
async function syncLocalDataToServer() {
    if (!window.isLoggedIn) return;
    
    const localCart = getLocalCart();
    const localWishlist = getLocalWishlist();
    
    let synced = false;
    
    if (localCart.length > 0) {
        const res = await apiRequest(window.baseUrl + 'cart?ajax=1', {
            action: 'sync',
            cart_json: JSON.stringify(localCart)
        });
        if (res.success) {
            localStorage.removeItem("dameosai_cart");
            updateCartUI(res.cart, res.subtotal);
            synced = true;
        }
    }
    
    if (localWishlist.length > 0) {
        const res = await apiRequest(window.baseUrl + 'projects?ajax=1', {
            action: 'fav_sync',
            wishlist_json: JSON.stringify(localWishlist)
        });
        if (res.success) {
            localStorage.removeItem("dameosai_wishlist");
            updateWishlistUI(res.favorites);
            synced = true;
        }
    }
    
    if (synced) {
        showToast("Synchronized cart and favorites with your account!", "success");
    }
}

// Fetch database cart/wishlist on load if logged in
async function loadUserData() {
    if (!window.isLoggedIn) return;
    
    try {
        const cartRes = await fetch(window.baseUrl + 'cart?ajax=1&action=get_cart');
        const cartData = await cartRes.json();
        if (cartData.success) {
            updateCartUI(cartData.cart, cartData.subtotal);
        }
        
        const favRes = await fetch(window.baseUrl + 'projects?ajax=1&action=get_favorites');
        const favData = await favRes.json();
        if (favData.success) {
            updateWishlistUI(favData.favorites);
            // Highlight hearts in DOM catalog
            favData.favorites.forEach(item => {
                updateWishlistButtons(item.service_id, true);
            });
        }
    } catch(e) {
        console.error("Load user data failed", e);
    }
}

// Quick view modal for services page
async function openQuickView(serviceId) {
    let modal = document.getElementById("quickview-modal");
    let overlay = document.getElementById("modal-overlay");

    if (!modal) {
        modal = document.createElement("div");
        modal.id = "quickview-modal";
        modal.className = "drawer fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-3xl bg-white dark:bg-[#272729] shadow-apple-product z-50 rounded-[18px] border border-[#e0e0e0] dark:border-[#333333] hidden flex flex-col max-h-[90vh]";
        document.body.appendChild(modal);
    }
    if (!overlay) {
        overlay = document.createElement("div");
        overlay.id = "modal-overlay";
        overlay.className = "drawer-overlay fixed inset-0 bg-slate-950/40 backdrop-blur-sm z-40 hidden";
        document.body.appendChild(overlay);
    }

    // Fetch details
    try {
        const response = await fetch(window.baseUrl + `projects?ajax=1&action=get_details&id=${serviceId}`);
        const data = await response.json();
        
        if (!data.success) {
            showToast(data.message, "error");
            return;
        }

        const service = data.service;
        
        // Wishlist state
        let isFav = false;
        if (window.isLoggedIn) {
            isFav = data.is_favorite;
        } else {
            isFav = getLocalWishlist().includes(serviceId);
        }

        let demoBtnHtml = service.demo_link ? 
            `<a href="${service.demo_link}" target="_blank" class="btn-secondary flex-grow text-sm flex items-center justify-center gap-2 rounded-full border border-[#e0e0e0] dark:border-[#333333] text-[#0066cc] bg-transparent active-scale"><span class="iconify" data-icon="solar:arrow-to-top-right-linear"></span> Live Demo</a>` : '';

        // Features parsing
        const featuresArray = service.features.split(',');
        let featuresHtml = '';
        featuresArray.forEach(f => {
            if (f.trim()) {
                featuresHtml += `<li class="flex items-center gap-2 text-sm text-[#7a7a7a] dark:text-[#f5f5f7] font-normal"><span class="iconify text-[#0066cc] shrink-0" data-icon="solar:check-circle-bold"></span>${h(f.trim())}</li>`;
            }
        });

        // Screenshots parsing
        let screenshotsHtml = '';
        if (service.screenshots) {
            try {
                const screenList = JSON.parse(service.screenshots);
                if (Array.isArray(screenList) && screenList.length > 0) {
                    screenshotsHtml = `<div class="space-y-1 mt-2 font-text">
                        <h5 class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Screenshots Preview</h5>
                        <div class="grid grid-cols-2 gap-2">`;
                    screenList.forEach(s => {
                        screenshotsHtml += `<img src="${window.baseUrl + s}" class="w-full rounded-[12px] object-cover border border-[#e0e0e0] dark:border-[#333333] shadow-sm" alt="screenshot">`;
                    });
                    screenshotsHtml += `</div></div>`;
                }
            } catch (err) {}
        }

        // Parse pricing discount details
        let isDiscounted = false;
        if (service.discounted_price && parseFloat(service.discounted_price) > 0 && service.original_price && parseFloat(service.original_price) > 0 && service.discount_end_time) {
            const endTime = parseCompatibleDate(service.discount_end_time).getTime();
            const now = new Date().getTime();
            if (endTime > now) {
                isDiscounted = true;
            }
        }

        let priceHtml = "";
        let timerHtml = "";
        if (isDiscounted) {
            priceHtml = `<div class="flex flex-col"><span class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 leading-tight">${formatPKR(service.discounted_price)}</span><span class="text-xs text-slate-405 line-through mt-0.5">${formatPKR(service.original_price)}</span></div>`;
            timerHtml = `<div class="bg-indigo-650 text-white py-1.5 px-3 text-[10px] font-bold rounded-lg flex items-center justify-between tracking-wide shadow-sm mt-3"><span class="flex items-center gap-1"><span class="iconify text-xs text-yellow-300 animate-bounce" data-icon="solar:fire-bold"></span>Discount Active Offer</span><span class="font-mono countdown-timer text-yellow-250 font-bold" data-endtime="${service.discount_end_time}">Loading...</span></div>`;
        } else {
            const activePrice = (service.original_price && parseFloat(service.original_price) > 0) ? service.original_price : service.price;
            priceHtml = `<h4 class="font-display font-semibold text-2xl text-[#1d1d1f] dark:text-white tracking-apple-tight">${formatPKR(activePrice)}</h4>`;
        }

        modal.innerHTML = `
            <div class="p-6 border-b border-[#e0e0e0] dark:border-[#333333] flex justify-between items-center shrink-0 font-text">
                <h3 class="font-display font-semibold text-lg text-[#1d1d1f] dark:text-white tracking-apple-tight">${h(service.title)}</h3>
                <button class="w-8 h-8 flex items-center justify-center rounded-full hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors" onclick="closeQuickView()"><span class="iconify text-xl" data-icon="material-symbols:close"></span></button>
            </div>
            <div class="flex-grow overflow-y-auto p-6 font-text">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 items-start">
                    <div class="space-y-4">
                        <img src="${window.baseUrl + service.image}" class="w-full rounded-[18px] object-cover aspect-video border border-[#e0e0e0] dark:border-[#333333] shadow-apple-product" alt="${h(service.title)}">
                        ${screenshotsHtml}
                    </div>
                    <div class="space-y-5">
                        <span class="inline-block px-3 py-1 rounded-full bg-[#fafafc] border border-[#e0e0e0] dark:bg-[#2a2a2c] dark:border-none text-[#7a7a7a] text-xs font-semibold uppercase tracking-wider">${h(service.category)}</span>
                        ${priceHtml}
                        ${timerHtml}
                        <p class="text-sm text-[#7a7a7a] font-normal leading-relaxed">${h(service.full_description)}</p>
                        
                        <div class="space-y-2">
                            <h5 class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Core Features</h5>
                            <ul class="grid grid-cols-1 gap-1">${featuresHtml}</ul>
                        </div>
                        
                        <div class="space-y-1">
                            <h5 class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Technology Stack</h5>
                            <div class="flex flex-wrap gap-1.5 pt-1">
                                ${service.tech_stack ? service.tech_stack.split(',').map(tech => `<span class="px-2.5 py-1 text-xs rounded-full bg-[#f5f5f7] dark:bg-[#2a2a2c] font-medium text-[#1d1d1f] dark:text-[#f5f5f7] border border-[#e0e0e0] dark:border-[#333333]">${h(tech.trim())}</span>`).join('') : ''}
                            </div>
                        </div>
                        
                        <div class="flex gap-3 pt-2">
                            ${(service.pricing_type === 'free' || parseFloat(service.price || 0) <= 0) ? `
                                <a href="${window.baseUrl}download?id=${service.id}" download="${slugify(service.title)}.zip" class="bg-emerald-600 hover:bg-emerald-700 text-white font-medium px-6 py-3 rounded-full transition-all flex-grow text-sm active-scale flex items-center justify-center gap-2 shadow-md" onclick="closeQuickView(); event.stopPropagation();">
                                    <svg class="w-4 h-4 shrink-0 fill-current" viewBox="0 0 24 24"><path fill-rule="evenodd" d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12ZM12 6.25C12.4142 6.25 12.75 6.58579 12.75 7V12.1893L14.4697 10.4697C14.7626 10.1768 15.2374 10.1768 15.5303 10.4697C15.8232 10.7626 15.8232 11.2374 15.5303 11.5303L12.5303 14.5303C12.3897 14.671 12.1989 14.75 12 14.75C11.8011 14.75 11.6103 14.671 11.4697 14.5303L8.46967 11.5303C8.17678 11.2374 8.17678 10.7626 8.46967 10.4697C8.76256 10.1768 9.23744 10.1768 9.53033 10.4697L11.25 12.1893V7C11.25 6.58579 11.5858 6.25 12 6.25ZM8 16.25C7.58579 16.25 7.25 16.5858 7.25 17C7.25 17.4142 7.58579 17.75 8 17.75H16C16.4142 17.75 16.75 17.4142 16.75 17C16.75 16.5858 16.4142 16.25 16 16.25H8Z" clip-rule="evenodd"/></svg>
                                    <span>Free Download</span>
                                </a>
                            ` : `
                                <button class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-medium px-6 py-3 rounded-full transition-all flex-grow text-sm active-scale" onclick="addToCart('${service.id}'); closeQuickView();">Add to Cart</button>
                            `}
                            ${demoBtnHtml}
                            <button class="w-12 h-12 flex items-center justify-center rounded-full border border-[#e0e0e0] dark:border-[#333333] text-[#7a7a7a] hover:bg-[#f5f5f7] dark:hover:bg-[#2a2a2c] transition-colors ${isFav ? 'text-red-500' : ''}" onclick="toggleWishlist('${service.id}')">
                                <span class="iconify text-lg" data-icon="${isFav ? 'ph:heart-fill' : 'ph:heart-bold'}"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;

        modal.classList.remove("hidden");
        modal.classList.add("open");
        if (window.Iconify && typeof window.Iconify.scan === 'function') {
            window.Iconify.scan(modal);
        }
        overlay.classList.remove("hidden");
        overlay.classList.add("active");
        overlay.onclick = closeQuickView;

    } catch (e) {
        showToast("Failed to load details.", "error");
    }
}

function closeQuickView() {
    const modal = document.getElementById("quickview-modal");
    const overlay = document.getElementById("modal-overlay");
    if (modal) {
        modal.classList.add("hidden");
        modal.classList.remove("open");
    }
    if (overlay) {
        overlay.classList.add("hidden");
        overlay.classList.remove("active");
    }
}

// XSS Escaper helper in JS
function h(text) {
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, function(m) { return map[m]; });
}

// Cross-browser Date Parser (safari/webkit compatible YYYY/MM/DD HH:mm:ss format)
function parseCompatibleDate(dateStr) {
    if (!dateStr) return new Date(NaN);
    const formatted = dateStr.replace(/-/g, '/').replace('T', ' ');
    return new Date(formatted);
}

// Drawer overlay bindings
function initDrawerTriggers() {
    const cartOpenBtn = document.getElementById("cart-open-btn");
    const cartCloseBtn = document.getElementById("cart-close-btn");
    const cartDrawer = document.getElementById("cart-drawer");

    const wlOpenBtn = document.getElementById("wishlist-open-btn");
    const wlCloseBtn = document.getElementById("wishlist-close-btn");
    const wishlistDrawer = document.getElementById("wishlist-drawer");

    const drawerOverlay = document.getElementById("drawer-overlay");

    if (cartOpenBtn && cartDrawer) {
        cartOpenBtn.addEventListener("click", () => {
            cartDrawer.classList.add("open");
            if (drawerOverlay) drawerOverlay.classList.add("active");
            if (wishlistDrawer) wishlistDrawer.classList.remove("open");
        });
    }

    if (wlOpenBtn && wishlistDrawer) {
        wlOpenBtn.addEventListener("click", () => {
            wishlistDrawer.classList.add("open");
            if (drawerOverlay) drawerOverlay.classList.add("active");
            if (cartDrawer) cartDrawer.classList.remove("open");
        });
    }

    [cartCloseBtn, wlCloseBtn, drawerOverlay].forEach(btn => {
        if (btn) {
            btn.addEventListener("click", () => {
                if (cartDrawer) cartDrawer.classList.remove("open");
                if (wishlistDrawer) wishlistDrawer.classList.remove("open");
                if (drawerOverlay) drawerOverlay.classList.remove("active");
            });
        }
    });
}

// Navigation & Bottom Bar Toggles
function initMobileMenu() {
    const mobileBtn = document.querySelector(".mobile-menu-btn");
    const navMenu = document.querySelector(".nav-menu");
    
    if (mobileBtn && navMenu) {
        mobileBtn.addEventListener("click", () => {
            const isExpanded = mobileBtn.getAttribute("aria-expanded") === "true";
            mobileBtn.setAttribute("aria-expanded", String(!isExpanded));
            mobileBtn.setAttribute("aria-label", isExpanded ? "Open navigation menu" : "Close navigation menu");
            navMenu.classList.toggle("hidden", isExpanded);
        });
        navMenu.addEventListener("keydown", (event) => {
            if (event.key === "Escape") {
                navMenu.classList.add("hidden");
                mobileBtn.setAttribute("aria-expanded", "false");
                mobileBtn.setAttribute("aria-label", "Open navigation menu");
                mobileBtn.focus();
            }
        });
    }
}

// Mobile Bottom Nav Triggers
function initMobileBottomNav() {
    const mobileWishlistBtn = document.getElementById("mobile-wishlist-btn");
    if (mobileWishlistBtn) {
        mobileWishlistBtn.addEventListener("click", () => {
            const wishlistDrawer = document.getElementById("wishlist-drawer");
            const drawerOverlay = document.getElementById("drawer-overlay");
            const cartDrawer = document.getElementById("cart-drawer");
            if (wishlistDrawer && drawerOverlay) {
                wishlistDrawer.classList.add("open");
                drawerOverlay.classList.add("active");
                if (cartDrawer) cartDrawer.classList.remove("open");
            }
        });
    }

    const mobileCartBtn = document.getElementById("mobile-cart-btn");
    if (mobileCartBtn) {
        mobileCartBtn.addEventListener("click", () => {
            const cartDrawer = document.getElementById("cart-drawer");
            const drawerOverlay = document.getElementById("drawer-overlay");
            const wishlistDrawer = document.getElementById("wishlist-drawer");
            if (cartDrawer && drawerOverlay) {
                cartDrawer.classList.add("open");
                drawerOverlay.classList.add("active");
                if (wishlistDrawer) wishlistDrawer.classList.remove("open");
            }
        });
    }

    const mobileAccountBtn = document.getElementById("mobile-account-btn");
    if (mobileAccountBtn) {
        mobileAccountBtn.addEventListener("click", () => {
            window.location.href = window.baseUrl + "auth/login";
        });
    }
}

// Account User Dropdown (Navbar Dropdown)
function initAccountDropdown() {
    const btn = document.getElementById("account-dropdown-btn");
    const menu = document.getElementById("account-dropdown-menu");
    if (btn && menu) {
        btn.addEventListener("click", (e) => {
            e.stopPropagation();
            const expanded = btn.getAttribute("aria-expanded") === "true";
            btn.setAttribute("aria-expanded", String(!expanded));
            menu.classList.toggle("hidden", expanded);
        });
        document.addEventListener("click", (event) => {
            if (btn.contains(event.target) || menu.contains(event.target)) return;
            menu.classList.add("hidden");
            btn.setAttribute("aria-expanded", "false");
        });
        btn.addEventListener("keydown", (event) => {
            if (event.key === "Escape") {
                menu.classList.add("hidden");
                btn.setAttribute("aria-expanded", "false");
            }
        });
    }
}

// Dom Content Loaded Trigger
document.addEventListener("DOMContentLoaded", () => {
    initTheme();
    initDrawerTriggers();
    initMobileMenu();
    initMobileBottomNav();
    initAccountDropdown();
    
    // Global Countdown Timer Runner
    const timers = document.querySelectorAll(".countdown-timer");
    if (timers.length > 0 || document.getElementById("product-catalog-grid")) {
        function updateGlobalTimers() {
            const activeTimers = document.querySelectorAll(".countdown-timer");
            const now = new Date().getTime();
            activeTimers.forEach(timer => {
                const endTimeStr = timer.getAttribute("data-endtime");
                if (!endTimeStr) return;
                
                const endTime = parseCompatibleDate(endTimeStr).getTime();
                const distance = endTime - now;
                
                if (distance < 0) {
                    timer.innerHTML = "Expired";
                    timer.classList.add("text-rose-500");
                    return;
                }
                
                const days = Math.floor(distance / (1000 * 60 * 60 * 24));
                const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                const seconds = Math.floor((distance % (1000 * 60)) / 1000);
                
                let displayStr = "";
                if (days > 0) displayStr += days + "d ";
                displayStr += String(hours).padStart(2, '0') + "h " + 
                              String(minutes).padStart(2, '0') + "m " + 
                              String(seconds).padStart(2, '0') + "s";
                              
                timer.innerHTML = displayStr;
            });
        }
        updateGlobalTimers();
        setInterval(updateGlobalTimers, 1000);
    }
    
    // Initialize Catalog Page System
    initCatalog();
    
    // Data Loading Pipeline
    if (window.isLoggedIn) {
        syncLocalDataToServer().then(() => loadUserData());
    } else {
        fetchAndRenderLocalCart();
        fetchAndRenderLocalWishlist();
    }

    // Helper function to handle AJAX newsletter submission
    function bindNewsletterSubmit(formId) {
        const form = document.getElementById(formId);
        if (form) {
            form.addEventListener("submit", (e) => {
                e.preventDefault();
                const emailInput = form.querySelector("input[name='email']");
                const submitBtn = form.querySelector("button[type='submit']");
                if (emailInput && emailInput.value) {
                    const email = emailInput.value;
                    const originalBtnHtml = submitBtn.innerHTML;
                    
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = "Subscribing...";
                    
                    const formData = new FormData();
                    formData.append('email', email);
                    
                    fetch((window.baseUrl || './') + 'subscribe?ajax=1', {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                    .then(res => res.json())
                    .then(data => {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = originalBtnHtml;
                        if (data.success) {
                            showToast(data.message, "success");
                            emailInput.value = "";
                        } else {
                            showToast(data.message, "error");
                        }
                    })
                    .catch(err => {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = originalBtnHtml;
                        showToast("An error occurred. Please try again.", "error");
                    });
                }
            });
        }
    }

    bindNewsletterSubmit("newsletter-form");
    bindNewsletterSubmit("footer-subscribe-form");

    // Check for subscriber query parameters on redirect
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('subscribed')) {
        showToast("Thank you for subscribing!", "success");
        window.history.replaceState({}, document.title, window.location.pathname);
    } else if (urlParams.has('subscribe_error')) {
        const error = urlParams.get('subscribe_error');
        if (error === 'invalid') {
            showToast("Invalid email address.", "error");
        } else if (error === 'duplicate') {
            showToast("You are already subscribed!", "error");
        } else {
            showToast("Failed to subscribe. Please try again.", "error");
        }
        window.history.replaceState({}, document.title, window.location.pathname);
    }
});

// =======================================================
// DYNAMIC CATALOG SYSTEM (projects.php)
// =======================================================
let catalogData = [];

async function initCatalog() {
    const grid = document.getElementById("product-catalog-grid");
    if (!grid) return;

    const searchInput = document.getElementById("search-product");
    const sortDropdown = document.getElementById("sort-products");
    const priceSlider = document.getElementById("filter-price-slider");
    const priceValue = document.getElementById("filter-price-value");

    try {
        const response = await fetch(window.baseUrl + 'projects?ajax=1&action=get_catalog');
        const data = await response.json();
        if (data.success) {
            catalogData = data.catalog;
            
            // Check for category filter from URL (e.g. ?cat=fullstack)
            const urlParams = new URLSearchParams(window.location.search);
            const catParam = urlParams.get('cat');
            if (catParam) {
                const chk = document.querySelector(`.filter-category-chk[value="${catParam}"]`);
                if (chk) {
                    chk.checked = true;
                }
            }
            
            filterAndSort();
        } else {
            grid.innerHTML = `<div class="col-span-full text-center py-12 text-slate-450">Failed to load catalog items.</div>`;
        }
    } catch (e) {
        grid.innerHTML = `<div class="col-span-full text-center py-12 text-slate-450">Failed to connect to the marketplace.</div>`;
    }

    function filterAndSort() {
        let filtered = [...catalogData];

        if (searchInput) {
            const query = searchInput.value.toLowerCase().trim();
            if (query) {
                filtered = filtered.filter(item => 
                    item.title.toLowerCase().includes(query) ||
                    item.short_description.toLowerCase().includes(query) ||
                    item.tech_stack.toLowerCase().includes(query)
                );
            }
        }

        const selectedCategories = Array.from(document.querySelectorAll(".filter-category-chk:checked")).map(chk => chk.value);
        if (selectedCategories.length > 0) {
            filtered = filtered.filter(item => selectedCategories.includes(item.category));
        }

        const selectedStacks = Array.from(document.querySelectorAll(".filter-stack-chk:checked")).map(chk => chk.value);
        if (selectedStacks.length > 0) {
            filtered = filtered.filter(item => {
                const itemStack = item.tech_stack.toLowerCase();
                return selectedStacks.some(stack => {
                    if (stack === 'laravel') {
                        return itemStack.includes('laravel') || itemStack.includes('php');
                    } else if (stack === 'nextjs') {
                        return itemStack.includes('next.js') || itemStack.includes('node') || itemStack.includes('nextjs');
                    } else if (stack === 'flutter') {
                        return itemStack.includes('flutter') || itemStack.includes('dart') || itemStack.includes('react native');
                    } else if (stack === 'react-html') {
                        return itemStack.includes('react') || itemStack.includes('html') || itemStack.includes('vanilla js') || itemStack.includes('js') || itemStack.includes('css');
                    }
                    return itemStack.includes(stack);
                });
            });
        }

        if (priceSlider) {
            const maxPrice = parseFloat(priceSlider.value);
            if (priceValue) priceValue.textContent = formatPKR(maxPrice);
            filtered = filtered.filter(item => parseFloat(item.price) <= maxPrice);
        }

        if (sortDropdown) {
            const sortVal = sortDropdown.value;
            if (sortVal === "price-low") {
                filtered.sort((a, b) => parseFloat(a.price) - parseFloat(b.price));
            } else if (sortVal === "price-high") {
                filtered.sort((a, b) => parseFloat(b.price) - parseFloat(a.price));
            } else if (sortVal === "rating") {
                filtered.sort((a, b) => b.featured - a.featured);
            } else {
                filtered.sort((a, b) => b.best_seller - a.best_seller);
            }
        }

        renderCatalog(filtered);
    }

    if (searchInput) searchInput.addEventListener("input", filterAndSort);
    if (sortDropdown) sortDropdown.addEventListener("change", filterAndSort);
    if (priceSlider) priceSlider.addEventListener("input", filterAndSort);

    document.querySelectorAll(".filter-category-chk").forEach(chk => chk.addEventListener("change", filterAndSort));
    document.querySelectorAll(".filter-stack-chk").forEach(chk => chk.addEventListener("change", filterAndSort));
}

function slugify(text) {
    return text.toString().toLowerCase()
        .replace(/\s+/g, '-')           // Replace spaces with -
        .replace(/[^\w\-]+/g, '')       // Remove all non-word chars
        .replace(/\-\-+/g, '-')         // Replace multiple - with single -
        .replace(/^-+/, '')             // Trim - from start
        .replace(/-+$/, '');            // Trim - from end
}

function renderCatalog(items) {
    const grid = document.getElementById("product-catalog-grid");
    if (!grid) return;

    if (items.length === 0) {
        grid.innerHTML = `<div class="col-span-full text-center py-16 text-[#7a7a7a] dark:text-slate-400 font-text">
            <span class="iconify text-6xl mx-auto block mb-4 text-[#0066cc]" data-icon="solar:emoji-funny-sad-linear"></span>
            No products match your search criteria.
        </div>`;
        return;
    }

    grid.innerHTML = "";
    items.forEach(item => {
        const card = document.createElement("div");
        card.className = "bg-white dark:bg-[#272729] border border-[#e0e0e0] dark:border-[#333333] rounded-[18px] overflow-hidden flex flex-col h-full group p-6 hover:shadow-md hover:border-slate-350 dark:hover:border-[#444] transition-all duration-300 shadow-sm";
        
        let badgesHtml = "";
        if (item.featured == 1) {
            badgesHtml += `<span class="bg-[#0066cc] text-white text-[9px] font-bold px-2 py-0.5 rounded-full">Featured</span>`;
        }
        if (item.best_seller == 1) {
            badgesHtml += `<span class="bg-[#f5f5f7] text-[#1d1d1f] border border-[#e0e0e0] dark:bg-[#3a3a3c] dark:text-[#f5f5f7] dark:border-none text-[9px] font-bold px-2 py-0.5 rounded-full">Best Seller</span>`;
        }

        let techHtml = "";
        if (item.tech_stack) {
            const tags = item.tech_stack.split(',');
            tags.forEach(tag => {
                const trimmedTag = tag.trim();
                if (trimmedTag !== '') {
                    techHtml += `<span class="inline-block px-2.5 py-0.5 rounded-full bg-[#f5f5f7] dark:bg-[#3a3a3c] text-[10px] font-medium text-[#333333] dark:text-[#f5f5f7] border border-[#e0e0e0]/70 dark:border-none shrink-0">${h(trimmedTag)}</span>`;
                }
            });
        }

        // Use server-computed resolve_service_pricing() flags when available
        const isFree = (typeof item.allow_free_download === 'boolean')
            ? item.allow_free_download
            : (item.pricing_type === 'free');
        const is100Discount = Boolean(item.is_100_discount);

        let isDiscounted = false;
        if (typeof item.is_discounted === 'boolean') {
            isDiscounted = item.is_discounted;
        } else if (!isFree && item.discounted_price && parseFloat(item.discounted_price) > 0 && item.original_price && parseFloat(item.original_price) > 0 && item.discount_end_time) {
            const endTime = parseCompatibleDate(item.discount_end_time).getTime();
            const now = new Date().getTime();
            if (endTime > now) {
                isDiscounted = true;
            }
        }

        let priceHtml = "";
        let actionBtnHtml = "";
        let timerHtml = "";

        if (isFree) {
            priceHtml = is100Discount
                ? `<div class="flex flex-col"><span class="text-[15px] font-bold text-emerald-600 dark:text-emerald-400">Free Download</span><span class="text-[10px] text-slate-400 line-through">${formatPKR(item.original_price)}</span></div>`
                : `<span class="text-[15px] font-bold text-emerald-600 dark:text-emerald-400">Free Download</span>`;
            if (is100Discount && item.discount_end_time) {
                timerHtml = `<div class="absolute bottom-2 left-2 right-2 bg-indigo-600/90 backdrop-blur-xs text-white py-1.5 px-2.5 text-[9px] font-bold rounded-lg flex items-center justify-between tracking-wide shadow-sm"><span class="flex items-center gap-0.5"><span class="iconify text-[10px] text-yellow-300 animate-bounce" data-icon="solar:fire-bold"></span>100% OFF</span><span class="font-mono countdown-timer text-yellow-250 font-bold" data-endtime="${String(item.discount_end_time).replace(' ', 'T')}">Loading...</span></div>`;
            }
            actionBtnHtml = `
                <a href="${window.baseUrl}download?id=${item.id}" download="${slugify(item.title)}.zip" class="h-8 px-3 rounded-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-all flex items-center gap-1.5 active-scale shadow-sm" title="Free Download" onclick="handleFreeDownloadClick(event, '${item.id}', '${window.baseUrl}download?id=${item.id}');">
                    <svg class="w-3.5 h-3.5 shrink-0 inline-block fill-current" viewBox="0 0 24 24"><path fill-rule="evenodd" d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12ZM12 6.25C12.4142 6.25 12.75 6.58579 12.75 7V12.1893L14.4697 10.4697C14.7626 10.1768 15.2374 10.1768 15.5303 10.4697C15.8232 10.7626 15.8232 11.2374 15.5303 11.5303L12.5303 14.5303C12.3897 14.671 12.1989 14.75 12 14.75C11.8011 14.75 11.6103 14.671 11.4697 14.5303L8.46967 11.5303C8.17678 11.2374 8.17678 10.7626 8.46967 10.4697C8.76256 10.1768 9.23744 10.1768 9.53033 10.4697L11.25 12.1893V7C11.25 6.58579 11.5858 6.25 12 6.25ZM8 16.25C7.58579 16.25 7.25 16.5858 7.25 17C7.25 17.4142 7.58579 17.75 8 17.75H16C16.4142 17.75 16.75 17.4142 16.75 17C16.75 16.5858 16.4142 16.25 16 16.25H8Z" clip-rule="evenodd"/></svg>
                    <span>Download</span>
                </a>
            `;
        } else if (isDiscounted) {
            priceHtml = `<div class="flex flex-col"><span class="text-[16px] font-bold text-emerald-600 dark:text-emerald-400">${formatPKR(item.discounted_price)}</span><span class="text-[10px] text-slate-400 line-through">${formatPKR(item.original_price)}</span></div>`;
            timerHtml = item.discount_end_time ? `<div class="absolute bottom-2 left-2 right-2 bg-indigo-600/90 backdrop-blur-xs text-white py-1.5 px-2.5 text-[9px] font-bold rounded-lg flex items-center justify-between tracking-wide shadow-sm"><span class="flex items-center gap-0.5"><span class="iconify text-[10px] text-yellow-300 animate-bounce" data-icon="solar:fire-bold"></span>Promo Offer</span><span class="font-mono countdown-timer text-yellow-250 font-bold" data-endtime="${String(item.discount_end_time).replace(' ', 'T')}">Loading...</span></div>` : '';
            actionBtnHtml = `
                <button class="w-8 h-8 rounded-full bg-[#0066cc]/10 hover:bg-[#0066cc] dark:bg-[#2997ff]/10 dark:hover:bg-[#2997ff] text-[#0066cc] dark:text-[#2997ff] hover:text-white dark:hover:text-[#1d1d1f] transition-all flex items-center justify-center active-scale shadow-sm" title="Add to Cart" onclick="addToCart('${item.id}'); event.stopPropagation();">
                    <span class="iconify text-base" data-icon="solar:bag-bold"></span>
                </button>
            `;
        } else {
            const activePrice = (item.original_price && parseFloat(item.original_price) > 0) ? item.original_price : item.price;
            priceHtml = `<span class="text-[17px] font-normal text-[#1d1d1f] dark:text-white">${formatPKR(activePrice)}</span>`;
            actionBtnHtml = `
                <button class="w-8 h-8 rounded-full bg-[#0066cc]/10 hover:bg-[#0066cc] dark:bg-[#2997ff]/10 dark:hover:bg-[#2997ff] text-[#0066cc] dark:text-[#2997ff] hover:text-white dark:hover:text-[#1d1d1f] transition-all flex items-center justify-center active-scale shadow-sm" title="Add to Cart" onclick="addToCart('${item.id}'); event.stopPropagation();">
                    <span class="iconify text-base" data-icon="solar:bag-bold"></span>
                </button>
            `;
        }

        const localeBase = window.localeBaseUrl || window.baseUrl;
        card.innerHTML = `
            <div class="relative aspect-square bg-[#f5f5f7] dark:bg-[#2a2a2c] rounded-[12px] overflow-hidden shrink-0 flex items-center justify-center p-4 cursor-pointer" onclick="window.location.href='${localeBase}projects/${slugify(item.title)}'">
                <img src="${window.baseUrl + item.image}" alt="${h(item.title)}" class="max-h-full max-w-full object-contain group-hover:scale-102 transition-transform duration-500 shadow-apple-product rounded-[12px]">
                <div class="absolute top-2 left-2 flex flex-col gap-1">
                    ${badgesHtml}
                </div>
                ${timerHtml}
                <button class="absolute top-2 right-2 w-7 h-7 rounded-full bg-white dark:bg-[#272729] border border-[#e0e0e0] dark:border-[#333333] hover:text-[#0066cc] transition-colors flex items-center justify-center text-[#7a7a7a] shadow-sm product-wishlist-btn" data-id="${item.id}" onclick="toggleWishlist('${item.id}'); event.stopPropagation();">
                    <span class="iconify text-sm" data-icon="ph:heart-bold"></span>
                </button>
            </div>
            <div class="flex flex-col flex-grow pt-4 font-text">
                <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">${h(item.category)}</span>
                <h4 class="font-display font-semibold text-[17px] text-[#1d1d1f] dark:text-white leading-snug hover:text-[#0066cc] dark:hover:text-[#2997ff] cursor-pointer flex-grow" onclick="window.location.href='${localeBase}projects/${slugify(item.title)}'">${h(item.title)}</h4>
                <p class="text-xs text-[#7a7a7a] line-clamp-2 mt-2 leading-relaxed font-normal">${h(item.short_description)}</p>
                <div class="flex flex-wrap gap-1 mt-2.5 overflow-hidden">
                    ${techHtml}
                </div>
                <div class="flex justify-between items-center mt-5 pt-3 border-t border-[#e0e0e0] dark:border-[#333333]/30 shrink-0">
                    ${priceHtml}
                    ${actionBtnHtml}
                </div>
            </div>
        `;
        grid.appendChild(card);
    });

    if (window.AOS) window.AOS.refreshHard();

    if (window.Iconify && typeof window.Iconify.scan === 'function') {
        window.Iconify.scan(grid);
    }

    if (window.isLoggedIn) {
        fetch(window.baseUrl + 'projects?ajax=1&action=get_favorites')
            .then(res => res.json())
            .then(favData => {
                if (favData.success) {
                    favData.favorites.forEach(item => {
                        updateWishlistButtons(item.service_id, true);
                    });
                }
            })
            .catch(err => console.error(err));
    } else {
        getLocalWishlist().forEach(id => {
            updateWishlistButtons(id, true);
        });
    }
}

// =======================================================
// CART EXTRA ACTIONS & PROMO ENGINE (cart.php)
// =======================================================
let appliedDiscount = parseFloat(sessionStorage.getItem("applied_discount") || "0");
let appliedCouponCode = sessionStorage.getItem("applied_coupon") || "";

async function clearCart(bypass = false) {
    if (!bypass && typeof openEmptyCartModal === 'function') {
        openEmptyCartModal();
        return;
    }
    if (!bypass && !confirm("Are you sure you want to empty your shopping cart?")) return;
    
    if (window.isLoggedIn) {
        const res = await apiRequest(window.baseUrl + 'cart?ajax=1', { action: 'clear' });
        if (res.success) {
            showToast(res.message, "success");
            updateCartUI([], 0);
            window.location.reload();
        } else {
            showToast(res.message, "error");
        }
    } else {
        setLocalCart([]);
        showToast("Cart emptied.", "success");
        fetchAndRenderLocalCart();
        window.location.reload();
    }
}

function calculateCartTotals(subtotal) {
    const subtotalEl = document.getElementById("summary-subtotal");
    const discountRow = document.getElementById("summary-discount-row");
    const discountPercentEl = document.getElementById("summary-discount-percent");
    const discountAmountEl = document.getElementById("summary-discount-amount");
    const grandTotalEl = document.getElementById("summary-grand-total");
    const couponInput = document.getElementById("coupon-input");
    const feedback = document.getElementById("coupon-feedback");

    // Drawer elements
    const drawerSubtotalEl = document.getElementById("cart-subtotal");
    const drawerDiscountRowEl = document.getElementById("cart-drawer-discount-row");
    const drawerDiscountAmountEl = document.getElementById("cart-drawer-discount-amount");
    const drawerDiscountPercentEl = document.getElementById("cart-drawer-discount-percent");
    const drawerGrandTotalRowEl = document.getElementById("cart-drawer-grand-total-row");
    const drawerGrandTotalEl = document.getElementById("cart-drawer-grand-total");

    if (drawerSubtotalEl) {
        drawerSubtotalEl.textContent = formatPKR(subtotal);
    }

    if (appliedDiscount > 0) {
        const discountAmount = Math.round(subtotal * (appliedDiscount / 100));
        const grandTotal = subtotal - discountAmount;

        if (drawerDiscountRowEl && drawerDiscountAmountEl && drawerDiscountPercentEl) {
            drawerDiscountRowEl.classList.remove("hidden");
            drawerDiscountPercentEl.textContent = appliedDiscount;
            drawerDiscountAmountEl.textContent = formatPKR(discountAmount);
        }
        if (drawerGrandTotalRowEl && drawerGrandTotalEl) {
            drawerGrandTotalRowEl.classList.remove("hidden");
            drawerGrandTotalEl.textContent = formatPKR(grandTotal);
        }
    } else {
        if (drawerDiscountRowEl) drawerDiscountRowEl.classList.add("hidden");
        if (drawerGrandTotalRowEl) drawerGrandTotalRowEl.classList.add("hidden");
    }

    if (!subtotalEl || !grandTotalEl) return;

    subtotalEl.textContent = formatPKR(subtotal);

    const taxCfg = window.DAMEOSAI_TAX || { name: 'Tax', rate: 0 };
    const taxRate = Math.max(0, parseFloat(taxCfg.rate) || 0);
    const summaryTaxLabel = document.getElementById("summary-tax-label");
    const summaryTaxAmount = document.getElementById("summary-tax-amount");
    const drawerTaxLabel = document.getElementById("cart-drawer-tax-label");
    const drawerTaxAmount = document.getElementById("cart-drawer-tax-amount");

    const couponBtn = document.getElementById("coupon-btn");

    if (appliedDiscount > 0) {
        const discountAmount = subtotal * (appliedDiscount / 100);
        const taxable = Math.max(0, subtotal - discountAmount);
        const taxAmount = taxRate > 0 ? (taxable * (taxRate / 100)) : 0;
        const grandTotal = taxable + taxAmount;

        if (discountRow) discountRow.classList.remove("hidden");
        if (discountPercentEl) discountPercentEl.textContent = appliedDiscount;
        if (discountAmountEl) discountAmountEl.textContent = formatPKR(discountAmount).replace(/^[^\d]+/, '').trim();
        if (summaryTaxLabel) summaryTaxLabel.textContent = `${taxCfg.name || 'Tax'} (${taxRate}%):`;
        if (summaryTaxAmount) summaryTaxAmount.textContent = formatPKR(taxAmount);
        if (drawerTaxLabel) drawerTaxLabel.textContent = `${taxCfg.name || 'Tax'} (${taxRate}%):`;
        if (drawerTaxAmount) drawerTaxAmount.textContent = formatPKR(taxAmount);
        if (drawerGrandTotalRowEl && drawerGrandTotalEl) {
            drawerGrandTotalRowEl.classList.remove("hidden");
            drawerGrandTotalEl.textContent = formatPKR(grandTotal);
        }
        grandTotalEl.textContent = formatPKR(grandTotal);

        if (couponInput) {
            couponInput.value = appliedCouponCode;
            couponInput.disabled = true;
        }
        if (couponBtn) {
            couponBtn.innerHTML = `<span class="iconify text-base text-red-500 hover:text-red-700" data-icon="solar:close-circle-bold"></span>`;
            couponBtn.title = "Remove Promo Code";
            couponBtn.className = "bg-transparent hover:bg-red-50 dark:hover:bg-red-950/20 px-3.5 py-2 rounded-xl transition-all shrink-0 flex items-center justify-center cursor-pointer";
        }
        if (feedback) {
            feedback.className = "text-xs text-emerald-600 dark:text-emerald-400 mt-1 font-semibold";
            feedback.textContent = `Promo code "${appliedCouponCode}" applied: ${appliedDiscount}% OFF!`;
        }
    } else {
        const taxAmount = taxRate > 0 ? (subtotal * (taxRate / 100)) : 0;
        const grandTotal = subtotal + taxAmount;
        if (discountRow) discountRow.classList.add("hidden");
        if (summaryTaxLabel) summaryTaxLabel.textContent = `${taxCfg.name || 'Tax'} (${taxRate}%):`;
        if (summaryTaxAmount) summaryTaxAmount.textContent = formatPKR(taxAmount);
        if (drawerTaxLabel) drawerTaxLabel.textContent = `${taxCfg.name || 'Tax'} (${taxRate}%):`;
        if (drawerTaxAmount) drawerTaxAmount.textContent = formatPKR(taxAmount);
        if (drawerGrandTotalRowEl && drawerGrandTotalEl) {
            drawerGrandTotalRowEl.classList.remove("hidden");
            drawerGrandTotalEl.textContent = formatPKR(grandTotal);
        }
        grandTotalEl.textContent = formatPKR(grandTotal);
        if (couponInput) {
            couponInput.disabled = false;
        }
        if (couponBtn) {
            couponBtn.innerHTML = "Apply";
            couponBtn.title = "Apply Promo Code";
            couponBtn.className = "bg-indigo-600 hover:bg-indigo-700 dark:bg-indigo-950/40 dark:hover:bg-indigo-900/60 text-white dark:text-indigo-300 font-bold px-4 py-2 rounded-xl text-xs transition-colors shrink-0 flex items-center justify-center min-w-[64px]";
        }
    }
}

async function applyCoupon() {
    const input = document.getElementById("coupon-input");
    const feedback = document.getElementById("coupon-feedback");
    if (!input || !feedback) return;

    const code = input.value.trim().toUpperCase();
    if (!code) {
        feedback.className = "text-xs text-red-500 mt-1";
        feedback.textContent = "Please enter a coupon code.";
        return;
    }

    try {
        const formData = new FormData();
        formData.append("action", "validate_coupon");
        formData.append("code", code);

        const response = await fetch(window.baseUrl + 'cart?ajax=1', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        });
        const data = await response.json();

        if (data.success) {
            appliedDiscount = data.discount;
            appliedCouponCode = code;
            sessionStorage.setItem("applied_discount", appliedDiscount);
            sessionStorage.setItem("applied_coupon", appliedCouponCode);

            feedback.className = "text-xs text-emerald-600 dark:text-emerald-400 mt-1 font-semibold";
            feedback.textContent = `Promo code "${code}" applied: ${appliedDiscount}% OFF!`;
            
            // Recalculate totals
            const subtotalText = document.getElementById("summary-subtotal").textContent;
            const subtotalVal = parseFloat(subtotalText.replace(/[^\d]/g, ""));
            calculateCartTotals(subtotalVal);
            showToast("Discount coupon applied!", "success");
        } else {
            feedback.className = "text-xs text-red-500 mt-1";
            feedback.textContent = data.message || "Invalid promo code.";
        }
    } catch (e) {
        console.error("Coupon validation error:", e);
        feedback.className = "text-xs text-red-500 mt-1";
        feedback.textContent = "Coupon validation server error.";
    }
}

function removeCoupon() {
    appliedDiscount = 0;
    appliedCouponCode = "";
    sessionStorage.removeItem("applied_discount");
    sessionStorage.removeItem("applied_coupon");

    const input = document.getElementById("coupon-input");
    const feedback = document.getElementById("coupon-feedback");
    
    if (input) {
        input.value = "";
        input.disabled = false;
    }
    if (feedback) {
        feedback.className = "text-xs text-slate-500 mt-1";
        feedback.textContent = "";
    }

    const subtotalEl = document.getElementById("summary-subtotal");
    if (subtotalEl) {
        const subtotalVal = parseFloat(subtotalEl.textContent.replace(/[^\d]/g, ""));
        calculateCartTotals(subtotalVal);
    }
    showToast("Discount coupon removed.", "success");
}

function handleCouponAction() {
    if (appliedDiscount > 0) {
        removeCoupon();
    } else {
        applyCoupon();
    }
}

// Switch tabs inside About Us page
function switchTab(tabId, btn) {
    // 1. Hide all tab content sections
    const contents = document.querySelectorAll('.tab-content');
    contents.forEach(content => {
        content.classList.add('hidden');
    });

    // 2. Show selected tab content
    const targetContent = document.getElementById(tabId);
    if (targetContent) {
        targetContent.classList.remove('hidden');
    }

    // 3. Reset all tab buttons classes
    const buttons = document.querySelectorAll('.tab-btn');
    buttons.forEach(button => {
        button.classList.remove('active', 'text-[#0066cc]', 'border-[#0066cc]', 'dark:text-[#2997ff]', 'dark:border-[#2997ff]');
        button.classList.add('text-[#7a7a7a]', 'border-transparent');
    });

    // 4. Set active classes to selected button
    if (btn) {
        btn.classList.add('active', 'text-[#0066cc]', 'border-[#0066cc]', 'dark:text-[#2997ff]', 'dark:border-[#2997ff]');
        btn.classList.remove('text-[#7a7a7a]', 'border-transparent');
    }
}

// =======================================================
// FREE DOWNLOAD AUTH MODAL CONTROLLER
// =======================================================
function openLoginModal(targetUrl) {
    const modal = document.getElementById('login-required-modal');
    if (!modal) {
        // If modal doesn't exist, fallback to direct redirect
        window.location.href = (window.baseUrl || './') + 'auth/login?redirect=' + encodeURIComponent(targetUrl || window.location.href);
        return;
    }
    const signinBtn = document.getElementById('login-modal-signin-btn');
    const signupBtn = document.getElementById('login-modal-signup-btn');
    const base = window.baseUrl || './';
    const redirectParam = encodeURIComponent(targetUrl || window.location.href);

    if (signinBtn) signinBtn.href = base + 'auth/login?redirect=' + redirectParam;
    if (signupBtn) signupBtn.href = base + 'auth/signup?redirect=' + redirectParam;

    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closeLoginModal() {
    const modal = document.getElementById('login-required-modal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

function handleFreeDownloadClick(e, id, downloadUrl) {
    if (!window.IS_USER_LOGGED_IN) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        openLoginModal(downloadUrl || ((window.baseUrl || './') + 'download?id=' + id));
        return false;
    }
    return true;
}

// Close login modal on ESC key or clicking outside card
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeLoginModal();
    }
});
document.addEventListener('click', function(e) {
    const modal = document.getElementById('login-required-modal');
    if (modal && e.target === modal) {
        closeLoginModal();
    }
});

/* === Merged from page-motion.js (AOS & Motion) === */
(function () {
    'use strict';

    var initialized = false;
    var fallbackTimer;

    function finishLoading() {
        var loader = document.querySelector('.site-loading-skeleton');
        if (loader) {
            loader.classList.add('site-loading-skeleton-hidden');
            window.setTimeout(function () { loader.remove(); }, 220);
        }
    }

    function revealAosTargets() {
        document.documentElement.classList.add('aos-unavailable');
        document.querySelectorAll('[data-aos]').forEach(function (element) {
            element.classList.add('aos-fallback-visible');
        });
    }

    function initializeMotion() {
        if (initialized) return;
        if (!window.AOS) return;
        initialized = true;
        window.clearTimeout(fallbackTimer);
        var reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        try {
            window.AOS.init({
                duration: 560,
                easing: 'ease-out-cubic',
                once: true,
                offset: 40,
                delay: 0,
                disable: reducedMotion
            });
            window.AOS.refreshHard();
        } catch (error) {
            initialized = false;
            revealAosTargets();
        }
        document.documentElement.classList.add('aos-ready');
        finishLoading();
    }

    function onDomReady() {
        var codeVisual = document.querySelector('[data-code-typing]');
        if (codeVisual) {
            var codeLines = codeVisual.querySelectorAll('.home-code-line');
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                codeVisual.classList.add('is-typed');
            } else {
                window.setTimeout(function () {
                    codeVisual.classList.add('is-typing');
                    window.setTimeout(function () { codeVisual.classList.add('is-typed'); }, codeLines.length * 700 + 700);
                }, 350);
            }
        }

        document.querySelectorAll('main > section, main article, #main-content > section').forEach(function (element) {
            if (!element.hasAttribute('data-aos')) element.setAttribute('data-aos', 'fade-up');
        });

        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            revealAosTargets();
            finishLoading();
            return;
        }

        initializeMotion();
        fallbackTimer = window.setTimeout(function () {
            if (!initialized) {
                revealAosTargets();
                finishLoading();
            }
        }, 1800);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', onDomReady, { once: true });
    else onDomReady();

    window.addEventListener('load', initializeMotion, { once: true });
    window.addEventListener('pageshow', function () {
        if (window.AOS) {
            initializeMotion();
            window.AOS.refreshHard();
        }
    });

    window.addEventListener('resize', function () {
        if (window.AOS && initialized) window.AOS.refresh();
    }, { passive: true });
})();

