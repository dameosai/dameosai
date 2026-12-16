<?php
/**
 * Dameosai - Blog Portal & Insights
 */
$page_title = "Insights & Technical Blog";
include 'assets/php/header.php';

// Pagination parameters
$limit = 6;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

// Filter parameters
$search = isset($_GET['q']) ? trim($_GET['q']) : '';
$cat_slug = isset($_GET['category']) ? trim($_GET['category']) : '';
$tag_slug = isset($_GET['tag']) ? trim($_GET['tag']) : '';

// Build Query
$query_parts = ["p.status = 'published'"];
$params = [];

if (!empty($search)) {
    $query_parts[] = "(p.title LIKE ? OR p.summary LIKE ? OR p.content LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($cat_slug)) {
    $query_parts[] = "c.slug = ?";
    $params[] = $cat_slug;
}

if (!empty($tag_slug)) {
    $query_parts[] = "p.id IN (SELECT post_id FROM blog_post_tags pt JOIN blog_tags t ON pt.tag_id = t.id WHERE t.slug = ?)";
    $params[] = $tag_slug;
}

$where_clause = implode(" AND ", $query_parts);

try {
    // Get total count for pagination
    $count_stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT p.id) 
        FROM blog_posts p 
        LEFT JOIN blog_categories c ON p.category_id = c.id
        WHERE $where_clause
    ");
    $count_stmt->execute($params);
    $total_posts = $count_stmt->fetchColumn();
    $total_pages = ceil($total_posts / $limit);

    // Get posts list
    $stmt = $pdo->prepare("
        SELECT p.*, c.name as category_name, c.slug as category_slug 
        FROM blog_posts p 
        LEFT JOIN blog_categories c ON p.category_id = c.id
        WHERE $where_clause
        ORDER BY p.created_at DESC 
        LIMIT $limit OFFSET $offset
    ");
    $stmt->execute($params);
    $posts = $stmt->fetchAll();

    // Fetch all categories with post count
    $categories = $pdo->query("
        SELECT c.name, c.slug, COUNT(p.id) as post_count 
        FROM blog_categories c 
        LEFT JOIN blog_posts p ON c.id = p.category_id AND p.status = 'published' 
        GROUP BY c.id
        ORDER BY c.name ASC
    ")->fetchAll();

    // Fetch all tags with post count
    $tags = $pdo->query("
        SELECT t.name, t.slug, COUNT(pt.post_id) as post_count 
        FROM blog_tags t 
        LEFT JOIN blog_post_tags pt ON t.id = pt.tag_id 
        LEFT JOIN blog_posts p ON pt.post_id = p.id AND p.status = 'published'
        GROUP BY t.id
        HAVING post_count > 0
        ORDER BY post_count DESC, t.name ASC
    ")->fetchAll();

    // Fetch recent posts for sidebar
    $recent_posts = $pdo->query("
        SELECT title, slug, created_at 
        FROM blog_posts 
        WHERE status = 'published' 
        ORDER BY created_at DESC 
        LIMIT 4
    ")->fetchAll();

} catch (PDOException $e) {
    $posts = [];
    $categories = [];
    $tags = [];
    $recent_posts = [];
    $total_posts = 0;
    $total_pages = 0;
}
?>

<!-- Title Banner Section (Parchment Tile) -->
<section class="py-20 bg-[#f5f5f7] dark:bg-[#1d1d1f] text-center border-b border-[#e0e0e0] dark:border-[#333333] font-text">
    <div class="max-w-4xl mx-auto px-4 space-y-4">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Dameosai Engineering</span>
        <h1 class="font-display font-semibold text-4xl sm:text-5xl text-[#1d1d1f] dark:text-white tracking-apple-tight leading-tight mt-6">
            Insights, Guides & Architectures
        </h1>
        <p class="text-[17px] sm:text-[20px] text-[#7a7a7a] dark:text-slate-400 font-light max-w-2xl mx-auto leading-relaxed">
            Deep dives into framework tuning, cybersecurity strategies, and premium boilerplate systems logic.
        </p>
    </div>
</section>

<!-- Main Blog Section -->
<section class="py-16 bg-white dark:bg-[#151D30] font-text min-h-screen">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-12">
            
            <!-- Left Side: Posts List -->
            <div class="lg:col-span-8 space-y-10">
                
                <!-- Search & Filters Info Mobile/Desktop -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-6 border-b border-[#e0e0e0] dark:border-zinc-800">
                    <div class="text-slate-800 dark:text-slate-200">
                        <?php if (!empty($search) || !empty($cat_slug) || !empty($tag_slug)): ?>
                            <span class="text-sm font-light text-slate-500 dark:text-slate-400">Filtering by:</span>
                            <div class="flex flex-wrap gap-2 mt-1.5">
                                <?php if (!empty($search)): ?>
                                    <span class="inline-flex items-center gap-1 text-[11px] font-semibold bg-slate-100 dark:bg-zinc-800 border border-slate-200 dark:border-zinc-700 px-2 py-0.5 rounded-full text-slate-700 dark:text-slate-350">
                                        Search: <?php echo h($search); ?>
                                        <a href="?<?php echo http_build_query(array_diff_key($_GET, ['q' => ''])); ?>" class="text-red-500 font-bold hover:text-red-655 ml-1">&times;</a>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($cat_slug)): ?>
                                    <span class="inline-flex items-center gap-1 text-[11px] font-semibold bg-indigo-50 dark:bg-indigo-950/20 border border-indigo-100 dark:border-indigo-900/40 px-2 py-0.5 rounded-full text-indigo-650 dark:text-indigo-400">
                                        Category: <?php echo h($cat_slug); ?>
                                        <a href="?<?php echo http_build_query(array_diff_key($_GET, ['category' => ''])); ?>" class="text-red-500 font-bold hover:text-red-655 ml-1">&times;</a>
                                    </span>
                                <?php endif; ?>
                                <?php if (!empty($tag_slug)): ?>
                                    <span class="inline-flex items-center gap-1 text-[11px] font-semibold bg-violet-50 dark:bg-violet-950/20 border border-violet-100 dark:border-violet-900/40 px-2 py-0.5 rounded-full text-violet-650 dark:text-violet-400">
                                        Tag: <?php echo h($tag_slug); ?>
                                        <a href="?<?php echo http_build_query(array_diff_key($_GET, ['tag' => ''])); ?>" class="text-red-500 font-bold hover:text-red-655 ml-1">&times;</a>
                                    </span>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <span class="text-sm font-medium text-slate-500">Showing all publications</span>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Search Input -->
                    <form method="GET" action="" class="relative max-w-xs w-full">
                        <?php if (!empty($cat_slug)): ?><input type="hidden" name="category" value="<?php echo h($cat_slug); ?>"><?php endif; ?>
                        <?php if (!empty($tag_slug)): ?><input type="hidden" name="tag" value="<?php echo h($tag_slug); ?>"><?php endif; ?>
                        <input type="text" name="q" value="<?php echo h($search); ?>" placeholder="Search insights..." class="w-full pl-9 pr-4 py-2 border border-slate-200 dark:border-zinc-800 bg-[#fafafc] dark:bg-zinc-900 rounded-xl text-xs outline-none focus:border-indigo-500 text-slate-800 dark:text-white transition-colors">
                        <span class="iconify absolute left-3 top-2.5 text-slate-400 text-sm" data-icon="solar:magnifer-linear"></span>
                    </form>
                </div>
                
                <!-- Posts Grid/List -->
                <?php if (count($posts) > 0): ?>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-8">
                        <?php foreach ($posts as $post): ?>
                            <article class="bg-white dark:bg-[#1a233a] border border-slate-200 dark:border-slate-800 rounded-3xl overflow-hidden shadow-sm hover:shadow-md transition-all flex flex-col h-full group">
                                <?php if (!empty($post['image'])): ?>
                                    <div class="aspect-video w-full overflow-hidden bg-slate-50 dark:bg-slate-900 relative">
                                        <img src="<?php echo h($base_url . $post['image']); ?>" alt="<?php echo h($post['title']); ?>" class="w-full h-full object-cover group-hover:scale-102 transition-transform duration-500" onerror="this.src='https://images.unsplash.com/photo-1498050108023-c5249f4df085?auto=format&fit=crop&w=600&q=80'">
                                        <?php if (!empty($post['category_name'])): ?>
                                            <a href="?category=<?php echo h($post['category_slug']); ?>" class="absolute bottom-3 left-3 bg-[#0066cc] text-white text-[9px] font-bold px-2.5 py-1 rounded-full uppercase tracking-wider shadow-sm hover:bg-[#0071e3] transition-colors">
                                                <?php echo h($post['category_name']); ?>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="p-6 flex flex-col flex-grow space-y-4">
                                    <div class="flex items-center gap-2 text-[10px] text-slate-400 dark:text-slate-500 font-light">
                                        <span class="iconify" data-icon="solar:calendar-linear"></span>
                                        <span><?php echo date('M d, Y', strtotime($post['created_at'])); ?></span>
                                    </div>
                                    
                                    <h3 class="font-display font-semibold text-lg text-slate-900 dark:text-white leading-snug group-hover:text-[#0066cc] dark:group-hover:text-[#2997ff] transition-colors">
                                        <a href="blog-detail?slug=<?php echo h($post['slug']); ?>">
                                            <?php echo h($post['title']); ?>
                                        </a>
                                    </h3>
                                    
                                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-450 leading-relaxed font-light flex-grow">
                                        <?php echo h($post['summary']); ?>
                                    </p>
                                    
                                    <div class="pt-4 border-t border-slate-100 dark:border-zinc-800 flex items-center justify-between">
                                        <a href="blog-detail?slug=<?php echo h($post['slug']); ?>" class="text-[11px] font-bold text-[#0066cc] dark:text-[#2997ff] hover:underline flex items-center gap-1 uppercase tracking-wider">
                                            Read More &rarr;
                                        </a>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- Pagination Controls -->
                    <?php if ($total_pages > 1): ?>
                        <div class="flex items-center justify-center gap-2 pt-10">
                            <?php if ($page > 1): ?>
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>" class="w-10 h-10 border border-slate-200 dark:border-zinc-800 rounded-xl flex items-center justify-center text-slate-655 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-zinc-900 transition-colors">&larr;</a>
                            <?php endif; ?>
                            
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>" class="w-10 h-10 border <?php echo $i === $page ? 'bg-[#0066cc] border-[#0066cc] text-white' : 'border-slate-200 dark:border-zinc-800 text-slate-655 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-zinc-900'; ?> rounded-xl flex items-center justify-center font-bold text-xs transition-colors"><?php echo $i; ?></a>
                            <?php endfor; ?>
                            
                            <?php if ($page < $total_pages): ?>
                                <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>" class="w-10 h-10 border border-slate-200 dark:border-zinc-800 rounded-xl flex items-center justify-center text-slate-655 dark:text-slate-400 hover:bg-slate-50 dark:hover:bg-zinc-900 transition-colors">&rarr;</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                <?php else: ?>
                    <div class="text-center py-20 border border-dashed border-slate-200 dark:border-zinc-800 rounded-3xl space-y-3">
                        <span class="iconify text-slate-300 dark:text-slate-700 text-5xl mx-auto block" data-icon="solar:document-text-linear"></span>
                        <h4 class="font-bold text-slate-750 dark:text-slate-350">No publications matched</h4>
                        <p class="text-xs text-slate-400 font-light">Try resetting the filters or modifying your query term.</p>
                        <a href="blog" class="inline-block bg-slate-100 dark:bg-zinc-900 hover:bg-slate-200 dark:hover:bg-zinc-800 px-4 py-2 rounded-xl text-xs text-slate-700 dark:text-slate-300 font-semibold transition-colors mt-2">Reset Filters</a>
                    </div>
                <?php endif; ?>
                
            </div>
            
            <!-- Right Side: Sidebar -->
            <aside class="lg:col-span-4 space-y-10">
                
                <!-- Categories Widget -->
                <div class="bg-white dark:bg-[#1a233a] border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-sm space-y-4">
                    <h3 class="font-display font-bold text-slate-900 dark:text-white text-sm uppercase tracking-wider pb-2 border-b border-slate-100 dark:border-zinc-800">Categories</h3>
                    <ul class="space-y-2.5">
                        <?php foreach ($categories as $cat): ?>
                            <li>
                                <a href="?category=<?php echo h($cat['slug']); ?>" class="flex items-center justify-between text-xs font-semibold text-slate-655 dark:text-slate-400 hover:text-[#0066cc] dark:hover:text-[#2997ff] transition-colors <?php echo $cat_slug === $cat['slug'] ? 'text-[#0066cc] dark:text-[#2997ff]' : ''; ?>">
                                    <span><?php echo h($cat['name']); ?></span>
                                    <span class="bg-slate-100 dark:bg-zinc-900 px-2 py-0.5 rounded-full text-[10px] text-slate-450 dark:text-slate-500"><?php echo $cat['post_count']; ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                
                <!-- Recent Publications -->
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
                
                <!-- Tags Cloud -->
                <div class="bg-white dark:bg-[#1a233a] border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-sm space-y-4">
                    <h3 class="font-display font-bold text-slate-900 dark:text-white text-sm uppercase tracking-wider pb-2 border-b border-slate-100 dark:border-zinc-800">Popular Tags</h3>
                    <div class="flex flex-wrap gap-2">
                        <?php foreach ($tags as $tg): ?>
                            <a href="?tag=<?php echo h($tg['slug']); ?>" class="text-[10px] font-semibold bg-slate-100 dark:bg-zinc-900 border border-slate-200 dark:border-zinc-800 hover:border-[#0066cc] dark:hover:border-[#2997ff] px-2.5 py-1 rounded-full text-slate-655 dark:text-slate-400 hover:text-[#0066cc] dark:hover:text-[#2997ff] transition-colors <?php echo $tag_slug === $tg['slug'] ? 'border-[#0066cc] dark:border-[#2997ff] text-[#0066cc] dark:text-[#2997ff]' : ''; ?>">
                                #<?php echo h($tg['name']); ?> (<?php echo $tg['post_count']; ?>)
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                
            </aside>
            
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

<?php
include 'assets/php/footer.php';
?>
