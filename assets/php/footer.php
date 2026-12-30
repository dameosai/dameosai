<?php

/**
 * Dameosai - Global Footer Partial
 */
if (!isset($base_url)) {
    $base_url = function_exists('app_base_url') ? app_base_url() : '/';
}
?>
<!-- Footer Section -->
<footer class="mt-auto site-footer bg-[#f8fafc] text-[#0a0a0a] border-t border-[#e2e8f0] py-16 relative z-10 font-text">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <?php
        $footer_contact_address = trim((string)($global_settings['contact_address'] ?? ''));
        $footer_contact_email = trim((string)($global_settings['contact_email'] ?? ''));
        $footer_contact_phone = trim((string)($global_settings['contact_phone'] ?? ''));
        if ($footer_contact_address !== '' || $footer_contact_email !== '' || $footer_contact_phone !== ''):
        ?>
        <!-- Business Contact Strip (Row above footer columns) -->
        <div class="mb-12 pb-8 border-b border-[#e2e8f0] grid grid-cols-1 md:grid-cols-3 gap-6">
            <?php if ($footer_contact_address !== ''): ?>
                <div class="flex items-start gap-3">
                    <span class="w-9 h-9 rounded-xl bg-[#0066ff]/10 text-[#0066ff] flex items-center justify-center shrink-0">
                        <span class="iconify text-lg" data-icon="solar:map-point-bold" aria-hidden="true"></span>
                    </span>
                    <div>
                        <span class="block text-[10px] font-bold uppercase tracking-widest text-slate-400">Address</span>
                        <p class="text-xs sm:text-sm text-slate-700 leading-relaxed mt-0.5"><?php echo h($footer_contact_address); ?></p>
                    </div>
                </div>
            <?php endif; ?>
            <?php if ($footer_contact_email !== ''): ?>
                <div class="flex items-start gap-3">
                    <span class="w-9 h-9 rounded-xl bg-[#0066ff]/10 text-[#0066ff] flex items-center justify-center shrink-0">
                        <span class="iconify text-lg" data-icon="solar:letter-bold" aria-hidden="true"></span>
                    </span>
                    <div>
                        <span class="block text-[10px] font-bold uppercase tracking-widest text-slate-400">Email</span>
                        <a href="mailto:<?php echo h($footer_contact_email); ?>" class="text-xs sm:text-sm text-slate-700 hover:text-[#0066ff] transition-colors mt-0.5 block break-all"><?php echo h($footer_contact_email); ?></a>
                    </div>
                </div>
            <?php endif; ?>
            <?php if ($footer_contact_phone !== ''): ?>
                <div class="flex items-start gap-3">
                    <span class="w-9 h-9 rounded-xl bg-[#0066ff]/10 text-[#0066ff] flex items-center justify-center shrink-0">
                        <span class="iconify text-lg" data-icon="solar:phone-bold" aria-hidden="true"></span>
                    </span>
                    <div>
                        <span class="block text-[10px] font-bold uppercase tracking-widest text-slate-400">Phone</span>
                        <a href="tel:<?php echo h($footer_contact_phone); ?>" class="text-xs sm:text-sm text-slate-700 hover:text-[#0066ff] transition-colors mt-0.5 block"><?php echo h($footer_contact_phone); ?></a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-5 gap-8">
            <!-- Branding -->
            <div class="space-y-4">
                <h3 class="text-[#0a0a0a] font-display font-semibold text-lg tracking-wider"><?php echo h($site_name ?? 'DAMEOSAI'); ?></h3>
                <?php if (!empty($global_settings['site_footer_description'])): ?>
                <p class="text-[14px] leading-relaxed text-slate-500">
                    <?php echo h($global_settings['site_footer_description']); ?>
                </p>
                <?php endif; ?>
        <?php
                $socials = [];
                if (isset($pdo)) {
                    try {
                        $socials = $pdo->query("SELECT * FROM social_links ORDER BY sort_order ASC, id ASC")->fetchAll();
                    } catch (PDOException $e) {
                        // Fail silently
                    }
                }
                ?>
                <div class="flex flex-wrap gap-4 text-slate-500">
                    <?php foreach ($socials as $social): ?>
                        <a href="<?php echo h($social['url']); ?>" target="_blank" rel="noopener noreferrer" class="hover:text-[#0066ff] transition-colors text-lg active-scale" title="<?php echo h($social['name']); ?>">
                            <span class="iconify" data-icon="<?php echo h($social['icon']); ?>"></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <!-- Categories -->
            <div>
                <h4 class="text-[#0a0a0a] font-semibold text-sm uppercase tracking-wider mb-4">Our Services</h4>
                <ul class="space-y-1.5 text-sm leading-relaxed text-slate-600">
                    <?php
                    $footer_services = [];
                    if (isset($pdo)) {
                        try {
                            $footer_services = $pdo->query("SELECT * FROM navigation_menus WHERE position = 'footer_services' ORDER BY sort_order ASC, id ASC")->fetchAll();
                        } catch (PDOException $e) {}
                    }
                    foreach ($footer_services as $menu):
                        $target_url = localized_app_url($menu['url']);
                        if (strpos($menu['url'], 'http://') === 0 || strpos($menu['url'], 'https://') === 0) {
                            $target_url = $menu['url'];
                        }
                    ?>
                        <li><a href="<?php echo h($target_url); ?>" class="hover:text-[#0066ff] transition-colors"><?php echo h($menu['label']); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <!-- Support & Links -->
            <div>
                <h4 class="text-[#0a0a0a] font-semibold text-sm uppercase tracking-wider mb-4">Company</h4>
                <ul class="space-y-1.5 text-sm leading-relaxed text-slate-600">
                    <?php
                    $footer_company = [];
                    if (isset($pdo)) {
                        try {
                            $footer_company = $pdo->query("SELECT * FROM navigation_menus WHERE position = 'footer_company' ORDER BY sort_order ASC, id ASC")->fetchAll();
                        } catch (PDOException $e) {}
                    }
                    foreach ($footer_company as $menu):
                        $target_url = localized_app_url($menu['url']);
                        if (strpos($menu['url'], 'http://') === 0 || strpos($menu['url'], 'https://') === 0) {
                            $target_url = $menu['url'];
                        }
                    ?>
                        <li><a href="<?php echo h($target_url); ?>" class="hover:text-[#0066ff] transition-colors"><?php echo h($menu['label']); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <!-- Company Portals -->
            <div>
                <h4 class="text-[#0a0a0a] font-semibold text-sm uppercase tracking-wider mb-4">Company Portals</h4>
                <ul class="space-y-1.5 text-sm leading-relaxed text-slate-600">
                    <li><a href="<?php echo h(dai_lms_url()); ?>" target="_blank" rel="noopener noreferrer" class="hover:text-[#0066ff] transition-colors">DameosLMS</a></li>
                    <li><a href="https://mail.dameosai.com" target="_blank" rel="noopener noreferrer" class="hover:text-[#0066ff] transition-colors">Dameosmail</a></li>
                    <li><a href="<?php echo h(dai_pms_url()); ?>" target="_blank" rel="noopener noreferrer" class="hover:text-[#0066ff] transition-colors">DameosPMS</a></li>
                </ul>
            </div>
            <!-- Subscribe -->
            <div>
                <h4 class="text-[#0a0a0a] font-semibold text-sm uppercase tracking-wider mb-4">Subscribe</h4>
                <p class="text-[14px] text-slate-500 mb-4">Stay updated with our latest news and offers.</p>
                <form id="footer-subscribe-form" action="<?php echo $base_url; ?>subscribe" method="POST" class="flex flex-col gap-2">
                    <input type="email" name="email" placeholder="Your email address" class="w-full px-4 py-2 rounded-xl bg-white border border-[#e0e0e0] text-sm outline-none text-[#0a0a0a] placeholder:text-slate-500 focus:border-[#0066ff] transition-colors" required>
                    <button type="submit" class="w-full bg-[#0066ff] hover:bg-[#0052cc] text-white text-xs font-semibold py-2 px-4 rounded-xl transition-colors active-scale">Subscribe</button>
                </form>
            </div>
        </div>

        <!-- Region, Currency, IP & Live Visitors Row (Before Copyright) -->
        <?php
        $footer_locale_cc = function_exists('get_active_country_code') ? get_active_country_code() : 'PK';
        $footer_locale_cur = function_exists('get_active_currency') ? get_active_currency() : ['code' => 'PKR', 'symbol' => 'Rs.'];
        $footer_locale_catalog = function_exists('get_country_currency_catalog') ? get_country_currency_catalog() : [];
        $footer_locale_country_name = $footer_locale_catalog[$footer_locale_cc]['name'] ?? $footer_locale_cc;
        $footer_client_ip = function_exists('client_ip_address') ? client_ip_address() : ($_SERVER['REMOTE_ADDR'] ?? 'Unknown');
        $footer_live_count = function_exists('get_live_visitor_count') ? get_live_visitor_count() : 1;
        ?>
        <div class="mt-10 pt-6 border-t border-[#e2e8f0] flex flex-col sm:flex-row flex-wrap items-center justify-between gap-4 text-xs text-slate-600">
            <button type="button" id="open-locale-modal-btn" class="inline-flex items-center gap-2 rounded-full border border-[#e0e0e0] bg-white hover:border-[#0066ff] px-3.5 py-2 text-xs font-semibold text-[#0a0a0a] shadow-sm transition-colors cursor-pointer">
                <span class="iconify text-[#0066ff] text-sm" data-icon="solar:global-bold" aria-hidden="true"></span>
                <span><?php echo h($footer_locale_country_name); ?> · <?php echo h($footer_locale_cur['code']); ?> (<?php echo h($footer_locale_cur['symbol']); ?>)</span>
            </button>
            <div class="flex flex-wrap items-center justify-center gap-4 sm:gap-6 text-xs text-slate-500">
                <p class="flex items-center gap-1.5">
                    <span class="iconify text-[#0066ff] text-sm" data-icon="solar:shield-network-bold" aria-hidden="true"></span>
                    <span>Your IP: <strong class="font-mono text-slate-700"><?php echo h($footer_client_ip); ?></strong></span>
                </p>
                <p class="flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse shrink-0" aria-hidden="true"></span>
                    <span>Live Visitors: <strong class="text-slate-700"><?php echo number_format($footer_live_count); ?></strong> online</span>
                </p>
            </div>
        </div>

        <div class="mt-6 pt-6 border-t border-[#e2e8f0] text-center flex flex-col md:flex-row justify-between items-center gap-4 text-xs text-slate-500">
            <p>
                &copy; <span id="year"></span>
                <a href="<?php echo $base_url; ?>" class="hover:text-[#0066ff] transition-colors">Dameosai</a>. All rights reserved.
            </p>
            <div>
                <ul class="flex flex-wrap justify-center gap-x-4 gap-y-2">
                    <li><a href="<?php echo h(dai_policies_url('privacy-policy')); ?>" class="hover:text-[#0066ff] transition-colors">Privacy Policy</a></li>
                    <li><a href="<?php echo h(dai_policies_url('term-and-condition')); ?>" class="hover:text-[#0066ff] transition-colors">Terms of Service</a></li>
                    <li><a href="<?php echo h(dai_policies_url('refund-policy')); ?>" class="hover:text-[#0066ff] transition-colors">Refund Policy</a></li>
                    <li><a href="<?php echo h(dai_policies_url('cookies')); ?>" class="hover:text-[#0066ff] transition-colors">Cookie Policy</a></li>
                    <li><a href="<?php echo h(dai_policies_url('account-deletion')); ?>" class="hover:text-[#0066ff] transition-colors">Account Deletion</a></li>
                </ul>
            </div>
            <p>Owned by <a href="https://entracloud.net/" target="_blank" rel="noopener noreferrer" class="hover:text-[#0066ff] transition-colors">entracloud</a></p>
        </div>
        <div class="mt-10 pt-6 overflow-hidden text-center">
            <div class="mm-wordmark bg-gradient-to-b from-blue-700/25 via-slate-900/10 to-transparent bg-clip-text text-transparent tracking-tighter" aria-hidden="true">Dameosai</div>
        </div>
    </div>
