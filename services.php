<?php
/**
 * Dameosai - Custom IT & Software Development Services
 */
require_once 'db/config.php';

$error_message = '';
$success_message = '';

// Handle Quote Form Submit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_quote'])) {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    } elseif (!verify_recaptcha('services')) {
        $error_message = "reCAPTCHA verification failed. Please verify you are not a robot.";
    } else {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $service = trim($_POST['service'] ?? '');
        $details = trim($_POST['details'] ?? '');
        
        if (empty($name) || empty($email) || empty($service) || empty($details)) {
            $error_message = "All form fields are required.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_message = "Please enter a valid email address.";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO quote_requests (name, email, service, details) VALUES (?, ?, ?, ?)");
                $stmt->execute([$name, $email, $service, $details]);
                $success_message = "Thank you! Your quote request has been submitted successfully. We will get back to you within 24 hours.";
                log_activity('system', 'Received Service Quote Request', "From: $name ($email)\nService: $service");
            } catch (PDOException $e) {
                $error_message = "An error occurred while saving your request. Please try again.";
            }
        }
    }
}

try {
    $custom_services_stmt = $pdo->query("SELECT * FROM custom_services WHERE status = 1 ORDER BY id ASC");
    $custom_services_list = $custom_services_stmt->fetchAll();
} catch (PDOException $e) {
    $custom_services_list = [];
}

// Fallback to default custom services if DB query is empty
if (empty($custom_services_list)) {
    $custom_services_list = [
        [
            'title' => 'Custom Web Applications',
            'icon' => 'solar:globus-bold',
            'description' => 'Full-stack business portals, administrative control panels, and SaaS networks engineered with clean architectures and fast database persistence.',
            'features' => "React & Next.js Frontends\nSecure PHP / Laravel Backends\nReal-time WebSocket Portals",
            'starting_price' => 95000.00
        ],
        [
            'title' => 'Mobile Application Dev',
            'icon' => 'solar:iphone-bold',
            'description' => 'Cross-platform iOS and Android apps engineered with shared base code to minimize overheads while maximizing native execution speeds.',
            'features' => "Flutter & React Native Engines\nPush Notifications & Offline Sync\nPlay Store & App Store Publishing",
            'starting_price' => 120000.00
        ],
        [
            'title' => 'DevOps & Cloud Systems',
            'icon' => 'solar:cloud-bold',
            'description' => 'Highly available network orchestrations, automatic load balancing, staging pipeline systems, and custom database replication structures.',
            'features' => "AWS, GCP & DigitalOcean\nDocker & Kubernetes Deployments\nStrict Automated CI/CD Pipelines",
            'starting_price' => 80000.00
        ],
        [
            'title' => 'UI/UX Interactive Design',
            'icon' => 'solar:palette-bold',
            'description' => 'User journey mapping, wireframe structures, high-fidelity Figma mockups, and micro-interactive component design ready for coding.',
            'features' => "Figma Prototyping & Flowcharts\nBranding, Assets & Logo Design\nMobile-First Responsive layouts",
            'starting_price' => 45000.00
        ],
        [
            'title' => 'Custom SaaS Architecture',
            'icon' => 'solar:database-bold',
            'description' => 'Multitenant frameworks, secure JWT/Token authorization setups, stripe subscription flows, and third-party REST API orchestrations.',
            'features' => "Multitenancy Database Isolation\nPayment Systems Integration\nScalable Database Indexing",
            'starting_price' => 150000.00
        ],
        [
            'title' => 'Maintenance & SEO Audits',
            'icon' => 'solar:settings-bold',
            'description' => 'Security audit evaluations, speed performance enhancements, semantic markup index optimization, and ongoing retainer updates.',
            'features' => "Core Web Vitals Optimization\nSecurity Vulnerability Audits\nOrganic SEO Keyword Ranking",
            'starting_price' => 30000.00
        ]
    ];
}

$page_title = "Custom Software Services";
include 'assets/php/header.php';
?>
<?php if (is_recaptcha_enabled('services')): ?>
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>

<!-- Services Hero Banner (Light) -->
<section class="py-24 bg-white text-center border-b border-[#e0e0e0] relative overflow-hidden font-text">
    <div class="max-w-4xl mx-auto px-4 relative z-10 space-y-4">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Our Expertise</span>
        <h1 class="font-display font-semibold text-4xl sm:text-5xl text-[#1d1d1f] tracking-apple-tight leading-tight mt-6">
            Custom Software Engineering
        </h1>
        <p class="text-sm sm:text-base text-[#7a7a7a] max-w-2xl mx-auto leading-relaxed font-normal">
            We turn complex business specifications into secure, high-scale, and responsive digital products. Browse our core development services or contact our team for custom scopes.
        </p>
    </div>
</section>

<!-- Alerts Feedback -->
<div class="max-w-4xl mx-auto px-4 mt-8 font-text">
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-error text-xs mb-0"><?php echo h($error_message); ?></div>
    <?php endif; ?>
    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success text-xs mb-0"><?php echo h($success_message); ?></div>
    <?php endif; ?>
</div>

