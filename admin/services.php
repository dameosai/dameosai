<?php
/**
 * Dameosai - Admin Services, Categories & Tech Stacks CRUD Panel
 */
require_once dirname(__DIR__) . '/db/config.php';
require_admin();

$error_message = $_SESSION['flash_services_error'] ?? '';
$success_message = $_SESSION['flash_services_success'] ?? '';
unset($_SESSION['flash_services_error'], $_SESSION['flash_services_success']);

// Check if services.discount_start_time column exists (read-only schema check)
$has_discount_start_col = false;
try {
    $col_check = $pdo->query("SHOW COLUMNS FROM services LIKE 'discount_start_time'");
    $has_discount_start_col = (bool)$col_check->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $has_discount_start_col = false;
}

// Active Section & View Navigation
$section = $_GET['section'] ?? 'projects';
if (!in_array($section, ['projects', 'categories', 'stacks'])) {
    $section = 'projects';
}

$view = $_GET['view'] ?? 'view';
if (!in_array($view, ['view', 'add', 'edit'])) {
    $view = 'view';
}

// Handle AJAX Fetch product keys handler
if (isset($_GET['action']) && $_GET['action'] === 'get_keys') {
    header('Content-Type: application/json');
    $service_id = (int)($_GET['service_id'] ?? 0);
    $keys = [];
    if ($service_id > 0) {
        try {
            $stmt = $pdo->prepare("
                SELECT pk.*, o.order_no, u.name as user_name 
                FROM product_keys pk 
                LEFT JOIN orders o ON pk.order_id = o.id 
                LEFT JOIN users u ON o.user_id = u.id 
                WHERE pk.service_id = ? 
                ORDER BY pk.id DESC
            ");
            $stmt->execute([$service_id]);
            $keys = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {}
    }
    echo json_encode($keys);
    exit;
}

// Handle AJAX Delink product key (POST + CSRF required)
if ((isset($_GET['action']) && $_GET['action'] === 'delink_key') || (isset($_POST['action']) && $_POST['action'] === 'delink_key')) {
    header('Content-Type: application/json');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        exit;
    }
    $submitted_csrf = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verify_csrf_token($submitted_csrf)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Security token check failed']);
        exit;
    }
    $key_id = (int)($_POST['key_id'] ?? $_GET['key_id'] ?? 0);
    $success = false;
    if ($key_id > 0) {
        try {
            $stmt = $pdo->prepare("SELECT product_key, domain FROM product_keys WHERE id = ?");
            $stmt->execute([$key_id]);
            $key_info = $stmt->fetch();
            if ($key_info) {
                $stmt = $pdo->prepare("UPDATE product_keys SET domain = NULL WHERE id = ?");
                $stmt->execute([$key_id]);
                $success = true;
                log_activity('system', 'Delinked License Key Domain', "Key: " . $key_info['product_key'] . " (unlinked from " . ($key_info['domain'] ?: 'None') . ")");
            }
        } catch (PDOException $e) {}
    }
    echo json_encode(['success' => $success]);
    exit;
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token check failed. Please refresh.";
    }
    // -------------------------------------------------------------
    // CATEGORY ACTIONS
    // -------------------------------------------------------------
    elseif (isset($_POST['save_category'])) {
        $cat_id = (int)($_POST['category_id'] ?? 0);
        $cat_name = trim($_POST['category_name'] ?? '');
        $allow_free = isset($_POST['allow_free']) ? 1 : 0;
        $allow_pricing = isset($_POST['allow_pricing']) ? 1 : 0;
        $has_keys = isset($_POST['has_keys']) ? 1 : 0;

        if (!$allow_free && !$allow_pricing) {
            $allow_pricing = 1;
        }

        if (empty($cat_name)) {
            $error_message = "Category name is required.";
        } else {
            $cat_slug = slugify($cat_name);
            try {
                if ($cat_id > 0) {
                    $check = $pdo->prepare("SELECT COUNT(*) FROM project_categories WHERE (name = ? OR slug = ?) AND id != ?");
                    $check->execute([$cat_name, $cat_slug, $cat_id]);
                    if ($check->fetchColumn() > 0) {
                        $error_message = "Another category with this name already exists.";
                    } else {
                        $stmt = $pdo->prepare("UPDATE project_categories SET name = ?, slug = ?, allow_free = ?, allow_pricing = ?, has_keys = ? WHERE id = ?");
                        $stmt->execute([$cat_name, $cat_slug, $allow_free, $allow_pricing, $has_keys, $cat_id]);
                        $success_message = "Category updated successfully.";
                        log_activity('system', 'Updated Category', "ID: $cat_id, Name: $cat_name");
                    }
                } else {
                    $check = $pdo->prepare("SELECT COUNT(*) FROM project_categories WHERE name = ? OR slug = ?");
                    $check->execute([$cat_name, $cat_slug]);
                    if ($check->fetchColumn() > 0) {
                        $error_message = "A category with this name already exists.";
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO project_categories (name, slug, allow_free, allow_pricing, has_keys) VALUES (?, ?, ?, ?, ?)");
                        $stmt->execute([$cat_name, $cat_slug, $allow_free, $allow_pricing, $has_keys]);
                        $success_message = "Category created successfully.";
                        log_activity('system', 'Created Category', "Name: $cat_name");
                    }
                }
            } catch (PDOException $e) {
                $error_message = "Database error: " . $e->getMessage();
            }
        }
    }
    elseif (isset($_POST['delete_category_id'])) {
        $cat_id = (int)$_POST['delete_category_id'];
        try {
            $c_stmt = $pdo->prepare("SELECT name FROM project_categories WHERE id = ?");
            $c_stmt->execute([$cat_id]);
            $c_name = $c_stmt->fetchColumn();

            if ($c_name) {
                $s_check = $pdo->prepare("SELECT COUNT(*) FROM services WHERE category = ?");
                $s_check->execute([$c_name]);
                $s_count = $s_check->fetchColumn();

                if ($s_count > 0) {
                    $error_message = "Cannot delete category '{$c_name}' because {$s_count} project(s) are currently assigned to it.";
                } else {
                    $del_stmt = $pdo->prepare("DELETE FROM project_categories WHERE id = ?");
                    $del_stmt->execute([$cat_id]);
                    $success_message = "Category deleted successfully.";
                    log_activity('system', 'Deleted Category', "ID: $cat_id, Name: $c_name");
                }
            }
        } catch (PDOException $e) {
            $error_message = "Failed to delete category.";
        }
    }
    // -------------------------------------------------------------
    // TECH STACK ACTIONS
    // -------------------------------------------------------------
    elseif (isset($_POST['save_stack'])) {
        $stack_id = (int)($_POST['stack_id'] ?? 0);
        $stack_name = trim($_POST['stack_name'] ?? '');

        if (empty($stack_name)) {
            $error_message = "Tech stack name is required.";
        } else {
            $stack_slug = slugify($stack_name);
            try {
                if ($stack_id > 0) {
                    $check = $pdo->prepare("SELECT COUNT(*) FROM project_stacks WHERE (name = ? OR slug = ?) AND id != ?");
                    $check->execute([$stack_name, $stack_slug, $stack_id]);
                    if ($check->fetchColumn() > 0) {
                        $error_message = "Another tech stack with this name already exists.";
                    } else {
                        $stmt = $pdo->prepare("UPDATE project_stacks SET name = ?, slug = ? WHERE id = ?");
                        $stmt->execute([$stack_name, $stack_slug, $stack_id]);
                        $success_message = "Tech stack updated successfully.";
                        log_activity('system', 'Updated Tech Stack', "ID: $stack_id, Name: $stack_name");
                    }
                } else {
                    $check = $pdo->prepare("SELECT COUNT(*) FROM project_stacks WHERE name = ? OR slug = ?");
                    $check->execute([$stack_name, $stack_slug]);
                    if ($check->fetchColumn() > 0) {
                        $error_message = "A tech stack with this name already exists.";
                    } else {
                        $stmt = $pdo->prepare("INSERT INTO project_stacks (name, slug) VALUES (?, ?)");
                        $stmt->execute([$stack_name, $stack_slug]);
                        $success_message = "Tech stack created successfully.";
                        log_activity('system', 'Created Tech Stack', "Name: $stack_name");
                    }
                }
            } catch (PDOException $e) {
                $error_message = "Database error: " . $e->getMessage();
            }
        }
    }
    elseif (isset($_POST['delete_stack_id'])) {
        $stack_id = (int)$_POST['delete_stack_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM project_stacks WHERE id = ?");
            $stmt->execute([$stack_id]);
            $success_message = "Tech stack deleted successfully.";
            log_activity('system', 'Deleted Tech Stack', "ID: $stack_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete tech stack.";
        }
    }
    // -------------------------------------------------------------
    // PROJECT ACTIONS
    // -------------------------------------------------------------
    elseif (isset($_POST['delete_service_id'])) {
        $id = (int)$_POST['delete_service_id'];
        try {
            $img_stmt = $pdo->prepare("SELECT image, file_path, screenshots FROM services WHERE id = ?");
            $img_stmt->execute([$id]);
            $srv = $img_stmt->fetch();
            
            if ($srv) {
                if ($srv['image'] && file_exists(dirname(__DIR__) . '/' . $srv['image'])) {
                    if (strpos($srv['image'], 'seed') === false) {
                        delete_private_upload((string)$srv['image'], 'service');
                    }
                }
                if ($srv['file_path'] && file_exists(dirname(__DIR__) . '/' . $srv['file_path'])) {
                    delete_private_upload((string)$srv['file_path'], 'projects');
                }
                $shots = json_decode($srv['screenshots'], true) ?: [];
                foreach ($shots as $s) {
                    if ($s && file_exists(dirname(__DIR__) . '/' . $s)) {
                        if (strpos($s, 'project_') === false) {
                            delete_private_upload((string)$s, 'service');
                        }
                    }
                }
            }
            
            $stmt = $pdo->prepare("DELETE FROM services WHERE id = ?");
            $stmt->execute([$id]);
            $success_message = "Project deleted successfully.";
            log_activity('system', 'Deleted Project', "Project ID: $id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete project. Ensure foreign relationships are clean.";
        }
    }
    elseif (isset($_POST['save_keys'])) {
        $service_id = (int)$_POST['service_id'];
        $keys_text = trim($_POST['keys_text'] ?? '');
        $download_url_raw = trim($_POST['download_url'] ?? '');
        $download_url = $download_url_raw !== '' ? (safe_http_url($download_url_raw) ?? '') : '';
        if ($download_url_raw !== '' && $download_url === '') {
            $error_message = "Download URL must start with http:// or https://.";
        }
        
        if (empty($error_message) && $service_id > 0 && !empty($keys_text)) {
            $keys_array = preg_split('/[\r\n,]+/', $keys_text);
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("INSERT INTO product_keys (service_id, product_key, download_url, status) VALUES (?, ?, ?, 'available')");
                $count = 0;
                foreach ($keys_array as $k) {
                    $k = trim($k);
                    if (!empty($k)) {
                        $stmt->execute([$service_id, $k, $download_url ?: null]);
                        $count++;
                    }
                }
                $pdo->commit();
                $success_message = "$count new product key(s) added successfully.";
                log_activity('system', 'Bulk Added Product Keys', "Service ID: $service_id\nCount: $count");
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error_message = "Failed to save product keys: " . $e->getMessage();
            }
        } else {
            $error_message = "Please enter valid license keys.";
        }
    }
    elseif (isset($_POST['delete_key_id'])) {
        $key_id = (int)$_POST['delete_key_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM product_keys WHERE id = ?");
            $stmt->execute([$key_id]);
            $success_message = "License key deleted successfully.";
        } catch (PDOException $e) {
            $error_message = "Failed to delete license key.";
        }
    }
    elseif (isset($_POST['delete_all_keys_service_id'])) {
        $service_id = (int)$_POST['delete_all_keys_service_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM product_keys WHERE service_id = ?");
            $stmt->execute([$service_id]);
            $success_message = "All license keys for this project deleted successfully.";
            log_activity('system', 'Deleted All Product Keys', "Service ID: $service_id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete all license keys.";
        }
    }
    elseif (isset($_POST['save_service'])) {
        $id = (int)($_POST['service_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $short_desc = trim($_POST['short_description'] ?? '');
        $full_desc = trim($_POST['full_description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $pricing_type = in_array($_POST['pricing_type'] ?? '', ['free', 'pricing']) ? $_POST['pricing_type'] : 'pricing';

        // Check category rules
        $cat_check = $pdo->prepare("SELECT allow_free, allow_pricing, has_keys FROM project_categories WHERE name = ? OR slug = ? LIMIT 1");
        $cat_check->execute([$category, $category]);
        $cat_meta = $cat_check->fetch(PDO::FETCH_ASSOC);

        if ($cat_meta) {
            if ($cat_meta['allow_free'] && !$cat_meta['allow_pricing']) {
                $pricing_type = 'free';
            } elseif (!$cat_meta['allow_free'] && $cat_meta['allow_pricing']) {
                $pricing_type = 'pricing';
            }
        }
        
        if ($pricing_type === 'free') {
            $original_price = 0.0;
            $discounted_price = 0.0;
            $discount_start_time = null;
            $discount_end_time = null;
            $discount_is_free = 0;
            $price = 0.0;
        } else {
            $original_price = (float)($_POST['original_price'] ?? 0.0);
            $discounted_price_raw = trim((string)($_POST['discounted_price'] ?? ''));
            $discount_start_raw = trim((string)($_POST['discount_start_time'] ?? ''));
            $discount_end_raw = trim((string)($_POST['discount_end_time'] ?? ''));
            $discount_is_free = 0;

            $start_ts = $discount_start_raw !== '' ? strtotime($discount_start_raw) : false;
            $end_ts = $discount_end_raw !== '' ? strtotime($discount_end_raw) : false;

            $discount_start_time = $start_ts !== false ? date('Y-m-d H:i:s', $start_ts) : null;
            $discount_end_time = $end_ts !== false ? date('Y-m-d H:i:s', $end_ts) : null;

            if ($discount_start_raw !== '' && $start_ts === false) {
                $error_message = "Please enter a valid discount start date and time.";
            } elseif ($discount_end_raw !== '' && $end_ts === false) {
                $error_message = "Please enter a valid discount end date and time.";
            } elseif ($start_ts !== false && $end_ts !== false && $end_ts <= $start_ts) {
                $error_message = "Discount end date must be after the discount start date.";
            }

            if ($discounted_price_raw === '') {
                $discounted_price = 0.0;
                $discount_start_time = null;
                $discount_end_time = null;
            } else {
                $discounted_price = (float)$discounted_price_raw;
                if ($discounted_price < 0) {
                    $error_message = "Discount price cannot be negative.";
                } elseif ($original_price > 0 && $discounted_price > $original_price) {
                    $error_message = "Discount price cannot be greater than the original price.";
                } elseif (($discounted_price == 0.0 || ($original_price > 0 && abs($discounted_price - $original_price) < 0.005)) && $discount_start_time === null && $discount_end_time === null) {
                    $error_message = "Please select a discount start or end date for a 100% (Free Download) discount.";
                } elseif ($discounted_price == 0.0 || ($original_price > 0 && abs($discounted_price - $original_price) < 0.005)) {
                    $discount_is_free = 1;
                }
            }

            $resolved_pricing = resolve_service_pricing([
                'pricing_type' => 'pricing',
                'price' => $original_price,
                'original_price' => $original_price,
                'discounted_price' => $discounted_price,
                'discount_start_time' => $discount_start_time,
                'discount_end_time' => $discount_end_time,
                'discount_is_free' => $discount_is_free,
            ]);
            $price = $resolved_pricing['active_price'];
        }
        
        $demo_link_raw = trim($_POST['demo_link'] ?? '');
        $demo_link = $demo_link_raw !== '' ? (safe_http_url($demo_link_raw) ?? '') : '';
        $features = trim($_POST['features'] ?? ''); // Features is OPTIONAL

        // Process multiple tech stacks
        $selected_stacks = $_POST['tech_stacks'] ?? [];
        if (is_array($selected_stacks)) {
            $selected_stacks = array_filter(array_map('trim', $selected_stacks));
            $tech_stack = implode(', ', $selected_stacks);
        } else {
            $tech_stack = trim($_POST['tech_stack'] ?? '');
        }

        $featured = isset($_POST['featured']) ? 1 : 0;
        $best_seller = isset($_POST['best_seller']) ? 1 : 0;
        
        $image_path = $_POST['existing_image'] ?? '';
        $file_path = $_POST['existing_file'] ?? null;
        $has_file = (isset($_FILES['download_file']) && $_FILES['download_file']['error'] === UPLOAD_ERR_OK) || !empty($file_path);
        
        if ($pricing_type === 'pricing') {
            if (empty($title) || empty($short_desc) || empty($full_desc) || $original_price <= 0 || empty($category)) {
                $error_message = "Please fill in all required fields (*) and enter a positive price.";
            }
        } else {
            if (empty($title) || empty($short_desc) || empty($full_desc) || empty($category)) {
                $error_message = "Please fill in all required fields (*).";
            }
        }
        
        if (empty($error_message) && !$has_file) {
            $error_message = "A downloadable ZIP digital delivery file is required.";
        } elseif (empty($error_message)) {
            // 1. Primary image
            if (isset($_FILES['service_image']) && $_FILES['service_image']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['service_image'];
                $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'];
                $file_info = pathinfo($file['name']);
                $file_ext = strtolower($file_info['extension'] ?? '');
                
                if (in_array($file_ext, $allowed_exts)) {
                    $upload_dir = upload_subdir('service');
                    if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
                    
                    $new_filename = 'service_' . time() . '.' . $file_ext;
                    $dest_path = $upload_dir . $new_filename;
                    
                    if (move_uploaded_file($file['tmp_name'], $dest_path)) {
                        if ($id > 0 && $image_path && file_exists(dirname(__DIR__) . '/' . $image_path)) {
                            if (strpos($image_path, 'project_') === false) {
                                delete_private_upload((string)$image_path, 'service');
                            }
                        }
                        $image_path = 'uploads/service/' . $new_filename;
                    }
                } else {
                    $error_message = "Invalid image type. Accepted formats: JPG, JPEG, PNG, WEBP.";
                }
            }
            
            // 2. Download ZIP
            if (empty($error_message) && isset($_FILES['download_file']) && $_FILES['download_file']['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES['download_file'];
                $allowed_file_exts = ['zip', 'rar', 'pdf', 'tar', 'gz', '7z'];
                $file_info = pathinfo($file['name']);
                $file_ext = strtolower($file_info['extension'] ?? '');
                
                if (in_array($file_ext, $allowed_file_exts)) {
                    $upload_dir = upload_subdir('projects');
                    if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
                    
                    $new_filename = 'project_' . time() . '_' . uniqid() . '.' . $file_ext;
                    $dest_path = $upload_dir . $new_filename;
                    
                    if (move_uploaded_file($file['tmp_name'], $dest_path)) {
                        if ($id > 0 && $file_path && file_exists(dirname(__DIR__) . '/' . $file_path)) {
                            delete_private_upload((string)$file_path, 'projects');
                        }
                        $file_path = 'uploads/projects/' . $new_filename;
                    }
                } else {
                    $error_message = "Invalid file type. Accepted: ZIP, RAR, PDF, 7Z, TAR, GZ.";
                }
            }
            
            // 3. Screenshots (5 slots)
            $screenshots = [];
            if (empty($error_message)) {
                for ($i = 1; $i <= 5; $i++) {
                    $slot_key = "portfolio_img_" . $i;
                    $remove_key = "remove_portfolio_img_" . $i;
                    $existing_path = $_POST["existing_portfolio_img_" . $i] ?? '';
                    
                    if (isset($_POST[$remove_key]) && $_POST[$remove_key] === '1') {
                        if ($existing_path && file_exists(dirname(__DIR__) . '/' . $existing_path)) {
                            if (strpos($existing_path, 'project_') === false) {
                                delete_private_upload((string)$existing_path, 'service');
                            }
                        }
                        continue;
                    }
                    
                    $path = $existing_path;
                    if (isset($_FILES[$slot_key]) && $_FILES[$slot_key]['error'] === UPLOAD_ERR_OK) {
                        $file = $_FILES[$slot_key];
                        $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'];
                        $file_info = pathinfo($file['name']);
                        $file_ext = strtolower($file_info['extension'] ?? '');
                        
                        if (in_array($file_ext, $allowed_exts)) {
                            $upload_dir = upload_subdir('service');
                            if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
                            $new_filename = 'portfolio_' . time() . '_slot' . $i . '_' . uniqid() . '.' . $file_ext;
                            $dest_path = $upload_dir . $new_filename;
                            
                            if (move_uploaded_file($file['tmp_name'], $dest_path)) {
                                if ($existing_path && file_exists(dirname(__DIR__) . '/' . $existing_path)) {
                                    if (strpos($existing_path, 'project_') === false) {
                                        delete_private_upload((string)$existing_path, 'service');
                                    }
                                }
                                $path = 'uploads/service/' . $new_filename;
                            }
                        } else {
                            $error_message = "Invalid image type for Portfolio slot $i.";
                        }
                    }
                    if (!empty($path)) {
                        $screenshots[] = $path;
                    }
                }
            }
            $screenshots_json = json_encode($screenshots);
            
            if (empty($image_path) && empty($error_message)) {
                $error_message = "Primary catalog image is required.";
            }
            
            if (empty($error_message)) {
                if ($id > 0) {
                    try {
                        if ($has_discount_start_col) {
                            $stmt = $pdo->prepare("
                                UPDATE services 
                                SET title = ?, short_description = ?, full_description = ?, price = ?, category = ?, 
                                    image = ?, demo_link = ?, features = ?, tech_stack = ?, featured = ?, best_seller = ?,
                                    original_price = ?, discounted_price = ?, discount_start_time = ?, discount_end_time = ?, discount_is_free = ?, file_path = ?, screenshots = ?, pricing_type = ? 
                                WHERE id = ?
                            ");
                            $stmt->execute([
                                $title, $short_desc, $full_desc, $price, $category, 
                                $image_path, $demo_link ?: null, $features, $tech_stack, $featured, $best_seller,
                                $original_price, $discounted_price, $discount_start_time, $discount_end_time, $discount_is_free, $file_path, $screenshots_json, $pricing_type, $id
                            ]);
                        } else {
                            $stmt = $pdo->prepare("
                                UPDATE services 
                                SET title = ?, short_description = ?, full_description = ?, price = ?, category = ?, 
                                    image = ?, demo_link = ?, features = ?, tech_stack = ?, featured = ?, best_seller = ?,
                                    original_price = ?, discounted_price = ?, discount_end_time = ?, file_path = ?, screenshots = ?, pricing_type = ? 
                                WHERE id = ?
                            ");
                            $stmt->execute([
                                $title, $short_desc, $full_desc, $price, $category, 
                                $image_path, $demo_link ?: null, $features, $tech_stack, $featured, $best_seller,
                                $original_price, $discounted_price, $discount_end_time, $file_path, $screenshots_json, $pricing_type, $id
                            ]);
                        }
                        $success_message = "Project updated successfully.";
                        if (!$has_discount_start_col && $discount_start_time !== null) {
                            $success_message .= " Note: Run the database migration to add discount_start_time to save start dates.";
                        }
                        log_activity('system', 'Updated Project', "ID: $id, Title: $title");
                    } catch (PDOException $e) {
                        $error_message = "Failed to update project: " . $e->getMessage();
                    }
                } else {
                    try {
                        if ($has_discount_start_col) {
                            $stmt = $pdo->prepare("
                                INSERT INTO services 
                                (title, short_description, full_description, price, category, image, demo_link, features, 
                                 tech_stack, featured, best_seller, original_price, discounted_price, discount_start_time, discount_end_time, discount_is_free, file_path, screenshots, pricing_type) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $title, $short_desc, $full_desc, $price, $category, 
                                $image_path, $demo_link ?: null, $features, $tech_stack, $featured, $best_seller,
                                $original_price, $discounted_price, $discount_start_time, $discount_end_time, $discount_is_free, $file_path, $screenshots_json, $pricing_type
                            ]);
                        } else {
                            $stmt = $pdo->prepare("
                                INSERT INTO services 
                                (title, short_description, full_description, price, category, image, demo_link, features, 
                                 tech_stack, featured, best_seller, original_price, discounted_price, discount_end_time, file_path, screenshots, pricing_type) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $title, $short_desc, $full_desc, $price, $category, 
                                $image_path, $demo_link ?: null, $features, $tech_stack, $featured, $best_seller,
                                $original_price, $discounted_price, $discount_end_time, $file_path, $screenshots_json, $pricing_type
                            ]);
                        }
                        $success_message = "Project added successfully.";
                        if (!$has_discount_start_col && $discount_start_time !== null) {
                            $success_message .= " Note: Run the database migration to add discount_start_time to save start dates.";
                        }
                        log_activity('system', 'Created Project', "Title: $title");
                    } catch (PDOException $e) {
                        $error_message = "Failed to create project: " . $e->getMessage();
                    }
                }
            }
        }
    }
    
    // Clear homepage cache on modifications
    if (!empty($success_message)) {
        @unlink(dirname(__DIR__) . '/db/cache_homepage.json');
    }

    admin_prg_redirect(
        'flash_services',
        $success_message,
        $error_message,
        'services?section=' . urlencode($section) . '&view=' . urlencode($view)
    );
}

// Fetch DB resources
$db_categories = get_project_categories($pdo);
$categories_by_name = [];
foreach ($db_categories as $c) {
    $categories_by_name[$c['name']] = $c;
    $categories_by_name[$c['slug']] = $c;
}

$db_stacks = get_project_stacks($pdo);

try {
    $stmt = $pdo->query("SELECT * FROM services ORDER BY id DESC");
    $services = $stmt->fetchAll();
} catch (PDOException $e) {
    $services = [];
}

$page_title = "Services, Categories & Tech Stacks";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';
?>

<div class="admin-workspace space-y-6">
    <!-- Top Header Banner -->
    <div class="workspace-heading settings-heading flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-200 pb-4">
        <div>
            <span class="workspace-eyebrow">Marketplace</span>
                <h1 class="font-heading font-extrabold text-2xl text-slate-900">Projects</h1>
            <p class="text-xs text-slate-400 mt-1">Manage marketplace products, category rules (Free/Pricing/Keys), and technology stacks</p>
        </div>
        <div class="text-xs text-slate-400 flex items-center gap-3">
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 font-semibold text-slate-600">
                <span class="iconify text-indigo-500" data-icon="solar:box-bold"></span> <?php echo count($services); ?> Products
            </span>
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 font-semibold text-slate-600">
                <span class="iconify text-amber-500" data-icon="solar:folder-with-files-bold"></span> <?php echo count($db_categories); ?> Categories
            </span>
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 font-semibold text-slate-600">
                <span class="iconify text-cyan-500" data-icon="solar:code-square-bold"></span> <?php echo count($db_stacks); ?> Stacks
            </span>
        </div>
    </div>

    <!-- Alert triggers -->
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-error text-xs mb-4"><?php echo h($error_message); ?></div>
    <?php endif; ?>
    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success text-xs mb-4"><?php echo h($success_message); ?></div>
    <?php endif; ?>

    <!-- In-Page Layout: Sub-Sidebar Navigation on the Left, Content on the Right -->
    <div class="workspace-project-layout">
        
        <!-- ============================================== -->
        <!-- SUB-SIDEBAR NAVIGATION PANEL -->
        <!-- ============================================== -->


        <!-- ============================================== -->
        <!-- MAIN CONTENT AREA -->
        <!-- ============================================== -->
        <main class="flex-1 w-full min-w-0">

            <?php if ($section === 'categories'): ?>
                <!-- ============================================== -->
                <!-- SECTION: CATEGORIES CRUD -->
                <!-- ============================================== -->
                <?php if ($view === 'add'): ?>
                    <!-- ADD CATEGORY -->
                    <div class="workspace-card bg-white rounded-2xl border border-slate-200/60 p-6 sm:p-8 shadow-sm">
                        <div class="border-b border-slate-100 pb-4 mb-6">
                            <h3 class="font-heading font-extrabold text-lg text-slate-900">Add New Category</h3>
                            <p class="text-xs text-slate-400 mt-1">Create a new project category and define its download, pricing, and license key permissions</p>
                        </div>

                        <form method="POST" action="services?section=categories&view=add" class="space-y-6 text-left max-w-xl">
                            <input type="hidden" name="save_category" value="1">
                            <input type="hidden" name="category_id" value="0">
                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">

                            <!-- Category Name -->
                            <div class="space-y-1">
                                <label for="add-cat-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">
                                    Category Name <span class="text-rose-500">*</span>
                                </label>
                                <input type="text" id="add-cat-name" name="category_name" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-indigo-600 transition-colors" placeholder="e.g. Full Stack, AI Tools, Scripts" required>
                            </div>

                            <!-- Checkboxes for Options -->
                            <div class="p-5 bg-slate-50 rounded-2xl border border-slate-200/50 space-y-4">
                                <span class="text-[10px] font-bold uppercase tracking-widest text-slate-500 block border-b pb-1.5">Category Capabilities & Rules</span>
                                
                                <label class="flex items-start gap-3 cursor-pointer select-none">
                                    <input type="checkbox" name="allow_free" value="1" checked class="w-4 h-4 mt-0.5 rounded text-emerald-600 accent-emerald-600 cursor-pointer">
                                    <div>
                                        <span class="text-xs font-bold text-slate-800 block">1) Allow Free Download</span>
                                        <span class="text-[11px] text-slate-400">Projects in this category can be offered as a free digital download.</span>
                                    </div>
                                </label>

                                <label class="flex items-start gap-3 cursor-pointer select-none">
                                    <input type="checkbox" name="allow_pricing" value="1" checked class="w-4 h-4 mt-0.5 rounded text-indigo-600 accent-indigo-600 cursor-pointer">
                                    <div>
                                        <span class="text-xs font-bold text-slate-800 block">2) Allow Pricing (Paid)</span>
                                        <span class="text-[11px] text-slate-400">Projects in this category can be purchased with commercial pricing.</span>
                                    </div>
                                </label>

                                <label class="flex items-start gap-3 cursor-pointer select-none border-t border-slate-200/60 pt-3">
                                    <input type="checkbox" name="has_keys" value="1" class="w-4 h-4 mt-0.5 rounded text-purple-600 accent-purple-600 cursor-pointer">
                                    <div>
                                        <span class="text-xs font-bold text-slate-800 block">3) Contains License Keys</span>
                                        <span class="text-[11px] text-slate-400">When enabled, project view allows adding, managing, and provisioning product keys.</span>
                                    </div>
                                </label>
                            </div>

                            <button type="submit" class="btn-primary py-3 rounded-xl w-full shadow-lg font-bold text-sm cursor-pointer flex items-center justify-center gap-2">
                                <span class="iconify text-lg" data-icon="solar:add-circle-bold"></span> Create Category
                            </button>
                        </form>
                    </div>

                <?php elseif ($view === 'edit'): ?>
                    <!-- EDIT CATEGORIES (Cards Grid) -->
                    <div class="space-y-4">
                        <div class="flex justify-between items-center">
                            <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Select a category card to edit</span>
                            <span class="text-xs font-bold text-amber-600"><?php echo count($db_categories); ?> Categories Total</span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                            <?php foreach ($db_categories as $cat): 
                                $cat_proj_stmt = $pdo->prepare("SELECT COUNT(*) FROM services WHERE category = ? OR category = ?");
                                $cat_proj_stmt->execute([$cat['name'], $cat['slug']]);
                                $cat_proj_count = $cat_proj_stmt->fetchColumn();
                            ?>
                                <div class="workspace-card bg-white rounded-2xl border border-slate-200/60 p-5 shadow-sm flex flex-col justify-between space-y-4">
                                    <div>
                                        <div class="flex items-start justify-between gap-2">
                                            <h4 class="font-bold text-slate-900 text-base"><?php echo h($cat['name']); ?></h4>
                                            <span class="text-[10px] font-mono px-2 py-0.5 rounded-md bg-slate-100 text-slate-500"><?php echo h($cat['slug']); ?></span>
                                        </div>
                                        <p class="text-xs text-slate-400 mt-1"><?php echo $cat_proj_count; ?> linked project(s)</p>

                                        <div class="flex flex-wrap gap-1.5 mt-3 pt-3 border-t border-slate-100">
                                            <?php if ($cat['allow_free']): ?>
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-600 border border-emerald-200/50">Free</span>
                                            <?php endif; ?>
                                            <?php if ($cat['allow_pricing']): ?>
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-600 border border-indigo-200/50">Pricing</span>
                                            <?php endif; ?>
                                            <?php if ($cat['has_keys']): ?>
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-50 text-purple-600 border border-purple-200/50">Contains Keys</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <button type="button" onclick='openCategoryModal(<?php echo htmlspecialchars(json_encode($cat), ENT_QUOTES, "UTF-8"); ?>)' class="w-full btn-secondary py-2.5 rounded-xl font-bold text-xs flex items-center justify-center gap-1.5 cursor-pointer">
                                        <span class="iconify" data-icon="solar:pen-bold"></span> Edit Category
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                <?php else: ?>
                    <!-- VIEW CATEGORIES (Table) -->
                    <div class="workspace-card bg-white rounded-2xl border border-slate-200/60 overflow-hidden shadow-sm">
                        <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                            <h3 class="font-heading font-extrabold text-base text-slate-900">Categories Management</h3>
                            <a href="services?section=categories&view=add" class="btn-primary px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5">
                                <span class="iconify" data-icon="solar:add-circle-bold"></span> Add Category
                            </a>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="workspace-table w-full text-left text-xs border-collapse">
                                <thead>
                                    <tr class="border-b border-slate-200 bg-slate-50/50 font-bold uppercase tracking-wider text-slate-400">
                                        <th class="p-4">Category Name</th>
                                        <th class="p-4">Slug</th>
                                        <th class="p-4">Allowed Formats</th>
                                        <th class="p-4">License Keys</th>
                                        <th class="p-4">Projects</th>
                                        <th class="p-4 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($db_categories) > 0): ?>
                                        <?php foreach ($db_categories as $cat): 
                                            $cat_proj_stmt = $pdo->prepare("SELECT COUNT(*) FROM services WHERE category = ? OR category = ?");
                                            $cat_proj_stmt->execute([$cat['name'], $cat['slug']]);
                                            $cat_proj_count = $cat_proj_stmt->fetchColumn();
                                        ?>
                                            <tr class="border-b border-slate-100 hover:bg-slate-50/20 last:border-none transition-colors">
                                                <td class="p-4 font-bold text-slate-900"><?php echo h($cat['name']); ?></td>
                                                <td class="p-4 font-mono text-slate-400 text-[11px]"><?php echo h($cat['slug']); ?></td>
                                                <td class="p-4">
                                                    <div class="flex items-center gap-1.5">
                                                        <?php if ($cat['allow_free']): ?>
                                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-600 border border-emerald-200/50">Free</span>
                                                        <?php endif; ?>
                                                        <?php if ($cat['allow_pricing']): ?>
                                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-600 border border-indigo-200/50">Pricing</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                                <td class="p-4">
                                                    <?php if ($cat['has_keys']): ?>
                                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-50 text-purple-600 border border-purple-200/50">
                                                            <span class="iconify" data-icon="solar:key-bold"></span> Contains Keys
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="text-slate-400 text-[11px]">None</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="p-4 font-semibold text-slate-700"><?php echo $cat_proj_count; ?></td>
                                                <td class="p-4 text-right space-x-1">
                                                    <button type="button" onclick='openCategoryModal(<?php echo htmlspecialchars(json_encode($cat), ENT_QUOTES, "UTF-8"); ?>)' class="text-indigo-600 hover:text-indigo-800 p-1.5 rounded-lg hover:bg-indigo-50 cursor-pointer" title="Edit Category">
                                                        <span class="iconify text-base" data-icon="solar:pen-bold"></span>
                                                    </button>
                                                    <button type="button" onclick="openDeleteCategoryModal('<?php echo $cat['id']; ?>', '<?php echo h(addslashes($cat['name'])); ?>')" class="text-red-500 hover:text-red-700 p-1.5 rounded-lg hover:bg-red-50 cursor-pointer" title="Delete Category">
                                                        <span class="iconify text-base" data-icon="solar:trash-bin-trash-bold"></span>
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-10 text-slate-400">No categories found.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

            <?php elseif ($section === 'stacks'): ?>
                <!-- ============================================== -->
                <!-- SECTION: TECH STACKS CRUD -->
                <!-- ============================================== -->
                <?php if ($view === 'add'): ?>
                    <!-- ADD TECH STACK -->
                    <div class="workspace-card bg-white rounded-2xl border border-slate-200/60 p-6 sm:p-8 shadow-sm">
                        <div class="border-b border-slate-100 pb-4 mb-6">
                            <h3 class="font-heading font-extrabold text-lg text-slate-900">Add New Tech Stack</h3>
                            <p class="text-xs text-slate-400 mt-1">Create a new reusable technology stack badge for marketplace projects</p>
                        </div>

                        <form method="POST" action="services?section=stacks&view=add" class="space-y-6 text-left max-w-xl">
                            <input type="hidden" name="save_stack" value="1">
                            <input type="hidden" name="stack_id" value="0">
                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">

                            <div class="space-y-1">
                                <label for="add-stack-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">
                                    Tech Stack Name <span class="text-rose-500">*</span>
                                </label>
                                <input type="text" id="add-stack-name" name="stack_name" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-cyan-600 transition-colors" placeholder="e.g. PHP / Laravel, React, Tailwind CSS" required>
                            </div>

                            <button type="submit" class="btn-primary py-3 rounded-xl w-full shadow-lg font-bold text-sm cursor-pointer flex items-center justify-center gap-2">
                                <span class="iconify text-lg" data-icon="solar:add-circle-bold"></span> Add Tech Stack
                            </button>
                        </form>
                    </div>

                <?php elseif ($view === 'edit'): ?>
                    <!-- EDIT TECH STACKS (Cards Grid) -->
                    <div class="space-y-4">
                        <div class="flex justify-between items-center">
                            <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Select a stack to edit</span>
                            <span class="text-xs font-bold text-cyan-600"><?php echo count($db_stacks); ?> Tech Stacks Total</span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                            <?php foreach ($db_stacks as $stk): ?>
                                <div class="workspace-card bg-white rounded-2xl border border-slate-200/60 p-4 shadow-sm flex flex-col justify-between space-y-3">
                                    <div>
                                        <span class="iconify text-2xl text-cyan-500 mb-2" data-icon="solar:code-square-bold"></span>
                                        <h4 class="font-bold text-slate-900 text-sm"><?php echo h($stk['name']); ?></h4>
                                        <span class="text-[10px] font-mono text-slate-400"><?php echo h($stk['slug']); ?></span>
                                    </div>

                                    <button type="button" onclick='openStackModal(<?php echo htmlspecialchars(json_encode($stk), ENT_QUOTES, "UTF-8"); ?>)' class="w-full btn-secondary py-2 rounded-xl font-bold text-xs flex items-center justify-center gap-1 cursor-pointer">
                                        <span class="iconify" data-icon="solar:pen-bold"></span> Edit Stack
                                    </button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                <?php else: ?>
                    <!-- VIEW TECH STACKS (Table) -->
                    <div class="workspace-card bg-white rounded-2xl border border-slate-200/60 overflow-hidden shadow-sm">
                        <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                            <h3 class="font-heading font-extrabold text-base text-slate-900">Tech Stacks Management</h3>
                            <a href="services?section=stacks&view=add" class="btn-primary px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5">
                                <span class="iconify" data-icon="solar:add-circle-bold"></span> Add Tech Stack
                            </a>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="workspace-table w-full text-left text-xs border-collapse">
                                <thead>
                                    <tr class="border-b border-slate-200 bg-slate-50/50 font-bold uppercase tracking-wider text-slate-400">
                                        <th class="p-4">Stack Name</th>
                                        <th class="p-4">Slug Identifier</th>
                                        <th class="p-4">Created Date</th>
                                        <th class="p-4 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($db_stacks) > 0): ?>
                                        <?php foreach ($db_stacks as $stk): ?>
                                            <tr class="border-b border-slate-100 hover:bg-slate-50/20 last:border-none transition-colors">
                                                <td class="p-4 font-bold text-slate-900 flex items-center gap-2">
                                                    <span class="iconify text-cyan-500 text-base" data-icon="solar:code-square-bold"></span>
                                                    <span><?php echo h($stk['name']); ?></span>
                                                </td>
                                                <td class="p-4 font-mono text-slate-400 text-[11px]"><?php echo h($stk['slug']); ?></td>
                                                <td class="p-4 text-slate-400"><?php echo date('d M Y', strtotime($stk['created_at'])); ?></td>
                                                <td class="p-4 text-right space-x-1">
                                                    <button type="button" onclick='openStackModal(<?php echo htmlspecialchars(json_encode($stk), ENT_QUOTES, "UTF-8"); ?>)' class="text-cyan-600 hover:text-cyan-800 p-1.5 rounded-lg hover:bg-cyan-50 cursor-pointer" title="Edit Stack">
                                                        <span class="iconify text-base" data-icon="solar:pen-bold"></span>
                                                    </button>
                                                    <button type="button" onclick="openDeleteStackModal('<?php echo $stk['id']; ?>', '<?php echo h(addslashes($stk['name'])); ?>')" class="text-red-500 hover:text-red-700 p-1.5 rounded-lg hover:bg-red-50 cursor-pointer" title="Delete Stack">
                                                        <span class="iconify text-base" data-icon="solar:trash-bin-trash-bold"></span>
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center py-10 text-slate-400">No tech stacks added yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <!-- ============================================== -->
                <!-- SECTION: PROJECTS CRUD -->
                <!-- ============================================== -->
                <?php if ($view === 'add'): ?>
                    <!-- TAB: ADD PRODUCT -->
                    <div class="workspace-card bg-white rounded-2xl border border-slate-200/50 p-6 sm:p-8 shadow-sm">
                        <div class="border-b border-slate-100 pb-4 mb-6">
                            <h3 class="font-heading font-extrabold text-lg text-slate-900">Add New Marketplace Project</h3>
                            <p class="text-xs text-slate-400 mt-1">Publish a new digital project. Pricing options adapt to the selected category rules.</p>
                        </div>

                        <form method="POST" action="services?section=projects&view=add" enctype="multipart/form-data" class="space-y-6 text-left">
                            <input type="hidden" name="save_service" value="1">
                            <input type="hidden" name="service_id" value="0">
                            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">

                            <!-- Category Selection First (Determines Pricing Rules) -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <!-- Title -->
                                <div class="space-y-1">
                                    <label for="add-srv-title" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                                        Service / Project Title <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="text" id="add-srv-title" name="title" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a]" placeholder="e.g. Enterprise SaaS Management Suite" required>
                                </div>

                                <!-- Category Selection from DB -->
                                <div class="flex flex-col space-y-1">
                                    <label for="add-srv-category" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                                        Category <span class="text-rose-500">*</span>
                                    </label>
                                    <select id="add-srv-category" name="category" onchange="onCategoryChange('add')" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors cursor-pointer" required>
                                        <option value="" disabled selected >Select Category *</option>
                                        <?php foreach ($db_categories as $cat): ?>
                                            <option value="<?php echo h($cat['name']); ?>" data-allow-free="<?php echo (int)$cat['allow_free']; ?>" data-allow-pricing="<?php echo (int)$cat['allow_pricing']; ?>" data-has-keys="<?php echo (int)$cat['has_keys']; ?>" >
                                                <?php echo h($cat['name']); ?> <?php echo $cat['has_keys'] ? '(Keys Enabled)' : ''; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <!-- Radio Buttons: Free Download vs Pricing (Adapts to Category) -->
                            <div class="space-y-2">
                                <label class="block text-[11px] font-bold uppercase tracking-widest text-[#7a7a7a]">
                                    Product Pricing Option <span class="text-rose-500">*</span>
                                </label>
                                <div class="flex flex-wrap items-center gap-6 p-4 bg-slate-50 rounded-2xl border border-slate-200">
                                    <label id="add-pricing-label-free" class="flex items-center gap-2.5 cursor-pointer font-semibold text-sm text-slate-700">
                                        <input type="radio" id="add-pricing-type-free" name="pricing_type" value="free" class="w-4 h-4 text-emerald-600 accent-emerald-600 cursor-pointer" onchange="togglePricingSection(this.value, 'add')">
                                        <span class="flex items-center gap-1.5"><span class="iconify text-emerald-600 text-base" data-icon="solar:download-square-bold"></span> 1) Free Download</span>
                                    </label>
                                    <label id="add-pricing-label-pricing" class="flex items-center gap-2.5 cursor-pointer font-semibold text-sm text-slate-700">
                                        <input type="radio" id="add-pricing-type-pricing" name="pricing_type" value="pricing" checked class="w-4 h-4 text-indigo-600 accent-indigo-600 cursor-pointer" onchange="togglePricingSection(this.value, 'add')">
                                        <span class="flex items-center gap-1.5"><span class="iconify text-indigo-600 text-base" data-icon="solar:tag-price-bold"></span> 2) Pricing</span>
                                    </label>
                                </div>
                            </div>

                            <!-- Pricing Tier Configurations Container -->
                            <div id="add-pricing-fields-container" class="bg-slate-50 p-5 rounded-2xl border border-slate-200/50 space-y-4">
                                <div class="flex flex-wrap items-center justify-between gap-2 border-b pb-1.5">
                                    <span class="text-[10px] font-bold uppercase tracking-widest text-indigo-600">Pricing & Promotional Discounts</span>
                                    <span class="text-[10px] text-slate-400">Tip: Enter <strong>same as Original</strong> (or <strong>0</strong>) with dates for <strong>100% OFF (Free Download)</strong></span>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                                    <div class="space-y-1">
                                        <label for="add-srv-original-price" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                                            Original Price (PKR) <span class="text-rose-500">*</span>
                                        </label>
                                        <input type="number" step="0.01" min="0" id="add-srv-original-price" name="original_price" oninput="updateDiscountPreview('add')" class="w-full px-4 py-2 bg-white rounded-full border border-[#e0e0e0] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc]" placeholder="15000">
                                    </div>
                                    <div class="space-y-1">
                                        <label for="add-srv-discounted-price" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Discount Price (PKR)</label>
                                        <input type="number" step="0.01" min="0" id="add-srv-discounted-price" name="discounted_price" oninput="updateDiscountPreview('add')" class="w-full px-4 py-2 bg-white rounded-full border border-[#e0e0e0] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc]" placeholder="12000 or 0 for Free">
                                    </div>
                                    <div class="space-y-1">
                                        <label for="add-srv-discount-start" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Discount Start Date</label>
                                        <input type="datetime-local" data-admin-picker="datetime" id="add-srv-discount-start" name="discount_start_time" onchange="updateDiscountPreview('add')" class="w-full px-4 py-2 bg-white rounded-full border border-[#e0e0e0] text-xs outline-none text-[#1d1d1f] focus:border-[#0066cc]">
                                    </div>
                                    <div class="space-y-1">
                                        <label for="add-srv-discount-end" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Discount End Date</label>
                                        <input type="datetime-local" data-admin-picker="datetime" id="add-srv-discount-end" name="discount_end_time" onchange="updateDiscountPreview('add')" class="w-full px-4 py-2 bg-white rounded-full border border-[#e0e0e0] text-xs outline-none text-[#1d1d1f] focus:border-[#0066cc]">
                                    </div>
                                </div>
                                <div id="add-discount-preview" class="hidden flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs"></div>
                            </div>

                            <!-- Multiple Tech Stacks Selection -->
                            <div class="space-y-1.5">
                                <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">
                                    Tech Stacks <span class="text-rose-500">*</span> (Select Multiple)
                                </label>
                                <div class="flex flex-wrap gap-2 p-3.5 bg-[#fafafc] rounded-2xl border border-[#e0e0e0] max-h-40 overflow-y-auto">
                                    <?php foreach ($db_stacks as $stk): ?>
                                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-white border border-slate-200 cursor-pointer hover:border-indigo-500 transition-colors">
                                            <input type="checkbox" name="tech_stacks[]" value="<?php echo h($stk['name']); ?>" class="w-3.5 h-3.5 text-indigo-600 rounded accent-indigo-600">
                                            <span><?php echo h($stk['name']); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Live Demo & Digital Delivery File -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="space-y-1">
                                    <label for="add-srv-demo" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Live Demo Link (optional)</label>
                                    <input type="url" id="add-srv-demo" name="demo_link" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] placeholder:text-[#7a7a7a]" placeholder="https://demo.com">
                                </div>
                                <div class="space-y-1">
                                    <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                                        Digital Delivery File (.ZIP) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="file" name="download_file" id="add-srv-file" required class="w-full px-3 py-2 border border-dashed border-[#e0e0e0] bg-[#fafafc] rounded-xl text-[10px] focus:outline-none file:mr-2 file:py-0.5 file:px-1.5 file:border-0 file:text-[10px] file:font-semibold file:bg-[#0066cc]/10 file:text-[#0066cc]">
                                </div>
                            </div>

                            <!-- Short description -->
                            <div class="space-y-1">
                                <label for="add-srv-short" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                                    Short Description <span class="text-rose-500">*</span>
                                </label>
                                <input type="text" id="add-srv-short" name="short_description" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] placeholder:text-[#7a7a7a]" placeholder="Brief one-line summary" required>
                            </div>

                            <!-- Full description -->
                            <div class="space-y-1">
                                <label for="add-srv-full" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                                    Full Description <span class="text-rose-500">*</span>
                                </label>
                                <textarea id="add-srv-full" name="full_description" rows="3" class="w-full px-4 py-3 rounded-xl border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] placeholder:text-[#7a7a7a]" placeholder="Enter complete project details..." required></textarea>
                            </div>

                            <!-- Core Features (OPTIONAL) -->
                            <div class="space-y-1">
                                <label for="add-srv-feats" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                                    Core Features (comma-separated list) <span class="text-xs text-slate-400 font-normal lowercase">(optional)</span>
                                </label>
                                <input type="text" id="add-srv-feats" name="features" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] placeholder:text-[#7a7a7a]">
                            </div>

                            <!-- Media Management -->
                            <div class="bg-slate-50 p-5 rounded-2xl border border-slate-200/50 space-y-4">
                                <span class="text-[10px] font-bold uppercase tracking-widest text-indigo-600 block border-b pb-1.5">Project Screenshots & Media</span>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div class="space-y-1">
                                        <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                                            Featured Card Banner (Primary Image) <span class="text-rose-500">*</span>
                                        </label>
                                        <input type="file" name="service_image" id="add-srv-image" required class="w-full px-3 py-2 border border-dashed border-[#e0e0e0] bg-white rounded-xl text-[10px] focus:outline-none file:mr-2 file:py-0.5 file:px-1.5 file:border-0 file:text-[10px] file:font-semibold file:bg-[#0066cc]/10 file:text-[#0066cc]">
                                    </div>
                                    <div class="space-y-2 col-span-2">
                                        <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Portfolio Showcase (Up to 5 screenshots)</label>
                                        <div class="grid grid-cols-1 sm:grid-cols-5 gap-3">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <div class="workspace-card bg-white p-3 border border-slate-200/40 rounded-xl space-y-2 text-center">
                                                    <span class="text-[9px] font-bold text-slate-400 uppercase tracking-widest block border-b pb-1 font-mono">Slot <?php echo $i; ?></span>
                                                    <input type="file" name="portfolio_img_<?php echo $i; ?>" class="w-full text-[8px] text-slate-400 file:py-0.5 file:px-1.5 file:rounded file:border-0 file:bg-indigo-50 file:text-indigo-600 file:text-[8px] file:font-semibold">
                                                </div>
                                            <?php endfor; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Badges -->
                            <div class="flex items-center gap-6 text-sm text-slate-500">
                                <label class="flex items-center gap-2 cursor-pointer select-none">
                                    <input type="checkbox" name="featured" value="1" class="w-4 h-4 rounded accent-[#0066cc]">
                                    Feature on Homepage
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer select-none">
                                    <input type="checkbox" name="best_seller" value="1" class="w-4 h-4 rounded accent-[#0066cc]">
                                    Mark as Best Seller
                                </label>
                            </div>

                            <button type="submit" class="btn-primary py-3.5 rounded-xl w-full mt-2 shadow-lg font-bold text-sm cursor-pointer flex items-center justify-center gap-2">
                                <span class="iconify text-lg" data-icon="solar:add-circle-bold"></span> Publish Product
                            </button>
                        </form>
                    </div>

                <?php elseif ($view === 'edit'): ?>
                    <!-- TAB: EDIT PRODUCTS (Cards Grid) -->
                    <div class="space-y-4">
                        <div class="flex justify-between items-center">
                            <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Select a product card to edit details</span>
                            <span class="text-xs font-bold text-indigo-600"><?php echo count($services); ?> Products Total</span>
                        </div>

                        <?php if (count($services) > 0): ?>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                                <?php foreach ($services as $srv): 
                                    $pricing = resolve_service_pricing($srv);
                                    $is_free = $pricing['is_free'];
                                    $has_promo_display = in_array($pricing['discount_status'], ['active', 'scheduled'], true);
                                ?>
                                    <div class="workspace-card bg-white rounded-2xl border border-slate-200/60 overflow-hidden shadow-sm hover:shadow-md transition-all flex flex-col group">
                                        <!-- Banner Image -->
                                        <div class="relative aspect-video w-full bg-slate-100 overflow-hidden shrink-0 border-b border-slate-100">
                                            <img loading="lazy" decoding="async" src="<?php echo '../' . h($srv['image']); ?>" alt="<?php echo h($srv['title']); ?>" class="w-full h-full object-cover group-hover:scale-103 transition-transform duration-300">
                                            <div class="absolute top-2.5 left-2.5">
                                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider bg-black/60 backdrop-blur-xs text-white border border-white/20">
                                                    <?php echo h($srv['category']); ?>
                                                </span>
                                            </div>
                                            <div class="absolute top-2.5 right-2.5 flex flex-col items-end gap-1">
                                                <?php if ($is_free): ?>
                                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-500 text-white shadow-sm">
                                                        <span class="iconify" data-icon="solar:download-square-bold"></span> Free
                                                    </span>
                                                <?php elseif ($pricing['is_100_discount']): ?>
                                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-600 text-white shadow-sm">
                                                        100% OFF · Free
                                                    </span>
                                                <?php elseif ($pricing['is_discounted']): ?>
                                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-600 text-white shadow-sm">
                                                        Rs. <?php echo number_format($pricing['active_price']); ?>
                                                    </span>
                                                    <span class="px-2 py-0.5 rounded-full text-[9px] font-bold bg-black/60 text-white line-through">
                                                        Rs. <?php echo number_format($pricing['original_price']); ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold bg-indigo-600 text-white shadow-sm">
                                                        Rs. <?php echo number_format($pricing['original_price']); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <!-- Card Body -->
                                        <div class="p-5 flex flex-col flex-grow space-y-3">
                                            <div>
                                                <h4 class="font-bold text-slate-900 text-base line-clamp-1 group-hover:text-indigo-600 transition-colors">
                                                    <?php echo h($srv['title']); ?>
                                                </h4>
                                                <p class="text-xs text-slate-400 line-clamp-2 mt-1 leading-relaxed">
                                                    <?php echo h($srv['short_description']); ?>
                                                </p>
                                            </div>

                                            <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
                                                <span class="text-slate-400 font-medium">Pricing:</span>
                                                <?php if ($is_free): ?>
                                                    <span class="font-bold text-emerald-600 flex items-center gap-1">
                                                        <span class="iconify" data-icon="solar:check-circle-bold"></span> Free Download
                                                    </span>
                                                <?php elseif ($has_promo_display): ?>
                                                    <div class="text-right">
                                                        <div class="flex items-center justify-end gap-1.5">
                                                            <span class="text-[11px] text-slate-400 line-through">Rs. <?php echo number_format($pricing['original_price']); ?></span>
                                                            <?php if ($pricing['discounted_price'] <= 0): ?>
                                                                <span class="font-bold text-emerald-600">Free (100% OFF)</span>
                                                            <?php else: ?>
                                                                <span class="font-bold text-emerald-600">Rs. <?php echo number_format($pricing['discounted_price']); ?></span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <span class="inline-block text-[9px] font-bold px-1.5 py-0.5 rounded <?php echo $pricing['discount_status'] === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'; ?>">
                                                            <?php echo $pricing['discount_status'] === 'active' ? 'Active' : 'Scheduled'; ?> · -<?php echo (int)$pricing['discount_percent']; ?>%
                                                        </span>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="font-bold text-indigo-600">Rs. <?php echo number_format($pricing['original_price']); ?></span>
                                                <?php endif; ?>
                                            </div>

                                            <div class="pt-2 mt-auto">
                                                <button type="button" onclick='openEditServiceModal(<?php echo htmlspecialchars(json_encode($srv), ENT_QUOTES, "UTF-8"); ?>)' class="w-full btn-primary flex items-center justify-center gap-2 py-2.5 rounded-xl font-bold text-xs cursor-pointer shadow-sm">
                                                    <span class="iconify text-base" data-icon="solar:pen-bold"></span> Edit Product Details
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="workspace-card bg-white rounded-2xl border border-slate-200/50 p-12 text-center text-slate-400">
                                No products created yet. <a href="services?section=projects&view=add" class="text-indigo-600 font-bold hover:underline ml-1">Add your first product &rarr;</a>
                            </div>
                        <?php endif; ?>
                    </div>

                <?php else: ?>
                    <!-- TAB: VIEW PRODUCTS (Table with Keys handling based on Category has_keys) -->
                    <div class="workspace-card bg-white rounded-2xl border border-slate-200/50 overflow-hidden shadow-sm">
                        <div class="p-5 border-b border-slate-100 flex items-center justify-between">
                            <h3 class="font-heading font-extrabold text-base text-slate-900">Products Catalog</h3>
                            <a href="services?section=projects&view=add" class="btn-primary px-4 py-2 rounded-xl text-xs font-bold flex items-center gap-1.5">
                                <span class="iconify" data-icon="solar:add-circle-bold"></span> Add Product
                            </a>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="workspace-table w-full text-left text-xs border-collapse">
                                <thead>
                                    <tr class="border-b border-slate-200 bg-slate-50/50 font-bold uppercase tracking-wider text-slate-400">
                                        <th class="p-5">Preview</th>
                                        <th class="p-5">Title</th>
                                        <th class="p-5">Category</th>
                                        <th class="p-5">Pricing Option</th>
                                        <th class="p-5">Product Keys</th>
                                        <th class="p-5 text-right">Delete Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($services) > 0): ?>
                                        <?php foreach ($services as $srv): 
                                            $pricing = resolve_service_pricing($srv);
                                            $is_free = $pricing['is_free'];
                                            
                                            // Check category's has_keys attribute
                                            $cat_info = $categories_by_name[$srv['category']] ?? null;
                                            $cat_has_keys = $cat_info ? (int)$cat_info['has_keys'] : ($srv['category'] !== 'web-templates' ? 1 : 0);

                                            // Count available keys
                                            $k_count_stmt = $pdo->prepare("SELECT COUNT(*) FROM product_keys WHERE service_id = ? AND status = 'available'");
                                            $k_count_stmt->execute([$srv['id']]);
                                            $avail_keys = $k_count_stmt->fetchColumn();
                                        ?>
                                            <tr class="border-b border-slate-100 hover:bg-slate-50/20 last:border-none transition-colors">
                                                <td class="p-5">
                                                    <img loading="lazy" decoding="async" src="<?php echo '../' . h($srv['image']); ?>" class="w-12 h-8 object-cover rounded-lg border border-slate-200 shrink-0" alt="thumb">
                                                </td>
                                                <td class="p-5">
                                                    <div class="font-bold text-slate-900 text-sm"><?php echo h($srv['title']); ?></div>
                                                    <div class="text-slate-400 mt-0.5 truncate max-w-[220px]"><?php echo h($srv['short_description']); ?></div>
                                                </td>
                                                <td class="p-5 text-slate-500 font-semibold"><?php echo h($srv['category']); ?></td>
                                                <td class="p-5">
                                                    <?php if ($is_free): ?>
                                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-600 border border-emerald-200">
                                                            <span class="iconify text-xs" data-icon="solar:download-square-bold"></span> Free Download
                                                        </span>
                                                    <?php else: ?>
                                                        <div class="space-y-1">
                                                            <?php if (in_array($pricing['discount_status'], ['active', 'scheduled'], true)): ?>
                                                                <div class="flex flex-wrap items-center gap-1.5">
                                                                    <span class="text-slate-400 line-through text-[11px]">Rs. <?php echo number_format($pricing['original_price']); ?></span>
                                                                    <?php if ($pricing['discounted_price'] <= 0): ?>
                                                                        <span class="font-bold text-emerald-600">Free (100% OFF)</span>
                                                                    <?php else: ?>
                                                                        <span class="font-bold text-emerald-600">Rs. <?php echo number_format($pricing['discounted_price']); ?></span>
                                                                    <?php endif; ?>
                                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[9px] font-bold <?php echo $pricing['discount_status'] === 'active' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200'; ?>">
                                                                        <?php echo $pricing['discount_status'] === 'active' ? 'Active' : 'Scheduled'; ?> · -<?php echo (int)$pricing['discount_percent']; ?>%
                                                                    </span>
                                                                </div>
                                                                <?php if (!empty($pricing['discount_start_time']) || !empty($pricing['discount_end_time'])): ?>
                                                                    <div class="text-[10px] text-slate-400">
                                                                        <?php echo !empty($pricing['discount_start_time']) ? h(date('d M Y H:i', strtotime($pricing['discount_start_time']))) : 'Now'; ?>
                                                                        &rarr;
                                                                        <?php echo !empty($pricing['discount_end_time']) ? h(date('d M Y H:i', strtotime($pricing['discount_end_time']))) : 'No limit'; ?>
                                                                    </div>
                                                                <?php endif; ?>
                                                            <?php else: ?>
                                                                <div class="font-bold text-slate-700">Rs. <?php echo number_format($pricing['original_price']); ?></div>
                                                                <?php if ($pricing['discount_status'] === 'expired'): ?>
                                                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[9px] font-semibold bg-slate-100 text-slate-500 border border-slate-200">Discount Expired</span>
                                                                <?php endif; ?>
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="p-5">
                                                    <?php if ($cat_has_keys == 1): ?>
                                                        <!-- Category contains keys -> show keys manager trigger -->
                                                        <button type="button" onclick="openKeysModal(<?php echo $srv['id']; ?>, '<?php echo h(addslashes($srv['title'])); ?>')" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold cursor-pointer transition-transform hover:scale-105 <?php echo $avail_keys > 0 ? 'bg-emerald-50 text-emerald-600 border border-emerald-200' : 'bg-red-50 text-red-500 border border-red-200'; ?>" title="Manage Keys">
                                                            <span class="iconify" data-icon="solar:key-bold"></span> <?php echo $avail_keys; ?> Keys (Manage)
                                                        </button>
                                                    <?php else: ?>
                                                        <!-- Category does not contain keys -> no keys option -->
                                                        <span class="inline-flex items-center justify-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-400 border border-slate-200">
                                                            No Keys
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="p-5 text-right">
                                                    <button type="button" onclick="openDeleteModal('<?php echo $srv['id']; ?>', '<?php echo h(addslashes($srv['title'])); ?>')" class="text-red-500 hover:text-red-700 p-2 rounded-lg hover:bg-red-50 transition-colors cursor-pointer inline-flex items-center gap-1 text-xs font-bold" title="Delete product">
                                                        <span class="iconify text-base" data-icon="solar:trash-bin-trash-bold"></span>
                                                        <span>Delete</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-10 text-slate-400">No products created yet.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

            <?php endif; ?>

        </main>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: EDIT PRODUCT DETAILS -->
