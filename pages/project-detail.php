<?php
/**
 * Dameosai - Project Details View Page
 */
require_once dirname(__DIR__) . '/assets/helper/helper.php';
$base_url = app_base_url();

$slug = trim((string)($_GET['slug'] ?? ''));
if ($slug === '') {
    header('Location: ' . localized_app_url('projects'), true, 302);
    exit;
}

// Match the normalized route slug against active project titles.
try {
    $stmt = $pdo->query("SELECT * FROM services ORDER BY id DESC");
    $project = null;
    $requested_slug = strtolower(rawurldecode($slug));
    while ($row = $stmt->fetch()) {
        if (strtolower(slugify((string)$row['title'])) === $requested_slug) {
            $project = $row;
            break;
        }
    }
} catch (PDOException $e) {
    error_log('Project detail lookup failed: ' . $e->getMessage());
    $project = null;
}

if (!$project) {
    http_response_code(404);
    $page_title = 'Project Not Found - Dameosai';
    include dirname(__DIR__) . '/assets/php/header.php';
    echo '<main class="mx-auto max-w-3xl px-4 py-20 text-center"><h1 class="text-3xl font-bold text-slate-900">Project not found</h1><p class="mt-3 text-slate-600">This project may have been removed or its link has changed.</p><a class="mt-6 inline-flex rounded-full bg-[#0066ff] px-6 py-3 font-semibold text-white" href="' . h(localized_app_url('projects')) . '">Browse projects</a></main>';
    include dirname(__DIR__) . '/assets/php/footer.php';
    exit;
}

// Check if currently favorited
$is_fav = false;
if ($current_user) {
    try {
        $fav_stmt = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND service_id = ?");
        $fav_stmt->execute([$current_user['id'], $project['id']]);
        $is_fav = (bool)$fav_stmt->fetch();
    } catch (PDOException $e) {
        // Fail silently
    }
}

// Parse screenshots JSON array
$screenshots = [];
if (!empty($project['screenshots'])) {
    $decoded = json_decode($project['screenshots'], true);
    if (is_array($decoded)) {
        $screenshots = $decoded;
    }
}

// Ensure the primary image is always the first screenshot shown.
if (empty($screenshots)) {
    $screenshots[] = $project['image'];
} else {
    $pos = array_search($project['image'], $screenshots);
    if ($pos === false) {
        // If the screenshots list only contains default placeholder template images (e.g. assets/images/project_*.png),
        // and our primary image is a custom upload or different path, we replace the placeholders.
        $has_only_defaults = true;
        foreach ($screenshots as $shot) {
            if (strpos($shot, 'assets/images/project_') === false) {
                $has_only_defaults = false;
                break;
            }
        }
        if ($has_only_defaults) {
            $screenshots = [$project['image']];
        } else {
            array_unshift($screenshots, $project['image']);
        }
    } elseif ($pos > 0) {
        // Move the primary image to the first position
        unset($screenshots[$pos]);
        array_unshift($screenshots, $project['image']);
        $screenshots = array_values($screenshots);
    }
}

// Resolve pricing & discount window from backend settings
$pricing = resolve_service_pricing($project);
$is_free = $pricing['is_free'];
$is_discounted = $pricing['is_discounted'];
$is_100_discount = $pricing['is_100_discount'];
$allow_free_download = $pricing['allow_free_download'];
$discount_percent = $pricing['discount_percent'];
$original_price = $pricing['original_price'];
$discounted_price = $pricing['discounted_price'];
$discount_end_time = $pricing['discount_end_time'];
$display_price = $pricing['active_price'];

