<?php
/**
 * Dameosai - Admin Portal Site Settings & Page Metadata Manager
 */
require_once dirname(__DIR__) . '/db/config.php';
require_admin();

$tab = $_GET['tab'] ?? 'global';
$selected_page = $_GET['page'] ?? 'index';
if (in_array($selected_page, ['login', 'signup', 'forgot-password', 'activate'])) {
    $selected_page = 'index';
    $error_message = "Metadata for authentication pages is not editable.";
}
$success_message = '';

// Handle configurations update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $error_message = "Security token validation failed. Please refresh.";
    } 
    // Action 1: Save Global Site Configuration
    elseif (isset($_POST['save_global_config'])) {
        $site_name = trim($_POST['site_name'] ?? '');
        $contact_email = trim($_POST['contact_email'] ?? '');
        $contact_phone = trim($_POST['contact_phone'] ?? '');
        $contact_address = trim($_POST['contact_address'] ?? '');
        $map_embed_link = trim($_POST['map_embed_link'] ?? '');
        $maintenance_mode = isset($_POST['maintenance_mode']) ? '1' : '0';
        
        if (empty($site_name) || empty($contact_email)) {
            $error_message = "Site name and contact email are required fields.";
        } else {
            try {
                $pdo->beginTransaction();
                
                $configs = [
                    'site_name' => $site_name,
                    'contact_email' => $contact_email,
                    'contact_phone' => $contact_phone,
                    'contact_address' => $contact_address,
                    'map_embed_link' => $map_embed_link,
                    'maintenance_mode' => $maintenance_mode
                ];
                
                // Handle Site Header Logo Upload
                if (isset($_FILES['site_logo']) && $_FILES['site_logo']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['site_logo'];
                    $allowed_types = ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'];
                    $file_type = mime_content_type($file['tmp_name']);
                    if (in_array($file_type, $allowed_types)) {
                        $upload_dir = '../uploads/logo/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0755, true);
                        }
                        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                        $logo_name = 'logo_' . time() . '.' . $ext;
                        if (move_uploaded_file($file['tmp_name'], $upload_dir . $logo_name)) {
                            $configs['logo_path'] = 'uploads/logo/' . $logo_name;
                        }
                    } else {
                        $error_message = "Invalid logo file type. Only PNG, JPG, WEBP, and SVG formats are accepted.";
                    }
                }

                // Handle Favicon Upload
                if (isset($_FILES['favicon']) && $_FILES['favicon']['error'] === UPLOAD_ERR_OK) {
                    $file = $_FILES['favicon'];
                    $allowed_types = ['image/png', 'image/x-icon', 'image/vnd.microsoft.icon', 'image/jpeg', 'image/webp'];
                    $file_type = mime_content_type($file['tmp_name']);
                    
                    if (in_array($file_type, $allowed_types)) {
                        $upload_dir = '../uploads/logo/';
                        if (!is_dir($upload_dir)) {
                            mkdir($upload_dir, 0755, true);
                        }
                        
                        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                        $favicon_name = 'favicon_' . time() . '.' . $ext;
                        $favicon_dest = $upload_dir . $favicon_name;
                        
                        if (move_uploaded_file($file['tmp_name'], $favicon_dest)) {
                            $favicon_path_val = 'uploads/logo/' . $favicon_name;
                            $configs['favicon_path'] = $favicon_path_val;
                        }
                    } else {
                        $error_message = "Invalid favicon file type. Only PNG, ICO, JPG, and WEBP formats are accepted.";
                    }
                }
                
                if (empty($error_message)) {
                    $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
                    foreach ($configs as $key => $val) {
                        $stmt->execute([$key, $val, $val]);
                    }
                    
                    $pdo->commit();
                    $success_message = "Global portal configurations updated successfully.";
                    log_activity('system', 'Updated Global Portal Configurations', $configs);
                } else {
                    $pdo->rollBack();
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error_message = "Failed to save configs in database: " . $e->getMessage();
            }
        }
    }
    // Action 2: Save Page SEO Metadata
    elseif (isset($_POST['save_seo_config'])) {
        $meta_page = trim($_POST['meta_page_name'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $keywords = trim($_POST['keywords'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $robots = trim($_POST['robots'] ?? 'index, follow');
        
        if (empty($meta_page) || empty($title)) {
            $error_message = "Page identifier and page title are required.";
        } elseif (in_array($meta_page, ['login', 'signup', 'forgot-password', 'activate'])) {
            $error_message = "Metadata for authentication pages is not editable.";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO page_meta (page_name, title, keywords, description, robots) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE title = ?, keywords = ?, description = ?, robots = ?");
                $stmt->execute([$meta_page, $title, $keywords, $description, $robots, $title, $keywords, $description, $robots]);
                
                $success_message = "SEO metadata for page '" . h($meta_page) . "' saved successfully.";
                log_activity('system', 'Updated Page SEO Metadata', "Page: $meta_page\nTitle: $title\nRobots: $robots");
                
                $selected_page = $meta_page;
            } catch (PDOException $e) {
                $error_message = "Failed to update page meta metadata: " . $e->getMessage();
            }
        }
    }
    // Action 3: Generate sitemap.xml
    elseif (isset($_POST['generate_sitemap'])) {
        $site_url = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        
        // Fetch all page_meta entries to check robots directives
        $meta_directives = [];
        try {
            $meta_stmt = $pdo->query("SELECT page_name, robots FROM page_meta");
            $meta_directives = $meta_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (PDOException $e) {
            // Fail silently
        }

        // Dynamically discover all public pages (similar to selector logic)
        $scan_dirs = [
            dirname(__DIR__),
            dirname(__DIR__) . '/policies'
        ];
        $exclude_files = [
            'verify.php',
            'maintenance.php',
            'subscribe.php',
            'db/config.php',
        ];
        
        $sitemap_pages = [];
        
        foreach ($scan_dirs as $dir) {
            if (is_dir($dir)) {
                $files = glob($dir . '/*.php');
                if ($files) {
                    foreach ($files as $file) {
                        $filename = basename($file);
                        if (in_array($filename, $exclude_files) || strpos($filename, 'admin_') === 0) {
                            continue;
                        }
                        $page_name = basename($file, '.php');
                        if (!in_array($page_name, $sitemap_pages)) {
                            $sitemap_pages[] = $page_name;
                        }
                    }
                }
            }
        }
        
        // Add database-only registered pages
        try {
            $db_pages_stmt = $pdo->query("SELECT DISTINCT page_name FROM page_meta");
            $db_pages = $db_pages_stmt->fetchAll(PDO::FETCH_COLUMN);
            foreach ($db_pages as $db_page) {
                if (!empty($db_page) && !in_array($db_page, ['login', 'signup', 'forgot-password', 'activate']) && !in_array($db_page, $sitemap_pages)) {
                    $sitemap_pages[] = $db_page;
                }
            }
        } catch (PDOException $e) {}

        // Add standard static / dynamic scanned pages to XML
        foreach ($sitemap_pages as $page) {
            // Resolve relative path url
            $path = $page;
            if (file_exists(dirname(__DIR__) . '/policies/' . $page . '.php')) {
                $path = 'policies/' . $page;
            } elseif ($page === 'index') {
                $path = '';
            }

            // Fetch robots directive for the page
            $robots_dir = $meta_directives[$page] ?? 'index, follow';
            
            // Only include "do follow index" pages
            if (strtolower(trim($robots_dir)) === 'index, follow') {
                $xml .= '  <url>' . "\n";
                $xml .= '    <loc>' . h($site_url . $path) . '</loc>' . "\n";
                $xml .= '    <lastmod>' . date('Y-m-d') . '</lastmod>' . "\n";
                $xml .= '    <changefreq>weekly</changefreq>' . "\n";
                $xml .= '    <priority>' . ($path === '' ? '1.0' : '0.8') . '</priority>' . "\n";
                $xml .= '  </url>' . "\n";
            }
        }
        
        // Add active marketplace services (projects) if project-detail is do follow index
        try {
            $stmt = $pdo->query("SELECT id, created_at FROM services");
            $services = $stmt->fetchAll();
            foreach ($services as $srv) {
                $project_detail_robots = $meta_directives['project-detail'] ?? 'index, follow';
                if (strtolower(trim($project_detail_robots)) === 'index, follow') {
                    $loc = $site_url . 'project-detail?id=' . $srv['id'];
                    $lastmod = !empty($srv['created_at']) ? date('Y-m-d', strtotime($srv['created_at'])) : date('Y-m-d');
                    $xml .= '  <url>' . "\n";
                    $xml .= '    <loc>' . h($loc) . '</loc>' . "\n";
                    $xml .= '    <lastmod>' . $lastmod . '</lastmod>' . "\n";
                    $xml .= '    <changefreq>monthly</changefreq>' . "\n";
                    $xml .= '    <priority>0.6</priority>' . "\n";
                    $xml .= '  </url>' . "\n";
                }
            }
            
            // Add active blog posts if blog-detail is do follow index
            $blog_detail_robots = $meta_directives['blog-detail'] ?? 'index, follow';
            if (strtolower(trim($blog_detail_robots)) === 'index, follow') {
                $blog_stmt = $pdo->query("SELECT slug, created_at FROM blog_posts WHERE status = 'published'");
                $blog_posts = $blog_stmt->fetchAll();
                foreach ($blog_posts as $bp) {
                    $loc = $site_url . 'blog-detail?slug=' . $bp['slug'];
                    $lastmod = !empty($bp['created_at']) ? date('Y-m-d', strtotime($bp['created_at'])) : date('Y-m-d');
                    $xml .= '  <url>' . "\n";
                    $xml .= '    <loc>' . h($loc) . '</loc>' . "\n";
                    $xml .= '    <lastmod>' . $lastmod . '</lastmod>' . "\n";
                    $xml .= '    <changefreq>monthly</changefreq>' . "\n";
                    $xml .= '    <priority>0.6</priority>' . "\n";
                    $xml .= '  </url>' . "\n";
                }
            }
        } catch (PDOException $e) {
            // Ignore
        }
        
        $xml .= '</urlset>';
        
        $file_path = dirname(__DIR__) . '/sitemap.xml';
        if (file_put_contents($file_path, $xml) !== false) {
            $success_message = "sitemap.xml file generated successfully in root directory!";
            log_activity('system', 'Generated XML Sitemap', "Root Path: sitemap.xml");
        } else {
            $error_message = "Failed to write sitemap.xml file to root directory. Check write permissions.";
        }
    }
    // Action 4: Add Dynamic Social Media Link
    elseif (isset($_POST['add_social_link'])) {
        $name = trim($_POST['social_name'] ?? '');
        $icon = trim($_POST['social_icon'] ?? '');
        $url = trim($_POST['social_url'] ?? '');
        $sort_order = (int)($_POST['social_sort_order'] ?? 0);
        
        if (empty($name) || empty($icon) || empty($url)) {
            $error_message = "All social media link fields are required.";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO social_links (name, icon, url, sort_order) VALUES (?, ?, ?, ?)");
                $stmt->execute([$name, $icon, $url, $sort_order]);
                $success_message = "Social media link added successfully.";
                log_activity('system', 'Added Social Link', "Platform: $name\nURL: $url");
            } catch (PDOException $e) {
                $error_message = "Failed to add social link: " . $e->getMessage();
            }
        }
    }
    // Action 5: Edit Dynamic Social Media Link
    elseif (isset($_POST['edit_social_link'])) {
        $id = (int)$_POST['social_id'];
        $name = trim($_POST['social_name'] ?? '');
        $icon = trim($_POST['social_icon'] ?? '');
        $url = trim($_POST['social_url'] ?? '');
        $sort_order = (int)($_POST['social_sort_order'] ?? 0);
        
        if (empty($name) || empty($icon) || empty($url)) {
            $error_message = "All social media link fields are required.";
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE social_links SET name = ?, icon = ?, url = ?, sort_order = ? WHERE id = ?");
                $stmt->execute([$name, $icon, $url, $sort_order, $id]);
                $success_message = "Social media link updated successfully.";
                log_activity('system', 'Updated Social Link', "ID: $id\nPlatform: $name\nURL: $url");
            } catch (PDOException $e) {
                $error_message = "Failed to update social link: " . $e->getMessage();
            }
        }
    }
    // Action 6: Delete Dynamic Social Media Link
    elseif (isset($_POST['delete_social_link'])) {
        $id = (int)$_POST['delete_social_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM social_links WHERE id = ?");
            $stmt->execute([$id]);
            $success_message = "Social media link deleted successfully.";
            log_activity('system', 'Deleted Social Link', "ID: $id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete social link: " . $e->getMessage();
        }
    }
    // Action 7: Add Navigation Menu Link
    elseif (isset($_POST['add_menu_link'])) {
        $label = trim($_POST['menu_label'] ?? '');
        $url = trim($_POST['menu_url'] ?? '');
        $position = trim($_POST['menu_position'] ?? 'header');
        $sort_order = (int)($_POST['menu_sort_order'] ?? 0);
        
        if (empty($label) || empty($url) || empty($position)) {
            $error_message = "Label, URL and Position are required fields.";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO navigation_menus (label, url, position, sort_order) VALUES (?, ?, ?, ?)");
                $stmt->execute([$label, $url, $position, $sort_order]);
                $success_message = "Navigation menu item added successfully.";
                log_activity('system', 'Added Navigation Menu Item', "Label: $label\nURL: $url\nPosition: $position");
            } catch (PDOException $e) {
                $error_message = "Failed to add menu link: " . $e->getMessage();
            }
        }
    }
    // Action 8: Edit Navigation Menu Link
    elseif (isset($_POST['edit_menu_link'])) {
        $id = (int)$_POST['menu_id'];
        $label = trim($_POST['menu_label'] ?? '');
        $url = trim($_POST['menu_url'] ?? '');
        $position = trim($_POST['menu_position'] ?? 'header');
        $sort_order = (int)($_POST['menu_sort_order'] ?? 0);
        
        if (empty($label) || empty($url) || empty($position)) {
            $error_message = "Label, URL and Position are required fields.";
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE navigation_menus SET label = ?, url = ?, position = ?, sort_order = ? WHERE id = ?");
                $stmt->execute([$label, $url, $position, $sort_order, $id]);
                $success_message = "Navigation menu item updated successfully.";
                log_activity('system', 'Updated Navigation Menu Item', "ID: $id\nLabel: $label\nURL: $url\nPosition: $position");
            } catch (PDOException $e) {
                $error_message = "Failed to update menu link: " . $e->getMessage();
            }
        }
    }
    // Action 9: Delete Navigation Menu Link
    elseif (isset($_POST['delete_menu_link'])) {
        $id = (int)$_POST['delete_menu_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM navigation_menus WHERE id = ?");
            $stmt->execute([$id]);
            $success_message = "Navigation menu item deleted successfully.";
            log_activity('system', 'Deleted Navigation Menu Item', "ID: $id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete menu link: " . $e->getMessage();
        }
    }
    // Action 10: Add Feature Highlight Card
    elseif (isset($_POST['add_feature'])) {
        $title = trim($_POST['feature_title'] ?? '');
        $description = trim($_POST['feature_description'] ?? '');
        $icon = trim($_POST['feature_icon'] ?? 'solar:bolt-bold');
        $sort_order = (int)($_POST['feature_sort_order'] ?? 0);
        
        if (empty($title) || empty($description)) {
            $error_message = "Title and Description are required fields.";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO features (title, description, icon, sort_order) VALUES (?, ?, ?, ?)");
                $stmt->execute([$title, $description, $icon, $sort_order]);
                $success_message = "Feature highlight card added successfully.";
                log_activity('system', 'Added Feature Card', "Title: $title");
            } catch (PDOException $e) {
                $error_message = "Failed to add feature: " . $e->getMessage();
            }
        }
    }
    // Action 11: Edit Feature Highlight Card
    elseif (isset($_POST['edit_feature'])) {
        $id = (int)$_POST['feature_id'];
        $title = trim($_POST['feature_title'] ?? '');
        $description = trim($_POST['feature_description'] ?? '');
        $icon = trim($_POST['feature_icon'] ?? 'solar:bolt-bold');
        $sort_order = (int)($_POST['feature_sort_order'] ?? 0);
        
        if (empty($title) || empty($description)) {
            $error_message = "Title and Description are required fields.";
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE features SET title = ?, description = ?, icon = ?, sort_order = ? WHERE id = ?");
                $stmt->execute([$title, $description, $icon, $sort_order, $id]);
                $success_message = "Feature highlight card updated successfully.";
                log_activity('system', 'Updated Feature Card', "ID: $id\nTitle: $title");
            } catch (PDOException $e) {
                $error_message = "Failed to update feature: " . $e->getMessage();
            }
        }
    }
    // Action 12: Delete Feature Highlight Card
    elseif (isset($_POST['delete_feature'])) {
        $id = (int)$_POST['delete_feature_id'];
        try {
            $stmt = $pdo->prepare("DELETE FROM features WHERE id = ?");
            $stmt->execute([$id]);
            $success_message = "Feature highlight card deleted successfully.";
            log_activity('system', 'Deleted Feature Card', "ID: $id");
        } catch (PDOException $e) {
            $error_message = "Failed to delete feature: " . $e->getMessage();
        }
    }
    // Action 13: Save robots.txt configuration
    elseif (isset($_POST['save_robots_config'])) {
        $robots_txt = $_POST['robots_txt'] ?? '';
        try {
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('robots_txt', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$robots_txt, $robots_txt]);
            
            // Also write to file in root directory
            $file_path = dirname(__DIR__) . '/robots.txt';
            if (file_put_contents($file_path, $robots_txt) !== false) {
                $success_message = "robots.txt updated in database and root file written successfully!";
                log_activity('system', 'Updated robots.txt', "Root Path: robots.txt");
            } else {
                $error_message = "Saved to database, but failed to write robots.txt file to root. Check write permissions.";
            }
        } catch (PDOException $e) {
            $error_message = "Failed to save robots.txt configuration: " . $e->getMessage();
        }
    }
    // Action 14: Auto-Generate Default robots.txt
    elseif (isset($_POST['generate_robots'])) {
        $site_url = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
        $sitemap_url = rtrim($site_url, '/') . '/sitemap.xml';
        
        $robots_content = "User-agent: *\n";
        $robots_content .= "Disallow: /admin/\n";
        $robots_content .= "Disallow: /auth/\n";
        $robots_content .= "Disallow: /db/\n";
        $robots_content .= "Disallow: /uploads/\n";
        $robots_content .= "Disallow: /cart.php\n";
        $robots_content .= "Disallow: /checkout.php\n";
        $robots_content .= "Disallow: /profile.php\n";
        $robots_content .= "Disallow: /setting.php\n";
        $robots_content .= "Disallow: /track-order.php\n";
        $robots_content .= "Disallow: /verify.php\n\n";
        $robots_content .= "Sitemap: " . $sitemap_url;
        
        try {
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('robots_txt', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$robots_content, $robots_content]);
            
            // Also write to file in root directory
            $file_path = dirname(__DIR__) . '/robots.txt';
            if (file_put_contents($file_path, $robots_content) !== false) {
                $success_message = "robots.txt generated dynamically and saved successfully!";
                log_activity('system', 'Generated robots.txt', "Root Path: robots.txt");
            } else {
                $error_message = "Generated internally, but failed to write robots.txt file to root. Check write permissions.";
            }
        } catch (PDOException $e) {
            $error_message = "Failed to auto-generate robots.txt: " . $e->getMessage();
        }
    }
    // Action 15: Save consent countries configuration
    elseif (isset($_POST['save_consent_config'])) {
        $consent_countries = trim($_POST['consent_countries'] ?? '');
        try {
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('consent_countries', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            $stmt->execute([$consent_countries, $consent_countries]);
            $success_message = "Consent target countries updated successfully!";
            log_activity('system', 'Updated Consent Countries', "Countries: $consent_countries");
        } catch (PDOException $e) {
            $error_message = "Failed to save consent countries: " . $e->getMessage();
        }
    }
    // Action 16: Save Social Media Login Configurations
    elseif (isset($_POST['save_social_config'])) {
        $providers_data = $_POST['providers'] ?? [];
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("UPDATE social_logins SET client_id = ?, client_secret = ?, redirect_url = ?, enabled_login = ?, enabled_signup = ? WHERE provider = ?");
            foreach ($providers_data as $p_name => $p_fields) {
                $client_id = trim($p_fields['client_id'] ?? '');
                $client_secret = trim($p_fields['client_secret'] ?? '');
                $redirect_url = trim($p_fields['redirect_url'] ?? '');
                $enabled_login = isset($p_fields['enabled_login']) ? 1 : 0;
                $enabled_signup = isset($p_fields['enabled_signup']) ? 1 : 0;
                $stmt->execute([$client_id, $client_secret, $redirect_url, $enabled_login, $enabled_signup, $p_name]);
            }
            $pdo->commit();
            $success_message = "Social media authentication credentials updated successfully!";
            log_activity('system', 'Updated Social Logins Config', array_keys($providers_data));
            $tab = 'social';
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $error_message = "Failed to update social login settings: " . $e->getMessage();
            $tab = 'social';
        }
    }
    // Action 17: Save reCAPTCHA Security Configurations
    elseif (isset($_POST['save_captcha_config'])) {
        $recaptcha_enabled = isset($_POST['recaptcha_enabled']) ? '1' : '0';
        $recaptcha_site_key = trim($_POST['recaptcha_site_key'] ?? '');
        $recaptcha_secret_key = trim($_POST['recaptcha_secret_key'] ?? '');
        $recaptcha_login = isset($_POST['recaptcha_login']) ? '1' : '0';
        $recaptcha_signup = isset($_POST['recaptcha_signup']) ? '1' : '0';
        $recaptcha_forgot = isset($_POST['recaptcha_forgot']) ? '1' : '0';
        $recaptcha_contact = isset($_POST['recaptcha_contact']) ? '1' : '0';
        $recaptcha_internship = isset($_POST['recaptcha_internship']) ? '1' : '0';
        $recaptcha_learning = isset($_POST['recaptcha_learning']) ? '1' : '0';
        $recaptcha_services = isset($_POST['recaptcha_services']) ? '1' : '0';

        $c_configs = [
            'recaptcha_enabled' => $recaptcha_enabled,
            'recaptcha_site_key' => $recaptcha_site_key,
            'recaptcha_secret_key' => $recaptcha_secret_key,
            'recaptcha_login' => $recaptcha_login,
            'recaptcha_signup' => $recaptcha_signup,
            'recaptcha_forgot' => $recaptcha_forgot,
            'recaptcha_contact' => $recaptcha_contact,
            'recaptcha_internship' => $recaptcha_internship,
            'recaptcha_learning' => $recaptcha_learning,
            'recaptcha_services' => $recaptcha_services,
        ];

        try {
            $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
            foreach ($c_configs as $ck => $cv) {
                $stmt->execute([$ck, $cv, $cv]);
            }
            $success_message = "reCAPTCHA configurations and rules saved in database successfully!";
            get_setting('', null, true); // Reload global settings cache
            log_activity('system', 'Updated reCAPTCHA Settings', "Enabled: $recaptcha_enabled");
            $tab = 'captcha';
        } catch (PDOException $e) {
            $error_message = "Failed to update reCAPTCHA settings: " . $e->getMessage();
            $tab = 'captcha';
        }
    }
}

