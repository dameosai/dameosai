<?php

/**
 * Dameosai - Admin Panel Footer
 */
if (!isset($base_url)) {
    $base_url = "../";
}
?>
<!-- Toast Notification Container (Shared with script.js) -->
<div class="toast-container fixed bottom-6 left-6 z-[999] flex flex-col gap-3 max-w-sm pointer-events-none"></div>

<div class="mt-12 pt-8 border-t border-slate-200 dark:border-slate-800 text-center flex flex-col md:flex-row justify-between items-center gap-4 text-slate-500 dark:text-slate-400 text-xs">
    <!-- <p>&copy; 2026 Dameosai. All rights reserved.</p> -->
    <p>
        &copy; <span id="year"></span>
        <a href="<?php echo $base_url; ?>">Dameosai</a>. All rights reserved.
    </p>


    <div>
        <ul class="flex flex-wrap justify-center gap-x-4 gap-y-2 text-sm">
            <li><a href="<?php echo $base_url; ?>policies/privacy-policy" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">Privacy Policy</a></li>
            <li><a href="<?php echo $base_url; ?>policies/term-and-condition" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">Terms of Service</a></li>
            <li><a href="<?php echo $base_url; ?>policies/cookies" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">Cookie Policy</a></li>
        </ul>
    </div>
</div>

<!-- Admin Panel JavaScript Actions -->
<script src="<?php echo $base_url; ?>assets/js/admin.js"></script>
<script src="<?php echo $base_url; ?>assets/js/script.js"></script>
<script>
    document.getElementById("year").textContent = new Date().getFullYear();
</script>

<!-- Reply/Send Email Global Popup Modal -->
<div id="global-mail-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-3xl max-w-lg w-full relative shadow-2xl flex flex-col max-h-[90vh] animate-fade-in">
        <!-- Close icon button -->
        <button type="button" onclick="closeMailModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer z-10">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="border-b border-slate-150 dark:border-slate-800/40 pb-3 mb-4 shrink-0 text-left">
            <span class="text-[10px] font-bold uppercase tracking-widest text-indigo-650 dark:text-violet-400">Outbox Portal</span>
            <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Send Email Message</h3>
            <p class="text-xs text-slate-400 dark:text-slate-400 font-light mt-1">Compose a direct message response to this sender.</p>
        </div>
        
        <form id="global-mail-form" class="space-y-4 overflow-y-auto pr-2 flex-1 scrollbar-thin text-left">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <!-- From field (Fixed or Pre-selected) -->
            <div class="space-y-1">
                <label for="mail-from" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Sender Address (From)</label>
                <input type="email" id="mail-from" name="from" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#7a7a7a] dark:text-slate-400 cursor-not-allowed" readonly>
            </div>
            
            <!-- To field (Pre-filled) -->
            <div class="space-y-1">
                <label for="mail-to" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Recipient Email (To)</label>
                <input type="email" id="mail-to" name="to" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#7a7a7a] dark:text-slate-400 cursor-not-allowed" placeholder="Enter recipient email" readonly required>
            </div>
            
            <!-- Subject field (Pre-filled) -->
            <div class="space-y-1">
                <label for="mail-subject" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Email Subject</label>
                <input type="text" id="mail-subject" name="subject" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter subject" required>
            </div>
            
            <!-- Message text box -->
            <div class="space-y-1">
                <label for="mail-message" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Message Body (HTML Supported)</label>
                <textarea id="mail-message" name="message" rows="6" class="w-full px-4 py-3 rounded-xl border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none text-[#1d1d1f] dark:text-white focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors placeholder:text-[#7a7a7a]" placeholder="Write message body here..." required></textarea>
            </div>
            
            <!-- Checkbox to include review link -->
            <div class="flex items-center gap-2.5 pt-1.5" id="mail-review-link-container">
                <input type="checkbox" name="include_review_link" id="mail-include-review" value="1" class="w-4 h-4 rounded text-indigo-655 accent-indigo-655 border-[#e0e0e0] dark:border-[#333333] cursor-pointer">
                <label for="mail-include-review" class="text-xs text-slate-700 dark:text-slate-350 cursor-pointer select-none">Include secure review form link</label>
            </div>
            
            <!-- Actions -->
            <button type="submit" id="mail-submit-btn" class="btn-primary w-full py-3 rounded-xl font-bold tracking-wider shadow-lg flex items-center justify-center gap-2 cursor-pointer mt-2">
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

// Close mail modal when clicking backdrop overlay
document.getElementById('global-mail-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeMailModal();
    }
});

// Handle form submission via AJAX
document.getElementById('global-mail-form').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const submitBtn = document.getElementById('mail-submit-btn');
    const originalBtnHtml = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="iconify text-lg animate-spin" data-icon="solar:spinner-bold"></span> Dispatching...';
    
    const formData = new FormData(this);
    
    // Path calculation helper to hit admin/send_email.php correctly
    const path = window.baseUrl + 'admin/send_email';
    
    fetch(path, {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalBtnHtml;
        
        if (data.success) {
            closeMailModal();
            if (window.showToast) {
                window.showToast(data.message, 'success');
            } else {
                alert(data.message);
            }
        } else {
            alert("Error: " + data.message);
        }
    })
    .catch(err => {
        submitBtn.disabled = false;
        submitBtn.innerHTML = originalBtnHtml;
        alert("An error occurred while sending the email.");
    });
});
</script>
</body>

</html>