<?php
/**
 * Dameosai - WordPress-Style Blog Creation & SEO Editor
 */
require_once dirname(__DIR__) . '/db/config.php';
require_admin();

function sanitize_blog_content(string $html): string
{
    $allowed_tags = '<p><br><h2><h3><h4><ul><ol><li><strong><b><em><i><u><blockquote><pre><code><a><img><hr>';
    $html = strip_tags($html, $allowed_tags);
    $html = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? '';
    $html = preg_replace('/\s+(href|src)\s*=\s*(["\'])\s*(?:javascript|data):.*?\2/i', '', $html) ?? '';
    return $html;
}

// Handle AJAX Quick-Add (Category & Tag) before rendering HTML
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json; charset=utf-8');
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'Security token validation failed.']);
        exit;
    }

    $action = $_POST['ajax_action'];
    if ($action === 'add_category') {
        $name = trim($_POST['name'] ?? '');
        $slug = slugify($name);
        if (empty($name)) {
            echo json_encode(['success' => false, 'message' => 'Category name is required.']);
            exit;
        }
        try {
            $check = $pdo->prepare("SELECT id, name, slug FROM blog_categories WHERE slug = ? LIMIT 1");
            $check->execute([$slug]);
            $existing = $check->fetch();
            if ($existing) {
                echo json_encode(['success' => true, 'id' => (int)$existing['id'], 'name' => $existing['name'], 'slug' => $existing['slug']]);
                exit;
            }
            $ins = $pdo->prepare("INSERT INTO blog_categories (name, slug) VALUES (?, ?)");
            $ins->execute([$name, $slug]);
            $new_id = (int)$pdo->lastInsertId();
            log_activity('system', 'Created Blog Category (Quick Add)', "Name: $name");
            echo json_encode(['success' => true, 'id' => $new_id, 'name' => $name, 'slug' => $slug]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Could not add category.']);
        }
        exit;
    }

    if ($action === 'add_tag') {
        $name = trim($_POST['name'] ?? '');
        $slug = slugify($name);
        if (empty($name)) {
            echo json_encode(['success' => false, 'message' => 'Tag name is required.']);
            exit;
        }
        try {
            $check = $pdo->prepare("SELECT id, name, slug FROM blog_tags WHERE slug = ? LIMIT 1");
            $check->execute([$slug]);
            $existing = $check->fetch();
            if ($existing) {
                echo json_encode(['success' => true, 'id' => (int)$existing['id'], 'name' => $existing['name'], 'slug' => $existing['slug']]);
                exit;
            }
            $ins = $pdo->prepare("INSERT INTO blog_tags (name, slug) VALUES (?, ?)");
            $ins->execute([$name, $slug]);
            $new_id = (int)$pdo->lastInsertId();
            log_activity('system', 'Created Blog Tag (Quick Add)', "Name: $name");
            echo json_encode(['success' => true, 'id' => $new_id, 'name' => $name, 'slug' => $slug]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Could not add tag.']);
        }
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unsupported action.']);
    exit;
}

$post_id = (int)($_GET['id'] ?? $_POST['post_id'] ?? 0);
$error_message = '';
$success_message = isset($_GET['saved']) ? 'Publication and SEO settings saved successfully.' : '';

// Handle Save / Publish Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_post'])) {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    } else {
        $title = trim($_POST['title'] ?? '');
        $raw_slug = trim($_POST['slug'] ?? '');
        $slug = empty($raw_slug) ? slugify($title) : slugify($raw_slug);
        $content = sanitize_blog_content(trim($_POST['content'] ?? ''));
        $summary = trim($_POST['summary'] ?? '');
        if (empty($summary) && !empty($content)) {
            $plain = trim(preg_replace('/\s+/', ' ', strip_tags($content)));
            $summary = mb_substr($plain, 0, 160);
        }
        $category_id = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
        $status = ($_POST['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        $selected_tags = isset($_POST['tags']) && is_array($_POST['tags']) ? $_POST['tags'] : [];

        // SEO Fields
        $seo_title = trim($_POST['seo_title'] ?? '');
        $seo_description = trim($_POST['seo_description'] ?? '');
        $seo_keywords = trim($_POST['seo_keywords'] ?? '');
        $allowed_robots = ['index, follow', 'noindex, follow', 'index, nofollow', 'noindex, nofollow'];
        $seo_robots = trim($_POST['seo_robots'] ?? 'index, follow');
        if (!in_array($seo_robots, $allowed_robots, true)) {
            $seo_robots = 'index, follow';
        }

        if (empty($title) || empty($content)) {
            $error_message = "Post Title and Content are required.";
        } else {
            try {
                // Ensure unique slug
                $base_slug = $slug ?: 'post-' . time();
                $candidate_slug = $base_slug;
                $suffix = 2;
                while (true) {
                    $dup_stmt = $pdo->prepare("SELECT id FROM blog_posts WHERE slug = ? AND id != ? LIMIT 1");
                    $dup_stmt->execute([$candidate_slug, $post_id]);
                    if (!$dup_stmt->fetch()) {
                        $slug = $candidate_slug;
                        break;
                    }
                    $candidate_slug = $base_slug . '-' . $suffix;
                    $suffix++;
                }

                // Image Handling
                $image_path = ($_POST['remove_image'] ?? '0') === '1' ? null : (trim($_POST['existing_image'] ?? '') ?: null);
                if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['image'];
                    $allowed_mimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
                    $file_type = mime_content_type($file['tmp_name']);

                    if (isset($allowed_mimes[$file_type]) && (int)$file['size'] <= 5 * 1024 * 1024) {
                        $upload_dir = '../uploads/blog/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0755, true);
                        }
                        $ext = $allowed_mimes[$file_type];
                        $filename = 'post_' . bin2hex(random_bytes(12)) . '.' . $ext;
                        if (move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
                            $image_path = 'uploads/blog/' . $filename;
                        }
                    } else {
                        $error_message = "Invalid featured image. Use JPG, PNG, WEBP, or GIF files up to 5 MB.";
                    }
                }

                if (empty($error_message)) {
                    $old_slug = null;
                    if ($post_id > 0) {
                        $os_stmt = $pdo->prepare("SELECT slug FROM blog_posts WHERE id = ? LIMIT 1");
                        $os_stmt->execute([$post_id]);
                        $old_slug = $os_stmt->fetchColumn();
                    }

                    $pdo->beginTransaction();

                    if ($post_id > 0) {
                        $stmt = $pdo->prepare("
                            UPDATE blog_posts 
                            SET title = ?, slug = ?, summary = ?, content = ?, image = ?, category_id = ?, status = ? 
                            WHERE id = ?
                        ");
                        $stmt->execute([$title, $slug, $summary, $content, $image_path, $category_id, $status, $post_id]);
                        log_activity('system', 'Updated Blog Post', "ID: $post_id\nTitle: $title\nSlug: $slug");
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO blog_posts (title, slug, summary, content, image, category_id, status) 
                            VALUES (?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([$title, $slug, $summary, $content, $image_path, $category_id, $status]);
                        $post_id = (int)$pdo->lastInsertId();
                        log_activity('system', 'Created Blog Post', "ID: $post_id\nTitle: $title\nSlug: $slug");
                    }

                    // Sync Tags
                    $pdo->prepare("DELETE FROM blog_post_tags WHERE post_id = ?")->execute([$post_id]);
                    if (!empty($selected_tags)) {
                        $tag_stmt = $pdo->prepare("INSERT INTO blog_post_tags (post_id, tag_id) VALUES (?, ?)");
                        foreach ($selected_tags as $t_id) {
                            $tag_stmt->execute([$post_id, (int)$t_id]);
                        }
                    }

                    // Clean up old page_meta key if slug changed
                    if (!empty($old_slug) && $old_slug !== $slug) {
                        $pdo->prepare("DELETE FROM page_meta WHERE page_name = ?")->execute(['blog/' . $old_slug]);
                    }

                    // Save per-post SEO into page_meta ('blog/' . $slug)
                    $meta_page_key = 'blog/' . $slug;
                    $final_seo_title = $seo_title !== '' ? $seo_title : $title;
                    $final_seo_desc = $seo_description !== '' ? $seo_description : mb_substr(trim(strip_tags($summary)), 0, 160);
                    $seo_stmt = $pdo->prepare("
                        INSERT INTO page_meta (page_name, title, keywords, description, robots)
                        VALUES (?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE title = ?, keywords = ?, description = ?, robots = ?
                    ");
                    $seo_stmt->execute([
                        $meta_page_key, $final_seo_title, $seo_keywords, $final_seo_desc, $seo_robots,
                        $final_seo_title, $seo_keywords, $final_seo_desc, $seo_robots
                    ]);

                    $pdo->commit();
                    header("Location: blog-editor?id=" . $post_id . "&saved=1");
                    exit;
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error_message = "Failed to save blog post: " . $e->getMessage();
            }
        }
    }
}

// Load Existing Post & SEO Metadata for Edit Mode
$post = null;
$selected_tag_ids = [];
$seo_meta = ['title' => '', 'description' => '', 'keywords' => '', 'robots' => 'index, follow'];
$categories_list = [];
$tags_list = [];

try {
    $categories_list = $pdo->query("SELECT * FROM blog_categories ORDER BY name ASC")->fetchAll();
    $tags_list = $pdo->query("SELECT * FROM blog_tags ORDER BY name ASC")->fetchAll();

    if ($post_id > 0) {
        $p_stmt = $pdo->prepare("SELECT * FROM blog_posts WHERE id = ? LIMIT 1");
        $p_stmt->execute([$post_id]);
        $post = $p_stmt->fetch();

        if ($post) {
            $t_stmt = $pdo->prepare("SELECT tag_id FROM blog_post_tags WHERE post_id = ?");
            $t_stmt->execute([$post_id]);
            $selected_tag_ids = array_map('intval', $t_stmt->fetchAll(PDO::FETCH_COLUMN));

            $m_stmt = $pdo->prepare("SELECT * FROM page_meta WHERE page_name = ? LIMIT 1");
            $m_stmt->execute(['blog/' . $post['slug']]);
            $found_meta = $m_stmt->fetch();
            if ($found_meta) {
                $seo_meta = [
                    'title' => $found_meta['title'] ?? '',
                    'description' => $found_meta['description'] ?? '',
                    'keywords' => $found_meta['keywords'] ?? '',
                    'robots' => $found_meta['robots'] ?? 'index, follow'
                ];
            }
        } else {
            $post_id = 0;
        }
    }
} catch (PDOException $e) {}

$val_title = $_POST['title'] ?? ($post['title'] ?? '');
$val_slug = $_POST['slug'] ?? ($post['slug'] ?? '');
$val_summary = $_POST['summary'] ?? ($post['summary'] ?? '');
$val_content = $_POST['content'] ?? ($post['content'] ?? '');
$val_category = $_POST['category_id'] ?? ($post['category_id'] ?? '');
$val_status = $_POST['status'] ?? ($post['status'] ?? 'draft');
$val_image = $post['image'] ?? '';
$val_tags = isset($_POST['tags']) && is_array($_POST['tags']) ? array_map('intval', $_POST['tags']) : $selected_tag_ids;
$val_seo_title = $_POST['seo_title'] ?? $seo_meta['title'];
$val_seo_desc = $_POST['seo_description'] ?? $seo_meta['description'];
$val_seo_keywords = $_POST['seo_keywords'] ?? $seo_meta['keywords'];
$val_seo_robots = $_POST['seo_robots'] ?? $seo_meta['robots'];

$site_root = rtrim($_ENV['SITE_URL'] ?? ((is_https_connection() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'dameosai.com')), '/');
$page_title = $post_id > 0 ? "Edit Blog Post" : "Create Blog Post";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';
?>

<style>
.wp-editor-canvas {
    min-height: 420px;
    outline: none;
    line-height: 1.75;
    color: #0a0a0a;
    font-size: 15px;
}
.wp-editor-canvas:empty:before {
    content: attr(data-placeholder);
    color: #94a3b8;
    pointer-events: none;
}
.wp-editor-canvas h2 { font-size: 1.5rem; font-weight: 700; margin: 1.25rem 0 0.6rem; color: #0a0a0a; }
.wp-editor-canvas h3 { font-size: 1.25rem; font-weight: 700; margin: 1rem 0 0.5rem; color: #0a0a0a; }
.wp-editor-canvas h4 { font-size: 1.05rem; font-weight: 700; margin: 0.85rem 0 0.4rem; color: #0a0a0a; }
.wp-editor-canvas p { margin: 0.65rem 0; }
.wp-editor-canvas ul { list-style: disc; padding-left: 1.5rem; margin: 0.65rem 0; }
.wp-editor-canvas ol { list-style: decimal; padding-left: 1.5rem; margin: 0.65rem 0; }
.wp-editor-canvas blockquote { border-left: 3px solid #0066ff; background: #eff6ff; padding: 0.75rem 1rem; border-radius: 0.5rem; margin: 0.85rem 0; color: #1e293b; }
.wp-editor-canvas pre { background: #0a0f1c; color: #e2e8f0; padding: 0.85rem 1rem; border-radius: 0.75rem; font-family: monospace; font-size: 13px; overflow-x: auto; margin: 0.85rem 0; }
.wp-editor-canvas a { color: #0066ff; text-decoration: underline; }
.wp-editor-canvas img { max-width: 100%; border-radius: 0.75rem; margin: 0.75rem 0; }
</style>

<main class="admin-workspace workspace-editor space-y-6">
    <header class="workspace-heading settings-heading"><div><span class="workspace-eyebrow">Content studio</span><h1><?php echo $post_id > 0 ? 'Edit publication' : 'Create publication'; ?></h1><p>Shape your story, refine its search appearance and publish when you are ready.</p></div></header>
    <form id="blog-editor-form" action="" method="POST" enctype="multipart/form-data" class="space-y-6">
        <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
        <input type="hidden" name="save_post" value="1">
        <input type="hidden" name="post_id" value="<?php echo (int)$post_id; ?>">
        <input type="hidden" name="existing_image" id="existing-image-input" value="<?php echo h($val_image); ?>">
        <input type="hidden" name="remove_image" id="remove-image-input" value="0">

        <!-- WordPress-Style Top Bar -->
        <div class="workspace-card bg-white border border-slate-200/80 rounded-2xl p-4 shadow-sm flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
            <div class="flex flex-wrap items-center gap-3">
                <a href="blog?tab=posts" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-[#f8fafc] hover:bg-slate-100 text-xs font-semibold text-slate-700 transition-colors">
                    <span class="iconify text-base" data-icon="solar:arrow-left-linear"></span>
                    <span>All Publications</span>
                </a>
                <div class="hidden sm:flex items-center gap-1.5 text-xs text-slate-400">
                    <a href="blog?tab=categories" class="px-2.5 py-1.5 rounded-lg hover:bg-slate-100 hover:text-[#0066ff] transition-colors">Categories</a>
                    <span>&bull;</span>
                    <a href="blog?tab=tags" class="px-2.5 py-1.5 rounded-lg hover:bg-slate-100 hover:text-[#0066ff] transition-colors">Tags</a>
                </div>
                <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase tracking-wider <?php echo $val_status === 'published' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200'; ?>">
                    <?php echo $val_status === 'published' ? 'Published' : 'Draft'; ?>
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 w-full lg:w-auto justify-end">
                <?php if ($post_id > 0 && !empty($val_slug)): ?>
                    <a href="../blog/<?php echo h($val_slug); ?><?php echo $val_status !== 'published' ? '?preview=1' : ''; ?>" target="_blank" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-full border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors">
                        <span class="iconify text-base text-[#0066ff]" data-icon="solar:eye-bold"></span>
                        <span><?php echo $val_status === 'published' ? 'View Live' : 'Preview'; ?></span>
                    </a>
                <?php endif; ?>
                <button type="button" onclick="submitPostWithStatus('draft')" class="px-4 py-2 rounded-full border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 transition-colors cursor-pointer">
                    Save Draft
                </button>
                <button type="button" onclick="submitPostWithStatus('published')" class="inline-flex items-center gap-1.5 px-6 py-2 rounded-full bg-[#0066ff] hover:bg-[#0052cc] text-white text-xs font-semibold shadow-md shadow-[#0066ff]/20 transition-colors cursor-pointer">
                    <span class="iconify text-base" data-icon="solar:check-circle-bold"></span>
                    <span><?php echo $post_id > 0 ? 'Update & Publish' : 'Publish Blog'; ?></span>
                </button>
            </div>
        </div>

        <!-- Alerts -->
        <?php if (!empty($error_message)): ?>
            <div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded-2xl text-xs flex items-start gap-3">
                <span class="iconify text-lg shrink-0 mt-0.5" data-icon="solar:danger-triangle-bold"></span>
                <span><?php echo h($error_message); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_message)): ?>
            <div class="bg-emerald-50 border border-emerald-200 text-emerald-700 p-4 rounded-2xl text-xs flex items-center justify-between gap-3">
                <span class="flex items-center gap-2.5">
                    <span class="iconify text-lg shrink-0" data-icon="solar:check-circle-bold"></span>
                    <span><?php echo h($success_message); ?></span>
                </span>
                <?php if ($post_id > 0 && !empty($val_slug)): ?>
                    <a href="../blog/<?php echo h($val_slug); ?><?php echo $val_status !== 'published' ? '?preview=1' : ''; ?>" target="_blank" class="font-bold underline hover:text-emerald-900 shrink-0">View Post &rarr;</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Main WordPress 2-Column Workspace -->
        <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">

            <!-- Left Column: Title + Permalink + Rich Editor + Summary + SEO Below -->
            <div class="xl:col-span-8 space-y-6">

                <!-- 1. Title & Permalink Card -->
                <div class="workspace-card bg-white border border-slate-200/80 rounded-2xl p-6 shadow-sm space-y-4">
                    <input type="text" name="title" id="wp-post-title" required value="<?php echo h($val_title); ?>" placeholder="Add blog title..." class="w-full text-2xl sm:text-3xl font-extrabold text-[#0a0a0a] placeholder:text-slate-300 border-0 outline-none bg-transparent tracking-tight">

                    <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                        <span class="iconify text-base text-[#0066ff]" data-icon="solar:link-round-bold"></span>
                        <span class="font-medium">Permalink:</span>
                        <span class="text-slate-400 font-mono"><?php echo h($site_root); ?>/blog/</span>
                        <input type="text" name="slug" id="wp-post-slug" value="<?php echo h($val_slug); ?>" placeholder="auto-generated-slug" class="flex-1 min-w-[180px] px-2.5 py-1 rounded-lg border border-slate-200 bg-[#f8fafc] font-mono text-xs text-[#0066ff] outline-none focus:border-[#0066ff]">
                        <button type="button" onclick="regenerateSlug()" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-[#eff6ff] hover:text-[#0066ff] text-[11px] font-semibold text-slate-600 transition-colors cursor-pointer" title="Generate slug from title">
                            <span class="iconify text-sm" data-icon="solar:refresh-linear"></span> Auto-slug
                        </button>
                    </div>
                </div>

                <!-- 2. Lightweight WordPress-Style Visual / HTML Editor -->
                <div class="workspace-card bg-white border border-slate-200/80 rounded-2xl shadow-sm overflow-hidden">
                    <!-- Editor Top Bar: Toolbar + Mode Switcher -->
                    <div class="bg-[#f8fafc] border-b border-slate-200/80 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2">
                        <div id="wp-toolbar" class="flex flex-wrap items-center gap-1">
                            <select id="wp-block-format" onchange="execBlockFormat(this.value)" class="px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 outline-none focus:border-[#0066ff] mr-1 cursor-pointer">
                                <option value="p">Paragraph</option>
                                <option value="h2">Heading 2</option>
                                <option value="h3">Heading 3</option>
                                <option value="h4">Heading 4</option>
                                <option value="blockquote">Quote</option>
                            </select>

                            <button type="button" onclick="execCmd('bold')" class="w-8 h-8 rounded-lg hover:bg-white hover:text-[#0066ff] flex items-center justify-center text-slate-600 transition-colors cursor-pointer" title="Bold">
                                <span class="iconify text-base" data-icon="solar:text-bold-bold"></span>
                            </button>
                            <button type="button" onclick="execCmd('italic')" class="w-8 h-8 rounded-lg hover:bg-white hover:text-[#0066ff] flex items-center justify-center text-slate-600 transition-colors cursor-pointer" title="Italic">
                                <span class="iconify text-base" data-icon="solar:text-italic-bold"></span>
                            </button>
                            <button type="button" onclick="execCmd('underline')" class="w-8 h-8 rounded-lg hover:bg-white hover:text-[#0066ff] flex items-center justify-center text-slate-600 transition-colors cursor-pointer" title="Underline">
                                <span class="iconify text-base" data-icon="solar:text-underline-bold"></span>
                            </button>

                            <span class="w-px h-5 bg-slate-200 mx-1"></span>

                            <button type="button" onclick="execCmd('insertUnorderedList')" class="w-8 h-8 rounded-lg hover:bg-white hover:text-[#0066ff] flex items-center justify-center text-slate-600 transition-colors cursor-pointer" title="Bullet List">
                                <span class="iconify text-base" data-icon="solar:list-bold"></span>
                            </button>
                            <button type="button" onclick="execCmd('insertOrderedList')" class="w-8 h-8 rounded-lg hover:bg-white hover:text-[#0066ff] flex items-center justify-center text-slate-600 transition-colors cursor-pointer" title="Numbered List">
                                <span class="iconify text-base" data-icon="solar:list-1-bold"></span>
                            </button>
                            <button type="button" onclick="insertCodeBlock()" class="w-8 h-8 rounded-lg hover:bg-white hover:text-[#0066ff] flex items-center justify-center text-slate-600 transition-colors cursor-pointer" title="Code Block">
                                <span class="iconify text-base" data-icon="solar:code-square-bold"></span>
                            </button>

                            <span class="w-px h-5 bg-slate-200 mx-1"></span>

                            <button type="button" onclick="execCmd('justifyLeft')" class="w-8 h-8 rounded-lg hover:bg-white hover:text-[#0066ff] flex items-center justify-center text-slate-600 transition-colors cursor-pointer" title="Align Left">
                                <span class="iconify text-base" data-icon="solar:align-left-bold"></span>
                            </button>
                            <button type="button" onclick="execCmd('justifyCenter')" class="w-8 h-8 rounded-lg hover:bg-white hover:text-[#0066ff] flex items-center justify-center text-slate-600 transition-colors cursor-pointer" title="Align Center">
                                <span class="iconify text-base" data-icon="solar:align-horizontal-center-bold"></span>
                            </button>
                            <button type="button" onclick="toggleInlinePopover('link')" class="w-8 h-8 rounded-lg hover:bg-white hover:text-[#0066ff] flex items-center justify-center text-slate-600 transition-colors cursor-pointer" title="Insert Link">
                                <span class="iconify text-base" data-icon="solar:link-bold"></span>
                            </button>
                            <button type="button" onclick="toggleInlinePopover('image')" class="w-8 h-8 rounded-lg hover:bg-white hover:text-[#0066ff] flex items-center justify-center text-slate-600 transition-colors cursor-pointer" title="Insert Image URL">
                                <span class="iconify text-base" data-icon="solar:gallery-add-bold"></span>
                            </button>
                            <button type="button" onclick="execCmd('removeFormat')" class="w-8 h-8 rounded-lg hover:bg-white hover:text-[#0066ff] flex items-center justify-center text-slate-600 transition-colors cursor-pointer" title="Clear Formatting">
                                <span class="iconify text-base" data-icon="solar:eraser-bold"></span>
                            </button>
                        </div>

                        <!-- Visual / HTML Mode Switch -->
                        <div class="inline-flex rounded-xl bg-slate-200/70 p-0.5 text-[11px] font-semibold">
                            <button type="button" id="mode-btn-visual" onclick="switchEditorMode('visual')" class="px-3 py-1 rounded-lg bg-white text-[#0066ff] shadow-xs cursor-pointer transition-all">Visual</button>
                            <button type="button" id="mode-btn-html" onclick="switchEditorMode('html')" class="px-3 py-1 rounded-lg text-slate-600 hover:text-[#0a0a0a] cursor-pointer transition-all">HTML</button>
                        </div>
                    </div>

                    <!-- Inline Popover for Link / Image URL (Zero native prompt()) -->
                    <div id="wp-inline-popover" class="hidden bg-[#eff6ff] border-b border-blue-200/70 px-4 py-3 flex flex-wrap items-center gap-2 text-xs">
                        <span id="wp-popover-label" class="font-semibold text-[#0066ff]">Insert Link:</span>
                        <input type="url" id="wp-popover-url" placeholder="https://..." class="flex-1 min-w-[200px] px-3 py-1.5 rounded-lg border border-blue-200 bg-white outline-none focus:border-[#0066ff]">
                        <input type="text" id="wp-popover-text" placeholder="Link text (optional)" class="w-44 px-3 py-1.5 rounded-lg border border-blue-200 bg-white outline-none focus:border-[#0066ff]">
                        <button type="button" onclick="applyInlinePopover()" class="px-4 py-1.5 rounded-full bg-[#0066ff] hover:bg-[#0052cc] text-white font-semibold cursor-pointer">Insert</button>
                        <button type="button" onclick="closeInlinePopover()" class="px-3 py-1.5 rounded-full bg-white border border-slate-200 text-slate-600 font-semibold cursor-pointer">Cancel</button>
                    </div>

                    <!-- Visual Canvas & Synced HTML Textarea -->
                    <div class="p-6">
                        <div id="wp-visual-editor" contenteditable="true" class="wp-editor-canvas" data-placeholder="Start writing your publication here..."><?php echo $val_content; ?></div>
                        <textarea name="content" id="wp-html-editor" rows="18" class="hidden w-full font-mono text-xs text-slate-800 bg-[#f8fafc] border border-slate-200 rounded-xl p-4 outline-none focus:border-[#0066ff] leading-relaxed" placeholder="<p>Write your HTML content here...</p>"><?php echo h($val_content); ?></textarea>
                    </div>

                    <!-- Editor Footer Stats -->
                    <div class="bg-[#f8fafc] border-t border-slate-100 px-6 py-2.5 flex items-center justify-between text-[11px] text-slate-500">
                        <span id="wp-word-stats">0 words &bull; ~1 min read</span>
                        <span>Clean HTML Output</span>
                    </div>
                </div>

                <!-- 3. Excerpt / Summary Card -->
                <div class="workspace-card bg-white border border-slate-200/80 rounded-2xl p-6 shadow-sm space-y-3">
                    <div class="flex items-center justify-between">
                        <label for="wp-post-summary" class="font-bold text-xs uppercase tracking-wider text-[#0a0a0a]">Excerpt / Summary</label>
                        <button type="button" onclick="autoFillSummary()" class="text-[11px] font-semibold text-[#0066ff] hover:underline cursor-pointer">Auto-fill from content</button>
                    </div>
                    <textarea name="summary" id="wp-post-summary" rows="2" placeholder="Short summary displayed on the blog listing page (auto-generated if left blank)..." class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-[#f8fafc] text-sm text-[#0a0a0a] outline-none focus:border-[#0066ff]"><?php echo h($val_summary); ?></textarea>
                </div>

                <!-- 4. SEO Configuration Card (Directly Below Blog Writing) -->
                <div class="workspace-card bg-white border border-slate-200/80 rounded-2xl p-6 shadow-sm space-y-5">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                        <div class="flex items-center gap-2.5">
                            <span class="w-9 h-9 rounded-xl bg-[#eff6ff] text-[#0066ff] flex items-center justify-center text-lg">
                                <span class="iconify" data-icon="solar:magnifer-bold"></span>
                            </span>
                            <div>
                                <h2 class="font-bold text-base text-[#0a0a0a]">Search Engine Optimization (SEO)</h2>
                                <p class="text-xs text-slate-500">Configure how this post appears in search results and social previews.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Live Google Snippet Preview -->
                    <div class="bg-[#f8fafc] border border-slate-200/80 rounded-xl p-4 space-y-1">
                        <span class="text-[10px] font-bold uppercase tracking-widest text-slate-400 block mb-1">Google Search Preview</span>
                        <div class="text-xs text-emerald-700 font-mono truncate" id="seo-preview-url"><?php echo h($site_root); ?>/blog/<?php echo h($val_slug ?: 'your-post-slug'); ?></div>
                        <div class="text-base font-bold text-[#1a0dab] truncate" id="seo-preview-title"><?php echo h($val_seo_title ?: ($val_title ?: 'Your Blog Post Title')); ?></div>
                        <div class="text-xs text-slate-600 line-clamp-2 leading-relaxed" id="seo-preview-desc"><?php echo h($val_seo_desc ?: ($val_summary ?: 'Meta description preview will appear here as you type...')); ?></div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <div class="flex justify-between items-center">
                                <label for="seo-title" class="text-[10px] font-bold uppercase tracking-widest text-slate-500">SEO Meta Title</label>
                                <span id="seo-title-count" class="text-[10px] font-mono text-slate-400">0 / 60</span>
                            </div>
                            <input type="text" name="seo_title" id="seo-title" value="<?php echo h($val_seo_title); ?>" placeholder="Defaults to post title if empty" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-[#f8fafc] text-xs text-[#0a0a0a] outline-none focus:border-[#0066ff]">
                        </div>

                        <div class="space-y-1.5">
                            <label for="seo-robots" class="text-[10px] font-bold uppercase tracking-widest text-slate-500 block">Search Engine Indexing (Robots)</label>
                            <select name="seo_robots" id="seo-robots" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-[#f8fafc] text-xs text-[#0a0a0a] font-semibold outline-none focus:border-[#0066ff]">
                                <option value="index, follow" <?php echo $val_seo_robots === 'index, follow' ? 'selected' : ''; ?>>Index, Follow (Recommended)</option>
                                <option value="noindex, follow" <?php echo $val_seo_robots === 'noindex, follow' ? 'selected' : ''; ?>>NoIndex, Follow</option>
                                <option value="index, nofollow" <?php echo $val_seo_robots === 'index, nofollow' ? 'selected' : ''; ?>>Index, NoFollow</option>
                                <option value="noindex, nofollow" <?php echo $val_seo_robots === 'noindex, nofollow' ? 'selected' : ''; ?>>NoIndex, NoFollow</option>
                            </select>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex justify-between items-center">
                            <label for="seo-description" class="text-[10px] font-bold uppercase tracking-widest text-slate-500">Meta Description</label>
                            <span id="seo-desc-count" class="text-[10px] font-mono text-slate-400">0 / 160</span>
                        </div>
                        <textarea name="seo_description" id="seo-description" rows="2" placeholder="Compelling 140-160 character summary for search engines..." class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-[#f8fafc] text-xs text-[#0a0a0a] outline-none focus:border-[#0066ff]"><?php echo h($val_seo_desc); ?></textarea>
                    </div>

                    <div class="space-y-1.5">
                        <label for="seo-keywords" class="text-[10px] font-bold uppercase tracking-widest text-slate-500 block">Focus / Meta Keywords</label>
                        <input type="text" name="seo_keywords" id="seo-keywords" value="<?php echo h($val_seo_keywords); ?>" placeholder="e.g. php saas, security, architecture" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-[#f8fafc] text-xs text-[#0a0a0a] outline-none focus:border-[#0066ff]">
                    </div>
                </div>

            </div>

            <!-- Right Column: WordPress Inspector Sidebar -->
            <div class="xl:col-span-4 space-y-6 xl:sticky xl:top-6">

                <!-- Publish Panel -->
                <div class="workspace-card bg-white border border-slate-200/80 rounded-2xl p-5 shadow-sm space-y-4">
                    <h3 class="font-bold text-sm text-[#0a0a0a] flex items-center gap-2 border-b border-slate-100 pb-3">
                        <span class="iconify text-base text-[#0066ff]" data-icon="solar:rocket-bold"></span> Publish Settings
                    </h3>
                    <div class="space-y-2 text-xs">
                        <label for="wp-post-status" class="block text-[10px] font-bold uppercase tracking-widest text-slate-500">Visibility &amp; Status</label>
                        <select name="status" id="wp-post-status" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-[#f8fafc] font-semibold text-[#0a0a0a] outline-none focus:border-[#0066ff]">
                            <option value="draft" <?php echo $val_status === 'draft' ? 'selected' : ''; ?>>Draft (Hidden)</option>
                            <option value="published" <?php echo $val_status === 'published' ? 'selected' : ''; ?>>Published (Public)</option>
                        </select>
                        <?php if ($post && !empty($post['updated_at'])): ?>
                            <p class="text-[11px] text-slate-400 pt-1">Last updated: <?php echo date('M d, Y h:i A', strtotime($post['updated_at'])); ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="flex gap-2.5 pt-2">
                        <button type="button" onclick="submitPostWithStatus('draft')" class="flex-1 py-2.5 rounded-full border border-slate-200 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-700 cursor-pointer">Save Draft</button>
                        <button type="button" onclick="submitPostWithStatus('published')" class="flex-1 py-2.5 rounded-full bg-[#0066ff] hover:bg-[#0052cc] text-white text-xs font-semibold shadow-md shadow-[#0066ff]/15 cursor-pointer"><?php echo $post_id > 0 ? 'Update' : 'Publish'; ?></button>
                    </div>
                </div>

                <!-- Category Panel (with Inline Quick-Add) -->
                <div class="workspace-card bg-white border border-slate-200/80 rounded-2xl p-5 shadow-sm space-y-4">
                    <h3 class="font-bold text-sm text-[#0a0a0a] flex items-center gap-2 border-b border-slate-100 pb-3">
                        <span class="iconify text-base text-[#0066ff]" data-icon="solar:folder-with-files-bold"></span> Category
                    </h3>
                    <div id="wp-category-list" class="space-y-2 max-h-44 overflow-y-auto pr-1 text-xs">
                        <label class="flex items-center gap-2 cursor-pointer text-slate-600">
                            <input type="radio" name="category_id" value="" <?php echo empty($val_category) ? 'checked' : ''; ?> class="accent-[#0066ff]">
                            <span>Uncategorized</span>
                        </label>
                        <?php foreach ($categories_list as $cat): ?>
                            <label class="flex items-center gap-2 cursor-pointer text-slate-700 font-medium">
                                <input type="radio" name="category_id" value="<?php echo (int)$cat['id']; ?>" <?php echo (int)$val_category === (int)$cat['id'] ? 'checked' : ''; ?> class="accent-[#0066ff]">
                                <span><?php echo h($cat['name']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="pt-2 border-t border-slate-100 flex gap-2">
                        <input type="text" id="quick-cat-name" placeholder="New category..." class="flex-1 px-3 py-1.5 rounded-xl border border-slate-200 bg-[#f8fafc] text-xs outline-none focus:border-[#0066ff]">
                        <button type="button" onclick="quickAddCategory()" class="px-3.5 py-1.5 rounded-xl bg-[#eff6ff] hover:bg-[#0066ff] text-[#0066ff] hover:text-white text-xs font-semibold transition-colors cursor-pointer">Add</button>
                    </div>
                </div>

                <!-- Tags Panel (with Inline Quick-Add) -->
                <div class="workspace-card bg-white border border-slate-200/80 rounded-2xl p-5 shadow-sm space-y-4">
                    <h3 class="font-bold text-sm text-[#0a0a0a] flex items-center gap-2 border-b border-slate-100 pb-3">
                        <span class="iconify text-base text-[#0066ff]" data-icon="solar:tag-bold"></span> Tags
                    </h3>
                    <div id="wp-tags-list" class="flex flex-wrap gap-2 max-h-44 overflow-y-auto pr-1 text-xs">
                        <?php foreach ($tags_list as $tg): ?>
                            <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border border-slate-200 bg-[#f8fafc] cursor-pointer hover:border-[#0066ff] transition-colors">
                                <input type="checkbox" name="tags[]" value="<?php echo (int)$tg['id']; ?>" <?php echo in_array((int)$tg['id'], $val_tags, true) ? 'checked' : ''; ?> class="accent-[#0066ff] rounded">
                                <span class="text-slate-700 font-medium">#<?php echo h($tg['name']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="pt-2 border-t border-slate-100 flex gap-2">
                        <input type="text" id="quick-tag-name" placeholder="New tag..." class="flex-1 px-3 py-1.5 rounded-xl border border-slate-200 bg-[#f8fafc] text-xs outline-none focus:border-[#0066ff]">
                        <button type="button" onclick="quickAddTag()" class="px-3.5 py-1.5 rounded-xl bg-[#eff6ff] hover:bg-[#0066ff] text-[#0066ff] hover:text-white text-xs font-semibold transition-colors cursor-pointer">Add</button>
                    </div>
                </div>

                <!-- Featured Image Panel -->
                <div class="workspace-card bg-white border border-slate-200/80 rounded-2xl p-5 shadow-sm space-y-4">
                    <h3 class="font-bold text-sm text-[#0a0a0a] flex items-center gap-2 border-b border-slate-100 pb-3">
                        <span class="iconify text-base text-[#0066ff]" data-icon="solar:gallery-bold"></span> Featured Image
                    </h3>
                    <div id="featured-preview-box" class="aspect-video rounded-xl border border-dashed border-slate-300 bg-[#f8fafc] overflow-hidden flex items-center justify-center relative">
                        <?php if (!empty($val_image)): ?>
                            <img id="featured-preview-img" src="../<?php echo h($val_image); ?>" class="w-full h-full object-cover" alt="Featured preview">
                        <?php else: ?>
                            <img id="featured-preview-img" src="" class="hidden w-full h-full object-cover" alt="Featured preview">
                            <div id="featured-preview-empty" class="text-center p-4 space-y-1 text-slate-400">
                                <span class="iconify text-3xl text-[#0066ff] mx-auto block" data-icon="solar:gallery-add-bold"></span>
                                <span class="text-[11px] block">JPG, PNG, WEBP (Max 5MB)</span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <input type="file" name="image" id="wp-featured-image" accept="image/*" class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-full file:border-0 file:text-xs file:font-semibold file:bg-[#eff6ff] file:text-[#0066ff] cursor-pointer">
                    <button type="button" id="remove-featured-btn" onclick="removeFeaturedImage()" class="<?php echo empty($val_image) ? 'hidden' : ''; ?> text-xs font-semibold text-rose-600 hover:underline cursor-pointer">
                        Remove Featured Image
                    </button>
                </div>

            </div>
        </div>
    </form>
</main>

<script>
const csrfToken = <?php echo json_encode(generate_csrf_token()); ?>;
const siteRoot = <?php echo json_encode($site_root); ?>;
const visualEditor = document.getElementById('wp-visual-editor');
const htmlEditor = document.getElementById('wp-html-editor');
const titleInput = document.getElementById('wp-post-title');
const slugInput = document.getElementById('wp-post-slug');
const summaryInput = document.getElementById('wp-post-summary');
const seoTitleInput = document.getElementById('seo-title');
const seoDescInput = document.getElementById('seo-description');
const statusSelect = document.getElementById('wp-post-status');

let currentMode = 'visual';
let slugManuallyEdited = slugInput.value.trim().length > 0;
let savedRange = null;
let activePopoverType = null;

function toSlug(str) {
    return String(str || '')
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9\s-]/g, '')
        .replace(/\s+/g, '-')
        .replace(/-+/g, '-');
}

function regenerateSlug() {
    slugInput.value = toSlug(titleInput.value);
    slugManuallyEdited = false;
    updateSeoPreview();
}

titleInput.addEventListener('input', () => {
    if (!slugManuallyEdited) {
        slugInput.value = toSlug(titleInput.value);
    }
    updateSeoPreview();
});
slugInput.addEventListener('input', () => {
    slugManuallyEdited = slugInput.value.trim().length > 0;
    updateSeoPreview();
});
summaryInput.addEventListener('input', updateSeoPreview);
seoTitleInput.addEventListener('input', updateSeoPreview);
seoDescInput.addEventListener('input', updateSeoPreview);

function updateSeoPreview() {
    const slugVal = slugInput.value.trim() || 'your-post-slug';
    const titleVal = seoTitleInput.value.trim() || titleInput.value.trim() || 'Your Blog Post Title';
    const descVal = seoDescInput.value.trim() || summaryInput.value.trim() || 'Meta description preview will appear here as you type...';

    document.getElementById('seo-preview-url').textContent = siteRoot + '/blog/' + slugVal;
    document.getElementById('seo-preview-title').textContent = titleVal;
    document.getElementById('seo-preview-desc').textContent = descVal;

    const tLen = seoTitleInput.value.length;
    const dLen = seoDescInput.value.length;
    const tEl = document.getElementById('seo-title-count');
    const dEl = document.getElementById('seo-desc-count');
    tEl.textContent = tLen + ' / 60';
    tEl.className = 'text-[10px] font-mono ' + (tLen > 60 ? 'text-rose-600 font-bold' : 'text-slate-400');
    dEl.textContent = dLen + ' / 160';
    dEl.className = 'text-[10px] font-mono ' + (dLen > 160 ? 'text-rose-600 font-bold' : 'text-slate-400');
}

function syncContentToTextarea() {
    if (currentMode === 'visual') {
        htmlEditor.value = visualEditor.innerHTML.trim();
    } else {
        visualEditor.innerHTML = htmlEditor.value;
    }
    updateWordStats();
}

function updateWordStats() {
    const text = (currentMode === 'visual' ? visualEditor.innerText : visualEditor.innerText) || '';
    const words = text.trim() ? text.trim().split(/\s+/).length : 0;
    const mins = Math.max(1, Math.ceil(words / 200));
    document.getElementById('wp-word-stats').textContent = `${words} words • ~${mins} min read`;
}

visualEditor.addEventListener('input', syncContentToTextarea);
htmlEditor.addEventListener('input', () => {
    visualEditor.innerHTML = htmlEditor.value;
    updateWordStats();
});

function switchEditorMode(mode) {
    if (mode === currentMode) return;
    const visualBtn = document.getElementById('mode-btn-visual');
    const htmlBtn = document.getElementById('mode-btn-html');
    const toolbar = document.getElementById('wp-toolbar');

    if (mode === 'html') {
        htmlEditor.value = visualEditor.innerHTML.trim();
        visualEditor.classList.add('hidden');
        htmlEditor.classList.remove('hidden');
        toolbar.classList.add('opacity-40', 'pointer-events-none');
        htmlBtn.className = 'px-3 py-1 rounded-lg bg-white text-[#0066ff] shadow-xs cursor-pointer transition-all';
        visualBtn.className = 'px-3 py-1 rounded-lg text-slate-600 hover:text-[#0a0a0a] cursor-pointer transition-all';
    } else {
        visualEditor.innerHTML = htmlEditor.value;
        htmlEditor.classList.add('hidden');
        visualEditor.classList.remove('hidden');
        toolbar.classList.remove('opacity-40', 'pointer-events-none');
        visualBtn.className = 'px-3 py-1 rounded-lg bg-white text-[#0066ff] shadow-xs cursor-pointer transition-all';
        htmlBtn.className = 'px-3 py-1 rounded-lg text-slate-600 hover:text-[#0a0a0a] cursor-pointer transition-all';
    }
    currentMode = mode;
    updateWordStats();
}

function execCmd(cmd, value = null) {
    visualEditor.focus();
    document.execCommand(cmd, false, value);
    syncContentToTextarea();
}

function execBlockFormat(tag) {
    visualEditor.focus();
    document.execCommand('formatBlock', false, '<' + tag + '>');
    syncContentToTextarea();
}

function insertCodeBlock() {
    visualEditor.focus();
    const sel = window.getSelection();
    const selectedText = sel && sel.toString() ? sel.toString() : '// Code snippet';
    const esc = selectedText.replace(/</g, '&lt;').replace(/>/g, '&gt;');
    document.execCommand('insertHTML', false, `<pre><code>${esc}</code></pre><p><br></p>`);
    syncContentToTextarea();
}

function toggleInlinePopover(type) {
    const sel = window.getSelection();
    if (sel && sel.rangeCount > 0) {
        savedRange = sel.getRangeAt(0).cloneRange();
    }
    activePopoverType = type;
    const pop = document.getElementById('wp-inline-popover');
    const label = document.getElementById('wp-popover-label');
    const textInput = document.getElementById('wp-popover-text');
    const urlInput = document.getElementById('wp-popover-url');

    urlInput.value = '';
    textInput.value = sel ? sel.toString() : '';
    if (type === 'image') {
        label.textContent = 'Insert Image URL:';
        textInput.placeholder = 'Alt text (optional)';
    } else {
        label.textContent = 'Insert Link:';
        textInput.placeholder = 'Link text (optional)';
    }
    pop.classList.remove('hidden');
    urlInput.focus();
}

function closeInlinePopover() {
    document.getElementById('wp-inline-popover').classList.add('hidden');
    activePopoverType = null;
}

function applyInlinePopover() {
    const url = document.getElementById('wp-popover-url').value.trim();
    const txt = document.getElementById('wp-popover-text').value.trim();
    if (!url) {
        adminAlert('Please enter a valid URL.', 'warning', 'Missing URL');
        return;
    }
    visualEditor.focus();
    if (savedRange) {
        const sel = window.getSelection();
        sel.removeAllRanges();
        sel.addRange(savedRange);
    }
    if (activePopoverType === 'image') {
        const alt = txt.replace(/"/g, '&quot;');
        document.execCommand('insertHTML', false, `<img src="${url.replace(/"/g, '&quot;')}" alt="${alt}">`);
    } else {
        const label = txt || url;
        document.execCommand('insertHTML', false, `<a href="${url.replace(/"/g, '&quot;')}" target="_blank" rel="noopener">${label.replace(/</g, '&lt;').replace(/>/g, '&gt;')}</a>`);
    }
    syncContentToTextarea();
    closeInlinePopover();
}

function autoFillSummary() {
    const plain = (visualEditor.innerText || '').replace(/\s+/g, ' ').trim();
    summaryInput.value = plain.slice(0, 160);
    updateSeoPreview();
    if (window.showToast) window.showToast('Excerpt updated from post content.', 'info');
}

function submitPostWithStatus(targetStatus) {
    syncContentToTextarea();
    if (!titleInput.value.trim()) {
        adminAlert('Please enter a blog post title.', 'warning', 'Title Required');
        titleInput.focus();
        return;
    }
    if (!htmlEditor.value.trim()) {
        adminAlert('Please write some content for your blog post.', 'warning', 'Content Required');
        visualEditor.focus();
        return;
    }
    statusSelect.value = targetStatus;
    const form = document.getElementById('blog-editor-form');
    if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
    } else {
        form.submit();
    }
}

document.getElementById('blog-editor-form').addEventListener('submit', () => {
    syncContentToTextarea();
});

// Featured Image Live Preview + Validation
document.getElementById('wp-featured-image').addEventListener('change', function () {
    const file = this.files[0];
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) {
        adminAlert('Featured image must be 5 MB or smaller.', 'warning', 'File Too Large');
        this.value = '';
        return;
    }
    const reader = new FileReader();
    reader.onload = (e) => {
        const img = document.getElementById('featured-preview-img');
        const empty = document.getElementById('featured-preview-empty');
        img.src = e.target.result;
        img.classList.remove('hidden');
        if (empty) empty.classList.add('hidden');
        document.getElementById('remove-featured-btn').classList.remove('hidden');
        document.getElementById('remove-image-input').value = '0';
    };
    reader.readAsDataURL(file);
});

function removeFeaturedImage() {
    document.getElementById('wp-featured-image').value = '';
    document.getElementById('existing-image-input').value = '';
    document.getElementById('remove-image-input').value = '1';
    const img = document.getElementById('featured-preview-img');
    img.src = '';
    img.classList.add('hidden');
    const empty = document.getElementById('featured-preview-empty');
    if (empty) empty.classList.remove('hidden');
    document.getElementById('remove-featured-btn').classList.add('hidden');
}

// Quick Add Category (AJAX)
function quickAddCategory() {
    const input = document.getElementById('quick-cat-name');
    const name = input.value.trim();
    if (!name) return;

    const fd = new FormData();
    fd.append('csrf_token', csrfToken);
    fd.append('ajax_action', 'add_category');
    fd.append('name', name);

    fetch('blog-editor', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                adminAlert(data.message || 'Could not add category.', 'error', 'Category Error');
                return;
            }
            const list = document.getElementById('wp-category-list');
            let existingRadio = list.querySelector(`input[value="${data.id}"]`);
            if (!existingRadio) {
                const lbl = document.createElement('label');
                lbl.className = 'flex items-center gap-2 cursor-pointer text-slate-700 font-medium';
                lbl.innerHTML = `<input type="radio" name="category_id" value="${data.id}" checked class="accent-[#0066ff]"><span></span>`;
                lbl.querySelector('span').textContent = data.name;
                list.appendChild(lbl);
            } else {
                existingRadio.checked = true;
            }
            input.value = '';
            if (window.showToast) window.showToast(`Category "${data.name}" added.`, 'success');
        })
        .catch(() => adminAlert('Network error adding category.', 'error', 'Network Error'));
}

// Quick Add Tag (AJAX)
function quickAddTag() {
    const input = document.getElementById('quick-tag-name');
    const name = input.value.trim();
    if (!name) return;

    const fd = new FormData();
    fd.append('csrf_token', csrfToken);
    fd.append('ajax_action', 'add_tag');
    fd.append('name', name);

    fetch('blog-editor', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                adminAlert(data.message || 'Could not add tag.', 'error', 'Tag Error');
                return;
            }
            const list = document.getElementById('wp-tags-list');
            let existingChk = list.querySelector(`input[value="${data.id}"]`);
            if (!existingChk) {
                const lbl = document.createElement('label');
                lbl.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border border-slate-200 bg-[#f8fafc] cursor-pointer hover:border-[#0066ff] transition-colors';
                lbl.innerHTML = `<input type="checkbox" name="tags[]" value="${data.id}" checked class="accent-[#0066ff] rounded"><span class="text-slate-700 font-medium"></span>`;
                lbl.querySelector('span').textContent = '#' + data.name;
                list.appendChild(lbl);
            } else {
                existingChk.checked = true;
            }
            input.value = '';
            if (window.showToast) window.showToast(`Tag "#${data.name}" added.`, 'success');
        })
        .catch(() => adminAlert('Network error adding tag.', 'error', 'Network Error'));
}

// Initial stats & SEO preview sync
updateWordStats();
updateSeoPreview();
</script>

<?php
include '../assets/php/admin_footer.php';
?>