// Fetch current configurations
try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    $settings = [];
}

$site_name = $settings['site_name'] ?? 'Dameosai';
$contact_email = $settings['contact_email'] ?? 'info@dameosai.com';
$contact_phone = $settings['contact_phone'] ?? '+92 300 1234567';
$contact_address = $settings['contact_address'] ?? 'Software House Block A, Islamabad, Pakistan';
$maintenance_mode = $settings['maintenance_mode'] ?? '0';
$favicon_path = $settings['favicon_path'] ?? 'assets/logo/favicon.png';
$logo_path = $settings['logo_path'] ?? '';
$map_embed_link = $settings['map_embed_link'] ?? '';

// Robots.txt default setup and loading
$site_url_for_robots = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
$default_robots_txt = "User-agent: *\nDisallow: /admin/\nDisallow: /auth/\nDisallow: /db/\nDisallow: /uploads/\nDisallow: /cart.php\nDisallow: /checkout.php\nDisallow: /profile.php\nDisallow: /setting.php\nDisallow: /track-order.php\nDisallow: /verify.php\n\nSitemap: " . rtrim($site_url_for_robots, '/') . '/sitemap.xml';
$robots_txt_val = $settings['robots_txt'] ?? $default_robots_txt;

// Consent target countries setup and loading
$consent_countries_val = $settings['consent_countries'] ?? 'AT,BE,BG,HR,CY,CZ,DK,EE,FI,FR,DE,GR,HU,IE,IT,LV,LT,LU,MT,NL,PL,PT,RO,SK,SI,ES,SE,GB,CH,NO,IS,LI';

