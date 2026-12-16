<?php
/**
 * Dameosai - Modern Software House Home Page
 */
$page_title = "Home - Software House & Code Shop";
include 'assets/php/header.php';

// Fetch featured and best-seller services/projects from database with cache
$cache_file = __DIR__ . '/db/cache_homepage.json';
$cache_time = 3600; // Cache for 1 hour

$homepage_data = null;
if (file_exists($cache_file) && (time() - filemtime($cache_file) < $cache_time)) {
    $homepage_data = json_decode(file_get_contents($cache_file), true);
}

if (!$homepage_data) {
    try {
        $stmt = $pdo->query("SELECT * FROM services WHERE featured = 1 LIMIT 4");
        $featured_projects = $stmt->fetchAll();

        $stmt = $pdo->query("SELECT * FROM services WHERE best_seller = 1 LIMIT 4");
        $best_sellers = $stmt->fetchAll();
        
        $tech_stmt = $pdo->query("SELECT * FROM technologies WHERE status = 1 ORDER BY sort_order ASC");
        $technologies_list = $tech_stmt->fetchAll();

        $test_stmt = $pdo->query("SELECT * FROM testimonials WHERE status = 1 ORDER BY created_at DESC LIMIT 6");
        $testimonials_list = $test_stmt->fetchAll();

        $feat_stmt = $pdo->query("SELECT * FROM features ORDER BY sort_order ASC, id ASC");
        $features_list = $feat_stmt->fetchAll();

        $homepage_data = [
            'featured_projects' => $featured_projects,
            'best_sellers' => $best_sellers,
            'technologies_list' => $technologies_list,
            'testimonials_list' => $testimonials_list,
            'features_list' => $features_list
        ];

        // Save to cache
        @file_put_contents($cache_file, json_encode($homepage_data));
    } catch (PDOException $e) {
        $featured_projects = [];
        $best_sellers = [];
        $technologies_list = [];
        $testimonials_list = [];
        $features_list = [];
        $homepage_data = null;
    }
}

if ($homepage_data) {
    $featured_projects = $homepage_data['featured_projects'];
    $best_sellers = $homepage_data['best_sellers'];
    $technologies_list = $homepage_data['technologies_list'];
    $testimonials_list = $homepage_data['testimonials_list'];
    $features_list = $homepage_data['features_list'];
}

// Dynamically resolve active prices based on current time
$now = time();
foreach ($featured_projects as &$product) {
    $product['pricing_type'] = $product['pricing_type'] ?? 'pricing';
    if ($product['pricing_type'] === 'free') {
        $product['price'] = 0.0;
        $product['original_price'] = 0.0;
        $product['discounted_price'] = 0.0;
        continue;
    }
    $product['original_price'] = (float)($product['original_price'] ?? 0.0);
    $product['discounted_price'] = (float)($product['discounted_price'] ?? 0.0);
    if ($product['original_price'] <= 0) {
        $product['original_price'] = (float)$product['price'];
    }
    $active_price = $product['original_price'];
    if ($product['discounted_price'] > 0 && !empty($product['discount_end_time'])) {
        $end_time = strtotime($product['discount_end_time']);
        if ($end_time > $now) {
            $active_price = $product['discounted_price'];
        }
    }
    $product['price'] = $active_price;
}
unset($product);

foreach ($best_sellers as &$product) {
    $product['pricing_type'] = $product['pricing_type'] ?? 'pricing';
    if ($product['pricing_type'] === 'free') {
        $product['price'] = 0.0;
        $product['original_price'] = 0.0;
        $product['discounted_price'] = 0.0;
        continue;
    }
    $product['original_price'] = (float)($product['original_price'] ?? 0.0);
    $product['discounted_price'] = (float)($product['discounted_price'] ?? 0.0);
    if ($product['original_price'] <= 0) {
        $product['original_price'] = (float)$product['price'];
    }
    $active_price = $product['original_price'];
    if ($product['discounted_price'] > 0 && !empty($product['discount_end_time'])) {
        $end_time = strtotime($product['discount_end_time']);
        if ($end_time > $now) {
            $active_price = $product['discounted_price'];
        }
    }
    $product['price'] = $active_price;
}
unset($product);

// Fallback to default features if DB query is empty
if (empty($features_list)) {
    $features_list = [
        ['title' => 'Clean Architecture', 'description' => 'Completely documented code directories, typed variables, and strict lint compliance.', 'icon' => 'solar:code-file-bold'],
        ['title' => 'Instant Setup', 'description' => 'Download source folders immediately upon checkout. Pre-configured and database-ready.', 'icon' => 'solar:bolt-bold'],
        ['title' => 'Cybersecurity First', 'description' => 'Protected inputs, parameterized PDO queries, JWT safety, and locked admin portals.', 'icon' => 'solar:shield-keyhole-bold'],
        ['title' => 'Developer Support', 'description' => 'Direct communication with the original core project authors for advice and customizations.', 'icon' => 'solar:dialog-bold']
    ];
}