</footer>

<!-- Premium Cookie Consent Banner (Google Consent Mode v2 Advanced Compliance) -->
<div id="consent-banner" role="dialog" aria-modal="false" aria-labelledby="consent-heading" aria-describedby="consent-description" class="fixed bottom-6 left-6 right-6 md:left-auto md:max-w-md z-[9999] bg-white/95 backdrop-blur-md border border-slate-200/60 p-6 rounded-3xl shadow-2xl transition-all duration-500 translate-y-12 opacity-0 pointer-events-none space-y-4">
    <div class="flex items-start gap-3.5">
        <div class="w-10 h-10 rounded-2xl bg-blue-50 text-blue-700 flex items-center justify-center text-xl shrink-0 border border-indigo-100/40">
            <span class="iconify" data-icon="solar:shield-keyhole-bold"></span>
        </div>
        <div class="space-y-1">
            <h2 id="consent-heading" class="font-heading font-extrabold text-sm text-slate-900">Cookie Consent Preferences</h2>
            <p id="consent-description" class="text-[11px] text-slate-500 font-light leading-relaxed">
                We use cookies and analytical tags to optimize your performance and marketing experience. Customize your choices below.
            </p>
        </div>
    </div>

    <!-- Granular customization panel -->
    <div id="consent-custom-panel" class="hidden border-t border-slate-100 pt-4 mt-3 space-y-3 max-h-[160px] overflow-y-auto pr-1">
        <!-- Essential storage (always checked & disabled) -->
        <div class="flex items-center justify-between py-1 bg-slate-50 p-2.5 rounded-xl border border-slate-100/40">
            <div class="space-y-0.5">
                <span class="text-[10px] font-bold text-slate-700 block">Essential & Security</span>
                <p class="text-[9px] text-slate-450">Required for website authentication, CSRF, and cart.</p>
            </div>
            <input type="checkbox" checked disabled class="w-4 h-4 rounded cursor-not-allowed accent-blue-600">
        </div>
        <!-- Analytics Storage -->
        <div class="flex items-center justify-between py-1 bg-slate-50 p-2.5 rounded-xl border border-slate-100/40">
            <div class="space-y-0.5">
                <span class="text-[10px] font-bold text-slate-700 block">Analytics & Performance</span>
                <p class="text-[9px] text-slate-450">Helps us analyze visitor counts and traffic origins.</p>
            </div>
            <input type="checkbox" id="consent-chk-analytics" class="w-4 h-4 rounded cursor-pointer accent-blue-600">
        </div>
        <!-- Ad Storage & Personalization -->
        <div class="flex items-center justify-between py-1 bg-slate-50 p-2.5 rounded-xl border border-slate-100/40">
            <div class="space-y-0.5">
                <span class="text-[10px] font-bold text-slate-700 block">Marketing & Ads</span>
                <p class="text-[9px] text-slate-450">Enables personalized Google advertisements and data feeds.</p>
            </div>
            <input type="checkbox" id="consent-chk-marketing" class="w-4 h-4 rounded cursor-pointer accent-blue-600">
        </div>
        <!-- Personalization Storage -->
        <div class="flex items-center justify-between py-1 bg-slate-50 p-2.5 rounded-xl border border-slate-100/40">
            <div class="space-y-0.5">
                <span class="text-[10px] font-bold text-slate-700 block">Personalization preferences</span>
                <p class="text-[9px] text-slate-450">Preserves language choices and dashboard styling preferences.</p>
            </div>
            <input type="checkbox" id="consent-chk-personalization" class="w-4 h-4 rounded cursor-pointer accent-blue-600">
        </div>
    </div>

    <!-- Actions block -->
    <div class="flex flex-col gap-2 pt-2 border-t border-slate-150/40">
        <div class="flex gap-2">
            <button id="consent-btn-reject" class="flex-1 px-4 py-2 border border-slate-200 text-slate-655 font-bold rounded-xl text-[10px] hover:bg-slate-50 transition-all cursor-pointer">Reject All</button>
            <button id="consent-btn-accept" class="flex-1 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl text-[10px] shadow-lg shadow-blue-600/10 transition-colors cursor-pointer">Accept All</button>
        </div>
        <div class="flex justify-between items-center text-[9px] px-1 pt-1 text-slate-450">
            <button id="consent-btn-customize" class="hover:text-indigo-600 transition-all font-semibold cursor-pointer underline">Customize Settings...</button>
            <span class="font-light">Advanced Consent Mode</span>
        </div>
    </div>
    </div>
