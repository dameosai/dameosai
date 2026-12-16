<?php

/**
 * Dameosai - Global Footer Partial
 */
if (!isset($base_url)) {
    $request_uri = $_SERVER['SCRIPT_NAME'];
    $base_url = "./";
    if (strpos($request_uri, '/auth/') !== false || strpos($request_uri, '/admin/') !== false || strpos($request_uri, '/policies/') !== false) {
        $base_url = "../";
    }
}
?>
<!-- Footer Section -->
<footer class="mt-auto bg-[#f5f5f7] text-[#333333] border-t border-[#e0e0e0] py-16 relative z-10 font-text">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-5 gap-8">
            <!-- Branding -->
            <div class="space-y-4">
                <h3 class="text-[#1d1d1f] font-display font-semibold text-lg tracking-wider">DAMEOSAI</h3>
                <p class="text-[14px] leading-relaxed text-[#7a7a7a]">
                    <?php echo h($global_settings['site_footer_description'] ?? 'A premium software house and digital services marketplace. We design and deliver custom web platforms, mobile apps, and SaaS templates engineered for speed and scale.'); ?>
                </p>
                <?php
                $socials = [];
                if (isset($pdo)) {
                    try {
                        $socials = $pdo->query("SELECT * FROM social_links ORDER BY sort_order ASC, id ASC")->fetchAll();
                    } catch (PDOException $e) {
                        // Fail silently
                    }
                }
                if (empty($socials)) {
                    $socials = [
                        ['name' => 'Github', 'icon' => 'akar-icons:github-fill', 'url' => 'https://github.com'],
                        ['name' => 'LinkedIn', 'icon' => 'akar-icons:linkedin-box-fill', 'url' => 'https://linkedin.com'],
                        ['name' => 'Twitter', 'icon' => 'ri:twitter-x-fill', 'url' => 'https://twitter.com'],
                        ['name' => 'Facebook', 'icon' => 'akar-icons:facebook-fill', 'url' => 'https://facebook.com'],
                        ['name' => 'Instagram', 'icon' => 'akar-icons:instagram-fill', 'url' => 'https://instagram.com'],
                        ['name' => 'YouTube', 'icon' => 'akar-icons:youtube-fill', 'url' => 'https://youtube.com']
                    ];
                }
                ?>
                <div class="flex flex-wrap gap-4 text-zinc-400">
                    <?php foreach ($socials as $social): ?>
                        <a href="<?php echo h($social['url']); ?>" target="_blank" class="hover:text-[#0066cc] transition-colors text-lg active-scale" title="<?php echo h($social['name']); ?>">
                            <span class="iconify" data-icon="<?php echo h($social['icon']); ?>"></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <!-- Categories -->
            <div>
                <h4 class="text-[#1d1d1f] font-semibold text-[14px] uppercase tracking-wider mb-4">Our Services</h4>
                <ul class="space-y-0.5 text-[17px] leading-[2.41] text-[#333333]">
                    <?php
                    $footer_services = [];
                    if (isset($pdo)) {
                        try {
                            $footer_services = $pdo->query("SELECT * FROM navigation_menus WHERE position = 'footer_services' ORDER BY sort_order ASC, id ASC")->fetchAll();
                        } catch (PDOException $e) {}
                    }
                    if (empty($footer_services)) {
                        $footer_services = [
                            ['label' => 'Full-Stack Web Apps', 'url' => 'projects?cat=fullstack'],
                            ['label' => 'Mobile Flutter Apps', 'url' => 'projects?cat=mobile'],
                            ['label' => 'Backend APIs & Bots', 'url' => 'projects?cat=scripts'],
                            ['label' => 'Web Templates & Landing Pages', 'url' => 'projects?cat=web-templates']
                        ];
                    }
                    foreach ($footer_services as $menu):
                        $target_url = $base_url . $menu['url'];
                        if (strpos($menu['url'], 'http://') === 0 || strpos($menu['url'], 'https://') === 0) {
                            $target_url = $menu['url'];
                        }
                    ?>
                        <li><a href="<?php echo h($target_url); ?>" class="hover:text-[#0066cc] transition-colors"><?php echo h($menu['label']); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <!-- Support & Links -->
            <div>
                <h4 class="text-[#1d1d1f] font-semibold text-[14px] uppercase tracking-wider mb-4">Company</h4>
                <ul class="space-y-0.5 text-[17px] leading-[2.41] text-[#333333]">
                    <?php
                    $footer_company = [];
                    if (isset($pdo)) {
                        try {
                            $footer_company = $pdo->query("SELECT * FROM navigation_menus WHERE position = 'footer_company' ORDER BY sort_order ASC, id ASC")->fetchAll();
                        } catch (PDOException $e) {}
                    }
                    if (empty($footer_company)) {
                        $footer_company = [
                            ['label' => 'About Us', 'url' => 'about'],
                            ['label' => 'Companies', 'url' => 'companies'],
                            ['label' => 'FAQs', 'url' => 'faq'],
                            ['label' => 'Dameos Support', 'url' => 'support'],
                            ['label' => 'Sitemap XML', 'url' => 'sitemap.xml']
                        ];
                    }
                    foreach ($footer_company as $menu):
                        $target_url = $base_url . $menu['url'];
                        if (strpos($menu['url'], 'http://') === 0 || strpos($menu['url'], 'https://') === 0) {
                            $target_url = $menu['url'];
                        }
                    ?>
                        <li><a href="<?php echo h($target_url); ?>" class="hover:text-[#0066cc] transition-colors"><?php echo h($menu['label']); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <!-- Company Portals -->
            <div>
                <h4 class="text-[#1d1d1f] font-semibold text-[14px] uppercase tracking-wider mb-4">Company Portals</h4>
                <ul class="space-y-0.5 text-[17px] leading-[2.41] text-[#333333]">
                    <li><a href="https://lms.dameosai.com" target="_blank" class="hover:text-[#0066cc] transition-colors">DameosLMS</a></li>
                    <li><a href="https://mail.dameosai.com" target="_blank" class="hover:text-[#0066cc] transition-colors">Dameosmail</a></li>
                    <li><a href="https://pms.dameosai.com" target="_blank" class="hover:text-[#0066cc] transition-colors">DameosPMS</a></li>
                </ul>
            </div>
            <!-- Subscribe -->
            <div>
                <h4 class="text-[#1d1d1f] font-semibold text-[14px] uppercase tracking-wider mb-4">Subscribe</h4>
                <p class="text-[14px] text-[#7a7a7a] mb-4">Stay updated with our latest news and offers.</p>
                <form id="footer-subscribe-form" action="<?php echo $base_url; ?>subscribe" method="POST" class="flex flex-col gap-2">
                    <input type="email" name="email" placeholder="Your email address" class="w-full px-4 py-2 rounded-xl bg-white border border-[#e0e0e0] text-sm outline-none text-[#1d1d1f] placeholder:text-[#7a7a7a] focus:border-[#0066cc] transition-colors" required>
                    <button type="submit" class="w-full bg-[#0066cc] hover:bg-[#0071e3] text-white text-xs font-semibold py-2 px-4 rounded-xl transition-colors active-scale">Subscribe</button>
                </form>
            </div>
        </div>

        <div class="mt-12 pt-8 border-t border-[#e0e0e0] text-center flex flex-col md:flex-row justify-between items-center gap-4 text-xs text-[#7a7a7a]">
            <p>
                &copy; <span id="year"></span>
                <a href="<?php echo $base_url; ?>" class="hover:text-[#0066cc] transition-colors">Dameosai</a>. All rights reserved.
            </p>
            <div>
                <ul class="flex flex-wrap justify-center gap-x-4 gap-y-2">
                    <li><a href="<?php echo $base_url; ?>policies/privacy-policy" class="hover:text-[#0066cc] transition-colors">Privacy Policy</a></li>
                    <li><a href="<?php echo $base_url; ?>policies/term-and-condition" class="hover:text-[#0066cc] transition-colors">Terms of Service</a></li>
                    <li><a href="<?php echo $base_url; ?>policies/refund-policy" class="hover:text-[#0066cc] transition-colors">Refund Policy</a></li>
                    <li><a href="<?php echo $base_url; ?>policies/cookies" class="hover:text-[#0066cc] transition-colors">Cookie Policy</a></li>
                </ul>
            </div>
            <p>Owned by <a href="https://entracloud.net/" class="hover:text-[#0066cc] transition-colors">entracloud</a></p>
        </div>
        <div class="mt-10 pt-6 overflow-hidden text-center">
            <div class="mm-wordmark bg-gradient-to-b from-slate-900/20 via-slate-900/10 to-transparent dark:from-white/15 dark:via-white/5 dark:to-transparent bg-clip-text text-transparent tracking-tighter">Dameosai</div>
        </div>
    </div>
