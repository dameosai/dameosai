<?php
/**
 * Dameosai - Admin Panel Footer
 */
if (!isset($base_url)) {
    $base_url = "../";
}
?>
<!-- Toast Notification Container -->
<div class="toast-container fixed bottom-6 left-6 z-[999] flex flex-col gap-3 max-w-sm pointer-events-none"></div>

<div class="admin-workspace-footer mt-12 pt-8 border-t border-slate-200 text-center flex flex-col md:flex-row justify-between items-center gap-4 text-slate-500 text-xs">
    <p>
        &copy; <span id="year"></span>
        <a href="<?php echo $base_url; ?>" class="hover:text-[#0066ff] transition-colors font-semibold">Dameosai</a>. All rights reserved.
    </p>

    <div>
        <ul class="flex flex-wrap justify-center gap-x-4 gap-y-2 text-sm">
            <li><a href="<?php echo $base_url; ?>policies/privacy-policy" class="hover:text-[#0066ff] transition-colors">Privacy Policy</a></li>
            <li><a href="<?php echo $base_url; ?>policies/term-and-condition" class="hover:text-[#0066ff] transition-colors">Terms of Service</a></li>
            <li><a href="<?php echo $base_url; ?>policies/refund-policy" class="hover:text-[#0066ff] transition-colors">Refund Policy</a></li>
            <li><a href="<?php echo $base_url; ?>policies/cookies" class="hover:text-[#0066ff] transition-colors">Cookie Policy</a></li>
        </ul>
    </div>
</div>

<!-- Universal Admin UI Pop-Up Dialog Modal -->
<div id="admin-ui-dialog" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[1000] items-center justify-center hidden p-4" role="dialog" aria-modal="true" aria-labelledby="admin-dialog-title">
    <div class="bg-white border border-slate-200 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-5 text-center">
        <button type="button" id="admin-dialog-close" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer" aria-label="Close dialog">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>

        <div id="admin-dialog-icon-wrap" class="w-14 h-14 rounded-2xl bg-[#eff6ff] text-[#0066ff] flex items-center justify-center mx-auto text-3xl">
            <span id="admin-dialog-icon" class="iconify" data-icon="solar:info-circle-bold"></span>
        </div>

        <div class="space-y-2">
            <h3 id="admin-dialog-title" class="font-heading font-bold text-lg text-[#0a0a0a]">Notice</h3>
            <p id="admin-dialog-message" class="text-xs sm:text-sm text-slate-600 leading-relaxed whitespace-pre-line break-words"></p>
        </div>

        <div class="flex items-center justify-center gap-3 pt-2">
            <button type="button" id="admin-dialog-cancel" class="hidden px-5 py-2.5 rounded-full border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors cursor-pointer">
                Cancel
            </button>
            <button type="button" id="admin-dialog-confirm" class="px-6 py-2.5 rounded-full bg-[#0066ff] hover:bg-[#0052cc] text-white text-xs font-semibold transition-colors shadow-md shadow-[#0066ff]/20 cursor-pointer">
                OK
            </button>
        </div>
    </div>
</div>

<script defer src="<?php echo $base_url; ?>assets/js/admin-settings.js?v=<?php echo filemtime(dirname(__DIR__, 2) . '/assets/js/admin-settings.js'); ?>"></script>
<!-- Admin Panel JavaScript Actions (Standalone, zero public storefront bloat) -->
<script src="<?php echo $base_url; ?>assets/js/admin.js?v=<?php echo filemtime(dirname(__DIR__, 2) . '/assets/js/admin.js'); ?>"></script>
<script>
(function() {
    function initAdminMotion() {
        var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        document.querySelectorAll('#admin-viewport section, #admin-viewport article').forEach(function(el) {
            if (!el.hasAttribute('data-aos')) el.setAttribute('data-aos', 'fade-up');
        });
        if (window.AOS && !reduced) window.AOS.init({ duration: 400, once: true, offset: 20, easing: 'ease-out-cubic' });
        if (reduced) document.querySelectorAll('[data-aos]').forEach(function(el) { el.removeAttribute('data-aos'); });
        window.setTimeout(function() {
            if (!window.AOS) document.querySelectorAll('[data-aos]').forEach(function(el) { el.removeAttribute('data-aos'); });
        }, 1200);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initAdminMotion, { once: true });
    else initAdminMotion();
})();

    document.getElementById("year").textContent = new Date().getFullYear();
</script>

