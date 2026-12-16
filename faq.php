<?php
/**
 * Dameosai - Frequently Asked Questions (FAQ)
 */
$page_title = "FAQs - Help Center";
include 'assets/php/header.php';
?>

<section class="py-16 lg:py-20 bg-white dark:bg-[#09090b] font-text min-h-[75vh]">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-start">

            <!-- Left Sidebar: Categories -->
            <aside class="lg:col-span-4 lg:border-r lg:border-slate-200/80 dark:lg:border-zinc-800 lg:pr-8 space-y-6" data-aos="fade-up">
                <h2 class="font-display font-semibold text-base text-slate-900 dark:text-white">Help Topics</h2>
                <nav class="space-y-1 text-sm" id="faq-sidebar">
                    <a href="#general" class="flex items-center gap-2.5 px-3 py-2 rounded-xl font-semibold text-[#0066ff] bg-blue-50/70 dark:bg-blue-950/30 transition-colors">
                        <span class="iconify text-xs" data-icon="solar:alt-arrow-right-linear"></span>
                        <span>General &amp; Business Identity</span>
                    </a>
                    <a href="#licensing" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-600 dark:text-slate-400 hover:text-[#0066ff] hover:bg-slate-50 dark:hover:bg-zinc-900 transition-colors">
                        <span class="iconify text-xs" data-icon="solar:alt-arrow-right-linear"></span>
                        <span>Products &amp; Licensing</span>
                    </a>
                    <a href="#payments" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-600 dark:text-slate-400 hover:text-[#0066ff] hover:bg-slate-50 dark:hover:bg-zinc-900 transition-colors">
                        <span class="iconify text-xs" data-icon="solar:alt-arrow-right-linear"></span>
                        <span>Payments &amp; Pricing (PKR)</span>
                    </a>
                    <a href="#refunds" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-600 dark:text-slate-400 hover:text-[#0066ff] hover:bg-slate-50 dark:hover:bg-zinc-900 transition-colors">
                        <span class="iconify text-xs" data-icon="solar:alt-arrow-right-linear"></span>
                        <span>Refunds &amp; Cancellations</span>
                    </a>
                    <a href="#security" class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-600 dark:text-slate-400 hover:text-[#0066ff] hover:bg-slate-50 dark:hover:bg-zinc-900 transition-colors">
                        <span class="iconify text-xs" data-icon="solar:alt-arrow-right-linear"></span>
                        <span>Security &amp; Data Privacy</span>
                    </a>
                </nav>
            </aside>

            <!-- Right Content: Breadcrumb + Title + Accordion -->
            <div class="lg:col-span-8 space-y-8" data-aos="fade-up" data-aos-delay="100">
                <div class="space-y-2">
                    <nav class="text-xs text-slate-400 flex items-center gap-2">
                        <a href="<?php echo $base_url; ?>" class="hover:text-[#0066ff] transition-colors">Resources</a>
                        <span>/</span>
                        <a href="<?php echo $base_url; ?>support" class="hover:text-[#0066ff] transition-colors">Help Center</a>
                        <span>/</span>
                        <span class="text-slate-800 dark:text-slate-200 font-medium">FAQs</span>
                    </nav>
                    <h1 class="font-display font-bold text-3xl sm:text-4xl text-slate-900 dark:text-white tracking-tight">
                        Frequently Asked Questions
                    </h1>
                </div>

                <!-- Accordion List -->
                <div class="divide-y divide-slate-200/80 dark:divide-zinc-800 border-t border-b border-slate-200/80 dark:border-zinc-800">

                    <!-- Item 1 -->
                    <div id="general" class="faq-item py-5">
                        <button type="button" class="faq-trigger w-full flex items-start justify-between gap-4 text-left group cursor-pointer" aria-expanded="true">
                            <div class="flex items-start gap-4">
                                <span class="w-10 h-10 rounded-xl border border-slate-200 dark:border-zinc-800 bg-slate-50 dark:bg-zinc-900 text-slate-600 dark:text-slate-300 flex items-center justify-center shrink-0 mt-0.5">
                                    <span class="iconify text-lg" data-icon="solar:buildings-2-linear"></span>
                                </span>
                                <div>
                                    <h3 class="font-display font-semibold text-base text-slate-900 dark:text-white group-hover:text-[#0066ff] transition-colors">
                                        Who is Dameosai and what services do you provide?
                                    </h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                        Legal business identity, DBA details, and software offerings.
                                    </p>
                                </div>
                            </div>
                            <span class="iconify text-slate-400 text-lg shrink-0 mt-2 transition-transform duration-200 rotate-180 faq-chevron" data-icon="solar:alt-arrow-down-linear"></span>
                        </button>
                        <div class="faq-content pl-14 pt-3 text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                            Dameosai (operated by Entracloud) is a software house and digital products marketplace based in Lahore, Pakistan. We provide production-ready SaaS templates, custom web &amp; mobile app development, backend APIs, and technical consulting.
                        </div>
                    </div>

                    <!-- Item 2 -->
                    <div id="licensing" class="faq-item py-5">
                        <button type="button" class="faq-trigger w-full flex items-start justify-between gap-4 text-left group cursor-pointer" aria-expanded="false">
                            <div class="flex items-start gap-4">
                                <span class="w-10 h-10 rounded-xl border border-slate-200 dark:border-zinc-800 bg-slate-50 dark:bg-zinc-900 text-slate-600 dark:text-slate-300 flex items-center justify-center shrink-0 mt-0.5">
                                    <span class="iconify text-lg" data-icon="solar:code-square-linear"></span>
                                </span>
                                <div>
                                    <h3 class="font-display font-semibold text-base text-slate-900 dark:text-white group-hover:text-[#0066ff] transition-colors">
                                        How do I receive my digital product after purchase?
                                    </h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                        Instant download access, license keys, and setup documentation.
                                    </p>
                                </div>
                            </div>
                            <span class="iconify text-slate-400 text-lg shrink-0 mt-2 transition-transform duration-200 faq-chevron" data-icon="solar:alt-arrow-down-linear"></span>
                        </button>
                        <div class="faq-content hidden pl-14 pt-3 text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                            Immediately after payment confirmation, your source code archive and license key are available in your account dashboard and via your order confirmation email.
                        </div>
                    </div>

                    <!-- Item 3 -->
                    <div id="payments" class="faq-item py-5">
                        <button type="button" class="faq-trigger w-full flex items-start justify-between gap-4 text-left group cursor-pointer" aria-expanded="false">
                            <div class="flex items-start gap-4">
                                <span class="w-10 h-10 rounded-xl border border-slate-200 dark:border-zinc-800 bg-slate-50 dark:bg-zinc-900 text-slate-600 dark:text-slate-300 flex items-center justify-center shrink-0 mt-0.5">
                                    <span class="iconify text-lg" data-icon="solar:bill-list-linear"></span>
                                </span>
                                <div>
                                    <h3 class="font-display font-semibold text-base text-slate-900 dark:text-white group-hover:text-[#0066ff] transition-colors">
                                        What currency are prices listed in and what payment methods are accepted?
                                    </h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                        Transparent PKR pricing and supported local/international checkout.
                                    </p>
                                </div>
                            </div>
                            <span class="iconify text-slate-400 text-lg shrink-0 mt-2 transition-transform duration-200 faq-chevron" data-icon="solar:alt-arrow-down-linear"></span>
                        </button>
                        <div class="faq-content hidden pl-14 pt-3 text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                            All product and service prices are transparently listed in Pakistani Rupees (PKR). We accept local bank transfers, cards, and supported digital payment gateways shown at checkout.
                        </div>
                    </div>

                    <!-- Item 4 -->
                    <div id="refunds" class="faq-item py-5">
                        <button type="button" class="faq-trigger w-full flex items-start justify-between gap-4 text-left group cursor-pointer" aria-expanded="false">
                            <div class="flex items-start gap-4">
                                <span class="w-10 h-10 rounded-xl border border-slate-200 dark:border-zinc-800 bg-slate-50 dark:bg-zinc-900 text-slate-600 dark:text-slate-300 flex items-center justify-center shrink-0 mt-0.5">
                                    <span class="iconify text-lg" data-icon="solar:refresh-circle-linear"></span>
                                </span>
                                <div>
                                    <h3 class="font-display font-semibold text-base text-slate-900 dark:text-white group-hover:text-[#0066ff] transition-colors">
                                        What is your Refund, Return, and Cancellation Policy?
                                    </h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                        Eligibility for refunds on digital downloads and custom services.
                                    </p>
                                </div>
                            </div>
                            <span class="iconify text-slate-400 text-lg shrink-0 mt-2 transition-transform duration-200 faq-chevron" data-icon="solar:alt-arrow-down-linear"></span>
                        </button>
                        <div class="faq-content hidden pl-14 pt-3 text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                            For custom service orders, cancellations before work begins are eligible for a full refund. For digital products, refunds are available within 7 days if the product has a verified technical defect that our team cannot resolve. Read our full <a href="policies/refund-policy" class="text-[#0066ff] hover:underline font-medium">Refund &amp; Cancellation Policy</a>.
                        </div>
                    </div>

                    <!-- Item 5 -->
                    <div id="security" class="faq-item py-5">
                        <button type="button" class="faq-trigger w-full flex items-start justify-between gap-4 text-left group cursor-pointer" aria-expanded="false">
                            <div class="flex items-start gap-4">
                                <span class="w-10 h-10 rounded-xl border border-slate-200 dark:border-zinc-800 bg-slate-50 dark:bg-zinc-900 text-slate-600 dark:text-slate-300 flex items-center justify-center shrink-0 mt-0.5">
                                    <span class="iconify text-lg" data-icon="solar:shield-check-linear"></span>
                                </span>
                                <div>
                                    <h3 class="font-display font-semibold text-base text-slate-900 dark:text-white group-hover:text-[#0066ff] transition-colors">
                                        How is my personal and payment data protected?
                                    </h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                        Encryption, data storage, and privacy compliance.
                                    </p>
                                </div>
                            </div>
                            <span class="iconify text-slate-400 text-lg shrink-0 mt-2 transition-transform duration-200 faq-chevron" data-icon="solar:alt-arrow-down-linear"></span>
                        </button>
                        <div class="faq-content hidden pl-14 pt-3 text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
                            All traffic is encrypted via HTTPS/TLS, passwords are hashed, and we never store raw card details on our servers. See our <a href="policies/privacy-policy" class="text-[#0066ff] hover:underline font-medium">Privacy Policy</a> for complete details.
                        </div>
                    </div>

                </div>
            </div>

        </div>
    </div>
</section>

<script>
document.querySelectorAll('.faq-trigger').forEach(btn => {
    btn.addEventListener('click', () => {
        const item = btn.closest('.faq-item');
        const content = item.querySelector('.faq-content');
        const chevron = item.querySelector('.faq-chevron');
        const isOpen = !content.classList.contains('hidden');
        content.classList.toggle('hidden', isOpen);
        chevron.classList.toggle('rotate-180', !isOpen);
        btn.setAttribute('aria-expanded', String(!isOpen));
    });
});
</script>


<script>
  document.addEventListener('DOMContentLoaded', function () {
    if (typeof AOS !== 'undefined') { AOS.init({ duration: 700, once: true, offset: 40, easing: 'ease-out-cubic' }); }
  });
  window.addEventListener('load', function () {
    if (typeof AOS !== 'undefined') { setTimeout(function () { AOS.refreshHard(); }, 350); }
  });
</script>

<?php include 'assets/php/footer.php'; ?>
