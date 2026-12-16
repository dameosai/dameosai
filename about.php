<?php
/**
 * Dameosai - About Us & Careers Portal
 */
$page_title = "About Us & Careers";
include 'assets/php/header.php';

// Fetch and group team members dynamically
$founders = [];
$co_founders = [];
$directors = [];

try {
    $stmt = $pdo->query("SELECT * FROM team_members ORDER BY sort_order ASC, id ASC");
    $members = $stmt->fetchAll();
    
    foreach ($members as $member) {
        if ($member['role'] === 'founder') {
            $founders[] = $member;
        } elseif ($member['role'] === 'co-founder') {
            $co_founders[] = $member;
        } elseif ($member['role'] === 'director') {
            $directors[] = $member;
        }
    }
} catch (PDOException $e) {
    // Fail silently
}
?>

<!-- Title Banner (Parchment Tile) -->
<section data-aos="fade-up" class="py-20 bg-[#f5f5f7] dark:bg-[#1d1d1f] text-center border-b border-[#e0e0e0] dark:border-[#333333] font-text">
    <div class="max-w-4xl mx-auto px-4 space-y-4">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Discover Dameosai</span>
        <h1 class="font-display font-semibold text-4xl sm:text-5xl text-[#1d1d1f] dark:text-white tracking-apple-tight leading-tight mt-6">
            Our Software Engineering Story
        </h1>
    </div>
</section>

<!-- Company History & Vision -->
<section data-aos="fade-up" class="py-20 bg-white dark:bg-[#1d1d1f] font-text">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-16 items-center">
            <div class="space-y-6">
                <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Born in the Terminal</span>
                <h2 class="font-display font-semibold text-3xl text-[#1d1d1f] dark:text-white tracking-apple-tight">
                    The Pursuit of Scalable, Bloat-Free Code
                </h2>
                <p class="text-[#7a7a7a] dark:text-[#cccccc] leading-relaxed font-normal text-sm sm:text-base">
                    Dameosai was founded by software architects and design partners <strong>Talha Abdullah Bangyal</strong>, <strong>Muhammad Uzair Ajmal</strong> and <strong>Akash Rasheed</strong>. After years of designing software architectures for global startups, they noticed a critical gap: codebase templates available online were visually appealing but filled with structural compromises.
                </p>
                <p class="text-[#7a7a7a] dark:text-[#cccccc] leading-relaxed font-normal text-sm sm:text-base">
                    We set out to write code defined by clean database models, parameters preparedness, strict types, and robust configurations. Dameosai serves as both a development agency for complex IT services and a boutique shop for developer boilerplate templates.
                </p>
            </div>
            
            <!-- Right Side: Visual Story representation -->
            <div id="about-video-trigger" class="relative rounded-2xl overflow-hidden shadow-apple-product aspect-video border border-zinc-700 bg-zinc-850 cursor-pointer group">
                <div class="absolute inset-0 bg-gradient-to-tr from-black/40 via-transparent to-transparent z-10"></div>
                <div class="absolute inset-0 flex items-center justify-center z-20">
                    <span class="w-16 h-16 rounded-full bg-white/90 text-[#0066cc] flex items-center justify-center text-2xl shadow-lg group-hover:scale-110 transition-transform duration-300 active-scale"><span class="iconify" data-icon="solar:play-bold"></span></span>
                </div>
                <img src="https://images.unsplash.com/photo-1542831371-29b0f74f9713?auto=format&fit=crop&w=800&q=80" alt="Code base" class="w-full h-full object-cover group-hover:scale-103 transition-transform duration-500">
            </div>
        </div>
    </div>
</section>