<!-- Login Required Modal for Free Downloads -->
<div id="login-required-modal" role="dialog" aria-modal="true" aria-labelledby="login-required-heading" aria-describedby="login-required-description" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden items-center justify-center p-4 transition-all duration-300">
    <div class="bg-white border border-[#e0e0e0] rounded-[24px] max-w-md w-full p-8 shadow-2xl relative animate-in fade-in zoom-in-95 duration-200">
        <button type="button" onclick="closeLoginModal()" class="absolute top-5 right-5 w-8 h-8 rounded-full bg-[#f5f5f7] hover:bg-[#e5e5e7] text-slate-500 hover:text-[#0a0a0a] transition-colors flex items-center justify-center cursor-pointer">
            <span class="iconify text-lg" data-icon="solar:close-circle-bold"></span>
        </button>
        <div class="text-center space-y-4">
            <div class="w-16 h-16 rounded-full bg-emerald-50 text-emerald-600 mx-auto flex items-center justify-center text-3xl shadow-inner">
                <span class="iconify" data-icon="solar:lock-password-bold"></span>
            </div>
            <div class="space-y-2">
                <h2 id="login-required-heading" class="font-display font-bold text-2xl text-[#0a0a0a]">Sign In to Download</h2>
                <p id="login-required-description" class="text-sm text-slate-500 leading-relaxed font-normal">
                    Free project downloads require an active Dameosai account. Please sign in or create a free account to download instantly.
                </p>
            </div>
            <div class="pt-4 flex flex-col gap-3">
                <a id="login-modal-signin-btn" href="<?php echo h(dai_auth_url('login')); ?>" class="w-full py-3.5 px-6 rounded-full bg-[#0066ff] hover:bg-[#0052cc] text-white font-semibold text-sm transition-all shadow-md active-scale flex items-center justify-center gap-2">
                    <span class="iconify text-lg" data-icon="solar:login-2-bold"></span>
                    <span>Sign In to Your Account</span>
                </a>
                <a id="login-modal-signup-btn" href="<?php echo h(dai_auth_url('signup')); ?>" class="w-full py-3.5 px-6 rounded-full bg-[#f5f5f7] hover:bg-[#e5e5e7] text-[#0a0a0a] font-semibold text-sm transition-all border border-[#e0e0e0] active-scale flex items-center justify-center gap-2">
                    <span class="iconify text-lg" data-icon="solar:user-plus-bold"></span>
                    <span>Create Free Account</span>
                </a>
            </div>
            <p class="text-[11px] text-slate-500 pt-2">Instant download begins immediately after authentication.</p>
        </div>
    </div>
