<?php
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

$current_page = basename($_SERVER['PHP_SELF']);
$role = $_SESSION['role'] ?? 'guest'; 
$is_impersonating = isset($_SESSION['impersonator']); 

// 🔥 GET ACTIVE PERMISSIONS
$perms = isset($_SESSION['impersonator']) ? ($_SESSION['impersonator_perms'] ?? []) : ($_SESSION['perms'] ?? []);

// Dynamic back text and logic
$imp_role = $_SESSION['impersonator_role'] ?? 'admin';
$back_text = ($imp_role == 'admin') ? 'Back to Admin' : 'Back to Dashboard';

// 🔥 SMART ROUTING FOR SHOP VS RETAIL
$dash_target = ($role == 'shop') ? 'dashboard_shop.php' : 'dashboard_retail.php';
$back_link = $dash_target . '?action=back_to_admin';

// Helper function for rendering links cleanly
function renderSidebarLink($url, $icon, $label, $current) {
    $activeClass = ($current == $url) ? 'bg-blue-50 text-blue-600 border-r-4 border-blue-600 shadow-sm' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-700';
    return "<a href='$url' class='flex items-center gap-4 px-4 py-3 rounded-xl transition-all duration-300 font-medium $activeClass'><i class='$icon w-5 text-center'></i><span>$label</span></a>";
}
?>

<!-- Tailwind & Icons -->
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>

<style>
    .scrollbar-hide::-webkit-scrollbar { display: none; }
    .scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }
</style>