<!-- Tabs Section (Mission, Vision, Values) (Parchment Tile) -->
<section data-aos="fade-up" class="py-20 bg-[#f5f5f7] dark:bg-[#1d1d1f] border-t border-b border-[#e0e0e0] dark:border-[#333333] font-text">
    <div class="max-w-4xl mx-auto px-4 text-center space-y-8">
        <!-- Tab Headers -->
        <div class="flex justify-center border-b border-[#e0e0e0] dark:border-[#333333]">
            <button class="tab-btn active px-6 py-3 font-semibold text-[#0066cc] border-b-2 border-[#0066cc] dark:text-[#2997ff] dark:border-[#2997ff] text-sm sm:text-base transition-colors" onclick="switchTab('mission', this)">Our Mission</button>
            <button class="tab-btn px-6 py-3 font-semibold text-[#7a7a7a] hover:text-[#1d1d1f] dark:hover:text-white border-b-2 border-transparent text-sm sm:text-base transition-colors" onclick="switchTab('vision', this)">Our Vision</button>
            <button class="tab-btn px-6 py-3 font-semibold text-[#7a7a7a] hover:text-[#1d1d1f] dark:hover:text-white border-b-2 border-transparent text-sm sm:text-base transition-colors" onclick="switchTab('values', this)">Core Values</button>
        </div>

        <!-- Tab Contents -->
        <div id="mission" class="tab-content bg-white dark:bg-[#272729] rounded-[18px] border border-[#e0e0e0] dark:border-[#333333] p-8 shadow-sm text-left">
            <h3 class="font-display font-semibold text-xl text-[#1d1d1f] dark:text-white mb-3">Clean Code for All</h3>
            <p class="text-[#7a7a7a] dark:text-[#cccccc] leading-relaxed font-normal text-sm sm:text-base">
                Our mission is to democratize high-grade software architectures by offering code templates containing zero bloat, typed variables, secure boundaries, and clean setups.
            </p>
        </div>

        <div id="vision" class="tab-content bg-white dark:bg-[#272729] rounded-[18px] border border-[#e0e0e0] dark:border-[#333333] p-8 shadow-sm text-left hidden">
            <h3 class="font-display font-semibold text-xl text-[#1d1d1f] dark:text-white mb-3">Framework Autonomy</h3>
            <p class="text-[#7a7a7a] dark:text-[#cccccc] leading-relaxed font-normal text-sm sm:text-base">
                We envision a world where freelance developers and startups spend their cycles building unique commercial assets, skipping boilerplate registration forms, or stripe setups.
            </p>
        </div>

        <div id="values" class="tab-content bg-white dark:bg-[#272729] rounded-[18px] border border-[#e0e0e0] dark:border-[#333333] p-8 shadow-sm text-left hidden">
            <h3 class="font-display font-semibold text-xl text-[#1d1d1f] dark:text-white mb-3">Architectural Integrity</h3>
            <p class="text-[#7a7a7a] dark:text-[#cccccc] leading-relaxed font-normal text-sm sm:text-base">
                We stand for absolute code transparency, developer-focused documentation, constant framework security updates, and direct peer support.
            </p>
        </div>
    </div>
</section>