</footer>

<!-- Premium Cookie Consent Banner (Google Consent Mode v2 Advanced Compliance) -->
<div id="consent-banner" class="fixed bottom-6 left-6 right-6 md:left-auto md:max-w-md z-[9999] bg-white/95 dark:bg-[#151D30]/95 backdrop-blur-md border border-slate-200/60 dark:border-slate-800/60 p-6 rounded-3xl shadow-2xl transition-all duration-500 translate-y-12 opacity-0 pointer-events-none space-y-4">
    <div class="flex items-start gap-3.5">
        <div class="w-10 h-10 rounded-2xl bg-indigo-50 dark:bg-violet-950/20 text-indigo-650 dark:text-violet-400 flex items-center justify-center text-xl shrink-0 border border-indigo-100/40 dark:border-indigo-900/30">
            <span class="iconify" data-icon="solar:shield-keyhole-bold"></span>
        </div>
        <div class="space-y-1">
            <h4 class="font-heading font-extrabold text-sm text-slate-900 dark:text-white">Cookie Consent Preferences</h4>
            <p class="text-[11px] text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                We use cookies and analytical tags to optimize your performance and marketing experience. Customize your choices below.
            </p>
        </div>
    </div>

    <!-- Granular customization panel -->
    <div id="consent-custom-panel" class="hidden border-t border-slate-100 dark:border-slate-800/60 pt-4 mt-3 space-y-3 max-h-[160px] overflow-y-auto pr-1">
        <!-- Essential storage (always checked & disabled) -->
        <div class="flex items-center justify-between py-1 bg-slate-50 dark:bg-slate-900/20 p-2.5 rounded-xl border border-slate-100/40 dark:border-slate-800/20">
            <div class="space-y-0.5">
                <span class="text-[10px] font-bold text-slate-700 dark:text-slate-355 block">Essential & Security</span>
                <p class="text-[9px] text-slate-450 dark:text-slate-500">Required for website authentication, CSRF, and cart.</p>
            </div>
            <input type="checkbox" checked disabled class="w-4 h-4 rounded cursor-not-allowed accent-indigo-600">
        </div>
        <!-- Analytics Storage -->
        <div class="flex items-center justify-between py-1 bg-slate-50 dark:bg-slate-900/20 p-2.5 rounded-xl border border-slate-100/40 dark:border-slate-800/20">
            <div class="space-y-0.5">
                <span class="text-[10px] font-bold text-slate-700 dark:text-slate-355 block">Analytics & Performance</span>
                <p class="text-[9px] text-slate-450 dark:text-slate-500">Helps us analyze visitor counts and traffic origins.</p>
            </div>
            <input type="checkbox" id="consent-chk-analytics" checked class="w-4 h-4 rounded cursor-pointer accent-indigo-600">
        </div>
        <!-- Ad Storage & Personalization -->
        <div class="flex items-center justify-between py-1 bg-slate-50 dark:bg-slate-900/20 p-2.5 rounded-xl border border-slate-100/40 dark:border-slate-800/20">
            <div class="space-y-0.5">
                <span class="text-[10px] font-bold text-slate-700 dark:text-slate-355 block">Marketing & Ads</span>
                <p class="text-[9px] text-slate-450 dark:text-slate-500">Enables personalized Google advertisements and data feeds.</p>
            </div>
            <input type="checkbox" id="consent-chk-marketing" checked class="w-4 h-4 rounded cursor-pointer accent-indigo-600">
        </div>
        <!-- Personalization Storage -->
        <div class="flex items-center justify-between py-1 bg-slate-50 dark:bg-slate-900/20 p-2.5 rounded-xl border border-slate-100/40 dark:border-slate-800/20">
            <div class="space-y-0.5">
                <span class="text-[10px] font-bold text-slate-700 dark:text-slate-355 block">Personalization preferences</span>
                <p class="text-[9px] text-slate-450 dark:text-slate-500">Preserves language choices and dashboard styling preferences.</p>
            </div>
            <input type="checkbox" id="consent-chk-personalization" checked class="w-4 h-4 rounded cursor-pointer accent-indigo-600">
        </div>
    </div>

    <!-- Actions block -->
    <div class="flex flex-col gap-2 pt-2 border-t border-slate-150/40 dark:border-slate-800/60">
        <div class="flex gap-2">
            <button id="consent-btn-reject" class="flex-1 px-4 py-2 border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-bold rounded-xl text-[10px] hover:bg-slate-50 dark:hover:bg-slate-900/40 transition-all cursor-pointer">Reject All</button>
            <button id="consent-btn-accept" class="flex-1 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white font-bold rounded-xl text-[10px] shadow-lg shadow-indigo-600/10 transition-colors cursor-pointer">Accept All</button>
        </div>
        <div class="flex justify-between items-center text-[9px] px-1 pt-1 text-slate-450">
            <button id="consent-btn-customize" class="hover:text-indigo-600 dark:hover:text-violet-400 transition-all font-semibold cursor-pointer underline">Customize Settings...</button>
            <span class="font-light">Advanced Consent Mode</span>
        </div>
    </div>
