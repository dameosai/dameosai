<?php
ob_start();
/**
 * Dameosai - Digital Delivery / Product File Downloader
 * Handles instant automatic downloads for free projects and verified purchases.
 */
@ini_set('zlib.output_compression', 'Off');
if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
}

require_once dirname(__DIR__, 2) . '/db/config.php';
$base_url = app_base_url();
$project_root = dirname(__DIR__, 2);

// Helper function: Pure-PHP ZIP package generator (zero dependencies fallback)
function dameosai_generate_zip_package(array $files): string {
    $zip_data = '';
    $central_dir = '';
    $offset = 0;

    foreach ($files as $name => $contents) {
        $name = str_replace('\\', '/', $name);
        $time = time();
        $dos_time = ((date('Y', $time) - 1980) << 25) | (date('m', $time) << 21) | (date('d', $time) << 16) | (date('H', $time) << 11) | (date('i', $time) << 5) | (date('s', $time) >> 1);
        $unc_len = strlen($contents);
        $crc = crc32($contents);
        
        $c_data = (function_exists('gzdeflate')) ? gzdeflate($contents) : false;
        if ($c_data === false || strlen($c_data) >= $unc_len) {
            $c_data = $contents;
            $c_len = $unc_len;
            $method = 0; // Store
        } else {
            $c_len = strlen($c_data);
            $method = 8; // Deflate
        }

        $fr = "\x50\x4b\x03\x04\x14\x00\x00\x00" . pack('v', $method) . pack('V', $dos_time) . pack('V', $crc) . pack('V', $c_len) . pack('V', $unc_len) . pack('v', strlen($name)) . pack('v', 0) . $name . $c_data;
        $zip_data .= $fr;

        $cd = "\x50\x4b\x01\x02\x14\x00\x14\x00\x00\x00" . pack('v', $method) . pack('V', $dos_time) . pack('V', $crc) . pack('V', $c_len) . pack('V', $unc_len) . pack('v', strlen($name)) . pack('v', 0) . pack('v', 0) . pack('v', 0) . pack('v', 0) . pack('V', 32) . pack('V', $offset) . $name;
        $central_dir .= $cd;
        $offset = strlen($zip_data);
    }

    $eod = "\x50\x4b\x05\x06\x00\x00\x00\x00" . pack('v', count($files)) . pack('v', count($files)) . pack('V', strlen($central_dir)) . pack('V', strlen($zip_data)) . "\x00\x00";
    return $zip_data . $central_dir . $eod;
}

$id = (int)($_GET['id'] ?? $_GET['service_id'] ?? $_GET['project_id'] ?? 0);
$slug = trim($_GET['slug'] ?? '');

if ($id <= 0 && empty($slug)) {
    header("Location: " . $base_url . "projects");
    exit;
}

