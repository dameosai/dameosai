<?php
/**
 * Dameosai - Blog Post Detail Viewer
 */
$slug = isset($_GET['slug']) ? trim($_GET['slug']) : '';

require_once 'db/config.php';

$post = null;
$post_tags = [];
$recent_posts = [];
$categories = [];

if (!empty($slug)) {
    try {
        // Fetch specific post
        $stmt = $pdo->prepare("
            SELECT p.*, c.name as category_name, c.slug as category_slug 
            FROM blog_posts p 
            LEFT JOIN blog_categories c ON p.category_id = c.id
            WHERE p.slug = ? AND p.status = 'published' 
            LIMIT 1
        ");
        $stmt->execute([$slug]);
        $post = $stmt->fetch();
    } catch (PDOException $e) {
        $post = null;
    }

    if ($post) {
        try {
            // Fetch tags for this post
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
        // Fetch recent posts for sidebar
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
        // Fetch all categories with post count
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

// Fetch all social links globally (outside if)
$social_links = [];
try {
    $social_links = $pdo->query("SELECT * FROM social_links ORDER BY sort_order ASC, id ASC")->fetchAll();
} catch (PDOException $e) {}

$page_title = $post ? h($post['title']) . " - Dameosai Insights" : "Publication Not Found";
include 'assets/php/header.php';
?>

<!-- Main Content Area -->
<section class="py-16 bg-white dark:bg-[#151D30] font-text min-h-screen">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        
        <?php if ($post): ?>
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-12">
                
                <!-- Left: Post Content -->
                <article class="lg:col-span-8 space-y-8">
                    
                    <!-- Back navigation link -->
                    <a href="blog" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-[#0066cc] dark:hover:text-[#2997ff] transition-colors uppercase tracking-wider">
                        <span class="iconify" data-icon="solar:arrow-left-linear"></span> Back to Insights
                    </a>
                    
                    <!-- Post Header Meta -->
                    <div class="space-y-4">
                        <?php if (!empty($post['category_name'])): ?>
                            <a href="blog?category=<?php echo h($post['category_slug']); ?>" class="inline-block bg-indigo-50 dark:bg-indigo-950/20 border border-indigo-100 dark:border-indigo-900/40 text-indigo-650 dark:text-indigo-400 text-[10px] font-bold px-3 py-1 rounded-full uppercase tracking-wider">
                                <?php echo h($post['category_name']); ?>
                            </a>
                        <?php endif; ?>
                        
                        <h1 class="font-display font-semibold text-3xl sm:text-4xl text-slate-900 dark:text-white tracking-apple-tight leading-tight">
                            <?php echo h($post['title']); ?>
                        </h1>
                        
                        <div class="flex flex-wrap items-center gap-4 text-xs text-slate-400 dark:text-slate-500 font-light border-b border-slate-100 dark:border-zinc-800 pb-4">
                            <span class="flex items-center gap-1"><span class="iconify" data-icon="solar:calendar-linear"></span> <?php echo date('F d, Y', strtotime($post['created_at'])); ?></span>
                            <span class="text-slate-200">|</span>
                            <span class="flex items-center gap-1"><span class="iconify" data-icon="solar:clock-circle-linear"></span> <?php echo ceil(str_word_count(strip_tags($post['content'])) / 200); ?> min read</span>
                        </div>
                    </div>

                    <!-- Post Featured Image -->
                    <?php if (!empty($post['image'])): ?>
                        <div class="rounded-3xl overflow-hidden shadow-lg border border-slate-200 dark:border-slate-800 aspect-video w-full bg-slate-50 dark:bg-slate-900">
                            <img src="<?php echo h($base_url . $post['image']); ?>" alt="<?php echo h($post['title']); ?>" class="w-full h-full object-cover" onerror="this.style.display='none'">
                        </div>
                    <?php endif; ?>
                    
                    <!-- Post Content Body -->
                    <div class="prose prose-indigo dark:prose-invert max-w-none text-slate-700 dark:text-slate-350 leading-relaxed font-light text-sm sm:text-base space-y-6">
                        <?php echo $post['content']; // Outputting raw content safely (administered by markdown/rich-text from backend) ?>
                    </div>
                    
                    <!-- Post Tags Cloud -->
                    <?php if (count($post_tags) > 0): ?>
                        <div class="pt-6 border-t border-slate-100 dark:border-zinc-800">
                            <h4 class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-3">Topic Tags</h4>
                            <div class="flex flex-wrap gap-2">
                                <?php foreach ($post_tags as $tag): ?>
                                    <a href="blog?tag=<?php echo h($tag['slug']); ?>" class="text-[10px] font-semibold bg-slate-55 dark:bg-zinc-900 border border-slate-200 dark:border-zinc-800 px-3 py-1 rounded-full text-slate-655 dark:text-slate-400 hover:border-[#0066cc] dark:hover:border-[#2997ff] hover:text-[#0066cc] dark:hover:text-[#2997ff] transition-all">
                                        #<?php echo h($tag['name']); ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                    <!-- Sharing block -->
                    <div class="p-6 bg-slate-50 dark:bg-[#1a233a] border border-slate-250/60 dark:border-slate-800 rounded-3xl flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <div class="space-y-1">
                            <h4 class="font-bold text-slate-800 dark:text-white text-sm">Did you find this helpful?</h4>
                            <p class="text-xs text-slate-450 dark:text-slate-500 font-light">Share this architect guide with your developer circles.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <?php 
                            $share_url = (empty($_SERVER['HTTPS']) ? 'http' : 'https') . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
                            $share_title = $post['title'];
                            ?>
                            <button onclick="copyPostLink()" class="flex items-center gap-1.5 px-4 py-2 border border-slate-250/70 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-xs font-semibold rounded-xl text-slate-700 dark:text-slate-350 transition-colors active-scale">
                                <span class="iconify text-sm" data-icon="solar:copy-linear"></span> Copy Link
                            </button>
                            <a href="https://twitter.com/intent/tweet?url=<?php echo urlencode($share_url); ?>&text=<?php echo urlencode($share_title); ?>" target="_blank" class="w-9 h-9 flex items-center justify-center rounded-xl bg-zinc-900 hover:bg-black text-white text-base active-scale animate-fade-in" title="Post on X">
                                <span class="iconify" data-icon="ri:twitter-x-fill"></span>
                            </a>
                            <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo urlencode($share_url); ?>" target="_blank" class="w-9 h-9 flex items-center justify-center rounded-xl bg-blue-600 hover:bg-blue-750 text-white text-lg active-scale animate-fade-in" title="Share on Facebook">
                                <span class="iconify" data-icon="akar-icons:facebook-fill"></span>
                            </a>
                            <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?php echo urlencode($share_url); ?>" target="_blank" class="w-9 h-9 flex items-center justify-center rounded-xl bg-[#0a66c2] hover:bg-[#004182] text-white text-lg active-scale animate-fade-in" title="Share on LinkedIn">
                                <span class="iconify" data-icon="akar-icons:linkedin-fill"></span>
                            </a>
                            <a href="https://api.whatsapp.com/send?text=<?php echo urlencode($share_title . ' - ' . $share_url); ?>" target="_blank" class="w-9 h-9 flex items-center justify-center rounded-xl bg-[#25d366] hover:bg-[#20ba5a] text-white text-lg active-scale animate-fade-in" title="Share on WhatsApp">
                                <span class="iconify" data-icon="akar-icons:whatsapp-fill"></span>
                            </a>
                            
                            <!-- Dynamic settings socials (Instagram, GitHub, YouTube etc.) -->
                            <?php foreach ($social_links as $s): 
                                $name_lower = strtolower($s['name']);
                                if (in_array($name_lower, ['twitter', 'x', 'facebook', 'linkedin', 'whatsapp'])) continue;
                            ?>
                                <a href="<?php echo h($s['url']); ?>" target="_blank" class="w-9 h-9 flex items-center justify-center rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 text-slate-750 dark:text-slate-300 text-lg active-scale animate-fade-in" title="<?php echo h($s['name']); ?>">
                                    <span class="iconify" data-icon="<?php echo h($s['icon']); ?>"></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    
                </article>
                
                <!-- Right: Sidebar -->
                <aside class="lg:col-span-4 space-y-10">
                    
                    <!-- Categories Widget -->
                    <div class="bg-white dark:bg-[#1a233a] border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-sm space-y-4">
                        <h3 class="font-display font-bold text-slate-900 dark:text-white text-sm uppercase tracking-wider pb-2 border-b border-slate-100 dark:border-zinc-800">Categories</h3>
                        <ul class="space-y-2.5">
                            <?php foreach ($categories as $cat): ?>
                                <li>
                                    <a href="blog?category=<?php echo h($cat['slug']); ?>" class="flex items-center justify-between text-xs font-semibold text-slate-655 dark:text-slate-400 hover:text-[#0066cc] dark:hover:text-[#2997ff] transition-colors <?php echo $post['category_slug'] === $cat['slug'] ? 'text-[#0066cc] dark:text-[#2997ff]' : ''; ?>">
                                        <span><?php echo h($cat['name']); ?></span>
                                        <span class="bg-slate-100 dark:bg-zinc-900 px-2 py-0.5 rounded-full text-[10px] text-slate-450 dark:text-slate-500"><?php echo $cat['post_count']; ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    
                    <!-- Recent Publications -->
                    <?php if (count($recent_posts) > 0): ?>
                        <div class="bg-white dark:bg-[#1a233a] border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-sm space-y-4">
                            <h3 class="font-display font-bold text-slate-900 dark:text-white text-sm uppercase tracking-wider pb-2 border-b border-slate-100 dark:border-zinc-800">Recent Posts</h3>
                            <ul class="space-y-3.5">
                                <?php foreach ($recent_posts as $recent): ?>
                                    <li class="space-y-1">
                                        <a href="blog-detail?slug=<?php echo h($recent['slug']); ?>" class="block text-xs font-bold text-slate-800 dark:text-slate-300 hover:text-[#0066cc] dark:hover:text-[#2997ff] transition-colors leading-snug">
                                            <?php echo h($recent['title']); ?>
                                        </a>
                                        <span class="block text-[9px] text-slate-400 font-light"><?php echo date('M d, Y', strtotime($recent['created_at'])); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <!-- Follow Us dynamic widget (links added from admin settings page) -->
                    <?php if (!empty($social_links)): ?>
                        <div class="bg-white dark:bg-[#1a233a] border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-sm space-y-4 animate-fade-in">
                            <h3 class="font-display font-bold text-slate-900 dark:text-white text-sm uppercase tracking-wider pb-2 border-b border-slate-100 dark:border-zinc-800">Follow Dameosai</h3>
                            <div class="flex flex-wrap gap-3">
                                <?php foreach ($social_links as $s): ?>
                                    <a href="<?php echo h($s['url']); ?>" target="_blank" class="w-10 h-10 rounded-xl bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-800 flex items-center justify-center text-slate-550 hover:text-[#0066cc] dark:hover:text-[#2997ff] hover:border-[#0066cc] dark:hover:border-[#2997ff] text-xl transition-all active-scale" title="<?php echo h($s['name']); ?>">
                                        <span class="iconify" data-icon="<?php echo h($s['icon']); ?>"></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    
                </aside>
                
            </div>
            
            <script>
            function copyPostLink() {
                const url = window.location.href;
                navigator.clipboard.writeText(url).then(function() {
                    alert('Post link successfully copied to clipboard!');
                }, function(err) {
                    console.error('Could not copy text: ', err);
                });
            }
            </script>
            
        <?php else: ?>
            <!-- 404 Publication Not Found -->
            <div class="max-w-md mx-auto text-center py-20 space-y-6">
                <div class="w-20 h-20 bg-slate-100 dark:bg-zinc-900 border border-slate-200 dark:border-zinc-800 rounded-full flex items-center justify-center text-4xl text-slate-400 mx-auto">
                    <span class="iconify" data-icon="solar:danger-linear"></span>
                </div>
                
                <div class="space-y-2">
                    <h2 class="font-display font-bold text-2xl text-slate-900 dark:text-white">Publication Not Found</h2>
                    <p class="text-sm text-slate-450 dark:text-slate-500 font-light leading-relaxed">
                        The requested technical guide does not exist, has been draft-locked, or the url slug is invalid.
                    </p>
                </div>
                
                <a href="blog" class="inline-block bg-[#0066cc] hover:bg-[#0071e3] text-white text-xs font-semibold px-6 py-2.5 rounded-full transition-colors active-scale shadow-sm">
                    Back to Blog list
                </a>
            </div>
        <?php endif; ?>
        
    </div>
</section>

<?php
include 'assets/php/footer.php';
?>