// Fallback to default technology items if DB query is empty
if (empty($technologies_list)) {
    $technologies_list = [
        ['name' => 'Laravel', 'icon' => 'logos:laravel'],
        ['name' => 'React', 'icon' => 'logos:react'],
        ['name' => 'Next.js', 'icon' => 'logos:nextjs-icon'],
        ['name' => 'Flutter', 'icon' => 'logos:flutter'],
        ['name' => 'Android', 'icon' => 'logos:android-icon'],
        ['name' => 'Tailwind CSS', 'icon' => 'logos:tailwindcss-icon'],
        ['name' => 'PHP', 'icon' => 'logos:php'],
        ['name' => 'MySQL', 'icon' => 'logos:mysql'],
        ['name' => 'Python', 'icon' => 'logos:python'],
        ['name' => 'Flask', 'icon' => 'logos:flask'],
        ['name' => 'HTML5', 'icon' => 'logos:html-5'],
        ['name' => 'CSS3', 'icon' => 'logos:css-3'],
        ['name' => 'JavaScript', 'icon' => 'logos:javascript']
    ];
}

// Fallback to default testimonials if DB query is empty
if (empty($testimonials_list)) {
    $testimonials_list = [
        [
            'name' => 'Zainab Fatima',
            'designation' => 'SaaS Startup Founder',
            'comment' => "Dameosai's Laravel react templates are incredibly clean and structured. Implementing database hooks and Stripe webhook routers was straightforward and saved me weeks of groundwork.",
            'rating' => 5
        ],
        [
            'name' => 'Daniel Kowalski',
            'designation' => 'Lead Developer',
            'comment' => "The backend automation script from Talha and Akash was exactly what we needed to scale our maps research. Zero memory leaks, runs asynchronously, and parses data cleanly.",
            'rating' => 5
        ],
        [
            'name' => 'Ayesha Khan',
            'designation' => 'Software Contractor',
            'comment' => "I hire Dameosai for backend consultations and refactoring periodically. Their understanding of SQL index tuning, Redis configurations, and architecture reviews is top tier.",
            'rating' => 5
        ]
    ];
}
?>

<!-- Hero Banner Section (Sky-Blue SaaS Reference + AOS) -->
<section class="relative sky-hero-bg overflow-hidden pt-14 pb-20 lg:pt-20 lg:pb-24 border-b border-slate-200/70 dark:border-zinc-800">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-center">
            <!-- Left Column -->
            <div class="lg:col-span-6 text-left space-y-6" data-aos="fade-up">
                <span class="inline-flex items-center gap-2 text-xs font-semibold text-blue-700 dark:text-blue-300 px-3.5 py-1.5 rounded-full bg-white/90 dark:bg-zinc-900/90 border border-blue-200/80 dark:border-blue-800/50 shadow-sm">
                    <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                    <?php echo h($global_settings['hero_badge'] ?? 'IT Solutions & Software Development'); ?>
                </span>
                <h1 class="font-display font-extrabold text-4xl sm:text-5xl lg:text-[54px] text-slate-900 dark:text-white tracking-tight leading-[1.08]">
                    <?php echo h($global_settings['hero_title'] ?? 'Experience the Science of'); ?>
                    <span class="inline-block bg-blue-600 text-white px-3.5 py-0.5 rounded-2xl shadow-sm mt-1">Clean Code</span>
                </h1>
                <p class="text-base sm:text-lg font-normal leading-relaxed text-slate-600 dark:text-slate-300 max-w-xl">
                    <?php echo h($global_settings['hero_description'] ?? 'We craft high-performance SaaS applications, custom mobile platforms, and secure automation scripts engineered to scale.'); ?>
                </p>
                <div class="flex flex-wrap items-center gap-3 pt-2">
                    <a href="<?php echo h($global_settings['hero_btn_url'] ?? 'projects'); ?>" class="sky-pill-btn">
                        <?php echo h($global_settings['hero_btn_text'] ?? 'Browse Code Shop'); ?>
                    </a>
                    <a href="services" class="mm-pill-outline">
                        Explore Services &rarr;
                    </a>
                </div>
            </div>

            <!-- Right Column (Floating SaaS Cards) -->
            <div class="lg:col-span-6" data-aos="fade-left" data-aos-delay="100">
                <div class="relative rounded-3xl p-4 sm:p-6 bg-white/25 dark:bg-zinc-900/40 backdrop-blur-md border border-white/50 dark:border-zinc-700/50 shadow-2xl">
                    <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl border border-slate-100 dark:border-zinc-800 space-y-5">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Platform Architecture</p>
                                <p class="text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight">99.98% Uptime</p>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-600 dark:bg-blue-950/60 dark:text-blue-400">Production Ready</span>
                        </div>
                        <div class="grid grid-cols-7 gap-2 items-end h-28 pt-2">
                            <div class="bg-blue-50 dark:bg-zinc-800 rounded-lg h-12"></div>
                            <div class="bg-blue-100 dark:bg-zinc-800 rounded-lg h-16"></div>
                            <div class="bg-blue-200 dark:bg-blue-950 rounded-lg h-20"></div>
                            <div class="bg-gradient-to-t from-blue-600 to-sky-400 rounded-lg h-28 shadow-md"></div>
                            <div class="bg-blue-200 dark:bg-blue-950 rounded-lg h-22"></div>
                            <div class="bg-blue-100 dark:bg-zinc-800 rounded-lg h-18"></div>
                            <div class="bg-blue-50 dark:bg-zinc-800 rounded-lg h-24"></div>
                        </div>
                        <div class="flex items-center justify-between pt-2 border-t border-slate-100 dark:border-zinc-800 text-xs text-slate-500 dark:text-slate-400">
                            <span>Clean Code &bull; Zero Bloat</span>
                            <span class="font-semibold text-blue-600 dark:text-blue-400">Instant Setup</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Featured Projects Section (Parchment) -->