// Hero banner and footer descriptions configurations
$hero_badge = $settings['hero_badge'] ?? 'IT Solutions & Software Development';
$hero_title = $settings['hero_title'] ?? 'Experience the Science of Clean Code.';
$hero_description = $settings['hero_description'] ?? 'We craft high-performance SaaS applications, custom mobile platforms, and secure automation scripts engineered to scale.';
$hero_btn_text = $settings['hero_btn_text'] ?? 'Browse Code Shop';
$hero_btn_url = $settings['hero_btn_url'] ?? 'projects';
$site_footer_description = $settings['site_footer_description'] ?? 'A premium software house and digital services marketplace. We design and deliver custom web platforms, mobile apps, and SaaS templates engineered for speed and scale.';

// Fetch custom navigation menus
$menus_list = [];
try {
    $menus_list = $pdo->query("SELECT * FROM navigation_menus ORDER BY position ASC, sort_order ASC, id ASC")->fetchAll();
} catch (PDOException $e) {}

// Fetch custom features list
$features_list = [];
try {
    $features_list = $pdo->query("SELECT * FROM features ORDER BY sort_order ASC, id ASC")->fetchAll();
} catch (PDOException $e) {}

// Fetch social logins configurations
$social_logins_list = [];
try {
    $social_logins_list = $pdo->query("SELECT * FROM social_logins ORDER BY id ASC")->fetchAll();
} catch (PDOException $e) {}

// reCAPTCHA configuration values from database
$recaptcha_enabled = $settings['recaptcha_enabled'] ?? '1';
$recaptcha_site_key = $settings['recaptcha_site_key'] ?? '6LfvezwtAAAAAL-S3_W6ybqq7OrJ4yEODbXs7F3d';
$recaptcha_secret_key = $settings['recaptcha_secret_key'] ?? '6LfvezwtAAAAAGrYMju25XTWBVt-W-gDBe3XAr4_';
$recaptcha_login = $settings['recaptcha_login'] ?? '1';
$recaptcha_signup = $settings['recaptcha_signup'] ?? '1';
$recaptcha_forgot = $settings['recaptcha_forgot'] ?? '1';
$recaptcha_contact = $settings['recaptcha_contact'] ?? '1';
$recaptcha_internship = $settings['recaptcha_internship'] ?? '1';
$recaptcha_learning = $settings['recaptcha_learning'] ?? '1';
$recaptcha_services = $settings['recaptcha_services'] ?? '1';

// Fetch SEO data for selected page
$seo_data = null;
try {
    $stmt = $pdo->prepare("SELECT * FROM page_meta WHERE page_name = ? LIMIT 1");
    $stmt->execute([$selected_page]);
    $seo_data = $stmt->fetch();
} catch (PDOException $e) {
    // Fail silently
}

// Helper function for readable page labels
if (!function_exists('get_readable_page_label')) {
    function get_readable_page_label($name) {
        $custom_labels = [
            'index' => 'Home Page (index)',
            'about' => 'About Us (about)',
            'services' => 'Services (services)',
            'projects' => 'Projects Catalog (projects)',
            'internship' => 'Internships (internship)',
            'learning' => 'Learning Programs (learning)',
            'contact' => 'Contact Us (contact)',
            'checkout' => 'Checkout Portal (checkout)',
            'track-order' => 'Track Order Status (track-order)',
            'login' => 'Sign In (login)',
            'signup' => 'Sign Up (signup)',
            'forgot-password' => 'Forgot Password (forgot-password)',
            'activate' => 'Account Activation (activate)',
            'cart' => 'Shopping Cart (cart)',
            'profile' => 'User Profile (profile)',
            'setting' => 'User Settings (setting)',
            'companies' => 'Group Companies (companies)',
            'project-detail' => 'Project Details (project-detail)',
            'support' => 'Help & Support (support)',
            'cookies' => 'Cookie Policy (cookies)',
            'privacy-policy' => 'Privacy Policy (privacy-policy)',
            'term-and-condition' => 'Terms & Conditions (term-and-condition)',
        ];
        if (isset($custom_labels[$name])) {
            return $custom_labels[$name];
        }
        $formatted = str_replace(['-', '_'], ' ', $name);
        return ucwords($formatted) . ' (' . $name . ')';
    }
}

// Dynamically scan directories for available PHP pages
$main_pages = [];
$scan_directories = [
    dirname(__DIR__),
    dirname(__DIR__) . '/policies'
];
$exclude_files = [
    'verify.php',
    'maintenance.php',
    'subscribe.php',
    'db/config.php',
];

foreach ($scan_directories as $dir) {
    if (is_dir($dir)) {
        $files = glob($dir . '/*.php');
        if ($files) {
            foreach ($files as $file) {
                $filename = basename($file);
                if (in_array($filename, $exclude_files) || strpos($filename, 'admin_') === 0) {
                    continue;
                }
                $page_name = basename($file, '.php');
                $main_pages[$page_name] = get_readable_page_label($page_name);
            }
        }
    }
}

// Add any other page currently in page_meta DB that isn't physically on disk yet
try {
    $db_pages_stmt = $pdo->query("SELECT DISTINCT page_name FROM page_meta");
    $db_pages = $db_pages_stmt->fetchAll(PDO::FETCH_COLUMN);
    foreach ($db_pages as $db_page) {
        if (!empty($db_page) && !in_array($db_page, ['login', 'signup', 'forgot-password', 'activate']) && !array_key_exists($db_page, $main_pages)) {
            $main_pages[$db_page] = get_readable_page_label($db_page);
        }
    }
} catch (PDOException $e) {}

// If a custom page is selected, make sure it is added to the list
if ($selected_page !== 'custom_page_input' && !in_array($selected_page, ['login', 'signup', 'forgot-password', 'activate']) && !array_key_exists($selected_page, $main_pages)) {
    $main_pages[$selected_page] = get_readable_page_label($selected_page);
}

$page_title = "System Settings & SEO";
include '../assets/php/admin_header.php';
include '../assets/php/admin_sidebar.php';
?>