<!-- Timeline / Milestones -->
<section data-aos="fade-up" class="py-20 bg-white dark:bg-[#1d1d1f] font-text">
    <div class="max-w-4xl mx-auto px-4">
        <div class="text-center mb-16">
            <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Milestones</span>
            <h2 class="font-display font-semibold text-3xl text-[#1d1d1f] dark:text-white mt-2">Dameosai Timeline</h2>
        </div>
        
        <div class="relative border-l-2 border-[#e0e0e0] dark:border-[#333333] ml-4 md:ml-32 space-y-12">
            <!-- 2021 -->
            <div class="relative pl-6 md:pl-8">
                <div class="absolute -left-[9px] top-1 w-4 h-4 rounded-full bg-[#0066cc] dark:bg-[#2997ff] border-4 border-white dark:border-[#1d1d1f] z-10"></div>
                <div class="hidden md:block absolute -left-32 top-0.5 text-right w-24 font-display font-semibold text-xl text-[#0066cc] dark:text-[#2997ff]">2021</div>
                <div class="bg-[#f5f5f7] dark:bg-[#272729] rounded-[18px] border border-[#e0e0e0] dark:border-[#333333] p-5 shadow-sm">
                    <span class="md:hidden block font-bold text-sm text-[#0066cc] dark:text-[#2997ff] mb-1">2025</span>
                    <h4 class="font-display font-semibold text-[#1d1d1f] dark:text-white">Agency & Freelance Start</h4>
                    <p class="text-sm text-[#7a7a7a] mt-2 font-normal leading-relaxed">
                        Talha Abdullah Bangyal, Muhammad Uzair Ajmal and Akash Rasheed begin creating modular SaaS starter scripts to expedite delivery for local and foreign freelance software contracts.
                    </p>
                </div>
            </div>

            <!-- 2023 -->
            <div class="relative pl-6 md:pl-8">
                <div class="absolute -left-[9px] top-1 w-4 h-4 rounded-full bg-[#0066cc] dark:bg-[#2997ff] border-4 border-white dark:border-[#1d1d1f] z-10"></div>
                <div class="hidden md:block absolute -left-32 top-0.5 text-right w-24 font-display font-semibold text-xl text-[#0066cc] dark:text-[#2997ff]">2023</div>
                <div class="bg-[#f5f5f7] dark:bg-[#272729] rounded-[18px] border border-[#e0e0e0] dark:border-[#333333] p-5 shadow-sm">
                    <span class="md:hidden block font-bold text-sm text-[#0066cc] dark:text-[#2997ff] mb-1">2025-2026</span>
                    <h4 class="font-display font-semibold text-[#1d1d1f] dark:text-white">Framework Consolidation</h4>
                    <p class="text-sm text-[#7a7a7a] mt-2 font-normal leading-relaxed">
                        Creation of modular packages spanning Laravel APIs, Next.js dashboard structures, and Flutter mobile configurations.
                    </p>
                </div>
            </div>

            <!-- 2026 -->
            <div class="relative pl-6 md:pl-8">
                <div class="absolute -left-[9px] top-1 w-4 h-4 rounded-full bg-[#0066cc] dark:bg-[#2997ff] border-4 border-white dark:border-[#1d1d1f] z-10"></div>
                <div class="hidden md:block absolute -left-32 top-0.5 text-right w-24 font-display font-semibold text-xl text-[#0066cc] dark:text-[#2997ff]">2026</div>
                <div class="bg-[#f5f5f7] dark:bg-[#272729] rounded-[18px] border border-[#e0e0e0] dark:border-[#333333] p-5 shadow-sm">
                    <span class="md:hidden block font-bold text-sm text-[#0066cc] dark:text-[#2997ff] mb-1">2026</span>
                    <h4 class="font-display font-semibold text-[#1d1d1f] dark:text-white">Dameosai Launch</h4>
                    <p class="text-sm text-[#7a7a7a] mt-2 font-normal leading-relaxed">
                        Launch of the commercial portal allowing developers worldwide to purchase licenses for premium templates and hire custom refactoring services.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Founder Section -->
