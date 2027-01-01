<?php
declare(strict_types=1);
/**
 * Dameosai - User Profile Panel (Synchronized with auth_db().users)
 */
require_once dirname(__DIR__) . '/assets/helper/helper.php';
require_login();

$page_title      = 'My Profile';
$error_message   = (string) ($_SESSION['flash_profile_error'] ?? '');
$success_message = (string) ($_SESSION['flash_profile_success'] ?? '');
unset($_SESSION['flash_profile_error'], $_SESSION['flash_profile_success']);

$base_url = app_base_url();
$userId   = (string) ($current_user['id'] ?? '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    if (function_exists('dameos_post_exceeded_limit') && dameos_post_exceeded_limit()) {
        $_SESSION['flash_profile_error'] = 'The selected image exceeds the server upload size limit. Please choose a smaller image.';
    } elseif (!isset($_POST['csrf_token']) || !verify_csrf_token($_POST['csrf_token'])) {
        $_SESSION['flash_profile_error'] = 'Security token check failed. Please refresh and try again.';
    } else {
        $res = dameos_profile_update($userId, $_POST, $_FILES['avatar_image'] ?? null);
        if ($res['ok']) {
            if (is_array($res['user'])) {
                $current_user = array_merge($current_user, $res['user']);
            }
            if (function_exists('log_activity')) {
                log_activity('auth', 'Profile Updated', "User ID: {$userId}");
            }
            $_SESSION['flash_profile_success'] = $res['success'];
        } else {
            $_SESSION['flash_profile_error'] = $res['error'];
        }
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Location: ' . $base_url . 'profile/profile', true, 303);
    exit;
}

$profile_user = dameos_profile_load_user($userId) ?? $current_user;
$current_user = array_merge($current_user, $profile_user);

$address_page_value = filter_var($_GET['addresses_page'] ?? 1, FILTER_VALIDATE_INT);
$addresses_page     = max(1, $address_page_value === false ? 1 : (int) $address_page_value);
$address_page_size  = 5;
$address_offset     = ($addresses_page - 1) * $address_page_size;
$saved_addresses    = [];
$addresses_total    = 0;
$address_pages      = 1;

try {
    $address_count_stmt = auth_db()->prepare('SELECT COUNT(*) FROM addresses WHERE user_id = ?');
    $address_count_stmt->execute([$userId]);
    $addresses_total = (int) $address_count_stmt->fetchColumn();
    $address_pages   = max(1, (int) ceil($addresses_total / $address_page_size));
    $addresses_page  = min($addresses_page, $address_pages);
    $address_offset  = ($addresses_page - 1) * $address_page_size;
    $address_stmt    = auth_db()->prepare("SELECT id, address_type, name, street, city, state, country, created_at FROM addresses WHERE user_id = ? ORDER BY id DESC LIMIT $address_page_size OFFSET $address_offset");
    $address_stmt->execute([$userId]);
    $saved_addresses = $address_stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $saved_addresses = [];
}

include dirname(__DIR__) . '/assets/php/header.php';
?>

<main id="main-content" class="site-page-content">
<section data-aos="fade-up" class="relative sky-hero-bg px-4 pb-12 pt-16 text-center sm:pb-14 sm:pt-20 font-text">
    <div class="mx-auto max-w-4xl space-y-4">
        <span class="home-eyebrow">Control Panel</span>
        <h1 class="home-hero-title font-display font-extrabold text-4xl text-[#0a0a0a] tracking-apple-tight sm:text-5xl">
            My Account Profile
        </h1>
        <span class="mx-auto block h-1 w-16 rounded-full bg-[#0066ff]" aria-hidden="true"></span>
    </div>
</section>

