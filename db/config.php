<?php
/**
 * Dameosai - Database Configuration & Security Helpers
 */

// Security: Hide X-Powered-By and Server headers
@header_remove('X-Powered-By');
@header_remove('Server');

// 1. Load Environment Variables from .env
$env_path = dirname(__DIR__) . '/.env';
if (file_exists($env_path)) {
    $lines = file($env_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $name = trim($parts[0]);
            $value = trim($parts[1]);
            // Remove quotes if present
            if (preg_match('/^"(.*)"$/', $value, $matches) || preg_match("/^'(.*)'$/", $value, $matches)) {
                $value = $matches[1];
            }
            $_ENV[$name] = $value;
            putenv("{$name}={$value}");
        }
    }
}

// Set default values if not defined in .env
$db_host = $_ENV['DB_HOST'] ?? 'localhost';
$db_port = $_ENV['DB_PORT'] ?? '3306';
$db_name = $_ENV['DB_NAME'] ?? 'dameosai_db';
$db_user = $_ENV['DB_USER'] ?? 'root';
$db_pass = $_ENV['DB_PASS'] ?? '';
$jwt_secret = $_ENV['JWT_SECRET'] ?? 'dameosai_fallback_secret_key';
$jwt_exp = (int)($_ENV['JWT_EXPIRATION'] ?? 86400);