</div>

<!-- Country & Currency Selection Popup -->
<?php
$locale_modal_catalog = function_exists('get_country_currency_catalog') ? get_country_currency_catalog() : [];
$locale_modal_currencies = function_exists('get_enabled_currencies') ? get_enabled_currencies() : [];
$locale_modal_cc = function_exists('get_active_country_code') ? get_active_country_code() : 'PK';
$locale_modal_cur = function_exists('get_active_currency') ? get_active_currency() : ['code' => 'PKR', 'symbol' => 'Rs.', 'rate' => 1.0, 'is_base' => 1];
$locale_chosen_cookie = !empty($_COOKIE['dameosai_locale_chosen']);
?>
<div id="locale-selector-modal" role="dialog" aria-modal="true" aria-labelledby="locale-modal-heading" class="fixed inset-0 z-[9998] bg-black/50 backdrop-blur-sm hidden items-center justify-center p-4">
    <div class="bg-white border border-slate-200 rounded-[24px] max-w-md w-full p-6 sm:p-8 shadow-2xl relative space-y-5">
        <button type="button" id="close-locale-modal-btn" aria-label="Close" class="absolute top-4 right-4 w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-500 flex items-center justify-center cursor-pointer">
            <span class="iconify text-lg" data-icon="solar:close-circle-bold"></span>
        </button>
        <div class="space-y-1.5">
            <span class="inline-flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-widest text-[#0066ff]">
                <span class="iconify text-sm" data-icon="solar:global-bold"></span> Region &amp; Currency
            </span>
            <h2 id="locale-modal-heading" class="font-display font-bold text-xl text-[#0a0a0a]">Choose your country &amp; currency</h2>
            <p class="text-xs text-slate-500">Prices and applicable taxes will automatically adapt to your selected region.</p>
        </div>
        <form id="locale-selector-form" class="space-y-4">
            <div>
                <label for="locale-country-select" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Country / Region</label>
                <select id="locale-country-select" name="country" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-[#f8fafc] text-sm text-[#0a0a0a] outline-none focus:border-[#0066ff]">
                    <?php
                    $grouped_countries = [];
                    foreach ($locale_modal_catalog as $cc => $meta) {
                        $reg = $meta['region'] ?? 'Other';
                        $grouped_countries[$reg][$cc] = $meta;
                    }
                    foreach ($grouped_countries as $region_name => $region_items):
                    ?>
                        <optgroup label="<?php echo h($region_name); ?>">
                            <?php foreach ($region_items as $cc => $meta): ?>
                                <option value="<?php echo h($cc); ?>" data-default-currency="<?php echo h($meta['currency']); ?>" <?php echo $locale_modal_cc === $cc ? 'selected' : ''; ?>><?php echo h($meta['name']); ?> (<?php echo h($cc); ?>)</option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="locale-currency-select" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Currency</label>
                <select id="locale-currency-select" name="currency" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-[#f8fafc] text-sm text-[#0a0a0a] outline-none focus:border-[#0066ff]">
                    <?php foreach ($locale_modal_currencies as $code => $cur): ?>
                        <option value="<?php echo h($code); ?>" <?php echo $locale_modal_cur['code'] === $code ? 'selected' : ''; ?>><?php echo h($code); ?> — <?php echo h($cur['name']); ?> (<?php echo h($cur['symbol']); ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="w-full py-3 rounded-full bg-[#0066ff] hover:bg-[#0052cc] text-white font-semibold text-sm shadow-md transition-colors cursor-pointer">
                Apply Region &amp; Currency
            </button>
        </form>
    </div>
</div>

<script>
    window.IS_USER_LOGGED_IN = <?php echo !empty($current_user) ? 'true' : 'false'; ?>;
    window.baseUrl = "<?php echo $base_url; ?>";
    window.localeBaseUrl = "<?php echo h(localized_app_url()); ?>";
    window.DAMEOSAI_CURRENCY = <?php echo json_encode([
        'code' => $locale_modal_cur['code'],
        'symbol' => $locale_modal_cur['symbol'],
        'rate' => (float)($locale_modal_cur['rate'] ?? 1.0),
        'is_base' => !empty($locale_modal_cur['is_base']),
        'country' => $locale_modal_cc,
    ]); ?>;
    <?php
    $locale_active_tax = function_exists('get_applicable_tax') ? get_applicable_tax($locale_modal_cc) : null;
    ?>
    window.DAMEOSAI_TAX = <?php echo json_encode([
        'name' => $locale_active_tax ? (string)$locale_active_tax['tax_name'] : 'Tax',
        'rate' => $locale_active_tax ? (float)$locale_active_tax['rate_percent'] : 0.0,
        'country' => $locale_modal_cc,
    ]); ?>;
    window.formatPrice = function(baseAmount) {
        const cur = window.DAMEOSAI_CURRENCY || { code: 'PKR', symbol: 'Rs.', rate: 1, is_base: true };
        const n = parseFloat(baseAmount) || 0;
        const val = cur.is_base ? n : n * (parseFloat(cur.rate) || 1);
        const noDecimals = ['PKR', 'INR', 'JPY', 'KRW'].includes(cur.code) || (val >= 100 && Math.abs(val - Math.round(val)) < 0.005);
        return cur.symbol + ' ' + val.toLocaleString(undefined, {
            minimumFractionDigits: noDecimals ? 0 : 2,
            maximumFractionDigits: noDecimals ? 0 : 2
        });
    };
    (function() {
        const modal = document.getElementById('locale-selector-modal');
        const openBtn = document.getElementById('open-locale-modal-btn');
        const closeBtn = document.getElementById('close-locale-modal-btn');
        const form = document.getElementById('locale-selector-form');
        const countrySel = document.getElementById('locale-country-select');
        const currencySel = document.getElementById('locale-currency-select');
        if (!modal) return;
        const openModal = () => { modal.classList.remove('hidden'); modal.classList.add('flex'); };
        const closeModal = () => { modal.classList.remove('flex'); modal.classList.add('hidden'); };
        if (openBtn) openBtn.addEventListener('click', openModal);
        if (closeBtn) closeBtn.addEventListener('click', closeModal);
        modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
        if (countrySel && currencySel) {
            countrySel.addEventListener('change', () => {
                const opt = countrySel.options[countrySel.selectedIndex];
                const defCur = opt ? opt.getAttribute('data-default-currency') : '';
                if (defCur && Array.from(currencySel.options).some(o => o.value === defCur)) {
                    currencySel.value = defCur;
                }
            });
        }
        if (form) {
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const fd = new FormData();
                fd.append('country', countrySel.value);
                fd.append('currency', currencySel.value);
                fd.append('return_path', window.location.pathname.replace(/^\/+/, ''));
                try {
                    const res = await fetch(window.baseUrl + 'locale', { method: 'POST', body: fd });
                    const data = await res.json();
                    if (data && data.success) {
                        window.location.href = data.redirect_url || window.location.href;
                    }
                } catch (err) {
                    closeModal();
                }
            });
        }
        <?php if (!$locale_chosen_cookie): ?>
        if (!localStorage.getItem('dameosai_locale_prompted')) {
            localStorage.setItem('dameosai_locale_prompted', '1');
            window.setTimeout(openModal, 500);
        }
        <?php endif; ?>
    })();
</script>

<script src="<?php echo $base_url; ?>assets/js/script.js?v=<?php echo file_exists(dirname(__DIR__) . '/js/script.js') ? filemtime(dirname(__DIR__) . '/js/script.js') : time(); ?>"></script>

<script>
    document.getElementById("year").textContent = new Date().getFullYear();
</script>

<script>
(function() {
    var banner = document.getElementById('consent-banner');
    var btnAccept = document.getElementById('consent-btn-accept');
    var btnReject = document.getElementById('consent-btn-reject');
    var btnCustomize = document.getElementById('consent-btn-customize');
    var customPanel = document.getElementById('consent-custom-panel');

    // List of targeted ISO country codes (loaded dynamically from database settings)
    <?php
    $db_countries = (!empty($global_settings['consent_countries'])) ? $global_settings['consent_countries'] : 'AT,BE,BG,HR,CY,CZ,DK,EE,FI,FR,DE,GR,HU,IE,IT,LV,LT,LU,MT,NL,PL,PT,RO,SK,SI,ES,SE,GB,CH,NO,IS,LI';
    $countries_arr = array_filter(array_map('trim', explode(',', $db_countries)));
    ?>
    var targetCountries = <?php echo json_encode(array_values($countries_arr)); ?>;

    // Restore saved optional consent, when present.
    var savedChoice = localStorage.getItem('dameosai_consent_mode');
    if (savedChoice) {
        try {
            var savedConsent = JSON.parse(savedChoice);
            if (typeof window.dameosaiClarityConsent === 'function') window.dameosaiClarityConsent(savedConsent);
            if (savedConsent && typeof savedConsent === 'object' && typeof gtag === 'function') {
                gtag('consent', 'update', savedConsent);
            }
        } catch (e) {
            localStorage.removeItem('dameosai_consent_mode');
            savedChoice = null;
        }
        if (savedChoice) return;
    }

    // Check for debug flag or localhost to force display during development
    var urlParams = new URLSearchParams(window.location.search);
    var isDebug = false;
    var shouldRequestConsent = !targetCountries.length || isDebug;

    if (shouldRequestConsent) {
        showBanner();
    } else {
        // Fetch GeoIP country code dynamically
        fetch('<?php echo $base_url; ?>geoip.php')
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (data && data.fallback) {
                    // Server-side timed out/failed (firewalled). Try client-side fallback
                    fetchCountryClientSide();
                } else if (data && data.country_code) {
                    processCountry(data.country_code);
                } else {
                    fetchCountryClientSide();
                }
            })
            .catch(function() {
                fetchCountryClientSide();
            });

        function fetchCountryClientSide() {
            fetch('https://freeipapi.com/api/json')
                .then(function(r) { return r.json(); })
                .then(function(clientData) {
                    if (clientData && clientData.countryCode) {
                        processCountry(clientData.countryCode);
                    } else {
                        fetchCountryClientSideSecondary();
                    }
                })
                .catch(function() {
                    fetchCountryClientSideSecondary();
                });
        }

        function fetchCountryClientSideSecondary() {
            fetch('https://ipwho.is/')
                .then(function(r) { return r.json(); })
                .then(function(clientData) {
                    if (clientData && clientData.country_code) {
                        processCountry(clientData.country_code);
                    } else {
                        checkTimezoneFallback();
                    }
                })
                .catch(function() {
                    checkTimezoneFallback();
                });
        }

        function checkTimezoneFallback() {
            // Fallback: check browser timezone for European locales
            try {
                var tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
                if (tz && (tz.indexOf('Europe') !== -1 || tz.indexOf('London') !== -1 || tz.indexOf('Zurich') !== -1)) {
                    showBanner();
                }
            } catch(e) {}
        }

        function processCountry(code) {
            if (code && typeof code === 'string' && code.trim() !== '' && targetCountries.indexOf(code.toUpperCase()) !== -1) {
                shouldRequestConsent = true;
                showBanner();
            }
        }
    }

    window.dameosaiConsentApplied = function(consentObj) {
        if (!consentObj || typeof consentObj !== 'object') return;
        if (!shouldRequestConsent) {
            consentObj.ad_storage = 'denied';
            consentObj.analytics_storage = 'denied';
            consentObj.ad_user_data = 'denied';
            consentObj.ad_personalization = 'denied';
            consentObj.personalization_storage = 'denied';
        }
        localStorage.setItem('dameosai_consent_mode', JSON.stringify(consentObj));
        if (typeof gtag === 'function') gtag('consent', 'update', consentObj);
        if (typeof window.dameosaiClarityConsent === 'function') window.dameosaiClarityConsent(consentObj);
        if (shouldRequestConsent && !window.dameosaiAnalyticsConfigured && typeof gtag === 'function') {
            gtag('config', '<?php echo h($google_analytics_id ?? ''); ?>');
            window.dameosaiAnalyticsConfigured = true;
        }
        hideBanner();
    };

    function showBanner() {
        banner.classList.remove('pointer-events-none', 'opacity-0', 'translate-y-12');
        banner.classList.add('opacity-100', 'translate-y-0');
    }

    function hideBanner() {
        banner.classList.remove('opacity-100', 'translate-y-0');
        banner.classList.add('opacity-0', 'translate-y-12', 'pointer-events-none');
    }

    btnAccept.addEventListener('click', function() {
        var consent = {
            'ad_storage': 'granted',
            'analytics_storage': 'granted',
            'ad_user_data': 'granted',
            'ad_personalization': 'granted',
            'functionality_storage': 'granted',
            'personalization_storage': 'granted',
            'security_storage': 'granted'
        };
        updateConsent(consent);
    });

    btnReject.addEventListener('click', function() {
        var consent = {
            'ad_storage': 'denied',
            'analytics_storage': 'denied',
            'ad_user_data': 'denied',
            'ad_personalization': 'denied',
            'functionality_storage': 'granted', // essential
            'personalization_storage': 'denied',
            'security_storage': 'granted' // essential
        };
        updateConsent(consent);
    });

    btnCustomize.addEventListener('click', function(e) {
        e.preventDefault();
        if (customPanel.classList.contains('hidden')) {
            customPanel.classList.remove('hidden');
            btnCustomize.textContent = 'Save Custom Settings';
        } else {
            // Save custom settings
            var analytics = document.getElementById('consent-chk-analytics').checked ? 'granted' : 'denied';
            var marketing = document.getElementById('consent-chk-marketing').checked ? 'granted' : 'denied';
            var personalization = document.getElementById('consent-chk-personalization').checked ? 'granted' : 'denied';

            var consent = {
                'ad_storage': marketing,
                'analytics_storage': analytics,
                'ad_user_data': marketing,
                'ad_personalization': marketing,
                'functionality_storage': 'granted',
                'personalization_storage': personalization,
                'security_storage': 'granted'
            };
            updateConsent(consent);
        }
    });

    function updateConsent(consentObj) {
        window.dameosaiConsentApplied(consentObj);
    }
})();
</script>
</body>

</html>