<div class="space-y-6 max-w-4xl">
    <div class="flex justify-between items-center pb-4 border-b border-slate-150 dark:border-slate-800">
        <div>
            <h1 class="font-heading font-extrabold text-2xl text-slate-900 dark:text-white">Portal & Settings Manager</h1>
            <p class="text-xs text-slate-550 dark:text-slate-400 mt-1">Manage global system configurations, assets, social connections, and customize page metadata SEO tags.</p>
        </div>
    </div>

    <!-- Alert triggers -->
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-error text-xs p-4 bg-red-50 border border-red-200 text-red-700 rounded-xl mb-4"><?php echo h($error_message); ?></div>
    <?php endif; ?>
    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success text-xs p-4 bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl mb-4"><?php echo h($success_message); ?></div>
    <?php endif; ?>

    <!-- Tabs selector navigation (Separate buttons like Internship page) -->
    <div class="flex border-b border-slate-200 dark:border-slate-850 gap-2 pb-px mb-6 overflow-x-auto">
        <a href="setting?tab=global" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 whitespace-nowrap transition-colors <?php echo $tab === 'global' ? 'border-indigo-600 text-indigo-600 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-455 dark:text-slate-550 hover:text-slate-800 dark:hover:text-slate-350' ?>">Global Configuration</a>
        <a href="setting?tab=social" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 whitespace-nowrap transition-colors <?php echo $tab === 'social' ? 'border-indigo-600 text-indigo-600 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-455 dark:text-slate-550 hover:text-slate-800 dark:hover:text-slate-350' ?>">Social Logins</a>
        <a href="setting?tab=captcha" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 whitespace-nowrap transition-colors <?php echo $tab === 'captcha' ? 'border-indigo-600 text-indigo-600 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-455 dark:text-slate-550 hover:text-slate-800 dark:hover:text-slate-350' ?>">reCAPTCHA Security</a>
        <a href="setting?tab=menus" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 whitespace-nowrap transition-colors <?php echo $tab === 'menus' ? 'border-indigo-600 text-indigo-600 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-455 dark:text-slate-550 hover:text-slate-800 dark:hover:text-slate-350' ?>">Navigation Menus</a>
        <a href="setting?tab=features" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 whitespace-nowrap transition-colors <?php echo $tab === 'features' ? 'border-indigo-600 text-indigo-600 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-455 dark:text-slate-550 hover:text-slate-800 dark:hover:text-slate-350' ?>">Feature Highlights</a>
        <a href="setting?tab=seo" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 whitespace-nowrap transition-colors <?php echo $tab === 'seo' ? 'border-indigo-600 text-indigo-600 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-455 dark:text-slate-550 hover:text-slate-800 dark:hover:text-slate-350' ?>">Page SEO Metadata</a>
        <a href="setting?tab=robots" class="px-5 py-3 text-xs font-bold uppercase tracking-wider border-b-2 whitespace-nowrap transition-colors <?php echo $tab === 'robots' ? 'border-indigo-600 text-indigo-600 dark:border-violet-400 dark:text-violet-400' : 'border-transparent text-slate-455 dark:text-slate-550 hover:text-slate-800 dark:hover:text-slate-350' ?>">Crawlers & Consent</a>
    </div>

    <!-- TAB 1: GLOBAL CONFIGURATION -->
    <?php if ($tab === 'global'): ?>
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-2xl shadow-sm">
            <form method="POST" action="" enctype="multipart/form-data" class="space-y-6 text-xs">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="save_global_config" value="1">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <!-- Website Name -->
                    <div class="space-y-1.5 col-span-1">
                        <label for="site_name" class="block font-bold text-slate-450 uppercase tracking-widest text-[9px]">Website Name *</label>
                        <input type="text" id="site_name" name="site_name" required value="<?php echo h($site_name); ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none focus:border-indigo-500">
                    </div>

                    <!-- Header Logo upload -->
                    <div class="space-y-1.5 col-span-1">
                        <label for="site_logo" class="block font-bold text-slate-450 uppercase tracking-widest text-[9px]">Header Logo (PNG, JPG, WEBP, SVG)</label>
                        <div class="flex items-center gap-4">
                            <div class="h-10 min-w-[40px] px-2 rounded-lg overflow-hidden border border-slate-200/50 dark:border-slate-800/50 shrink-0 bg-slate-50 flex items-center justify-center">
                                <?php if (!empty($logo_path)): ?>
                                    <img src="../<?php echo h($logo_path); ?>" class="max-h-8 w-auto object-contain">
                                <?php else: ?>
                                    <span class="text-[10px] text-slate-400">None</span>
                                <?php endif; ?>
                            </div>
                            <input type="file" id="site_logo" name="site_logo" accept="image/*" class="w-full text-slate-450 file:mr-4 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[10px] file:font-semibold file:bg-blue-50 dark:file:bg-blue-950/20 file:text-[#0066ff] dark:file:text-blue-400 cursor-pointer">
                        </div>
                    </div>

                    <!-- Favicon upload -->
                    <div class="space-y-1.5 col-span-1">
                        <label for="favicon" class="block font-bold text-slate-450 uppercase tracking-widest text-[9px]">Favicon Logo (PNG, ICO, JPG, WEBP)</label>
                        <div class="flex items-center gap-4">
                            <div class="w-10 h-10 rounded-lg overflow-hidden border border-slate-200/50 dark:border-slate-800/50 shrink-0 bg-slate-50 flex items-center justify-center p-1">
                                <img src="../<?php echo h($favicon_path); ?>" class="max-h-full max-w-full object-contain">
                            </div>
                            <input type="file" id="favicon" name="favicon" accept="image/*" class="w-full text-slate-450 file:mr-4 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[10px] file:font-semibold file:bg-indigo-50 dark:file:bg-violet-950/20 file:text-indigo-650 dark:file:text-violet-400 cursor-pointer">
                        </div>
                    </div>
                </div>

                <hr class="border-slate-100 dark:border-slate-850/50">

                <h4 class="font-bold text-slate-500 uppercase tracking-wider text-[10px]">Contact Details</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div class="space-y-1.5">
                        <label for="contact_email" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Contact Email Address *</label>
                        <input type="email" id="contact_email" name="contact_email" required value="<?php echo h($contact_email); ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none focus:border-indigo-500">
                    </div>
                    <div class="space-y-1.5">
                        <label for="contact_phone" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Contact Phone Number</label>
                        <input type="text" id="contact_phone" name="contact_phone" value="<?php echo h($contact_phone); ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none focus:border-indigo-500">
                    </div>
                    <div class="space-y-1.5 sm:col-span-2">
                        <label for="contact_address" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Office Address</label>
                        <textarea id="contact_address" name="contact_address" rows="2" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none rounded-xl focus:border-indigo-500"><?php echo h($contact_address); ?></textarea>
                    </div>
                    <div class="space-y-1.5 sm:col-span-2">
                        <label for="map_embed_link" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Google Maps Embed Link (Iframe Src URL)</label>
                        <input type="url" id="map_embed_link" name="map_embed_link" value="<?php echo h($map_embed_link); ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none focus:border-indigo-500" placeholder="e.g. https://www.google.com/maps/embed?pb=...">
                        <p class="text-[10px] text-slate-450 mt-1 font-light">Copy only the <code>src</code> attribute URL from the Google Maps "Embed a map" share HTML code.</p>
                    </div>
                </div>

                <hr class="border-slate-100 dark:border-slate-850/50">

                <hr class="border-slate-100 dark:border-slate-850/50">

                <h4 class="font-bold text-slate-500 uppercase tracking-wider text-[10px]">Homepage Hero Banner Configuration</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div class="space-y-1.5">
                        <label for="hero_badge" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Hero Small Top Badge Text</label>
                        <input type="text" id="hero_badge" name="hero_badge" value="<?php echo h($hero_badge); ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none focus:border-indigo-500">
                    </div>
                    <div class="space-y-1.5">
                        <label for="hero_title" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Hero Title Heading</label>
                        <input type="text" id="hero_title" name="hero_title" value="<?php echo h($hero_title); ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none focus:border-indigo-500">
                    </div>
                    <div class="space-y-1.5 sm:col-span-2">
                        <label for="hero_description" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Hero Subtitle / Description Text</label>
                        <textarea id="hero_description" name="hero_description" rows="2" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none rounded-xl focus:border-indigo-500"><?php echo h($hero_description); ?></textarea>
                    </div>
                    <div class="space-y-1.5">
                        <label for="hero_btn_text" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Hero Action Button Text</label>
                        <input type="text" id="hero_btn_text" name="hero_btn_text" value="<?php echo h($hero_btn_text); ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none focus:border-indigo-500">
                    </div>
                    <div class="space-y-1.5">
                        <label for="hero_btn_url" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Hero Action Button Link (URL)</label>
                        <input type="text" id="hero_btn_url" name="hero_btn_url" value="<?php echo h($hero_btn_url); ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none focus:border-indigo-500">
                    </div>
                </div>

                <hr class="border-slate-100 dark:border-slate-850/50">

                <h4 class="font-bold text-slate-500 uppercase tracking-wider text-[10px]">Branding Copy (Global Footer)</h4>
                <div class="space-y-1.5">
                    <label for="site_footer_description" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Footer Paragraph Brand Text</label>
                    <textarea id="site_footer_description" name="site_footer_description" rows="2" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none rounded-xl focus:border-indigo-500"><?php echo h($site_footer_description); ?></textarea>
                </div>

                <hr class="border-slate-100 dark:border-slate-850/50">

                <div class="flex items-center justify-between border-t border-slate-100 dark:border-slate-800 pt-4">
                    <div>
                        <h4 class="font-bold text-slate-500 uppercase tracking-widest text-[9px]">Maintenance Mode</h4>
                        <p class="text-[10px] text-slate-400 mt-0.5 font-light">Lock website access for non-administrator users during portal updates.</p>
                    </div>
                    <input type="checkbox" name="maintenance_mode" value="1" <?php echo $maintenance_mode === '1' ? 'checked' : ''; ?> class="w-5 h-5 rounded cursor-pointer accent-indigo-650">
                </div>

                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-6 rounded-xl w-full shadow-md transition-all cursor-pointer">Save Configurations</button>
            </form>
        </div>

        <!-- Dynamic Social Links Section -->
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-2xl shadow-sm space-y-4 mt-6">
            <div class="flex justify-between items-center pb-3 border-b border-slate-100 dark:border-slate-800">
                <div>
                    <h4 class="font-bold text-slate-900 dark:text-white uppercase tracking-wider text-[11px]">Dynamic Social Media Links</h4>
                    <p class="text-[10px] text-slate-450 mt-0.5">Add custom platforms and redirection links directly to the global website footer.</p>
                </div>
                <button type="button" onclick="openAddSocialModal()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-3 rounded-xl text-[10px] shadow-sm transition-all cursor-pointer inline-flex items-center gap-1">
                    <span class="iconify text-sm" data-icon="solar:plus-bold"></span> Add Icon Link
                </button>
            </div>

            <div class="border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden mt-3 bg-slate-50/50 dark:bg-slate-900/10">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-100 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700 font-bold uppercase tracking-wider text-slate-500">
                            <th class="p-3 text-[10px]">Platform Name</th>
                            <th class="p-3 text-[10px]">Iconify Icon</th>
                            <th class="p-3 text-[10px]">URL Link</th>
                            <th class="p-3 text-[10px] text-center">Sort Order</th>
                            <th class="p-3 text-right text-[10px]">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $dynamic_socials = [];
                        try {
                            $dynamic_socials = $pdo->query("SELECT * FROM social_links ORDER BY sort_order ASC, id ASC")->fetchAll();
                        } catch (PDOException $e) {}
                        if (count($dynamic_socials) > 0):
                            foreach ($dynamic_socials as $ds):
                        ?>
                            <tr class="border-b border-slate-200/50 dark:border-slate-800/50 hover:bg-slate-100/50 dark:hover:bg-slate-800/40 last:border-none">
                                <td class="p-3 font-semibold text-slate-800 dark:text-white"><?php echo h($ds['name']); ?></td>
                                <td class="p-3 font-mono text-[10px] text-slate-500 flex items-center gap-2">
                                    <span class="iconify text-lg text-slate-700 dark:text-slate-350" data-icon="<?php echo h($ds['icon']); ?>"></span>
                                    <code><?php echo h($ds['icon']); ?></code>
                                </td>
                                <td class="p-3 text-slate-650 dark:text-slate-400 max-w-[200px] truncate"><a href="<?php echo h($ds['url']); ?>" target="_blank" class="hover:underline text-indigo-650 dark:text-violet-400"><?php echo h($ds['url']); ?></a></td>
                                <td class="p-3 text-center font-semibold text-slate-700 dark:text-slate-300"><?php echo (int)$ds['sort_order']; ?></td>
                                <td class="p-3 text-right">
                                    <div class="flex items-center justify-end gap-2.5">
                                        <button type="button" onclick="openEditSocialModal(<?php echo h(json_encode($ds)); ?>)" class="text-indigo-650 hover:text-indigo-900 dark:text-violet-400 dark:hover:text-violet-300 p-0.5 cursor-pointer">
                                            <span class="iconify text-base" data-icon="solar:pen-bold"></span>
                                        </button>
                                        <button type="button" onclick="openDeleteSocialModal(<?php echo $ds['id']; ?>, '<?php echo h(addslashes($ds['name'])); ?>')" class="text-rose-600 hover:text-rose-900 p-0.5 cursor-pointer">
                                            <span class="iconify text-base" data-icon="solar:trash-bin-trash-bold"></span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php 
                            endforeach;
                        else:
                        ?>
                            <tr>
                                <td colspan="5" class="text-center py-6 text-slate-400">No dynamic social links configured yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- TAB: SOCIAL MEDIA AUTHENTICATION -->
    <?php if ($tab === 'social'): ?>
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-2xl shadow-sm space-y-6">
            <div class="pb-4 border-b border-slate-100 dark:border-slate-800/50 flex flex-wrap justify-between items-center gap-2">
                <div>
                    <h4 class="font-bold text-slate-900 dark:text-white uppercase tracking-wider text-[11px]">Social Media Single Sign-On (OAuth 2.0)</h4>
                    <p class="text-[10px] text-slate-450 mt-0.5">Configure OAuth 2.0 API credentials to allow users to sign in and register seamlessly with social accounts.</p>
                </div>
            </div>

            <form method="POST" action="" class="space-y-6 text-xs">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="save_social_config" value="1">

                <?php 
                $provider_meta = [
                    'google' => [
                        'label' => 'Google Account',
                        'icon' => 'logos:google-icon',
                        'badge' => 'Google Cloud Console',
                        'doc' => 'https://console.cloud.google.com/apis/credentials',
                        'desc' => 'Allows one-click sign in and registration using verified Google accounts.'
                    ],
                    'github' => [
                        'label' => 'GitHub Developer',
                        'icon' => 'logos:github-icon',
                        'badge' => 'GitHub OAuth Apps',
                        'doc' => 'https://github.com/settings/developers',
                        'desc' => 'Ideal for developers and tech teams accessing code shops and repositories.'
                    ],
                    'facebook' => [
                        'label' => 'Facebook / Meta',
                        'icon' => 'logos:facebook',
                        'badge' => 'Meta for Developers',
                        'doc' => 'https://developers.facebook.com/apps/',
                        'desc' => 'Allows standard Meta login for retail and enterprise consumer accounts.'
                    ]
                ];

                $sp_map = [];
                foreach ($social_logins_list as $sp) {
                    $sp_map[$sp['provider']] = $sp;
                }

                $site_root = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
                foreach ($provider_meta as $prov_key => $p_meta):
                    $current_p = $sp_map[$prov_key] ?? [
                        'client_id' => '',
                        'client_secret' => '',
                        'redirect_url' => rtrim($site_root, '/') . '/auth/social-callback?provider=' . $prov_key,
                        'enabled_login' => 0,
                        'enabled_signup' => 0
                    ];
                    $default_redirect = rtrim($site_root, '/') . '/auth/social-callback?provider=' . $prov_key;
                    $redirect_val = !empty($current_p['redirect_url']) ? $current_p['redirect_url'] : $default_redirect;
                ?>
                    <div class="border border-slate-200/80 dark:border-slate-800/80 rounded-2xl p-5 bg-slate-50/50 dark:bg-slate-900/30 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-200/60 dark:border-slate-800/60">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-xl bg-white dark:bg-slate-800 flex items-center justify-center shadow-xs border border-slate-200/50 dark:border-slate-700/50 shrink-0">
                                    <span class="iconify text-2xl" data-icon="<?php echo $p_meta['icon']; ?>"></span>
                                </div>
                                <div>
                                    <h5 class="font-bold text-slate-800 dark:text-white text-sm"><?php echo h($p_meta['label']); ?></h5>
                                    <p class="text-[10px] text-slate-450"><?php echo h($p_meta['desc']); ?></p>
                                </div>
                            </div>
                            <div class="flex items-center gap-3">
                                <a href="<?php echo $p_meta['doc']; ?>" target="_blank" rel="noopener noreferrer" class="text-[10px] font-semibold text-indigo-600 dark:text-violet-400 hover:underline flex items-center gap-1">
                                    <span class="iconify text-xs" data-icon="solar:link-bold"></span> <?php echo h($p_meta['badge']); ?>
                                </a>
                            </div>
                        </div>

                        <!-- Toggles for Login and Signup -->
                        <div class="flex flex-wrap items-center gap-6 py-1">
                            <label class="flex items-center gap-2 cursor-pointer select-none">
                                <input type="checkbox" name="providers[<?php echo $prov_key; ?>][enabled_login]" value="1" <?php echo !empty($current_p['enabled_login']) ? 'checked' : ''; ?> class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 accent-indigo-600 cursor-pointer">
                                <span class="font-semibold text-slate-700 dark:text-slate-300 text-xs">Enable on Sign In / Login Page</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer select-none">
                                <input type="checkbox" name="providers[<?php echo $prov_key; ?>][enabled_signup]" value="1" <?php echo !empty($current_p['enabled_signup']) ? 'checked' : ''; ?> class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 accent-indigo-600 cursor-pointer">
                                <span class="font-semibold text-slate-700 dark:text-slate-300 text-xs">Enable on Registration / Sign Up Page</span>
                            </label>
                        </div>

                        <!-- Credentials Grid -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-1">
                            <div class="space-y-1">
                                <label class="block font-bold text-slate-450 uppercase tracking-widest text-[9px]">Client ID / App ID</label>
                                <input type="text" name="providers[<?php echo $prov_key; ?>][client_id]" value="<?php echo h($current_p['client_id']); ?>" placeholder="e.g. 1234567890-xxx.apps.googleusercontent.com" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#1a233a] text-slate-800 dark:text-white font-mono text-xs outline-none focus:border-indigo-500">
                            </div>
                            <div class="space-y-1">
                                <label class="block font-bold text-slate-450 uppercase tracking-widest text-[9px]">Client Secret / App Secret</label>
                                <input type="password" name="providers[<?php echo $prov_key; ?>][client_secret]" value="<?php echo h($current_p['client_secret']); ?>" placeholder="••••••••••••••••••••" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#1a233a] text-slate-800 dark:text-white font-mono text-xs outline-none focus:border-indigo-500">
                            </div>
                            <div class="col-span-1 md:col-span-2 space-y-1">
                                <label class="block font-bold text-slate-450 uppercase tracking-widest text-[9px]">Authorized Redirect / Callback URI</label>
                                <div class="flex items-center gap-2">
                                    <input type="text" id="cb_<?php echo $prov_key; ?>" name="providers[<?php echo $prov_key; ?>][redirect_url]" value="<?php echo h($redirect_val); ?>" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#1a233a] text-slate-800 dark:text-white font-mono text-xs outline-none focus:border-indigo-500">
                                    <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('cb_<?php echo $prov_key; ?>').value); alert('Callback URL copied to clipboard!');" class="px-3 py-2 bg-slate-200 dark:bg-slate-800 hover:bg-slate-300 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 font-semibold rounded-xl text-xs shrink-0 transition-colors cursor-pointer">
                                        Copy URI
                                    </button>
                                </div>
                                <p class="text-[10px] text-slate-450">Paste this exact URL into your OAuth Provider's Authorized Redirect URIs setting.</p>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-6 rounded-xl w-full shadow-md transition-all cursor-pointer">
                    Save Social Media Authentication Settings
                </button>
            </form>
        </div>
    <?php endif; ?>

    <!-- TAB: RECAPTCHA SECURITY CONFIGURATION -->
    <?php if ($tab === 'captcha'): ?>
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-2xl shadow-sm space-y-6">
            <div class="pb-4 border-b border-slate-100 dark:border-slate-800/50 flex flex-wrap justify-between items-center gap-2">
                <div>
                    <h4 class="font-bold text-slate-900 dark:text-white uppercase tracking-wider text-[11px]">Google reCAPTCHA v2 / Bot Protection</h4>
                    <p class="text-[10px] text-slate-450 mt-0.5">Manage spam prevention and bot mitigation across your authentication and inquiry forms entirely from the database.</p>
                </div>
                <div>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold <?php echo $recaptcha_enabled === '1' ? 'bg-emerald-100 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400' : 'bg-slate-100 dark:bg-slate-800 text-slate-500'; ?>">
                        <span class="w-2 h-2 rounded-full <?php echo $recaptcha_enabled === '1' ? 'bg-emerald-500 animate-pulse' : 'bg-slate-400'; ?>"></span>
                        <?php echo $recaptcha_enabled === '1' ? 'Protection Active' : 'Protection Disabled'; ?>
                    </span>
                </div>
            </div>

            <form method="POST" action="" class="space-y-6 text-xs">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="save_captcha_config" value="1">

                <!-- Master Toggle -->
                <div class="p-4 rounded-2xl bg-indigo-50/50 dark:bg-indigo-950/20 border border-indigo-100 dark:border-indigo-900/40 flex items-center justify-between">
                    <div>
                        <h5 class="font-bold text-slate-900 dark:text-white text-sm">Master reCAPTCHA Verification</h5>
                        <p class="text-[10px] text-slate-500 dark:text-slate-400">Toggle overall reCAPTCHA verification on or off across the entire site.</p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="recaptcha_enabled" value="1" <?php echo $recaptcha_enabled === '1' ? 'checked' : ''; ?> class="sr-only peer">
                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer dark:bg-slate-700 peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
                    </label>
                </div>

                <!-- API Keys Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div class="space-y-1.5">
                        <label for="recaptcha_site_key" class="block font-bold text-slate-450 uppercase tracking-widest text-[9px]">reCAPTCHA Site Key (Public Key) *</label>
                        <input type="text" id="recaptcha_site_key" name="recaptcha_site_key" value="<?php echo h($recaptcha_site_key); ?>" required placeholder="e.g. 6Lf..." class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white font-mono text-xs outline-none focus:border-indigo-500">
                        <p class="text-[10px] text-slate-450">Rendered client-side in the HTML widget.</p>
                    </div>

                    <div class="space-y-1.5">
                        <label for="recaptcha_secret_key" class="block font-bold text-slate-450 uppercase tracking-widest text-[9px]">reCAPTCHA Secret Key (Private Key) *</label>
                        <input type="text" id="recaptcha_secret_key" name="recaptcha_secret_key" value="<?php echo h($recaptcha_secret_key); ?>" required placeholder="e.g. 6Lf..." class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white font-mono text-xs outline-none focus:border-indigo-500">
                        <p class="text-[10px] text-slate-450">Kept secure in the database for server-side verification.</p>
                    </div>
                </div>

                <!-- Protected Forms Configuration -->
                <div class="space-y-3 pt-2">
                    <label class="block font-bold text-slate-450 uppercase tracking-widest text-[10px]">Select Forms To Protect With reCAPTCHA</label>
                    <p class="text-[10px] text-slate-450 -mt-1">Enable or disable captcha verification for specific workflows individually:</p>
                    
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 pt-1">
                        <label class="flex items-center gap-3 p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#1a233a] cursor-pointer hover:border-indigo-300 transition-colors">
                            <input type="checkbox" name="recaptcha_login" value="1" <?php echo $recaptcha_login === '1' ? 'checked' : ''; ?> class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 accent-indigo-600 cursor-pointer">
                            <div>
                                <span class="font-bold text-slate-800 dark:text-white text-xs block">Sign In (Login)</span>
                                <span class="text-[10px] text-slate-450 block">Protects against credential stuffing</span>
                            </div>
                        </label>

                        <label class="flex items-center gap-3 p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#1a233a] cursor-pointer hover:border-indigo-300 transition-colors">
                            <input type="checkbox" name="recaptcha_signup" value="1" <?php echo $recaptcha_signup === '1' ? 'checked' : ''; ?> class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 accent-indigo-600 cursor-pointer">
                            <div>
                                <span class="font-bold text-slate-800 dark:text-white text-xs block">Sign Up (Registration)</span>
                                <span class="text-[10px] text-slate-450 block">Prevents fake account registrations</span>
                            </div>
                        </label>

                        <label class="flex items-center gap-3 p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#1a233a] cursor-pointer hover:border-indigo-300 transition-colors">
                            <input type="checkbox" name="recaptcha_forgot" value="1" <?php echo $recaptcha_forgot === '1' ? 'checked' : ''; ?> class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 accent-indigo-600 cursor-pointer">
                            <div>
                                <span class="font-bold text-slate-800 dark:text-white text-xs block">Forgot Password</span>
                                <span class="text-[10px] text-slate-450 block">Stops password reset email spam</span>
                            </div>
                        </label>

                        <label class="flex items-center gap-3 p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#1a233a] cursor-pointer hover:border-indigo-300 transition-colors">
                            <input type="checkbox" name="recaptcha_contact" value="1" <?php echo $recaptcha_contact === '1' ? 'checked' : ''; ?> class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 accent-indigo-600 cursor-pointer">
                            <div>
                                <span class="font-bold text-slate-800 dark:text-white text-xs block">Contact Us Form</span>
                                <span class="text-[10px] text-slate-450 block">Blocks inbox contact spam</span>
                            </div>
                        </label>

                        <label class="flex items-center gap-3 p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#1a233a] cursor-pointer hover:border-indigo-300 transition-colors">
                            <input type="checkbox" name="recaptcha_internship" value="1" <?php echo $recaptcha_internship === '1' ? 'checked' : ''; ?> class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 accent-indigo-600 cursor-pointer">
                            <div>
                                <span class="font-bold text-slate-800 dark:text-white text-xs block">Internship Application</span>
                                <span class="text-[10px] text-slate-450 block">Protects career applications</span>
                            </div>
                        </label>

                        <label class="flex items-center gap-3 p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#1a233a] cursor-pointer hover:border-indigo-300 transition-colors">
                            <input type="checkbox" name="recaptcha_learning" value="1" <?php echo $recaptcha_learning === '1' ? 'checked' : ''; ?> class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 accent-indigo-600 cursor-pointer">
                            <div>
                                <span class="font-bold text-slate-800 dark:text-white text-xs block">Academy Course Modal</span>
                                <span class="text-[10px] text-slate-450 block">Protects learning admissions</span>
                            </div>
                        </label>

                        <label class="flex items-center gap-3 p-3.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-[#1a233a] cursor-pointer hover:border-indigo-300 transition-colors">
                            <input type="checkbox" name="recaptcha_services" value="1" <?php echo $recaptcha_services === '1' ? 'checked' : ''; ?> class="w-4 h-4 rounded text-indigo-600 focus:ring-indigo-500 accent-indigo-600 cursor-pointer">
                            <div>
                                <span class="font-bold text-slate-800 dark:text-white text-xs block">Service Quotes Form</span>
                                <span class="text-[10px] text-slate-450 block">Prevents automated quote spam</span>
                            </div>
                        </label>
                    </div>
                </div>

                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-6 rounded-xl w-full shadow-md transition-all cursor-pointer">
                    Save reCAPTCHA Configurations in Database
                </button>
            </form>
        </div>
    <?php endif; ?>

    <!-- TAB 2: PAGE-SPECIFIC SEO METADATA -->
    <?php if ($tab === 'seo'): ?>
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-2xl shadow-sm space-y-6">
            
            <!-- Page Selector & Sitemap Action bar -->
            <div class="flex flex-wrap justify-between items-center gap-4 pb-4 border-b border-slate-100 dark:border-slate-800/50">
                <div class="space-y-1.5 max-w-sm text-xs w-full sm:w-auto">
                    <label for="seo-page-select" class="block font-bold text-slate-450 uppercase tracking-widest text-[9px]">Select Page to Modify</label>
                    <select id="seo-page-select" onchange="redirectPageSeo(this.value)" class="w-full px-3 py-2.5 border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#2a2a2c] text-xs outline-none rounded-xl focus:border-indigo-500 text-slate-800 dark:text-white font-semibold">
                        <?php foreach ($main_pages as $name => $lbl): ?>
                            <option value="<?php echo h($name); ?>" <?php echo $selected_page === $name ? 'selected' : ''; ?>><?php echo h($lbl); ?></option>
                        <?php endforeach; ?>
                        <option value="custom_page_input" <?php echo $selected_page === 'custom_page_input' ? 'selected' : ''; ?>>+ Create SEO for Custom Page...</option>
                    </select>
                </div>
                
                <form method="POST" action="" class="shrink-0 pt-3 sm:pt-0">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <button type="submit" name="generate_sitemap" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2.5 px-5 rounded-xl text-xs shadow-md transition-all cursor-pointer flex items-center gap-1.5">
                        <span class="iconify text-base" data-icon="solar:globus-bold"></span> Generate sitemap.xml
                    </button>
                </form>
            </div>

            <!-- Meta settings form -->
            <form method="POST" action="" class="space-y-5 text-xs">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="save_seo_config" value="1">
                
                <?php if ($selected_page === 'custom_page_input'): ?>
                    <!-- Page Meta Name Input (Custom) -->
                    <div class="space-y-1.5">
                        <label for="seo-meta-page-name" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Page Identifier / Name (e.g. terms, career) *</label>
                        <input type="text" id="seo-meta-page-name" name="meta_page_name" required value="" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none focus:border-indigo-500" placeholder="Enter page name identifier (e.g. privacy-policy)">
                        <p class="text-[10px] text-slate-400 mt-1 font-light">Enter the exact name of the file or URL route (without the .php extension).</p>
                    </div>
                <?php else: ?>
                    <input type="hidden" name="meta_page_name" value="<?php echo h($selected_page); ?>">
                    <div class="space-y-1.5">
                        <label class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Page Identifier</label>
                        <div class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-slate-100 dark:bg-slate-800/40 text-slate-500 dark:text-slate-400 font-semibold select-none">
                            <?php echo h($selected_page); ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Page Meta Title -->
                <div class="space-y-1.5">
                    <label for="seo-title" class="block font-bold text-slate-450 uppercase tracking-widest text-[9px]">Page Title Tag *</label>
                    <input type="text" id="seo-title" name="title" required value="<?php echo h($seo_data['title'] ?? ''); ?>" class="w-full px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none focus:border-indigo-500" placeholder="e.g. Services - Dameosai">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <!-- Page Keywords -->
                    <div class="space-y-1.5">
                        <label for="seo-keywords" class="block font-bold text-slate-450 uppercase tracking-widest text-[9px]">Keywords (Comma separated tags)</label>
                        <textarea id="seo-keywords" name="keywords" rows="3" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none rounded-xl focus:border-indigo-500" placeholder="e.g. web, laravel, source code"><?php echo h($seo_data['keywords'] ?? ''); ?></textarea>
                    </div>

                    <!-- Page Robots Directive -->
                    <div class="space-y-1.5">
                        <label for="seo-robots" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Robots Indexing Directive</label>
                        <select id="seo-robots" name="robots" class="w-full px-3 py-3 border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#2a2a2c] text-xs outline-none rounded-xl focus:border-indigo-500 text-slate-800 dark:text-white font-semibold">
                            <option value="index, follow" <?php echo ($seo_data['robots'] ?? 'index, follow') === 'index, follow' ? 'selected' : ''; ?>>Index & Follow (index, follow)</option>
                            <option value="noindex, follow" <?php echo ($seo_data['robots'] ?? '') === 'noindex, follow' ? 'selected' : ''; ?>>No Index & Follow (noindex, follow)</option>
                            <option value="noindex, nofollow" <?php echo ($seo_data['robots'] ?? '') === 'noindex, nofollow' ? 'selected' : ''; ?>>No Index & No Follow (noindex, nofollow)</option>
                        </select>
                        <p class="text-[10px] text-slate-400 mt-1 font-light">Set "noindex" to hide dynamic checkout, invoices, or tracking portals from public Google crawls.</p>
                    </div>
                </div>

                <!-- Page Description -->
                <div class="space-y-1.5">
                    <label for="seo-desc" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Meta Description (Recommended 150-160 chars)</label>
                    <textarea id="seo-desc" name="description" rows="3" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none rounded-xl focus:border-indigo-500" placeholder="Enter page search snippet description"><?php echo h($seo_data['description'] ?? ''); ?></textarea>
                </div>

                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-6 rounded-xl w-full shadow-md transition-all cursor-pointer">Update Page SEO Metadata</button>
            </form>
        </div>
    <?php endif; ?>

    <!-- TAB 3: CUSTOM NAVIGATION MENUS -->
    <?php if ($tab === 'menus'): ?>
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-2xl shadow-sm space-y-4">
            <div class="flex justify-between items-center pb-3 border-b border-slate-100 dark:border-slate-800">
                <div>
                    <h4 class="font-bold text-slate-900 dark:text-white uppercase tracking-wider text-[11px]">Header & Footer Menus Manager</h4>
                    <p class="text-[10px] text-slate-450 mt-0.5">Define dynamically loaded page menus and external redirection targets.</p>
                </div>
                <button type="button" onclick="openAddMenuModal()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-3 rounded-xl text-[10px] shadow-sm transition-all cursor-pointer inline-flex items-center gap-1">
                    <span class="iconify text-sm" data-icon="solar:plus-bold"></span> Add Menu Item
                </button>
            </div>

            <div class="border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden mt-3 bg-slate-50/50 dark:bg-slate-900/10">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-100 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700 font-bold uppercase tracking-wider text-slate-500">
                            <th class="p-3 text-[10px]">Label</th>
                            <th class="p-3 text-[10px]">Target URL / Path</th>
                            <th class="p-3 text-[10px]">Position Placement</th>
                            <th class="p-3 text-[10px] text-center">Sort Order</th>
                            <th class="p-3 text-right text-[10px]">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($menus_list) > 0): ?>
                            <?php foreach ($menus_list as $ml): ?>
                                <tr class="border-b border-slate-150/40 dark:border-slate-800/40 hover:bg-slate-50/50 dark:hover:bg-slate-900/10 text-slate-750 dark:text-slate-350">
                                    <td class="p-3 font-semibold"><?php echo h($ml['label']); ?></td>
                                    <td class="p-3 text-slate-450"><?php echo h($ml['url']); ?></td>
                                    <td class="p-3">
                                        <?php if ($ml['position'] === 'header'): ?>
                                            <span class="bg-blue-50 dark:bg-blue-950/20 text-blue-650 dark:text-blue-400 border border-blue-100 dark:border-blue-900/30 px-2 py-0.5 rounded-full text-[9px] font-bold uppercase">Header Navbar</span>
                                        <?php elseif ($ml['position'] === 'footer_services'): ?>
                                            <span class="bg-emerald-50 dark:bg-emerald-950/20 text-emerald-650 dark:text-emerald-400 border border-emerald-100 dark:border-emerald-900/30 px-2 py-0.5 rounded-full text-[9px] font-bold uppercase">Footer Services</span>
                                        <?php else: ?>
                                            <span class="bg-indigo-50 dark:bg-indigo-950/20 text-indigo-650 dark:text-indigo-400 border border-indigo-100 dark:border-indigo-900/30 px-2 py-0.5 rounded-full text-[9px] font-bold uppercase">Footer Company</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-3 text-center"><?php echo $ml['sort_order']; ?></td>
                                    <td class="p-3 text-right">
                                        <div class="flex items-center justify-end gap-2.5">
                                            <button type="button" onclick="openEditMenuModal(<?php echo h(json_encode($ml)); ?>)" class="text-indigo-650 hover:text-indigo-900 dark:text-violet-400 dark:hover:text-violet-300 p-0.5 cursor-pointer">
                                                <span class="iconify text-base" data-icon="solar:pen-bold"></span>
                                            </button>
                                            <button type="button" onclick="openDeleteMenuModal(<?php echo $ml['id']; ?>, '<?php echo h(addslashes($ml['label'])); ?>')" class="text-rose-600 hover:text-rose-900 p-0.5 cursor-pointer">
                                                <span class="iconify text-base" data-icon="solar:trash-bin-trash-bold"></span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center py-6 text-slate-400">No navigation menu links configured yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- TAB 4: FEATURE HIGHLIGHTS -->
    <?php if ($tab === 'features'): ?>
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-2xl shadow-sm space-y-4">
            <div class="flex justify-between items-center pb-3 border-b border-slate-100 dark:border-slate-800">
                <div>
                    <h4 class="font-bold text-slate-900 dark:text-white uppercase tracking-wider text-[11px]">Feature Highlights Manager</h4>
                    <p class="text-[10px] text-slate-450 mt-0.5">Customize highlight cards presented in the "Why Choose Us" section on the Home page.</p>
                </div>
                <button type="button" onclick="openAddFeatureModal()" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-1.5 px-3 rounded-xl text-[10px] shadow-sm transition-all cursor-pointer inline-flex items-center gap-1">
                    <span class="iconify text-sm" data-icon="solar:plus-bold"></span> Add Feature Highlight
                </button>
            </div>

            <div class="border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden mt-3 bg-slate-50/50 dark:bg-slate-900/10">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-100 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700 font-bold uppercase tracking-wider text-slate-500">
                            <th class="p-3 text-[10px]">Icon</th>
                            <th class="p-3 text-[10px]">Highlight Title</th>
                            <th class="p-3 text-[10px]">Card Description</th>
                            <th class="p-3 text-center text-[10px]">Sort Order</th>
                            <th class="p-3 text-right text-[10px]">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($features_list) > 0): ?>
                            <?php foreach ($features_list as $fl): ?>
                                <tr class="border-b border-slate-150/40 dark:border-slate-800/40 hover:bg-slate-50/50 dark:hover:bg-slate-900/10 text-slate-750 dark:text-slate-350">
                                    <td class="p-3">
                                        <span class="inline-flex w-7 h-7 bg-indigo-50 dark:bg-indigo-950/20 text-indigo-600 dark:text-indigo-400 rounded-full items-center justify-center border border-indigo-100/45 dark:border-indigo-900/30">
                                            <span class="iconify text-sm animate-pulse" data-icon="<?php echo h($fl['icon']); ?>"></span>
                                        </span>
                                    </td>
                                    <td class="p-3 font-semibold"><?php echo h($fl['title']); ?></td>
                                    <td class="p-3 text-slate-450 leading-relaxed max-w-xs truncate"><?php echo h($fl['description']); ?></td>
                                    <td class="p-3 text-center"><?php echo $fl['sort_order']; ?></td>
                                    <td class="p-3 text-right">
                                        <div class="flex items-center justify-end gap-2.5">
                                            <button type="button" onclick="openEditFeatureModal(<?php echo h(json_encode($fl)); ?>)" class="text-indigo-650 hover:text-indigo-900 dark:text-violet-400 dark:hover:text-violet-300 p-0.5 cursor-pointer">
                                                <span class="iconify text-base" data-icon="solar:pen-bold"></span>
                                            </button>
                                            <button type="button" onclick="openDeleteFeatureModal(<?php echo $fl['id']; ?>, '<?php echo h(addslashes($fl['title'])); ?>')" class="text-rose-600 hover:text-rose-900 p-0.5 cursor-pointer">
                                                <span class="iconify text-base" data-icon="solar:trash-bin-trash-bold"></span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center py-6 text-slate-400">No feature highlights configured yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- TAB 5: ROBOTS.TXT CONFIGURATION -->
    <?php if ($tab === 'robots'): ?>
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-2xl shadow-sm space-y-6">
            <div class="flex flex-wrap justify-between items-center gap-4 pb-4 border-b border-slate-100 dark:border-slate-800/50">
                <div>
                    <h4 class="font-bold text-slate-900 dark:text-white uppercase tracking-wider text-[11px]">Robots.txt Editor</h4>
                    <p class="text-[10px] text-slate-450 mt-0.5">Control how search engines crawl and index your website. Ensure sensitive pathways are kept hidden.</p>
                </div>
                
                <form method="POST" action="" class="shrink-0 pt-3 sm:pt-0">
                    <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                    <button type="submit" name="generate_robots" class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2.5 px-5 rounded-xl text-xs shadow-md transition-all cursor-pointer flex items-center gap-1.5">
                        <span class="iconify text-base" data-icon="solar:globus-bold"></span> Generate Default robots.txt
                    </button>
                </form>
            </div>

            <form method="POST" action="" class="space-y-5 text-xs">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="save_robots_config" value="1">
                
                <div class="space-y-1.5">
                    <label for="robots_txt" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">robots.txt File Content *</label>
                    <textarea id="robots_txt" name="robots_txt" rows="12" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none rounded-xl focus:border-indigo-500 font-mono text-xs leading-relaxed" placeholder="User-agent: *..."><?php echo h($robots_txt_val); ?></textarea>
                    <p class="text-[10px] text-slate-400 mt-1 font-light">Directly edit the robots exclusion directives. Note: Sitemap directive is dynamically matched to your site domain.</p>
                </div>

                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-6 rounded-xl w-full shadow-md transition-all cursor-pointer">Save robots.txt Configuration</button>
            </form>
        </div>

        <!-- Cookie Consent Configuration Card -->
        <div class="bg-white dark:bg-[#151D30] border border-slate-200/50 dark:border-slate-800/50 p-6 sm:p-8 rounded-2xl shadow-sm space-y-6 mt-6">
            <div class="pb-4 border-b border-slate-100 dark:border-slate-800/50">
                <h4 class="font-bold text-slate-900 dark:text-white uppercase tracking-wider text-[11px]">GDPR Cookie Consent Settings</h4>
                <p class="text-[10px] text-slate-450 mt-0.5">Select and configure the ISO country codes where the cookie consent banner must be displayed to users.</p>
            </div>

            <form method="POST" action="" class="space-y-5 text-xs">
                <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
                <input type="hidden" name="save_consent_config" value="1">
                
                <div class="space-y-1.5">
                    <label for="consent_countries" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Target Country Codes (Comma Separated ISO alpha-2) *</label>
                    <textarea id="consent_countries" name="consent_countries" rows="3" class="w-full px-4 py-3 border border-slate-200 dark:border-slate-800 bg-[#fafafc] dark:bg-[#202022]/40 text-slate-800 dark:text-white outline-none rounded-xl focus:border-indigo-500 font-mono text-xs leading-relaxed" placeholder="e.g. FR, DE, GB"><?php echo h($consent_countries_val); ?></textarea>
                    <p class="text-[10px] text-slate-450 mt-1 font-light">Enter the ISO 3166-1 country codes where you want the bottom cookie consent banner to load. Default includes all EEA countries, United Kingdom, and Switzerland.</p>
                </div>

                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-6 rounded-xl w-full shadow-md transition-all cursor-pointer">Save Consent Countries</button>
            </form>
        </div>
    <?php endif; ?>