try {
    if ($id > 0) {
        $stmt = $pdo->prepare("SELECT * FROM services WHERE id = ?");
        $stmt->execute([$id]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM services WHERE slug = ? OR title = ?");
        $stmt->execute([$slug, $slug]);
    }
    $service = $stmt->fetch();
} catch (PDOException $e) {
    header("Location: " . $base_url . "projects");
    exit;
}

if (!$service) {
    header("Location: " . $base_url . "projects");
    exit;
}

$id = (int)$service['id'];

// Check if item is Free Download
$is_free = (($service['pricing_type'] ?? '') === 'free') 
    || ((float)($service['original_price'] ?? 0) <= 0 && (float)($service['price'] ?? 0) <= 0);

// Free and Paid downloads both require user login
if (empty($current_user)) {
    header("Location: " . $base_url . "auth/login?redirect=" . urlencode("download?id=" . $id));
    exit;
}

if (!$is_free) {
    // If not free, verify user completed an order for this service
    $user_id = $current_user['id'] ?? ($_SESSION['user_id'] ?? 0);
    try {
        $check_stmt = $pdo->prepare("
            SELECT oi.id 
            FROM order_items oi 
            JOIN orders o ON oi.order_id = o.id 
            WHERE oi.service_id = ? AND o.user_id = ? AND o.order_status IN ('completed', 'approved')
            LIMIT 1
        ");
        $check_stmt->execute([$id, $user_id]);
        $purchased = $check_stmt->fetch();
    } catch (PDOException $e) {
        $purchased = false;
    }
    
    if (!$purchased) {
        $_SESSION['flash_error'] = "Please purchase this product or wait for order approval to download.";
        header("Location: " . $base_url . "project-detail?id=" . $id);
        exit;
    }
}

// Log download activity
log_activity('service', 'File Downloaded', "Product: {$service['title']} (ID: $id) - " . ($is_free ? 'Free' : 'Purchased'));

$file_path = str_replace('\\', '/', trim($service['file_path'] ?? ''));

// 1. If external URL, allow only validated http/https URLs
if (!empty($file_path) && (filter_var($file_path, FILTER_VALIDATE_URL) || preg_match('/^https?:\/\//i', $file_path))) {
    $safe_redirect = safe_http_url($file_path);
    if ($safe_redirect === null) {
        http_response_code(400);
        exit('Invalid download URL.');
    }
    header("Location: " . $safe_redirect);
    exit;
}

// 2. Candidate local file paths (confined strictly within uploads/)
$found_file = null;
if (!empty($file_path)) {
    $candidates = [
        $file_path,
        'uploads/projects/' . basename($file_path),
        'uploads/service/' . basename($file_path),
        'uploads/' . basename($file_path),
    ];
    foreach ($candidates as $candidate) {
        $resolved = resolve_upload_path($candidate);
        if ($resolved !== null) {
            $found_file = $resolved;
            break;
        }
    }
}

// Prepare official Dameosai CREDITS.txt content
$credits_content = "===================================================================\r\n";
$credits_content .= "                  DAMEOSAI DIGITAL ASSETS & SOFTWARE\r\n";
$credits_content .= "===================================================================\r\n\r\n";
$credits_content .= "Product: " . ($service['title'] ?? 'Software Project') . "\r\n";
$credits_content .= "Category: " . ($service['category'] ?? 'General') . "\r\n";
$credits_content .= "Website URL: https://dameosai.com\r\n";
$credits_content .= "Portal: " . $base_url . "\r\n";
$credits_content .= "Download Date: " . date('Y-m-d H:i:s') . "\r\n";
$credits_content .= "License Type: " . ($is_free ? 'Free Community License' : 'Commercial Developer License') . "\r\n";
$credits_content .= "Authorized User: " . ($current_user['name'] ?? 'User') . " (" . ($current_user['email'] ?? '') . ")\r\n\r\n";
$credits_content .= "CREDITS & USAGE GUIDELINES:\r\n";
$credits_content .= "1. This digital software asset is officially delivered by Dameosai (https://dameosai.com).\r\n";
$credits_content .= "2. You are granted permission to use, customize, and deploy this project\r\n";
$credits_content .= "   in compliance with your assigned licensing tier.\r\n";
$credits_content .= "3. Redistribution, re-licensing, or claiming uncredited ownership without\r\n";
$credits_content .= "   explicit authorization from Dameosai is strictly prohibited.\r\n";
$credits_content .= "4. For updates, custom software orders, documentation, and developer tools,\r\n";
$credits_content .= "   visit: https://dameosai.com or contact: support@dameosai.com\r\n\r\n";
$credits_content .= "===================================================================\r\n";
$credits_content .= "Thank you for building with Dameosai - Building Excellence in Tech.\r\n";
$credits_content .= "Official Website: https://dameosai.com\r\n";
$credits_content .= "===================================================================\r\n";

// 3. If file physically exists on disk, bundle it with CREDITS.txt and deliver
if ($found_file !== null && file_exists($found_file)) {
    $clean_title = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $service['title']);
    $download_name = ($clean_title ?: 'project_' . $id) . '.zip';
    $bundled = false;

    // Try creating a master ZIP bundle with project file + CREDITS.txt
    if (class_exists('ZipArchive')) {
        try {
            $tmp_bundle = @tempnam(sys_get_temp_dir(), 'dai_bnd_');
            if ($tmp_bundle) {
                $zip = new ZipArchive();
                if ($zip->open($tmp_bundle, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                    $zip->addFile($found_file, basename($found_file));
                    $zip->addFromString('CREDITS.txt', $credits_content);
                    $zip->close();
                    $bundled = true;

                    while (ob_get_level()) {
                        ob_end_clean();
                    }

                    header('Content-Description: File Transfer');
                    header('Content-Type: application/zip');
                    header('Content-Disposition: attachment; filename="' . $download_name . '"; filename*=UTF-8\'\'' . rawurlencode($download_name));
                    header('Content-Transfer-Encoding: binary');
                    header('Expires: 0');
                    header('Cache-Control: must-revalidate, post-check=0, pre-check=0, private');
                    header('Pragma: public');
                    header('Content-Length: ' . filesize($tmp_bundle));

                    $fp = fopen($tmp_bundle, 'rb');
                    if ($fp) {
                        while (!feof($fp)) {
                            echo fread($fp, 1048576);
                            flush();
                        }
                        fclose($fp);
                    } else {
                        readfile($tmp_bundle);
                    }
                    @unlink($tmp_bundle);
                    exit;
                }
            }
        } catch (\Throwable $tb) {}
    }

    // Pure-PHP bundle fallback
    if (!$bundled) {
        $file_contents = @file_get_contents($found_file);
        if ($file_contents !== false && strlen($file_contents) < 50000000) {
            $zip_binary = dameosai_generate_zip_package([
                basename($found_file) => $file_contents,
                'CREDITS.txt' => $credits_content
            ]);

            while (ob_get_level()) {
                ob_end_clean();
            }

            header('Content-Description: File Transfer');
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $download_name . '"; filename*=UTF-8\'\'' . rawurlencode($download_name));
            header('Content-Transfer-Encoding: binary');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0, private');
            header('Pragma: public');
            header('Content-Length: ' . strlen($zip_binary));
            echo $zip_binary;
            exit;
        } else {
            // Direct streaming fallback for very large files
            while (ob_get_level()) {
                ob_end_clean();
            }
            header('Content-Description: File Transfer');
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $download_name . '"; filename*=UTF-8\'\'' . rawurlencode($download_name));
            header('Content-Transfer-Encoding: binary');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0, private');
            header('Pragma: public');
            header('Content-Length: ' . filesize($found_file));
            readfile($found_file);
            exit;
        }
    }
}