<section data-aos="fade-up" class="py-12 bg-[#f8fafc] border-b border-slate-200/80">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-2xl mx-auto mb-16">
            <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Marketplace Selections</span>
            <h2 class="font-display font-semibold text-3xl md:text-[40px] text-[#0a0a0a] tracking-apple-tight mt-2 leading-[1.10]">Featured Projects</h2>
        </div>
        
        <!-- Grid list of featured products -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
            <?php if (count($featured_projects) > 0): ?>
                <?php foreach ($featured_projects as $product): 
                    $is_free = (($product['pricing_type'] ?? '') === 'free') || ((float)($product['original_price'] ?? 0) <= 0 && (float)($product['price'] ?? 0) <= 0);
                    $is_discounted = false;
                    if (!$is_free && $product['discounted_price'] > 0 && $product['original_price'] > 0 && !empty($product['discount_end_time'])) {
                        $end_time = strtotime($product['discount_end_time']);
                        if ($end_time > time()) {
                            $is_discounted = true;
                        }
                    }
                ?>
                    <!-- store-utility-card -->
                    <div class="bg-white dark:bg-[#272729] border border-slate-200/80 dark:border-[#333333] rounded-[18px] overflow-hidden flex flex-col h-full group p-6 hover:shadow-md hover:border-slate-350 dark:hover:border-[#444] transition-all duration-300 shadow-sm">
                        <div class="relative aspect-square bg-[#f8fafc] dark:bg-[#2a2a2c] rounded-[12px] overflow-hidden shrink-0 flex items-center justify-center p-4 cursor-pointer" onclick="window.location.href='projects/<?php echo slugify($product['title']); ?>'">
                            <img src="<?php echo h($product['image']); ?>" alt="<?php echo h($product['title']); ?>" class="max-h-full max-w-full object-contain group-hover:scale-102 transition-transform duration-500 shadow-apple-product rounded-[12px]">
                            <div class="absolute top-2 left-2 z-10">
                                <span class="bg-[#0066ff] text-white text-[9px] font-bold px-2 py-0.5 rounded-full">Featured</span>
                            </div>
                            <button class="absolute top-2 right-2 w-7 h-7 rounded-full bg-white dark:bg-[#272729] border border-slate-200/80 dark:border-[#333333] hover:text-[#0066ff] transition-colors flex items-center justify-center text-slate-500 shadow-sm product-wishlist-btn z-10" data-id="<?php echo $product['id']; ?>" onclick="toggleWishlist('<?php echo $product['id']; ?>'); event.stopPropagation();">
                                <span class="iconify text-sm" data-icon="ph:heart-bold"></span>
                            </button>
                            <?php if ($is_discounted): ?>
                                <div class="absolute bottom-2 left-2 right-2 bg-indigo-600/90 backdrop-blur-xs text-white py-1.5 px-2.5 text-[9px] font-bold rounded-lg flex items-center justify-between tracking-wide shadow-sm z-10">
                                    <span class="flex items-center gap-0.5"><span class="iconify text-[10px] text-yellow-300 animate-bounce" data-icon="solar:fire-bold"></span>Promo Offer</span>
                                    <span class="font-mono countdown-timer text-yellow-250 font-bold" data-endtime="<?php echo date('Y-m-d\TH:i:s', strtotime($product['discount_end_time'])); ?>">Loading...</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="flex flex-col flex-grow pt-4">
                            <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1"><?php echo h($product['category']); ?></span>
                            <h4 class="font-display font-semibold text-[17px] text-[#0a0a0a] dark:text-white leading-snug hover:text-[#0066ff] dark:hover:text-[#2997ff] cursor-pointer flex-grow" onclick="window.location.href='projects/<?php echo slugify($product['title']); ?>'"><?php echo h($product['title']); ?></h4>
                            <div class="flex justify-between items-center mt-5 pt-3 border-t border-slate-200/80 dark:border-[#333333]/30 shrink-0">
                                <?php if ($is_free): ?>
                                    <span class="text-[15px] font-bold text-emerald-600 dark:text-emerald-400">Free Download</span>
                                    <a href="<?php echo $base_url; ?>download?id=<?php echo $product['id']; ?>" download class="h-8 px-3 rounded-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-all flex items-center gap-1.5 active-scale shadow-sm" title="Free Download" onclick="event.stopPropagation();">
                                        <svg class="w-3.5 h-3.5 shrink-0 inline-block fill-current" viewBox="0 0 24 24"><path fill-rule="evenodd" d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12ZM12 6.25C12.4142 6.25 12.75 6.58579 12.75 7V12.1893L14.4697 10.4697C14.7626 10.1768 15.2374 10.1768 15.5303 10.4697C15.8232 10.7626 15.8232 11.2374 15.5303 11.5303L12.5303 14.5303C12.3897 14.671 12.1989 14.75 12 14.75C11.8011 14.75 11.6103 14.671 11.4697 14.5303L8.46967 11.5303C8.17678 11.2374 8.17678 10.7626 8.46967 10.4697C8.76256 10.1768 9.23744 10.1768 9.53033 10.4697L11.25 12.1893V7C11.25 6.58579 11.5858 6.25 12 6.25ZM8 16.25C7.58579 16.25 7.25 16.5858 7.25 17C7.25 17.4142 7.58579 17.75 8 17.75H16C16.4142 17.75 16.75 17.4142 16.75 17C16.75 16.5858 16.4142 16.25 16 16.25H8Z" clip-rule="evenodd"/></svg>
                                        <span>Download</span>
                                    </a>
                                <?php elseif ($is_discounted): ?>
                                    <div class="flex flex-col">
                                        <span class="text-[16px] font-bold text-emerald-600 dark:text-emerald-400">Rs. <?php echo number_format($product['discounted_price']); ?></span>
                                        <span class="text-[10px] text-slate-400 line-through">Rs. <?php echo number_format($product['original_price']); ?></span>
                                    </div>
                                    <button class="w-8 h-8 rounded-full bg-[#0066ff]/10 hover:bg-[#0066ff] dark:bg-[#2997ff]/10 dark:hover:bg-[#2997ff] text-[#0066ff] dark:text-[#2997ff] hover:text-white dark:hover:text-[#0a0a0a] transition-all flex items-center justify-center active-scale shadow-sm" title="Add to Cart" onclick="addToCart('<?php echo $product['id']; ?>'); event.stopPropagation();">
                                        <span class="iconify text-base" data-icon="solar:bag-bold"></span>
                                    </button>
                                <?php else: ?>
                                    <span class="text-[17px] font-normal text-[#0a0a0a] dark:text-white">Rs. <?php echo number_format($product['price']); ?></span>
                                    <button class="w-8 h-8 rounded-full bg-[#0066ff]/10 hover:bg-[#0066ff] dark:bg-[#2997ff]/10 dark:hover:bg-[#2997ff] text-[#0066ff] dark:text-[#2997ff] hover:text-white dark:hover:text-[#0a0a0a] transition-all flex items-center justify-center active-scale shadow-sm" title="Add to Cart" onclick="addToCart('<?php echo $product['id']; ?>'); event.stopPropagation();">
                                        <span class="iconify text-base" data-icon="solar:bag-bold"></span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-span-full text-center py-12 text-slate-400">No featured services found.</div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Technologies Showcase Section -->