// Check purchase status
$purchased = false;
$download_url_user = '';
$license_key_user = '';
if ($current_user) {
    try {
        $p_stmt = $pdo->prepare("
            SELECT o.id as order_id, o.status, pk.product_key, pk.download_url as key_download_url 
            FROM orders o 
            JOIN order_items oi ON o.id = oi.order_id 
            JOIN services s ON oi.service_id = s.id
            LEFT JOIN product_keys pk ON o.id = pk.order_id AND s.id = pk.service_id
            WHERE o.user_id = ? AND oi.service_id = ? AND o.status IN ('Approved', 'Completed')
            LIMIT 1
        ");
        $p_stmt->execute([$current_user['id'], $project['id']]);
        $purchased_row = $p_stmt->fetch();
        if ($purchased_row) {
            $purchased = true;
            if (!empty($purchased_row['key_download_url'])) {
                $download_url_user = $purchased_row['key_download_url'];
            } elseif (!empty($project['file_path'])) {
                $download_url_user = $base_url . $project['file_path'];
            }
            $license_key_user = $purchased_row['product_key'] ?? '';
        }
    } catch (PDOException $e) {}
}

// Parse features
$features = !empty($project['features']) ? explode(',', $project['features']) : [];

$page_title = h($project['title']) . " - Dameosai";
include dirname(__DIR__) . '/assets/php/header.php';
?>

<!-- Title Banner (Parchment Tile) -->
<section data-aos="fade-up" class="relative sky-hero-bg py-12 sm:py-16 border-b border-slate-200/80 font-text">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div class="space-y-2">
            <a href="<?php echo h(localized_app_url('projects')); ?>" class="text-xs font-semibold text-[#0066ff] hover:underline flex items-center gap-1">
                &larr; Back to Marketplace
            </a>
            <h1 class="font-display font-extrabold text-3xl sm:text-4xl text-[#0a0a0a] tracking-apple-tight home-hero-title">
                <?php echo h($project['title']); ?>
            </h1>
        </div>
        <div class="text-left md:text-right shrink-0 flex flex-col md:items-end gap-1">
            <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">License Price</span>
            <div class="text-2xl font-semibold text-[#0a0a0a] flex items-baseline justify-end gap-2 flex-wrap">
                <?php if ($is_free): ?>
                    <span class="text-emerald-600 font-bold">Free Download</span>
                <?php elseif ($is_100_discount): ?>
                    <span class="text-emerald-600 font-bold">Free Download</span>
                    <span class="text-sm text-slate-400 line-through"><?php echo h(format_price((float)($original_price))); ?></span>
                    <span class="text-[10px] font-bold bg-emerald-100 text-emerald-700 px-2 py-0.5 rounded-full">100% OFF</span>
                <?php elseif ($is_discounted): ?>
                    <span class="text-emerald-600 font-bold"><?php echo h(format_price((float)($discounted_price))); ?></span>
                    <span class="text-sm text-slate-400 line-through"><?php echo h(format_price((float)($original_price))); ?></span>
                    <?php if ($discount_percent > 0): ?>
                        <span class="text-[10px] font-bold bg-emerald-100 text-emerald-700 px-2 py-0.5 rounded-full">-<?php echo (int)$discount_percent; ?>%</span>
                    <?php endif; ?>
                <?php else: ?>
                    <?php echo h(format_price((float)($display_price))); ?>
                <?php endif; ?>
            </div>
            <?php if ($is_discounted && !empty($discount_end_time)): ?>
                <div class="inline-flex items-center gap-1.5 bg-[#0066ff] text-white text-[9px] font-bold px-2.5 py-1 rounded-full shadow-sm mt-0.5">
                    <span class="iconify text-[#ffcc00] animate-bounce text-xs" data-icon="solar:fire-bold"></span>
                    <span>PROMO LIMIT: <strong class="countdown-timer font-mono text-[#ffcc00] ml-0.5" data-endtime="<?php echo date('Y-m-d\TH:i:s', strtotime($discount_end_time)); ?>">Loading...</strong></span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Main Details Layout Section -->
<section data-aos="fade-up" class="home-section bg-[#f8fafc] font-text min-h-[60vh]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div data-aos="fade-up" class="relative grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10 items-start">
            <div class="detail-content-skeleton" data-detail-skeleton aria-hidden="true">
                <div class="detail-skeleton-gallery"><span class="site-skeleton-block detail-skeleton-media"></span><span class="site-skeleton-block detail-skeleton-thumb"></span><span class="site-skeleton-block detail-skeleton-thumb"></span><span class="site-skeleton-block detail-skeleton-thumb"></span></div>
                <div class="detail-skeleton-copy"><span class="site-skeleton-block site-skeleton-line site-skeleton-line-short"></span><span class="site-skeleton-block detail-skeleton-heading"></span><span class="site-skeleton-block site-skeleton-line site-skeleton-line-long"></span><span class="site-skeleton-block site-skeleton-line site-skeleton-line-medium"></span><span class="site-skeleton-block detail-skeleton-action"></span></div>
            </div>
            
            <!-- Left Column: Image Slider -->
            <div class="lg:col-span-7 space-y-4">
                <!-- Main Display Box -->
                <div class="relative aspect-video bg-white rounded-[18px] overflow-hidden border border-slate-200/80 shadow-sm flex items-center justify-center p-6">
                    <img loading="lazy" decoding="async" id="main-slide-img" src="<?php echo $base_url . h($screenshots[0]); ?>" alt="<?php echo h($project['title']); ?>" class="max-h-full max-w-full object-contain shadow-apple-product rounded-xl transition-all duration-300">
                    
                    <?php if (count($screenshots) > 1): ?>
                        <!-- Nav controls -->
                        <button id="prev-slide-btn" type="button" class="absolute left-4 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-white/95 hover:bg-white text-[#1d1d1f] flex items-center justify-center shadow transition-all cursor-pointer z-10">
                            <span class="iconify text-xl" data-icon="solar:alt-arrow-left-bold"></span>
                        </button>
                        <button id="next-slide-btn" type="button" class="absolute right-4 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-white/95 hover:bg-white text-[#1d1d1f] flex items-center justify-center shadow transition-all cursor-pointer z-10">
                            <span class="iconify text-xl" data-icon="solar:alt-arrow-right-bold"></span>
                        </button>
                    <?php endif; ?>
                </div>
                
                <?php if (count($screenshots) > 1): ?>
                    <!-- Slide Thumbnails Grid -->
                    <div class="flex flex-wrap gap-3 pt-2">
                        <?php foreach ($screenshots as $index => $shot): ?>
                            <button type="button" onclick="setSlide(<?php echo $index; ?>)" class="slide-thumb-btn w-20 h-14 rounded-lg bg-[#f8fafc] border-2 <?php echo $index === 0 ? 'border-[#0066ff]' : 'border-transparent'; ?> overflow-hidden p-1 transition-all cursor-pointer shrink-0 flex items-center justify-center">
                                <img loading="lazy" decoding="async" src="<?php echo $base_url . h($shot); ?>" class="max-h-full max-w-full object-contain rounded">
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Right Column: Info & Actions -->
            <div class="lg:col-span-5 space-y-6">
                <!-- Short Description -->
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-widest text-[#7a7a7a] block mb-2"><?php echo h($project['category']); ?></span>
                    <p class="text-sm text-[#7a7a7a] leading-relaxed font-normal">
                        <?php echo h($project['short_description']); ?>
                    </p>
                </div>

                <!-- Core Features -->
                <div class="space-y-3">
                    <h4 class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] mb-2 border-b border-slate-200/80/50 pb-2">Core Features</h4>
                    <?php if (count($features) > 0): ?>
                        <ul class="space-y-2.5 text-sm text-[#333333]">
                            <?php foreach ($features as $feature): ?>
                                <li class="flex items-start gap-2.5 leading-tight">
                                    <span class="iconify text-emerald-500 text-lg shrink-0 mt-0.5" data-icon="solar:check-circle-bold"></span>
                                    <span><?php echo h(trim($feature)); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="text-xs text-slate-400 italic">No features specified.</p>
                    <?php endif; ?>
                </div>

                <!-- Buttons Area (Add to Cart + Live Demo + Fav) -->
                <div class="flex flex-wrap items-center gap-4 pt-4 border-t border-slate-200/80/50">
                    <?php if ($allow_free_download): ?>
                        <!-- Direct Free Download Button (Free item or active 100% discount) -->
                        <a href="<?php echo $base_url; ?>download?id=<?php echo $project['id']; ?>" onclick="return handleFreeDownloadClick(event, '<?php echo $project['id']; ?>', '<?php echo $base_url; ?>download?id=<?php echo $project['id']; ?>');" download="<?php echo slugify($project['title']); ?>.zip" class="bg-emerald-600 hover:bg-emerald-700 text-white px-8 py-3 rounded-full font-semibold text-sm transition-all active-scale flex items-center justify-center gap-2 shadow-md">
                            <svg class="w-4 h-4 shrink-0 fill-current" viewBox="0 0 24 24"><path fill-rule="evenodd" d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12ZM12 6.25C12.4142 6.25 12.75 6.58579 12.75 7V12.1893L14.4697 10.4697C14.7626 10.1768 15.2374 10.1768 15.5303 10.4697C15.8232 10.7626 15.8232 11.2374 15.5303 11.5303L12.5303 14.5303C12.3897 14.671 12.1989 14.75 12 14.75C11.8011 14.75 11.6103 14.671 11.4697 14.5303L8.46967 11.5303C8.17678 11.2374 8.17678 10.7626 8.46967 10.4697C8.76256 10.1768 9.23744 10.1768 9.53033 10.4697L11.25 12.1893V7C11.25 6.58579 11.5858 6.25 12 6.25ZM8 16.25C7.58579 16.25 7.25 16.5858 7.25 17C7.25 17.4142 7.58579 17.75 8 17.75H16C16.4142 17.75 16.75 17.4142 16.75 17C16.75 16.5858 16.4142 16.25 16 16.25H8Z" clip-rule="evenodd"/></svg>
                            <span>Free Download</span>
                        </a>
                        
                        <!-- Live Demo (only if exists) -->
                        <?php if (!empty($project['demo_link'])): ?>
                            <a href="<?php echo h($project['demo_link']); ?>" target="_blank" class="px-6 py-3 rounded-full border border-slate-200/80 text-[#1d1d1f] hover:bg-[#fafafc] text-sm font-semibold transition-all active-scale flex items-center justify-center gap-2">
                                <span class="iconify text-base" data-icon="solar:square-share-line-bold"></span> Live Demo
                            </a>
                        <?php endif; ?>
                    <?php elseif ($purchased): ?>
                        <!-- Download Source (For Verified Customers) -->
                        <?php if (!empty($download_url_user)): ?>
                            <a href="<?php echo h($download_url_user); ?>" class="bg-emerald-600 hover:bg-emerald-700 text-white px-8 py-3 rounded-full font-semibold text-sm transition-all active-scale flex items-center justify-center gap-2 shadow-md">
                                <span class="iconify text-base" data-icon="solar:download-square-bold"></span> Download Source ZIP
                            </a>
                        <?php else: ?>
                            <span class="text-xs bg-amber-500/10 text-amber-500 border border-amber-500/20 px-4 py-2 rounded-xl font-medium">Download Link Pending Approval</span>
                        <?php endif; ?>
                        
                        <!-- Live Demo (only if exists) -->
                        <?php if (!empty($project['demo_link'])): ?>
                            <a href="<?php echo h($project['demo_link']); ?>" target="_blank" class="px-6 py-3 rounded-full border border-slate-200/80 text-[#1d1d1f] hover:bg-[#fafafc] text-sm font-semibold transition-all active-scale flex items-center justify-center gap-2">
                                <span class="iconify text-base" data-icon="solar:square-share-line-bold"></span> Live Demo
                            </a>
                        <?php endif; ?>
                    <?php else: ?>
                        <!-- Get License (Add to Cart) -->
                        <button type="button" onclick="addToCart('<?php echo $project['id']; ?>')" class="bg-[#0066ff] hover:bg-[#0052cc] text-white px-8 py-3 rounded-full font-semibold text-sm transition-all active-scale flex items-center justify-center gap-2 shadow-md">
                            <span class="iconify text-base" data-icon="solar:cart-large-bold"></span> Add to Cart
                        </button>
                        
                        <!-- Live Demo (only if exists) -->
                        <?php if (!empty($project['demo_link'])): ?>
                            <a href="<?php echo h($project['demo_link']); ?>" target="_blank" class="px-6 py-3 rounded-full border border-slate-200/80 text-[#1d1d1f] hover:bg-[#fafafc] text-sm font-semibold transition-all active-scale flex items-center justify-center gap-2">
                                <span class="iconify text-base" data-icon="solar:square-share-line-bold"></span> Live Demo
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>
                    
                    <!-- Favorite Toggle Button -->
                    <button type="button" id="fav-detail-btn" onclick="toggleDetailFavorite('<?php echo $project['id']; ?>')" class="w-12 h-12 rounded-full border border-slate-200/80 hover:text-red-550 flex items-center justify-center transition-colors shadow-sm cursor-pointer <?php echo $is_fav ? 'text-red-500 bg-red-50/50' : 'text-slate-450 bg-white'; ?>" title="Add to Favorites">
                        <span class="iconify text-xl" id="fav-detail-icon" data-icon="<?php echo $is_fav ? 'ph:heart-fill' : 'ph:heart-bold'; ?>"></span>
                    </button>
                </div>

                <?php if ($purchased && !empty($license_key_user)): ?>
                    <!-- Active license code display -->
                    <div class="bg-blue-50 border border-blue-100 p-5 rounded-[18px] space-y-2">
                        <span class="text-[9px] font-bold text-[#7a7a7a] uppercase tracking-wider block">Assigned Activation License Key</span>
                        <code class="block font-mono text-base font-bold text-[#0066ff] select-all bg-white border border-indigo-100 p-2.5 rounded-lg text-center tracking-wider"><?php echo h($license_key_user); ?></code>
                    </div>
                <?php endif; ?>

                </div>
            </div>

        </div>

        <!-- Technology Stack & Full Detailed Description (Full Width) -->
        <div class="mt-12 pt-10 border-t border-slate-200/80 grid grid-cols-1 gap-10 max-w-6xl m-auto">
            <!-- Technologies tag list -->
            <div class="space-y-3">
                <h4 class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] border-b border-slate-200/80/50 pb-2">Technology Stack</h4>
                <div class="flex flex-wrap gap-2">
                    <?php
                    $tech_stack_str = trim($project['tech_stack'] ?? '');
                    if (!empty($tech_stack_str)):
                        $tags = explode(',', $tech_stack_str);
                        $has_tags = false;
                        foreach ($tags as $tag):
                            $trimmed = trim($tag);
                            if ($trimmed === '') continue;
                            $has_tags = true;
                            ?>
                            <span class="px-4 py-1.5 rounded-full bg-[#f8fafc] text-xs font-medium text-[#333333] border border-slate-200/80/70">
                                <?php echo h($trimmed); ?>
                            </span>
                            <?php 
                        endforeach;
                        if (!$has_tags):
                            echo '<p class="text-xs text-slate-400 italic">No technology stack specified.</p>';
                        endif;
                    else:
                        echo '<p class="text-xs text-slate-400 italic">No technology stack specified.</p>';
                    endif;
                    ?>

                </div>
            </div>

            <!-- Detailed Description -->
            <div class="space-y-3 pt-4 border-t border-slate-200/80/50">
                <h4 class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] border-b border-slate-200/80/50 pb-2">Detailed Description</h4>
                <p class="text-sm text-[#7a7a7a] leading-relaxed font-normal whitespace-pre-line max-w-5xl">
                    <?php echo h($project['full_description']); ?>
                </p>
            </div>
        </div>
    </div>
