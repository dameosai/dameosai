<?php
$page_title = "Cookie Policy";
include '../assets/php/header.php';
?>

<!-- Banner -->
<section data-aos="fade-up" class="py-16 bg-slate-100 dark:bg-[#151D30]/20 text-center border-b border-slate-200/50 dark:border-slate-800/50">
    <div class="max-w-4xl mx-auto px-4">
        <span class="text-xs font-bold uppercase tracking-widest text-indigo-600 dark:text-violet-400">Tracking Consent</span>
        <h1 class="font-heading font-extrabold text-4xl text-slate-900 dark:text-white tracking-tight mt-2">
            Cookie Policy
        </h1>
        <p class="text-xs text-slate-400 dark:text-slate-500 mt-2 font-mono">Last Updated: June 23, 2026</p>
    </div>
</section>

<!-- Content Block -->
<section data-aos="fade-up" class="py-16 bg-white dark:bg-[#0B0F19]">
    <div class="max-w-4xl mx-auto px-4">
        <div class="bg-white dark:bg-[#151D30]/50 border border-slate-200/50 dark:border-slate-800/50 p-8 sm:p-12 rounded-3xl space-y-8 leading-relaxed font-light text-slate-600 dark:text-slate-300">
            
            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">1. What Are Cookies?</h3>
                <p class="text-sm">
                    Cookies are tiny text files saved on your computer or mobile device when you visit websites. They help the site identify your active session, keep you signed in, remember your cart products, and optimize loading speeds.
                </p>
            </div>

            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">2. Essential Cookies We Use</h3>
                <p class="text-sm">
                    We only use essential first-party cookies necessary to support the basic e-commerce functionalities of Dameosai:
                </p>
                <ul class="list-disc list-inside text-xs pl-4 space-y-1.5 font-normal">
                    <li><strong class="font-semibold text-slate-900 dark:text-white">dameosai_jwt</strong>: Stored as a secure, HttpOnly cookie containing your encrypted JWT authentication token. It verifies your identity on every page.</li>
                    <li><strong class="font-semibold text-slate-900 dark:text-white">PHPSESSID</strong>: Standard PHP session identifier tracking cart updates and flash message alerts.</li>
                </ul>
            </div>

            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">3. LocalStorage Preferences</h3>
                <p class="text-sm">
                    In addition to cookies, we utilize your browser\'s localStorage to cache the following preferences locally:
                </p>
                <ul class="list-disc list-inside text-xs pl-4 space-y-1.5 font-normal">
                    <li><strong class="font-semibold text-slate-900 dark:text-white">dameosai_theme</strong>: Caches your preferred light or dark UI mode.</li>
                    <li><strong class="font-semibold text-slate-900 dark:text-white">dameosai_cart</strong>: Stores added services in guest mode, which syncs to the MySQL database on login.</li>
                    <li><strong class="font-semibold text-slate-900 dark:text-white">dameosai_wishlist</strong>: Caches favorited templates for guest accounts.</li>
                </ul>
            </div>

            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">4. Managing Cookies</h3>
                <p class="text-sm">
                    You can restrict or block cookies through your browser privacy settings. However, disabling all cookies will prevent you from signing in or checking out licenses on our marketplace.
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