</div>

<!-- Add Social Modal -->
<div id="add-social-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="font-bold text-slate-900 dark:text-white text-sm">Add Social Icon Link</h3>
            <button onclick="closeAddSocialModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-lg" data-icon="material-symbols:close"></span>
            </button>
        </div>
        <form action="" method="POST" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="add_social_link" value="1">
            
            <div class="space-y-1.5">
                <label for="add-social-name" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Platform Name *</label>
                <input type="text" name="social_name" id="add-social-name" required placeholder="e.g. Github" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="add-social-icon" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Iconify Icon Name *</label>
                <input type="text" name="social_icon" id="add-social-icon" required placeholder="e.g. akar-icons:github-fill" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
                <p class="text-[9px] text-slate-400 mt-0.5">Explore icons on <a href="https://icon-sets.iconify.design/" target="_blank" class="text-indigo-650 dark:text-violet-400 underline">iconify.design</a></p>
            </div>
            
            <div class="space-y-1.5">
                <label for="add-social-url" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">URL Redirect Link *</label>
                <input type="url" name="social_url" id="add-social-url" required placeholder="https://github.com/..." class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="add-social-sort" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Sort Order</label>
                <input type="number" name="social_sort_order" id="add-social-sort" value="0" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeAddSocialModal()" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 rounded-xl flex-1 shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors">Add Link</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Social Modal -->