<!-- ========================================== -->
<!-- === MOBILE MENU (ALPINE.JS) === -->
<!-- ========================================== -->
<div x-data="{ open: false }" class="md:hidden">
    <div class="fixed top-0 left-0 w-full bg-white shadow-sm border-b border-slate-200 z-50 flex justify-between items-center p-4">
        <div class="font-black text-xl text-slate-800 tracking-wide flex items-center gap-2">
            <i class="fa-solid fa-cube text-blue-600"></i> SHADOW
        </div>
        <button @click="open = true" class="text-slate-600 focus:outline-none p-2 rounded-lg hover:bg-slate-100 transition-colors">
            <i class="fa-solid fa-bars text-2xl"></i>
        </button>
    </div>

    <!-- Mobile Overlay -->
    <div x-show="open" x-transition.opacity @click="open = false" class="fixed inset-0 bg-slate-900/60 z-50 backdrop-blur-sm" style="display: none;"></div>

    <!-- Mobile Sidebar Panel -->
    <div x-show="open" 
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="-translate-x-full"
         x-transition:enter-end="translate-x-0"
         x-transition:leave="transition ease-in duration-300"
         x-transition:leave-start="translate-x-0"
         x-transition:leave-end="-translate-x-full"
         class="fixed top-0 left-0 h-full w-72 bg-white shadow-2xl z-50 overflow-y-auto flex flex-col" style="display: none;">
         
         <div class="p-5 border-b border-slate-100 flex justify-between items-center bg-slate-50 shrink-0">
            <h2 class="text-xl font-black text-slate-800 flex items-center gap-2"><i class="fa-solid fa-cube text-blue-600"></i> Menu</h2>
            <button @click="open = false"><i class="fa-solid fa-xmark text-2xl text-red-500"></i></button>
         </div>
         
         <nav class="p-4 space-y-1 flex-1 overflow-y-auto custom-scrollbar">
             
             <!-- MOBILE BACK TO ADMIN/ASM -->
             <?php if($is_impersonating): ?>
                <div class="bg-red-50 border border-red-200 rounded-2xl p-4 mb-5 shadow-sm text-center">
                    <p class="text-[10px] text-red-600 font-bold uppercase tracking-widest mb-2 flex items-center justify-center gap-1">
                        <i class="fa-solid fa-user-secret"></i> <?php echo ucfirst($imp_role); ?> Mode
                    </p>
                    <a href="<?php echo $back_link; ?>" class="flex items-center justify-center gap-2 w-full py-3 bg-red-600 hover:bg-red-700 text-white rounded-xl font-black shadow-md transition-all active:scale-95">
                        <i class="fa-solid fa-arrow-left"></i> <?php echo $back_text; ?>
                    </a>
                </div>
             <?php endif; ?>

             <!-- 🔥 DYNAMIC MOBILE LINKS (Granular) 🔥 -->
             <?php 
                if (!empty($perms['dash_admin'])) echo renderSidebarLink('dashboard_admin.php', 'fa-solid fa-gauge-high', 'Admin Dashboard', $current_page);
                if (!empty($perms['dash_asm'])) echo renderSidebarLink('dashboard_asm.php', 'fa-solid fa-route', 'Area Dashboard', $current_page);
                
                if (!empty($perms['menu_invoice']) || !empty($perms['menu_all_inv']) || !empty($perms['menu_return'])) {
                    echo "<div class='text-[10px] font-bold text-slate-400 uppercase tracking-widest px-4 mt-6 mb-2'>Sales</div>";
                    if (!empty($perms['menu_invoice'])) echo renderSidebarLink('invoice.php', 'fa-solid fa-file-invoice-dollar', 'Create Invoice', $current_page);
                    if (!empty($perms['menu_all_inv'])) echo renderSidebarLink('all_invoices.php', 'fa-solid fa-list-check', 'All Invoices', $current_page);
                    if (!empty($perms['menu_return'])) echo renderSidebarLink('return.php', 'fa-solid fa-rotate-left', 'Return Items', $current_page);
                }
                
                if (!empty($perms['menu_products']) || !empty($perms['menu_stock_in'])) {
                    echo "<div class='text-[10px] font-bold text-slate-400 uppercase tracking-widest px-4 mt-6 mb-2'>Inventory</div>";
                    if (!empty($perms['menu_products'])) echo renderSidebarLink('product.php', 'fa-solid fa-tags', 'Products', $current_page);
                    if (!empty($perms['menu_stock_in'])) echo renderSidebarLink('stock_in.php', 'fa-solid fa-truck-ramp-box', 'Stock In', $current_page);
                }
                
                if (!empty($perms['menu_perf']) || !empty($perms['menu_att'])) {
                    echo "<div class='text-[10px] font-bold text-blue-500 uppercase tracking-widest px-4 mt-6 mb-2'>Monitoring</div>";
                    if (!empty($perms['menu_perf'])) echo renderSidebarLink('performance.php', 'fa-solid fa-ranking-star', 'Performance Board', $current_page);
                    if (!empty($perms['menu_att'])) echo renderSidebarLink('manage.php', 'fa-solid fa-map-location-dot', 'Attendance & GPS', $current_page);
                }
                
                if (!empty($perms['menu_acc'])) {
                    echo "<div class='text-[10px] font-bold text-emerald-500 uppercase tracking-widest px-4 mt-6 mb-2'>Finance</div>";
                    echo renderSidebarLink('acc.php', 'fa-solid fa-vault', 'Accounts Module', $current_page);
                }
                
                if (!empty($perms['menu_shops']) || !empty($perms['menu_users']) || !empty($perms['menu_reports'])) {
                    echo "<div class='text-[10px] font-bold text-slate-400 uppercase tracking-widest px-4 mt-6 mb-2'>Manage</div>";
                    if (!empty($perms['menu_shops'])) echo renderSidebarLink('shops.php', 'fa-solid fa-store', 'Shops Directory', $current_page);
                    if (!empty($perms['menu_users'])) echo renderSidebarLink('user.php', 'fa-solid fa-users', 'System Users', $current_page);
                    if (!empty($perms['menu_reports'])) echo renderSidebarLink('reports.php', 'fa-solid fa-chart-pie', 'LTQT Reports', $current_page);
                }
                
                // My Dashboard Routing
                if (!empty($perms['dash_retail'])) {
                    echo "<div class='text-[10px] font-bold text-orange-400 uppercase tracking-widest px-4 mt-6 mb-2'>Shop App</div>";
                    echo renderSidebarLink($dash_target, 'fa-solid fa-store', 'My Dashboard', $current_page);
                }
             ?>
         </nav>

         <!-- MOBILE LOGOUT -->
         <div class="p-4 border-t border-slate-100 bg-white shrink-0">
             <a href="logout.php" class="flex items-center justify-center gap-3 p-3 bg-red-50 hover:bg-red-500 hover:text-white text-red-500 font-bold rounded-xl transition-all active:scale-95">
                 <i class="fa-solid fa-power-off"></i> Logout
             </a>
         </div>
    </div>
</div>