<?php if (count($founders) > 0): ?>
<section data-aos="fade-up" class="py-20 bg-[#f5f5f7] dark:bg-[#1d1d1f] border-t border-b border-[#e0e0e0] dark:border-[#333333] font-text">
    <div class="max-w-7xl mx-auto px-4 text-center">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Visionary Leadership</span>
        <h2 class="font-display font-semibold text-3xl text-[#1d1d1f] dark:text-white mt-2 mb-12">Our Founder</h2>
        
        <div class="grid grid-cols-1 gap-8 max-w-md mx-auto font-text">
            <?php foreach ($founders as $member): ?>
                <div class="bg-white dark:bg-[#272729] rounded-[18px] border border-[#e0e0e0] dark:border-[#333333] overflow-hidden shadow-sm hover:-translate-y-1 transition-all duration-300">
                    <div class="h-80 overflow-hidden bg-[#f5f5f7] dark:bg-[#2a2a2c] border-b border-[#e0e0e0] dark:border-[#333333]">
                        <img src="<?php echo h($member['image'] ?: 'assets/owner/talha-bangyal.png'); ?>" class="w-full h-full object-cover object-center hover:scale-105 transition-transform duration-500" alt="<?php echo h($member['name']); ?>">
                    </div>
                    <div class="p-6 text-left">
                        <h4 class="font-display font-semibold text-lg text-[#1d1d1f] dark:text-white"><?php echo h($member['name']); ?></h4>
                        <div class="text-xs font-semibold uppercase tracking-widest text-[#0066cc] dark:text-[#2997ff] mt-1 mb-3"><?php echo h($member['speciality']); ?></div>
                        <p class="text-xs text-[#7a7a7a] leading-relaxed font-normal">
                            <?php echo h($member['description']); ?>
                        </p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Co-founders Section -->
<?php if (count($co_founders) > 0): ?>
<section data-aos="fade-up" class="py-20 bg-white dark:bg-[#1d1d1f] border-b border-[#e0e0e0] dark:border-[#333333] font-text">
    <div class="max-w-7xl mx-auto px-4 text-center">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Core Engineering Team</span>
        <h2 class="font-display font-semibold text-3xl text-[#1d1d1f] dark:text-white mt-2 mb-12">Our Co-founders</h2>
        
        <div class="grid grid-cols-1 md:grid-cols-2 gap-8 max-w-4xl mx-auto font-text">
            <?php foreach ($co_founders as $member): ?>
                <div class="bg-white dark:bg-[#272729] rounded-[18px] border border-[#e0e0e0] dark:border-[#333333] overflow-hidden shadow-sm hover:-translate-y-1 transition-all duration-300">
                    <div class="h-80 overflow-hidden bg-[#f5f5f7] dark:bg-[#2a2a2c] border-b border-[#e0e0e0] dark:border-[#333333]">
                        <img src="<?php echo h($member['image'] ?: 'assets/owner/akash-rasheed.jpeg'); ?>" class="w-full h-full object-cover object-center hover:scale-105 transition-transform duration-500" alt="<?php echo h($member['name']); ?>">
                    </div>
                    <div class="p-6 text-left">
                        <h4 class="font-display font-semibold text-lg text-[#1d1d1f] dark:text-white"><?php echo h($member['name']); ?></h4>
                        <div class="text-xs font-semibold uppercase tracking-widest text-[#0066cc] dark:text-[#2997ff] mt-1 mb-3"><?php echo h($member['speciality']); ?></div>
                        <p class="text-xs text-[#7a7a7a] leading-relaxed font-normal">
                            <?php echo h($member['description']); ?>
                        </p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Directors Section -->
<?php if (count($directors) > 0): ?>
<section data-aos="fade-up" class="py-20 bg-[#f5f5f7] dark:bg-[#1d1d1f] border-b border-[#e0e0e0] dark:border-[#333333] font-text">
    <div class="max-w-7xl mx-auto px-4 text-center">
        <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a]">Board of Directors</span>
        <h2 class="font-display font-semibold text-3xl text-[#1d1d1f] dark:text-white mt-2 mb-12">Our Directors</h2>
        
        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 max-w-6xl mx-auto font-text">
            <?php foreach ($directors as $member): ?>
                <div class="bg-white dark:bg-[#272729] rounded-[18px] border border-[#e0e0e0] dark:border-[#333333] overflow-hidden shadow-sm hover:-translate-y-1 transition-all duration-300">
                    <div class="h-80 overflow-hidden bg-[#f5f5f7] dark:bg-[#2a2a2c] border-b border-[#e0e0e0] dark:border-[#333333]">
                        <img src="<?php echo h($member['image'] ?: 'assets/logo/favicon.png'); ?>" class="w-full h-full object-cover object-center hover:scale-105 transition-transform duration-500" alt="<?php echo h($member['name']); ?>">
                    </div>
                    <div class="p-6 text-left">
                        <h4 class="font-display font-semibold text-lg text-[#1d1d1f] dark:text-white"><?php echo h($member['name']); ?></h4>
                        <div class="text-xs font-semibold uppercase tracking-widest text-[#0066cc] dark:text-[#2997ff] mt-1 mb-3"><?php echo h($member['speciality']); ?></div>
                        <p class="text-xs text-[#7a7a7a] leading-relaxed font-normal">
                            <?php echo h($member['description']); ?>
                        </p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Careers Section (Redirect to dedicated Internship Page) -->