<div id="edit-social-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="font-bold text-slate-900 dark:text-white text-sm">Edit Social Icon Link</h3>
            <button onclick="closeEditSocialModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-lg" data-icon="material-symbols:close"></span>
            </button>
        </div>
        <form action="" method="POST" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="edit_social_link" value="1">
            <input type="hidden" name="social_id" id="edit-social-id">
            
            <div class="space-y-1.5">
                <label for="edit-social-name" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Platform Name *</label>
                <input type="text" name="social_name" id="edit-social-name" required class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="edit-social-icon" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Iconify Icon Name *</label>
                <input type="text" name="social_icon" id="edit-social-icon" required class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="edit-social-url" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">URL Redirect Link *</label>
                <input type="url" name="social_url" id="edit-social-url" required class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="edit-social-sort" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Sort Order</label>
                <input type="number" name="social_sort_order" id="edit-social-sort" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeEditSocialModal()" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 rounded-xl flex-1 shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Social Modal -->
<div id="delete-social-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center">
        <button type="button" onclick="closeDeleteSocialModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Social Link?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete the social media link for <strong id="delete-social-name" class="font-semibold text-slate-900 dark:text-white"></strong>? It will instantly disappear from the footer.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" class="flex gap-3 pt-2">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="delete_social_link" value="1">
            <input type="hidden" name="delete_social_id" id="delete-social-id-input">
            
            <button type="button" onclick="closeDeleteSocialModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-2.5 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors">Yes, Delete</button>
        </form>
    </div>
