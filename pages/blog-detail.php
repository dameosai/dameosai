<?php
/**
 * Dameosai - Blog Post Detail Viewer
 */
$slug = isset($_GET['slug']) ? trim($_GET['slug']) : '';
$req_path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';

// Redirect legacy /blog-detail?slug=... URLs cleanly to /blog/<slug>
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !empty($slug) && strpos($req_path, 'blog-detail') !== false) {
    $dir_prefix = rtrim(dirname($req_path), '/\\');
    $target = ($dir_prefix ? $dir_prefix : '') . '/blog/' . rawurlencode($slug);
    if (isset($_GET['preview'])) {
        $target .= '?preview=' . urlencode($_GET['preview']);
    }
    header("Location: " . $target, true, 301);
    exit;
}

require_once dirname(__DIR__) . '/db/config.php';
$base_url = app_base_url();

$post = null;
$post_tags = [];
$recent_posts = [];
$categories = [];
$is_admin_preview = isset($_GET['preview']) && $current_user && strtolower(trim($current_user['role'] ?? '')) === 'admin';

if (!empty($slug)) {
    try {
        $status_clause = $is_admin_preview ? "" : "AND p.status = 'published'";
        $stmt = $pdo->prepare("
            SELECT p.*, c.name as category_name, c.slug as category_slug 
            FROM blog_posts p 
            LEFT JOIN blog_categories c ON p.category_id = c.id
            WHERE p.slug = ? $status_clause
            LIMIT 1
        ");
        $stmt->execute([$slug]);
        $post = $stmt->fetch();
    } catch (PDOException $e) {
        $post = null;
    }

    if ($post) {
        try {
            $tags_stmt = $pdo->prepare("
                SELECT t.name, t.slug 
                FROM blog_tags t 
                JOIN blog_post_tags pt ON t.id = pt.tag_id 
                WHERE pt.post_id = ?
            ");
            $tags_stmt->execute([$post['id']]);
            $post_tags = $tags_stmt->fetchAll();
        } catch (PDOException $e) {
            $post_tags = [];
        }
    }

    try {
        $recent_posts = $pdo->query("
            SELECT title, slug, created_at 
            FROM blog_posts 
            WHERE status = 'published' AND slug != " . $pdo->quote($slug) . "
            ORDER BY created_at DESC 
            LIMIT 4
        ")->fetchAll();
    } catch (PDOException $e) {
        $recent_posts = [];
    }

    try {
        $categories = $pdo->query("
            SELECT c.name, c.slug, COUNT(p.id) as post_count 
            FROM blog_categories c 
            LEFT JOIN blog_posts p ON c.id = p.category_id AND p.status = 'published' 
            GROUP BY c.id
            ORDER BY c.name ASC
        ")->fetchAll();
    } catch (PDOException $e) {
        $categories = [];
    }
}

$social_links = [];
try {
    $social_links = $pdo->query("SELECT * FROM social_links ORDER BY sort_order ASC, id ASC")->fetchAll();
} catch (PDOException $e) {}

// Build per-post SEO overrides from page_meta ('blog/' . slug)
$site_root = rtrim($_ENV['SITE_URL'] ?? ((is_https_connection() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'dameosai.com')), '/');
if ($post) {
    $post_meta = null;
    try {
        $pm_stmt = $pdo->prepare("SELECT * FROM page_meta WHERE page_name = ? LIMIT 1");
        $pm_stmt->execute(['blog/' . $post['slug']]);
        $post_meta = $pm_stmt->fetch();
    } catch (PDOException $e) {}

    $site_label = $global_settings['site_name'] ?? 'Dameosai';
    $custom_seo = [
        'title' => !empty($post_meta['title']) ? $post_meta['title'] : ($post['title'] . ' - ' . $site_label),
        'description' => !empty($post_meta['description']) ? $post_meta['description'] : mb_substr(trim(strip_tags($post['summary'])), 0, 160),
        'keywords' => !empty($post_meta['keywords']) ? $post_meta['keywords'] : implode(', ', array_column($post_tags, 'name')),
        'robots' => !empty($post_meta['robots']) ? $post_meta['robots'] : ($post['status'] === 'published' ? 'index, follow' : 'noindex, nofollow'),
        'canonical' => $site_root . '/blog/' . $post['slug'],
        'og_image' => !empty($post['image']) ? ($site_root . '/' . ltrim($post['image'], '/')) : ''
    ];
    $page_title = $custom_seo['title'];
} else {
    http_response_code(404);
    $custom_seo = [
        'title' => 'Publication Not Found - ' . ($global_settings['site_name'] ?? 'Dameosai'),
        'robots' => 'noindex, nofollow'
    ];
    $page_title = "Publication Not Found";
}

include dirname(__DIR__) . '/assets/php/header.php';
?>

<!-- Main Content Area -->
<section data-aos="fade-up" class="home-section bg-[#f8fafc] font-text min-h-screen">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        
        <?php if ($post): ?>
            <div class="relative grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10">
                <div class="detail-content-skeleton" data-detail-skeleton aria-hidden="true">
                    <div class="detail-skeleton-copy"><span class="site-skeleton-block site-skeleton-line site-skeleton-line-short"></span><span class="site-skeleton-block detail-skeleton-heading"></span><span class="site-skeleton-block site-skeleton-line site-skeleton-line-medium"></span><span class="site-skeleton-block detail-skeleton-media"></span><span class="site-skeleton-block site-skeleton-line site-skeleton-line-long"></span><span class="site-skeleton-block site-skeleton-line site-skeleton-line-long"></span></div>
                    <div class="detail-skeleton-sidebar"><span class="site-skeleton-block detail-skeleton-panel"></span><span class="site-skeleton-block detail-skeleton-panel"></span></div>
                </div>
                
                <!-- Left: Post Content -->
                <article data-aos="fade-up" class="lg:col-span-8 space-y-8 bg-white border border-slate-200/80 rounded-[18px] p-5 sm:p-8 shadow-sm">
                    
                    <!-- Back navigation link -->
                    <a href="<?php echo $base_url; ?>blog" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-[#0066ff] transition-colors uppercase tracking-wider">
                        <span class="iconify" data-icon="solar:arrow-left-linear"></span> Back to Insights
                    </a>
                    
                    <!-- Post Header Meta -->
                    <div class="space-y-4">
                        <?php if (!empty($post['category_name'])): ?>
                            <a href="<?php echo $base_url; ?>blog?category=<?php echo h($post['category_slug']); ?>" class="inline-block bg-[#eff6ff] border border-[#0066ff]/20 text-[#0066ff] text-[10px] font-bold px-3 py-1 rounded-full uppercase tracking-wider">
                                <?php echo h($post['category_name']); ?>
                            </a>
                        <?php endif; ?>
                        
                        <h1 class="font-display font-extrabold text-3xl sm:text-4xl text-[#0a0a0a] tracking-tight leading-tight">
                            <?php echo h($post['title']); ?>
                        </h1>
                        
                        <div class="flex flex-wrap items-center gap-4 text-xs text-slate-500 font-light border-b border-slate-100 pb-4">
                            <span class="flex items-center gap-1"><span class="iconify" data-icon="solar:calendar-linear"></span> <?php echo date('F d, Y', strtotime($post['created_at'])); ?></span>
                            <span class="text-slate-200">|</span>
                            <span class="flex items-center gap-1"><span class="iconify" data-icon="solar:clock-circle-linear"></span> <?php echo max(1, (int)ceil(str_word_count(strip_tags($post['content'])) / 200)); ?> min read</span>
                        </div>
                    </div>

                    <!-- Post Featured Image -->
                    <?php if (!empty($post['image'])): ?>
                        <div class="rounded-[18px] overflow-hidden shadow-sm border border-slate-200/80 aspect-video w-full bg-[#f8fafc]">
                            <img src="<?php echo h($base_url . $post['image']); ?>" alt="<?php echo h($post['title']); ?>" class="w-full h-full object-cover" onerror="this.style.display='none'">
                        </div>
                    <?php endif; ?>
                    
                    <!-- Post Content Body -->
                    <div class="prose max-w-none text-slate-700 leading-relaxed text-sm sm:text-base space-y-6">
                        <?php echo sanitize_blog_content((string)$post['content']); ?>
                    </div>
                    
                    <!-- Post Tags Cloud -->
                    <?php if (count($post_tags) > 0): ?>
                        <div class="pt-6 border-t border-slate-100">
                            <h4 class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-3">Topic Tags</h4>
                            <div class="flex flex-wrap gap-2">
                                <?php foreach ($post_tags as $tag): ?>
                                    <a href="<?php echo $base_url; ?>blog?tag=<?php echo h($tag['slug']); ?>" class="text-[10px] font-semibold bg-slate-50 border border-slate-200 px-3 py-1 rounded-full text-slate-600 hover:border-[#0066ff] hover:text-[#0066ff] transition-all">
                                        #<?php echo h($tag['name']); ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Sharing block -->
                    <div class="p-5 sm:p-6 bg-[#f8fafc] border border-slate-200/80 rounded-[18px] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <div class="space-y-1">
                            <h4 class="font-bold text-[#0a0a0a] text-sm">Did you find this helpful?</h4>
                            <p class="text-xs text-slate-500 font-light">Share this architect guide with your developer circles.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <?php 
                            $share_url = (is_https_connection() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'dameosai.com') . ($_SERVER['REQUEST_URI'] ?? '');
                            $share_title = $post['title'];
                            ?>
                            <button type="button" onclick="copyPostLink()" id="copy-post-link-btn" class="flex items-center gap-1.5 px-4 py-2 border border-slate-200 bg-white hover:bg-slate-100 text-xs font-semibold rounded-xl text-slate-700 transition-colors active-scale cursor-pointer">
                                <span class="iconify text-sm" data-icon="solar:copy-linear"></span> <span>Copy Link</span>
                            </button>
                            <a href="https://twitter.com/intent/tweet?url=<?php echo urlencode($share_url); ?>&text=<?php echo urlencode($share_title); ?>" target="_blank" class="w-9 h-9 flex items-center justify-center rounded-xl bg-[#0a0a0a] hover:bg-black text-white text-base active-scale" title="Post on X">
                                <span class="iconify" data-icon="ri:twitter-x-fill"></span>
                            </a>
                            <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo urlencode($share_url); ?>" target="_blank" class="w-9 h-9 flex items-center justify-center rounded-xl bg-[#0066ff] hover:bg-[#0052cc] text-white text-lg active-scale" title="Share on Facebook">
                                <span class="iconify" data-icon="akar-icons:facebook-fill"></span>
                            </a>
                            <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?php echo urlencode($share_url); ?>" target="_blank" class="w-9 h-9 flex items-center justify-center rounded-xl bg-[#0a66c2] hover:bg-[#004182] text-white text-lg active-scale" title="Share on LinkedIn">
                                <span class="iconify" data-icon="akar-icons:linkedin-fill"></span>
                            </a>
                            <a href="https://api.whatsapp.com/send?text=<?php echo urlencode($share_title . ' - ' . $share_url); ?>" target="_blank" class="w-9 h-9 flex items-center justify-center rounded-xl bg-[#25d366] hover:bg-[#20ba5a] text-white text-lg active-scale" title="Share on WhatsApp">
                                <span class="iconify" data-icon="akar-icons:whatsapp-fill"></span>
                            </a>
                            
                            <?php foreach ($social_links as $s): 
                                $name_lower = strtolower($s['name']);
                                if (in_array($name_lower, ['twitter', 'x', 'facebook', 'linkedin', 'whatsapp'])) continue;
                            ?>
                                <a href="<?php echo h($s['url']); ?>" target="_blank" class="w-9 h-9 flex items-center justify-center rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-lg active-scale" title="<?php echo h($s['name']); ?>">
                                    <span class="iconify" data-icon="<?php echo h($s['icon']); ?>"></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                </article>
                
                <!-- Right: Sidebar -->
                <aside data-aos="fade-up" class="lg:col-span-4 space-y-6">
                    
                    <!-- Categories Widget -->
                    <div data-aos="fade-up" class="bg-white border border-slate-200/80 rounded-[18px] p-6 shadow-sm space-y-4">
                        <h3 class="font-display font-bold text-[#0a0a0a] text-sm uppercase tracking-wider pb-2 border-b border-slate-100">Categories</h3>
                        <ul class="space-y-2.5">
                            <?php foreach ($categories as $cat): ?>
                                <li>
                                    <a href="<?php echo $base_url; ?>blog?category=<?php echo h($cat['slug']); ?>" class="flex items-center justify-between text-xs font-semibold text-slate-600 hover:text-[#0066ff] transition-colors <?php echo ($post['category_slug'] ?? '') === $cat['slug'] ? 'text-[#0066ff]' : ''; ?>">
                                        <span><?php echo h($cat['name']); ?></span>
                                        <span class="bg-slate-100 px-2 py-0.5 rounded-full text-[10px] text-slate-500"><?php echo $cat['post_count']; ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    
                    <!-- Recent Publications -->
                    <?php if (count($recent_posts) > 0): ?>
                        <div data-aos="fade-up" class="bg-white border border-slate-200/80 rounded-[18px] p-6 shadow-sm space-y-4">
                            <h3 class="font-display font-bold text-[#0a0a0a] text-sm uppercase tracking-wider pb-2 border-b border-slate-100">Recent Posts</h3>
                            <ul class="space-y-3.5">
                                <?php foreach ($recent_posts as $recent): ?>
                                    <li class="space-y-1">
                                        <a href="<?php echo $base_url; ?>blog/<?php echo h($recent['slug']); ?>" class="block text-xs font-bold text-slate-800 hover:text-[#0066ff] transition-colors leading-snug">
                                            <?php echo h($recent['title']); ?>
                                        </a>
                                        <span class="block text-[9px] text-slate-400 font-light"><?php echo date('M d, Y', strtotime($recent['created_at'])); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <!-- Follow Us dynamic widget -->
                    <?php if (!empty($social_links)): ?>
                        <div data-aos="fade-up" class="bg-white border border-slate-200/80 rounded-[18px] p-6 shadow-sm space-y-4">
                            <h3 class="font-display font-bold text-[#0a0a0a] text-sm uppercase tracking-wider pb-2 border-b border-slate-100">Follow Dameosai</h3>
                            <div class="flex flex-wrap gap-3">
                                <?php foreach ($social_links as $s): ?>
                                    <a href="<?php echo h($s['url']); ?>" target="_blank" class="w-10 h-10 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-center text-slate-600 hover:text-[#0066ff] hover:border-[#0066ff] text-xl transition-all active-scale" title="<?php echo h($s['name']); ?>">
                                        <span class="iconify" data-icon="<?php echo h($s['icon']); ?>"></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                </aside>
                
            </div>
            
            <script>
                // Reveal server-rendered article content even if animation scripts fail.
                (function () {
                    function revealArticle() {
                        document.querySelectorAll('[data-detail-skeleton]').forEach(function (skeleton) {
                            skeleton.hidden = true;
                            skeleton.setAttribute('aria-hidden', 'true');
                        });
                    }
                    if (document.readyState === 'loading') {
                        document.addEventListener('DOMContentLoaded', revealArticle, { once: true });
                    } else {
                        revealArticle();
                    }
                    window.setTimeout(revealArticle, 1500);
                })();
            function copyPostLink() {
                const url = window.location.href;
                navigator.clipboard.writeText(url).then(function() {
                    if (window.showToast) {
                        window.showToast('Post link copied to clipboard!', 'success');
                    }
                    const btn = document.getElementById('copy-post-link-btn');
                    if (btn) {
                        const label = btn.querySelector('span:last-child');
                        if (label) {
                            const orig = label.textContent;
                            label.textContent = 'Copied!';
                            setTimeout(() => { label.textContent = orig; }, 2000);
                        }
                    }
                });
            }
            </script>
            
        <?php else: ?>
            <!-- 404 Publication Not Found -->
            <div class="max-w-md mx-auto text-center py-20 space-y-6">
                <div class="w-20 h-20 bg-slate-100 border border-slate-200 rounded-full flex items-center justify-center text-4xl text-slate-400 mx-auto">
                    <span class="iconify" data-icon="solar:danger-linear"></span>
                </div>
                
                <div class="space-y-2">
                    <h2 class="font-display font-bold text-2xl text-[#0a0a0a]">Publication Not Found</h2>
                    <p class="text-sm text-slate-500 font-light leading-relaxed">
                        The requested technical guide does not exist, has been draft-locked, or the url slug is invalid.
                    </p>
                </div>
                
                <a href="<?php echo $base_url; ?>blog" class="inline-block bg-[#0066ff] hover:bg-[#0052cc] text-white text-xs font-semibold px-6 py-2.5 rounded-full transition-colors active-scale shadow-sm">
                    Back to Blog list
                </a>
            </div>
        <?php endif; ?>
        
    </div>
</section>



<?php
include dirname(__DIR__) . '/assets/php/footer.php';
?>