<!-- ========================================== -->
<!-- === DESKTOP SIDEBAR === -->
<!-- ========================================== -->
<aside class="hidden md:flex flex-col w-72 h-screen fixed top-0 left-0 bg-white border-r border-slate-200 z-40 transition-all duration-300">
    <div class="h-20 flex items-center justify-center border-b border-slate-100 shrink-0">
        <h2 class="text-2xl font-black text-slate-800 tracking-wide flex items-center gap-3">
            <i class="fa-solid fa-cube text-blue-600"></i> SHADOW
        </h2>
    </div>

    <!-- DESKTOP BACK TO ADMIN/ASM -->
    <?php if($is_impersonating): ?>
    <div class="px-4 pt-6 pb-2 shrink-0">
        <div class="bg-red-50 border border-red-200 rounded-2xl p-4 shadow-sm text-center">
            <p class="text-[10px] text-red-600 font-bold uppercase tracking-widest mb-2">Impersonation Mode</p>
            <a href="<?php echo $back_link; ?>" class="flex items-center justify-center gap-2 w-full py-3 bg-red-600 text-white rounded-xl font-black hover:bg-red-700 transition-all shadow-md active:scale-95">
                <i class="fa-solid fa-arrow-left"></i> <?php echo $back_text; ?>
            </a>
        </div>
    </div>
    <?php endif; ?>

    <nav class="flex-1 overflow-y-auto scrollbar-hide p-4 space-y-1">
        <?php 
        // 🔥 DYNAMIC MENU RENDERING BASED ON STRICT PERMISSIONS 🔥
        
        if (!empty($perms['dash_admin'])) echo renderSidebarLink('dashboard_admin.php', 'fa-solid fa-gauge-high', 'Admin Dashboard', $current_page);
        if (!empty($perms['dash_asm'])) echo renderSidebarLink('dashboard_asm.php', 'fa-solid fa-route', 'Area Dashboard', $current_page);
        
        if (!empty($perms['menu_invoice']) || !empty($perms['menu_all_inv']) || !empty($perms['menu_return'])) {
            echo "<div class='text-[10px] font-bold text-slate-400 uppercase tracking-widest px-4 mt-6 mb-2'>Sales</div>";
            if (!empty($perms['menu_invoice'])) echo renderSidebarLink('invoice.php', 'fa-solid fa-file-invoice-dollar', 'Create Invoice', $current_page);
            if (!empty($perms['menu_all_inv'])) echo renderSidebarLink('all_invoices.php', 'fa-solid fa-list-check', 'All Invoices', $current_page);
            if (!empty($perms['menu_return'])) echo renderSidebarLink('return.php', 'fa-solid fa-rotate-left', 'Return Items', $current_page);
        }
        
        if (!empty($perms['menu_products']) || !empty($perms['menu_stock_in'])) {
            echo "<div class='text-[10px] font-bold text-slate-400 uppercase tracking-widest px-4 mt-6 mb-2'>Inventory</div>";
            if (!empty($perms['menu_products'])) echo renderSidebarLink('product.php', 'fa-solid fa-tags', 'Products', $current_page);
            if (!empty($perms['menu_stock_in'])) echo renderSidebarLink('stock_in.php', 'fa-solid fa-truck-ramp-box', 'Stock In', $current_page);
        }
        
        if (!empty($perms['menu_perf']) || !empty($perms['menu_att'])) {
            echo "<div class='text-[10px] font-bold text-blue-500 uppercase tracking-widest px-4 mt-6 mb-2'>Monitoring</div>";
            if (!empty($perms['menu_perf'])) echo renderSidebarLink('performance.php', 'fa-solid fa-ranking-star', 'Performance Board', $current_page);
            if (!empty($perms['menu_att'])) echo renderSidebarLink('manage.php', 'fa-solid fa-map-location-dot', 'Attendance & GPS', $current_page);
        }
        
        if (!empty($perms['menu_acc'])) {
            echo "<div class='text-[10px] font-bold text-emerald-500 uppercase tracking-widest px-4 mt-6 mb-2'>Finance</div>";
            echo renderSidebarLink('acc.php', 'fa-solid fa-vault', 'Accounts Module', $current_page);
        }
        
        if (!empty($perms['menu_shops']) || !empty($perms['menu_users']) || !empty($perms['menu_reports'])) {
            echo "<div class='text-[10px] font-bold text-slate-400 uppercase tracking-widest px-4 mt-6 mb-2'>Manage</div>";
            if (!empty($perms['menu_shops'])) echo renderSidebarLink('shops.php', 'fa-solid fa-store', 'Shops Directory', $current_page);
            if (!empty($perms['menu_users'])) echo renderSidebarLink('user.php', 'fa-solid fa-users', 'System Users', $current_page);
            if (!empty($perms['menu_reports'])) echo renderSidebarLink('reports.php', 'fa-solid fa-chart-pie', 'LTQT Reports', $current_page);
        }
        
        // My Dashboard Routing
        if (!empty($perms['dash_retail'])) {
            echo "<div class='text-[10px] font-bold text-orange-400 uppercase tracking-widest px-4 mt-6 mb-2'>Shop App</div>";
            echo renderSidebarLink($dash_target, 'fa-solid fa-store', 'My Dashboard', $current_page);
        }
        ?>
    </nav>
    
    <!-- DESKTOP LOGOUT -->
    <div class="p-4 border-t border-slate-100 bg-white shrink-0 relative z-50">
        <a href="logout.php" class="flex items-center justify-center gap-3 px-4 py-3 bg-red-50 text-red-500 font-bold hover:bg-red-500 hover:text-white rounded-xl transition-all shadow-sm active:scale-95 cursor-pointer">
            <i class="fa-solid fa-power-off"></i> Logout
        </a>
    </div>
</aside>