<section id="careers" class="py-20 bg-white dark:bg-[#1d1d1f] font-text">
    <div class="max-w-4xl mx-auto px-4">
        <div class="bg-[#f5f5f7] dark:bg-[#272729] border border-[#e0e0e0] dark:border-[#333333] rounded-[18px] p-10 text-center space-y-6 shadow-sm">
            <span class="text-xs font-semibold uppercase tracking-widest text-[#7a7a7a] font-display">Engineering Careers</span>
            <h2 class="font-display font-semibold text-3xl text-[#1d1d1f] dark:text-white mt-1">Join Our Technical Team</h2>
            <p class="text-[#7a7a7a] text-sm font-normal leading-relaxed max-w-lg mx-auto">
                We are always seeking curious, detail-oriented interns and engineers. Accelerate your career track by working directly alongside senior software architects.
            </p>
            <div class="pt-2">
                <a href="internship" class="bg-[#0066cc] hover:bg-[#0071e3] text-white px-8 py-3 rounded-full text-xs font-semibold transition-all active-scale inline-block shadow-sm">Apply for Internship</a>
            </div>
        </div>
    </div>
</section>

<!-- Video Modal Overlay component -->
<div id="video-modal" class="fixed inset-0 bg-black/80 backdrop-blur-md z-50 flex items-center justify-center hidden p-4 sm:p-6 animate-fade-in font-text">
    <div class="relative w-full max-w-4xl bg-black rounded-3xl overflow-hidden border border-zinc-800 shadow-2xl">
        <button id="close-video-modal" type="button" class="absolute top-4 right-4 z-10 w-8 h-8 rounded-full bg-black/60 hover:bg-black text-white flex items-center justify-center transition-all cursor-pointer">
            <span class="iconify text-xl" data-icon="material-symbols:close"></span>
        </button>
        <div class="aspect-video w-full">
            <iframe id="video-iframe" class="w-full h-full border-0" src="" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const trigger = document.getElementById('about-video-trigger');
    const modal = document.getElementById('video-modal');
    const closeBtn = document.getElementById('close-video-modal');
    const iframe = document.getElementById('video-iframe');
    
    // Developer coding/tech intro video
    const videoUrl = "https://www.youtube.com/embed/ScMzIvxBSi4?autoplay=1";
    
    if (trigger && modal && closeBtn && iframe) {
        trigger.addEventListener('click', () => {
            iframe.src = videoUrl;
            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        });
        
        const closeModal = () => {
            iframe.src = "";
            modal.classList.add('hidden');
            document.body.style.overflow = '';
        };
        
        closeBtn.addEventListener('click', closeModal);
        
        modal.addEventListener('click', (e) => {
            if (e.target === modal) {
                closeModal();
            }
        });
        
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                closeModal();
            }
        });
    }
});
</script>


<script>
  document.addEventListener('DOMContentLoaded', function () {
    if (typeof AOS !== 'undefined') { AOS.init({ duration: 700, once: true, offset: 40, easing: 'ease-out-cubic' }); }
  });
  window.addEventListener('load', function () {
    if (typeof AOS !== 'undefined') { setTimeout(function () { AOS.refreshHard(); }, 350); }
  });
</script>

<?php include 'assets/php/footer.php'; ?>
