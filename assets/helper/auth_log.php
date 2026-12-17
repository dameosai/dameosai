<?php
/** Structured, redacted logging for authentication workflows. */

function auth_log_mask_email(string $value): string
{
    $value = trim($value);
    if (!filter_var($value, FILTER_VALIDATE_EMAIL)) {
        return $value;
    }

    [$local, $domain] = explode('@', $value, 2);
    return substr($local, 0, 1) . '***@' . $domain;
}

function auth_log_sanitize_value($value): string
{
    if (!is_scalar($value) && $value !== null) {
        return '[omitted]';
    }

    $value = (string)$value;
    $value = preg_replace('/\bBearer\s+[A-Za-z0-9._~+\/-]+=*/i', 'Bearer [REDACTED]', $value);
    $value = preg_replace(
        '/\b(access_token|refresh_token|id_token|client_secret|password|passwd|authorization|otp|verification_code|state|token|code)(\s*[:=]\s*)("[^"]*"|\'[^\']*\'|[^&\s,;]+)/i',
        '$1$2[REDACTED]',
        $value
    );
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/', ' ', $value);
    $value = trim($value);

    return strlen($value) > 1500 ? substr($value, 0, 1500) . '…[truncated]' : $value;
}

function log_auth_event(string $action, array $details = [], ?Throwable $exception = null): bool
{
    static $request_id = null;
    if ($request_id === null) {
        try {
            $request_id = bin2hex(random_bytes(8));
        } catch (Throwable $e) {
            $request_id = substr(hash('sha256', uniqid('', true)), 0, 16);
        }
    }

    $safe_details = [
        'Request ID' => $request_id,
        'Endpoint' => basename((string)(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) ?: 'auth')),
        'Method' => strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')),
        'User Agent' => substr(auth_log_sanitize_value($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 300),
    ];

    foreach ($details as $key => $value) {
        $key = (string)$key;
        if (preg_match('/password|secret|token|otp|verification.?code|authorization|cookie|session.?id|csrf|nonce/i', $key)) {
            $safe_details[$key] = '[REDACTED]';
            continue;
        }

        $safe_value = auth_log_sanitize_value($value);
        if (preg_match('/email|recipient|identity/i', $key)) {
            $safe_value = auth_log_mask_email($safe_value);
        }
        $safe_details[$key] = $safe_value;
    }

    if ($exception !== null) {
        $safe_details['Exception Class'] = get_class($exception);
        $safe_details['Exception Message'] = auth_log_sanitize_value($exception->getMessage());
        $safe_details['Exception Code'] = auth_log_sanitize_value($exception->getCode());
        $safe_details['Exception File'] = basename($exception->getFile());
        $safe_details['Exception Line'] = $exception->getLine();
    }

    return log_activity('auth', $action, $safe_details);
}

/** Capture otherwise-unhandled PHP fatal errors for auth endpoints. */
register_shutdown_function(static function (): void {
    $last_error = error_get_last();
    if (!$last_error || !in_array($last_error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        return;
    }

    log_auth_event('Authentication PHP Fatal Error', [
        'Severity' => $last_error['type'],
        'Message' => auth_log_sanitize_value($last_error['message'] ?? 'Unknown fatal error'),
        'File' => basename((string)($last_error['file'] ?? 'unknown')),
        'Line' => (int)($last_error['line'] ?? 0),
    ]);
});