// 2. Establish PDO Connection
try {
    $dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false, // Critical for SQL injection defense
    ];
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);

    // Auto-migrate schema testimonials.review_token
    try {
        $token_col_check = $pdo->query("SHOW COLUMNS FROM `testimonials` LIKE 'review_token'")->fetch();
        if (!$token_col_check) {
            $pdo->exec("ALTER TABLE `testimonials` ADD `review_token` VARCHAR(255) DEFAULT NULL UNIQUE");
        }
    } catch (PDOException $e) {
        // Testimonials table might not exist yet or other DB error
    }

    // Auto-migrate schema (wrapped to only execute once to prevent slow page load)
    try {
        $run_migration = true;
        try {
            $mig_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'schema_migrated' LIMIT 1");
            $mig_stmt->execute();
            if ($mig_stmt->fetchColumn() === '1') {
                $run_migration = false;
            }
        } catch (PDOException $ex) {
            // Settings table might not exist yet, run migration
            $run_migration = true;
        }

        if ($run_migration) {
            // Auto-migrate schema: Add status and activation_token columns to users
            $users_table_check = $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
            if ($users_table_check) {
                $status_check = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'status'")->fetch();
                if (!$status_check) {
                    $pdo->exec("ALTER TABLE `users` ADD `status` VARCHAR(50) DEFAULT 'active' AFTER `role`");
                }
                $token_check = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'activation_token'")->fetch();
                if (!$token_check) {
                    $pdo->exec("ALTER TABLE `users` ADD `activation_token` VARCHAR(100) DEFAULT NULL AFTER `status`");
                }
                
                // Check if users.id column type is INT
                $id_column_info = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'id'")->fetch();
                if ($id_column_info && strpos(strtolower($id_column_info['Type']), 'int') !== false) {
                    // Disable foreign key checks
                    $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
                    
                    // Query constraint names dynamically to drop them first
                    $constraints_stmt = $pdo->query("
                        SELECT CONSTRAINT_NAME, TABLE_NAME 
                        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
                        WHERE REFERENCED_TABLE_NAME = 'users' 
                          AND REFERENCED_COLUMN_NAME = 'id' 
                          AND TABLE_SCHEMA = DATABASE()
                    ");
                    $constraints = $constraints_stmt->fetchAll();
                    foreach ($constraints as $c) {
                        $c_name = $c['CONSTRAINT_NAME'];
                        $t_name = $c['TABLE_NAME'];
                        try {
                            $pdo->exec("ALTER TABLE `$t_name` DROP FOREIGN KEY `$c_name`");
                        } catch (PDOException $ex) {
                            // Fallback silently if constraint cannot be dropped
                        }
                    }
                    
                    // Modify user id column to VARCHAR(20) and update existing references
                    $pdo->exec("ALTER TABLE `users` MODIFY COLUMN `id` VARCHAR(20) NOT NULL");
                    
                    // Update columns referencing user_id
                    $pdo->exec("ALTER TABLE `cart` MODIFY COLUMN `user_id` VARCHAR(20) NOT NULL");
                    $pdo->exec("ALTER TABLE `favorites` MODIFY COLUMN `user_id` VARCHAR(20) NOT NULL");
                    $pdo->exec("ALTER TABLE `activity_logs` MODIFY COLUMN `user_id` VARCHAR(20) DEFAULT NULL");
                    $pdo->exec("ALTER TABLE `addresses` MODIFY COLUMN `user_id` VARCHAR(20) NOT NULL");
                    $pdo->exec("ALTER TABLE `orders` MODIFY COLUMN `user_id` VARCHAR(20) NOT NULL");
                    
                    // Update admin and default customer IDs from 1 and 2 to dai0001 and dai0002
                    $pdo->exec("UPDATE `users` SET `id` = 'dai0001' WHERE `id` = '1'");
                    $pdo->exec("UPDATE `users` SET `id` = 'dai0002' WHERE `id` = '2'");
                    
                    $pdo->exec("UPDATE `cart` SET `user_id` = 'dai0001' WHERE `user_id` = '1'");
                    $pdo->exec("UPDATE `cart` SET `user_id` = 'dai0002' WHERE `user_id` = '2'");
                    
                    $pdo->exec("UPDATE `favorites` SET `user_id` = 'dai0001' WHERE `user_id` = '1'");
                    $pdo->exec("UPDATE `favorites` SET `user_id` = 'dai0002' WHERE `user_id` = '2'");
                    
                    $pdo->exec("UPDATE `activity_logs` SET `user_id` = 'dai0001' WHERE `user_id` = '1'");
                    $pdo->exec("UPDATE `activity_logs` SET `user_id` = 'dai0002' WHERE `user_id` = '2'");
                    
                    $pdo->exec("UPDATE `addresses` SET `user_id` = 'dai0001' WHERE `user_id` = '1'");
                    $pdo->exec("UPDATE `addresses` SET `user_id` = 'dai0002' WHERE `user_id` = '2'");
                    
                    $pdo->exec("UPDATE `orders` SET `user_id` = 'dai0001' WHERE `user_id` = '1'");
                    $pdo->exec("UPDATE `orders` SET `user_id` = 'dai0002' WHERE `user_id` = '2'");
                    
                    // Re-create the foreign key constraints with matching VARCHAR(20) types
                    try { $pdo->exec("ALTER TABLE `cart` ADD CONSTRAINT `fk_cart_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE"); } catch (PDOException $ex) {}
                    try { $pdo->exec("ALTER TABLE `favorites` ADD CONSTRAINT `fk_favorites_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE"); } catch (PDOException $ex) {}
                    try { $pdo->exec("ALTER TABLE `activity_logs` ADD CONSTRAINT `fk_activity_logs_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL"); } catch (PDOException $ex) {}
                    try { $pdo->exec("ALTER TABLE `addresses` ADD CONSTRAINT `fk_addresses_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE"); } catch (PDOException $ex) {}
                    try { $pdo->exec("ALTER TABLE `orders` ADD CONSTRAINT `fk_orders_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE"); } catch (PDOException $ex) {}
                    
                    // Re-enable foreign key checks
                    $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
                }
            }

            // Auto-migrate learning_programs table: Add price column and dynamic attributes
            $lp_table_check = $pdo->query("SHOW TABLES LIKE 'learning_programs'")->fetch();
            if ($lp_table_check) {
                $price_check = $pdo->query("SHOW COLUMNS FROM `learning_programs` LIKE 'price'")->fetch();
                if (!$price_check) {
                    $pdo->exec("ALTER TABLE `learning_programs` ADD `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `duration`");
                    // Update default seeded programs with some prices
                    $pdo->exec("UPDATE `learning_programs` SET price = 15000.00 WHERE id = 1");
                    $pdo->exec("UPDATE `learning_programs` SET price = 12000.00 WHERE id = 2");
                    $pdo->exec("UPDATE `learning_programs` SET price = 18000.00 WHERE id = 3");
                    $pdo->exec("UPDATE `learning_programs` SET price = 8000.00 WHERE id = 4");
                }
                
                // Add original_price column if missing
                $orig_price_check = $pdo->query("SHOW COLUMNS FROM `learning_programs` LIKE 'original_price'")->fetch();
                if (!$orig_price_check) {
                    $pdo->exec("ALTER TABLE `learning_programs` ADD `original_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `price`");
                    $pdo->exec("UPDATE `learning_programs` SET original_price = price");
                }

                // Add discounted_price column if missing
                $disc_price_check = $pdo->query("SHOW COLUMNS FROM `learning_programs` LIKE 'discounted_price'")->fetch();
                if (!$disc_price_check) {
                    $pdo->exec("ALTER TABLE `learning_programs` ADD `discounted_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `original_price`");
                    $pdo->exec("UPDATE `learning_programs` SET discounted_price = price");
                }

                // Add discount_end_time column if missing
                $timer_check = $pdo->query("SHOW COLUMNS FROM `learning_programs` LIKE 'discount_end_time'")->fetch();
                if (!$timer_check) {
                    $pdo->exec("ALTER TABLE `learning_programs` ADD `discount_end_time` DATETIME DEFAULT NULL AFTER `discounted_price`");
                    $future_date = date('Y-m-d H:i:s', strtotime('+5 days'));
                    $pdo->exec("UPDATE `learning_programs` SET discount_end_time = '{$future_date}'");
                }

                // Add total_seats column if missing
                $seats_check = $pdo->query("SHOW COLUMNS FROM `learning_programs` LIKE 'total_seats'")->fetch();
                if (!$seats_check) {
                    $pdo->exec("ALTER TABLE `learning_programs` ADD `total_seats` INT NOT NULL DEFAULT 50 AFTER `discount_end_time`");
                }

                // Add last_date column if missing
                $last_date_check = $pdo->query("SHOW COLUMNS FROM `learning_programs` LIKE 'last_date'")->fetch();
                if (!$last_date_check) {
                    $pdo->exec("ALTER TABLE `learning_programs` ADD `last_date` DATE DEFAULT NULL AFTER `total_seats`");
                    $future_date_only = date('Y-m-d', strtotime('+10 days'));
                    $pdo->exec("UPDATE `learning_programs` SET last_date = '{$future_date_only}'");
                }
            }
            
            // Auto-migrate learning_applications table: Add payment_screenshot, verification_code, is_verified
            $la_table_check = $pdo->query("SHOW TABLES LIKE 'learning_applications'")->fetch();
            if ($la_table_check) {
                $ss_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'payment_screenshot'")->fetch();
                if (!$ss_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `payment_screenshot` VARCHAR(255) DEFAULT NULL AFTER `cover_letter`");
                }
                $vc_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'verification_code'")->fetch();
                if (!$vc_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `verification_code` VARCHAR(10) DEFAULT NULL AFTER `payment_screenshot`");
                }
                $v_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'is_verified'")->fetch();
                if (!$v_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `is_verified` TINYINT(1) DEFAULT 0 AFTER `verification_code`");
                }
                
                // Add personal details columns for Learning reviewed application status
                $fn_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'first_name'")->fetch();
                if (!$fn_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `first_name` VARCHAR(100) DEFAULT NULL AFTER `is_verified`");
                }
                $ln_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'last_name'")->fetch();
                if (!$ln_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `last_name` VARCHAR(100) DEFAULT NULL AFTER `first_name`");
                }
                $dob_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'dob'")->fetch();
                if (!$dob_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `dob` DATE DEFAULT NULL AFTER `last_name`");
                }
                $res_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'residential_address'")->fetch();
                if (!$res_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `residential_address` TEXT DEFAULT NULL AFTER `dob`");
                }
                $perm_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'permanent_address'")->fetch();
                if (!$perm_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `permanent_address` TEXT DEFAULT NULL AFTER `residential_address`");
                }
                $cnic_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'cnic'")->fetch();
                if (!$cnic_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `cnic` VARCHAR(25) DEFAULT NULL AFTER `permanent_address`");
                }
                $gard_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'guardian_name'")->fetch();
                if (!$gard_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `guardian_name` VARCHAR(150) DEFAULT NULL AFTER `cnic`");
                }
                $gender_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'gender'")->fetch();
                if (!$gender_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `gender` VARCHAR(20) DEFAULT NULL AFTER `guardian_name`");
                }
                $bg_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'blood_group'")->fetch();
                if (!$bg_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `blood_group` VARCHAR(10) DEFAULT NULL AFTER `gender`");
                }
                $pi_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'profile_image'")->fetch();
                if (!$pi_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `profile_image` VARCHAR(255) DEFAULT NULL AFTER `blood_group`");
                }
                $subm_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'details_submitted'")->fetch();
                if (!$subm_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `details_submitted` TINYINT(1) DEFAULT 0 AFTER `guardian_name`");
                }
                $lms_e_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'lms_email'")->fetch();
                if (!$lms_e_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `lms_email` VARCHAR(150) DEFAULT NULL AFTER `details_submitted`");
                }
                $lms_p_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'lms_password'")->fetch();
                if (!$lms_p_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `lms_password` VARCHAR(50) DEFAULT NULL AFTER `lms_email`");
                }
            }

            // Auto-migrate navigation_menus table
            $pdo->exec("CREATE TABLE IF NOT EXISTS `navigation_menus` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `label` VARCHAR(100) NOT NULL,
                `url` VARCHAR(255) NOT NULL,
                `position` ENUM('header', 'footer_services', 'footer_company') NOT NULL DEFAULT 'header',
                `sort_order` INT NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB");

            // Seed default navigation_menus if empty
            $menu_count = $pdo->query("SELECT COUNT(*) FROM `navigation_menus`")->fetchColumn();
            if ($menu_count == 0) {
                $insert_menu = $pdo->prepare("INSERT INTO `navigation_menus` (label, url, position, sort_order) VALUES (?, ?, ?, ?)");
                // Header links
                $insert_menu->execute(['Home', 'index', 'header', 1]);
                $insert_menu->execute(['Projects Stack', 'projects', 'header', 2]);
                $insert_menu->execute(['Academy Course', 'learning', 'header', 3]);
                $insert_menu->execute(['Company Blog', 'blog', 'header', 4]);
                $insert_menu->execute(['Help Center', 'support', 'header', 5]);
                $insert_menu->execute(['Contact Us', 'contact', 'header', 6]);

                // Footer Services Links
                $insert_menu->execute(['Full-Stack Web Apps', 'projects?cat=fullstack', 'footer_services', 1]);
                $insert_menu->execute(['Mobile Flutter Apps', 'projects?cat=mobile', 'footer_services', 2]);
                $insert_menu->execute(['Backend APIs & Bots', 'projects?cat=scripts', 'footer_services', 3]);
                $insert_menu->execute(['Web Templates & Landing Pages', 'projects?cat=web-templates', 'footer_services', 4]);

                // Footer Company Links
                $insert_menu->execute(['About Us', 'about', 'footer_company', 1]);
                $insert_menu->execute(['Companies', 'companies', 'footer_company', 2]);
                $insert_menu->execute(['Dameos Support', 'support', 'footer_company', 3]);
                $insert_menu->execute(['Sitemap XML', 'sitemap.xml', 'footer_company', 4]);
            }

            // Auto-migrate features table
            $pdo->exec("CREATE TABLE IF NOT EXISTS `features` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `title` VARCHAR(100) NOT NULL,
                `description` TEXT NOT NULL,
                `icon` VARCHAR(100) NOT NULL DEFAULT 'solar:bolt-bold',
                `sort_order` INT NOT NULL DEFAULT 0,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB");

            // Seed default features if empty
            $feature_count = $pdo->query("SELECT COUNT(*) FROM `features`")->fetchColumn();
            if ($feature_count == 0) {
                $insert_feat = $pdo->prepare("INSERT INTO `features` (title, description, icon, sort_order) VALUES (?, ?, ?, ?)");
                $insert_feat->execute(['Clean Architecture', 'Completely documented code directories, typed variables, and strict lint compliance.', 'solar:code-file-bold', 1]);
                $insert_feat->execute(['Instant Setup', 'Download source folders immediately upon checkout. Pre-configured and database-ready.', 'solar:bolt-bold', 2]);
                $insert_feat->execute(['Cybersecurity First', 'Protected inputs, parameterized PDO queries, JWT safety, and locked admin portals.', 'solar:shield-keyhole-bold', 3]);
                $insert_feat->execute(['Developer Support', 'Direct communication with the original core project authors for advice and customizations.', 'solar:dialog-bold', 4]);
            }

            // Auto-migrate blog tables
            $pdo->exec("CREATE TABLE IF NOT EXISTS `blog_categories` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(100) NOT NULL,
                `slug` VARCHAR(100) NOT NULL UNIQUE
            ) ENGINE=InnoDB");

            $pdo->exec("CREATE TABLE IF NOT EXISTS `blog_tags` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(100) NOT NULL,
                `slug` VARCHAR(100) NOT NULL UNIQUE
            ) ENGINE=InnoDB");

            $pdo->exec("CREATE TABLE IF NOT EXISTS `blog_posts` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `title` VARCHAR(255) NOT NULL,
                `slug` VARCHAR(255) NOT NULL UNIQUE,
                `summary` TEXT NOT NULL,
                `content` LONGTEXT NOT NULL,
                `image` VARCHAR(255) DEFAULT NULL,
                `category_id` INT,
                `status` ENUM('draft', 'published') DEFAULT 'draft',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT `fk_blog_category` FOREIGN KEY (`category_id`) REFERENCES `blog_categories`(`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB");

            $pdo->exec("CREATE TABLE IF NOT EXISTS `blog_post_tags` (
                `post_id` INT,
                `tag_id` INT,
                PRIMARY KEY (`post_id`, `tag_id`),
                CONSTRAINT `fk_pivot_post` FOREIGN KEY (`post_id`) REFERENCES `blog_posts`(`id`) ON DELETE CASCADE,
                CONSTRAINT `fk_pivot_tag` FOREIGN KEY (`tag_id`) REFERENCES `blog_tags`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB");

            // Seed default blog categories, tags, and posts if empty
            $blog_count = $pdo->query("SELECT COUNT(*) FROM `blog_posts`")->fetchColumn();
            if ($blog_count == 0) {
                // Categories
                $pdo->exec("INSERT INTO `blog_categories` (id, name, slug) VALUES 
                    (1, 'Web Development', 'web-development'),
                    (2, 'Cybersecurity', 'cybersecurity'),
                    (3, 'SaaS Architecture', 'saas-architecture')
                ");

                // Tags
                $pdo->exec("INSERT INTO `blog_tags` (id, name, slug) VALUES 
                    (1, 'PHP', 'php'),
                    (2, 'Laravel', 'laravel'),
                    (3, 'OWASP', 'owasp'),
                    (4, 'Tailwind', 'tailwind')
                ");

                // Posts
                $insert_post = $pdo->prepare("INSERT INTO `blog_posts` (title, slug, summary, content, image, category_id, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
                
                $insert_post->execute([
                    'Building Resilient PHP SaaS Templates',
                    'building-resilient-php-saas-templates',
                    'Discover how to design scalable PHP codebases, decouple API routing modules, and implement robust SQLite/MySQL transactional boundaries.',
                    '<p>Designing a software product as a reusable template requires strict separation of concerns. In this article, we outline best practices for database routing, lazy connection pooling in PDO, and structure formatting to make onboarding for clients frictionless.</p><h3>1. Decoupled Architecture</h3><p>Avoid placing layout templates directly in logic execution scripts. Instead, modularize common blocks such as standard header navigations, sidebar panels, and custom alert systems.</p>',
                    'assets/images/project_saas.png',
                    1,
                    'published'
                ]);
                $post1_id = $pdo->lastInsertId();

                $insert_post->execute([
                    'Defending Web Applications Against Common Exploits',
                    'defending-web-applications-against-common-exploits',
                    'An in-depth review of OWASP Top 10 recommendations, focusing on parameters sanitization, CSRF token verifications, and SameSite cookies setup.',
                    '<p>Web application security is not a luxury; it is a fundamental architectural requirement. Implementing secure cookies, blocking open redirections, and locking script execution inside upload folders are primary shields against malicious actors.</p>',
                    'assets/images/project_backend.png',
                    2,
                    'published'
                ]);
                $post2_id = $pdo->lastInsertId();

                // Link tags to posts
                $pdo->exec("INSERT INTO `blog_post_tags` (post_id, tag_id) VALUES 
                    ({$post1_id}, 1), ({$post1_id}, 2), ({$post1_id}, 4),
                    ({$post2_id}, 1), ({$post2_id}, 3)
                ");
            }

            // Seed new settings if not exist
            $new_settings = [
                'hero_badge' => 'IT Solutions & Software Development',
                'hero_title' => 'Experience the Science of Clean Code.',
                'hero_description' => 'We craft high-performance SaaS applications, custom mobile platforms, and secure automation scripts engineered to scale.',
                'hero_btn_text' => 'Browse Code Shop',
                'hero_btn_url' => 'projects',
                'site_footer_description' => 'A premium software house and digital services marketplace. We design and deliver custom web platforms, mobile apps, and SaaS templates engineered for speed and scale.',
                'robots_txt' => "User-agent: *\nDisallow: /admin/\nDisallow: /auth/\nDisallow: /db/\nDisallow: /uploads/\nDisallow: /cart.php\nDisallow: /checkout.php\nDisallow: /profile.php\nDisallow: /setting.php\nDisallow: /track-order.php\nDisallow: /verify.php\n\nSitemap: https://dameosai.com/sitemap.xml",
                'consent_countries' => 'AT,BE,BG,HR,CY,CZ,DK,EE,FI,FR,DE,GR,HU,IE,IT,LV,LT,LU,MT,NL,PL,PT,RO,SK,SI,ES,SE,GB,CH,NO,IS,LI'
            ];
            
            $set_stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = setting_value");
            foreach ($new_settings as $sk => $sv) {
                $set_stmt->execute([$sk, $sv]);
            }
            
            // Mark schema as successfully migrated
            try {
                $pdo->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('schema_migrated', '1') ON DUPLICATE KEY UPDATE setting_value = '1'");
            } catch (PDOException $ex) {}
        }

        // Auto-migrate schema V2 (upgrades for pricing, downloads, and keys)
        $run_migration_v2 = true;
        try {
            $mig2_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'schema_migrated_v2' LIMIT 1");
            $mig2_stmt->execute();
            if ($mig2_stmt->fetchColumn() === '1') {
                $run_migration_v2 = false;
            }
        } catch (PDOException $ex) {
            $run_migration_v2 = true;
        }

        if ($run_migration_v2) {
            // Check services table columns
            $services_check = $pdo->query("SHOW TABLES LIKE 'services'")->fetch();
            if ($services_check) {
                $op_check = $pdo->query("SHOW COLUMNS FROM `services` LIKE 'original_price'")->fetch();
                if (!$op_check) {
                    $pdo->exec("ALTER TABLE `services` ADD `original_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `price`");
                }
                $dp_check = $pdo->query("SHOW COLUMNS FROM `services` LIKE 'discounted_price'")->fetch();
                if (!$dp_check) {
                    $pdo->exec("ALTER TABLE `services` ADD `discounted_price` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `original_price`");
                }
                $det_check = $pdo->query("SHOW COLUMNS FROM `services` LIKE 'discount_end_time'")->fetch();
                if (!$det_check) {
                    $pdo->exec("ALTER TABLE `services` ADD `discount_end_time` DATETIME DEFAULT NULL AFTER `discounted_price`");
                }
                $fp_check = $pdo->query("SHOW COLUMNS FROM `services` LIKE 'file_path'")->fetch();
                if (!$fp_check) {
                    $pdo->exec("ALTER TABLE `services` ADD `file_path` VARCHAR(255) DEFAULT NULL AFTER `demo_link`");
                }
                $pt_check = $pdo->query("SHOW COLUMNS FROM `services` LIKE 'pricing_type'")->fetch();
                if (!$pt_check) {
                    $pdo->exec("ALTER TABLE `services` ADD `pricing_type` ENUM('free', 'pricing') NOT NULL DEFAULT 'pricing' AFTER `category`");
                }
            }

            // Create product_keys table
            $pdo->exec("CREATE TABLE IF NOT EXISTS `product_keys` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `service_id` INT NOT NULL,
                `product_key` VARCHAR(255) NOT NULL UNIQUE,
                `download_url` VARCHAR(255) DEFAULT NULL,
                `status` ENUM('available', 'assigned') DEFAULT 'available',
                `order_id` INT DEFAULT NULL,
                `assigned_at` DATETIME DEFAULT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_product_keys_service` FOREIGN KEY (`service_id`) REFERENCES `services`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB");

            // Enforce limit of 1 key use at a time by making it unique in existing setups
            try {
                $pdo->exec("ALTER TABLE `product_keys` ADD UNIQUE KEY `uk_product_key` (`product_key`)");
            } catch (PDOException $ex) {}

            // Mark schema v2 as successfully migrated
            try {
                $pdo->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('schema_migrated_v2', '1') ON DUPLICATE KEY UPDATE setting_value = '1'");
            } catch (PDOException $ex) {}
        }

        // Auto-migrate schema V3 (addition of gender, blood_group, profile_image to learning_applications)
        try {
            $la_table_check = $pdo->query("SHOW TABLES LIKE 'learning_applications'")->fetch();
            if ($la_table_check) {
                $gender_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'gender'")->fetch();
                if (!$gender_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `gender` VARCHAR(20) DEFAULT NULL AFTER `guardian_name`");
                }
                $bg_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'blood_group'")->fetch();
                if (!$bg_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `blood_group` VARCHAR(10) DEFAULT NULL AFTER `gender`");
                }
                $pi_check = $pdo->query("SHOW COLUMNS FROM `learning_applications` LIKE 'profile_image'")->fetch();
                if (!$pi_check) {
                    $pdo->exec("ALTER TABLE `learning_applications` ADD `profile_image` VARCHAR(255) DEFAULT NULL AFTER `blood_group`");
                }
            }
            $users_table_check = $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
            if ($users_table_check) {
                $news_check = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'newsletter_enabled'")->fetch();
                if (!$news_check) {
                    $pdo->exec("ALTER TABLE `users` ADD `newsletter_enabled` TINYINT(1) DEFAULT 1 AFTER `activation_token`");
                }
                $alerts_check = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'security_alerts_enabled'")->fetch();
                if (!$alerts_check) {
                    $pdo->exec("ALTER TABLE `users` ADD `security_alerts_enabled` TINYINT(1) DEFAULT 1 AFTER `newsletter_enabled`");
                }
                $tfm_check = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'two_factor_method'")->fetch();
                if (!$tfm_check) {
                    $pdo->exec("ALTER TABLE `users` ADD `two_factor_method` VARCHAR(50) DEFAULT NULL AFTER `security_alerts_enabled`");
                }
                $tfs_check = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'two_factor_secret'")->fetch();
                if (!$tfs_check) {
                    $pdo->exec("ALTER TABLE `users` ADD `two_factor_secret` VARCHAR(100) DEFAULT NULL AFTER `two_factor_method`");
                }
            }

            // Create user_sessions table
            $pdo->exec("CREATE TABLE IF NOT EXISTS `user_sessions` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `user_id` VARCHAR(20) NOT NULL,
                `session_token` VARCHAR(255) NOT NULL UNIQUE,
                `ip_address` VARCHAR(50) DEFAULT NULL,
                `user_agent` VARCHAR(255) DEFAULT NULL,
                `device_info` VARCHAR(100) DEFAULT NULL,
                `location` VARCHAR(150) DEFAULT NULL,
                `last_active` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT `fk_user_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB");

            // Create license_verification_logs table and add domain column to product_keys
            try {
                $domain_check = $pdo->query("SHOW COLUMNS FROM `product_keys` LIKE 'domain'")->fetch();
                if (!$domain_check) {
                    $pdo->exec("ALTER TABLE `product_keys` ADD `domain` VARCHAR(255) DEFAULT NULL AFTER `order_id`");
                }
            } catch (PDOException $ex) {}

            try {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `license_verification_logs` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `license_key` VARCHAR(255) NOT NULL,
                    `domain` VARCHAR(255) NOT NULL,
                    `status` ENUM('success', 'failed') NOT NULL,
                    `message` VARCHAR(255) DEFAULT NULL,
                    `ip_address` VARCHAR(45) DEFAULT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB");
            } catch (PDOException $ex) {}

            try {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `api_keys` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `api_key` VARCHAR(255) NOT NULL UNIQUE,
                    `status` ENUM('active', 'inactive') DEFAULT 'active',
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB");
            } catch (PDOException $ex) {}

            // Auto-migrate social_logins table for social media login & signup
            try {
                $pdo->exec("CREATE TABLE IF NOT EXISTS `social_logins` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `provider` VARCHAR(50) NOT NULL UNIQUE,
                    `client_id` VARCHAR(255) DEFAULT NULL,
                    `client_secret` VARCHAR(255) DEFAULT NULL,
                    `redirect_url` VARCHAR(255) DEFAULT NULL,
                    `enabled_login` TINYINT(1) DEFAULT 0,
                    `enabled_signup` TINYINT(1) DEFAULT 0,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB");

                $social_count = $pdo->query("SELECT COUNT(*) FROM `social_logins`")->fetchColumn();
                if ($social_count == 0) {
                    $site_base = $_ENV['SITE_URL'] ?? 'https://dameosai.com/';
                    $insert_sp = $pdo->prepare("INSERT INTO `social_logins` (provider, client_id, client_secret, redirect_url, enabled_login, enabled_signup) VALUES (?, ?, ?, ?, ?, ?)");
                    $insert_sp->execute(['google', '', '', rtrim($site_base, '/') . '/auth/social-callback?provider=google', 0, 0]);
                    $insert_sp->execute(['github', '', '', rtrim($site_base, '/') . '/auth/social-callback?provider=github', 0, 0]);
                    $insert_sp->execute(['facebook', '', '', rtrim($site_base, '/') . '/auth/social-callback?provider=facebook', 0, 0]);
                }

                // Auto-migrate users table columns for OAuth if missing
                $users_tbl_check = $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
                if ($users_tbl_check) {
                    $oauth_p_check = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'oauth_provider'")->fetch();
                    if (!$oauth_p_check) {
                        $pdo->exec("ALTER TABLE `users` ADD `oauth_provider` VARCHAR(50) DEFAULT NULL AFTER `role`");
                    }
                    $oauth_u_check = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'oauth_uid'")->fetch();
                    if (!$oauth_u_check) {
                        $pdo->exec("ALTER TABLE `users` ADD `oauth_uid` VARCHAR(255) DEFAULT NULL AFTER `oauth_provider`");
                    }
                }

                // Auto-seed reCAPTCHA settings in database if missing
                $recaptcha_defaults = [
                    'recaptcha_enabled' => '1',
                    'recaptcha_site_key' => '6LfvezwtAAAAAL-S3_W6ybqq7OrJ4yEODbXs7F3d',
                    'recaptcha_secret_key' => '6LfvezwtAAAAAGrYMju25XTWBVt-W-gDBe3XAr4_',
                    'recaptcha_login' => '1',
                    'recaptcha_signup' => '1',
                    'recaptcha_forgot' => '1',
                    'recaptcha_contact' => '1',
                    'recaptcha_internship' => '1',
                    'recaptcha_learning' => '1',
                    'recaptcha_services' => '1'
                ];
                $r_stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = setting_value");
                foreach ($recaptcha_defaults as $rk => $rv) {
                    $r_stmt->execute([$rk, $rv]);
                }

                // Auto-migrate services.pricing_type column if missing
                try {
                    $pt_check2 = $pdo->query("SHOW COLUMNS FROM `services` LIKE 'pricing_type'")->fetch();
                    if (!$pt_check2) {
                        $pdo->exec("ALTER TABLE `services` ADD `pricing_type` ENUM('free', 'pricing') NOT NULL DEFAULT 'pricing' AFTER `category`");
                    }
                } catch (PDOException $ex) {}

                // Auto-migrate project_categories table
                try {
                    $pdo->exec("CREATE TABLE IF NOT EXISTS `project_categories` (
                        `id` INT AUTO_INCREMENT PRIMARY KEY,
                        `name` VARCHAR(100) NOT NULL,
                        `slug` VARCHAR(100) NOT NULL UNIQUE,
                        `allow_free` TINYINT(1) NOT NULL DEFAULT 1,
                        `allow_pricing` TINYINT(1) NOT NULL DEFAULT 1,
                        `has_keys` TINYINT(1) NOT NULL DEFAULT 0,
                        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

                    $cat_count = $pdo->query("SELECT COUNT(*) FROM `project_categories`")->fetchColumn();
                    if ($cat_count == 0) {
                        $c_ins = $pdo->prepare("INSERT INTO `project_categories` (name, slug, allow_free, allow_pricing, has_keys) VALUES (?, ?, ?, ?, ?)");
                        $c_ins->execute(['Full Stack', 'fullstack', 1, 1, 1]);
                        $c_ins->execute(['Web Templates', 'web-templates', 1, 1, 0]);
                        $c_ins->execute(['Backend Scripts', 'scripts', 1, 1, 1]);
                        $c_ins->execute(['Mobile Apps', 'mobile', 1, 1, 0]);
                    }
                } catch (PDOException $ex) {}

                // Auto-migrate project_stacks table
                try {
                    $pdo->exec("CREATE TABLE IF NOT EXISTS `project_stacks` (
                        `id` INT AUTO_INCREMENT PRIMARY KEY,
                        `name` VARCHAR(100) NOT NULL,
                        `slug` VARCHAR(100) NOT NULL UNIQUE,
                        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

                    $stack_count = $pdo->query("SELECT COUNT(*) FROM `project_stacks`")->fetchColumn();
                    if ($stack_count == 0) {
                        $s_ins = $pdo->prepare("INSERT INTO `project_stacks` (name, slug) VALUES (?, ?)");
                        $s_ins->execute(['PHP / Laravel', 'laravel']);
                        $s_ins->execute(['Next.js / Node', 'nextjs']);
                        $s_ins->execute(['Flutter Mobile', 'flutter']);
                        $s_ins->execute(['React / HTML', 'react-html']);
                        $s_ins->execute(['Python', 'python']);
                        $s_ins->execute(['Tailwind CSS', 'tailwind']);
                    }
                } catch (PDOException $ex) {}
            } catch (PDOException $ex) {}
        } catch (PDOException $ex) {}
    } catch (PDOException $schema_ex) {
        // Fail silently to prevent disrupting connection flow
    }
} catch (PDOException $e) {
    // Premium Error Screen for Database Failures (UX Enhancer for Shared Hosting)
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Database Setup Required - Dameosai</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
        <style>
            body { font-family: 'Outfit', sans-serif; }
        </style>
    </head>
    <body class="bg-slate-50 flex items-center justify-center min-h-screen p-4">
        <div class="max-w-md w-full bg-white border border-slate-200/60 p-8 rounded-3xl shadow-xl text-center space-y-6">
            <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center mx-auto text-3xl">
                ⚠️
            </div>
            <div class="space-y-2">
                <h1 class="font-extrabold text-2xl text-slate-900">Database Connection Required</h1>
                <p class="text-xs text-slate-500 leading-relaxed">We were unable to connect to the database. This usually means the database credentials in your server's <code>.env</code> file are incorrect or missing.</p>
            </div>
            
            <div class="bg-slate-50 p-4 rounded-xl text-left border border-slate-100 space-y-2">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Connection Error Details</span>
                <code class="text-xs text-red-650 block break-all font-mono"><?php echo htmlspecialchars($e->getMessage()); ?></code>
            </div>

            <div class="text-left text-xs text-slate-600 space-y-2 leading-relaxed">
                <strong class="text-slate-800">How to Fix:</strong>
                <ol class="list-decimal list-inside space-y-1.5 text-slate-500">
                    <li>Log into your hosting control panel (cPanel).</li>
                    <li>Create a database, user, and assign full privileges.</li>
                    <li>Ensure you have checked <strong>"Show Hidden Files (dotfiles)"</strong> in cPanel File Manager settings to view the <code>.env</code> file.</li>
                    <li>Edit the <strong><code>.env</code></strong> file in your website root and enter your live database credentials (<code>DB_NAME</code>, <code>DB_USER</code>, <code>DB_PASS</code>).</li>
                </ol>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// 3. Secure Session Setup
$is_secure_conn = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') 
    || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
    || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');

if (session_status() === PHP_SESSION_NONE) {
    // Prevent session ID passing in URL
    ini_set('session.use_only_cookies', 1);
    // Protect session cookies from JavaScript access (XSS defense)
    ini_set('session.cookie_httponly', 1);
    // Use Lax SameSite for cookies
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $is_secure_conn,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    } else {
        session_set_cookie_params(0, '/; SameSite=Lax', '', $is_secure_conn, true);
    }
    session_start();
}

// 4. Session Hijacking Protection (Regenerate session ID occasionally)
if (!isset($_SESSION['created'])) {
    $_SESSION['created'] = time();
} else if (time() - $_SESSION['created'] > 1800) { // Every 30 minutes
    session_regenerate_id(true);
    $_SESSION['created'] = time();
}

// 5. XSS Prevention Sanitization Helper
function h($string) {
    return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
}

// 6. CSRF Protection Helpers
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_token($token) {
    if (!isset($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

// 7. JWT Authentication Helpers
function base64url_encode($data) {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64url_decode($data) {
    return base64_decode(strtr($data, '-_', '+/'));
}

function generate_jwt($payload) {
    global $jwt_secret;
    $header = json_encode(['alg' => 'HS256', 'typ' => 'JWT']);
    
    $base64UrlHeader = base64url_encode($header);
    $base64UrlPayload = base64url_encode(json_encode($payload));
    
    $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, $jwt_secret, true);
    $base64UrlSignature = base64url_encode($signature);
    
    return $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
}

function verify_jwt($jwt) {
    global $jwt_secret;
    if (empty($jwt)) return false;
    
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) {
        return false;
    }
    list($header, $payload, $signature) = $parts;
    
    $expected_signature = hash_hmac('sha256', $header . "." . $payload, $jwt_secret, true);
    $base64UrlExpectedSignature = base64url_encode($expected_signature);
    
    if (hash_equals($base64UrlExpectedSignature, $signature)) {
        $decoded_payload = json_decode(base64url_decode($payload), true);
        if (isset($decoded_payload['exp']) && $decoded_payload['exp'] < time()) {
            return false; // Expired token
        }
        return $decoded_payload;
    }
    return false;
}

// 7.5 TOTP Multi-factor Authentication Helpers
function generate_totp_secret() {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = '';
    for ($i = 0; $i < 16; $i++) {
        $secret .= $chars[rand(0, 31)];
    }
    return $secret;
}

function get_totp_code($secret, $time_slice = null) {
    if ($time_slice === null) {
        $time_slice = floor(time() / 30);
    }
    
    // Base32 Decode
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $map = array_flip(str_split($chars));
    $secret = strtoupper($secret);
    $binary = '';
    foreach (str_split($secret) as $char) {
        if (!isset($map[$char])) continue;
        $binary .= str_pad(decbin($map[$char]), 5, '0', STR_PAD_LEFT);
    }
    $bytes = '';
    foreach (str_split($binary, 8) as $byte) {
        if (strlen($byte) < 8) break;
        $bytes .= chr(bindec($byte));
    }
    
    // Calculate HMAC-SHA1
    $time_key = pack('N*', 0) . pack('N*', $time_slice);
    $hmac = hash_hmac('sha1', $time_key, $bytes, true);
    
    // Dynamic truncation
    $offset = ord($hmac[19]) & 0xf;
    $otp = (
        ((ord($hmac[$offset]) & 0x7f) << 24) |
        ((ord($hmac[$offset + 1]) & 0xff) << 16) |
        ((ord($hmac[$offset + 2]) & 0xff) << 8) |
        (ord($hmac[$offset + 3]) & 0xff)
    ) % 1000000;
    
    return str_pad($otp, 6, '0', STR_PAD_LEFT);
}

function verify_totp_code($secret, $code) {
    $time = floor(time() / 30);
    // Allow window of 1 time slice before/after (clock drift check)
    for ($i = -1; $i <= 1; $i++) {
        if (get_totp_code($secret, $time + $i) === $code) {
            return true;
        }
    }
    return false;
}

// 8. Auth State Initialization
$current_user = null;
$jwt_cookie_name = 'dameosai_jwt';

// Check both primary cookie and legacy name if present
$active_jwt = $_COOKIE[$jwt_cookie_name] ?? $_COOKIE['dameosai_jwt_token'] ?? null;

if ($active_jwt) {
    $decoded = verify_jwt($active_jwt);
    if ($decoded) {
        $session_valid = true;
        if (isset($decoded['session_token'])) {
            try {
                $sess_stmt = $pdo->prepare("SELECT id FROM user_sessions WHERE session_token = ? AND user_id = ?");
                $sess_stmt->execute([$decoded['session_token'], $decoded['id']]);
                if (!$sess_stmt->fetch()) {
                    $session_valid = false;
                } else {
                    // Update last active
                    $upd_sess = $pdo->prepare("UPDATE user_sessions SET last_active = CURRENT_TIMESTAMP WHERE session_token = ?");
                    $upd_sess->execute([$decoded['session_token']]);
                }
            } catch (PDOException $e) {
                // Fail silently if table not migrated yet
            }
        }
        
        if (!$session_valid) {
            setcookie($jwt_cookie_name, '', time() - 3600, '/', '', $is_secure_conn, true);
            setcookie('dameosai_jwt_token', '', time() - 3600, '/', '', $is_secure_conn, true);
        } else {
            // Fetch fresh user data from database to ensure up-to-date role/details
            $stmt = $pdo->prepare("SELECT id, name, email, role, profile_image, first_name, last_name, company_name, failed_attempts, locked_until FROM users WHERE id = ?");
            $stmt->execute([$decoded['id']]);
            $db_user = $stmt->fetch();
            if ($db_user) {
                // Check if user is currently locked out
                $now = date('Y-m-d H:i:s');
                if ($db_user['locked_until'] && $db_user['locked_until'] > $now) {
                    // Clear cookie if locked out
                    setcookie($jwt_cookie_name, '', time() - 3600, '/', '', $is_secure_conn, true);
                } else {
                    $current_user = $db_user;
                }
            }
        }
    } else {
        // Expired or invalid token, clear cookie
        setcookie($jwt_cookie_name, '', time() - 3600, '/', '', $is_secure_conn, true);
    }
}

// Session fallback authentication if cookie wasn't provided or blocked
if (!$current_user && !empty($_SESSION['user_id'])) {
    try {
        $stmt = $pdo->prepare("SELECT id, name, email, role, profile_image, first_name, last_name, company_name, failed_attempts, locked_until FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $db_user = $stmt->fetch();
        if ($db_user) {
            $now = date('Y-m-d H:i:s');
            if (!($db_user['locked_until'] && $db_user['locked_until'] > $now)) {
                $current_user = $db_user;
            }
        }
    } catch (PDOException $e) {}
}

// Helper: Check if user is logged in
function is_logged_in(): bool {
    global $current_user;
    return !empty($current_user);
}

// Helper: Enforce login requirement
function require_login() {
    global $current_user;
    if (!$current_user) {
        $base = (strpos($_SERVER['SCRIPT_NAME'], '/auth/') !== false || strpos($_SERVER['SCRIPT_NAME'], '/admin/') !== false || strpos($_SERVER['SCRIPT_NAME'], '/policies/') !== false) ? '../' : './';
        header("Location: " . $base . "auth/login");
        exit;
    }
}

// Helper: Enforce admin requirement
function require_admin() {
    global $current_user, $jwt_cookie_name, $is_secure_conn;
    if (!$current_user || strtolower(trim($current_user['role'] ?? '')) !== 'admin') {
        $base = (strpos($_SERVER['SCRIPT_NAME'], '/auth/') !== false || strpos($_SERVER['SCRIPT_NAME'], '/admin/') !== false || strpos($_SERVER['SCRIPT_NAME'], '/policies/') !== false) ? '../' : './';
        header("Location: " . $base . "index");
        exit;
    }

    // Inactivity check: 30 minutes = 1800 seconds
    $now = time();
    if (isset($_SESSION['admin_last_activity']) && ($now - $_SESSION['admin_last_activity'] > 1800)) {
        log_activity('auth', 'Admin Session Timeout', "User ID: {$current_user['id']}\nName: {$current_user['name']} has been logged out due to 30-minute inactivity.");
        
        // Clear JWT cookie
        setcookie($jwt_cookie_name, '', time() - 3600, '/', '', $is_secure_conn, true);
        
        // Clear session variables
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        @session_destroy();
        
        session_start();
        $_SESSION['toast_message'] = "Logged out due to 30 minutes of inactivity.";
        $_SESSION['toast_type'] = "info";
        
        $base = (strpos($_SERVER['SCRIPT_NAME'], '/auth/') !== false || strpos($_SERVER['SCRIPT_NAME'], '/admin/') !== false || strpos($_SERVER['SCRIPT_NAME'], '/policies/') !== false) ? '../' : './';
        header("Location: " . $base . "auth/login");
        exit;
    }
    $_SESSION['admin_last_activity'] = $now;
}

// 9. Global Settings & Google reCAPTCHA Verification Helpers
function get_setting($key, $default = null, $reload = false) {
    global $pdo, $global_settings;
    if ($reload || !isset($global_settings) || !is_array($global_settings)) {
        try {
            if (isset($pdo) && $pdo instanceof PDO) {
                $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
                $global_settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            } else {
                $global_settings = [];
            }
        } catch (Exception $e) {
            $global_settings = [];
        }
    }
    return $global_settings[$key] ?? $default;
}

function get_recaptcha_site_key() {
    $key = get_setting('recaptcha_site_key');
    if (!empty($key)) {
        return $key;
    }
    // Google official test site key fallback for local environments
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false || strpos($host, '[::1]') !== false) {
        return '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI';
    }
    return '6LfvezwtAAAAAL-S3_W6ybqq7OrJ4yEODbXs7F3d';
}

function get_recaptcha_secret_key() {
    $key = get_setting('recaptcha_secret_key');
    if (!empty($key)) {
        return $key;
    }
    // Google official test secret key fallback for local environments
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false || strpos($host, '[::1]') !== false) {
        return '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe';
    }
    return '6LfvezwtAAAAAGrYMju25XTWBVt-W-gDBe3XAr4_';
}

function is_recaptcha_enabled($action = null) {
    $master = get_setting('recaptcha_enabled', '1');
    if ($master === '0' || $master === 'false' || $master === 0 || empty($master)) {
        return false;
    }
    $site_key = get_recaptcha_site_key();
    $secret_key = get_recaptcha_secret_key();
    if (empty($site_key) || empty($secret_key)) {
        return false;
    }
    if ($action !== null) {
        $key = 'recaptcha_' . strtolower(str_replace('-', '_', $action));
        $action_enabled = get_setting($key, '1');
        if ($action_enabled === '0' || $action_enabled === 'false' || $action_enabled === 0 || empty($action_enabled)) {
            return false;
        }
    }
    return true;
}

function verify_recaptcha($action = null) {
    if (!is_recaptcha_enabled($action)) {
        return true;
    }

    $secret = get_recaptcha_secret_key();
    if (empty($secret)) {
        return true;
    }

    $response = $_POST['g-recaptcha-response'] ?? '';
    
    // Check if running on localhost / local IP
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $is_local = (
        strpos($host, 'localhost') !== false || 
        strpos($host, '127.0.0.1') !== false || 
        strpos($host, '[::1]') !== false ||
        $ip === '127.0.0.1' ||
        $ip === '::1' ||
        preg_match('/(\.local|\.dev|\.test|-dev)$/i', $host) ||
        preg_match('/^(192\.168\.|10\.|172\.(1[6-9]|2[0-9]|3[0-1])\.)/', $host) ||
        preg_match('/^(192\.168\.|10\.|172\.(1[6-9]|2[0-9]|3[0-1])\.)/', $ip)
    );

    // If local test environment and token is empty, gracefully bypass
    if ($is_local && empty($response)) {
        return true;
    }
    
    // If not local and response is empty, fail verification
    if (empty($response)) {
        return false;
    }
    
    $url = 'https://www.google.com/recaptcha/api/siteverify';
    $data = [
        'secret' => $secret,
        'response' => $response,
        'remoteip' => $_SERVER['REMOTE_ADDR'] ?? ''
    ];
    
    $result = false;
    $http_status = 200;
    
    // 1. Try cURL with fast timeout and disabled SSL verify (bypasses cert handshake issues on shared hosting)
    if (function_exists('curl_init')) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3); // 3 seconds max timeout
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        $result = curl_exec($ch);
        $http_status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
    }
    
    // 2. Fallback to stream context file_get_contents if cURL is disabled
    if ($result === false && ini_get('allow_url_fopen')) {
        $options = [
            'http' => [
                'header'  => "Content-type: application/x-www-form-urlencoded\r\n",
                'method'  => 'POST',
                'content' => http_build_query($data),
                'timeout' => 3
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false
            ]
        ];
        $context = stream_context_create($options);
        $result = @file_get_contents($url, false, $context);
    }
    
    // 3. Grace Connection Bypass: If the server cannot reach Google (network down, firewall, DNS timeout),
    // allow legitimate users through so they are not blocked by connectivity issues
    if ($result === false || (int)$http_status !== 200) {
        return true; 
    }
    
    $json = json_decode($result, true);
    if (isset($json['success']) && $json['success'] === true) {
        return true;
    }
    
    // Log reCAPTCHA API verification failure details
    $error_codes = (isset($json['error-codes']) && is_array($json['error-codes'])) ? implode(', ', $json['error-codes']) : 'unknown';
    log_activity('auth', 'reCAPTCHA Verification Failed', [
        'action' => $action,
        'hostname' => $host,
        'ip' => $ip,
        'error_codes' => $error_codes,
        'google_response' => $json
    ]);
    
    // 4. Misconfiguration Grace Bypass: If the API validation returned hostname-mismatch or secret issues
    if (isset($json['error-codes']) && is_array($json['error-codes'])) {
        foreach ($json['error-codes'] as $err) {
            if (in_array($err, ['invalid-input-secret', 'missing-input-secret', 'hostname-mismatch'])) {
                return true;
            }
        }
    }
    
    return false;
}

// 9b. Social Media Login & OAuth Helper Functions
function get_social_providers() {
    global $pdo;
    try {
        $stmt = $pdo->query("SELECT * FROM social_logins ORDER BY id ASC");
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

function get_social_provider($provider) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT * FROM social_logins WHERE provider = ? LIMIT 1");
        $stmt->execute([$provider]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        return false;
    }
}

// 9c. Universal User Session Registration Helper
function login_user_session($user, $exp_duration = 86400, $redirect_url = null) {
    global $pdo, $current_user, $jwt_cookie_name;
    $jwt_cookie_name = 'dameosai_jwt';
    $is_secure_conn = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') 
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
    
    // Register active user in global and session state
    $current_user = $user;
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['dameosai_user'] = $user;
    $user_role = strtolower(trim($user['role'] ?? 'user'));
    if ($user_role === 'admin') {
        $_SESSION['admin_last_activity'] = time();
    }
    
    // Generate new session token
    $session_token = bin2hex(random_bytes(32));
    
    // IP and User Agent
    $user_ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($user_ip === '::1') {
        $user_ip = '127.0.0.1';
    }
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    $login_time = date('Y-m-d H:i:s');
    
    // Location lookup
    $location = 'Unknown Location';
    $url = "http://ip-api.com/json/";
    if ($user_ip !== '127.0.0.1' && $user_ip !== '::1' && !empty($user_ip) && !preg_match('/^(127\.|192\.168\.|10\.|172\.(1[6-9]|2[0-9]|3[0-1])\.)/', $user_ip)) {
        $url .= urlencode($user_ip);
    }
    
    try {
        $ctx = stream_context_create(['http' => ['timeout' => 2.0]]);
        $geo_json = @file_get_contents($url, false, $ctx);
        if ($geo_json) {
            $geo_data = json_decode($geo_json, true);
            if ($geo_data && ($geo_data['status'] ?? '') === 'success') {
                $location = ($geo_data['city'] ?? '') . ', ' . ($geo_data['regionName'] ?? '') . ', ' . ($geo_data['country'] ?? '');
            }
        }
    } catch (Exception $e) {}
    
    // Device parsing
    $device = 'Unknown Device / Browser';
    if (!empty($user_agent)) {
        $browser = "Unknown Browser";
        if (preg_match('/MSIE/i', $user_agent) && !preg_match('/Opera/i', $user_agent)) { $browser = 'Internet Explorer'; }
        elseif (preg_match('/Firefox/i', $user_agent)) { $browser = 'Mozilla Firefox'; }
        elseif (preg_match('/Chrome/i', $user_agent)) { $browser = 'Google Chrome'; }
        elseif (preg_match('/Safari/i', $user_agent)) { $browser = 'Apple Safari'; }
        elseif (preg_match('/Opera/i', $user_agent)) { $browser = 'Opera'; }
        
        $os = "Unknown OS";
        if (preg_match('/windows|win32/i', $user_agent)) { $os = 'Windows'; }
        elseif (preg_match('/macintosh|mac os x/i', $user_agent)) { $os = 'macOS'; }
        elseif (preg_match('/linux/i', $user_agent)) { $os = 'Linux'; }
        elseif (preg_match('/iphone|ipad/i', $user_agent)) { $os = 'iOS'; }
        elseif (preg_match('/android/i', $user_agent)) { $os = 'Android'; }
        
        $device = "$browser on $os";
    }
    
    // Save to user_sessions
    try {
        $sess_stmt = $pdo->prepare("INSERT INTO user_sessions (user_id, session_token, ip_address, user_agent, device_info, location) VALUES (?, ?, ?, ?, ?, ?)");
        $sess_stmt->execute([$user['id'], $session_token, $user_ip, $user_agent, $device, $location]);
    } catch (PDOException $e) {}
    
    // Generate JWT containing session_token
    $payload = [
        'id' => $user['id'],
        'email' => $user['email'],
        'role' => $user['role'],
        'session_token' => $session_token,
        'exp' => time() + $exp_duration
    ];
    $jwt = generate_jwt($payload);
    
    // Set cookie
    setcookie($jwt_cookie_name, $jwt, [
        'expires' => time() + $exp_duration,
        'path' => '/',
        'domain' => '',
        'secure' => $is_secure_conn,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    
    // Send Login Alert if enabled
    if (isset($user['security_alerts_enabled']) && (int)$user['security_alerts_enabled'] === 1) {
        $subject = "Dameosai Security Alert - New Login Detected";
        $body_html = "
            <div style='font-family: Arial, sans-serif; line-height: 1.6; color: #333; max-width: 600px; margin: 0 auto; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);'>
                <div style='background-color: #0066cc; padding: 24px; text-align: center; color: white;'>
                    <h2 style='margin: 0; font-size: 20px; font-weight: bold;'>Security Notification</h2>
                </div>
                <div style='padding: 24px;'>
                    <p>Dear <strong>" . h($user['name']) . "</strong>,</p>
                    <p>A new login was successfully detected on your Dameosai account. If this was you, you can safely ignore this email.</p>
                    <div style='background-color: #f7fafc; border: 1px solid #edf2f7; border-radius: 8px; padding: 16px; margin: 20px 0; font-family: monospace; font-size: 13px;'>
                        <div><strong>Time:</strong> " . h($login_time) . "</div>
                        <div><strong>IP Address:</strong> " . h($user_ip) . "</div>
                        <div><strong>Location:</strong> " . h($location) . "</div>
                        <div><strong>Device / OS:</strong> " . h($device) . "</div>
                    </div>
                    <p style='color: #718096; font-size: 12px;'>If you did not authorize this login, please change your password immediately to protect your account.</p>
                </div>
                <div style='background-color: #edf2f7; padding: 16px; text-align: center; font-size: 11px; color: #a0aec0;'>
                    &copy; " . date('Y') . " Dameosai. All rights reserved.
                </div>
            </div>
        ";
        send_smtp_email($user['email'], $subject, $body_html, 'no-reply@dameosai.com', 'Dameosai Security');
    }
    
    if ($redirect_url) {
        header("Location: " . $redirect_url);
        exit;
    }
}

// 10. Socket-based SMTP Email Sender Helper
function send_smtp_email($to, $subject, $message_body, $from_email, $from_name, &$debug_out = '', $attachments = []) {
    // Lazy-load PHPMailer classes
    require_once __DIR__ . '/PHPMailer/src/Exception.php';
    require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/PHPMailer/src/SMTP.php';

    $smtp_host = $_ENV['SMTP_HOST'] ?? 'smtp.gmail.com';
    $smtp_port = (int)($_ENV['SMTP_PORT'] ?? 587);
    $smtp_secure = $_ENV['SMTP_SECURE'] ?? 'tls';
    $smtp_user = $_ENV['SMTP_USER'] ?? 'support@dameosai.com';
    $smtp_pass = $_ENV['SMTP_PASS'] ?? 'aqdz yjhk rxit adrq';

    // Determine dynamic From email based on mapped environment variables
    $final_from_email = $from_email;
    if (strpos($from_email, 'info@') !== false) {
        $final_from_email = $_ENV['SMTP_USER_INFO'] ?? 'info@dameosai.com';
    } elseif (strpos($from_email, 'services@') !== false) {
        $final_from_email = $_ENV['SMTP_USER_SERVICES'] ?? 'info@dameosai.com';
    } elseif (strpos($from_email, 'promotion@') !== false) {
        $final_from_email = $_ENV['SMTP_USER_PROMOTION'] ?? 'promotion@dameosai.com';
    } elseif (strpos($from_email, 'internship@') !== false) {
        $final_from_email = $_ENV['SMTP_USER_INTERNSHIP'] ?? 'internship@dameosai.com';
    } elseif (strpos($from_email, 'learn@') !== false) {
        $final_from_email = $_ENV['SMTP_USER_LEARNING'] ?? 'learn@dameosai.com';
    } elseif (strpos($from_email, 'message@') !== false || strpos($from_email, 'support@') !== false) {
        $final_from_email = $_ENV['SMTP_USER_SUPPORT'] ?? 'support@dameosai.com';
    } elseif (strpos($from_email, 'no-reply@') !== false) {
        $final_from_email = $_ENV['SMTP_USER_NO_REPLY'] ?? 'no-reply@dameosai.com';
    }

    try {
        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        // Server settings
        $mail->isSMTP();
        $mail->Host       = $smtp_host;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp_user;
        $mail->Password   = $smtp_pass;
        $mail->SMTPSecure = strtolower($smtp_secure);
        $mail->Port       = $smtp_port;
        $mail->CharSet    = 'UTF-8';

        // Debug output configuration
        $mail->SMTPDebug  = 2; // Server + Client communication
        $mail->Debugoutput = function($str, $level) use (&$debug_out) {
            $debug_out .= trim($str) . "\n";
        };

        // Recipients
        $mail->setFrom($final_from_email, $from_name);
        $mail->addAddress($to);
        $mail->addReplyTo($final_from_email, $from_name);

        // Attachments
        if (!empty($attachments)) {
            foreach ($attachments as $file_path) {
                if (file_exists($file_path)) {
                    $mail->addAttachment($file_path);
                }
            }
        }

        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $message_body;

        $mail->send();
        return true;
    } catch (\PHPMailer\PHPMailer\Exception $e) {
        $debug_out .= "PHPMailer Error: " . $e->getMessage() . "\n";
        throw new Exception("Email delivery failed: " . $e->getMessage());
    } catch (Exception $e) {
        $debug_out .= "General Error: " . $e->getMessage() . "\n";
        throw $e;
    }
}

/**
 * Log activity in both the database and local log files
 * @param string $log_type 'email', 'auth', 'system', etc.
 * @param string $action Summary of the action
 * @param string|array $details Detailed text or structure
 */
function log_activity($log_type, $action, $details = '') {
    global $pdo, $current_user;
    
    // Normalize details array/json
    if (is_array($details)) {
        $details_str = json_encode($details, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    } else {
        $details_str = (string)$details;
    }
    
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $user_id = $current_user['id'] ?? null;
    
    // 1. Write to local log files (Manual Logging)
    try {
        $logs_dir = dirname(__DIR__) . '/logs';
        if (!is_dir($logs_dir)) {
            @mkdir($logs_dir, 0755, true);
        }
        
        // Determine file name
        $log_file = 'system.log';
        if ($log_type === 'auth') {
            $log_file = 'auth.log';
        } elseif ($log_type === 'email' || ($current_user && $current_user['role'] === 'admin')) {
            $log_file = 'admin.log';
        }
        
        $timestamp = date('Y-m-d H:i:s');
        $username = $current_user['name'] ?? 'System';
        $user_id_str = $user_id ? "User ID: $user_id" : "Session: anonymous";
        
        $log_entry = "[$timestamp] [IP: $ip] [$user_id_str] ($username) ACTION: $action\n";
        if (!empty($details_str)) {
            $log_entry .= "DETAILS:\n$details_str\n";
        }
        $log_entry .= str_repeat('-', 80) . "\n";
        
        @file_put_contents($logs_dir . '/' . $log_file, $log_entry, FILE_APPEND | LOCK_EX);
    } catch (Exception $file_ex) {
        // Fallback silently if file writing fails
    }
    
    // 2. Save to MySQL database
    try {
        $stmt = $pdo->prepare("INSERT INTO activity_logs (log_type, action, details, ip_address, user_id) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$log_type, $action, $details_str, $ip, $user_id]);
        return true;
    } catch (PDOException $db_ex) {
        // Fail silently if database insertion fails
        return false;
    }
}

/**
 * Generate clean URL slugs from text
 */
function slugify($text) {
    // replace non letter or digits by -
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    // remove unwanted characters
    $text = preg_replace('~[^-\w]+~', '', $text);
    // trim
    $text = trim($text, '-');
    // remove duplicate -
    $text = preg_replace('~-+~', '-', $text);
    // lowercase
    $text = strtolower($text);
    if (empty($text)) {
        return 'n-a';
    }
    return $text;
}
/**
 * Generate a unique random User ID in the format 'dai' + 4 alphanumeric characters/digits
 */
function generate_user_id($pdo) {
    do {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyz';
        $random_suffix = '';
        for ($i = 0; $i < 4; $i++) {
            $random_suffix .= $chars[rand(0, strlen($chars) - 1)];
        }
        $id = 'dai' . $random_suffix;
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE id = ?");
        $stmt->execute([$id]);
        $exists = $stmt->fetchColumn() > 0;
    } while ($exists);
    return $id;
}

/**
 * Retrieve all project categories
 */
function get_project_categories($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM project_categories ORDER BY name ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Retrieve all tech stacks
 */
function get_project_stacks($pdo) {
    try {
        $stmt = $pdo->query("SELECT * FROM project_stacks ORDER BY name ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Generate a printable standalone HTML invoice file for an order
 * Returns the absolute filepath on disk, or null on failure.
 */
function generate_order_invoice_file($pdo, $order_identifier) {
    try {
        $stmt = $pdo->prepare("
            SELECT o.*, u.name as user_name, u.email as user_email 
            FROM orders o 
            LEFT JOIN users u ON o.user_id = u.id 
            WHERE o.id = ? OR o.order_no = ? 
            LIMIT 1
        ");
        $stmt->execute([$order_identifier, $order_identifier]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) return null;

        $items_stmt = $pdo->prepare("
            SELECT oi.*, s.title as product_title, s.category as product_category 
            FROM order_items oi 
            LEFT JOIN services s ON oi.service_id = s.id 
            WHERE oi.order_id = ?
        ");
        $items_stmt->execute([$order['id']]);
        $items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);

        $invoices_dir = dirname(__DIR__) . '/uploads/invoices';
        if (!is_dir($invoices_dir)) {
            mkdir($invoices_dir, 0755, true);
        }
        $file_path = $invoices_dir . '/invoice_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $order['order_no']) . '.html';

        $items_rows = '';
        foreach ($items as $item) {
            $line_total = $item['price'] * $item['quantity'];
            $items_rows .= '
            <tr>
                <td style="padding: 12px 16px; border-bottom: 1px solid #f1f5f9; font-weight: 600; color: #1e293b;">' . htmlspecialchars($item['product_title'] ?? 'Product') . '<br><span style="font-size: 11px; color: #64748b; font-weight: normal;">Category: ' . htmlspecialchars($item['product_category'] ?? 'Digital') . '</span></td>
                <td style="padding: 12px 16px; border-bottom: 1px solid #f1f5f9; text-align: center; color: #475569;">' . (int)$item['quantity'] . '</td>
                <td style="padding: 12px 16px; border-bottom: 1px solid #f1f5f9; text-align: right; color: #475569;">Rs. ' . number_format($item['price']) . '</td>
                <td style="padding: 12px 16px; border-bottom: 1px solid #f1f5f9; text-align: right; font-weight: 700; color: #0f172a;">Rs. ' . number_format($line_total) . '</td>
            </tr>';
        }

        $status_bg = '#fef3c7';
        $status_color = '#d97706';
        if (strtolower($order['status']) === 'approved' || strtolower($order['status']) === 'completed') {
            $status_bg = '#d1fae5';
            $status_color = '#059669';
        } elseif (strtolower($order['status']) === 'cancelled') {
            $status_bg = '#fee2e2';
            $status_color = '#dc2626';
        }

        $html = '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Invoice - ' . htmlspecialchars($order['order_no']) . ' - Dameosai</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; margin: 0; padding: 30px 15px; background: #f8fafc; color: #334155; }
        .invoice-card { max-width: 750px; margin: 0 auto; background: #ffffff; border-radius: 16px; box-shadow: 0 4px 20px rgba(0,0,0,0.06); padding: 40px; border: 1px solid #e2e8f0; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 30px; border-bottom: 2px solid #f1f5f9; padding-bottom: 20px; }
        .brand { font-size: 26px; font-weight: 800; color: #0f172a; letter-spacing: -0.5px; }
        .brand span { color: #4f46e5; }
        .badge { display: inline-block; padding: 4px 12px; border-radius: 9999px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; background: ' . $status_bg . '; color: ' . $status_color . '; }
        .meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px; font-size: 13px; }
        .meta-block h4 { margin: 0 0 6px 0; font-size: 11px; text-transform: uppercase; letter-spacing: 1px; color: #94a3b8; }
        .table { width: 100%; border-collapse: collapse; margin-bottom: 25px; font-size: 13px; }
        .table th { background: #f8fafc; padding: 12px 16px; text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; color: #64748b; border-bottom: 2px solid #e2e8f0; }
        .totals { margin-left: auto; width: 280px; font-size: 13px; }
        .totals-row { display: flex; justify-content: space-between; padding: 6px 0; color: #64748b; }
        .totals-row.grand { font-size: 16px; font-weight: 800; color: #0f172a; border-top: 2px solid #e2e8f0; padding-top: 10px; margin-top: 6px; }
        .footer { margin-top: 40px; padding-top: 20px; border-top: 1px solid #f1f5f9; text-align: center; font-size: 12px; color: #94a3b8; }
    </style>
</head>
<body>
    <div class="invoice-card">
        <div class="header">
            <div>
                <div class="brand">DAMEOS<span>AI</span></div>
                <p style="margin: 4px 0 0 0; font-size: 12px; color: #64748b;">https://dameosai.com &bull; Official Invoice</p>
            </div>
            <div style="text-align: right;">
                <span class="badge">' . htmlspecialchars($order['status']) . '</span>
                <p style="margin: 8px 0 0 0; font-size: 13px; font-weight: 700; color: #0f172a;">INV-' . htmlspecialchars($order['order_no']) . '</p>
                <p style="margin: 2px 0 0 0; font-size: 12px; color: #64748b;">Date: ' . date('d M Y, h:i A', strtotime($order['created_at'])) . '</p>
            </div>
        </div>

        <div class="meta-grid">
            <div class="meta-block">
                <h4>Customer Details</h4>
                <strong style="color: #0f172a;">' . htmlspecialchars($order['user_name'] ?? 'Valued Customer') . '</strong><br>
                <span>' . htmlspecialchars($order['user_email'] ?? '') . '</span>
            </div>
            <div class="meta-block" style="text-align: right;">
                <h4>Payment Method</h4>
                <strong style="color: #0f172a;">Direct Bank Transfer</strong><br>
                <span>Status: ' . htmlspecialchars($order['status']) . '</span>
            </div>
        </div>

        <table class="table">
            <thead>
                <tr>
                    <th>Item Description</th>
                    <th style="text-align: center;">Qty</th>
                    <th style="text-align: right;">Unit Price</th>
                    <th style="text-align: right;">Total</th>
                </tr>
            </thead>
            <tbody>
                ' . $items_rows . '
            </tbody>
        </table>

        <div class="totals">
            <div class="totals-row">
                <span>Subtotal:</span>
                <span>Rs. ' . number_format($order['subtotal']) . '</span>
            </div>
            ' . ((float)$order['discount'] > 0 ? '
            <div class="totals-row" style="color: #e11d48;">
                <span>Discount:</span>
                <span>-Rs. ' . number_format($order['discount']) . '</span>
            </div>' : '') . '
            <div class="totals-row grand">
                <span>Grand Total:</span>
                <span style="color: #4f46e5;">Rs. ' . number_format($order['grand_total']) . '</span>
            </div>
        </div>

        <div class="footer">
            <p style="margin: 0 0 4px 0;">Thank you for your purchase with Dameosai!</p>
            <p style="margin: 0; font-size: 11px;">For support or inquiries, contact us at support@dameosai.com</p>
        </div>
    </div>
</body>
</html>';

        file_put_contents($file_path, $html);
        return $file_path;
    } catch (Exception $e) {
        return null;
    }
}

// 11. Maintenance Mode Redirect Check
try {
    $m_stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'maintenance_mode' LIMIT 1");
    $m_stmt->execute();
    $db_maintenance = $m_stmt->fetchColumn();
} catch (PDOException $e) {
    $db_maintenance = '0';
}

if ($db_maintenance === '1') {
    $is_admin_user = ($current_user && ($current_user['role'] ?? '') === 'admin');
    $request_uri = $_SERVER['SCRIPT_NAME'] ?? '';
    
    $is_maintenance_page = (strpos($request_uri, 'maintenance.php') !== false);
    $is_admin_area = (strpos($request_uri, '/admin/') !== false);
    $is_auth_area = (strpos($request_uri, '/auth/') !== false);
    $is_asset = (strpos($request_uri, '/assets/') !== false);

    if (!$is_admin_user && !$is_maintenance_page && !$is_admin_area && !$is_auth_area && !$is_asset) {
        $site_url = $_ENV['SITE_URL'] ?? '/';
        header("Location: " . $site_url . "maintenance");
        exit;
    }
}

// 12. Load Global Settings Array
try {
    $settings_stmt = $pdo->query("SELECT setting_key, setting_value FROM settings");
    $global_settings = $settings_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    $global_settings = [];
}