<section data-aos="fade-up" class="home-section bg-[#f8fafc] font-text">
    <div class="w-full max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-8 items-start">

            <!-- Sidebar Navigation Links for Profile/Settings -->
            <div class="lg:col-span-3 bg-white border border-slate-200/80 p-5 sm:p-6 rounded-[18px] shadow-sm space-y-2">
                <a href="<?php echo h($base_url); ?>profile" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-semibold bg-[#0066ff] text-white shadow-md shadow-[#0066ff]/20">
                    <span class="iconify text-lg" data-icon="solar:user-bold"></span> Profile Details
                </a>
                <a href="<?php echo h($base_url); ?>setting" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-[#0a0a0a] transition-colors">
                    <span class="iconify text-lg" data-icon="solar:settings-bold"></span> Preferences Settings
                </a>
                <a href="<?php echo h($base_url); ?>track-order" class="flex items-center gap-3 px-4 py-2.5 rounded-xl text-sm font-medium text-slate-600 hover:bg-slate-50 hover:text-[#0a0a0a] transition-colors">
                    <span class="iconify text-lg" data-icon="solar:clipboard-list-bold"></span> Track Order
                </a>
            </div>

            <!-- Unified Synchronized Profile Component -->
            <div class="lg:col-span-9 space-y-6">
                <?php echo dameos_render_profile_card($profile_user, [
                    'csrf_token'      => generate_csrf_token(),
                    'csrf_name'       => 'csrf_token',
                    'action'          => $base_url . 'profile/profile',
                    'eyebrow'         => 'Account Profile',
                    'heading'         => 'Personal Information',
                    'subtitle'        => 'Your profile details and photo stay synchronized across Dameosai, Admin, and LMS.',
                    'error_message'   => $error_message,
                    'success_message' => $success_message,
                ]); ?>

                <!-- Saved Addresses Card -->
                <div class="bg-white border border-slate-200/80 p-6 sm:p-8 rounded-[18px] shadow-sm space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h3 class="font-display font-bold text-xl text-[#0a0a0a]">Saved Addresses</h3>
                            <p class="mt-1 text-xs text-slate-500">Shipping and billing addresses saved during checkout.</p>
                        </div>
                        <a href="<?php echo h($base_url); ?>checkout" class="text-xs font-semibold text-[#0066ff] hover:underline">Manage at checkout</a>
                    </div>
                    <?php if ($saved_addresses): ?>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                            <?php foreach ($saved_addresses as $address): ?>
                                <article class="rounded-xl border border-slate-200 bg-slate-50/60 p-4">
                                    <div class="flex justify-between gap-3">
                                        <strong class="text-xs text-[#0a0a0a]"><?php echo h((string) ($address['name'] ?? '')); ?></strong>
                                        <span class="rounded-full bg-[#0066ff]/10 px-2.5 py-1 text-[9px] font-semibold uppercase text-[#0066ff]"><?php echo h((string) ($address['address_type'] ?? '')); ?></span>
                                    </div>
                                    <p class="mt-2 text-xs leading-relaxed text-slate-600">
                                        <?php echo h((string) ($address['street'] ?? '')); ?><br>
                                        <?php echo h((string) ($address['city'] ?? '')); ?><?php echo !empty($address['state']) ? ', ' . h((string) $address['state']) : ''; ?><?php echo !empty($address['country']) ? ', ' . h((string) $address['country']) : ''; ?>
                                    </p>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="rounded-xl border border-dashed border-slate-300 p-4 text-xs text-slate-500">No saved addresses yet. Address details are saved after checkout.</p>
                    <?php endif; ?>
                    <?php if ($address_pages > 1): ?>
                        <nav aria-label="Saved address pagination" class="flex items-center justify-between border-t border-slate-100 pt-3 text-xs">
                            <span class="text-slate-500">Showing <?php echo $address_offset + 1; ?>–<?php echo min($addresses_total, $address_offset + count($saved_addresses)); ?> of <?php echo $addresses_total; ?></span>
                            <span class="flex gap-2">
                                <?php if ($addresses_page > 1): ?><a class="text-[#0066ff]" href="?addresses_page=<?php echo $addresses_page - 1; ?>">Previous</a><?php endif; ?>
                                <?php if ($addresses_page < $address_pages): ?><a class="text-[#0066ff]" href="?addresses_page=<?php echo $addresses_page + 1; ?>">Next</a><?php endif; ?>
                            </span>
                        </nav>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</section>
</main>

<?php include dirname(__DIR__) . '/assets/php/footer.php'; ?>
