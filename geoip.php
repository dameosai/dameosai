<?php
/**
 * Dameosai - Same-Origin GeoIP Country Lookup API
 * Bypasses CORS policy restrictions and optimizes query rates via session caching
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// Check for reset parameter
if (isset($_GET['reset'])) {
    unset($_SESSION['country_code']);
}

// Check for debug parameter
$debug = isset($_GET['debug']);

// Detect client IP
$ip = '';
$detection_source = 'REMOTE_ADDR';

if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
    $detection_source = 'HTTP_CF_CONNECTING_IP';
} elseif (!empty($_SERVER['HTTP_X_REAL_IP'])) {
    $ip = $_SERVER['HTTP_X_REAL_IP'];
    $detection_source = 'HTTP_X_REAL_IP';
} elseif (!empty($_SERVER['HTTP_CLIENT_IP'])) {
    $ip = $_SERVER['HTTP_CLIENT_IP'];
    $detection_source = 'HTTP_CLIENT_IP';
} elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
    $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
    $ip = trim($ips[0]);
    $detection_source = 'HTTP_X_FORWARDED_FOR';
} else {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
}

// Clean up IP
$ip = trim(filter_var($ip, FILTER_VALIDATE_IP) ?: '');

// 1. Check for immediate proxy/server country headers (instant, highly reliable)
$country_code = '';
$country_source = '';

if (!empty($_SERVER['HTTP_CF_IPCOUNTRY'])) {
    $country_code = strtoupper($_SERVER['HTTP_CF_IPCOUNTRY']);
    $country_source = 'HTTP_CF_IPCOUNTRY';
} elseif (!empty($_SERVER['GEOIP_COUNTRY_CODE'])) {
    $country_code = strtoupper($_SERVER['GEOIP_COUNTRY_CODE']);
    $country_source = 'GEOIP_COUNTRY_CODE';
} elseif (!empty($_SERVER['HTTP_X_COUNTRY_CODE'])) {
    $country_code = strtoupper($_SERVER['HTTP_X_COUNTRY_CODE']);
    $country_source = 'HTTP_X_COUNTRY_CODE';
}

// 2. Perform Geolocation Lookup if headers are missing
$is_local = empty($ip) || $ip === '127.0.0.1' || $ip === '::1' || preg_match('/^(127\.|192\.168\.|10\.|172\.(1[6-9]|2[0-9]|3[0-1])\.)/', $ip);

$errors = [];

if (empty($country_code)) {
    if (isset($_SESSION['country_code']) && !empty($_SESSION['country_code']) && !$debug) {
        $country_code = $_SESSION['country_code'];
        $country_source = 'SESSION_CACHE';
    } else {
        // Try ipapi.co (HTTPS)
        try {
            $ctx = stream_context_create([
                'http' => [
                    'timeout' => 3,
                    'header' => "User-Agent: DameosaiGeoIP/1.0\r\n"
                ]
            ]);
            $url = $is_local ? "https://ipapi.co/json/" : "https://ipapi.co/{$ip}/json/";
            $response = @file_get_contents($url, false, $ctx);
            if ($response) {
                $data = json_decode($response, true);
                if (isset($data['country_code']) && !empty($data['country_code'])) {
                    $country_code = strtoupper($data['country_code']);
                    $country_source = 'ipapi.co';
                } elseif (isset($data['reason'])) {
                    $errors[] = "ipapi.co error: " . $data['reason'];
                }
            } else {
                $errors[] = "ipapi.co request failed or timed out.";
            }
        } catch (Exception $e) {
            $errors[] = "ipapi.co exception: " . $e->getMessage();
        }

        // Fallback to ip-api.com if empty
        if (empty($country_code)) {
            try {
                $ctx = stream_context_create([
                    'http' => [
                        'timeout' => 3,
                        'header' => "User-Agent: DameosaiGeoIP/1.0\r\n"
                    ]
                ]);
                $url = $is_local ? "http://ip-api.com/json/" : "http://ip-api.com/json/{$ip}";
                $response = @file_get_contents($url, false, $ctx);
                if ($response) {
                    $data = json_decode($response, true);
                    if (isset($data['countryCode']) && !empty($data['countryCode'])) {
                        $country_code = strtoupper($data['countryCode']);
                        $country_source = 'ip-api.com';
                    } elseif (isset($data['message'])) {
                        $errors[] = "ip-api.com error: " . $data['message'];
                    }
                } else {
                    $errors[] = "ip-api.com request failed or timed out.";
                }
            } catch (Exception $e) {
                $errors[] = "ip-api.com exception: " . $e->getMessage();
            }
        }
    }
}

// Save to session cache if lookup succeeded and it's not a temporary error
$fallback = false;
if (!empty($country_code)) {
    $_SESSION['country_code'] = $country_code;
} else {
    // If everything failed, default to 'US' for production fallback but don't cache it
    $country_code = 'US';
    $country_source = 'DEFAULT_FALLBACK';
    $fallback = true;
}

if ($debug) {
    echo json_encode([
        'debug' => true,
        'detected_ip' => $ip,
        'detection_source' => $detection_source,
        'is_local' => $is_local,
        'country_code' => $country_code,
        'country_source' => $country_source,
        'cf_country' => $_SERVER['HTTP_CF_IPCOUNTRY'] ?? 'NOT_SET',
        'geoip_country' => $_SERVER['GEOIP_COUNTRY_CODE'] ?? 'NOT_SET',
        'x_country' => $_SERVER['HTTP_X_COUNTRY_CODE'] ?? 'NOT_SET',
        'errors' => $errors,
        'raw_server' => [
            'HTTP_CF_CONNECTING_IP' => $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null,
            'HTTP_X_REAL_IP' => $_SERVER['HTTP_X_REAL_IP'] ?? null,
            'HTTP_X_FORWARDED_FOR' => $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
            'REMOTE_ADDR' => $_SERVER['REMOTE_ADDR'] ?? null,
        ]
    ]);
} else {
    echo json_encode([
        'country_code' => $country_code,
        'fallback' => $fallback
    ]);
}