</section>

<!-- Slider & Favorite Action Controller -->
<script>
    // Never let the visual placeholder cover server-rendered project details.
    (function () {
        function revealProjectDetails() {
            document.querySelectorAll('[data-detail-skeleton]').forEach(function (skeleton) {
                skeleton.hidden = true;
                skeleton.setAttribute('aria-hidden', 'true');
            });
        }
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', revealProjectDetails, { once: true });
        } else {
            revealProjectDetails();
        }
        window.setTimeout(revealProjectDetails, 1500);
    })();

    let currentSlide = 0;
    const slides = <?php echo json_encode($screenshots, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const assetsBaseUrl = '<?php echo $base_url; ?>';
    
    function setSlide(index) {
        if (index < 0 || index >= slides.length) return;
        currentSlide = index;
        
        // Update main slide image with fade
        const mainImg = document.getElementById('main-slide-img');
        if (mainImg) {
            mainImg.style.opacity = 0;
            setTimeout(() => {
                mainImg.src = assetsBaseUrl + slides[currentSlide];
                mainImg.style.opacity = 1;
            }, 150);
        }
        
        // Update border rings on active thumbnail
        const thumbs = document.querySelectorAll('.slide-thumb-btn');
        thumbs.forEach((thumb, idx) => {
            if (idx === currentSlide) {
                thumb.classList.remove('border-transparent');
                thumb.classList.add('border-[#0066ff]');
            } else {
                thumb.classList.remove('border-[#0066ff]');
                thumb.classList.add('border-transparent');
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        const prevBtn = document.getElementById('prev-slide-btn');
        const nextBtn = document.getElementById('next-slide-btn');
        
        if (prevBtn) {
            prevBtn.addEventListener('click', () => {
                let nextIdx = currentSlide - 1;
                if (nextIdx < 0) nextIdx = slides.length - 1;
                setSlide(nextIdx);
            });
        }
        
        if (nextBtn) {
            nextBtn.addEventListener('click', () => {
                let nextIdx = currentSlide + 1;
                if (nextIdx >= slides.length) nextIdx = 0;
                setSlide(nextIdx);
            });
        }
        
        // Initialize favorite button on load from local wishlist if not logged in
        if (!window.isLoggedIn) {
            const wishlist = JSON.parse(localStorage.getItem('dameosai_wishlist') || '[]');
            const serviceId = '<?php echo $project['id']; ?>';
            if (wishlist.includes(serviceId.toString())) {
                const btn = document.getElementById('fav-detail-btn');
                const icon = document.getElementById('fav-detail-icon');
                if (btn && icon) {
                    btn.className = "w-12 h-12 rounded-full border border-slate-200/80 hover:text-red-550 flex items-center justify-center transition-colors shadow-sm cursor-pointer text-red-500 bg-red-50/50";
                    icon.setAttribute('data-icon', 'ph:heart-fill');
                }
            }
        }
    });

    async function toggleDetailFavorite(serviceId) {
        if (!window.isLoggedIn) {
            let wishlist = JSON.parse(localStorage.getItem('dameosai_wishlist') || '[]');
            const idx = wishlist.indexOf(serviceId.toString());
            const btn = document.getElementById('fav-detail-btn');
            const icon = document.getElementById('fav-detail-icon');
            
            if (idx > -1) {
                wishlist.splice(idx, 1);
                if (btn && icon) {
                    btn.className = "w-12 h-12 rounded-full border border-slate-200/80 hover:text-red-550 flex items-center justify-center transition-colors shadow-sm cursor-pointer text-slate-450 bg-white";
                    icon.setAttribute('data-icon', 'ph:heart-bold');
                }
                showToast("Removed from wishlist", "success");
            } else {
                wishlist.push(serviceId.toString());
                if (btn && icon) {
                    btn.className = "w-12 h-12 rounded-full border border-slate-200/80 hover:text-red-550 flex items-center justify-center transition-colors shadow-sm cursor-pointer text-red-500 bg-red-50/50";
                    icon.setAttribute('data-icon', 'ph:heart-fill');
                }
                showToast("Added to wishlist", "success");
            }
            localStorage.setItem('dameosai_wishlist', JSON.stringify(wishlist));
            return;
        }
        
        try {
            const formData = new FormData();
            formData.append('service_id', serviceId);
            
            const response = await fetch(window.baseUrl + 'projects?ajax=1&action=fav_toggle', {
                method: 'POST',
                body: formData
            });
            const res = await response.json();
            
            if (res.success) {
                const btn = document.getElementById('fav-detail-btn');
                const icon = document.getElementById('fav-detail-icon');
                if (btn && icon) {
                    if (res.is_favorite) {
                        btn.className = "w-12 h-12 rounded-full border border-slate-200/80 hover:text-red-550 flex items-center justify-center transition-colors shadow-sm cursor-pointer text-red-500 bg-red-50/50";
                        icon.setAttribute('data-icon', 'ph:heart-fill');
                    } else {
                        btn.className = "w-12 h-12 rounded-full border border-slate-200/80 hover:text-red-550 flex items-center justify-center transition-colors shadow-sm cursor-pointer text-slate-450 bg-white";
                        icon.setAttribute('data-icon', 'ph:heart-bold');
                    }
                }
                showToast(res.message, "success");
            } else {
                showToast(res.message, "error");
            }
        } catch (e) {
            showToast("Connection error. Try again.", "error");
        }
    }
</script>




<?php include dirname(__DIR__) . '/assets/php/footer.php'; ?>