<!-- Reply/Send Email Global Popup Modal -->
<div id="global-mail-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white border border-slate-200/80 p-6 sm:p-8 rounded-3xl max-w-lg w-full relative shadow-2xl flex flex-col max-h-[90vh] animate-fade-in">
        <!-- Close icon button -->
        <button type="button" onclick="closeMailModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer z-10">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>
        
        <div class="border-b border-slate-100 pb-3 mb-4 shrink-0 text-left">
            <span class="text-[10px] font-bold uppercase tracking-widest text-[#0066ff]">Outbox Portal</span>
            <h3 class="font-heading font-extrabold text-xl text-[#0a0a0a]">Send Email Message</h3>
            <p class="text-xs text-slate-500 font-light mt-1">Compose a direct message response to this sender.</p>
        </div>
        
        <form id="global-mail-form" class="space-y-4 overflow-y-auto pr-2 flex-1 scrollbar-thin text-left">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <!-- From field -->
            <div class="space-y-1">
                <label for="mail-from" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-500 mb-1">Sender Address (From)</label>
                <input type="email" id="mail-from" name="from" class="w-full px-4 py-2.5 rounded-full border border-slate-200 bg-slate-50 text-sm outline-none text-slate-500 cursor-not-allowed" readonly>
            </div>
            
            <!-- To field -->
            <div class="space-y-1">
                <label for="mail-to" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-500 mb-1">Recipient Email (To)</label>
                <input type="email" id="mail-to" name="to" class="w-full px-4 py-2.5 rounded-full border border-slate-200 bg-slate-50 text-sm outline-none text-slate-500 cursor-not-allowed" placeholder="Enter recipient email" readonly required>
            </div>
            
            <!-- Subject field -->
            <div class="space-y-1">
                <label for="mail-subject" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-500 mb-1">Email Subject</label>
                <input type="text" id="mail-subject" name="subject" class="w-full px-4 py-2.5 rounded-full border border-slate-200 bg-[#f8fafc] text-sm outline-none text-[#0a0a0a] focus:border-[#0066ff] transition-colors placeholder:text-slate-400" placeholder="Enter subject" required>
            </div>
            
            <!-- Message text box -->
            <div class="space-y-1">
                <label for="mail-message" class="block text-[10px] font-semibold uppercase tracking-widest text-slate-500 mb-1">Message Body (HTML Supported)</label>
                <textarea id="mail-message" name="message" rows="6" class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-[#f8fafc] text-sm outline-none text-[#0a0a0a] focus:border-[#0066ff] transition-colors placeholder:text-slate-400" placeholder="Write message body here..." required></textarea>
            </div>
            
            <!-- Checkbox to include review link -->
            <div class="flex items-center gap-2.5 pt-1.5" id="mail-review-link-container">
                <input type="checkbox" name="include_review_link" id="mail-include-review" value="1" class="w-4 h-4 rounded text-[#0066ff] accent-[#0066ff] border-slate-300 cursor-pointer">
                <label for="mail-include-review" class="text-xs text-slate-700 cursor-pointer select-none">Include secure review form link</label>
            </div>
            
            <!-- Actions -->
            <button type="submit" id="mail-submit-btn" class="w-full py-3 rounded-full bg-[#0066ff] hover:bg-[#0052cc] text-white font-bold tracking-wider shadow-lg shadow-[#0066ff]/20 flex items-center justify-center gap-2 cursor-pointer mt-2 transition-colors">
                <span class="iconify text-lg" data-icon="solar:letter-bold"></span> Dispatch Email
            </button>
        </form>
    </div>
</div>

<script>
function openMailModal(to, subject, fromEmail) {
    const modal = document.getElementById('global-mail-modal');
    const fromInput = document.getElementById('mail-from');
    const toInput = document.getElementById('mail-to');
    const subjectInput = document.getElementById('mail-subject');
    const messageInput = document.getElementById('mail-message');
    
    if (modal && fromInput && toInput && subjectInput) {
        fromInput.value = fromEmail;
        toInput.value = to;
        subjectInput.value = subject;
        if (messageInput) messageInput.value = '';
        
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
}

function closeMailModal() {
    const modal = document.getElementById('global-mail-modal');
    if (modal) {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }
}

document.getElementById('global-mail-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeMailModal();
    }
});

document.getElementById('global-mail-form').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const submitBtn = document.getElementById('mail-submit-btn');
    const originalBtnHtml = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="iconify text-lg animate-spin" data-icon="solar:spinner-bold"></span> Dispatching...';
    
    const formData = new FormData(this);
    const path = window.baseUrl + 'admin/send_email.php';
    
    fetch(path, {
        method: 'POST',
        body: formData,
        headers: { 'Accept': 'application/json' },
        credentials: 'same-origin'
    })
    .then(async res => {
        const responseText = await res.text();
        let data;
        try {
            data = JSON.parse(responseText);
        } catch (error) {
            throw new Error(`Email service returned an incomplete response (HTTP ${res.status}). No success was confirmed; check the email log before retrying.`);
        }
        if (!res.ok && !data.message) {
            throw new Error(`Email service request failed (HTTP ${res.status}).`);
        }
        return data;
    })
    .then(data => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalBtnHtml;
        
        if (data.success) {
            closeMailModal();
            if (window.showToast) {
                window.showToast(data.message, 'success');
            } else {
                window.adminAlert(data.message, 'success', 'Email Sent');
            }
        } else {
            window.adminAlert(data.message || 'Unable to dispatch email.', 'error', 'Email Dispatch Failed');
        }
    })
    .catch(error => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalBtnHtml;
        window.adminAlert(error.message || 'Unable to reach the email service. Check your connection and try again.', 'error', 'Email Service Error');
    });
});
</script>
</body>

</html>
