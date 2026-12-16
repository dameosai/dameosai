<?php
/**
 * Dameosai - Group Companies Directory
 */
$page_title = "Group Companies";
include 'assets/php/header.php';

// Fetch all companies grouped by type
try {
    // Parent Companies
    $parent_stmt = $pdo->prepare("SELECT * FROM companies WHERE type = 'parent' ORDER BY sort_order ASC, name ASC");
    $parent_stmt->execute();
    $parent_companies = $parent_stmt->fetchAll();

    // Sister Companies
    $sister_stmt = $pdo->prepare("SELECT * FROM companies WHERE type = 'sister' ORDER BY sort_order ASC, name ASC");
    $sister_stmt->execute();
    $sister_companies = $sister_stmt->fetchAll();

    // Child Companies (Subsidiaries)
    $child_stmt = $pdo->prepare("SELECT * FROM companies WHERE type = 'child' ORDER BY sort_order ASC, name ASC");
    $child_stmt->execute();
    $child_companies = $child_stmt->fetchAll();

} catch (PDOException $e) {
    $parent_companies = [];
    $sister_companies = [];
    $child_companies = [];
}
?>

<!-- Title Banner -->
<section class="py-20 bg-[#f5f5f7] dark:bg-[#1d1d1f] text-center border-b border-[#e0e0e0] dark:border-[#333333] font-text">
    <div class="max-w-4xl mx-auto px-4 space-y-4">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Corporate Group</span>
        <h1 class="font-display font-semibold text-4xl sm:text-5xl text-[#1d1d1f] dark:text-white tracking-apple-tight leading-tight mt-6">
            Parent & Sister Companies
        </h1>
        <p class="text-sm sm:text-base text-[#7a7a7a] dark:text-[#cccccc] max-w-xl mx-auto font-normal leading-relaxed">
            Explore our organizational structure spanning cloud infrastructure, enterprise software development, open-source libraries, and technology academies.
        </p>
    </div>
</section>