</div>

<script>
function redirectPageSeo(val) {
    if (val) {
        window.location.href = "setting?tab=seo&page=" + encodeURIComponent(val);
    }
}

// Add/Edit/Delete Social Link Modal Triggers
let addSocialModal, editSocialModal, deleteSocialModal;

function openAddSocialModal() {
    if (addSocialModal) {
        addSocialModal.classList.remove('hidden');
        addSocialModal.classList.add('flex');
    }
}
function closeAddSocialModal() {
    if (addSocialModal) {
        addSocialModal.classList.remove('flex');
        addSocialModal.classList.add('hidden');
    }
}

function openEditSocialModal(item) {
    if (editSocialModal) {
        document.getElementById('edit-social-id').value = item.id;
        document.getElementById('edit-social-name').value = item.name;
        document.getElementById('edit-social-icon').value = item.icon;
        document.getElementById('edit-social-url').value = item.url;
        document.getElementById('edit-social-sort').value = item.sort_order;
        editSocialModal.classList.remove('hidden');
        editSocialModal.classList.add('flex');
    }
}
function closeEditSocialModal() {
    if (editSocialModal) {
        editSocialModal.classList.remove('flex');
        editSocialModal.classList.add('hidden');
    }
}

function openDeleteSocialModal(id, name) {
    if (deleteSocialModal) {
        document.getElementById('delete-social-id-input').value = id;
        document.getElementById('delete-social-name').textContent = name;
        deleteSocialModal.classList.remove('hidden');
        deleteSocialModal.classList.add('flex');
    }
}
function closeDeleteSocialModal() {
    if (deleteSocialModal) {
        deleteSocialModal.classList.remove('flex');
        deleteSocialModal.classList.add('hidden');
    }
}

// Add/Edit/Delete Menu Modal Triggers
let addMenuModal, editMenuModal, deleteMenuModal;

function openAddMenuModal() {
    if (addMenuModal) {
        addMenuModal.classList.remove('hidden');
        addMenuModal.classList.add('flex');
    }
}
function closeAddMenuModal() {
    if (addMenuModal) {
        addMenuModal.classList.remove('flex');
        addMenuModal.classList.add('hidden');
    }
}
function openEditMenuModal(item) {
    if (editMenuModal) {
        document.getElementById('edit-menu-id').value = item.id;
        document.getElementById('edit-menu-label').value = item.label;
        document.getElementById('edit-menu-url').value = item.url;
        document.getElementById('edit-menu-position').value = item.position;
        document.getElementById('edit-menu-sort').value = item.sort_order;
        editMenuModal.classList.remove('hidden');
        editMenuModal.classList.add('flex');
    }
}
function closeEditMenuModal() {
    if (editMenuModal) {
        editMenuModal.classList.remove('flex');
        editMenuModal.classList.add('hidden');
    }
}
function openDeleteMenuModal(id, label) {
    if (deleteMenuModal) {
        document.getElementById('delete-menu-id-input').value = id;
        document.getElementById('delete-menu-label').textContent = label;
        deleteMenuModal.classList.remove('hidden');
        deleteMenuModal.classList.add('flex');
    }
}
function closeDeleteMenuModal() {
    if (deleteMenuModal) {
        deleteMenuModal.classList.remove('flex');
        deleteMenuModal.classList.add('hidden');
    }
}

