<?php
/**
 * Dameosai - Modern Software House Home Page
 */
$page_title = "Home - Software House & Code Shop";
include 'assets/php/header.php';

// Fetch featured and best-seller services/projects directly from database
$featured_projects = [];

$technologies_list = [];
$testimonials_list = [];
$features_list = [];

try {
    $featured_projects = $pdo->query("SELECT * FROM services WHERE featured = 1 OR best_seller = 1 ORDER BY best_seller DESC, featured DESC, id DESC LIMIT 4")->fetchAll();

    $technologies_list = $pdo->query("SELECT * FROM technologies WHERE status = 1 ORDER BY sort_order ASC")->fetchAll();
    $testimonials_list = $pdo->query("SELECT * FROM testimonials WHERE status = 1 ORDER BY created_at DESC LIMIT 6")->fetchAll();
    $features_list = $pdo->query("SELECT * FROM features ORDER BY sort_order ASC, id ASC")->fetchAll();
} catch (PDOException $e) {
    // Fail silently with empty arrays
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


?>

<!-- Hero Banner Section (Sky-Blue SaaS Reference + AOS) -->
<main id="main-content">
<section data-aos="fade-up" class="relative sky-hero-bg pt-24 pb-16 sm:pb-20 lg:pt-28 lg:pb-24">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-center">
            <!-- Left Column -->
            <div data-aos="fade-right" class="lg:col-span-6 text-left space-y-6">
                <span class="home-eyebrow">
                    <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                    <?php echo h($global_settings['hero_badge'] ?? 'IT Solutions & Software Development'); ?>
                </span>
                <h1 class="home-hero-title font-display font-extrabold text-[#0a0a0a]">
                    <?php echo h($global_settings['hero_title'] ?? 'Software built for what comes next'); ?>
                    <span class="home-blue-highlight">Build with confidence.</span>
                </h1>
                <p class="text-base sm:text-lg font-normal leading-relaxed text-slate-600 max-w-xl">
                    <?php echo h($global_settings['hero_description'] ?? 'We design and build secure software, useful digital products, and dependable systems that help ambitious teams move forward.'); ?>
                </p>
                <div class="flex flex-wrap items-center gap-3 pt-2">
                    <a href="<?php echo h($global_settings['hero_btn_url'] ?? 'projects'); ?>" class="sky-pill-btn">
                        <?php echo h($global_settings['hero_btn_text'] ?? 'Browse Code Shop'); ?>
                    </a>
                    <a href="services" class="mm-pill-outline">
                        Explore our services <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>
            </div>

            <!-- Right Column (Floating SaaS Cards) -->
            <div data-aos="fade-left" data-aos-delay="100" class="lg:col-span-6">
                <div class="home-visual">
                    <div class="home-ui-card relative z-10 w-[min(100%,30rem)] p-5 sm:p-7 space-y-5 -rotate-2">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Dameosai workspace</p>
                                <p class="text-2xl font-extrabold text-slate-900 tracking-tight">From idea to launch</p>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-600">Project overview</span>
                        </div>
                        <div class="rounded-2xl bg-[#f8fafc] border border-slate-100 p-4 space-y-3">
                            <div class="flex items-center gap-3"><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-blue-100 text-blue-700"><span class="iconify" data-icon="solar:widget-5-bold" aria-hidden="true"></span></span><span class="flex-1"><span class="block text-sm font-semibold text-slate-800">Product design</span><span class="block text-xs text-slate-500">Research, strategy, and clear UX</span></span><span class="text-xs font-semibold text-blue-700">Done</span></div>
                            <div class="flex items-center gap-3"><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-blue-100 text-blue-700"><span class="iconify" data-icon="solar:code-square-bold" aria-hidden="true"></span></span><span class="flex-1"><span class="block text-sm font-semibold text-slate-800">Software development</span><span class="block text-xs text-slate-500">Reliable, maintainable systems</span></span><span class="h-2 w-2 rounded-full bg-blue-600"></span></div>
                            <div class="flex items-center gap-3"><span class="flex h-9 w-9 items-center justify-center rounded-xl bg-blue-100 text-blue-700"><span class="iconify" data-icon="solar:shield-check-bold" aria-hidden="true"></span></span><span class="flex-1"><span class="block text-sm font-semibold text-slate-800">Security review</span><span class="block text-xs text-slate-500">Thoughtful safeguards from day one</span></span><span class="h-2 w-2 rounded-full bg-blue-600"></span></div>
                        </div>
                        <div class="flex items-center justify-between pt-2 border-t border-slate-100 text-xs text-slate-500">
                            <span>Design <span aria-hidden="true">&bull;</span> Engineering <span aria-hidden="true">&bull;</span> Security</span>
                            <span class="font-semibold text-blue-600">Built to last</span>
                        </div>
                    </div>
                    <div class="home-ui-card absolute bottom-4 left-0 z-20 hidden w-48 p-4 sm:block rotate-3"><span class="mb-2 flex h-9 w-9 items-center justify-center rounded-xl bg-blue-600 text-white"><span class="iconify" data-icon="solar:layers-bold" aria-hidden="true"></span></span><span class="block text-xs text-slate-500">A clear path forward</span><strong class="text-sm text-slate-900">One team. Every layer.</strong></div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Featured Products -->
<section class="home-section bg-[#f8fafc] border-b border-slate-200/80">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center max-w-2xl mx-auto mb-16">
            <span class="home-eyebrow">Digital products</span>
            <h2 class="font-display font-semibold text-3xl md:text-[40px] text-[#0a0a0a] tracking-apple-tight mt-2 leading-[1.10]">Tools to move your work forward</h2>
        </div>
        
        <!-- Featured product carousel -->
        <div class="home-products-carousel" data-products-carousel>
            <div class="home-products-track" id="home-products-track" tabindex="0" aria-label="Featured digital products">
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
                    <article class="home-product-slide mm-bento-card bg-white border border-slate-200/80 rounded-[18px] overflow-hidden flex flex-col group p-4 sm:p-5 hover:shadow-md transition-all duration-300 shadow-sm">
                        <a href="projects/<?php echo h(slugify($product['title'])); ?>" class="relative aspect-[4/3] bg-[#f8fafc] rounded-[12px] overflow-hidden shrink-0 flex items-center justify-center p-4 sm:p-6" aria-label="View <?php echo h($product['title']); ?>">
                            <img loading="lazy" decoding="async" src="<?php echo h($product['image']); ?>" alt="" width="640" height="640" loading="lazy" decoding="async" class="h-full w-full object-contain group-hover:scale-[1.02] transition-transform duration-500 shadow-apple-product rounded-[12px]">
                            <div class="absolute top-2 left-2 z-10">
                                <span class="bg-[#0066ff] text-white text-[9px] font-bold px-2 py-0.5 rounded-full"><?php echo !empty($product['best_seller']) ? 'Popular' : 'Featured'; ?></span>
                            </div>
                            <?php if ($is_discounted): ?>
                                <div class="absolute bottom-2 left-2 right-2 bg-[#0066ff] backdrop-blur-xs text-white py-1.5 px-2.5 text-[9px] font-bold rounded-lg flex items-center justify-between tracking-wide shadow-sm z-10">
                                    <span class="flex items-center gap-0.5"><span class="iconify text-[10px] text-yellow-300 animate-bounce" data-icon="solar:fire-bold"></span>Promo Offer</span>
                                    <span class="font-mono countdown-timer text-yellow-250 font-bold" data-endtime="<?php echo date('Y-m-d\TH:i:s', strtotime($product['discount_end_time'])); ?>">Loading...</span>
                                </div>
                            <?php endif; ?>
                        </a>
                        <div class="flex flex-col flex-grow pt-4">
                            <span class="text-[10px] font-semibold uppercase tracking-widest text-[#0066ff] mb-1"><?php echo h($product['category']); ?></span>
                            <h3 class="font-display font-semibold text-[17px] text-[#0a0a0a] leading-snug flex-grow"><a class="hover:text-[#0066ff]" href="projects/<?php echo h(slugify($product['title'])); ?>"><?php echo h($product['title']); ?></a></h3>
                            <div class="flex justify-between items-center mt-5 pt-3 border-t border-slate-200/80 shrink-0">
                                <?php if ($is_free): ?>
                                    <span class="text-[15px] font-bold text-emerald-600">Free Download</span>
                                    <a href="<?php echo $base_url; ?>download?id=<?php echo $product['id']; ?>" download class="h-8 px-3 rounded-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-all flex items-center gap-1.5 active-scale shadow-sm" title="Free Download" onclick="event.stopPropagation();">
                                        <svg class="w-3.5 h-3.5 shrink-0 inline-block fill-current" viewBox="0 0 24 24"><path fill-rule="evenodd" d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12ZM12 6.25C12.4142 6.25 12.75 6.58579 12.75 7V12.1893L14.4697 10.4697C14.7626 10.1768 15.2374 10.1768 15.5303 10.4697C15.8232 10.7626 15.8232 11.2374 15.5303 11.5303L12.5303 14.5303C12.3897 14.671 12.1989 14.75 12 14.75C11.8011 14.75 11.6103 14.671 11.4697 14.5303L8.46967 11.5303C8.17678 11.2374 8.17678 10.7626 8.46967 10.4697C8.76256 10.1768 9.23744 10.1768 9.53033 10.4697L11.25 12.1893V7C11.25 6.58579 11.5858 6.25 12 6.25ZM8 16.25C7.58579 16.25 7.25 16.5858 7.25 17C7.25 17.4142 7.58579 17.75 8 17.75H16C16.4142 17.75 16.75 17.4142 16.75 17C16.75 16.5858 16.4142 16.25 16 16.25H8Z" clip-rule="evenodd"/></svg>
                                        <span>Download</span>
                                    </a>
                                <?php elseif ($is_discounted): ?>
                                    <div class="flex flex-col">
                                        <span class="text-[16px] font-bold text-emerald-600">Rs. <?php echo number_format($product['discounted_price']); ?></span>
                                        <span class="text-[10px] text-slate-400 line-through">Rs. <?php echo number_format($product['original_price']); ?></span>
                                    </div>
                                        <button type="button" aria-label="Add <?php echo h($product['title']); ?> to cart" class="w-8 h-8 rounded-full bg-[#0066ff]/10 hover:bg-[#0066ff] text-[#0066ff] hover:text-white transition-all flex items-center justify-center active-scale shadow-sm" onclick="addToCart('<?php echo h($product['id']); ?>');">
                                        <span class="iconify text-base" data-icon="solar:bag-bold"></span>
                                    </button>
                                <?php else: ?>
                                    <span class="text-[17px] font-normal text-[#0a0a0a]">Rs. <?php echo number_format($product['price']); ?></span>
                                        <button type="button" aria-label="Add <?php echo h($product['title']); ?> to cart" class="w-8 h-8 rounded-full bg-[#0066ff]/10 hover:bg-[#0066ff] text-[#0066ff] hover:text-white transition-all flex items-center justify-center active-scale shadow-sm" onclick="addToCart('<?php echo h($product['id']); ?>');">
                                        <span class="iconify text-base" data-icon="solar:bag-bold"></span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="w-full text-center py-12 text-slate-400">No featured services found.</div>
            <?php endif; ?>
            </div>
            <?php if (count($featured_projects) > 1): ?>
                <div class="home-products-dots" role="group" aria-label="Choose a featured product">
                    <?php foreach ($featured_projects as $index => $product): ?>
                        <button type="button" class="home-products-dot<?php echo $index === 0 ? ' is-active' : ''; ?>" data-slide-to="<?php echo $index; ?>" aria-label="Show product <?php echo $index + 1; ?>: <?php echo h($product['title']); ?>" aria-current="<?php echo $index === 0 ? 'true' : 'false'; ?>"></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Technology stack -->
<section class="home-section bg-white border-b border-slate-200/80" aria-label="Technology stack">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <p class="text-center text-xs font-semibold uppercase tracking-widest text-[#0066ff] mb-8 font-display">Our Core Technology Stack</p>
        <div class="flex flex-wrap items-center justify-center gap-3">
            <!-- First list of items -->
            <div class="flex flex-wrap items-center justify-center gap-3">
                <?php foreach ($technologies_list as $tech): ?>
                    <div class="marquee-item rounded-full border border-slate-200 bg-white px-4 py-2 text-slate-700">
                        <iconify-icon icon="<?php echo h($tech['icon']); ?>" class="text-3xl"></iconify-icon>
                        <strong class="font-semibold text-sm"><?php echo h($tech['name']); ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
            <!-- Duplicate list of items for seamless looping -->
            <div class="hidden">
                <?php foreach ($technologies_list as $tech): ?>
                    <div class="marquee-item rounded-full border border-slate-200 bg-white px-4 py-2 text-slate-700">
                        <iconify-icon icon="<?php echo h($tech['icon']); ?>" class="text-3xl"></iconify-icon>
                        <strong class="font-semibold text-sm"><?php echo h($tech['name']); ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<!-- About Dameosai -->
<section class="home-section py-12 bg-[#f8fafc] text-[#0a0a0a] border-b border-slate-200/70">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-16 items-center">
            <!-- Left Side: Visual Story representation -->
            <div class="home-code-visual relative rounded-2xl shadow-apple-product aspect-video border border-slate-200/80 bg-white" data-code-typing>
                <div class="home-code-art w-full h-full" aria-hidden="true"><div class="home-code-window"><span class="home-code-dots"><i></i><i></i><i></i></span><pre><code><span class="home-code-line"><b>const</b> <i>future</i> = {</span>
<span class="home-code-line">  idea: <em>"yours"</em>,</span>
<span class="home-code-line">  design: <em>"thoughtful"</em>,</span>
<span class="home-code-line">  engineering: <em>"reliable"</em></span>
<span class="home-code-line">};</span><span class="home-code-cursor" aria-hidden="true"></span></code></pre><div class="home-code-status"><span>Build status</span><strong>On track</strong></div></div></div>
            </div>
            
            <!-- Right Side: Bio text --><div data-aos="fade-left" class="space-y-6">
                <span class="text-xs font-semibold uppercase tracking-widest text-[#0066ff]">About Dameosai</span>
                <h2 class="font-display font-bold text-3xl sm:text-4xl tracking-tight text-[#0a0a0a] leading-[1.10]">
                    Formulated with Intent, Tested by Production.
                </h2>
                <p class="text-slate-600 leading-relaxed font-normal text-[17px]">
                    Founded by software architects <strong>Talha Abdullah Bangyal</strong>, <strong>Muhammad Uzair Ajmal</strong> and <strong>Akash Rasheed</strong>, Dameosai represents a standard of engineering that rejects sloppy code frameworks. Every SaaS template, API script, and custom deployment is crafted with premium design elements, strict security layers, and test suites.
                </p>
                <div class="pt-4">
                    <a href="about" class="bg-[#0066ff] hover:bg-[#0052cc] text-white px-6 py-2.5 rounded-full font-semibold transition-colors text-xs active-scale shadow-sm">
                        Learn Our Story &rarr;
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Our Approach -->
<section class="home-section bg-white border-b border-slate-200/80">
    <div class="home-container">
        <div class="mx-auto mb-12 max-w-2xl text-center">
            <span class="home-eyebrow">A thoughtful process</span>
            <h2 class="mt-4 text-3xl font-bold tracking-tight text-[#0a0a0a] sm:text-4xl">Good work starts with a clear plan</h2>
            <p class="mt-4 text-slate-600">One connected team helps you move from a first idea to a reliable launch.</p>
        </div>
        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <article class="home-process-card"><span class="mb-4 flex h-11 w-11 items-center justify-center rounded-full bg-blue-50 text-blue-700"><span class="iconify text-xl" data-icon="solar:chat-round-line-bold" aria-hidden="true"></span></span><h3 class="font-semibold text-[#0a0a0a]">1. Understand</h3><p class="mt-2 text-sm leading-relaxed text-slate-600">We learn about your users, goals, and the problem worth solving.</p></article>
            <article class="home-process-card"><span class="mb-4 flex h-11 w-11 items-center justify-center rounded-full bg-blue-50 text-blue-700"><span class="iconify text-xl" data-icon="solar:pen-new-square-bold" aria-hidden="true"></span></span><h3 class="font-semibold text-[#0a0a0a]">2. Design</h3><p class="mt-2 text-sm leading-relaxed text-slate-600">We shape a focused product experience and a practical technical plan.</p></article>
            <article class="home-process-card"><span class="mb-4 flex h-11 w-11 items-center justify-center rounded-full bg-blue-50 text-blue-700"><span class="iconify text-xl" data-icon="solar:code-square-bold" aria-hidden="true"></span></span><h3 class="font-semibold text-[#0a0a0a]">3. Build</h3><p class="mt-2 text-sm leading-relaxed text-slate-600">We deliver secure, maintainable software with steady communication.</p></article>
            <article class="home-process-card"><span class="mb-4 flex h-11 w-11 items-center justify-center rounded-full bg-blue-50 text-blue-700"><span class="iconify text-xl" data-icon="solar:rocket-2-bold" aria-hidden="true"></span></span><h3 class="font-semibold text-[#0a0a0a]">4. Improve</h3><p class="mt-2 text-sm leading-relaxed text-slate-600">We help you launch, learn from real use, and keep making progress.</p></article>
        </div>
    </div>
</section>

<!-- Why Choose Us -->
<section class="home-section bg-[#f8fafc] text-[#0a0a0a] border-b border-slate-200/70">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center font-text">
        <div class="max-w-2xl mx-auto mb-16">
            <span class="text-xs font-semibold uppercase tracking-widest text-[#0066ff]">Dameosai Standards</span>
            <h2 class="font-display font-bold text-3xl md:text-[40px] text-[#0a0a0a] tracking-tight mt-2 leading-[1.10]">Why Tech Startups Trust Us</h2>
        </div>
        
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8">
            <?php foreach ($features_list as $feat): ?>
                <article class="mm-bento-card p-6 text-center">
                    <div class="w-11 h-11 bg-[#0066ff]/10 text-[#0066ff] rounded-2xl flex items-center justify-center text-xl mx-auto mb-4">
                        <span class="iconify" data-icon="<?php echo h($feat['icon']); ?>"></span>
                    </div>
                    <h3 class="font-display font-semibold text-[17px] text-[#0a0a0a] mb-2"><?php echo h($feat['title']); ?></h3>
                    <p class="text-slate-600 text-[14px] leading-relaxed font-normal">
                        <?php echo h($feat['description']); ?>
                    </p>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Testimonials Section -->
<section class="home-section bg-white border-b border-slate-200/80">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
        <div class="max-w-2xl mx-auto mb-16">
            <span class="text-xs font-semibold uppercase tracking-widest text-[#0066ff] font-display">Client reviews</span>
            <h2 class="font-display font-semibold text-3xl md:text-[40px] text-[#0a0a0a] tracking-apple-tight mt-2 leading-[1.10]">What Partners Say</h2>
        </div>
        
        <div class="grid grid-cols-1 gap-5 text-left md:grid-cols-2 lg:grid-cols-3">
            <?php foreach (array_slice($testimonials_list, 0, 6) as $test): ?>
                <article class="mm-bento-card bg-white p-6">
                    <div class="mb-4 flex gap-1 text-[#0066ff]" aria-label="Client rating">
                        <?php for ($i = 1; $i <= min(5, max(0, intval($test['rating']))); $i++): ?><span class="iconify" aria-hidden="true" data-icon="solar:star-bold"></span><?php endfor; ?>
                    </div>
                    <blockquote class="text-sm leading-relaxed text-slate-700">“<?php echo h($test['comment']); ?>”</blockquote>
                    <div class="mt-5 border-t border-slate-100 pt-4"><h3 class="text-sm font-semibold text-[#0a0a0a]"><?php echo h($test['name']); ?></h3><p class="mt-1 text-xs text-slate-500"><?php echo h($test['designation']); ?></p></div>
                </article>
            <?php endforeach; ?>
            <?php if (!$testimonials_list): ?><p class="col-span-full text-center text-sm text-slate-500">Client feedback will appear here as it is published.</p><?php endif; ?>
        </div>

    </div>
</section>

<!-- Integrations and tools -->
<section class="home-section">
    <div class="home-container rounded-[2rem] bg-[#0066ff] px-6 py-12 text-white sm:px-10 lg:px-16">
        <div class="flex flex-wrap items-end justify-between gap-5"><div><span class="home-eyebrow border-white/30 bg-white/10 text-white">Flexible by design</span><h2 class="mt-4 max-w-2xl text-3xl font-bold tracking-tight sm:text-4xl">Built to work with your tools</h2><p class="mt-3 max-w-xl text-blue-50">From your existing systems to the next tools you adopt, we create software that fits into the way your team works.</p></div><a href="services" class="rounded-full bg-white px-5 py-3 text-sm font-semibold text-[#0052cc]">Explore our capabilities <span aria-hidden="true">&rarr;</span></a></div>
        <div class="mt-10 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6"><span class="rounded-2xl border border-white/25 bg-white/10 p-4 text-center text-sm font-semibold">Web platforms</span><span class="rounded-2xl border border-white/25 bg-white/10 p-4 text-center text-sm font-semibold">Mobile apps</span><span class="rounded-2xl border border-white/25 bg-white/10 p-4 text-center text-sm font-semibold">Cloud services</span><span class="rounded-2xl border border-white/25 bg-white/10 p-4 text-center text-sm font-semibold">APIs</span><span class="rounded-2xl border border-white/25 bg-white/10 p-4 text-center text-sm font-semibold">Automation</span><span class="rounded-2xl border border-white/25 bg-white/10 p-4 text-center text-sm font-semibold">Data systems</span></div>
    </div>
</section>

<!-- Call To Action Section -->
<section class="home-container home-section !pt-0 font-text">
    <div class="rounded-[2rem] bg-[#0066ff] px-6 py-12 text-center text-white sm:px-12 sm:py-16">
        <span class="home-eyebrow border-white/30 bg-white/10 text-white">Start your project</span>
        <h2 class="mt-5 font-display text-3xl font-semibold tracking-tight sm:text-5xl">Make your next idea real</h2>
        <p class="mx-auto mt-4 max-w-xl text-base leading-relaxed text-blue-50">Tell us what you’re building. We’ll help you find the right next step, from product design to dependable software delivery.</p>
        <div class="mt-7 flex flex-wrap justify-center gap-3"><a href="contact" class="rounded-full bg-white px-6 py-3 text-sm font-semibold text-[#0052cc]">Talk with our team <span aria-hidden="true">&rarr;</span></a><a href="projects" class="rounded-full border border-white/50 px-6 py-3 text-sm font-semibold text-white">Explore products</a></div>
    </div>
</section>

<!-- Newsletter -->
<section class="py-16 bg-[#f8fafc] text-center border-t border-slate-200/80">
    <div class="max-w-md mx-auto px-4 space-y-4 font-text">
        <h4 class="font-display font-semibold text-lg text-[#0a0a0a]">Subscribe to Code Drops</h4>
        <p class="text-slate-600 text-[14px] font-normal leading-[1.47]">
            Get notified of new database migrations, API bots, and exclusive coupon codes directly in your inbox.
        </p>
        <form id="newsletter-form" action="subscribe" method="POST" class="flex gap-2 pt-2">
            <input type="email" name="email" class="flex-grow px-4 py-2.5 rounded-full bg-white border border-slate-200/80 text-sm outline-none text-[#0a0a0a] focus:border-[#0066cc] placeholder:text-[#0066ff]" placeholder="Enter your email" required>
            <button type="submit" class="bg-[#0066ff] hover:bg-[#0052cc] text-white text-xs font-semibold px-5 py-2.5 rounded-full transition-all active-scale">Subscribe</button>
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

</main>


<script>
(() => {
    const carousel = document.querySelector('[data-products-carousel]');
    const track = carousel?.querySelector('.home-products-track');
    const dots = [...(carousel?.querySelectorAll('[data-slide-to]') || [])];
    if (!track || dots.length < 2) return;
    const slides = [...track.querySelectorAll('.home-product-slide')];
    const activate = (index, scroll = false) => {
        dots.forEach((dot, i) => {
            const active = i === index;
            dot.classList.toggle('is-active', active);
            dot.setAttribute('aria-current', active ? 'true' : 'false');
        });
        if (scroll && slides[index]) track.scrollTo({ left: slides[index].offsetLeft - slides[0].offsetLeft, behavior: 'smooth' });
    };
    dots.forEach((dot, index) => dot.addEventListener('click', () => activate(index, true)));
    let frame = 0;
    track.addEventListener('scroll', () => {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => {
            const center = track.scrollLeft + track.clientWidth / 2;
            let nearest = 0, distance = Infinity;
            slides.forEach((slide, index) => {
                const slideCenter = slide.offsetLeft - slides[0].offsetLeft + slide.offsetWidth / 2;
                const nextDistance = Math.abs(slideCenter - center);
                if (nextDistance < distance) { nearest = index; distance = nextDistance; }
            });
            activate(nearest);
        });
    }, { passive: true });
})();
</script>
<?php include 'assets/php/footer.php'; ?>
