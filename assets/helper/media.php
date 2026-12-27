<?php
/**
 * Dameosai - Private Uploads Media Proxy
 */
require_once dirname(__DIR__, 2) . '/db/config.php';

// 1. Validate requested path
$rel = trim(str_replace('\\', '/', (string)($_GET['path'] ?? '')));
if ($rel === '' || !str_starts_with($rel, 'uploads/') || str_contains($rel, '..') || str_contains($rel, "\0")) {
    http_response_code(400);
    exit('Invalid path.');
}

$parts = explode('/', $rel);
$subdir = strtolower($parts[1] ?? '');
if ($subdir === '' || count($parts) < 3) {
    http_response_code(404);
    exit('Not found.');
}

$public_image_dirs = ['logo', 'service', 'blog', 'projects', 'companies', 'team', 'avatars', 'internship', 'learning'];
$private_pii_dirs = ['invoices', 'resumes', 'screenshots', 'support'];

$is_public = in_array($subdir, $public_image_dirs, true);
$is_private = in_array($subdir, $private_pii_dirs, true);
if (!$is_public && !$is_private) {
    http_response_code(403);
    exit('Forbidden.');
}

$file = resolve_upload_path($rel, $subdir);
if ($file === null || !is_file($file)) {
    http_response_code(404);
    exit('Not found.');
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$safe_mime_map = [
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'webp' => 'image/webp',
    'gif'  => 'image/gif',
    'ico'  => 'image/x-icon',
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
];

if (!isset($safe_mime_map[$ext])) {
    http_response_code(403);
    exit('Forbidden file type.');
}

// 2. Enforce access control
if ($is_private) {
    $is_admin = !empty($current_user) && strtolower(trim((string)($current_user['role'] ?? ''))) === 'admin';
    $allowed = $is_admin;

    if (!$allowed && $subdir === 'invoices' && !empty($current_user) && preg_match('/^invoice_([A-Za-z0-9_-]+)\.pdf$/', basename($file), $m)) {
        try {
            $own_stmt = $pdo->prepare('SELECT user_id FROM orders WHERE order_no = ? LIMIT 1');
            $own_stmt->execute([$m[1]]);
            $owner_id = $own_stmt->fetchColumn();
            if ($owner_id !== false && (string)$owner_id === (string)$current_user['id']) {
                $allowed = true;
            }
        } catch (Throwable $e) {
            $allowed = false;
        }
    }

    if (!$allowed && $subdir === 'screenshots' && !empty($current_user)) {
        try {
            $shot_stmt = $pdo->prepare('SELECT user_id FROM orders WHERE screenshot_path = ? LIMIT 1');
            $shot_stmt->execute([$rel]);
            $owner_id = $shot_stmt->fetchColumn();
            if ($owner_id !== false && (string)$owner_id === (string)$current_user['id']) {
                $allowed = true;
            }
        } catch (Throwable $e) {
            $allowed = false;
        }
    }

    if (!$allowed) {
        http_response_code(empty($current_user) ? 401 : 403);
        exit('Access denied.');
    }

    header('Cache-Control: private, no-store, no-cache, must-revalidate');
    $disposition = ($subdir === 'screenshots' && in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true)) ? 'inline' : 'attachment';
    header('Content-Disposition: ' . $disposition . '; filename="' . basename($file) . '"');
} else {
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'gif', 'ico'], true)) {
        http_response_code(403);
        exit('Forbidden.');
    }
    header('Cache-Control: public, max-age=86400');
}

// 3. Stream file
header('X-Content-Type-Options: nosniff');
header('Content-Type: ' . $safe_mime_map[$ext]);
header('Content-Length: ' . filesize($file));
readfile($file);
exit;