<!-- Login Required Modal for Free Downloads -->
<div id="login-required-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm hidden items-center justify-center p-4 transition-all duration-300">
    <div class="bg-white dark:bg-[#1d1d1f] border border-[#e0e0e0] dark:border-[#333333] rounded-[24px] max-w-md w-full p-8 shadow-2xl relative animate-in fade-in zoom-in-95 duration-200">
        <button type="button" onclick="closeLoginModal()" class="absolute top-5 right-5 w-8 h-8 rounded-full bg-[#f5f5f7] dark:bg-[#2a2a2c] hover:bg-[#e5e5e7] dark:hover:bg-[#3a3a3c] text-[#7a7a7a] hover:text-[#1d1d1f] dark:hover:text-white transition-colors flex items-center justify-center cursor-pointer">
            <span class="iconify text-lg" data-icon="solar:close-circle-bold"></span>
        </button>
        <div class="text-center space-y-4">
            <div class="w-16 h-16 rounded-full bg-emerald-50 dark:bg-emerald-950/30 text-emerald-600 dark:text-emerald-400 mx-auto flex items-center justify-center text-3xl shadow-inner">
                <span class="iconify" data-icon="solar:lock-password-bold"></span>
            </div>
            <div class="space-y-2">
                <h3 class="font-display font-bold text-2xl text-[#1d1d1f] dark:text-white">Sign In to Download</h3>
                <p class="text-sm text-[#7a7a7a] dark:text-slate-400 leading-relaxed font-normal">
                    Free project downloads require an active Dameosai account. Please sign in or create a free account to download instantly.
                </p>
            </div>
            <div class="pt-4 flex flex-col gap-3">
                <a id="login-modal-signin-btn" href="<?php echo $base_url; ?>auth/login" class="w-full py-3.5 px-6 rounded-full bg-[#0066cc] hover:bg-[#0077ed] text-white font-semibold text-sm transition-all shadow-md active-scale flex items-center justify-center gap-2">
                    <span class="iconify text-lg" data-icon="solar:login-2-bold"></span>
                    <span>Sign In to Your Account</span>
                </a>
                <a id="login-modal-signup-btn" href="<?php echo $base_url; ?>auth/signup" class="w-full py-3.5 px-6 rounded-full bg-[#f5f5f7] dark:bg-[#2a2a2c] hover:bg-[#e5e5e7] dark:hover:bg-[#3a3a3c] text-[#1d1d1f] dark:text-white font-semibold text-sm transition-all border border-[#e0e0e0] dark:border-[#333333] active-scale flex items-center justify-center gap-2">
                    <span class="iconify text-lg" data-icon="solar:user-plus-bold"></span>
                    <span>Create Free Account</span>
                </a>
            </div>
            <p class="text-[11px] text-[#7a7a7a] pt-2">Instant download begins immediately after authentication.</p>
        </div>
    </div>