<!-- ============================================== -->
<div id="service-form-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="workspace-card bg-white border border-slate-200/50 p-6 sm:p-8 rounded-3xl max-w-2xl w-full relative shadow-2xl space-y-6 max-h-[90vh] overflow-y-auto scrollbar-thin">
        
        <button type="button" onclick="closeServiceModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>
        
        <div class="border-b border-slate-100 pb-4">
            <h3 class="font-heading font-extrabold text-lg text-slate-900" id="service-modal-title">
                Edit Product Details
            </h3>
        </div>

        <form method="POST" action="services?section=projects&view=edit" enctype="multipart/form-data" class="space-y-5 text-left">
            <input type="hidden" name="save_service" value="1">
            <input type="hidden" name="service_id" id="modal-service-id" value="0">
            <input type="hidden" name="existing_image" id="modal-existing-image" value="">
            <input type="hidden" name="existing_file" id="modal-existing-file" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <!-- Title -->
                <div class="space-y-1">
                    <label for="modal-srv-title" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                        Service / Project Title <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" id="modal-srv-title" name="title" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors placeholder:text-[#7a7a7a]" placeholder="Enter service title" required>
                </div>

                <!-- Category (Selection from DB) -->
                <div class="flex flex-col space-y-1">
                    <label for="modal-srv-category" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                        Category <span class="text-rose-500">*</span>
                    </label>
                    <select id="modal-srv-category" name="category" onchange="onCategoryChange('modal')" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] transition-colors cursor-pointer" required>
                        <option value="" disabled selected >Select Category *</option>
                        <?php foreach ($db_categories as $cat): ?>
                            <option value="<?php echo h($cat['name']); ?>" data-allow-free="<?php echo (int)$cat['allow_free']; ?>" data-allow-pricing="<?php echo (int)$cat['allow_pricing']; ?>" data-has-keys="<?php echo (int)$cat['has_keys']; ?>" >
                                <?php echo h($cat['name']); ?> <?php echo $cat['has_keys'] ? '(Keys Enabled)' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Radio Buttons: Free Download vs Pricing -->
            <div class="space-y-2">
                <label class="block text-[10px] font-bold uppercase tracking-widest text-[#7a7a7a]">Pricing Option <span class="text-rose-500">*</span></label>
                <div class="flex flex-wrap items-center gap-6 p-3 bg-slate-50 rounded-2xl border border-slate-200">
                    <label id="modal-pricing-label-free" class="flex items-center gap-2 cursor-pointer font-semibold text-xs text-slate-700">
                        <input type="radio" name="pricing_type" value="free" id="modal-pricing-type-free" class="w-4 h-4 text-emerald-600 accent-emerald-600 cursor-pointer" onchange="togglePricingSection(this.value, 'modal')">
                        <span class="flex items-center gap-1"><span class="iconify text-emerald-600 text-sm" data-icon="solar:download-square-bold"></span> 1) Free Download</span>
                    </label>
                    <label id="modal-pricing-label-pricing" class="flex items-center gap-2 cursor-pointer font-semibold text-xs text-slate-700">
                        <input type="radio" name="pricing_type" value="pricing" id="modal-pricing-type-pricing" checked class="w-4 h-4 text-indigo-600 accent-indigo-600 cursor-pointer" onchange="togglePricingSection(this.value, 'modal')">
                        <span class="flex items-center gap-1"><span class="iconify text-indigo-600 text-sm" data-icon="solar:tag-price-bold"></span> 2) Pricing</span>
                    </label>
                </div>
            </div>

            <!-- Pricing Tier Configurations -->
            <div id="modal-pricing-fields-container" class="bg-slate-50 p-5 rounded-2xl border border-slate-200/50 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b pb-1.5">
                    <span class="text-[10px] font-bold uppercase tracking-widest text-indigo-600">Pricing & Promotional Discounts</span>
                    <span class="text-[10px] text-slate-400">Same as Original (or <strong>0</strong>) with dates = <strong>100% OFF (Free Download)</strong></span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="space-y-1">
                        <label for="modal-srv-original-price" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                            Original Price (PKR) <span class="text-rose-500">*</span>
                        </label>
                        <input type="number" step="0.01" min="0" id="modal-srv-original-price" name="original_price" oninput="updateDiscountPreview('modal')" class="w-full px-4 py-2 bg-white rounded-full border border-[#e0e0e0] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc]" placeholder="15000">
                    </div>
                    <div class="space-y-1">
                        <label for="modal-srv-discounted-price" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Discount Price (PKR)</label>
                        <input type="number" step="0.01" min="0" id="modal-srv-discounted-price" name="discounted_price" oninput="updateDiscountPreview('modal')" class="w-full px-4 py-2 bg-white rounded-full border border-[#e0e0e0] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc]" placeholder="12000 or 0 for Free">
                    </div>
                    <div class="space-y-1">
                        <label for="modal-srv-discount-start" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Discount Start Date</label>
                        <input type="datetime-local" data-admin-picker="datetime" id="modal-srv-discount-start" name="discount_start_time" onchange="updateDiscountPreview('modal')" class="w-full px-4 py-2 bg-white rounded-full border border-[#e0e0e0] text-xs outline-none text-[#1d1d1f] focus:border-[#0066cc]">
                    </div>
                    <div class="space-y-1">
                        <label for="modal-srv-discount-end" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Discount End Date</label>
                        <input type="datetime-local" data-admin-picker="datetime" id="modal-srv-discount-end" name="discount_end_time" onchange="updateDiscountPreview('modal')" class="w-full px-4 py-2 bg-white rounded-full border border-[#e0e0e0] text-xs outline-none text-[#1d1d1f] focus:border-[#0066cc]">
                    </div>
                </div>
                <div id="modal-discount-preview" class="hidden flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs"></div>
            </div>

            <!-- Tech Stacks Multiple Selection -->
            <div class="space-y-1.5">
                <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">
                    Tech Stacks <span class="text-rose-500">*</span> (Select Multiple)
                </label>
                <div id="modal-tech-stacks-container" class="flex flex-wrap gap-2 p-3.5 bg-[#fafafc] rounded-2xl border border-[#e0e0e0] max-h-36 overflow-y-auto">
                    <?php foreach ($db_stacks as $stk): ?>
                        <label class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-white border border-slate-200 cursor-pointer hover:border-indigo-500 transition-colors">
                            <input type="checkbox" name="tech_stacks[]" value="<?php echo h($stk['name']); ?>" class="modal-tech-stack-cb w-3.5 h-3.5 text-indigo-600 rounded accent-indigo-600">
                            <span><?php echo h($stk['name']); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Live Demo & Digital Delivery File -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-1">
                    <label for="modal-srv-demo" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Live Demo Link (optional)</label>
                    <input type="url" id="modal-srv-demo" name="demo_link" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] placeholder:text-[#7a7a7a]" placeholder="https://demo.com">
                </div>
                <div class="space-y-1">
                    <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Digital Delivery File (.ZIP)</label>
                    <input type="file" name="download_file" id="modal-srv-file" class="w-full px-3 py-2 border border-dashed border-[#e0e0e0] bg-[#fafafc] rounded-xl text-[10px] focus:outline-none file:mr-2 file:py-0.5 file:px-1.5 file:border-0 file:text-[10px] file:font-semibold file:bg-[#0066cc]/10 file:text-[#0066cc]">
                    <div id="modal-service-file-preview-label" class="text-[9px] text-slate-400 italic mt-0.5 truncate hidden"></div>
                </div>
            </div>

            <!-- Short description -->
            <div class="space-y-1">
                <label for="modal-srv-short" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                    Short Description <span class="text-rose-500">*</span>
                </label>
                <input type="text" id="modal-srv-short" name="short_description" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] placeholder:text-[#7a7a7a]" placeholder="Enter short description" required>
            </div>

            <!-- Full description -->
            <div class="space-y-1">
                <label for="modal-srv-full" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                    Full Description <span class="text-rose-500">*</span>
                </label>
                <textarea id="modal-srv-full" name="full_description" rows="3" class="w-full px-4 py-3 rounded-xl border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] placeholder:text-[#7a7a7a]" placeholder="Enter full details here..." required></textarea>
            </div>

            <!-- Features list (OPTIONAL) -->
            <div class="space-y-1">
                <label for="modal-srv-feats" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">
                    Core Features (comma-separated list) <span class="text-xs text-slate-400 font-normal lowercase">(optional)</span>
                </label>
                <input type="text" id="modal-srv-feats" name="features" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-[#0066cc] placeholder:text-[#7a7a7a]">
            </div>

            <!-- Media Management -->
            <div class="bg-slate-50 p-5 rounded-2xl border border-slate-200/50 space-y-4">
                <span class="text-[10px] font-bold uppercase tracking-widest text-indigo-600 block border-b pb-1.5">Project Screenshots & Media</span>
                
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="space-y-1">
                        <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Featured Card Banner (Primary Image)</label>
                        <input type="file" name="service_image" id="modal-srv-image" class="w-full px-3 py-2 border border-dashed border-[#e0e0e0] bg-white rounded-xl text-[10px] focus:outline-none file:mr-2 file:py-0.5 file:px-1.5 file:border-0 file:text-[10px] file:font-semibold file:bg-[#0066cc]/10 file:text-[#0066cc]">
                        
                        <div id="modal-service-image-preview-container" class="workspace-card hidden flex items-center gap-3 p-2 bg-white border border-slate-200/30 rounded-lg max-w-sm mt-2">
                            <img loading="lazy" decoding="async" src="" id="modal-service-image-preview" class="w-12 h-8 object-cover rounded" alt="Current image">
                            <span class="text-[9px] text-slate-400 truncate flex-1 font-mono" id="modal-service-image-preview-text"></span>
                        </div>
                    </div>
                    
                    <div class="space-y-2 col-span-2">
                        <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1">Portfolio Showcase (Up to 5 screenshots)</label>
                        <div class="grid grid-cols-1 sm:grid-cols-5 gap-3">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <div class="workspace-card bg-white p-3 border border-slate-200/40 rounded-xl space-y-2 text-center">
                                    <span class="text-[9px] font-bold text-slate-400 uppercase tracking-widest block border-b pb-1 font-mono">Slot <?php echo $i; ?></span>
                                    
                                    <div id="portfolio-preview-box-<?php echo $i; ?>" class="hidden relative h-12 w-full bg-slate-50 border border-slate-100 rounded-lg overflow-hidden flex items-center justify-center p-0.5">
                                        <img loading="lazy" decoding="async" id="portfolio-preview-img-<?php echo $i; ?>" src="" class="max-h-full max-w-full object-contain">
                                        <label class="absolute bottom-0 inset-x-0 bg-black/75 text-white text-[8px] py-0.5 font-bold cursor-pointer select-none">
                                            <input type="checkbox" name="remove_portfolio_img_<?php echo $i; ?>" value="1" id="portfolio-remove-<?php echo $i; ?>" class="scale-75 cursor-pointer align-middle mr-0.5">Remove
                                        </label>
                                    </div>
                                    
                                    <input type="hidden" name="existing_portfolio_img_<?php echo $i; ?>" id="portfolio-existing-<?php echo $i; ?>" value="">
                                    <input type="file" name="portfolio_img_<?php echo $i; ?>" class="w-full text-[8px] text-slate-400 file:py-0.5 file:px-1.5 file:rounded file:border-0 file:bg-indigo-50 file:text-indigo-600 file:text-[8px] file:font-semibold">
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Badges -->
            <div class="flex items-center gap-6 text-sm text-slate-500">
                <label class="flex items-center gap-2 cursor-pointer select-none">
                    <input type="checkbox" id="modal-srv-featured" name="featured" value="1" class="w-4 h-4 rounded accent-[#0066cc]">
                    Feature on Homepage
                </label>
                <label class="flex items-center gap-2 cursor-pointer select-none">
                    <input type="checkbox" id="modal-srv-bestseller" name="best_seller" value="1" class="w-4 h-4 rounded accent-[#0066cc]">
                    Mark as Best Seller
                </label>
            </div>

            <button type="submit" class="btn-primary py-3 rounded-xl w-full mt-2 shadow-lg font-semibold cursor-pointer">Save Project Details</button>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: ADD / EDIT CATEGORY -->
<!-- ============================================== -->
<div id="category-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="workspace-card bg-white border border-slate-200/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 animate-fade-in text-left">
        <button type="button" onclick="closeCategoryModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>

        <div class="border-b border-slate-100 pb-3">
            <h3 class="font-heading font-extrabold text-lg text-slate-900" id="cat-modal-title">Edit Category</h3>
        </div>

        <form method="POST" action="services?section=categories&view=<?php echo $view; ?>" class="space-y-5">
            <input type="hidden" name="save_category" value="1">
            <input type="hidden" name="category_id" id="cat-modal-id" value="0">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">

            <div class="space-y-1">
                <label for="cat-modal-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">
                    Category Name <span class="text-rose-500">*</span>
                </label>
                <input type="text" id="cat-modal-name" name="category_name" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-indigo-600" required>
            </div>

            <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200/50 space-y-3">
                <label class="flex items-center gap-2.5 cursor-pointer text-xs font-semibold text-slate-700">
                    <input type="checkbox" id="cat-modal-allow-free" name="allow_free" value="1" class="w-4 h-4 rounded text-emerald-600 accent-emerald-600">
                    <span>Allow Free Download</span>
                </label>
                <label class="flex items-center gap-2.5 cursor-pointer text-xs font-semibold text-slate-700">
                    <input type="checkbox" id="cat-modal-allow-pricing" name="allow_pricing" value="1" class="w-4 h-4 rounded text-indigo-600 accent-indigo-600">
                    <span>Allow Pricing (Paid)</span>
                </label>
                <label class="flex items-center gap-2.5 cursor-pointer text-xs font-semibold text-slate-700 pt-2 border-t border-slate-200/40">
                    <input type="checkbox" id="cat-modal-has-keys" name="has_keys" value="1" class="w-4 h-4 rounded text-purple-600 accent-purple-600">
                    <span>Contains License Keys</span>
                </label>
            </div>

            <button type="submit" class="btn-primary py-3 rounded-xl w-full shadow-lg font-bold text-xs cursor-pointer">Save Category</button>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: DELETE CATEGORY CONFIRMATION -->
<!-- ============================================== -->
<div id="delete-category-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="workspace-card bg-white border border-slate-200/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <button type="button" onclick="closeDeleteCategoryModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900">Delete Category?</h3>
                <p class="text-xs sm:text-sm text-slate-500 font-light leading-relaxed">
                    Are you sure you want to delete <strong id="delete-cat-name" class="font-semibold text-slate-800"></strong>?
                </p>
            </div>
        </div>
        
        <form method="POST" action="services?section=categories&view=<?php echo $view; ?>" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_category_id" id="delete-cat-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeDeleteCategoryModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg cursor-pointer">Yes, Delete</button>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: ADD / EDIT TECH STACK -->
<!-- ============================================== -->
<div id="stack-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="workspace-card bg-white border border-slate-200/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 animate-fade-in text-left">
        <button type="button" onclick="closeStackModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>

        <div class="border-b border-slate-100 pb-3">
            <h3 class="font-heading font-extrabold text-lg text-slate-900" id="stack-modal-title">Edit Tech Stack</h3>
        </div>

        <form method="POST" action="services?section=stacks&view=<?php echo $view; ?>" class="space-y-5">
            <input type="hidden" name="save_stack" value="1">
            <input type="hidden" name="stack_id" id="stack-modal-id" value="0">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">

            <div class="space-y-1">
                <label for="stack-modal-name" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">
                    Tech Stack Name <span class="text-rose-500">*</span>
                </label>
                <input type="text" id="stack-modal-name" name="stack_name" class="w-full px-4 py-2.5 rounded-full border border-[#e0e0e0] bg-[#fafafc] text-sm outline-none text-[#1d1d1f] focus:border-cyan-600" required>
            </div>

            <button type="submit" class="btn-primary py-3 rounded-xl w-full shadow-lg font-bold text-xs cursor-pointer">Save Tech Stack</button>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: DELETE STACK CONFIRMATION -->
<!-- ============================================== -->
<div id="delete-stack-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="workspace-card bg-white border border-slate-200/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <button type="button" onclick="closeDeleteStackModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900">Delete Tech Stack?</h3>
                <p class="text-xs sm:text-sm text-slate-500 font-light leading-relaxed">
                    Are you sure you want to delete <strong id="delete-stk-name" class="font-semibold text-slate-800"></strong>?
                </p>
            </div>
        </div>
        
        <form method="POST" action="services?section=stacks&view=<?php echo $view; ?>" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_stack_id" id="delete-stk-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeDeleteStackModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg cursor-pointer">Yes, Delete</button>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: DELETE PRODUCT CONFIRMATION -->
<!-- ============================================== -->
<div id="delete-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="workspace-card bg-white border border-slate-200/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <button type="button" onclick="closeDeleteModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900">Delete Project?</h3>
                <p class="text-xs sm:text-sm text-slate-500 font-light leading-relaxed">
                    Are you sure you want to permanently delete <strong id="delete-service-name" class="font-semibold text-slate-800"></strong>? This action cannot be undone.
                </p>
            </div>
        </div>
        
        <form method="POST" action="services?section=projects&view=view" id="delete-service-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_service_id" id="delete-service-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeDeleteModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg cursor-pointer">Yes, Delete</button>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: PRODUCT KEYS MANAGEMENT -->
<!-- ============================================== -->
<div id="keys-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 items-center justify-center hidden p-4">
    <div class="workspace-card bg-white border border-slate-200/50 p-6 sm:p-8 rounded-3xl max-w-3xl w-full relative shadow-2xl flex flex-col max-h-[90vh] space-y-4 animate-fade-in text-left">
        <button type="button" onclick="closeKeysModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer z-10">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>

        <div class="border-b border-slate-150 pb-3 shrink-0">
            <span class="text-[10px] font-bold uppercase tracking-widest text-[#7a7a7a]">License Inventory</span>
            <h3 class="font-heading font-extrabold text-xl text-slate-900" id="keys-modal-title">Manage Product Keys</h3>
        </div>

        <div class="flex-grow overflow-y-auto pr-2 space-y-6 scrollbar-thin">
            <!-- Tabs: Manual Add vs Auto Generate -->
            <div class="workspace-tabs flex border-b border-slate-200">
                <button type="button" onclick="switchKeyTab('manual')" id="tab-btn-manual" class="px-4 py-2 text-xs font-bold uppercase tracking-wider border-b-2 border-indigo-600 text-indigo-600 transition-colors cursor-pointer">Manual Add Custom Keys</button>
                <button type="button" onclick="switchKeyTab('generator')" id="tab-btn-generator" class="px-4 py-2 text-xs font-bold uppercase tracking-wider border-b-2 border-transparent text-slate-400 hover:text-slate-700 transition-colors cursor-pointer">Auto Generate Keys</button>
            </div>

            <!-- Panel 1: Manual Keys Form -->
            <form method="POST" action="services?section=projects&view=view" id="keys-panel-manual" class="bg-slate-50 p-4 border border-slate-200/40 rounded-2xl space-y-4">
                <input type="hidden" name="save_keys" value="1">
                <input type="hidden" name="service_id" id="keys-modal-service-id" value="0">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="space-y-1">
                        <label for="keys-text" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Product Keys (one per line)</label>
                        <textarea id="keys-text" name="keys_text" rows="4" class="w-full px-4 py-2.5 bg-white border border-[#e0e0e0] rounded-2xl text-xs outline-none focus:border-[#0066cc]" placeholder="dai-key-12345678&#10;dai-key-87654321" required></textarea>
                    </div>

                    <div class="space-y-4">
                        <div class="space-y-1">
                            <label for="keys-download-url" class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Custom Download URL Override (optional)</label>
                            <input type="url" id="keys-download-url" name="download_url" class="w-full px-4 py-2 bg-white border border-[#e0e0e0] rounded-full text-xs outline-none focus:border-[#0066cc]" placeholder="https://drive.google.com/xyz">
                        </div>
                        <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-2.5 rounded-full w-full shadow-md cursor-pointer transition-colors flex items-center justify-center gap-1.5">
                            <span class="iconify" data-icon="solar:add-circle-bold"></span> Add Keys
                        </button>
                    </div>
                </div>
            </form>

            <!-- Panel 2: Auto Generator Form -->
            <div id="keys-panel-generator" class="bg-slate-50 p-4 border border-slate-200/40 rounded-2xl space-y-4 hidden">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="space-y-1">
                        <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Prefix (3 Char)</label>
                        <input type="text" id="gen-box-1" maxlength="3" value="DAI" class="w-full px-3 py-2 bg-white border border-[#e0e0e0] rounded-xl text-xs outline-none text-center font-bold uppercase font-mono text-slate-800">
                    </div>
                    <div class="space-y-1">
                        <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Prod Code (4 Char)</label>
                        <input type="text" id="gen-box-2" maxlength="4" value="SAAS" class="w-full px-3 py-2 bg-white border border-[#e0e0e0] rounded-xl text-xs outline-none text-center font-bold uppercase font-mono text-slate-800">
                    </div>
                    <div class="space-y-1">
                        <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Suffix (Auto)</label>
                        <input type="text" id="gen-box-3" readonly placeholder="A1B2C3D4" class="w-full px-3 py-2 bg-slate-100 border border-slate-200/40 rounded-xl text-xs outline-none text-center text-slate-500 font-mono select-none">
                    </div>
                    <div class="space-y-1">
                        <label class="block text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a]">Count</label>
                        <input type="number" id="gen-box-count" min="1" max="100" value="10" class="w-full px-3 py-2 bg-white border border-[#e0e0e0] rounded-xl text-xs outline-none text-center font-bold font-mono">
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <input type="url" id="keys-gen-download-url" placeholder="Optional custom download link override" class="flex-1 px-4 py-2 bg-white border border-[#e0e0e0] rounded-full text-xs outline-none">
                    <button type="button" onclick="generateAndPostKeys()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-2 px-5 rounded-full shadow cursor-pointer">Generate &amp; Save</button>
                </div>
            </div>

            <!-- Existing Keys Table -->
            <div class="space-y-3">
                <div class="flex justify-between items-center">
                    <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Active Inventory</span>
                    <button type="button" onclick="openDeleteAllKeysModal()" id="delete-all-keys-btn" class="text-red-500 hover:text-red-700 text-xs font-semibold cursor-pointer hidden">Delete All</button>
                </div>
                <div class="border border-slate-200/60 rounded-xl overflow-hidden">
                    <table class="workspace-table w-full text-left text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200/60 font-semibold text-slate-500">
                                <th class="p-3">License Key</th>
                                <th class="p-3">Download URL</th>
                                <th class="p-3">Status</th>
                                <th class="p-3">Assignment / Domain</th>
                                <th class="p-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody id="keys-list-body">
                            <tr><td colspan="5" class="p-4 text-center text-slate-400">Loading licenses...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: DELETE SPECIFIC KEY CONFIRMATION -->
<!-- ============================================== -->
<div id="delete-key-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[60] items-center justify-center hidden p-4">
    <div class="workspace-card bg-white border border-slate-200/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <button type="button" onclick="closeDeleteKeyModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900">Delete License Key?</h3>
                <p class="text-xs sm:text-sm text-slate-500 font-light leading-relaxed">
                    Are you sure you want to permanently delete <strong id="delete-key-value" class="font-mono font-semibold text-slate-800 text-xs break-all block mt-1 p-1.5 bg-slate-50 rounded-lg"></strong>?
                </p>
            </div>
        </div>
        
        <form method="POST" action="services?section=projects&view=view" id="delete-key-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_key_id" id="delete-key-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeDeleteKeyModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg cursor-pointer">Yes, Delete</button>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL: DELETE ALL KEYS CONFIRMATION -->
<!-- ============================================== -->
<div id="delete-all-keys-confirm-modal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-[60] items-center justify-center hidden p-4">
    <div class="workspace-card bg-white border border-slate-200/50 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center animate-fade-in">
        <button type="button" onclick="closeDeleteAllKeysModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <span class="iconify text-xl" data-icon="solar:close-circle-linear"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900">Delete All Keys?</h3>
                <p class="text-xs sm:text-sm text-slate-500 font-light leading-relaxed">
                    Are you sure you want to delete ALL license keys for <strong id="delete-all-keys-service-name" class="font-semibold text-slate-800"></strong>?
                </p>
            </div>
        </div>
        
        <form method="POST" action="services?section=projects&view=view" id="delete-all-keys-form" class="flex gap-3 pt-2">
            <input type="hidden" name="delete_all_keys_service_id" id="delete-all-keys-service-id-input" value="">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            
            <button type="button" onclick="closeDeleteAllKeysModal()" class="btn-secondary py-3 rounded-xl flex-1 text-xs font-bold cursor-pointer">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-3 rounded-xl flex-1 text-xs shadow-lg cursor-pointer">Yes, Delete All</button>
        </form>
    </div>
</div>

<script>
// Category Change Event: Adjusts Free / Pricing Radio options according to category configuration
function onCategoryChange(prefix) {
    const catSelect = document.getElementById(prefix === 'modal' ? 'modal-srv-category' : 'add-srv-category');
    if (!catSelect) return;
    const selectedOption = catSelect.options[catSelect.selectedIndex];
    if (!selectedOption || !selectedOption.value) return;

    const allowFree = parseInt(selectedOption.getAttribute('data-allow-free') || '1');
    const allowPricing = parseInt(selectedOption.getAttribute('data-allow-pricing') || '1');

    const freeRadio = document.getElementById(prefix === 'modal' ? 'modal-pricing-type-free' : 'add-pricing-type-free');
    const pricingRadio = document.getElementById(prefix === 'modal' ? 'modal-pricing-type-pricing' : 'add-pricing-type-pricing');
    const freeLabel = document.getElementById(prefix === 'modal' ? 'modal-pricing-label-free' : 'add-pricing-label-free');
    const pricingLabel = document.getElementById(prefix === 'modal' ? 'modal-pricing-label-pricing' : 'add-pricing-label-pricing');

    if (allowFree && !allowPricing) {
        // Only free allowed
        if (freeRadio) { freeRadio.checked = true; freeRadio.disabled = false; }
        if (pricingRadio) { pricingRadio.checked = false; pricingRadio.disabled = true; }
        if (freeLabel) freeLabel.style.display = 'flex';
        if (pricingLabel) pricingLabel.style.display = 'none';
        togglePricingSection('free', prefix);
    } else if (!allowFree && allowPricing) {
        // Only pricing allowed
        if (pricingRadio) { pricingRadio.checked = true; pricingRadio.disabled = false; }
        if (freeRadio) { freeRadio.checked = false; freeRadio.disabled = true; }
        if (pricingLabel) pricingLabel.style.display = 'flex';
        if (freeLabel) freeLabel.style.display = 'none';
        togglePricingSection('pricing', prefix);
    } else {
        // Both allowed -> let admin choose
        if (freeRadio) freeRadio.disabled = false;
        if (pricingRadio) pricingRadio.disabled = false;
        if (freeLabel) freeLabel.style.display = 'flex';
        if (pricingLabel) pricingLabel.style.display = 'flex';
    }
}

// Pricing section toggle
function togglePricingSection(type, context) {
    const isModal = (context === 'modal');
    const container = document.getElementById(isModal ? 'modal-pricing-fields-container' : 'add-pricing-fields-container');
    const priceInput = document.getElementById(isModal ? 'modal-srv-original-price' : 'add-srv-original-price');
    
    if (type === 'free') {
        if (container) container.classList.add('hidden');
        if (priceInput) {
            priceInput.required = false;
            priceInput.value = '0';
        }
    } else {
        if (container) container.classList.remove('hidden');
        if (priceInput) {
            priceInput.required = true;
            if (priceInput.value === '0') priceInput.value = '';
        }
    }
}

// Category Modals
const catModal = document.getElementById('category-modal');
const delCatModal = document.getElementById('delete-category-modal');

function openCategoryModal(cat) {
    document.getElementById('cat-modal-id').value = cat.id;
    document.getElementById('cat-modal-name').value = cat.name;
    document.getElementById('cat-modal-allow-free').checked = cat.allow_free == 1;
    document.getElementById('cat-modal-allow-pricing').checked = cat.allow_pricing == 1;
    document.getElementById('cat-modal-has-keys').checked = cat.has_keys == 1;
    document.getElementById('cat-modal-title').textContent = "Edit Category - " + cat.name;
    catModal.classList.remove('hidden');
    catModal.classList.add('flex');
}

function closeCategoryModal() {
    catModal.classList.remove('flex');
    catModal.classList.add('hidden');
}

function openDeleteCategoryModal(id, name) {
    document.getElementById('delete-cat-name').textContent = name;
    document.getElementById('delete-cat-id-input').value = id;
    delCatModal.classList.remove('hidden');
    delCatModal.classList.add('flex');
}

function closeDeleteCategoryModal() {
    delCatModal.classList.remove('flex');
    delCatModal.classList.add('hidden');
}

// Stack Modals
const stackModal = document.getElementById('stack-modal');
const delStackModal = document.getElementById('delete-stack-modal');

function openStackModal(stk) {
    document.getElementById('stack-modal-id').value = stk.id;
    document.getElementById('stack-modal-name').value = stk.name;
    document.getElementById('stack-modal-title').textContent = "Edit Tech Stack - " + stk.name;
    stackModal.classList.remove('hidden');
    stackModal.classList.add('flex');
}

function closeStackModal() {
    stackModal.classList.remove('flex');
    stackModal.classList.add('hidden');
}

function openDeleteStackModal(id, name) {
    document.getElementById('delete-stk-name').textContent = name;
    document.getElementById('delete-stk-id-input').value = id;
    delStackModal.classList.remove('hidden');
    delStackModal.classList.add('flex');
}

function closeDeleteStackModal() {
    delStackModal.classList.remove('flex');
    delStackModal.classList.add('hidden');
}

// Service Edit Modal
const serviceModal = document.getElementById('service-form-modal');
const deleteModal = document.getElementById('delete-confirm-modal');
const keysModal = document.getElementById('keys-modal');
let currentServiceId = 0;
let currentServiceTitle = '';

function openEditServiceModal(service) {
    document.getElementById('modal-service-id').value = service.id;
    document.getElementById('modal-existing-image').value = service.image || '';
    document.getElementById('modal-existing-file').value = service.file_path || '';
    document.getElementById('modal-srv-title').value = service.title;

    // Set category
    const catSelect = document.getElementById('modal-srv-category');
    catSelect.value = service.category;
    onCategoryChange('modal');

    // Set pricing type
    const pricingType = service.pricing_type || (parseFloat(service.original_price || 0) > 0 ? 'pricing' : 'free');
    if (pricingType === 'free') {
        const fRadio = document.getElementById('modal-pricing-type-free');
        if (fRadio && !fRadio.disabled) fRadio.checked = true;
    } else {
        const pRadio = document.getElementById('modal-pricing-type-pricing');
        if (pRadio && !pRadio.disabled) pRadio.checked = true;
    }
    togglePricingSection(pricingType, 'modal');

    document.getElementById('modal-srv-original-price').value = (pricingType === 'free') ? '0' : service.original_price;
    const hasDiscountWindow = !!(service.discount_start_time || service.discount_end_time);
    const discVal = parseFloat(service.discounted_price || 0);
    document.getElementById('modal-srv-discounted-price').value = (discVal > 0 || (hasDiscountWindow && service.discounted_price !== null && service.discounted_price !== '' && discVal === 0)) ? String(discVal) : '';
    
    setAdminDateValue('modal-srv-discount-start', service.discount_start_time || '');
    setAdminDateValue('modal-srv-discount-end', service.discount_end_time || '');
    updateDiscountPreview('modal');

    // Check pre-selected tech stacks
    const activeStacks = (service.tech_stack || '').split(',').map(s => s.trim().toLowerCase());
    document.querySelectorAll('.modal-tech-stack-cb').forEach(cb => {
        cb.checked = activeStacks.includes(cb.value.trim().toLowerCase());
    });

    document.getElementById('modal-srv-short').value = service.short_description;
    document.getElementById('modal-srv-full').value = service.full_description;
    document.getElementById('modal-srv-feats').value = service.features || '';
    document.getElementById('modal-srv-demo').value = service.demo_link || '';
    document.getElementById('modal-srv-featured').checked = service.featured == 1;
    document.getElementById('modal-srv-bestseller').checked = service.best_seller == 1;

    // File label preview
    const fileLabel = document.getElementById('modal-service-file-preview-label');
    if (service.file_path) {
        fileLabel.textContent = "Current File: " + service.file_path.split('/').pop();
        fileLabel.classList.remove('hidden');
    } else {
        fileLabel.classList.add('hidden');
    }
    document.getElementById('modal-srv-file').required = false;
    
    // Banner preview
    const previewContainer = document.getElementById('modal-service-image-preview-container');
    const previewImage = document.getElementById('modal-service-image-preview');
    const previewText = document.getElementById('modal-service-image-preview-text');
    if (service.image) {
        previewImage.src = '../' + service.image;
        previewText.textContent = service.image;
        previewContainer.classList.remove('hidden');
    } else {
        previewContainer.classList.add('hidden');
    }
    
    // Portfolio images previews
    let shots = [];
    if (service.screenshots) {
        try { shots = JSON.parse(service.screenshots) || []; } catch(e) {}
    }
    for (let i = 1; i <= 5; i++) {
        const path = shots[i - 1] || '';
        const existingInput = document.getElementById('portfolio-existing-' + i);
        const removeChk = document.getElementById('portfolio-remove-' + i);
        const previewBox = document.getElementById('portfolio-preview-box-' + i);
        const previewImg = document.getElementById('portfolio-preview-img-' + i);
        
        if (existingInput) existingInput.value = path;
        if (removeChk) removeChk.checked = false;
        
        if (path && previewImg && previewBox) {
            previewImg.src = '../' + path;
            previewBox.classList.remove('hidden');
        } else if (previewBox) {
            previewBox.classList.add('hidden');
        }
    }
    
    serviceModal.classList.remove('hidden');
    serviceModal.classList.add('flex');
}

function closeServiceModal() {
    serviceModal.classList.remove('flex');
    serviceModal.classList.add('hidden');
}

function openDeleteModal(id, title) {
    document.getElementById('delete-service-name').textContent = title;
    document.getElementById('delete-service-id-input').value = id;
    deleteModal.classList.remove('hidden');
    deleteModal.classList.add('flex');
}

function closeDeleteModal() {
    deleteModal.classList.remove('flex');
    deleteModal.classList.add('hidden');
}

// Product Keys Overlay Logic
function openKeysModal(serviceId, serviceTitle) {
    currentServiceId = serviceId;
    currentServiceTitle = serviceTitle;
    document.getElementById('keys-modal-title').textContent = "Manage License Keys - " + serviceTitle;
    document.getElementById('keys-modal-service-id').value = serviceId;
    document.getElementById('keys-text').value = '';
    document.getElementById('keys-download-url').value = '';
    
    switchKeyTab('manual');
    fetchKeysList(serviceId);
    
    keysModal.classList.remove('hidden');
    keysModal.classList.add('flex');
}

function closeKeysModal() {
    keysModal.classList.remove('flex');
    keysModal.classList.add('hidden');
}

function switchKeyTab(tab) {
    const tabBtnManual = document.getElementById('tab-btn-manual');
    const tabBtnGenerator = document.getElementById('tab-btn-generator');
    const panelManual = document.getElementById('keys-panel-manual');
    const panelGenerator = document.getElementById('keys-panel-generator');
    
    if (tab === 'manual') {
        tabBtnManual.className = "px-4 py-2 text-xs font-bold uppercase tracking-wider border-b-2 border-indigo-600 text-indigo-600 transition-colors cursor-pointer";
        tabBtnGenerator.className = "px-4 py-2 text-xs font-bold uppercase tracking-wider border-b-2 border-transparent text-slate-400 hover:text-slate-700 transition-colors cursor-pointer";
        panelManual.classList.remove('hidden');
        panelGenerator.classList.add('hidden');
    } else {
        tabBtnGenerator.className = "px-4 py-2 text-xs font-bold uppercase tracking-wider border-b-2 border-indigo-600 text-indigo-600 transition-colors cursor-pointer";
        tabBtnManual.className = "px-4 py-2 text-xs font-bold uppercase tracking-wider border-b-2 border-transparent text-slate-400 hover:text-slate-700 transition-colors cursor-pointer";
        panelManual.classList.add('hidden');
        panelGenerator.classList.remove('hidden');
        
        document.getElementById('gen-box-1').value = 'DAI';
        document.getElementById('gen-box-2').value = 'SAAS';
        document.getElementById('gen-box-3').value = '';
        document.getElementById('gen-box-count').value = '10';
        document.getElementById('keys-gen-download-url').value = '';
    }
}

function generateRandomSuffix(length) {
    const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    let result = '';
    for (let i = 0; i < length; i++) {
        result += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    return result;
}

function generateAndPostKeys() {
    const prefix = document.getElementById('gen-box-1').value.trim().toUpperCase();
    const prodCode = document.getElementById('gen-box-2').value.trim().toUpperCase();
    const count = parseInt(document.getElementById('gen-box-count').value);
    const downloadUrl = document.getElementById('keys-gen-download-url').value.trim();
    
    if (prefix.length !== 3) {
        adminAlert("Prefix (Box 1) must be exactly 3 characters long!", "warning", "Key Format Validation");
        return;
    }
    if (prodCode.length !== 4) {
        adminAlert("Product Code (Box 2) must be exactly 4 characters long!", "warning", "Key Format Validation");
        return;
    }
    
    let keys = [];
    for (let i = 0; i < count; i++) {
        keys.push(`${prefix}-${prodCode}-${generateRandomSuffix(8)}`);
    }
    
    const keysTextarea = document.getElementById('keys-text');
    const manualDownloadUrl = document.getElementById('keys-download-url');
    keysTextarea.value = keys.join('\n');
    manualDownloadUrl.value = downloadUrl;
    
    const manualForm = keysTextarea.closest('form');
    if (manualForm) manualForm.submit();
}

function fetchKeysList(serviceId) {
    const listBody = document.getElementById('keys-list-body');
    listBody.innerHTML = '<tr><td colspan="5" class="p-4 text-center text-slate-400">Fetching licenses...</td></tr>';
    
    fetch('services.php?action=get_keys&service_id=' + serviceId)
        .then(res => res.json())
        .then(data => {
            if (data.length === 0) {
                listBody.innerHTML = '<tr><td colspan="5" class="p-4 text-center text-slate-400">No product keys provisioned for this project.</td></tr>';
                const delAllBtn = document.getElementById('delete-all-keys-btn');
                if (delAllBtn) delAllBtn.classList.add('hidden');
                return;
            }
            
            listBody.innerHTML = '';
            const delAllBtn = document.getElementById('delete-all-keys-btn');
            if (delAllBtn) delAllBtn.classList.remove('hidden');
            
            data.forEach(k => {
                const tr = document.createElement('tr');
                tr.className = 'border-b border-slate-100 hover:bg-slate-50/40 text-[11px]';
                
                const statusBadge = k.status === 'assigned' 
                    ? '<span class="px-2 py-0.5 rounded-full text-[9px] font-semibold bg-blue-50 text-blue-600 border border-blue-200/50">Assigned</span>' 
                    : '<span class="px-2 py-0.5 rounded-full text-[9px] font-semibold bg-emerald-50 text-emerald-600 border border-emerald-200/50">Available</span>';
                    
                const escapedKey = k.product_key.replace(/\\/g, '\\\\').replace(/`/g, '\\`').replace(/\$/g, '\\$');
                
                let details = '';
                if (k.status === 'assigned') {
                    details += `<strong class="text-slate-800">Order: ${h(k.order_no)}</strong><br><span class="text-slate-400 font-light">User: ${h(k.user_name)}</span>`;
                    if (k.domain) {
                        details += `<br><span class="text-indigo-600 font-semibold flex items-center gap-1 mt-0.5"><span class="iconify text-[10px]" data-icon="solar:globus-bold"></span>${h(k.domain)}</span>`;
                    }
                } else {
                    details = '<span class="text-slate-400 italic">Not Assigned</span>';
                }
                
                tr.innerHTML = `
                    <td class="p-3 font-mono font-bold text-slate-700 select-all">${h(k.product_key)}</td>
                    <td class="p-3 truncate max-w-[140px] text-slate-400" title="${h(k.download_url || '')}">${h(k.download_url || 'Default ZIP')}</td>
                    <td class="p-3">${statusBadge}</td>
                    <td class="p-3 text-[10px]">${details}</td>
                    <td class="p-3 text-right">
                        <button type="button" onclick="openDeleteKeyModal(${k.id}, \`${escapedKey}\`)" class="text-red-500 hover:text-red-700 p-1 cursor-pointer">
                            <span class="iconify text-base" data-icon="solar:trash-bin-trash-bold"></span>
                        </button>
                    </td>
                `;
                listBody.appendChild(tr);
            });
        })
        .catch(err => {
            listBody.innerHTML = '<tr><td colspan="5" class="p-4 text-center text-red-500">Failed to load licenses database.</td></tr>';
        });
}

function openDeleteKeyModal(keyId, keyVal) {
    document.getElementById('delete-key-value').textContent = keyVal;
    document.getElementById('delete-key-id-input').value = keyId;
    const modal = document.getElementById('delete-key-confirm-modal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closeDeleteKeyModal() {
    const modal = document.getElementById('delete-key-confirm-modal');
    modal.classList.remove('flex');
    modal.classList.add('hidden');
}

function openDeleteAllKeysModal() {
    document.getElementById('delete-all-keys-service-name').textContent = currentServiceTitle;
    document.getElementById('delete-all-keys-service-id-input').value = currentServiceId;
    const modal = document.getElementById('delete-all-keys-confirm-modal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
}

function closeDeleteAllKeysModal() {
    const modal = document.getElementById('delete-all-keys-confirm-modal');
    modal.classList.remove('flex');
    modal.classList.add('hidden');
}

function h(text) {
    if (!text) return '';
    const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
    return text.replace(/[&<>"']/g, function(m) { return map[m]; });
}

// Live preview of Original vs Discounted price (including 100% OFF Free Download)
function updateDiscountPreview(context) {
    const prefix = context === 'modal' ? 'modal-srv-' : 'add-srv-';
    const preview = document.getElementById(context === 'modal' ? 'modal-discount-preview' : 'add-discount-preview');
    if (!preview) return;

    const origRaw = document.getElementById(prefix + 'original-price')?.value ?? '';
    const discRaw = (document.getElementById(prefix + 'discounted-price')?.value ?? '').trim();
    const startRaw = (document.getElementById(prefix + 'discount-start')?.value ?? '').trim();
    const endRaw = (document.getElementById(prefix + 'discount-end')?.value ?? '').trim();

    const orig = parseFloat(origRaw);
    if (!origRaw || isNaN(orig) || orig <= 0 || discRaw === '') {
        preview.classList.add('hidden');
        preview.innerHTML = '';
        return;
    }

    const disc = parseFloat(discRaw);
    if (isNaN(disc) || disc < 0 || disc > orig) {
        preview.classList.remove('hidden');
        preview.innerHTML = '<span class="text-rose-600 font-semibold">Discount price must be between 0 and Rs. ' + orig.toLocaleString() + '.</span>';
        return;
    }

    const isFullDiscount = (disc === 0 || Math.abs(disc - orig) < 0.005);
    const pct = isFullDiscount ? 100 : Math.round(((orig - disc) / orig) * 100);
    const now = Date.now();
    const startMs = startRaw ? Date.parse(startRaw) : NaN;
    const endMs = endRaw ? Date.parse(endRaw) : NaN;

    let badge = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Active Preview</span>';
    if (!isNaN(startMs) && !isNaN(endMs) && endMs <= startMs) {
        badge = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">End date must be after start</span>';
    } else if (!isNaN(startMs) && startMs > now) {
        badge = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Scheduled</span>';
    } else if (!isNaN(endMs) && endMs <= now) {
        badge = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">Expired</span>';
    } else if (!startRaw && !endRaw && isFullDiscount) {
        badge = '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Select Start/End Date</span>';
    }

    const finalLabel = isFullDiscount
        ? '<strong class="text-emerald-600">Free Download (100% OFF)</strong>'
        : '<strong class="text-emerald-600">Rs. ' + disc.toLocaleString() + ' (' + pct + '% OFF)</strong>';

    preview.classList.remove('hidden');
    preview.innerHTML =
        '<div class="flex flex-wrap items-center gap-2">' +
            '<span class="text-slate-500">Original: <span class="line-through font-medium">Rs. ' + orig.toLocaleString() + '</span></span>' +
            '<span class="text-slate-300">&rarr;</span>' +
            '<span>Discounted: ' + finalLabel + '</span>' +
        '</div>' + badge;
}

// Backdrop clicks
[serviceModal, deleteModal, catModal, delCatModal, stackModal, delStackModal, keysModal].forEach(modal => {
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === this) {
                this.classList.remove('flex');
                this.classList.add('hidden');
            }
        });
    }
});
</script>

<?php
include '../assets/php/admin_footer.php';
?>