<section data-aos="fade-up" class="py-12 bg-white border-b border-slate-200/80 overflow-hidden">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <p class="text-center text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] mb-8 font-display">Our Core Technology Stack</p>
        <div class="marquee-container">
            <!-- First list of items -->
            <div class="marquee-content text-[#0a0a0a]">
                <?php foreach ($technologies_list as $tech): ?>
                    <div class="marquee-item">
                        <iconify-icon icon="<?php echo h($tech['icon']); ?>" class="text-3xl"></iconify-icon>
                        <strong class="font-semibold text-sm"><?php echo h($tech['name']); ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
            <!-- Duplicate list of items for seamless looping -->
            <div class="marquee-content text-[#0a0a0a]" aria-hidden="true">
                <?php foreach ($technologies_list as $tech): ?>
                    <div class="marquee-item">
                        <iconify-icon icon="<?php echo h($tech['icon']); ?>" class="text-3xl"></iconify-icon>
                        <strong class="font-semibold text-sm"><?php echo h($tech['name']); ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<!-- About Preview Section (Dark - Tile 1) -->
<section data-aos="fade-up" class="py-12 bg-[#f8fafc] text-[#0a0a0a] border-b border-slate-200/70">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-16 items-center">
            <!-- Left Side: Visual Story representation -->
            <div id="about-video-trigger" class="relative rounded-2xl overflow-hidden shadow-apple-product aspect-video border border-zinc-700 bg-zinc-850 cursor-pointer group">
                <div class="absolute inset-0 bg-gradient-to-tr from-black/40 via-transparent to-transparent z-10"></div>
                <div class="absolute inset-0 flex items-center justify-center z-20">
                    <span class="w-16 h-16 rounded-full bg-white/90 text-[#0066ff] flex items-center justify-center text-2xl shadow-lg group-hover:scale-110 transition-transform duration-300 active-scale"><span class="iconify" data-icon="solar:play-bold"></span></span>
                </div>
                <img src="https://images.unsplash.com/photo-1542831371-29b0f74f9713?auto=format&fit=crop&w=800&q=80" alt="Code base" class="w-full h-full object-cover group-hover:scale-103 transition-transform duration-500">
            </div>
            
            <!-- Right Side: Bio text -->
            <div class="space-y-6">
                <span class="text-xs font-semibold uppercase tracking-widest text-[#2997ff]">About Dameosai</span>
                <h2 class="font-display font-semibold text-3xl sm:text-4xl tracking-apple-tight text-white leading-[1.10]">
                    Formulated with Intent, Tested by Production.
                </h2>
                <p class="text-[#cccccc] leading-[1.47] font-normal text-[17px] tracking-apple-tight">
                    Founded by software architects <strong>Talha Abdullah Bangyal</strong>, <strong>Muhammad Uzair Ajmal</strong> and <strong>Akash Rasheed</strong>, Dameosai represents a standard of engineering that rejects sloppy code frameworks. Every SaaS template, API script, and custom deployment is crafted with premium design elements, strict security layers, and test suites.
                </p>
                <div class="pt-4">
                    <a href="about" class="bg-[#0066ff] hover:bg-[#0071e3] text-white px-6 py-2.5 rounded-full font-semibold transition-colors text-xs active-scale">
                        Learn Our Story &rarr;
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Best Sellers Section (Light) -->
<section data-aos="fade-up" class="py-12 bg-white border-b border-slate-200/80">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-2xl mx-auto mb-16">
            <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Popular choices</span>
            <h2 class="font-display font-semibold text-3xl md:text-[40px] text-[#0a0a0a] tracking-apple-tight mt-2 leading-[1.10]">Best Sellers</h2>
        </div>
        
        <!-- Grid list of best sellers -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
            <?php if (count($best_sellers) > 0): ?>
                <?php foreach ($best_sellers as $product): 
                    $is_free = (($product['pricing_type'] ?? '') === 'free') || ((float)($product['original_price'] ?? 0) <= 0 && (float)($product['price'] ?? 0) <= 0);
                    $is_discounted = false;
                    if (!$is_free && $product['discounted_price'] > 0 && $product['original_price'] > 0 && !empty($product['discount_end_time'])) {
                        $end_time = strtotime($product['discount_end_time']);
                        if ($end_time > time()) {
                            $is_discounted = true;
                        }
                    }
                ?>
                    <!-- store-utility-card -->
                    <div class="bg-white border border-slate-200/80 rounded-lg overflow-hidden flex flex-col h-full group p-6 transition-transform hover:shadow-md">
                        <div class="relative aspect-square bg-[#f8fafc] rounded-sm overflow-hidden shrink-0 flex items-center justify-center p-4">
                            <img src="<?php echo h($product['image']); ?>" alt="<?php echo h($product['title']); ?>" class="max-h-full max-w-full object-contain shadow-apple-product rounded-sm group-hover:scale-102 transition-transform duration-500">
                            <div class="absolute top-2 left-2 z-10">
                                <span class="bg-[#0066ff] text-white text-[9px] font-bold px-2 py-0.5 rounded-full">Best Seller</span>
                            </div>
                            <button class="absolute top-2 right-2 w-7 h-7 rounded-full bg-white border border-slate-200/80 hover:text-[#0066ff] transition-colors flex items-center justify-center text-slate-500 shadow-sm product-wishlist-btn z-10" data-id="<?php echo $product['id']; ?>" onclick="toggleWishlist('<?php echo $product['id']; ?>'); event.stopPropagation();">
                                <span class="iconify text-sm" data-icon="ph:heart-bold"></span>
                            </button>
                            <?php if ($is_discounted): ?>
                                <div class="absolute bottom-2 left-2 right-2 bg-indigo-600/90 backdrop-blur-xs text-white py-1.5 px-2.5 text-[9px] font-bold rounded-lg flex items-center justify-between tracking-wide shadow-sm z-10">
                                    <span class="flex items-center gap-0.5"><span class="iconify text-[10px] text-yellow-300 animate-bounce" data-icon="solar:fire-bold"></span>Promo Offer</span>
                                    <span class="font-mono countdown-timer text-yellow-250 font-bold" data-endtime="<?php echo date('Y-m-d\TH:i:s', strtotime($product['discount_end_time'])); ?>">Loading...</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="flex flex-col flex-grow pt-4">
                            <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1"><?php echo h($product['category']); ?></span>
                            <h4 class="font-display font-semibold text-[17px] text-[#0a0a0a] leading-snug hover:text-[#0066ff] cursor-pointer flex-grow" onclick="window.location.href='projects/<?php echo slugify($product['title']); ?>'"><?php echo h($product['title']); ?></h4>
                            <div class="flex justify-between items-center mt-5 pt-3 border-t border-slate-100 shrink-0">
                                <?php if ($is_free): ?>
                                    <span class="text-[15px] font-bold text-emerald-600">Free Download</span>
                                    <a href="<?php echo $base_url; ?>download?id=<?php echo $product['id']; ?>" download="<?php echo slugify($product['title']); ?>.zip" class="h-8 px-3 rounded-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-all flex items-center gap-1.5 active-scale shadow-sm" title="Free Download" onclick="return handleFreeDownloadClick(event, '<?php echo $product['id']; ?>', '<?php echo $base_url; ?>download?id=<?php echo $product['id']; ?>');">
                                        <svg class="w-3.5 h-3.5 shrink-0 inline-block fill-current" viewBox="0 0 24 24"><path fill-rule="evenodd" d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12ZM12 6.25C12.4142 6.25 12.75 6.58579 12.75 7V12.1893L14.4697 10.4697C14.7626 10.1768 15.2374 10.1768 15.5303 10.4697C15.8232 10.7626 15.8232 11.2374 15.5303 11.5303L12.5303 14.5303C12.3897 14.671 12.1989 14.75 12 14.75C11.8011 14.75 11.6103 14.671 11.4697 14.5303L8.46967 11.5303C8.17678 11.2374 8.17678 10.7626 8.46967 10.4697C8.76256 10.1768 9.23744 10.1768 9.53033 10.4697L11.25 12.1893V7C11.25 6.58579 11.5858 6.25 12 6.25ZM8 16.25C7.58579 16.25 7.25 16.5858 7.25 17C7.25 17.4142 7.58579 17.75 8 17.75H16C16.4142 17.75 16.75 17.4142 16.75 17C16.75 16.5858 16.4142 16.25 16 16.25H8Z" clip-rule="evenodd"/></svg>
                                        <span>Download</span>
                                    </a>
                                <?php elseif ($is_discounted): ?>
                                    <div class="flex flex-col">
                                        <span class="text-[16px] font-bold text-emerald-600">Rs. <?php echo number_format($product['discounted_price']); ?></span>
                                        <span class="text-[10px] text-slate-400 line-through">Rs. <?php echo number_format($product['original_price']); ?></span>
                                    </div>
                                    <button class="w-8 h-8 rounded-full bg-[#0066ff]/10 hover:bg-[#0066ff] text-[#0066ff] hover:text-white transition-all flex items-center justify-center active-scale shadow-sm" title="Add to Cart" onclick="addToCart('<?php echo $product['id']; ?>'); event.stopPropagation();">
                                        <span class="iconify text-base" data-icon="solar:bag-bold"></span>
                                    </button>
                                <?php else: ?>
                                    <span class="text-[17px] font-normal text-[#0a0a0a]">Rs. <?php echo number_format($product['price']); ?></span>
                                    <button class="w-8 h-8 rounded-full bg-[#0066ff]/10 hover:bg-[#0066ff] text-[#0066ff] hover:text-white transition-all flex items-center justify-center active-scale shadow-sm" title="Add to Cart" onclick="addToCart('<?php echo $product['id']; ?>'); event.stopPropagation();">
                                        <span class="iconify text-base" data-icon="solar:bag-bold"></span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-span-full text-center py-12 text-slate-400">No popular services found.</div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Why Choose Us Section (Dark - Tile 2) -->
