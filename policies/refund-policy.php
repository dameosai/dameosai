<?php
/**
 * Dameosai - Refund, Return, and Cancellation Policy
 */
$page_title = "Refund & Cancellation Policy";
include '../assets/php/header.php';
?>

<section class="py-16 lg:py-20 bg-white dark:bg-[#09090b] font-text">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8" data-aos="fade-up">
        <div class="space-y-2 border-b border-slate-200/80 dark:border-zinc-800 pb-6">
            <span class="text-xs font-semibold uppercase tracking-widest text-[#0066ff]">Legal &amp; Policies</span>
            <h1 class="font-display font-bold text-3xl sm:text-4xl text-slate-900 dark:text-white tracking-tight">
                Refund, Return &amp; Cancellation Policy
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400">
                Operated by Entracloud (Doing Business As: <strong>Dameosai</strong>) &bull; Last Updated: <?php echo date('F Y'); ?>
            </p>
        </div>

        <div class="space-y-6 text-sm text-slate-600 dark:text-slate-300 leading-relaxed">
            <div>
                <h2 class="font-display font-semibold text-lg text-slate-900 dark:text-white mb-2">1. Digital Products &amp; Source Code Templates</h2>
                <p>Because digital source code templates and software licenses are delivered instantly upon purchase, all sales are generally final once downloaded. However, if a product has a verified technical defect or fails to match its documented specifications and our support team cannot resolve it within 72 hours, you are eligible for a full refund within 7 days of purchase.</p>
            </div>

            <div>
                <h2 class="font-display font-semibold text-lg text-slate-900 dark:text-white mb-2">2. Custom Software &amp; Consulting Services</h2>
                <p>For custom development projects, you may cancel your order before development work begins for a 100% refund. Once milestone work has commenced, refunds are calculated pro-rata based on uncompleted milestones.</p>
            </div>

            <div>
                <h2 class="font-display font-semibold text-lg text-slate-900 dark:text-white mb-2">3. How to Request a Refund or Cancellation</h2>
                <p>To initiate a refund or cancellation, contact us with your order ID at <a href="mailto:info@dameosai.com" class="text-[#0066ff] hover:underline">info@dameosai.com</a> or call <strong>+92 370 0643983</strong>. Approved refunds are processed within 5&ndash;7 business days to your original payment method in PKR.</p>
            </div>

            <div>
                <h2 class="font-display font-semibold text-lg text-slate-900 dark:text-white mb-2">4. Prohibited Use</h2>
                <p>Dameosai does not sell, support, or process transactions for illegal, restricted, or prohibited goods or services.</p>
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