// Add/Edit/Delete Feature Modal Triggers
let addFeatureModal, editFeatureModal, deleteFeatureModal;

document.addEventListener('DOMContentLoaded', function() {
    addSocialModal = document.getElementById('add-social-modal');
    editSocialModal = document.getElementById('edit-social-modal');
    deleteSocialModal = document.getElementById('delete-social-modal');
    addMenuModal = document.getElementById('add-menu-modal');
    editMenuModal = document.getElementById('edit-menu-modal');
    deleteMenuModal = document.getElementById('delete-menu-modal');
    addFeatureModal = document.getElementById('add-feature-modal');
    editFeatureModal = document.getElementById('edit-feature-modal');
    deleteFeatureModal = document.getElementById('delete-feature-modal');
});

function openAddFeatureModal() {
    if (addFeatureModal) {
        addFeatureModal.classList.remove('hidden');
        addFeatureModal.classList.add('flex');
    }
}
function closeAddFeatureModal() {
    if (addFeatureModal) {
        addFeatureModal.classList.remove('flex');
        addFeatureModal.classList.add('hidden');
    }
}
function openEditFeatureModal(item) {
    if (editFeatureModal) {
        document.getElementById('edit-feature-id').value = item.id;
        document.getElementById('edit-feature-title').value = item.title;
        document.getElementById('edit-feature-desc').value = item.description;
        document.getElementById('edit-feature-icon').value = item.icon;
        document.getElementById('edit-feature-sort').value = item.sort_order;
        editFeatureModal.classList.remove('hidden');
        editFeatureModal.classList.add('flex');
    }
}
function closeEditFeatureModal() {
    if (editFeatureModal) {
        editFeatureModal.classList.remove('flex');
        editFeatureModal.classList.add('hidden');
    }
}
function openDeleteFeatureModal(id, title) {
    if (deleteFeatureModal) {
        document.getElementById('delete-feature-id-input').value = id;
        document.getElementById('delete-feature-title').textContent = title;
        deleteFeatureModal.classList.remove('hidden');
        deleteFeatureModal.classList.add('flex');
    }
}
function closeDeleteFeatureModal() {
    if (deleteFeatureModal) {
        deleteFeatureModal.classList.remove('flex');
        deleteFeatureModal.classList.add('hidden');
    }
}

// Close modals when clicking overlay backdrop
document.addEventListener('click', function(e) {
    if (e.target === addSocialModal) closeAddSocialModal();
    if (e.target === editSocialModal) closeEditSocialModal();
    if (e.target === deleteSocialModal) closeDeleteSocialModal();
    if (e.target === addMenuModal) closeAddMenuModal();
    if (e.target === editMenuModal) closeEditMenuModal();
    if (e.target === deleteMenuModal) closeDeleteMenuModal();
    if (e.target === addFeatureModal) closeAddFeatureModal();
    if (e.target === editFeatureModal) closeEditFeatureModal();
    if (e.target === deleteFeatureModal) closeDeleteFeatureModal();
});
</script>

<!-- Add Menu Modal -->
<div id="add-menu-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="font-bold text-slate-900 dark:text-white text-sm">Add Navigation Menu Item</h3>
            <button onclick="closeAddMenuModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-lg" data-icon="material-symbols:close"></span>
            </button>
        </div>
        <form action="" method="POST" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="add_menu_link" value="1">
            
            <div class="space-y-1.5">
                <label for="add-menu-label" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Label Text *</label>
                <input type="text" name="menu_label" id="add-menu-label" required placeholder="e.g. Services" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="add-menu-url" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Target URL / Path *</label>
                <input type="text" name="menu_url" id="add-menu-url" required placeholder="e.g. services, or external https://..." class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>

            <div class="space-y-1.5">
                <label for="add-menu-position" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Position Placement *</label>
                <select name="menu_position" id="add-menu-position" required class="w-full px-3 py-2 bg-[#fafafc] dark:bg-[#2a2a2c] border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white font-semibold">
                    <option value="header">Header Navbar</option>
                    <option value="footer_services">Footer Services List</option>
                    <option value="footer_company">Footer Company List</option>
                </select>
            </div>
            
            <div class="space-y-1.5">
                <label for="add-menu-sort" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Sort Order</label>
                <input type="number" name="menu_sort_order" id="add-menu-sort" value="0" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeAddMenuModal()" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 rounded-xl flex-1 shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors">Add Item</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Menu Modal -->
<div id="edit-menu-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="font-bold text-slate-900 dark:text-white text-sm">Edit Navigation Menu Item</h3>
            <button onclick="closeEditMenuModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-lg" data-icon="material-symbols:close"></span>
            </button>
        </div>
        <form action="" method="POST" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="edit_menu_link" value="1">
            <input type="hidden" name="menu_id" id="edit-menu-id">
            
            <div class="space-y-1.5">
                <label for="edit-menu-label" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Label Text *</label>
                <input type="text" name="menu_label" id="edit-menu-label" required class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="edit-menu-url" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Target URL / Path *</label>
                <input type="text" name="menu_url" id="edit-menu-url" required class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>

            <div class="space-y-1.5">
                <label for="edit-menu-position" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Position Placement *</label>
                <select name="menu_position" id="edit-menu-position" required class="w-full px-3 py-2 bg-[#fafafc] dark:bg-[#2a2a2c] border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white font-semibold">
                    <option value="header">Header Navbar</option>
                    <option value="footer_services">Footer Services List</option>
                    <option value="footer_company">Footer Company List</option>
                </select>
            </div>
            
            <div class="space-y-1.5">
                <label for="edit-menu-sort" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Sort Order</label>
                <input type="number" name="menu_sort_order" id="edit-menu-sort" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeEditMenuModal()" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 rounded-xl flex-1 shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Menu Modal -->
<div id="delete-menu-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center">
        <button type="button" onclick="closeDeleteMenuModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Menu Item?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete the navigation item <strong id="delete-menu-label" class="font-semibold text-slate-900 dark:text-white"></strong>? This will instantly sync with public header/footer menus.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" class="flex gap-3 pt-2">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="delete_menu_link" value="1">
            <input type="hidden" name="delete_menu_id" id="delete-menu-id-input">
            
            <button type="button" onclick="closeDeleteMenuModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-755 text-white font-bold py-2.5 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors">Yes, Delete</button>
        </form>
    </div>
</div>

<!-- Add Feature Modal -->
<div id="add-feature-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="font-bold text-slate-900 dark:text-white text-sm">Add Feature Highlight</h3>
            <button onclick="closeAddFeatureModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-lg" data-icon="material-symbols:close"></span>
            </button>
        </div>
        <form action="" method="POST" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="add_feature" value="1">
            
            <div class="space-y-1.5">
                <label for="add-feature-title" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Highlight Title *</label>
                <input type="text" name="feature_title" id="add-feature-title" required placeholder="e.g. Cybersecurity First" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="add-feature-desc" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Card Description *</label>
                <textarea name="feature_description" id="add-feature-desc" required rows="3" placeholder="e.g. Protected inputs, parameterized queries, JWT..." class="w-full px-4 py-3 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white"></textarea>
            </div>

            <div class="space-y-1.5">
                <label for="add-feature-icon" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Iconify Icon Name *</label>
                <input type="text" name="feature_icon" id="add-feature-icon" required placeholder="e.g. solar:bolt-bold" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="add-feature-sort" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Sort Order</label>
                <input type="number" name="feature_sort_order" id="add-feature-sort" value="0" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeAddFeatureModal()" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 rounded-xl flex-1 shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors">Add Highlight</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Feature Modal -->
<div id="edit-feature-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 dark:border-slate-800 rounded-2xl w-full max-w-md shadow-2xl relative overflow-hidden flex flex-col">
        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
            <h3 class="font-bold text-slate-900 dark:text-white text-sm">Edit Feature Highlight</h3>
            <button onclick="closeEditFeatureModal()" type="button" class="text-slate-400 hover:text-slate-655 cursor-pointer">
                <span class="iconify text-lg" data-icon="material-symbols:close"></span>
            </button>
        </div>
        <form action="" method="POST" class="p-6 space-y-4 text-xs">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="edit_feature" value="1">
            <input type="hidden" name="feature_id" id="edit-feature-id">
            
            <div class="space-y-1.5">
                <label for="edit-feature-title" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Highlight Title *</label>
                <input type="text" name="feature_title" id="edit-feature-title" required class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="edit-feature-desc" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Card Description *</label>
                <textarea name="feature_description" id="edit-feature-desc" required rows="3" class="w-full px-4 py-3 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white"></textarea>
            </div>

            <div class="space-y-1.5">
                <label for="edit-feature-icon" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Iconify Icon Name *</label>
                <input type="text" name="feature_icon" id="edit-feature-icon" required class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="space-y-1.5">
                <label for="edit-feature-sort" class="block font-bold text-slate-455 uppercase tracking-widest text-[9px]">Sort Order</label>
                <input type="number" name="feature_sort_order" id="edit-feature-sort" class="w-full px-4 py-2 bg-[#fafafc] dark:bg-[#202022]/40 border border-slate-200 dark:border-slate-800 rounded-xl outline-none focus:border-indigo-500 text-slate-800 dark:text-white">
            </div>
            
            <div class="flex gap-3 pt-2">
                <button type="button" onclick="closeEditFeatureModal()" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 rounded-xl flex-1 shadow-lg shadow-indigo-600/10 cursor-pointer transition-colors">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Feature Modal -->
<div id="delete-feature-modal" class="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center hidden p-4 animate-fade-in">
    <div class="bg-white dark:bg-[#151D30] border border-slate-200 p-6 sm:p-8 rounded-3xl max-w-md w-full relative shadow-2xl space-y-6 text-center">
        <button type="button" onclick="closeDeleteFeatureModal()" class="absolute top-4 right-4 w-8 h-8 rounded-lg hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-center text-slate-500 dark:text-slate-400 cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        
        <div class="space-y-4">
            <div class="w-16 h-16 bg-red-50 dark:bg-red-950/20 text-red-500 rounded-full flex items-center justify-center text-3xl mx-auto border border-red-100 dark:border-red-900/50">
                <span class="iconify" data-icon="solar:danger-bold"></span>
            </div>
            <div class="space-y-2">
                <h3 class="font-heading font-extrabold text-xl text-slate-900 dark:text-white">Delete Feature Highlight?</h3>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-light leading-relaxed">
                    Are you sure you want to permanently delete the highlight <strong id="delete-feature-title" class="font-semibold text-slate-900 dark:text-white"></strong>? This will instantly disappear from the public index page.
                </p>
            </div>
        </div>
        
        <form method="POST" action="" class="flex gap-3 pt-2">
            <input type="hidden" name="csrf_token" value="<?php echo generate_csrf_token(); ?>">
            <input type="hidden" name="delete_feature" value="1">
            <input type="hidden" name="delete_feature_id" id="delete-feature-id-input">
            
            <button type="button" onclick="closeDeleteFeatureModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-655 dark:text-slate-400 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-900/40 flex-1 transition-all">Cancel</button>
            <button type="submit" class="bg-red-600 hover:bg-red-750 text-white font-bold py-2.5 rounded-xl flex-1 text-xs shadow-lg shadow-red-600/10 cursor-pointer transition-colors">Yes, Delete</button>
        </form>
    </div>
</div>

<?php
include '../assets/php/admin_footer.php';
?>