<section data-aos="fade-up" class="py-24 bg-white text-[#0a0a0a] border-b border-slate-200/70">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center font-text">
        <div class="max-w-2xl mx-auto mb-16">
            <span class="text-xs font-semibold uppercase tracking-widest text-[#2997ff]">Dameosai Standards</span>
            <h2 class="font-display font-semibold text-3xl md:text-[40px] text-white tracking-apple-tight mt-2 leading-[1.10]">Why Tech Startups Trust Us</h2>
        </div>
        
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8">
            <?php foreach ($features_list as $feat): ?>
                <div class="p-6 border border-zinc-800 bg-[#272729] rounded-lg">
                    <div class="w-10 h-10 bg-[#0066ff]/20 text-[#2997ff] rounded-full flex items-center justify-center text-lg mx-auto mb-4">
                        <span class="iconify" data-icon="<?php echo h($feat['icon']); ?>"></span>
                    </div>
                    <h3 class="font-display font-semibold text-[17px] text-white mb-2"><?php echo h($feat['title']); ?></h3>
                    <p class="text-[#cccccc] text-[14px] leading-[1.47] font-normal tracking-apple-tight">
                        <?php echo h($feat['description']); ?>
                    </p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Testimonials Section (Parchment) -->
<section data-aos="fade-up" class="py-24 bg-[#f8fafc] dark:bg-[#1d1d1f] border-b border-slate-200/80 dark:border-[#333333] overflow-hidden">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
        <div class="max-w-2xl mx-auto mb-16">
            <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Client reviews</span>
            <h2 class="font-display font-semibold text-3xl md:text-[40px] text-[#0a0a0a] dark:text-white tracking-apple-tight mt-2 leading-[1.10]">What Partners Say</h2>
        </div>
        
        <!-- Infinite reviews scroll marquee -->
        <div class="marquee-container overflow-hidden whitespace-nowrap">
            <div class="marquee-content flex gap-8 items-center text-left">
                <?php foreach ($testimonials_list as $test): ?>
                    <div class="bg-white dark:bg-[#272729] border border-slate-200/80 dark:border-[#333333] p-8 rounded-[18px] relative active-scale transition-transform shrink-0 w-[350px] sm:w-[400px] whitespace-normal">
                        <div class="flex items-center gap-3.5 mb-4">
                            <div>
                                <h4 class="text-sm font-semibold text-[#0a0a0a] dark:text-white"><?php echo h($test['name']); ?></h4>
                                <span class="text-[9px] text-[#7a7a7a] dark:text-slate-455 uppercase tracking-widest font-semibold"><?php echo h($test['designation']); ?></span>
                            </div>
                        </div>
                        <p class="text-[14px] text-slate-650 dark:text-slate-300 leading-[1.47] font-normal mb-4">
                            "<?php echo h($test['comment']); ?>"
                        </p>
                        <div class="text-[#0066ff] dark:text-[#2997ff] text-xs flex gap-0.5">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <?php if ($i <= intval($test['rating'])): ?>
                                    <span class="iconify" data-icon="solar:star-bold"></span>
                                <?php else: ?>
                                    <span class="iconify text-zinc-300 dark:text-zinc-650" data-icon="solar:star-bold"></span>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Duplicate list of reviews for seamless looping -->
            <div class="marquee-content flex gap-8 items-center text-left" aria-hidden="true">
                <?php foreach ($testimonials_list as $test): ?>
                    <div class="bg-white dark:bg-[#272729] border border-slate-200/80 dark:border-[#333333] p-8 rounded-[18px] relative active-scale transition-transform shrink-0 w-[350px] sm:w-[400px] whitespace-normal">
                        <div class="flex items-center gap-3.5 mb-4">
                            <div>
                                <h4 class="text-sm font-semibold text-[#0a0a0a] dark:text-white"><?php echo h($test['name']); ?></h4>
                                <span class="text-[9px] text-[#7a7a7a] dark:text-slate-455 uppercase tracking-widest font-semibold"><?php echo h($test['designation']); ?></span>
                            </div>
                        </div>
                        <p class="text-[14px] text-slate-650 dark:text-slate-300 leading-[1.47] font-normal mb-4">
                            "<?php echo h($test['comment']); ?>"
                        </p>
                        <div class="text-[#0066ff] dark:text-[#2997ff] text-xs flex gap-0.5">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <?php if ($i <= intval($test['rating'])): ?>
                                    <span class="iconify" data-icon="solar:star-bold"></span>
                                <?php else: ?>
                                    <span class="iconify text-zinc-300 dark:text-zinc-650" data-icon="solar:star-bold"></span>
                                <?php endif; ?>
                            <?php endfor; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<!-- Call To Action Section (Dark - Tile 3) -->
