<?php
/**
 * Dameosai - Frequently Asked Questions (FAQ)
 */
$page_title = "FAQs - Help Center";
include dirname(__DIR__) . '/assets/php/header.php';
?>

<section data-aos="fade-up" class="home-section bg-[#f8fafc] font-text min-h-[75vh]">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-start">

            <!-- Left Sidebar: Categories -->
            <aside class="faq-sidebar-panel lg:col-span-4 lg:border-r lg:border-slate-200/80 lg:pr-8 space-y-4 bg-white border border-slate-200/80 rounded-[18px] p-5 sm:p-6 shadow-sm" data-aos="fade-up">
                <h2 class="font-display font-semibold text-base text-slate-900">Help Topics</h2>
                <nav class="faq-sidebar-nav text-sm" id="faq-sidebar" aria-label="FAQ topics">
                    <a href="#general" aria-current="location" class="faq-sidebar-link is-active flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-600 hover:text-[#0066ff] hover:bg-slate-50 transition-colors">
                        <span class="iconify text-xs" data-icon="solar:alt-arrow-right-linear"></span>
                        <span>General &amp; Business Identity</span>
                    </a>
                    <a href="#licensing" class="faq-sidebar-link flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-600 hover:text-[#0066ff] hover:bg-slate-50 transition-colors">
                        <span class="iconify text-xs" data-icon="solar:alt-arrow-right-linear"></span>
                        <span>Products &amp; Licensing</span>
                    </a>
                    <a href="#payments" class="faq-sidebar-link flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-600 hover:text-[#0066ff] hover:bg-slate-50 transition-colors">
                        <span class="iconify text-xs" data-icon="solar:alt-arrow-right-linear"></span>
                        <span>Payments &amp; Pricing (PKR)</span>
                    </a>
                    <a href="#refunds" class="faq-sidebar-link flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-600 hover:text-[#0066ff] hover:bg-slate-50 transition-colors">
                        <span class="iconify text-xs" data-icon="solar:alt-arrow-right-linear"></span>
                        <span>Refunds &amp; Cancellations</span>
                    </a>
                    <a href="#security" class="faq-sidebar-link flex items-center gap-2.5 px-3 py-2 rounded-xl text-slate-600 hover:text-[#0066ff] hover:bg-slate-50 transition-colors">
                        <span class="iconify text-xs" data-icon="solar:alt-arrow-right-linear"></span>
                        <span>Security &amp; Data Privacy</span>
                    </a>
                </nav>
            </aside>

            <!-- Right Content: Breadcrumb + Title + Accordion -->
            <div class="lg:col-span-8 space-y-8 bg-white border border-slate-200/80 rounded-[18px] p-5 sm:p-8 shadow-sm" data-aos="fade-up" data-aos-delay="100">
                <div class="space-y-2">
                    <nav class="text-xs text-slate-400 flex items-center gap-2">
                        <a href="<?php echo $base_url; ?>" class="hover:text-[#0066ff] transition-colors">Resources</a>
                        <span>/</span>
                        <a href="<?php echo h(localized_app_url('support')); ?>" class="hover:text-[#0066ff] transition-colors">Help Center</a>
                        <span>/</span>
                        <span class="text-slate-800 font-medium">FAQs</span>
                    </nav>
                    <h1 class="font-display font-bold text-3xl sm:text-4xl text-slate-900 tracking-tight">
                        Frequently Asked Questions
                    </h1>
                </div>

                <!-- Accordion List -->
                <div class="divide-y divide-slate-200/80 border-t border-b border-slate-200/80">

                    <!-- Item 1 -->
                    <div id="general" class="faq-item py-5">
                        <button type="button" class="faq-trigger w-full flex items-start justify-between gap-4 text-left group cursor-pointer" aria-expanded="true">
                            <div class="flex items-start gap-4">
                                <span class="w-10 h-10 rounded-xl border border-slate-200 bg-slate-50 text-slate-600 flex items-center justify-center shrink-0 mt-0.5">
                                    <span class="iconify text-lg" data-icon="solar:buildings-2-linear"></span>
                                </span>
                                <div>
                                    <h3 class="font-display font-semibold text-base text-slate-900 group-hover:text-[#0066ff] transition-colors">
                                        Who is Dameosai and what services do you provide?
                                    </h3>
                                    <p class="text-xs text-slate-500 mt-1">
                                        Legal business identity, DBA details, and software offerings.
                                    </p>
                                </div>
                            </div>
                            <span class="iconify text-slate-400 text-lg shrink-0 mt-2 transition-transform duration-200 rotate-180 faq-chevron" data-icon="solar:alt-arrow-down-linear"></span>
                        </button>
                        <div class="faq-content pl-14 pt-3 text-sm text-slate-600 leading-relaxed">
                            Dameosai (operated by Entracloud) is a software house and digital products marketplace based in Lahore, Pakistan. We provide production-ready SaaS templates, custom web &amp; mobile app development, backend APIs, and technical consulting.
                        </div>
                    </div>

                    <!-- Item 2 -->
                    <div id="licensing" class="faq-item py-5">
                        <button type="button" class="faq-trigger w-full flex items-start justify-between gap-4 text-left group cursor-pointer" aria-expanded="false">
                            <div class="flex items-start gap-4">
                                <span class="w-10 h-10 rounded-xl border border-slate-200 bg-slate-50 text-slate-600 flex items-center justify-center shrink-0 mt-0.5">
                                    <span class="iconify text-lg" data-icon="solar:code-square-linear"></span>
                                </span>
                                <div>
                                    <h3 class="font-display font-semibold text-base text-slate-900 group-hover:text-[#0066ff] transition-colors">
                                        How do I receive my digital product after purchase?
                                    </h3>
                                    <p class="text-xs text-slate-500 mt-1">
                                        Instant download access, license keys, and setup documentation.
                                    </p>
                                </div>
                            </div>
                            <span class="iconify text-slate-400 text-lg shrink-0 mt-2 transition-transform duration-200 faq-chevron" data-icon="solar:alt-arrow-down-linear"></span>
                        </button>
                        <div class="faq-content hidden pl-14 pt-3 text-sm text-slate-600 leading-relaxed">
                            Immediately after payment confirmation, your source code archive and license key are available in your account dashboard and via your order confirmation email.
                        </div>
                    </div>

                    <!-- Item 3 -->
                    <div id="payments" class="faq-item py-5">
                        <button type="button" class="faq-trigger w-full flex items-start justify-between gap-4 text-left group cursor-pointer" aria-expanded="false">
                            <div class="flex items-start gap-4">
                                <span class="w-10 h-10 rounded-xl border border-slate-200 bg-slate-50 text-slate-600 flex items-center justify-center shrink-0 mt-0.5">
                                    <span class="iconify text-lg" data-icon="solar:bill-list-linear"></span>
                                </span>
                                <div>
                                    <h3 class="font-display font-semibold text-base text-slate-900 group-hover:text-[#0066ff] transition-colors">
                                        What currency are prices listed in and what payment methods are accepted?
                                    </h3>
                                    <p class="text-xs text-slate-500 mt-1">
                                        Transparent PKR pricing and supported local/international checkout.
                                    </p>
                                </div>
                            </div>
                            <span class="iconify text-slate-400 text-lg shrink-0 mt-2 transition-transform duration-200 faq-chevron" data-icon="solar:alt-arrow-down-linear"></span>
                        </button>
                        <div class="faq-content hidden pl-14 pt-3 text-sm text-slate-600 leading-relaxed">
                            All product and service prices are transparently listed in Pakistani Rupees (PKR). We accept local bank transfers, cards, and supported digital payment gateways shown at checkout.
                        </div>
                    </div>

                    <!-- Item 4 -->
                    <div id="refunds" class="faq-item py-5">
                        <button type="button" class="faq-trigger w-full flex items-start justify-between gap-4 text-left group cursor-pointer" aria-expanded="false">
                            <div class="flex items-start gap-4">
                                <span class="w-10 h-10 rounded-xl border border-slate-200 bg-slate-50 text-slate-600 flex items-center justify-center shrink-0 mt-0.5">
                                    <span class="iconify text-lg" data-icon="solar:refresh-circle-linear"></span>
                                </span>
                                <div>
                                    <h3 class="font-display font-semibold text-base text-slate-900 group-hover:text-[#0066ff] transition-colors">
                                        What is your Refund, Return, and Cancellation Policy?
                                    </h3>
                                    <p class="text-xs text-slate-500 mt-1">
                                        Eligibility for refunds on digital downloads and custom services.
                                    </p>
                                </div>
                            </div>
                            <span class="iconify text-slate-400 text-lg shrink-0 mt-2 transition-transform duration-200 faq-chevron" data-icon="solar:alt-arrow-down-linear"></span>
                        </button>
                        <div class="faq-content hidden pl-14 pt-3 text-sm text-slate-600 leading-relaxed">
                            For custom service orders, cancellations before work begins are eligible for a full refund. For digital products, refunds are available within 7 days if the product has a verified technical defect that our team cannot resolve. Read our full <a href="policies/refund-policy" class="text-[#0066ff] hover:underline font-medium">Refund &amp; Cancellation Policy</a>.
                        </div>
                    </div>

                    <!-- Item 5 -->
                    <div id="security" class="faq-item py-5">
                        <button type="button" class="faq-trigger w-full flex items-start justify-between gap-4 text-left group cursor-pointer" aria-expanded="false">
                            <div class="flex items-start gap-4">
                                <span class="w-10 h-10 rounded-xl border border-slate-200 bg-slate-50 text-slate-600 flex items-center justify-center shrink-0 mt-0.5">
                                    <span class="iconify text-lg" data-icon="solar:shield-check-linear"></span>
                                </span>
                                <div>
                                    <h3 class="font-display font-semibold text-base text-slate-900 group-hover:text-[#0066ff] transition-colors">
                                        How is my personal and payment data protected?
                                    </h3>
                                    <p class="text-xs text-slate-500 mt-1">
                                        Encryption, data storage, and privacy compliance.
                                    </p>
                                </div>
                            </div>
                            <span class="iconify text-slate-400 text-lg shrink-0 mt-2 transition-transform duration-200 faq-chevron" data-icon="solar:alt-arrow-down-linear"></span>
                        </button>
                        <div class="faq-content hidden pl-14 pt-3 text-sm text-slate-600 leading-relaxed">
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

const faqLinks = Array.from(document.querySelectorAll('#faq-sidebar a'));
const faqSections = faqLinks.map(link => document.querySelector(link.getAttribute('href'))).filter(Boolean);
function setActiveFaqTopic(id) {
    faqLinks.forEach(link => {
        const active = link.hash === '#' + id;
        link.classList.toggle('is-active', active);
        if (active) link.setAttribute('aria-current', 'location');
        else link.removeAttribute('aria-current');
    });
}
faqLinks.forEach(link => link.addEventListener('click', () => setActiveFaqTopic(link.hash.slice(1))));
if ('IntersectionObserver' in window) {
    const faqObserver = new IntersectionObserver(entries => {
        const visible = entries.filter(entry => entry.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);
        if (visible.length) setActiveFaqTopic(visible[0].target.id);
    }, { rootMargin: '-18% 0px -68% 0px', threshold: 0 });
    faqSections.forEach(section => faqObserver.observe(section));
}
</script>





<?php include dirname(__DIR__) . '/assets/php/footer.php'; ?>