// 4. Fallback for Free Download: Generate an instant ZIP starter/info package
if ($is_free) {
    $clean_title = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $service['title']);
    $download_name = ($clean_title ?: 'project_' . $id) . '_package.zip';

    $readme_content = "=====================================================\r\n";
    $readme_content .= " " . $service['title'] . "\r\n";
    $readme_content .= " Category: " . ($service['category'] ?? 'Software & Tools') . "\r\n";
    $readme_content .= " License: Free Download / Dameosai Community\r\n";
    $readme_content .= " Download Date: " . date('Y-m-d H:i:s') . "\r\n";
    $readme_content .= "=====================================================\r\n\r\n";
    
    $readme_content .= "ABOUT THIS PRODUCT:\r\n";
    $readme_content .= strip_tags($service['short_description'] ?? '') . "\r\n\r\n";
    
    if (!empty($service['full_description'])) {
        $readme_content .= "DETAILS & FEATURES:\r\n";
        $readme_content .= strip_tags(str_replace(['<br>', '<br/>', '</p>', '</li>'], "\r\n", $service['full_description'])) . "\r\n\r\n";
    }

    if (!empty($service['tech_stack'])) {
        $readme_content .= "TECHNOLOGY STACK:\r\n";
        $readme_content .= $service['tech_stack'] . "\r\n\r\n";
    }

    if (!empty($service['demo_link'])) {
        $readme_content .= "LIVE DEMO / PREVIEW LINK:\r\n";
        $readme_content .= $service['demo_link'] . "\r\n\r\n";
    }

    $readme_content .= "SUPPORT & UPDATES:\r\n";
    $readme_content .= "Website: " . $base_url . "\r\n";
    $readme_content .= "Email: support@dameosai.com\r\n";
    $readme_content .= "Thank you for using Dameosai!\r\n";

    $license_content = "Dameosai Free Digital Asset License\r\n\r\nPermission is granted to use and modify this resource for personal and commercial projects.\r\nProvided AS IS without warranty of any kind.\r\nVisit dameosai.com for documentation and support.\r\n";

    $package_files = [
        'README.txt' => $readme_content,
        'LICENSE.txt' => $license_content,
        'CREDITS.txt' => $credits_content,
    ];

    // If product image exists inside uploads/, embed it as preview
    if (!empty($service['image'])) {
        $img_candidate = resolve_upload_path((string)$service['image']);
        if ($img_candidate !== null) {
            $img_ext = pathinfo($img_candidate, PATHINFO_EXTENSION);
            $package_files['preview.' . ($img_ext ?: 'jpg')] = file_get_contents($img_candidate);
        }
    }

    while (ob_get_level()) {
        ob_end_clean();
    }

    // Try ZipArchive if loaded (standard in cPanel/Linux)
    if (class_exists('ZipArchive')) {
        try {
            $tmp_zip = @tempnam(sys_get_temp_dir(), 'dai_zip_');
            if ($tmp_zip) {
                $zip = new ZipArchive();
                if ($zip->open($tmp_zip, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                    foreach ($package_files as $p_name => $p_content) {
                        $zip->addFromString($p_name, $p_content);
                    }
                    $zip->close();

                    header('Content-Description: File Transfer');
                    header('Content-Type: application/zip');
                    header('Content-Disposition: attachment; filename="' . $download_name . '"; filename*=UTF-8\'\'' . rawurlencode($download_name));
                    header('Content-Transfer-Encoding: binary');
                    header('Expires: 0');
                    header('Cache-Control: must-revalidate, post-check=0, pre-check=0, private');
                    header('Pragma: public');
                    header('Content-Length: ' . filesize($tmp_zip));

                    $fp = fopen($tmp_zip, 'rb');
                    if ($fp) {
                        while (!feof($fp)) {
                            echo fread($fp, 1048576);
                            flush();
                        }
                        fclose($fp);
                    } else {
                        readfile($tmp_zip);
                    }
                    @unlink($tmp_zip);
                    exit;
                }
            }
        } catch (\Throwable $zip_err) {
            // Silently fall through to pure-PHP zip generator
        }
    }

    // Fallback pure-PHP zip
    $zip_binary = dameosai_generate_zip_package($package_files);

    header('Content-Description: File Transfer');
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $download_name . '"; filename*=UTF-8\'\'' . rawurlencode($download_name));
    header('Content-Transfer-Encoding: binary');
    header('Expires: 0');
    header('Cache-Control: must-revalidate, post-check=0, pre-check=0, private');
    header('Pragma: public');
    header('Content-Length: ' . strlen($zip_binary));
    echo $zip_binary;
    exit;
}

// 5. If not free and file missing
http_response_code(404);
die("Downloadable file is currently unavailable. Please contact Dameosai support.");
