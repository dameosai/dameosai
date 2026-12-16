<?php
$page_title = "Privacy Policy";
include '../assets/php/header.php';
?>

<!-- Banner -->
<section data-aos="fade-up" class="py-16 bg-slate-100 dark:bg-[#151D30]/20 text-center border-b border-slate-200/50 dark:border-slate-800/50">
    <div class="max-w-4xl mx-auto px-4">
        <span class="text-xs font-bold uppercase tracking-widest text-indigo-600 dark:text-violet-400">Security & Integrity</span>
        <h1 class="font-heading font-extrabold text-4xl text-slate-900 dark:text-white tracking-tight mt-2">
            Privacy Policy
        </h1>
        <p class="text-xs text-slate-400 dark:text-slate-500 mt-2 font-mono">Last Updated: June 23, 2026</p>
    </div>
</section>

<!-- Content Block -->
<section data-aos="fade-up" class="py-16 bg-white dark:bg-[#0B0F19]">
    <div class="max-w-4xl mx-auto px-4">
        <div class="bg-white dark:bg-[#151D30]/50 border border-slate-200/50 dark:border-slate-800/50 p-8 sm:p-12 rounded-3xl space-y-8 leading-relaxed font-light text-slate-600 dark:text-slate-300">
            
            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">1. Information We Collect</h3>
                <p class="text-sm">
                    At Dameosai, we collect information when you register an account, make purchases, request project scoping, or send contact messages. This data includes your name, email address, phone number, payment details, and optional profile images.
                </p>
            </div>

            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">2. How We Use Your Data</h3>
                <p class="text-sm">
                    We use your details to process orders, verify digital license logs, issue JWT credentials, lock out malicious login attempts (protecting against credential stuffing), coordinate developer mentorships, and improve our services list. We do not sell or trade your personal data to external third parties.
                </p>
            </div>

            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">3. Cookies and Session Tokens</h3>
                <p class="text-sm">
                    We use secure, HttpOnly session cookies to manage user logins and handle cart operations. We also use browser localStorage to cache your wishlist/favorites when you browse our catalog in guest mode. Please refer to our Cookie Policy for more details.
                </p>
            </div>

            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">4. Data Security & Storage</h3>
                <p class="text-sm">
                    All user passwords are encrypted using state-of-the-art bcrypt hashing. Our MySQL databases utilize prepared statements to defend against SQL injections, and sensitive configuration environments are locked down using secure server headers.
                </p>
            </div>

            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">5. Your Data Rights</h3>
                <p class="text-sm">
                    You have the right to inspect, edit, or delete your account credentials at any time from your settings page. You may also request a full copy of your registered cart transactions or submitted internship applications.
                </p>
            </div>

        </div>
    </div>
</section>


<script>
  document.addEventListener('DOMContentLoaded', function () {
    if (typeof AOS !== 'undefined') { AOS.init({ duration: 700, once: true, offset: 40, easing: 'ease-out-cubic' }); }
  });
  window.addEventListener('load', function () {
    if (typeof AOS !== 'undefined') { setTimeout(function () { AOS.refreshHard(); }, 350); }
  });
</script>

<?php include '../assets/php/footer.php'; ?>