<section data-aos="fade-up" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-20 font-text">
    <div class="bg-[#252527] text-white rounded-lg p-12 md:p-20 text-center space-y-6 relative overflow-hidden border border-zinc-800 shadow-apple-product">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#2997ff]">Start Your Project</span>
        <h2 class="font-display font-semibold text-3xl md:text-5xl tracking-apple-tight text-white leading-[1.10]">Ready to Deploy Clean Code?</h2>
        <p class="max-w-xl mx-auto text-[#cccccc] text-[17px] font-normal leading-[1.47] tracking-apple-tight">
            Get instant access to developer marketplace scripts or connect with our architectural consulting division to scale your codebase today.
        </p>
        <div class="flex flex-wrap justify-center gap-3 pt-4">
            <a href="projects" class="bg-white hover:bg-[#fafafc] text-zinc-900 font-semibold px-6 py-2.5 rounded-full text-xs active-scale">Browse Marketplace</a>
            <a href="contact" class="bg-[#0066ff] hover:bg-[#0071e3] text-white font-semibold px-6 py-2.5 rounded-full text-xs active-scale">Contact Us</a>
        </div>
    </div>
</section>

<!-- Newsletter Signup (Parchment Tile) -->
<section data-aos="fade-up" class="py-16 bg-[#f8fafc] text-center border-t border-slate-200/80">
    <div class="max-w-md mx-auto px-4 space-y-4 font-text">
        <h4 class="font-display font-semibold text-lg text-[#0a0a0a]">Subscribe to Code Drops</h4>
        <p class="text-[#7a7a7a] text-[14px] font-normal leading-[1.47]">
            Get notified of new database migrations, API bots, and exclusive coupon codes directly in your inbox.
        </p>
        <form id="newsletter-form" action="subscribe" method="POST" class="flex gap-2 pt-2">
            <input type="email" name="email" class="flex-grow px-4 py-2.5 rounded-full bg-white border border-slate-200/80 text-sm outline-none text-[#0a0a0a] focus:border-[#0066cc] placeholder:text-[#7a7a7a]" placeholder="Enter your email" required>
            <button type="submit" class="bg-[#0066ff] hover:bg-[#0071e3] text-white text-xs font-semibold px-5 py-2.5 rounded-full transition-all active-scale">Subscribe</button>
        </form>
    </div>