</div>

<script>
    window.IS_USER_LOGGED_IN = <?php echo !empty($current_user) ? 'true' : 'false'; ?>;
    window.baseUrl = "<?php echo $base_url; ?>";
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

    // Check if user choice is already saved
    var savedChoice = localStorage.getItem('dameosai_consent_mode');
    if (savedChoice) {
        return; // Already handled, do not show banner
    }

    // Check for debug flag or localhost to force display during development
    var urlParams = new URLSearchParams(window.location.search);
    var isDebug = urlParams.has('debug_consent') || window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1';

    if (isDebug) {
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
                showBanner();
            }
        }
    }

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
        if (typeof gtag === 'function') {
            gtag('consent', 'update', consentObj);
        }
        localStorage.setItem('dameosai_consent_mode', JSON.stringify(consentObj));
        hideBanner();
    }
})();
</script>
<script src="https://unpkg.com/aos@2.3.4/dist/aos.js"></script>
<script>
  document.addEventListener('DOMContentLoaded', function () {
    if (typeof AOS !== 'undefined') {
      AOS.init({ duration: 700, once: true, offset: 40, easing: 'ease-out-cubic' });
    }
  });
  window.addEventListener('load', function () {
    if (typeof AOS !== 'undefined') {
      setTimeout(function () {
        AOS.refreshHard();
      }, 350);
    }
  });
</script>
</body>

</html>