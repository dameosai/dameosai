<?php
/**
 * Dameosai - Admin Blog & Publication Manager
 */
$page_title = "Manage Blog & Insights";
require_once dirname(__DIR__) . '/db/config.php';
require_admin();
require_once '../assets/php/admin_pagination.php';

$error_message = $_SESSION['flash_admin_blog_error'] ?? '';
$success_message = $_SESSION['flash_admin_blog_success'] ?? '';
unset($_SESSION['flash_admin_blog_error'], $_SESSION['flash_admin_blog_success']);

if (!empty($_SESSION['toast_message'])) {
    if (($_SESSION['toast_type'] ?? 'success') === 'error') {
        $error_message = $_SESSION['toast_message'];
    } else {
        $success_message = $_SESSION['toast_message'];
    }
    unset($_SESSION['toast_message'], $_SESSION['toast_type']);
}

$tab = $_GET['tab'] ?? 'posts';
if (!in_array($tab, ['posts', 'categories', 'tags'], true)) {
    $tab = 'posts';
}

// Handle Actions (Categories, Tags, Post Deletion)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    }
    // ACTION 1: Save Category
    elseif (isset($_POST['save_category'])) {
        $cat_id = (int)($_POST['category_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        $slug = empty($slug) ? slugify($name) : slugify($slug);

        if (empty($name)) {
            $error_message = "Category Name is required.";
        } else {
            try {
                if ($cat_id > 0) {
                    $stmt = $pdo->prepare("UPDATE blog_categories SET name = ?, slug = ? WHERE id = ?");
                    $stmt->execute([$name, $slug, $cat_id]);
                    $success_message = "Category updated successfully.";
                    log_activity('system', 'Updated Blog Category', "ID: $cat_id\nName: $name");
                } else {
                    $stmt = $pdo->prepare("INSERT INTO blog_categories (name, slug) VALUES (?, ?)");
                    $stmt->execute([$name, $slug]);
                    $success_message = "Category added successfully.";
                    log_activity('system', 'Created Blog Category', "Name: $name");
                }
            } catch (PDOException $e) {
                $error_message = "Failed to save category. Check if the slug is unique.";
            }
        }
    }
    // ACTION 2: Delete Category
    elseif (isset($_POST['delete_category'])) {
        $cat_id = (int)$_POST['delete_category_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM blog_categories WHERE id = ?");
            $stmt->execute([$cat_id]);
            $success_message = "Category deleted successfully.";
            log_activity('system', 'Deleted Blog Category', "ID: $cat_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete category: " . $e->getMessage();
        }
    }
    // ACTION 3: Save Tag
    elseif (isset($_POST['save_tag'])) {
        $tag_id = (int)($_POST['tag_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        $slug = empty($slug) ? slugify($name) : slugify($slug);

        if (empty($name)) {
            $error_message = "Tag Name is required.";
        } else {
            try {
                if ($tag_id > 0) {
                    $stmt = $pdo->prepare("UPDATE blog_tags SET name = ?, slug = ? WHERE id = ?");
                    $stmt->execute([$name, $slug, $tag_id]);
                    $success_message = "Tag updated successfully.";
                    log_activity('system', 'Updated Blog Tag', "ID: $tag_id\nName: $name");
                } else {
                    $stmt = $pdo->prepare("INSERT INTO blog_tags (name, slug) VALUES (?, ?)");
                    $stmt->execute([$name, $slug]);
                    $success_message = "Tag added successfully.";
                    log_activity('system', 'Created Blog Tag', "Name: $name");
                }
            } catch (PDOException $e) {
                $error_message = "Failed to save tag. Check if the slug is unique.";
            }
        }
    }
    // ACTION 4: Delete Tag
    elseif (isset($_POST['delete_tag'])) {
        $tag_id = (int)$_POST['delete_tag_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM blog_tags WHERE id = ?");
            $stmt->execute([$tag_id]);
            $success_message = "Tag deleted successfully.";
            log_activity('system', 'Deleted Blog Tag', "ID: $tag_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete tag: " . $e->getMessage();
        }
    }
    // ACTION 5: Delete Blog Post (+ cleanup page_meta SEO)
    elseif (isset($_POST['delete_post'])) {
        $post_id = (int)$_POST['delete_post_id'];
        try {
            $slug_stmt = $pdo->prepare("SELECT slug FROM blog_posts WHERE id = ? LIMIT 1");
            $slug_stmt->execute([$post_id]);
            $old_slug = $slug_stmt->fetchColumn();

            $stmt = $pdo->prepare("DELETE FROM blog_posts WHERE id = ?");
            $stmt->execute([$post_id]);

            if (!empty($old_slug)) {
                $pdo->prepare("DELETE FROM page_meta WHERE page_name = ?")->execute(['blog/' . $old_slug]);
            }

            $success_message = "Blog post deleted successfully.";
            log_activity('system', 'Deleted Blog Post', "ID: $post_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete blog post: " . $e->getMessage();
        }
    }
    admin_prg_redirect('flash_admin_blog', $success_message, $error_message);
}
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

// Fetch lists
$posts_list = [];
$categories_list = [];
$tags_list = [];
$post_tags_mapping = [];
$seo_configured_map = [];

try {
    $posts_list = $pdo->query("
        SELECT p.*, c.name as category_name 
        FROM blog_posts p 
        LEFT JOIN blog_categories c ON p.category_id = c.id 
        ORDER BY p.created_at DESC
    ")->fetchAll();

    $mappings = $pdo->query("
        SELECT pt.post_id, t.name 
        FROM blog_post_tags pt 
        JOIN blog_tags t ON pt.tag_id = t.id
    ")->fetchAll();
    foreach ($mappings as $m) {
        $post_tags_mapping[$m['post_id']][] = $m['name'];
    }

    $seo_rows = $pdo->query("SELECT page_name FROM page_meta WHERE page_name LIKE 'blog/%'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($seo_rows as $sr) {
        $seo_configured_map[$sr] = true;
    }

    $categories_list = $pdo->query("SELECT * FROM blog_categories ORDER BY name ASC")->fetchAll();
    $tags_list = $pdo->query("SELECT * FROM blog_tags ORDER BY name ASC")->fetchAll();
} catch (PDOException $e) {}
$blog_sections = [
    'posts' => ['Blog posts', 'Create, organize and publish stories for your audience.'],
    'categories' => ['Categories', 'Group your publications into clear, useful topics.'],
    'tags' => ['Tags', 'Help readers discover related stories with descriptive labels.'],
];
$blog_totals = ['posts' => count($posts_list), 'categories' => count($categories_list), 'tags' => count($tags_list)];
$published_count = count(array_filter($posts_list, static fn($post) => $post['status'] === 'published'));
$draft_count = count(array_filter($posts_list, static fn($post) => $post['status'] === 'draft'));
$blog_pagination = admin_paginate_items($tab === 'posts' ? $posts_list : ($tab === 'categories' ? $categories_list : $tags_list), 'list_page');
if ($tab === 'posts') $posts_list = $blog_pagination['items'];
elseif ($tab === 'categories') $categories_list = $blog_pagination['items'];
else $tags_list = $blog_pagination['items'];
?>

<main class="settings-page blog-manager">
    <div class="space-y-6">

        <!-- Header Banner Title -->
        <div class="settings-heading flex flex-col sm:flex-row justify-between items-start sm:items-center gap-5">
            <div>
                <span class="mb-2 inline-flex rounded-full border border-[#0066ff]/20 bg-[#0066ff]/5 px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-[#0066ff]">Content management</span>
                <h1 class="font-bold text-[#0a0a0a]"><?php echo h($blog_sections[$tab][0]); ?></h1>
                <p class="text-xs text-slate-500 mt-1"><?php echo h($blog_sections[$tab][1]); ?></p>
            </div>

            <div class="flex items-center gap-2">
                <?php if ($tab === 'posts'): ?>
                    <a href="blog-editor" class="flex items-center gap-2 bg-[#0066ff] hover:bg-[#0052cc] text-white px-5 py-2.5 rounded-full text-xs font-semibold shadow-sm transition-all active-scale">
                        <span class="iconify text-lg" data-icon="solar:pen-new-square-bold"></span> Create post
                    </a>
                <?php elseif ($tab === 'categories'): ?>
                    <button type="button" onclick="openAddCategoryModal()" class="flex items-center gap-2 bg-[#0066ff] hover:bg-[#0052cc] text-white px-5 py-2.5 rounded-full text-xs font-semibold shadow-sm transition-all active-scale cursor-pointer">
                        <span class="iconify text-lg" data-icon="solar:add-circle-bold"></span> Add Category
                    </button>
                <?php else: ?>
                    <button type="button" onclick="openAddTagModal()" class="flex items-center gap-2 bg-[#0066ff] hover:bg-[#0052cc] text-white px-5 py-2.5 rounded-full text-xs font-semibold shadow-sm transition-all active-scale cursor-pointer">
                        <span class="iconify text-lg" data-icon="solar:tag-bold"></span> Add Tag
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($tab === 'posts'): ?>
        <div class="blog-overview" aria-label="Publication overview">
            <?php foreach ([['All posts', $blog_totals['posts'], 'documents'], ['Published', $published_count, 'check-circle'], ['Drafts', $draft_count, 'pen-new-square']] as [$stat_label, $stat_value, $stat_icon]): ?>
                <div class="blog-stat"><span class="blog-stat-icon iconify" data-icon="solar:<?php echo h($stat_icon); ?>-linear" aria-hidden="true"></span><div><p><?php echo h($stat_label); ?></p><strong><?php echo (int)$stat_value; ?></strong></div></div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <!-- System Alerts -->
        <?php if (!empty($error_message)): ?>
            <div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-2xl text-xs flex items-start gap-3">
                <span class="iconify text-lg shrink-0 mt-0.5" data-icon="solar:danger-triangle-bold"></span>
                <span><?php echo h($error_message); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_message)): ?>
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 p-4 rounded-2xl text-xs flex items-start gap-3">
                <span class="iconify text-lg shrink-0 mt-0.5" data-icon="solar:check-circle-bold"></span>
                <span><?php echo h($success_message); ?></span>
            </div>
        <?php endif; ?>
        <!-- Blog uses the main admin sidebar dropdown for navigation. -->
        <div class="min-w-0">
         <!-- TAB 1: BLOG PUBLICATIONS -->
                <?php if ($tab === 'posts'): ?>
                    <div class="blog-panel bg-white border border-slate-200/80 rounded-2xl shadow-sm overflow-hidden text-xs">
                        <div class="blog-panel-heading"><div><h2><?php echo h($blog_sections[$tab][0]); ?></h2><p><?php echo $tab === 'posts' ? 'Manage content, publication status and search visibility.' : 'Keep labels clear and consistent across your publications.'; ?></p></div><span class="blog-total"><?php echo (int)$blog_totals[$tab]; ?> total</span></div>
                        <div class="overflow-x-auto" role="region" aria-label="<?php echo h($blog_sections[$tab][0]); ?> table" tabindex="0">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-[#f8fafc] text-slate-500 border-b border-slate-100 font-bold uppercase tracking-wider text-[10px]">
                                        <th class="p-4">Preview</th>
                                        <th class="p-4">Title &amp; permalink</th>
                                        <th class="p-4">Category</th>
                                        <th class="p-4">Tags</th>
                                        <th class="p-4">Status</th>
                                        <th class="p-4">Date</th>
                                        <th class="p-4 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php if (count($posts_list) > 0): ?>
                                        <?php foreach ($posts_list as $post): ?>
                                            <tr class="hover:bg-slate-50/60 transition-colors">
                                                <td class="p-4">
                                                    <div class="w-16 h-10 rounded-lg overflow-hidden border border-slate-200/60 bg-slate-50 flex items-center justify-center p-0.5">
                                                        <?php if (!empty($post['image'])): ?>
                                                            <img loading="lazy" decoding="async" src="../<?php echo h($post['image']); ?>" alt="<?php echo h($post['title']); ?>" loading="lazy" class="max-h-full max-w-full object-cover rounded-md" onerror="this.style.display='none'">
                                                        <?php else: ?>
                                                            <span class="iconify text-xl text-[#0066ff]" data-icon="solar:gallery-bold"></span>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td class="p-4">
                                                    <a href="blog-editor?id=<?php echo (int)$post['id']; ?>" class="font-bold text-[#0a0a0a] hover:text-[#0066ff] text-sm transition-colors block">
                                                        <?php echo h($post['title']); ?>
                                                    </a>
                                                    <div class="flex items-center gap-2 mt-0.5">
                                                        <span class="text-[10px] text-slate-400 font-mono">/blog/<?php echo h($post['slug']); ?></span>
                                                        <?php if (isset($seo_configured_map['blog/' . $post['slug']])): ?>
                                                            <span class="px-1.5 py-0.2 rounded bg-[#eff6ff] text-[#0066ff] text-[9px] font-bold">SEO</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td class="p-4">
                                                    <span class="bg-slate-100 text-slate-700 px-2.5 py-0.5 rounded-md font-semibold"><?php echo h($post['category_name'] ?: 'Unassigned'); ?></span>
                                                </td>
                                                <td class="p-4 max-w-xs">
                                                    <div class="flex flex-wrap gap-1">
                                                        <?php 
                                                        $mapped = $post_tags_mapping[$post['id']] ?? [];
                                                        if (count($mapped) > 0):
                                                            foreach ($mapped as $tname):
                                                        ?>
                                                            <span class="bg-[#eff6ff] text-[#0066ff] px-1.5 py-0.5 border border-[#0066ff]/15 rounded text-[9px] font-semibold">#<?php echo h($tname); ?></span>
                                                        <?php 
                                                            endforeach;
                                                        else:
                                                            echo '<span class="text-slate-400 text-[10px]">None</span>';
                                                        endif; 
                                                        ?>
                                                    </div>
                                                </td>
                                                <td class="p-4">
                                                    <?php if ($post['status'] === 'published'): ?>
                                                        <span class="bg-emerald-50 text-emerald-700 border border-emerald-200/60 px-2.5 py-0.5 rounded-full text-[10px] font-bold">Published</span>
                                                    <?php else: ?>
                                                        <span class="bg-slate-100 text-slate-600 border border-slate-200 px-2.5 py-0.5 rounded-full text-[10px] font-bold">Draft</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="p-4 text-slate-500 font-light"><?php echo date('M d, Y', strtotime($post['created_at'])); ?></td>
                                                <td class="p-4 text-right">
                                                    <div class="blog-row-actions">
                                                        <a href="../blog/<?php echo h($post['slug']); ?><?php echo $post['status'] !== 'published' ? '?preview=1' : ''; ?>" target="_blank" rel="noopener" class="text-slate-400 hover:text-[#0066ff] transition-colors" title="View Live">
                                                            <span class="iconify text-base" data-icon="solar:eye-bold"></span>
                                                        </a>
                                                        <a href="blog-editor?id=<?php echo (int)$post['id']; ?>" class="text-[#0066ff] hover:text-[#0052cc] p-0.5 transition-colors" title="Edit Post & SEO">
                                                            <span class="iconify text-base" data-icon="solar:pen-bold"></span>
                                                        </a>
                                                        <button type="button" data-label="<?php echo h($post['title']); ?>" onclick="openDeletePostModal(<?php echo (int)$post['id']; ?>, this.dataset.label)" class="text-rose-600 hover:text-rose-800 p-0.5 cursor-pointer transition-colors" title="Delete Post">
                                                            <span class="iconify text-base" data-icon="solar:trash-bin-trash-bold"></span>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="text-center py-12 text-slate-400">
                                                No blog publications created yet. <a href="blog-editor" class="text-[#0066ff] font-semibold hover:underline">Create your first blog post &rarr;</a>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="blog-pagination"><?php admin_render_pagination($blog_pagination); ?></div>
                    </div>
                <?php endif; ?>

                <!-- TAB 2: BLOG CATEGORIES -->
                <?php if ($tab === 'categories'): ?>
                    <div class="blog-panel bg-white border border-slate-200/80 rounded-2xl shadow-sm overflow-hidden text-xs">
                        <div class="blog-panel-heading"><div><h2><?php echo h($blog_sections[$tab][0]); ?></h2><p><?php echo $tab === 'posts' ? 'Manage content, publication status and search visibility.' : 'Keep labels clear and consistent across your publications.'; ?></p></div><span class="blog-total"><?php echo (int)$blog_totals[$tab]; ?> total</span></div>
                        <div class="overflow-x-auto" role="region" aria-label="<?php echo h($blog_sections[$tab][0]); ?> table" tabindex="0">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-[#f8fafc] text-slate-500 border-b border-slate-100 font-bold uppercase tracking-wider text-[10px]">
                                        <th class="p-4">Category ID</th>
                                        <th class="p-4">Category Name</th>
                                        <th class="p-4">Slug</th>
                                        <th class="p-4 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php if (count($categories_list) > 0): ?>
                                        <?php foreach ($categories_list as $cat): ?>
                                            <tr class="hover:bg-slate-50/60 transition-colors">
                                                <td class="p-4 font-semibold text-slate-500">#<?php echo $cat['id']; ?></td>
                                                <td class="p-4 font-bold text-[#0a0a0a]"><?php echo h($cat['name']); ?></td>
                                                <td class="p-4 text-slate-500"><code><?php echo h($cat['slug']); ?></code></td>
                                                <td class="p-4 text-right">
                                                    <div class="blog-row-actions">
                                                        <button type="button" aria-label="Edit category" title="Edit category" onclick='openEditCategoryModal(<?php echo h(json_encode($cat)); ?>)' class="text-[#0066ff] hover:text-[#0052cc] p-0.5 cursor-pointer">
                                                            <span class="iconify text-base" data-icon="solar:pen-bold"></span>
                                                        </button>
                                                        <button type="button" aria-label="Delete category" title="Delete category" data-label="<?php echo h($cat['name']); ?>" onclick="openDeleteCategoryModal(<?php echo (int)$cat['id']; ?>, this.dataset.label)" class="text-rose-600 hover:text-rose-800 p-0.5 cursor-pointer">
                                                            <span class="iconify text-base" data-icon="solar:trash-bin-trash-bold"></span>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center py-10 text-slate-400">No blog categories configured yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="blog-pagination"><?php admin_render_pagination($blog_pagination); ?></div>
                    </div>
                <?php endif; ?>

                <!-- TAB 3: TAGS CLOUD -->
                <?php if ($tab === 'tags'): ?>
                    <div class="blog-panel bg-white border border-slate-200/80 rounded-2xl shadow-sm overflow-hidden text-xs">
                        <div class="blog-panel-heading"><div><h2><?php echo h($blog_sections[$tab][0]); ?></h2><p><?php echo $tab === 'posts' ? 'Manage content, publication status and search visibility.' : 'Keep labels clear and consistent across your publications.'; ?></p></div><span class="blog-total"><?php echo (int)$blog_totals[$tab]; ?> total</span></div>
                        <div class="overflow-x-auto" role="region" aria-label="<?php echo h($blog_sections[$tab][0]); ?> table" tabindex="0">
                            <table class="w-full text-left border-collapse">
                                <thead>
                                    <tr class="bg-[#f8fafc] text-slate-500 border-b border-slate-100 font-bold uppercase tracking-wider text-[10px]">
                                        <th class="p-4">Tag ID</th>
                                        <th class="p-4">Tag name</th>
                                        <th class="p-4">Slug</th>
                                        <th class="p-4 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php if (count($tags_list) > 0): ?>
                                        <?php foreach ($tags_list as $tag): ?>
                                            <tr class="hover:bg-slate-50/60 transition-colors">
                                                <td class="p-4 font-semibold text-slate-500">#<?php echo $tag['id']; ?></td>
                                                <td class="p-4 font-bold text-[#0a0a0a]">#<?php echo h($tag['name']); ?></td>
                                                <td class="p-4 text-slate-500"><code><?php echo h($tag['slug']); ?></code></td>
                                                <td class="p-4 text-right">
                                                    <div class="blog-row-actions">
                                                        <button type="button" aria-label="Edit tag" title="Edit tag" onclick='openEditTagModal(<?php echo h(json_encode($tag)); ?>)' class="text-[#0066ff] hover:text-[#0052cc] p-0.5 cursor-pointer">
                                                            <span class="iconify text-base" data-icon="solar:pen-bold"></span>
                                                        </button>
                                                        <button type="button" aria-label="Delete tag" title="Delete tag" data-label="<?php echo h($tag['name']); ?>" onclick="openDeleteTagModal(<?php echo (int)$tag['id']; ?>, this.dataset.label)" class="text-rose-600 hover:text-rose-800 p-0.5 cursor-pointer">
                                                            <span class="iconify text-base" data-icon="solar:trash-bin-trash-bold"></span>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center py-10 text-slate-400">No blog tags configured yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="blog-pagination"><?php admin_render_pagination($blog_pagination); ?></div>
                    </div>
                <?php endif; ?>

        </div>
    </div>
</main>

<!-- Add/Edit Category Modal -->
<div id="category-modal" role="dialog" aria-modal="true" aria-label="Category details" class="blog-modal fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in text-xs">
    <div class="bg-white border border-slate-200 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 class="font-bold text-[#0a0a0a] text-sm" id="category-modal-title">Add Category</h3>
            <button onclick="closeCategoryModal()" type="button" aria-label="Close dialog" class="text-slate-400 hover:text-slate-700 cursor-pointer">
                <span class="iconify text-lg" data-icon="solar:close-circle-linear"></span>
            </button>
        </div>
        <form action="blog?tab=categories" method="POST" class="p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="save_category" value="1">
            <input type="hidden" name="category_id" id="category-id-input">
            
            <div class="space-y-1.5">
                <label for="category-name" class="block font-bold text-slate-500 uppercase tracking-widest text-[9px]">Category Name *</label>
                <input type="text" name="name" id="category-name" required placeholder="e.g. Web Development" class="w-full px-4 py-2 bg-[#f8fafc] border border-slate-200 rounded-xl outline-none focus:border-[#0066ff] text-[#0a0a0a]">
            </div>
            
            <div class="space-y-1.5">
                <label for="category-slug" class="block font-bold text-slate-500 uppercase tracking-widest text-[9px]">Slug Identifier</label>
                <input type="text" name="slug" id="category-slug" placeholder="e.g. web-development (auto-generated if empty)" class="w-full px-4 py-2 bg-[#f8fafc] border border-slate-200 rounded-xl outline-none focus:border-[#0066ff] text-[#0a0a0a]">
            </div>
            
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeCategoryModal()" class="px-4 py-2 rounded-full border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50 flex-1 transition-all cursor-pointer">Cancel</button>
                <button type="submit" class="bg-[#0066ff] hover:bg-[#0052cc] text-white font-bold py-2 rounded-full flex-1 shadow-md shadow-[#0066ff]/15 cursor-pointer transition-colors">Save Category</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Category Modal -->
<div id="delete-category-modal" role="dialog" aria-modal="true" aria-label="Delete category" class="blog-modal fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in text-xs text-center">
    <div class="bg-white border border-slate-200 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6">
        <button type="button" aria-label="Close dialog" onclick="closeDeleteCategoryModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100">
                <span class="iconify" data-icon="solar:danger-triangle-bold"></span>
            </div>
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-[#0a0a0a]">Delete Category?</h3>
                <p class="text-xs sm:text-sm text-slate-500 font-light leading-relaxed">
                    Are you sure you want to permanently delete category <strong id="delete-category-name" class="font-semibold text-[#0a0a0a]"></strong>? All posts in this category will be unassigned.
                </p>
            </div>
        </div>
        
        <form method="POST" action="blog?tab=categories" class="flex gap-3 pt-2">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="delete_category" value="1">
            <input type="hidden" name="delete_category_id" id="delete-category-id-input">
            
            <button type="button" onclick="closeDeleteCategoryModal()" class="px-4 py-2.5 rounded-full border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50 flex-1 transition-all cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-700 text-white font-bold py-2.5 rounded-full flex-1 shadow-lg shadow-red-600/10 cursor-pointer transition-colors">Yes, Delete</button>
        </form>
    </div>
</div>

<!-- Add/Edit Tag Modal -->
<div id="tag-modal" role="dialog" aria-modal="true" aria-label="Tag details" class="blog-modal fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in text-xs">
    <div class="bg-white border border-slate-200 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 class="font-bold text-[#0a0a0a] text-sm" id="tag-modal-title">Add Tag</h3>
            <button onclick="closeTagModal()" type="button" aria-label="Close dialog" class="text-slate-400 hover:text-slate-700 cursor-pointer">
                <span class="iconify text-lg" data-icon="solar:close-circle-linear"></span>
            </button>
        </div>
        <form action="blog?tab=tags" method="POST" class="p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="save_tag" value="1">
            <input type="hidden" name="tag_id" id="tag-id-input">
            
            <div class="space-y-1.5">
                <label for="tag-name" class="block font-bold text-slate-500 uppercase tracking-widest text-[9px]">Tag Name *</label>
                <input type="text" name="name" id="tag-name" required placeholder="e.g. PHP" class="w-full px-4 py-2 bg-[#f8fafc] border border-slate-200 rounded-xl outline-none focus:border-[#0066ff] text-[#0a0a0a]">
            </div>
            
            <div class="space-y-1.5">
                <label for="tag-slug" class="block font-bold text-slate-500 uppercase tracking-widest text-[9px]">Slug Identifier</label>
                <input type="text" name="slug" id="tag-slug" placeholder="e.g. php (auto-generated if empty)" class="w-full px-4 py-2 bg-[#f8fafc] border border-slate-200 rounded-xl outline-none focus:border-[#0066ff] text-[#0a0a0a]">
            </div>
            
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeTagModal()" class="px-4 py-2 rounded-full border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50 flex-1 transition-all cursor-pointer">Cancel</button>
                <button type="submit" class="bg-[#0066ff] hover:bg-[#0052cc] text-white font-bold py-2 rounded-full flex-1 shadow-md shadow-[#0066ff]/15 cursor-pointer transition-colors">Save Tag</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Tag Modal -->
<div id="delete-tag-modal" role="dialog" aria-modal="true" aria-label="Delete tag" class="blog-modal fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in text-xs text-center">
    <div class="bg-white border border-slate-200 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6">
        <button type="button" aria-label="Close dialog" onclick="closeDeleteTagModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100">
                <span class="iconify" data-icon="solar:danger-triangle-bold"></span>
            </div>
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-[#0a0a0a]">Delete Tag?</h3>
                <p class="text-xs sm:text-sm text-slate-500 font-light leading-relaxed">
                    Are you sure you want to permanently delete tag <strong id="delete-tag-name" class="font-semibold text-[#0a0a0a]"></strong>?
                </p>
            </div>
        </div>
        
        <form method="POST" action="blog?tab=tags" class="flex gap-3 pt-2">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="delete_tag" value="1">
            <input type="hidden" name="delete_tag_id" id="delete-tag-id-input">
            
            <button type="button" onclick="closeDeleteTagModal()" class="px-4 py-2.5 rounded-full border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50 flex-1 transition-all cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-700 text-white font-bold py-2.5 rounded-full flex-1 shadow-lg shadow-red-600/10 cursor-pointer transition-colors">Yes, Delete</button>
        </form>
    </div>
</div>

<!-- Delete Blog Post Modal -->
<div id="delete-post-modal" role="dialog" aria-modal="true" aria-label="Delete post" class="blog-modal fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in text-xs text-center">
    <div class="bg-white border border-slate-200 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6">
        <button type="button" aria-label="Close dialog" onclick="closeDeletePostModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100">
                <span class="iconify" data-icon="solar:danger-triangle-bold"></span>
            </div>
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-[#0a0a0a]">Delete Publication?</h3>
                <p class="text-xs sm:text-sm text-slate-500 font-light leading-relaxed">
                    Are you sure you want to permanently delete publication <strong id="delete-post-title" class="font-semibold text-[#0a0a0a]"></strong>? This cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="blog?tab=posts" class="flex gap-3 pt-2">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="delete_post" value="1">
            <input type="hidden" name="delete_post_id" id="delete-post-id-input">
            
            <button type="button" onclick="closeDeletePostModal()" class="px-4 py-2.5 rounded-full border border-slate-200 text-slate-600 font-semibold hover:bg-slate-50 flex-1 transition-all cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-700 text-white font-bold py-2.5 rounded-full flex-1 shadow-lg shadow-red-600/10 cursor-pointer transition-colors">Yes, Delete</button>
        </form>
    </div>
</div>

<script>
const categoryModal = document.getElementById('category-modal');
const deleteCategoryModal = document.getElementById('delete-category-modal');
const tagModal = document.getElementById('tag-modal');
const deleteTagModal = document.getElementById('delete-tag-modal');
const deletePostModal = document.getElementById('delete-post-modal');

const blogDialogTriggers = new WeakMap();
function showBlogModal(modal) {
    blogDialogTriggers.set(modal, document.activeElement);
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    (modal.querySelector('input:not([type="hidden"])') || modal.querySelector('button'))?.focus();
}
function hideBlogModal(modal) {
    modal.classList.remove('flex');
    modal.classList.add('hidden');
    blogDialogTriggers.get(modal)?.focus();
}
document.querySelectorAll('.blog-modal').forEach(modal => {
    modal.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); hideBlogModal(modal); }
        if (event.key === 'Tab') {
            const fields = Array.from(modal.querySelectorAll('button,input:not([type="hidden"]),a[href]')).filter(el => !el.disabled && el.getClientRects().length);
            const first = fields[0], last = fields[fields.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    });
});

function openAddCategoryModal() {
    document.getElementById('category-modal-title').textContent = 'Add Category';
    document.getElementById('category-id-input').value = '';
    document.getElementById('category-name').value = '';
    document.getElementById('category-slug').value = '';
    showBlogModal(categoryModal);
}
function openEditCategoryModal(item) {
    document.getElementById('category-modal-title').textContent = 'Edit Category';
    document.getElementById('category-id-input').value = item.id;
    document.getElementById('category-name').value = item.name;
    document.getElementById('category-slug').value = item.slug;
    showBlogModal(categoryModal);
}
function closeCategoryModal() {
    hideBlogModal(categoryModal);
}
function openDeleteCategoryModal(id, name) {
    document.getElementById('delete-category-id-input').value = id;
    document.getElementById('delete-category-name').textContent = name;
    showBlogModal(deleteCategoryModal);
}
function closeDeleteCategoryModal() {
    hideBlogModal(deleteCategoryModal);
}

function openAddTagModal() {
    document.getElementById('tag-modal-title').textContent = 'Add Tag';
    document.getElementById('tag-id-input').value = '';
    document.getElementById('tag-name').value = '';
    document.getElementById('tag-slug').value = '';
    showBlogModal(tagModal);
}
function openEditTagModal(item) {
    document.getElementById('tag-modal-title').textContent = 'Edit Tag';
    document.getElementById('tag-id-input').value = item.id;
    document.getElementById('tag-name').value = item.name;
    document.getElementById('tag-slug').value = item.slug;
    showBlogModal(tagModal);
}
function closeTagModal() {
    hideBlogModal(tagModal);
}
function openDeleteTagModal(id, name) {
    document.getElementById('delete-tag-id-input').value = id;
    document.getElementById('delete-tag-name').textContent = name;
    showBlogModal(deleteTagModal);
}
function closeDeleteTagModal() {
    hideBlogModal(deleteTagModal);
}

function openDeletePostModal(id, title) {
    document.getElementById('delete-post-id-input').value = id;
    document.getElementById('delete-post-title').textContent = title;
    showBlogModal(deletePostModal);
}
function closeDeletePostModal() {
    hideBlogModal(deletePostModal);
}

document.addEventListener('click', function(e) {
    if (e.target === categoryModal) closeCategoryModal();
    if (e.target === deleteCategoryModal) closeDeleteCategoryModal();
    if (e.target === tagModal) closeTagModal();
    if (e.target === deleteTagModal) closeDeleteTagModal();
    if (e.target === deletePostModal) closeDeletePostModal();
});
</script>

<?php
include '../assets/php/admin_footer.php';
?>
