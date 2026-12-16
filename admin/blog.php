<?php
/**
 * Dameosai - Admin Blog & Publication Manager
 */
$page_title = "Manage Blog & Insights";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';

$error_message = '';
$success_message = '';

$tab = $_GET['tab'] ?? 'posts';

// Handle Actions (CRUD)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    } 
    
    // ACTION 1: Save Category
    elseif (isset($_POST['save_category'])) {
        $cat_id = (int)($_POST['category_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        
        if (empty($slug)) {
            $slug = slugify($name);
        } else {
            $slug = slugify($slug);
        }
        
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
        
        if (empty($slug)) {
            $slug = slugify($name);
        } else {
            $slug = slugify($slug);
        }
        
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
    
    // ACTION 5: Save Blog Post
    elseif (isset($_POST['save_post'])) {
        $post_id = (int)($_POST['post_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $slug = trim($_POST['slug'] ?? '');
        $summary = trim($_POST['summary'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
        $status = trim($_POST['status'] ?? 'draft');
        $selected_tags = isset($_POST['tags']) ? $_POST['tags'] : [];
        
        if (empty($slug)) {
            $slug = slugify($title);
        } else {
            $slug = slugify($slug);
        }
        
        if (empty($title) || empty($summary) || empty($content)) {
            $error_message = "Title, Summary, and Content fields are required.";
        } else {
            try {
                $pdo->beginTransaction();
                
                // Handle Image Upload
                $image_path = $_POST['existing_image'] ?? null;
                if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['image'];
                    $allowed_types = ['image/jpeg', 'image/png', 'image/webp'];
                    $file_type = mime_content_type($file['tmp_name']);
                    
                    if (in_array($file_type, $allowed_types)) {
                        $upload_dir = '../uploads/blog/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0755, true);
                        }
                        
                        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                        $filename = 'post_' . time() . '_' . rand(100, 999) . '.' . $ext;
                        $dest = $upload_dir . $filename;
                        
                        if (move_uploaded_file($file['tmp_name'], $dest)) {
                            $image_path = 'uploads/blog/' . $filename;
                        }
                    } else {
                        $error_message = "Invalid image file type. Only JPG, PNG, and WEBP formats are accepted.";
                    }
                }
                
                if (empty($error_message)) {
                    if ($post_id > 0) {
                        // Update Post
                        $stmt = $pdo->prepare("
                            UPDATE blog_posts 
                            SET title = ?, slug = ?, summary = ?, content = ?, image = ?, category_id = ?, status = ? 
                            WHERE id = ?
                        ");
                        $stmt->execute([$title, $slug, $summary, $content, $image_path, $category_id, $status, $post_id]);
                        $success_message = "Blog post updated successfully.";
                        log_activity('system', 'Updated Blog Post', "ID: $post_id\nTitle: $title");
                    } else {
                        // Create Post
                        $stmt = $pdo->prepare("
                            INSERT INTO blog_posts (title, slug, summary, content, image, category_id, status) 
                            VALUES (?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([$title, $slug, $summary, $content, $image_path, $category_id, $status]);
                        $post_id = $pdo->lastInsertId();
                        $success_message = "Blog post published / saved successfully.";
                        log_activity('system', 'Created Blog Post', "ID: $post_id\nTitle: $title");
                    }
                    
                    // Sync tags in pivot table
                    $pdo->prepare("DELETE FROM blog_post_tags WHERE post_id = ?")->execute([$post_id]);
                    if (!empty($selected_tags)) {
                        $tag_stmt = $pdo->prepare("INSERT INTO blog_post_tags (post_id, tag_id) VALUES (?, ?)");
                        foreach ($selected_tags as $t_id) {
                            $tag_stmt->execute([$post_id, (int)$t_id]);
                        }
                    }
                    
                    $pdo->commit();
                } else {
                    $pdo->rollBack();
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error_message = "Failed to save blog post. Check if the slug URL is unique. " . $e->getMessage();
            }
        }
    }
    
    // ACTION 6: Delete Blog Post
    elseif (isset($_POST['delete_post'])) {
        $post_id = (int)$_POST['delete_post_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM blog_posts WHERE id = ?");
            $stmt->execute([$post_id]);
            $success_message = "Blog post deleted successfully.";
            log_activity('system', 'Deleted Blog Post', "ID: $post_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete blog post: " . $e->getMessage();
        }
    }
}

// Fetch lists
$posts_list = [];
$categories_list = [];
$tags_list = [];

try {
    // Fetch all posts with category info
    $posts_list = $pdo->query("
        SELECT p.*, c.name as category_name 
        FROM blog_posts p 
        LEFT JOIN blog_categories c ON p.category_id = c.id 
        ORDER BY p.created_at DESC
    ")->fetchAll();
    
    // Get tags mappings per post
    $post_tags_mapping = [];
    $mappings = $pdo->query("
        SELECT pt.post_id, t.name 
        FROM blog_post_tags pt 
        JOIN blog_tags t ON pt.tag_id = t.id
    ")->fetchAll();
    foreach ($mappings as $m) {
        $post_tags_mapping[$m['post_id']][] = $m['name'];
    }

    // Resolve tag IDs per post in a single query to prevent N+1 query loops
    $post_tag_ids_mapping = [];
    $tag_ids_mappings = $pdo->query("
        SELECT post_id, tag_id 
        FROM blog_post_tags
    ")->fetchAll();
    foreach ($tag_ids_mappings as $m) {
        $post_tag_ids_mapping[$m['post_id']][] = (int)$m['tag_id'];
    }

    // Fetch all categories
    $categories_list = $pdo->query("SELECT * FROM blog_categories ORDER BY name ASC")->fetchAll();

    // Fetch all tags
    $tags_list = $pdo->query("SELECT * FROM blog_tags ORDER BY name ASC")->fetchAll();
    
} catch (PDOException $e) {}
?>

<main class="flex-grow p-4 md:p-8 ml-0 transition-all duration-300 min-h-screen text-slate-800 dark:text-slate-200">
    <div class="max-w-7xl mx-auto space-y-6">
        
        <!-- Header banner title -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 pb-4 border-b border-slate-150 dark:border-slate-800">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white">Blog & Insights Manager</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Publish engineering deep dives, write tutorials, set categories, and map search keywords tags.</p>
            </div>
            
            <div class="flex items-center gap-2">
                <?php if ($tab === 'posts'): ?>
                    <button onclick="openAddPostModal()" class="flex items-center gap-2 bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all active-scale cursor-pointer">
                        <span class="iconify text-lg" data-icon="solar:document-text-bold"></span> Add Publication
                    </button>
                <?php elseif ($tab === 'categories'): ?>
                    <button onclick="openAddCategoryModal()" class="flex items-center gap-2 bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all active-scale cursor-pointer">
                        <span class="iconify text-lg" data-icon="solar:add-circle-bold"></span> Add Category
                    </button>
                <?php else: ?>
                    <button onclick="openAddTagModal()" class="flex items-center gap-2 bg-[#0066cc] hover:bg-[#0071e3] text-white px-4 py-2.5 rounded-xl text-xs font-semibold shadow-sm transition-all active-scale cursor-pointer">
                        <span class="iconify text-lg" data-icon="solar:tag-bold"></span> Add Tag
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- System Alerts -->
        <?php if (!empty($error_message)): ?>
            <div class="bg-red-50 dark:bg-red-950/20 border border-red-100 dark:border-red-900/50 text-red-650 dark:text-red-400 p-4 rounded-xl text-xs flex items-start gap-3">
                <span class="iconify text-lg shrink-0 mt-0.5" data-icon="solar:danger-bold"></span>
                <span><?php echo h($error_message); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_message)): ?>
            <div class="bg-emerald-50 dark:bg-emerald-950/20 border border-emerald-100 dark:border-emerald-900/50 text-emerald-650 dark:text-emerald-450 p-4 rounded-xl text-xs flex items-start gap-3">
                <span class="iconify text-lg shrink-0 mt-0.5" data-icon="solar:check-circle-bold"></span>
                <span><?php echo h($success_message); ?></span>
            </div>
        <?php endif; ?>

        <!-- Horizontal tabs bar -->
        <div class="flex border-b border-slate-200 dark:border-slate-850 gap-2 pb-px mb-6">
            <a href="blog?tab=posts" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors <?php echo $tab === 'posts' ? 'border-[#0066cc] text-[#0066cc] dark:border-[#2997ff] dark:text-[#2997ff]' : 'border-transparent text-slate-450 dark:text-slate-550 hover:text-slate-800 dark:hover:text-slate-350' ?>">Publications</a>
            <a href="blog?tab=categories" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors <?php echo $tab === 'categories' ? 'border-[#0066cc] text-[#0066cc] dark:border-[#2997ff] dark:text-[#2997ff]' : 'border-transparent text-slate-450 dark:text-slate-550 hover:text-slate-800 dark:hover:text-slate-350' ?>">Categories</a>
            <a href="blog?tab=tags" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors <?php echo $tab === 'tags' ? 'border-[#0066cc] text-[#0066cc] dark:border-[#2997ff] dark:text-[#2997ff]' : 'border-transparent text-slate-450 dark:text-slate-550 hover:text-slate-800 dark:hover:text-slate-350' ?>">Tags Cloud</a>
        </div>

        <!-- TAB 1: BLOG PUBLICATIONS -->
        <?php if ($tab === 'posts'): ?>
            <div class="bg-white dark:bg-[#151D30] border border-slate-200/60 dark:border-slate-800/80 rounded-2xl shadow-sm overflow-hidden text-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 dark:bg-slate-900/60 text-slate-500 dark:text-slate-450 border-b border-slate-100 dark:border-slate-800 font-bold uppercase tracking-wider text-[10px]">
                                <th class="p-4">Featured Image</th>
                                <th class="p-4">Post Title</th>
                                <th class="p-4">Category</th>
                                <th class="p-4">Tags mapped</th>
                                <th class="p-4">Publish Status</th>
                                <th class="p-4">Date Created</th>
                                <th class="p-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <?php if (count($posts_list) > 0): ?>
                                <?php foreach ($posts_list as $post): ?>
                                    <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-900/20 transition-colors">
                                        <td class="p-4">
                                            <div class="w-16 h-10 rounded-lg overflow-hidden border border-slate-200/40 dark:border-slate-800/40 bg-slate-50 flex items-center justify-center p-0.5">
                                                <img src="../<?php echo h($post['image'] ?: 'assets/images/project_saas.png'); ?>" class="max-h-full max-w-full object-cover rounded-md" onerror="this.src='../assets/images/project_saas.png'">
                                            </div>
                                        </td>
                                        <td class="p-4">
                                            <div class="font-bold text-slate-900 dark:text-white text-sm"><?php echo h($post['title']); ?></div>
                                            <div class="text-[10px] text-slate-400 mt-0.5">/blog-detail?slug=<?php echo h($post['slug']); ?></div>
                                        </td>
                                        <td class="p-4">
                                            <span class="bg-slate-100 dark:bg-zinc-800 text-slate-655 dark:text-slate-450 px-2 py-0.5 rounded-md font-semibold"><?php echo h($post['category_name'] ?: 'Unassigned'); ?></span>
                                        </td>
                                        <td class="p-4 max-w-xs">
                                            <div class="flex flex-wrap gap-1">
                                                <?php 
                                                $mapped = $post_tags_mapping[$post['id']] ?? [];
                                                if (count($mapped) > 0):
                                                    foreach ($mapped as $tname):
                                                ?>
                                                    <span class="bg-indigo-50 dark:bg-indigo-950/20 text-indigo-650 dark:text-indigo-400 px-1.5 py-0.2 border border-indigo-100/40 rounded text-[9px]">#<?php echo h($tname); ?></span>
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
                                                <span class="bg-emerald-50 dark:bg-emerald-950/20 text-emerald-650 dark:text-emerald-400 border border-emerald-100/30 px-2.5 py-0.5 rounded-full text-[10px] font-bold">Published</span>
                                            <?php else: ?>
                                                <span class="bg-slate-100 dark:bg-zinc-800 text-slate-500 dark:text-slate-450 border border-slate-200/30 px-2.5 py-0.5 rounded-full text-[10px] font-bold">Draft</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="p-4 text-slate-450 font-light"><?php echo date('M d, Y', strtotime($post['created_at'])); ?></td>
                                        <td class="p-4 text-right">
                                            <div class="flex items-center justify-end gap-3">
                                                <!-- Open button -->
                                                <a href="../blog-detail?slug=<?php echo h($post['slug']); ?>" target="_blank" class="text-slate-400 hover:text-[#0066cc]" title="View Live">
                                                    <span class="iconify text-base" data-icon="solar:eye-bold"></span>
                                                </a>
                                                <!-- Edit button -->
                                                <?php 
                                                // Retrieve tag IDs from local pre-fetched array
                                                $linked_tags = $post_tag_ids_mapping[$post['id']] ?? [];
                                                $post_with_tags = array_merge($post, ['tags' => $linked_tags]);
                                                ?>
                                                <button onclick='openEditPostModal(<?php echo json_encode($post_with_tags); ?>)' class="text-indigo-650 hover:text-indigo-900 dark:text-violet-400 dark:hover:text-violet-300 p-0.5 cursor-pointer" title="Edit Post">
                                                    <span class="iconify text-base" data-icon="solar:pen-bold"></span>
                                                </button>
                                                <!-- Delete button -->
                                                <button onclick="openDeletePostModal(<?php echo $post['id']; ?>, '<?php echo h(addslashes($post['title'])); ?>')" class="text-rose-600 hover:text-rose-900 p-0.5 cursor-pointer" title="Delete Post">
                                                    <span class="iconify text-base" data-icon="solar:trash-bin-trash-bold"></span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center py-10 text-slate-400">No blog publications published yet.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- TAB 2: BLOG CATEGORIES -->
        <?php if ($tab === 'categories'): ?>
            <div class="bg-white dark:bg-[#151D30] border border-slate-200/60 dark:border-slate-800/80 rounded-2xl shadow-sm overflow-hidden text-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 dark:bg-slate-900/60 text-slate-500 dark:text-slate-450 border-b border-slate-100 dark:border-slate-800 font-bold uppercase tracking-wider text-[10px]">
                                <th class="p-4">Category ID</th>
                                <th class="p-4">Category Name</th>
                                <th class="p-4">Slug Identifier</th>
                                <th class="p-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <?php if (count($categories_list) > 0): ?>
                                <?php foreach ($categories_list as $cat): ?>
                                    <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-900/20 transition-colors">
                                        <td class="p-4 font-semibold text-slate-450">#<?php echo $cat['id']; ?></td>
                                        <td class="p-4 font-bold text-slate-900 dark:text-white"><?php echo h($cat['name']); ?></td>
                                        <td class="p-4 text-slate-450"><code><?php echo h($cat['slug']); ?></code></td>
                                        <td class="p-4 text-right">
                                            <div class="flex items-center justify-end gap-3">
                                                <button onclick='openEditCategoryModal(<?php echo json_encode($cat); ?>)' class="text-indigo-650 hover:text-indigo-900 dark:text-violet-400 dark:hover:text-violet-300 p-0.5 cursor-pointer">
                                                    <span class="iconify text-base" data-icon="solar:pen-bold"></span>
                                                </button>
                                                <button onclick="openDeleteCategoryModal(<?php echo $cat['id']; ?>, '<?php echo h(addslashes($cat['name'])); ?>')" class="text-rose-600 hover:text-rose-900 p-0.5 cursor-pointer">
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
            </div>
        <?php endif; ?>

        <!-- TAB 3: TAGS CLOUD -->
        <?php if ($tab === 'tags'): ?>
            <div class="bg-white dark:bg-[#151D30] border border-slate-200/60 dark:border-slate-800/80 rounded-2xl shadow-sm overflow-hidden text-xs">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 dark:bg-slate-900/60 text-slate-500 dark:text-slate-455 border-b border-slate-100 dark:border-slate-800 font-bold uppercase tracking-wider text-[10px]">
                                <th class="p-4">Tag ID</th>
                                <th class="p-4">Tag Label Name</th>
                                <th class="p-4">Slug URL tag</th>
                                <th class="p-4 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <?php if (count($tags_list) > 0): ?>
                                <?php foreach ($tags_list as $tag): ?>
                                    <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-900/20 transition-colors">
                                        <td class="p-4 font-semibold text-slate-450">#<?php echo $tag['id']; ?></td>
                                        <td class="p-4 font-bold text-slate-900 dark:text-white">#<?php echo h($tag['name']); ?></td>
                                        <td class="p-4 text-slate-450"><code><?php echo h($tag['slug']); ?></code></td>
                                        <td class="p-4 text-right">
                                            <div class="flex items-center justify-end gap-3">
                                                <button onclick='openEditTagModal(<?php echo json_encode($tag); ?>)' class="text-indigo-650 hover:text-indigo-900 dark:text-violet-400 dark:hover:text-violet-300 p-0.5 cursor-pointer">
                                                    <span class="iconify text-base" data-icon="solar:pen-bold"></span>
                                                </button>
                                                <button onclick="openDeleteTagModal(<?php echo $tag['id']; ?>, '<?php echo h(addslashes($tag['name'])); ?>')" class="text-rose-600 hover:text-rose-900 p-0.5 cursor-pointer">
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
            </div>
        <?php endif; ?>
        
    </div>
</main>

<!-- ==================== MODALS CONFIGURATIONS ==================== -->

<!-- Add/Edit Category Modal -->
<div id="category-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in text-xs">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="font-bold text-slate-900 dark:text-white text-sm" id="category-modal-title">Add Category</h3>
            <button onclick="closeCategoryModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-lg" data-icon="material-symbols:close"></span>
            </button>
        </div>
        <form action="" method="POST" class="p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="save_category" value="1">
            <input type="hidden" name="category_id" id="category-id-input">
            
            <div class="space-y-1.5">
                <label for="category-name" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Category Name *</label>
                <input type="text" name="name" id="category-name" required placeholder="e.g. Web Development" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="category-slug" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Slug Identifier</label>
                <input type="text" name="slug" id="category-slug" placeholder="e.g. web-development (auto-generated if empty)" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeCategoryModal()" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 rounded-xl flex-1 shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors">Save Category</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Category Modal -->
<div id="delete-category-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in text-xs text-center">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6">
        <button type="button" onclick="closeDeleteCategoryModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Category?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete category <strong id="delete-category-name" class="font-semibold text-slate-900 dark:text-white"></strong>? All posts in this category will be unassigned.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" class="flex gap-3 pt-2">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="delete_category" value="1">
            <input type="hidden" name="delete_category_id" id="delete-category-id-input">
            
            <button type="button" onclick="closeDeleteCategoryModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-2.5 rounded-xl flex-1 shadow-lg shadow-red-600/10 cursor-pointer transition-colors">Yes, Delete</button>
        </form>
    </div>
</div>

<!-- Add/Edit Tag Modal -->
<div id="tag-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in text-xs">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="font-bold text-slate-900 dark:text-white text-sm" id="tag-modal-title">Add Tag</h3>
            <button onclick="closeTagModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-lg" data-icon="material-symbols:close"></span>
            </button>
        </div>
        <form action="" method="POST" class="p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="save_tag" value="1">
            <input type="hidden" name="tag_id" id="tag-id-input">
            
            <div class="space-y-1.5">
                <label for="tag-name" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Tag Name *</label>
                <input type="text" name="name" id="tag-name" required placeholder="e.g. PHP" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="tag-slug" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Slug Identifier</label>
                <input type="text" name="slug" id="tag-slug" placeholder="e.g. php (auto-generated if empty)" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeTagModal()" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 rounded-xl flex-1 shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors">Save Tag</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Tag Modal -->
<div id="delete-tag-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in text-xs text-center">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6">
        <button type="button" onclick="closeDeleteTagModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Tag?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete tag <strong id="delete-tag-name" class="font-semibold text-slate-900 dark:text-white"></strong>?
                </p>
            </div>
        </div>
        
        <form method="POST" action="" class="flex gap-3 pt-2">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="delete_tag" value="1">
            <input type="hidden" name="delete_tag_id" id="delete-tag-id-input">
            
            <button type="button" onclick="closeDeleteTagModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-2.5 rounded-xl flex-1 shadow-lg shadow-red-600/10 cursor-pointer transition-colors">Yes, Delete</button>
        </form>
    </div>
</div>

<!-- Add/Edit Blog Publication Modal -->
<div id="post-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in text-xs">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-3xl w-full max-w-2xl shadow-2xl relative overflow-hidden flex flex-col max-h-[90vh]">
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="font-bold text-slate-900 dark:text-white text-sm" id="post-modal-title">Add Publication</h3>
            <button onclick="closePostModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-lg" data-icon="material-symbols:close"></span>
            </button>
        </div>
        
        <form action="" method="POST" enctype="multipart/form-data" class="flex-grow overflow-y-auto p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="save_post" value="1">
            <input type="hidden" name="post_id" id="post-id-input">
            <input type="hidden" name="existing_image" id="post-existing-image">
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label for="post-title" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Post Title *</label>
                    <input type="text" name="title" id="post-title" required placeholder="e.g. Defending PHP Scripts" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
                </div>
                
                <div class="space-y-1.5">
                    <label for="post-slug" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Slug Identifier URL</label>
                    <input type="text" name="slug" id="post-slug" placeholder="e.g. defending-php-scripts (auto-generated if empty)" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label for="post-category" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Category Placement</label>
                    <select name="category_id" id="post-category" class="w-full px-3 py-2 bg-[#fafafc] dark:bg-[#2a2a2c] border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white font-semibold">
                        <option value="">-- Select Category --</option>
                        <?php foreach ($categories_list as $cat): ?>
                            <option value="<?php echo $cat['id']; ?>"><?php echo h($cat['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="space-y-1.5">
                    <label for="post-status" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Status</label>
                    <select name="status" id="post-status" class="w-full px-3 py-2 bg-[#fafafc] dark:bg-[#2a2a2c] border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white font-semibold">
                        <option value="draft">Draft / Hidden</option>
                        <option value="published">Published / Live</option>
                    </select>
                </div>
            </div>

            <div class="space-y-1.5">
                <label for="post-image" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Featured Header Image</label>
                <div class="flex items-center gap-4">
                    <div class="w-16 h-10 border border-slate-200/50 dark:border-slate-800/50 rounded-lg overflow-hidden bg-slate-50 flex items-center justify-center p-0.5" id="post-image-preview-container">
                        <img src="" id="post-image-preview" class="max-h-full max-w-full object-cover">
                    </div>
                    <input type="file" id="post-image" name="image" accept="image/*" class="w-full text-slate-450 file:mr-4 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[10px] file:font-semibold file:bg-indigo-50 dark:file:bg-violet-950/20 file:text-indigo-650 dark:file:text-violet-400 cursor-pointer">
                </div>
            </div>

            <div class="space-y-1.5">
                <label for="post-summary" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Summary (SEO Snippet & List View Description) *</label>
                <textarea name="summary" id="post-summary" required rows="2" placeholder="Write a short summary or excerpt..." class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white"></textarea>
            </div>

            <div class="space-y-1.5">
                <label for="post-content" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Publication Body Content (HTML Supported) *</label>
                <textarea name="content" id="post-content" required rows="8" placeholder="<p>Write your detailed content here...</p>" class="w-full px-4 py-3 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white font-mono"></textarea>
                <p class="text-[9px] text-slate-400 font-light mt-0.5">Use HTML tags such as <code>&lt;p&gt;</code>, <code>&lt;h3&gt;</code>, <code>&lt;strong&gt;</code>, <code>&lt;pre&gt;&lt;code&gt;</code> to format layout properly.</p>
            </div>

            <div class="space-y-1.5">
                <label class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Map Tag Keywords</label>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 p-3 border border-slate-200 dark:border-slate-800 rounded-xl bg-slate-50/50 dark:bg-slate-900/10 max-h-32 overflow-y-auto">
                    <?php foreach ($tags_list as $tg): ?>
                        <label class="flex items-center gap-1.5 cursor-pointer text-slate-700 dark:text-slate-350">
                            <input type="checkbox" name="tags[]" value="<?php echo $tg['id']; ?>" class="post-tag-checkbox w-4 h-4 rounded text-indigo-600 focus:ring-0">
                            <span>#<?php echo h($tg['name']); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="flex gap-3 pt-2 pb-4">
                <button type="button" onclick="closePostModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 rounded-xl flex-1 shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors">Publish Publication</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Blog Post Modal -->
<div id="delete-post-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in text-xs text-center">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6">
        <button type="button" onclick="closeDeletePostModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Publication?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete publication <strong id="delete-post-title" class="font-semibold text-slate-900 dark:text-white"></strong>? This cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" class="flex gap-3 pt-2">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="delete_post" value="1">
            <input type="hidden" name="delete_post_id" id="delete-post-id-input">
            
            <button type="button" onclick="closeDeletePostModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-2.5 rounded-xl flex-1 shadow-lg shadow-red-600/10 cursor-pointer transition-colors">Yes, Delete</button>
        </form>
    </div>
</div>

<script>
// Category Modals Trigger
const categoryModal = document.getElementById('category-modal');
const deleteCategoryModal = document.getElementById('delete-category-modal');

function openAddCategoryModal() {
    document.getElementById('category-modal-title').textContent = 'Add Category';
    document.getElementById('category-id-input').value = '';
    document.getElementById('category-name').value = '';
    document.getElementById('category-slug').value = '';
    categoryModal.classList.remove('hidden');
    categoryModal.classList.add('flex');
}
function openEditCategoryModal(item) {
    document.getElementById('category-modal-title').textContent = 'Edit Category';
    document.getElementById('category-id-input').value = item.id;
    document.getElementById('category-name').value = item.name;
    document.getElementById('category-slug').value = item.slug;
    categoryModal.classList.remove('hidden');
    categoryModal.classList.add('flex');
}
function closeCategoryModal() {
    categoryModal.classList.remove('flex');
    categoryModal.classList.add('hidden');
}
function openDeleteCategoryModal(id, name) {
    document.getElementById('delete-category-id-input').value = id;
    document.getElementById('delete-category-name').textContent = name;
    deleteCategoryModal.classList.remove('hidden');
    deleteCategoryModal.classList.add('flex');
}
function closeDeleteCategoryModal() {
    deleteCategoryModal.classList.remove('flex');
    deleteCategoryModal.classList.add('hidden');
}

// Tags Modals Trigger
const tagModal = document.getElementById('tag-modal');
const deleteTagModal = document.getElementById('delete-tag-modal');

function openAddTagModal() {
    document.getElementById('tag-modal-title').textContent = 'Add Tag';
    document.getElementById('tag-id-input').value = '';
    document.getElementById('tag-name').value = '';
    document.getElementById('tag-slug').value = '';
    tagModal.classList.remove('hidden');
    tagModal.classList.add('flex');
}
function openEditTagModal(item) {
    document.getElementById('tag-modal-title').textContent = 'Edit Tag';
    document.getElementById('tag-id-input').value = item.id;
    document.getElementById('tag-name').value = item.name;
    document.getElementById('tag-slug').value = item.slug;
    tagModal.classList.remove('hidden');
    tagModal.classList.add('flex');
}
function closeTagModal() {
    tagModal.classList.remove('flex');
    tagModal.classList.add('hidden');
}
function openDeleteTagModal(id, name) {
    document.getElementById('delete-tag-id-input').value = id;
    document.getElementById('delete-tag-name').textContent = name;
    deleteTagModal.classList.remove('hidden');
    deleteTagModal.classList.add('flex');
}
function closeDeleteTagModal() {
    deleteTagModal.classList.remove('flex');
    deleteTagModal.classList.add('hidden');
}

// Blog Posts Modals Trigger
const postModal = document.getElementById('post-modal');
const deletePostModal = document.getElementById('delete-post-modal');

function openAddPostModal() {
    document.getElementById('post-modal-title').textContent = 'Add Publication';
    document.getElementById('post-id-input').value = '';
    document.getElementById('post-title').value = '';
    document.getElementById('post-slug').value = '';
    document.getElementById('post-category').value = '';
    document.getElementById('post-status').value = 'draft';
    document.getElementById('post-summary').value = '';
    document.getElementById('post-content').value = '';
    document.getElementById('post-existing-image').value = '';
    
    // Clear tags
    const checkboxes = document.querySelectorAll('.post-tag-checkbox');
    checkboxes.forEach(cb => cb.checked = false);
    
    // Image preview
    document.getElementById('post-image-preview').src = '';
    document.getElementById('post-image-preview-container').style.display = 'none';
    
    postModal.classList.remove('hidden');
    postModal.classList.add('flex');
}

function openEditPostModal(item) {
    document.getElementById('post-modal-title').textContent = 'Edit Publication';
    document.getElementById('post-id-input').value = item.id;
    document.getElementById('post-title').value = item.title;
    document.getElementById('post-slug').value = item.slug;
    document.getElementById('post-category').value = item.category_id || '';
    document.getElementById('post-status').value = item.status;
    document.getElementById('post-summary').value = item.summary;
    document.getElementById('post-content').value = item.content;
    document.getElementById('post-existing-image').value = item.image || '';
    
    // Select tags checkboxes
    const checkboxes = document.querySelectorAll('.post-tag-checkbox');
    checkboxes.forEach(cb => {
        cb.checked = item.tags && item.tags.includes(parseInt(cb.value));
    });
    
    // Image preview
    if (item.image) {
        document.getElementById('post-image-preview').src = '../' + item.image;
        document.getElementById('post-image-preview-container').style.display = 'flex';
    } else {
        document.getElementById('post-image-preview').src = '';
        document.getElementById('post-image-preview-container').style.display = 'none';
    }
    
    postModal.classList.remove('hidden');
    postModal.classList.add('flex');
}

function closePostModal() {
    postModal.classList.remove('flex');
    postModal.classList.add('hidden');
}

function openDeletePostModal(id, title) {
    document.getElementById('delete-post-id-input').value = id;
    document.getElementById('delete-post-title').textContent = title;
    deletePostModal.classList.remove('hidden');
    deletePostModal.classList.add('flex');
}
function closeDeletePostModal() {
    deletePostModal.classList.remove('flex');
    deletePostModal.classList.add('hidden');
}

// Close modals when clicking overlay backdrop
document.addEventListener('click', function(e) {
    if (e.target === categoryModal) closeCategoryModal();
    if (e.target === deleteCategoryModal) closeDeleteCategoryModal();
    if (e.target === tagModal) closeTagModal();
    if (e.target === deleteTagModal) closeDeleteTagModal();
    if (e.target === postModal) closePostModal();
    if (e.target === deletePostModal) closeDeletePostModal();
});
</script>

<?php
include '../assets/php/admin_footer.php';
?>