</section>

<!-- Project detail modal placeholder for QuickView -->
<div id="quickview-modal" class="drawer fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-3xl bg-white shadow-2xl z-50 rounded-lg border border-slate-200/80 hidden flex flex-col max-h-[90vh]"></div>

<!-- Video Modal Popup -->
<div id="video-modal" class="fixed inset-0 bg-black/80 backdrop-blur-md z-50 flex items-center justify-center hidden p-4 sm:p-6 animate-fade-in">
    <div class="relative w-full max-w-4xl bg-black rounded-2xl overflow-hidden shadow-2xl border border-zinc-800">
        <!-- Close Button -->
        <button id="close-video-modal" type="button" class="absolute top-4 right-4 z-10 w-8 h-8 rounded-full bg-black/60 hover:bg-black text-white flex items-center justify-center transition-all cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        <!-- Aspect Ratio Container for Video Iframe -->
        <div class="aspect-video w-full">
            <iframe id="video-iframe" class="w-full h-full border-0" src="" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const trigger = document.getElementById('about-video-trigger');
    const modal = document.getElementById('video-modal');
    const closeBtn = document.getElementById('close-video-modal');
    const iframe = document.getElementById('video-iframe');
    
    // Developer coding/tech intro video
    const videoUrl = "https://www.youtube.com/embed/ScMzIvxBSi4?autoplay=1";
    
    if (trigger && modal && closeBtn && iframe) {
        trigger.addEventListener('click', () => {
            iframe.src = videoUrl;
            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        });
        
        const closeModal = () => {
            iframe.src = "";
            modal.classList.add('hidden');
            document.body.style.overflow = '';
        };
        
        closeBtn.addEventListener('click', closeModal);
        
        modal.addEventListener('click', (e) => {
            if (e.target === modal) {
                closeModal();
            }
        });
        
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                closeModal();
            }
        });
    }
});
</script>

<?php include 'assets/php/footer.php'; ?>
