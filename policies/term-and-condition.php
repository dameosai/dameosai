<?php
$page_title = "Terms and Conditions";
include '../assets/php/header.php';
?>

<!-- Banner -->
<section data-aos="fade-up" class="py-16 bg-slate-100 dark:bg-[#151D30]/20 text-center border-b border-slate-200/50 dark:border-slate-800/50">
    <div class="max-w-4xl mx-auto px-4">
        <span class="text-xs font-bold uppercase tracking-widest text-indigo-600 dark:text-violet-400">Legal Agreement</span>
        <h1 class="font-heading font-extrabold text-4xl text-slate-900 dark:text-white tracking-tight mt-2">
            Terms & Conditions
        </h1>
        <p class="text-xs text-slate-400 dark:text-slate-500 mt-2 font-mono">Last Updated: June 23, 2026</p>
    </div>
</section>

<!-- Content Block -->
<section data-aos="fade-up" class="py-16 bg-white dark:bg-[#0B0F19]">
    <div class="max-w-4xl mx-auto px-4">
        <div class="bg-white dark:bg-[#151D30]/50 border border-slate-200/50 dark:border-slate-800/50 p-8 sm:p-12 rounded-3xl space-y-8 leading-relaxed font-light text-slate-600 dark:text-slate-300">
            
            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">1. Introduction</h3>
                <p class="text-sm">
                    Welcome to <strong>Dameosai</strong>. By accessing our website and buying our code resources or hiring our consulting services, you agree to comply with and be bound by the following terms and conditions. If you disagree with any part of these terms, please do not use our services.
                </p>
            </div>

            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">2. License Grant</h3>
                <p class="text-sm">
                    When you purchase a project or script from Dameosai, you are granted a non-exclusive, non-transferable, single-site license to customize and use the code. You are permitted to modify the software for personal or commercial clients but are strictly prohibited from reselling, redistributing, or sub-licensing the code in its original or modified form.
                </p>
            </div>

            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">3. Intellectual Property</h3>
                <p class="text-sm">
                    All original scripts, illustrations, design assets, and files listed on this marketplace are the intellectual property of Dameosai and its founders, Talha Abdullah Bangyal and Akash Rasheed. Any unauthorized duplication, reverse engineering, or resale of our code repositories constitutes a violation of copyright laws.
                </p>
            </div>

            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">4. Refund and compiled credit</h3>
                <p class="text-sm">
                    Due to the digital nature of source code files, all marketplace purchases are final. If you encounter compile-time issues or compilation blocks, you must report them to our developer support team. We will either fix the error within 5 business days or issue equivalent store credit towards another item.
                </p>
            </div>

            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">5. Limitation of Liability</h3>
                <p class="text-sm">
                    Dameosai provides source code templates "as is" without warranty of any kind. Under no circumstances shall Dameosai or its engineers be liable for any direct, indirect, incidental, or consequential damages (including data loss, server overhead costs, or security compromises) arising out of the use or inability to compile our templates.
                </p>
            </div>

            <div class="space-y-3">
                <h3 class="font-heading font-bold text-xl text-slate-900 dark:text-white">6. Changes to Terms</h3>
                <p class="text-sm">
                    We reserve the right to modify these terms at any time. Your continued use of our site following any updates constitutes acceptance of the new terms.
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
