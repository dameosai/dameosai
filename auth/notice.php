<?php
/** Shared, escaped notification rendering for authentication pages. */
function consume_auth_notice(): array
{
    $notice = [
        'message' => (string)($_SESSION['toast_message'] ?? ''),
        'type' => (string)($_SESSION['toast_type'] ?? 'success'),
    ];
    unset($_SESSION['toast_message'], $_SESSION['toast_type']);
    return $notice;
}

function render_auth_notice(string $message, string $type = 'error', string $id = 'auth-notice'): void
{
    if ($message === '') {
        return;
    }

    $styles = [
        'error' => ['danger', 'solar:danger-triangle-bold', 'alert'],
        'warning' => ['warning', 'solar:shield-warning-bold', 'alert'],
        'info' => ['info', 'solar:info-circle-bold', 'status'],
        'success' => ['success', 'solar:check-circle-bold', 'status'],
    ];
    [$tone, $icon, $role] = $styles[$type] ?? $styles['info'];
    ?>
    <div id="<?php echo h($id); ?>" class="auth-notice auth-notice-<?php echo h($tone); ?>" role="<?php echo h($role); ?>" aria-live="<?php echo $role === 'alert' ? 'assertive' : 'polite'; ?>">
        <span class="iconify auth-notice-icon" data-icon="<?php echo h($icon); ?>" aria-hidden="true"></span>
        <p><?php echo h($message); ?></p>
    </div>
    <?php
}
