<?php
/**
 * Dameosai - Projects Marketplace Catalog & API Endpoints
 */
require_once 'db/config.php';

// =======================================================
// AJAX / API REQUEST HANDLERS
// =======================================================
if (isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] === 'XMLHttpRequest')) {
    header('Content-Type: application/json');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    $action = $_REQUEST['action'] ?? '';
    
    switch ($action) {
        case 'get_catalog':
            try {
                $stmt = $pdo->query("SELECT id, title, price, category, image, short_description, tech_stack, featured, best_seller, original_price, discounted_price, discount_end_time, pricing_type, file_path FROM services ORDER BY id DESC");
                $catalog = $stmt->fetchAll();
                
                // Dynamically resolve prices based on current time
                $now = time();
                foreach ($catalog as &$item) {
                    $item['pricing_type'] = $item['pricing_type'] ?? 'pricing';
                    $item['original_price'] = (float)($item['original_price'] ?? 0.0);
                    $item['discounted_price'] = (float)($item['discounted_price'] ?? 0.0);
                    
                    if ($item['pricing_type'] === 'free') {
                        $item['price'] = 0.0;
                        $item['original_price'] = 0.0;
                        $item['discounted_price'] = 0.0;
                        continue;
                    }

                    if ($item['original_price'] <= 0) {
                        $item['original_price'] = (float)$item['price'];
                    }
                    
                    $active_price = $item['original_price'];
                    if ($item['discounted_price'] > 0 && !empty($item['discount_end_time'])) {
                        $end_time = strtotime($item['discount_end_time']);
                        if ($end_time > $now) {
                            $active_price = $item['discounted_price'];
                        }
                    }
                    $item['price'] = $active_price;
                }
                unset($item);
                
                echo json_encode(['success' => true, 'catalog' => $catalog]);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Database query error.']);
            }
            exit;
            
        case 'get_details':
            $id = (int)($_GET['id'] ?? 0);
            try {
                $stmt = $pdo->prepare("SELECT * FROM services WHERE id = ?");
                $stmt->execute([$id]);
                $service = $stmt->fetch();
                
                if ($service) {
                    $service['original_price'] = (float)($service['original_price'] ?? 0.0);
                    $service['discounted_price'] = (float)($service['discounted_price'] ?? 0.0);
                    
                    if ($service['original_price'] <= 0) {
                        $service['original_price'] = (float)$service['price'];
                    }
                    
                    $active_price = $service['original_price'];
                    if ($service['discounted_price'] > 0 && !empty($service['discount_end_time'])) {
                        $end_time = strtotime($service['discount_end_time']);
                        if ($end_time > time()) {
                            $active_price = $service['discounted_price'];
                        }
                    }
                    $service['price'] = $active_price;
                    
                    $is_fav = false;
                    if ($current_user) {
                        $fav_stmt = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND service_id = ?");
                        $fav_stmt->execute([$current_user['id'], $id]);
                        $is_fav = (bool)$fav_stmt->fetch();
                    }
                    echo json_encode(['success' => true, 'service' => $service, 'is_favorite' => $is_fav]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Service not found.']);
                }
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Database error.']);
            }
            exit;
            
        case 'fav_toggle':
            if (!$current_user) {
                echo json_encode(['success' => false, 'message' => 'Please log in to manage favorites.']);
                exit;
            }
            $service_id = (int)($_POST['service_id'] ?? 0);
            try {
                // Check if exists
                $stmt = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND service_id = ?");
                $stmt->execute([$current_user['id'], $service_id]);
                $fav = $stmt->fetch();
                
                $is_fav = false;
                if ($fav) {
                    // Delete
                    $del_stmt = $pdo->prepare("DELETE FROM favorites WHERE id = ?");
                    $del_stmt->execute([$fav['id']]);
                } else {
                    // Insert
                    $ins_stmt = $pdo->prepare("INSERT INTO favorites (user_id, service_id) VALUES (?, ?)");
                    $ins_stmt->execute([$current_user['id'], $service_id]);
                    $is_fav = true;
                }
                
                // Fetch updated favorites
                $fav_list_stmt = $pdo->prepare("SELECT f.service_id, s.title, s.price, s.image FROM favorites f JOIN services s ON f.service_id = s.id WHERE f.user_id = ?");
                $fav_list_stmt->execute([$current_user['id']]);
                $favorites = $fav_list_stmt->fetchAll();
                
                echo json_encode([
                    'success' => true,
                    'message' => $is_fav ? 'Added to favorites!' : 'Removed from favorites',
                    'is_favorite' => $is_fav,
                    'favorites' => $favorites
                ]);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Database error.']);
            }
            exit;
            
        case 'fav_sync':
            if (!$current_user) {
                echo json_encode(['success' => false, 'message' => 'User not logged in.']);
                exit;
            }
            $wishlist_json = $_POST['wishlist_json'] ?? '[]';
            $ids = json_decode($wishlist_json, true);
            if (is_array($ids)) {
                try {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare("INSERT IGNORE INTO favorites (user_id, service_id) VALUES (?, ?)");
                    foreach ($ids as $id) {
                        $stmt->execute([$current_user['id'], (int)$id]);
                    }
                    $pdo->commit();
                    
                    // Fetch updated favorites
                    $fav_list_stmt = $pdo->prepare("SELECT f.service_id, s.title, s.price, s.image FROM favorites f JOIN services s ON f.service_id = s.id WHERE f.user_id = ?");
                    $fav_list_stmt->execute([$current_user['id']]);
                    $favorites = $fav_list_stmt->fetchAll();
                    
                    echo json_encode(['success' => true, 'favorites' => $favorites]);
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    echo json_encode(['success' => false, 'message' => 'Sync failed.']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Invalid parameters format.']);
            }
            exit;
            
        case 'get_favorites':
            if (!$current_user) {
                echo json_encode(['success' => false, 'message' => 'User not logged in.']);
                exit;
            }
            try {
                $fav_list_stmt = $pdo->prepare("SELECT f.service_id, s.title, s.price, s.image FROM favorites f JOIN services s ON f.service_id = s.id WHERE f.user_id = ?");
                $fav_list_stmt->execute([$current_user['id']]);
                $favorites = $fav_list_stmt->fetchAll();
                echo json_encode(['success' => true, 'favorites' => $favorites]);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'Failed to retrieve favorites.']);
            }
            exit;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action endpoint.']);
            exit;
    }
}

// =======================================================
// RENDER HTML PAGE
// =======================================================
$page_title = "Source Code Marketplace";
include 'assets/php/header.php';

// Fetch all catalog services for instant server-side initial render
$server_catalog = [];
$db_categories = [];
$db_stacks = [];
if (isset($pdo)) {
    try {
        $stmt = $pdo->query("SELECT * FROM services ORDER BY id DESC");
        $server_catalog = $stmt->fetchAll();
        $db_categories = get_project_categories($pdo);
        $db_stacks = get_project_stacks($pdo);
    } catch (PDOException $e) {
        $server_catalog = [];
    }
}
?>

<!-- Catalog Title Banner (Parchment Tile) -->
<section class="py-20 bg-[#f5f5f7] dark:bg-[#1d1d1f] text-center border-b border-[#e0e0e0] dark:border-[#333333]">
    <div class="max-w-4xl mx-auto px-4 space-y-4">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Premium Code Shop</span>
        <h1 class="font-display font-semibold text-4xl sm:text-5xl text-[#1d1d1f] dark:text-white tracking-apple-tight leading-tight mt-6">
            Source Code Marketplace
        </h1>
        <p class="text-sm sm:text-base text-[#7a7a7a] dark:text-[#cccccc] max-w-2xl mx-auto leading-relaxed font-normal">
            Acquire developer licenses for premium SaaS templates, backend integrations, and mobile app code. Filter by category or stack to kickstart your next application.
        </p>
    </div>
</section>

<!-- Main Catalog Layout Section -->
<section class="py-16 bg-white dark:bg-[#1d1d1f] font-text">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        
        <!-- Search and Sort controls bar -->
        <div class="flex flex-col md:flex-row gap-4 justify-between items-stretch md:items-center mb-8">
            <!-- Search input -->
            <div class="relative flex-grow max-w-md">
                <span class="iconify text-[#7a7a7a] text-lg absolute left-4 top-3.5" data-icon="solar:magnifer-linear"></span>
                <input type="text" id="search-product" class="w-full pl-11 pr-4 py-3 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-sm outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors" placeholder="Search templates, features, stack...">
            </div>

            <!-- Sort dropdown and mobile filters trigger -->
            <div class="flex gap-3 justify-end">
                <button class="md:hidden flex items-center justify-center gap-2 border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] px-5 py-3 rounded-full text-sm font-medium hover:bg-[#fafafc] dark:hover:bg-[#2a2a2c] text-[#1d1d1f] dark:text-white transition-all shrink-0 active-scale" onclick="toggleMobileFilters()">
                    <span class="iconify" data-icon="solar:filter-linear"></span> Filters
                </button>
                <select id="sort-products" class="px-5 py-3 rounded-full border border-[#e0e0e0] dark:border-[#333333] bg-[#fafafc] dark:bg-[#2a2a2c] text-[#1d1d1f] dark:text-white text-sm outline-none focus:border-[#0066cc] dark:focus:border-[#2997ff] transition-colors cursor-pointer w-48 sm:w-56 active-scale">
                    <option value="best-selling">Best Selling</option>
                    <option value="price-low">Price: Low to High</option>
                    <option value="price-high">Price: High to Low</option>
                    <option value="rating">Top Rated</option>
                </select>
            </div>
        </div>

        <!-- Sidebar filters + Catalog catalog grids -->
        <div class="flex flex-col lg:flex-row gap-8">
            
            <!-- Side Panel Filter Options -->
            <aside class="w-full lg:w-64 bg-[#fafafc] dark:bg-[#2a2a2c]/20 border border-[#e0e0e0] dark:border-[#333333] p-6 rounded-[18px] h-fit space-y-6 hidden md:block shrink-0" id="catalog-sidebar">
                <!-- Close Button (for Mobile screen floaters) -->
                <div class="flex justify-between items-center md:hidden mb-4">
                    <h3 class="font-display font-semibold text-base text-[#1d1d1f] dark:text-white">Filters</h3>
                    <button onclick="toggleMobileFilters()" class="text-xl text-[#7a7a7a] hover:text-red-550 transition-colors"><span class="iconify" data-icon="material-symbols:close"></span></button>
                </div>

                <!-- Categories filter -->
                <div class="border-b border-[#e0e0e0] dark:border-[#333333] pb-5 space-y-3">
                    <h4 class="font-display font-semibold text-xs uppercase tracking-wider text-[#7a7a7a] mb-2">Project Types</h4>
                    <?php if (!empty($db_categories)): ?>
                        <?php foreach ($db_categories as $cat): ?>
                            <label class="flex items-center gap-3 text-sm text-[#1d1d1f] dark:text-[#f5f5f7] cursor-pointer select-none">
                                <input type="checkbox" value="<?php echo h($cat['slug']); ?>" class="filter-category-chk w-4 h-4 rounded text-[#0066cc] accent-[#0066cc] border-[#e0e0e0] dark:border-[#333333]">
                                <?php echo h($cat['name']); ?>
                            </label>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <label class="flex items-center gap-3 text-sm text-[#1d1d1f] dark:text-[#f5f5f7] cursor-pointer select-none">
                            <input type="checkbox" value="fullstack" class="filter-category-chk w-4 h-4 rounded text-[#0066cc] accent-[#0066cc] border-[#e0e0e0] dark:border-[#333333]">
                            Full-Stack SaaS
                        </label>
                        <label class="flex items-center gap-3 text-sm text-[#1d1d1f] dark:text-[#f5f5f7] cursor-pointer select-none">
                            <input type="checkbox" value="web-templates" class="filter-category-chk w-4 h-4 rounded text-[#0066cc] accent-[#0066cc] border-[#e0e0e0] dark:border-[#333333]">
                            Web Templates
                        </label>
                        <label class="flex items-center gap-3 text-sm text-[#1d1d1f] dark:text-[#f5f5f7] cursor-pointer select-none">
                            <input type="checkbox" value="mobile" class="filter-category-chk w-4 h-4 rounded text-[#0066cc] accent-[#0066cc] border-[#e0e0e0] dark:border-[#333333]">
                            Mobile Apps
                        </label>
                        <label class="flex items-center gap-3 text-sm text-[#1d1d1f] dark:text-[#f5f5f7] cursor-pointer select-none">
                            <input type="checkbox" value="scripts" class="filter-category-chk w-4 h-4 rounded text-[#0066cc] accent-[#0066cc] border-[#e0e0e0] dark:border-[#333333]">
                            Backend Scripts
                        </label>
                    <?php endif; ?>
                </div>

                <!-- Stacks filter -->
                <div class="border-b border-[#e0e0e0] dark:border-[#333333] pb-5 space-y-3">
                    <h4 class="font-display font-semibold text-xs uppercase tracking-wider text-[#7a7a7a] mb-2">Tech Stack</h4>
                    <?php if (!empty($db_stacks)): ?>
                        <?php foreach ($db_stacks as $stk): ?>
                            <label class="flex items-center gap-3 text-sm text-[#1d1d1f] dark:text-[#f5f5f7] cursor-pointer select-none">
                                <input type="checkbox" value="<?php echo h($stk['slug']); ?>" data-name="<?php echo h($stk['name']); ?>" class="filter-stack-chk w-4 h-4 rounded text-[#0066cc] accent-[#0066cc] border-[#e0e0e0] dark:border-[#333333]">
                                <?php echo h($stk['name']); ?>
                            </label>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <label class="flex items-center gap-3 text-sm text-[#1d1d1f] dark:text-[#f5f5f7] cursor-pointer select-none">
                            <input type="checkbox" value="laravel" class="filter-stack-chk w-4 h-4 rounded text-[#0066cc] accent-[#0066cc] border-[#e0e0e0] dark:border-[#333333]">
                            PHP / Laravel
                        </label>
                        <label class="flex items-center gap-3 text-sm text-[#1d1d1f] dark:text-[#f5f5f7] cursor-pointer select-none">
                            <input type="checkbox" value="nextjs" class="filter-stack-chk w-4 h-4 rounded text-[#0066cc] accent-[#0066cc] border-[#e0e0e0] dark:border-[#333333]">
                            Next.js / Node
                        </label>
                        <label class="flex items-center gap-3 text-sm text-[#1d1d1f] dark:text-[#f5f5f7] cursor-pointer select-none">
                            <input type="checkbox" value="flutter" class="filter-stack-chk w-4 h-4 rounded text-[#0066cc] accent-[#0066cc] border-[#e0e0e0] dark:border-[#333333]">
                            Flutter Mobile
                        </label>
                        <label class="flex items-center gap-3 text-sm text-[#1d1d1f] dark:text-[#f5f5f7] cursor-pointer select-none">
                            <input type="checkbox" value="react-html" class="filter-stack-chk w-4 h-4 rounded text-[#0066cc] accent-[#0066cc] border-[#e0e0e0] dark:border-[#333333]">
                            React / HTML
                        </label>
                    <?php endif; ?>
                </div>

                <!-- Price slider -->
                <div class="pb-2 space-y-3">
                    <h4 class="font-display font-semibold text-xs uppercase tracking-wider text-[#7a7a7a] mb-2">Max License Budget</h4>
                    <input type="range" id="filter-price-slider" min="2000" max="10000" value="10000" class="w-full h-1 bg-[#e0e0e0] dark:bg-[#333333] rounded-lg appearance-none cursor-pointer accent-[#0066cc]">
                    <div class="flex justify-between items-center text-xs text-[#7a7a7a]">
                        <span>Rs. 2,000</span>
                        <strong class="font-semibold text-[#1d1d1f] dark:text-white text-sm" id="filter-price-value">Rs. 10,000</strong>
                    </div>
                </div>
            </aside>

            <!-- Catalogue grid loader -->
            <main class="flex-grow grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6 h-fit" id="product-catalog-grid">
                <?php if (!empty($server_catalog)): ?>
                    <?php foreach ($server_catalog as $item):
                        $is_free = (($item['pricing_type'] ?? '') === 'free') || ((float)($item['original_price'] ?? 0) <= 0 && (float)($item['price'] ?? 0) <= 0);
                        $is_discounted = false;
                        if (!$is_free && !empty($item['discounted_price']) && (float)$item['discounted_price'] > 0 && !empty($item['original_price']) && (float)$item['original_price'] > 0 && !empty($item['discount_end_time'])) {
                            $end_time = strtotime($item['discount_end_time']);
                            if ($end_time > time()) {
                                $is_discounted = true;
                            }
                        }
                    ?>
                        <div class="bg-white dark:bg-[#272729] border border-[#e0e0e0] dark:border-[#333333] rounded-[18px] overflow-hidden flex flex-col h-full group p-6 hover:shadow-md hover:border-slate-350 dark:hover:border-[#444] transition-all duration-300 shadow-sm" data-id="<?php echo $item['id']; ?>">
                            <div class="relative aspect-square bg-[#f5f5f7] dark:bg-[#2a2a2c] rounded-[12px] overflow-hidden shrink-0 flex items-center justify-center p-4 cursor-pointer" onclick="window.location.href='<?php echo $base_url; ?>projects/<?php echo slugify($item['title']); ?>'">
                                <img src="<?php echo $base_url . h($item['image']); ?>" alt="<?php echo h($item['title']); ?>" class="max-h-full max-w-full object-contain group-hover:scale-102 transition-transform duration-500 shadow-apple-product rounded-[12px]">
                                <div class="absolute top-2 left-2 flex flex-col gap-1">
                                    <?php if (!empty($item['featured'])): ?>
                                        <span class="bg-[#0066cc] text-white text-[9px] font-bold px-2 py-0.5 rounded-full">Featured</span>
                                    <?php endif; ?>
                                    <?php if (!empty($item['best_seller'])): ?>
                                        <span class="bg-[#f5f5f7] text-[#1d1d1f] border border-[#e0e0e0] dark:bg-[#3a3a3c] dark:text-[#f5f5f7] dark:border-none text-[9px] font-bold px-2 py-0.5 rounded-full">Best Seller</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($is_discounted): ?>
                                    <div class="absolute bottom-2 left-2 right-2 bg-indigo-600/90 backdrop-blur-xs text-white py-1.5 px-2.5 text-[9px] font-bold rounded-lg flex items-center justify-between tracking-wide shadow-sm z-10">
                                        <span class="flex items-center gap-0.5"><span class="iconify text-[10px] text-yellow-300 animate-bounce" data-icon="solar:fire-bold"></span>Promo Offer</span>
                                        <span class="font-mono countdown-timer text-yellow-250 font-bold" data-endtime="<?php echo date('Y-m-d\TH:i:s', strtotime($item['discount_end_time'])); ?>">Loading...</span>
                                    </div>
                                <?php endif; ?>
                                <button class="absolute top-2 right-2 w-7 h-7 rounded-full bg-white dark:bg-[#272729] border border-[#e0e0e0] dark:border-[#333333] hover:text-[#0066cc] transition-colors flex items-center justify-center text-[#7a7a7a] shadow-sm product-wishlist-btn z-10" data-id="<?php echo $item['id']; ?>" onclick="toggleWishlist('<?php echo $item['id']; ?>'); event.stopPropagation();">
                                    <span class="iconify text-sm" data-icon="ph:heart-bold"></span>
                                </button>
                            </div>
                            <div class="flex flex-col flex-grow pt-4 font-text">
                                <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mb-1"><?php echo h($item['category']); ?></span>
                                <h4 class="font-display font-semibold text-[17px] text-[#1d1d1f] dark:text-white leading-snug hover:text-[#0066cc] dark:hover:text-[#2997ff] cursor-pointer flex-grow" onclick="window.location.href='<?php echo $base_url; ?>projects/<?php echo slugify($item['title']); ?>'"><?php echo h($item['title']); ?></h4>
                                <p class="text-xs text-[#7a7a7a] line-clamp-2 mt-2 leading-relaxed font-normal"><?php echo h($item['short_description']); ?></p>
                                <?php if (!empty($item['tech_stack'])): ?>
                                    <div class="flex flex-wrap gap-1 mt-2.5 overflow-hidden">
                                        <?php foreach (explode(',', $item['tech_stack']) as $t): $t = trim($t); if ($t): ?>
                                            <span class="inline-block px-2.5 py-0.5 rounded-full bg-[#f5f5f7] dark:bg-[#3a3a3c] text-[10px] font-medium text-[#333333] dark:text-[#f5f5f7] border border-[#e0e0e0]/70 dark:border-none shrink-0"><?php echo h($t); ?></span>
                                        <?php endif; endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <div class="flex justify-between items-center mt-5 pt-3 border-t border-[#e0e0e0] dark:border-[#333333]/30 shrink-0">
                                    <?php if ($is_free): ?>
                                        <span class="text-[15px] font-bold text-emerald-600 dark:text-emerald-400">Free Download</span>
                                        <a href="<?php echo $base_url; ?>download?id=<?php echo $item['id']; ?>" download="<?php echo slugify($item['title']); ?>.zip" class="h-8 px-3 rounded-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-all flex items-center gap-1.5 active-scale shadow-sm" title="Free Download" onclick="return handleFreeDownloadClick(event, '<?php echo $item['id']; ?>', '<?php echo $base_url; ?>download?id=<?php echo $item['id']; ?>');">
                                            <svg class="w-3.5 h-3.5 shrink-0 inline-block fill-current" viewBox="0 0 24 24"><path fill-rule="evenodd" d="M2 12C2 7.28595 2 4.92893 3.46447 3.46447C4.92893 2 7.28595 2 12 2C16.714 2 19.0711 2 20.5355 3.46447C22 4.92893 22 7.28595 22 12C22 16.714 22 19.0711 20.5355 20.5355C19.0711 22 16.714 22 12 22C7.28595 22 4.92893 22 3.46447 20.5355C2 19.0711 2 16.714 2 12ZM12 6.25C12.4142 6.25 12.75 6.58579 12.75 7V12.1893L14.4697 10.4697C14.7626 10.1768 15.2374 10.1768 15.5303 10.4697C15.8232 10.7626 15.8232 11.2374 15.5303 11.5303L12.5303 14.5303C12.3897 14.671 12.1989 14.75 12 14.75C11.8011 14.75 11.6103 14.671 11.4697 14.5303L8.46967 11.5303C8.17678 11.2374 8.17678 10.7626 8.46967 10.4697C8.76256 10.1768 9.23744 10.1768 9.53033 10.4697L11.25 12.1893V7C11.25 6.58579 11.5858 6.25 12 6.25ZM8 16.25C7.58579 16.25 7.25 16.5858 7.25 17C7.25 17.4142 7.58579 17.75 8 17.75H16C16.4142 17.75 16.75 17.4142 16.75 17C16.75 16.5858 16.4142 16.25 16 16.25H8Z" clip-rule="evenodd"/></svg>
                                            <span>Download</span>
                                        </a>
                                    <?php elseif ($is_discounted): ?>
                                        <div class="flex flex-col">
                                            <span class="text-[16px] font-bold text-emerald-600 dark:text-emerald-400">Rs. <?php echo number_format($item['discounted_price']); ?></span>
                                            <span class="text-[10px] text-slate-400 line-through">Rs. <?php echo number_format($item['original_price']); ?></span>
                                        </div>
                                        <button class="w-8 h-8 rounded-full bg-[#0066cc]/10 hover:bg-[#0066cc] dark:bg-[#2997ff]/10 dark:hover:bg-[#2997ff] text-[#0066cc] dark:text-[#2997ff] hover:text-white dark:hover:text-[#1d1d1f] transition-all flex items-center justify-center active-scale shadow-sm" title="Add to Cart" onclick="addToCart('<?php echo $item['id']; ?>'); event.stopPropagation();">
                                            <span class="iconify text-base" data-icon="solar:bag-bold"></span>
                                        </button>
                                    <?php else: ?>
                                        <span class="text-[17px] font-normal text-[#1d1d1f] dark:text-white">Rs. <?php echo number_format($item['price']); ?></span>
                                        <button class="w-8 h-8 rounded-full bg-[#0066cc]/10 hover:bg-[#0066cc] dark:bg-[#2997ff]/10 dark:hover:bg-[#2997ff] text-[#0066cc] dark:text-[#2997ff] hover:text-white dark:hover:text-[#1d1d1f] transition-all flex items-center justify-center active-scale shadow-sm" title="Add to Cart" onclick="addToCart('<?php echo $item['id']; ?>'); event.stopPropagation();">
                                            <span class="iconify text-base" data-icon="solar:bag-bold"></span>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="col-span-full text-center py-16 text-[#7a7a7a] dark:text-slate-400 font-text">
                        No products available currently in the marketplace.
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>
</section>

<!-- Ad Banner Space (Store Utility Style) -->
<section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mb-12 mt-12 font-text">
    <div class="bg-[#fafafc] dark:bg-[#2a2a2c]/40 border border-[#e0e0e0] dark:border-[#333333] rounded-[18px] p-6 flex flex-col sm:flex-row items-center justify-between text-center sm:text-left min-h-[90px] relative overflow-hidden group">
        <div class="space-y-1">
            <span class="text-[10px] text-[#7a7a7a] uppercase tracking-widest font-semibold block">Sponsored Advertisement</span>
            <div class="text-[#1d1d1f] dark:text-[#f5f5f7] text-sm font-normal">
                <span class="text-[#0066cc] dark:text-[#2997ff] font-semibold">Host Cloud:</span> Get optimized fast SSD servers starting from Rs. 450/month.
            </div>
        </div>
        <a href="contact" class="mt-4 sm:mt-0 text-[#0066cc] dark:text-[#2997ff] hover:underline font-semibold text-sm transition-all flex items-center gap-1 active-scale">Request Setup &rarr;</a>
    </div>
</section>

<!-- QuickView modal container -->
<div id="quickview-modal" class="drawer fixed top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-3xl bg-white dark:bg-[#272729] shadow-apple-product z-50 rounded-[18px] border border-[#e0e0e0] dark:border-[#333333] hidden flex flex-col max-h-[90vh]"></div>

<script>
    document.addEventListener("DOMContentLoaded", () => {
        // Detect initial url filters
        const urlParams = new URLSearchParams(window.location.search);
        const categoryParam = urlParams.get('cat');
        if (categoryParam) {
            const checkboxes = document.querySelectorAll(".filter-category-chk");
            checkboxes.forEach(chk => {
                if (chk.value === categoryParam) {
                    chk.checked = true;
                    // Trigger dynamic updates
                    chk.dispatchEvent(new Event('change'));
                }
            });
        }
    });

    function toggleMobileFilters() {
        const sidebar = document.getElementById("catalog-sidebar");
        if (sidebar) {
            sidebar.classList.toggle("hidden");
            if (!sidebar.classList.contains("hidden")) {
                sidebar.className = "w-full fixed top-20 left-4 right-4 z-40 bg-white dark:bg-[#272729] border border-[#e0e0e0] dark:border-[#333333] p-6 rounded-[18px] max-h-[80vh] overflow-y-auto shadow-apple-product space-y-6 md:relative md:top-0 md:left-0 md:right-0 md:bg-transparent md:border-none md:p-0 md:shadow-none md:max-h-none md:overflow-visible shrink-0";
            } else {
                sidebar.className = "w-full lg:w-64 bg-[#fafafc] dark:bg-[#2a2a2c]/20 border border-[#e0e0e0] dark:border-[#333333] p-6 rounded-[18px] h-fit space-y-6 hidden md:block shrink-0";
            }
        }
    }
</script>

<?php include 'assets/php/footer.php'; ?>