<!-- Custom Services Grid -->
<section class="py-20 bg-white">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 font-text">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            
            <?php foreach ($custom_services_list as $service): ?>
                <div class="bg-white border border-[#e0e0e0] p-8 rounded-lg space-y-6 flex flex-col justify-between transition-all duration-300 group shadow-sm hover:shadow-md">
                    <div class="space-y-4">
                        <span class="w-12 h-12 rounded-full bg-[#fafafc] border border-[#f0f0f0] text-[#0066cc] flex items-center justify-center text-xl shrink-0 group-hover:bg-[#0066cc] group-hover:text-white transition-colors">
                            <span class="iconify" data-icon="<?php echo h($service['icon']); ?>"></span>
                        </span>
                        <h3 class="font-display font-semibold text-xl text-[#1d1d1f] tracking-apple-tight"><?php echo h($service['title']); ?></h3>
                        <p class="text-[#7a7a7a] text-[15px] font-normal leading-relaxed">
                            <?php echo h($service['description']); ?>
                        </p>
                        <ul class="space-y-2 pt-2">
                            <?php foreach (explode("\n", $service['features']) as $feat): ?>
                                <?php if (!empty(trim($feat))): ?>
                                    <li class="flex items-center gap-2 text-xs text-[#333333]"><span class="iconify text-[#0066cc]" data-icon="solar:check-circle-bold"></span> <?php echo h(trim($feat)); ?></li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="pt-6 border-t border-slate-100 flex justify-between items-center">
                        <div>
                            <span class="text-[10px] text-[#7a7a7a] uppercase font-semibold">Starting from</span>
                            <div class="text-sm font-semibold text-[#1d1d1f] font-display">Rs. <?php echo number_format($service['starting_price']); ?></div>
                        </div>
                        <button onclick="openQuoteModal('<?php echo h(addslashes($service['title'])); ?>')" class="bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold px-4 py-1.5 rounded-full text-xs transition-all active-scale">Request Quote</button>
                    </div>
                </div>
            <?php endforeach; ?>

        </div>
    </div>
</section>

<!-- Call To Action (Dark - Tile 3) -->
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mb-20 mt-10 font-text">
    <div class="bg-[#252527] text-white rounded-lg p-10 sm:p-14 text-center space-y-6 relative overflow-hidden border border-zinc-800 shadow-apple-product">
        <div class="relative z-10 max-w-2xl mx-auto space-y-4">
            <h2 class="font-display font-semibold text-3xl sm:text-4xl tracking-apple-tight leading-tight text-white">Need a Bespoke Architecture?</h2>
            <p class="text-[#cccccc] font-normal text-sm sm:text-base leading-relaxed tracking-apple-tight">
                Connect with our lead architects Talha and Akash to discuss your system integrations, scale limits, and custom database structures. We will review your specs and send a proposal in 24 hours.
            </p>
            <div class="pt-4">
                <button onclick="openQuoteModal('Custom SaaS Architecture')" class="bg-white hover:bg-[#fafafc] text-zinc-900 font-semibold px-8 py-3 rounded-full text-xs active-scale">Consult Our Architects</button>
            </div>
        </div>
    </div>
</section>

<!-- Quote Request Modal -->
<div id="quote-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="bg-white border border-[#e0e0e0] p-6 sm:p-8 rounded-lg max-w-lg w-full relative shadow-2xl flex flex-col max-h-[90vh] font-text">
        <button onclick="closeQuoteModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer z-10">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="text-center space-y-2 mb-4 shrink-0">
            <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Get a Proposal</span>
            <h3 class="font-display font-semibold text-2xl text-[#1d1d1f]">Request a Custom Quote</h3>
            <p class="text-xs text-[#7a7a7a]">Tell us about your requirements, timeline, and goals.</p>
        </div>

        <form id="quote-request-form" method="POST" action="" class="space-y-4 pt-2 overflow-y-auto pr-2 flex-1 scrollbar-thin text-left">
            <input type="hidden" name="submit_quote" value="1">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <div class="space-y-1">
                <label for="quote-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Your Name</label>
                <input type="text" id="quote-name" name="name" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] placeholder:text-[#7a7a7a]" placeholder="Enter name" required>
            </div>
            
            <div class="space-y-1">
                <label for="quote-email" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Email Address</label>
                <input type="email" id="quote-email" name="email" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] placeholder:text-[#7a7a7a]" placeholder="Enter email" required>
            </div>

            <div class="space-y-1">
                <label for="quote-service-select" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Select Service Track</label>
                <select id="quote-service-select" name="service" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] text-sm outline-none text-[#1d1d1f] bg-white focus:border-[#0066cc]" required>
                    <?php foreach ($custom_services_list as $service): ?>
                        <option value="<?php echo h($service['title']); ?>"><?php echo h($service['title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="space-y-1">
                <label for="quote-details" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Project Details & Requirements</label>
                <textarea id="quote-details" name="details" rows="4" class="w-full px-4 py-3 rounded-xl border border-[#e0e0e0] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] placeholder:text-[#7a7a7a]" placeholder="Provide system details, integrations, and target timeline..." required></textarea>
            </div>

            <?php if (is_recaptcha_enabled('services')): ?>
            <!-- Google reCAPTCHA widget -->
            <div class="py-2 flex justify-center">
                <div class="g-recaptcha" data-sitekey="<?php echo h(get_recaptcha_site_key()); ?>"></div>
            </div>
            <?php endif; ?>

            <button type="submit" class="w-full bg-[#0066cc] hover:bg-[#0071e3] text-white font-semibold py-3.5 rounded-full text-xs transition-colors active-scale">Submit Quote Request</button>
        </form>
    </div>
</div>

<script>
function openQuoteModal(serviceName) {
    const modal = document.getElementById("quote-modal");
    const select = document.getElementById("quote-service-select");
    if (modal && select) {
        select.value = serviceName;
        modal.classList.remove("hidden");
        modal.classList.add("flex");
    }
}

function closeQuoteModal() {
    const modal = document.getElementById("quote-modal");
    if (modal) {
        modal.classList.add("hidden");
        modal.classList.remove("flex");
    }
}

// Close modal when clicking outside form box
document.getElementById("quote-modal").addEventListener("click", function(e) {
    if (e.target === this) {
        closeQuoteModal();
    }
});
</script>

<?php include 'assets/php/footer.php'; ?>