<!-- Main Directory Content -->
<section class="py-20 bg-white dark:bg-[#1d1d1f] font-text">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-24">

        <!-- 1. Parent Company Section -->
        <?php if (count($parent_companies) > 0): ?>
            <div class="space-y-8 animate-fade-in">
                <div class="border-b border-[#e0e0e0] dark:border-[#333333] pb-4 flex items-center justify-between">
                    <h2 class="font-display font-semibold text-2xl sm:text-3xl text-[#1d1d1f] dark:text-white tracking-apple-tight">Parent Organization</h2>
                    <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-mono">Structure Tier 1</span>
                </div>
                
                <?php foreach ($parent_companies as $parent): ?>
                    <div class="bg-gradient-to-br from-[#fafafc] to-[#f5f5f7] dark:from-[#272729] dark:to-[#222224] rounded-3xl border border-[#e0e0e0] dark:border-[#333333] p-8 md:p-12 shadow-sm hover:shadow-apple-product transition-shadow duration-300 grid grid-cols-1 lg:grid-cols-12 gap-10 items-center">
                        <!-- Left: Brand / Logo -->
                        <div class="lg:col-span-4 flex flex-col items-center lg:items-start text-center lg:text-left space-y-4">
                            <div class="w-24 h-24 bg-white dark:bg-[#1d1d1f] border border-[#e0e0e0] dark:border-[#333333] rounded-2xl flex items-center justify-center p-3 shadow-sm overflow-hidden">
                                <img src="<?php echo h($base_url . $parent['logo']); ?>" alt="<?php echo h($parent['name']); ?>" class="max-w-full max-h-full object-contain">
                            </div>
                            <div>
                                <h3 class="font-display font-bold text-2xl text-[#1d1d1f] dark:text-white"><?php echo h($parent['name']); ?></h3>
                                <div class="text-xs font-semibold uppercase tracking-widest text-[#0066cc] dark:text-[#2997ff] mt-1"><?php echo h($parent['role']); ?></div>
                            </div>
                            <?php if (!empty($parent['website_link'])): ?>
                                <a href="<?php echo h($parent['website_link']); ?>" target="_blank" class="bg-[#0066cc] hover:bg-[#0071e3] text-white px-6 py-2.5 rounded-full text-xs font-semibold shadow-sm transition-all active-scale inline-flex items-center gap-1.5">
                                    Corporate Website <span class="iconify text-sm" data-icon="solar:arrow-to-top-right-linear"></span>
                                </a>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Right: Details -->
                        <div class="lg:col-span-8 space-y-6">
                            <p class="text-[#7a7a7a] dark:text-[#cccccc] text-sm sm:text-base leading-relaxed font-normal">
                                <?php echo h($parent['description']); ?>
                            </p>
                            
                            <!-- Highlights Grid -->
                            <?php if (!empty($parent['highlights'])): ?>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-4 border-t border-[#e0e0e0] dark:border-[#333333]">
                                    <?php 
                                    $highlights_arr = explode(',', $parent['highlights']);
                                    foreach ($highlights_arr as $hl): 
                                        if (empty(trim($hl))) continue;
                                    ?>
                                        <div class="flex items-start gap-2.5 text-xs text-[#515154] dark:text-[#bbbbbb]">
                                            <span class="iconify text-lg text-emerald-500 shrink-0" data-icon="solar:check-circle-bold"></span>
                                            <span class="font-medium"><?php echo h(trim($hl)); ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Tech / Focus Stack -->
                            <?php if (!empty($parent['tech_stack'])): ?>
                                <div class="pt-4 flex flex-wrap gap-2 items-center">
                                    <span class="text-[10px] font-semibold uppercase tracking-widest text-[#7a7a7a] mr-2">Focus Areas:</span>
                                    <?php 
                                    $tech_arr = explode(',', $parent['tech_stack']);
                                    foreach ($tech_arr as $tech): 
                                        if (empty(trim($tech))) continue;
                                    ?>
                                        <span class="text-[10px] font-semibold px-2.5 py-1 bg-white dark:bg-[#2e2e30] border border-[#e0e0e0] dark:border-[#3a3a3c] rounded-full text-[#333333] dark:text-slate-200">
                                            <?php echo h(trim($tech)); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- 2. Sister Companies Section -->
        <?php if (count($sister_companies) > 0): ?>
            <div class="space-y-8 animate-fade-in">
                <div class="border-b border-[#e0e0e0] dark:border-[#333333] pb-4 flex items-center justify-between">
                    <h2 class="font-display font-semibold text-2xl sm:text-3xl text-[#1d1d1f] dark:text-white tracking-apple-tight">Sister Companies</h2>
                    <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-mono">Structure Tier 2</span>
                </div>
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                    <?php foreach ($sister_companies as $sister): ?>
                        <div class="bg-white dark:bg-[#272729] rounded-[24px] border border-[#e0e0e0] dark:border-[#333333] p-6 sm:p-8 flex flex-col justify-between shadow-sm hover:shadow-apple-product hover:-translate-y-0.5 transition-all duration-300">
                            <div class="space-y-5">
                                <!-- Top branding row -->
                                <div class="flex justify-between items-start gap-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-14 h-14 bg-[#fafafc] dark:bg-[#1d1d1f] border border-[#e0e0e0] dark:border-[#333333] rounded-xl flex items-center justify-center p-2 overflow-hidden shadow-inner shrink-0">
                                            <img src="<?php echo h($base_url . $sister['logo']); ?>" alt="<?php echo h($sister['name']); ?>" class="max-w-full max-h-full object-contain">
                                        </div>
                                        <div>
                                            <h3 class="font-display font-bold text-lg text-[#1d1d1f] dark:text-white"><?php echo h($sister['name']); ?></h3>
                                            <div class="text-[10px] font-semibold uppercase tracking-widest text-[#0066cc] dark:text-[#2997ff] mt-0.5"><?php echo h($sister['role']); ?></div>
                                        </div>
                                    </div>
                                    
                                    <?php if (!empty($sister['website_link'])): ?>
                                        <a href="<?php echo h($sister['website_link']); ?>" target="_blank" class="w-8 h-8 rounded-full border border-[#e0e0e0] dark:border-[#333333] hover:border-[#0066cc] dark:hover:border-[#2997ff] flex items-center justify-center text-[#7a7a7a] hover:text-[#0066cc] dark:hover:text-[#2997ff] transition-all duration-300" aria-label="Visit Web">
                                            <span class="iconify text-lg" data-icon="solar:arrow-to-top-right-linear"></span>
                                        </a>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Description -->
                                <p class="text-xs sm:text-sm text-[#7a7a7a] dark:text-[#cccccc] leading-relaxed font-normal">
                                    <?php echo h($sister['description']); ?>
                                </p>
                                
                                <!-- Highlights -->
                                <?php if (!empty($sister['highlights'])): ?>
                                    <ul class="space-y-1.5 pt-2 border-t border-[#e0e0e0] dark:border-[#333333]">
                                        <?php 
                                        $hl_arr = explode(',', $sister['highlights']);
                                        foreach ($hl_arr as $hl): 
                                            if (empty(trim($hl))) continue;
                                        ?>
                                            <li class="flex items-center gap-2 text-[11px] text-[#515154] dark:text-[#bbbbbb] font-normal">
                                                <span class="h-1.5 w-1.5 rounded-full bg-[#0066cc] dark:bg-[#2997ff]"></span>
                                                <span><?php echo h(trim($hl)); ?></span>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Tech Stack list -->
                            <?php if (!empty($sister['tech_stack'])): ?>
                                <div class="pt-4 mt-5 border-t border-[#e0e0e0] dark:border-[#333333] flex flex-wrap gap-1.5">
                                    <?php 
                                    $t_arr = explode(',', $sister['tech_stack']);
                                    foreach ($t_arr as $tech): 
                                        if (empty(trim($tech))) continue;
                                    ?>
                                        <span class="text-[9px] font-bold uppercase tracking-wider px-2 py-0.5 bg-[#f5f5f7] dark:bg-[#2a2a2c] text-[#7a7a7a] dark:text-slate-350 rounded border border-[#e0e0e0] dark:border-[#333333]">
                                            <?php echo h(trim($tech)); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- 3. Child Subsidiaries Section -->
        <?php if (count($child_companies) > 0): ?>
            <div class="space-y-8 animate-fade-in">
                <div class="border-b border-[#e0e0e0] dark:border-[#333333] pb-4 flex items-center justify-between">
                    <h2 class="font-display font-semibold text-2xl sm:text-3xl text-[#1d1d1f] dark:text-white tracking-apple-tight">Child Subsidiaries</h2>
                    <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-mono">Structure Tier 3</span>
                </div>
                
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    <?php foreach ($child_companies as $child): ?>
                        <div class="bg-[#fafafc] dark:bg-[#252527] rounded-[20px] border border-[#e0e0e0] dark:border-[#333333] p-6 flex flex-col justify-between shadow-sm hover:shadow-apple-product transition-all duration-300">
                            <div class="space-y-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-12 h-12 bg-white dark:bg-[#1d1d1f] border border-[#e0e0e0] dark:border-[#333333] rounded-lg flex items-center justify-center p-1.5 overflow-hidden shrink-0 shadow-sm">
                                        <img src="<?php echo h($base_url . $child['logo']); ?>" alt="<?php echo h($child['name']); ?>" class="max-w-full max-h-full object-contain">
                                    </div>
                                    <div>
                                        <h3 class="font-display font-bold text-sm text-[#1d1d1f] dark:text-white"><?php echo h($child['name']); ?></h3>
                                        <div class="text-[9px] font-semibold uppercase tracking-widest text-[#7a7a7a] mt-0.5"><?php echo h($child['role']); ?></div>
                                    </div>
                                </div>
                                <p class="text-xs text-[#7a7a7a] dark:text-[#bbbbbb] leading-relaxed font-normal">
                                    <?php echo h($child['description']); ?>
                                </p>
                            </div>
                            
                            <div class="pt-4 mt-4 border-t border-[#e0e0e0] dark:border-[#333333] flex justify-between items-center">
                                <div class="flex flex-wrap gap-1">
                                    <?php 
                                    if (!empty($child['tech_stack'])):
                                        $ct_arr = explode(',', $child['tech_stack']);
                                        foreach ($ct_arr as $ct): 
                                            if (empty(trim($ct))) continue;
                                    ?>
                                            <span class="text-[8px] font-bold px-1.5 py-0.2 bg-white dark:bg-[#2f2f31] text-[#7a7a7a] border border-[#e0e0e0] dark:border-[#333333] rounded">
                                                <?php echo h(trim($ct)); ?>
                                            </span>
                                    <?php 
                                        endforeach;
                                    endif; 
                                    ?>
                                </div>
                                <?php if (!empty($child['website_link'])): ?>
                                    <a href="<?php echo h($child['website_link']); ?>" target="_blank" class="text-[10px] text-[#0066cc] dark:text-[#2997ff] hover:underline font-bold inline-flex items-center gap-0.5">
                                        Visit <span class="iconify" data-icon="solar:arrow-to-top-right-linear"></span>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

    </div>
</section>


<script>
  document.addEventListener('DOMContentLoaded', function () {
    if (typeof AOS !== 'undefined') { AOS.init({ duration: 700, once: true, offset: 40, easing: 'ease-out-cubic' }); }
  });
  window.addEventListener('load', function () {
    if (typeof AOS !== 'undefined') { setTimeout(function () { AOS.refreshHard(); }, 350); }
  });
</script>

<?php include 'assets/php/footer.php'; ?>
