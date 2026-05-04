<?php
session_start();
include 'db.php';

// === 🛠️ AUTO-HEAL SESSION PERMISSIONS ===
$perms = $_SESSION['perms'] ?? [];
if (!isset($perms['dash_admin']) && isset($_SESSION['user_id'])) {
    $r = $_SESSION['role'] ?? 'guest';
    $perms = [
        'dash_admin' => ($r == 'admin'), 'dash_asm' => ($r == 'asm' || $r == 'supervisor'),
        'menu_invoice' => ($r == 'admin'), 'menu_all_inv' => ($r == 'admin'), 'menu_return' => ($r == 'admin'),
        'menu_products' => ($r == 'admin'), 'menu_stock_in' => ($r == 'admin'),
        'menu_perf' => ($r == 'admin'), 'menu_att' => ($r == 'admin' || $r == 'asm' || $r == 'supervisor'),
        'menu_acc' => ($r == 'admin' || $r == 'accounts'), 'menu_shops' => ($r == 'admin' || $r == 'asm' || $r == 'supervisor'),
        'menu_users' => ($r == 'admin'), 'menu_reports' => ($r == 'admin'),
        'act_login_shop' => ($r == 'admin' || $r == 'asm' || $r == 'supervisor'),
        'act_login_user' => ($r == 'admin'), 'act_pos_sale' => ($r == 'retail' || $r == 'shop'),
        'act_end_stock' => ($r == 'retail' || $r == 'shop'), 'act_edit_inv' => ($r == 'admin'), 'act_del_inv' => ($r == 'admin')
    ];
    $_SESSION['perms'] = $perms;
}
$active_perms = $_SESSION['perms'];

// 🔥 STRICT PERMISSION CHECK 🔥
if (!isset($_SESSION['user_id']) || empty($active_perms['menu_shops'])) {
    header("Location: login.php");
    exit();
}

$current_role = $_SESSION['role'];
$current_user_id = $_SESSION['user_id'];
$message = "";

// === 🔥 AUTO-HEAL: UPGRADE DB FOR MULTI-ASM & OTHER COLUMNS ===
$conn->query("ALTER TABLE users MODIFY COLUMN margin_percent DECIMAL(10,5) DEFAULT 0.00000");

// Convert parent_id to VARCHAR to hold multiple IDs like "1,4,5"
$conn->query("ALTER TABLE users MODIFY COLUMN parent_id VARCHAR(255) DEFAULT NULL");

$check_phone = $conn->query("SHOW COLUMNS FROM users LIKE 'phone'");
if ($check_phone && $check_phone->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD COLUMN phone VARCHAR(20) NULL AFTER full_name");
}

$check_owner_name = $conn->query("SHOW COLUMNS FROM users LIKE 'owner_name'");
if ($check_owner_name && $check_owner_name->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD COLUMN owner_name VARCHAR(100) NULL AFTER full_name");
}

$check_owner_phone = $conn->query("SHOW COLUMNS FROM users LIKE 'owner_phone'");
if ($check_owner_phone && $check_owner_phone->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD COLUMN owner_phone VARCHAR(20) NULL AFTER phone");
}

// =================================================================
// 🚀 HANDLE LOGIN AS SHOP (IMPERSONATION)
// =================================================================
if (isset($_GET['login_as'])) {
    
    if (empty($active_perms['act_login_shop'])) {
        die("<h1>Access Denied!</h1><p>Admin has disabled your permission to login to shops.</p><a href='shops.php' style='color:blue;'>Go Back</a>");
    }

    $shop_id = intval($_GET['login_as']);

    $tgt_q = $conn->query("SELECT id, role, permissions, parent_id FROM users WHERE id = $shop_id AND role IN ('shop', 'retail')");
    if ($tgt_q->num_rows == 0) die("Target is not a valid shop.");
    $tgt = $tgt_q->fetch_assoc();
    $tgt_role = $tgt['role'];

    // If ASM, verify they are ONE OF the assigned ASMs (Using FIND_IN_SET)
    if ($current_role == 'asm' || $current_role == 'supervisor') {
        $parent_ids_arr = !empty($tgt['parent_id']) ? explode(',', $tgt['parent_id']) : [];
        if (!in_array((string)$current_user_id, $parent_ids_arr)) {
            die("<h1>Access Denied!</h1><p>You can only log into your assigned shops.</p><a href='shops.php' style='color:blue;'>Go Back</a>");
        }
    } 
    
    $_SESSION['impersonator'] = $_SESSION['user_id']; 
    $_SESSION['impersonator_role'] = $_SESSION['role'];
    $_SESSION['impersonator_perms'] = $_SESSION['perms']; 
    
    $_SESSION['user_id'] = $shop_id;
    $_SESSION['role'] = $tgt_role;
    
    $shop_perms = !empty($tgt['permissions']) ? json_decode($tgt['permissions'], true) : [];
    
    if ($_SESSION['impersonator_role'] === 'admin') {
        $shop_perms['act_pos_sale'] = true;
        $shop_perms['act_end_stock'] = true;
        $shop_perms['tab_pos'] = true;
        $shop_perms['tab_history'] = true;
        $shop_perms['tab_stock'] = true;
        $shop_perms['tab_accounts'] = true;
        $shop_perms['tab_end_stock'] = true;
        $shop_perms['dash_retail'] = true;
    } else {
        $shop_perms['act_pos_sale'] = !empty($active_perms['act_pos_sale']); 
        $shop_perms['act_end_stock'] = !empty($active_perms['act_end_stock']); 
        $shop_perms['dash_retail'] = true;
    }
    $_SESSION['perms'] = $shop_perms;
    
    if ($tgt_role == 'shop') header("Location: dashboard_shop.php");
    else header("Location: dashboard_retail.php");
    exit();
}

// =================================================================
// 🛠️ HANDLE SHOP UPDATE (EDIT) - FIXED USERNAME & PASSWORD BUG
// =================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_shop'])) {
    
    $edit_id = intval($_POST['edit_id']);
    $role = $_POST['role']; // 'shop' or 'retail'
    $shop_name = trim($_POST['shop_name']);
    $full_name = trim($_POST['full_name']); // BP/Manager Name
    $owner_name = trim($_POST['owner_name']);
    $phone = trim($_POST['phone']); 
    $owner_phone = trim($_POST['owner_phone']); 
    $address = trim($_POST['address']);
    $username = trim($_POST['username']);
    $margin = floatval($_POST['margin_percent']);
    $new_password = $_POST['new_password'];
    
    // Process Multi-ASM Logic
    $p1 = $_POST['parent_id_1'] ?? '';
    $p2 = $_POST['parent_id_2'] ?? '';
    $p3 = $_POST['parent_id_3'] ?? '';
    $p4 = $_POST['parent_id_4'] ?? '';
    $p5 = $_POST['parent_id_5'] ?? '';
    
    $parents_arr = array_filter([$p1, $p2, $p3, $p4, $p5], function($v) { return !empty($v); });
    $parents_arr = array_unique($parents_arr); // Remove duplicates if Admin selects same ASM twice
    $parent_id_val = empty($parents_arr) ? NULL : implode(',', $parents_arr);

    // Check duplicate username
    $check_stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
    $check_stmt->bind_param("si", $username, $edit_id);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows > 0) {
        $message = "<div class='bg-red-100 text-red-700 p-4 rounded-xl mb-4 font-bold border border-red-200 shadow-sm animate-fade-in-up'><i class='fa-solid fa-triangle-exclamation mr-2'></i> Error: Login ID already exists!</div>";
    } else {
        $conn->begin_transaction();
        try {
            // 🔥 FIX: ADDED `username=?` IN BOTH QUERIES TO ACTUALLY UPDATE IT 🔥
            if (!empty($new_password)) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET shop_name=?, full_name=?, owner_name=?, phone=?, owner_phone=?, address=?, margin_percent=?, parent_id=?, role=?, username=?, password=? WHERE id=?");
                $stmt->bind_param("ssssssdssssi", $shop_name, $full_name, $owner_name, $phone, $owner_phone, $address, $margin, $parent_id_val, $role, $username, $hashed_password, $edit_id);
            } else {
                $stmt = $conn->prepare("UPDATE users SET shop_name=?, full_name=?, owner_name=?, phone=?, owner_phone=?, address=?, margin_percent=?, parent_id=?, role=?, username=? WHERE id=?");
                $stmt->bind_param("ssssssdsssi", $shop_name, $full_name, $owner_name, $phone, $owner_phone, $address, $margin, $parent_id_val, $role, $username, $edit_id);
            }
            
            if (!$stmt->execute()) {
                throw new Exception($conn->error);
            }
            
            $conn->commit();
            $message = "<div class='bg-green-100 text-green-700 p-4 rounded-xl mb-4 font-bold flex items-center gap-2 border border-green-200 shadow-sm animate-fade-in-up'><i class='fa-solid fa-circle-check text-lg'></i> Shop Details & Login Updated Successfully!</div>";
        } catch (Exception $e) {
            $conn->rollback();
            $message = "<div class='bg-red-100 text-red-700 p-4 rounded-xl mb-4 font-bold border border-red-200 shadow-sm animate-fade-in-up'><i class='fa-solid fa-triangle-exclamation mr-2'></i> Database Error: " . $e->getMessage() . "</div>";
        }
    }
}

// === FETCH DATA FOR UI ===
$asms_q = $conn->query("SELECT id, full_name, role FROM users WHERE role IN ('asm', 'supervisor') ORDER BY role ASC, full_name ASC");
$asms = [];
$asm_map = []; // Useful for displaying names by IDs
if($asms_q) { 
    while($a = $asms_q->fetch_assoc()) { 
        $asms[] = $a; 
        $asm_map[$a['id']] = ['name' => $a['full_name'], 'role' => $a['role']];
    } 
}

// Build Shop Query using FIND_IN_SET for multi-ASM support
$sql_shops = "
    SELECT s.*, 
    COALESCE((SELECT SUM(quantity) FROM shop_stocks WHERE shop_id = s.id), 0) as total_stock
    FROM users s 
    WHERE s.role IN ('shop', 'retail')
";
if ($current_role == 'admin') {
    $sql_shops .= " ORDER BY s.shop_name ASC";
} else {
    // If ASM, only show shops where their ID is within the parent_id comma-separated string
    $sql_shops .= " AND FIND_IN_SET($current_user_id, s.parent_id) > 0 ORDER BY s.shop_name ASC";
}
$shops_result = $conn->query($sql_shops);

$shops_data = [];
$count_all = 0;
$count_mt = 0; 
$count_rt = 0; 

if ($shops_result && $shops_result->num_rows > 0) {
    while($row = $shops_result->fetch_assoc()) {
        $shops_data[] = $row;
        $count_all++;
        if($row['role'] == 'shop') $count_mt++;
        if($row['role'] == 'retail') $count_rt++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Shops Directory</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { -webkit-tap-highlight-color: transparent; }
        .animate-fade-in-up { animation: fadeInUp 0.4s ease-out forwards; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px;}
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .scrollbar-hide::-webkit-scrollbar { display: none; }
        .scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }
        .hide-row { display: none !important; }
        .line-clamp-2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        input[type=number]::-webkit-inner-spin-button, input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased selection:bg-blue-200">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-3 md:p-8 pt-24 md:pt-8 min-h-screen">
        
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4 animate-fade-in-up">
            <div>
                <h1 class="text-2xl md:text-3xl font-black text-slate-800 tracking-tight"><i class="fa-solid fa-store text-blue-600 mr-2"></i> Shops Directory</h1>
                <p class="text-slate-500 mt-1 font-medium text-xs md:text-sm">Manage Retail and Modern Trade (BP) Outlets.</p>
            </div>
            
            <div class="w-full md:w-auto shrink-0 flex gap-3">
                <?php if($current_role == 'admin' || $current_role == 'asm'): ?>
                <a href="create_user.php" class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-3 rounded-xl font-bold shadow-lg shadow-blue-500/30 transition-all transform active:scale-95 flex items-center justify-center gap-2 w-full md:w-auto text-sm">
                    <i class="fa-solid fa-plus"></i> Add New Shop
                </a>
                <?php endif; ?>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- 🔥 SMART FILTER TABS 🔥 -->
        <div class="flex space-x-2 mb-4 bg-white p-1.5 rounded-xl shadow-sm border border-slate-100 overflow-x-auto scrollbar-hide animate-fade-in-up" style="animation-delay: 0.1s;">
            <button onclick="filterShops('all')" id="btn_all" class="filter-btn flex-1 min-w-[100px] py-2.5 px-3 rounded-lg font-bold text-xs md:text-sm transition-all whitespace-nowrap active:scale-95 flex items-center justify-center gap-1.5 bg-slate-800 text-white shadow-md">
                <i class="fa-solid fa-layer-group"></i> All (<?php echo $count_all; ?>)
            </button>
            <button onclick="filterShops('shop')" id="btn_shop" class="filter-btn flex-1 min-w-[120px] py-2.5 px-3 rounded-lg font-bold text-xs md:text-sm transition-all whitespace-nowrap active:scale-95 flex items-center justify-center gap-1.5 text-slate-500 hover:bg-slate-50">
                <i class="fa-solid fa-store"></i> Modern Trade (<?php echo $count_mt; ?>)
            </button>
            <button onclick="filterShops('retail')" id="btn_retail" class="filter-btn flex-1 min-w-[120px] py-2.5 px-3 rounded-lg font-bold text-xs md:text-sm transition-all whitespace-nowrap active:scale-95 flex items-center justify-center gap-1.5 text-slate-500 hover:bg-slate-50">
                <i class="fa-solid fa-shop"></i> Retail (<?php echo $count_rt; ?>)
            </button>
        </div>

        <!-- Search Bar -->
        <div class="bg-white p-2.5 md:p-3 rounded-2xl shadow-sm border border-slate-200 mb-6 sticky top-[80px] md:top-4 z-30 animate-fade-in-up" style="animation-delay: 0.1s;">
            <div class="relative">
                <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                <input type="text" id="searchInput" oninput="applyFilters()" placeholder="Search name, phone, or ID..." class="w-full pl-12 pr-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 font-bold text-sm md:text-base transition-all shadow-inner">
            </div>
        </div>

        <!-- === SMART CARD LIST FOR MOBILE & DESKTOP === -->
        <div id="shopListContainer" class="flex flex-col gap-4 md:gap-5 animate-fade-in-up" style="animation-delay: 0.2s;">
            
            <?php if(!empty($shops_data)): foreach($shops_data as $row): 
                $display_margin = floatval($row['margin_percent']);
                
                // Fetch ASM Names for search and display
                $p_ids = !empty($row['parent_id']) ? array_filter(explode(',', $row['parent_id'])) : [];
                $asm_names_for_search = "";
                foreach($p_ids as $pid) {
                    if(isset($asm_map[$pid])) $asm_names_for_search .= $asm_map[$pid]['name'] . " ";
                }

                $search_text = strtolower($row['shop_name'] . ' ' . $row['full_name'] . ' ' . ($row['owner_name']??'') . ' ' . $row['username'] . ' ' . $row['phone'] . ' ' . $row['owner_phone'] . ' ' . $asm_names_for_search);
                
                $is_retail = ($row['role'] == 'retail');
                $bg_accent = $is_retail ? 'bg-purple-500' : 'bg-blue-500';
                $badge_bg = $is_retail ? 'bg-purple-50' : 'bg-blue-50';
                $badge_text = $is_retail ? 'text-purple-600' : 'text-blue-600';
                $badge_border = $is_retail ? 'border-purple-100' : 'border-blue-100';
                $badge_icon = $is_retail ? 'fa-shop' : 'fa-store';
                $badge_label = $is_retail ? 'Retail Shop' : 'Modern Trade';
            ?>
                <div class="shop-row bg-white rounded-3xl p-4 md:p-5 shadow-sm border border-slate-200 hover:shadow-lg transition-all relative overflow-hidden group" 
                     data-role="<?php echo $row['role']; ?>" 
                     data-search="<?php echo htmlspecialchars($search_text); ?>">
                    
                    <!-- Accent Line -->
                    <div class="absolute left-0 top-0 bottom-0 w-1.5 <?php echo $bg_accent; ?>"></div>

                    <div class="flex flex-col lg:grid lg:grid-cols-12 gap-4 lg:gap-6 pl-2">
                        
                        <!-- 1. Identity & Type -->
                        <div class="lg:col-span-3 flex flex-col justify-center">
                            <div class="flex justify-between items-start gap-2 mb-2">
                                <h3 class="font-black text-slate-800 text-lg leading-tight"><?php echo htmlspecialchars($row['shop_name']); ?></h3>
                                <!-- Mobile Badge -->
                                <div class="lg:hidden shrink-0 mt-0.5">
                                    <span class="<?php echo $badge_bg; ?> <?php echo $badge_text; ?> px-2 py-1 rounded-lg text-[9px] font-black uppercase tracking-widest border <?php echo $badge_border; ?> shadow-sm flex items-center gap-1">
                                        <i class="fa-solid <?php echo $badge_icon; ?>"></i> <?php echo $is_retail ? 'Retail' : 'BP Shop'; ?>
                                    </span>
                                </div>
                            </div>
                            <p class="text-[11px] md:text-xs text-slate-500 font-bold uppercase tracking-wide mb-2"><i class="fa-solid fa-user-tag text-slate-400 mr-1"></i> <?php echo $is_retail ? 'Manager' : 'BP'; ?>: <span class="text-slate-700"><?php echo htmlspecialchars($row['full_name']); ?></span></p>
                            
                            <div class="flex items-center gap-3">
                                <span class="text-[10px] text-slate-500 font-mono font-bold bg-slate-100 border border-slate-200 px-2.5 py-1 rounded-lg shadow-inner tracking-widest">ID: <?php echo htmlspecialchars($row['username']); ?></span>
                                <!-- Desktop Badge -->
                                <div class="hidden lg:block">
                                    <span class="<?php echo $badge_bg; ?> <?php echo $badge_text; ?> px-3 py-1 rounded-lg text-[10px] font-black uppercase tracking-widest border <?php echo $badge_border; ?>">
                                        <i class="fa-solid <?php echo $badge_icon; ?> mr-1.5"></i> <?php echo $badge_label; ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- 2. Dual Contact & Address (Direct Calling) -->
                        <div class="lg:col-span-4 bg-slate-50 p-3 rounded-2xl border border-slate-100 shadow-inner flex flex-col justify-center gap-3">
                            <!-- BP/Manager Phone -->
                            <div class="flex items-center justify-between">
                                <div>
                                    <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest leading-none mb-1">BP / Manager Phone</p>
                                    <?php if(!empty($row['phone'])): ?>
                                        <a href="tel:<?php echo htmlspecialchars($row['phone']); ?>" class="font-mono text-sm md:text-base font-black text-blue-600 hover:text-blue-800 hover:underline transition-colors leading-none"><i class="fa-solid fa-phone text-[10px] mr-1"></i><?php echo htmlspecialchars($row['phone']); ?></a>
                                    <?php else: ?>
                                        <span class="text-[11px] text-slate-400 italic font-medium leading-none">Not Added</span>
                                    <?php endif; ?>
                                </div>
                                <?php if(!empty($row['phone'])): ?>
                                <a href="tel:<?php echo htmlspecialchars($row['phone']); ?>" class="w-8 h-8 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center active:scale-90 transition-transform shadow-sm"><i class="fa-solid fa-phone-volume text-xs"></i></a>
                                <?php endif; ?>
                            </div>
                            <!-- Owner Phone & Name -->
                            <div class="flex items-center justify-between pt-2 border-t border-slate-200">
                                <div>
                                    <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest leading-none mb-1">Shop Owner: <span class="text-slate-600"><?php echo !empty($row['owner_name']) ? htmlspecialchars($row['owner_name']) : 'N/A'; ?></span></p>
                                    <?php if(!empty($row['owner_phone'])): ?>
                                        <a href="tel:<?php echo htmlspecialchars($row['owner_phone']); ?>" class="font-mono text-sm md:text-base font-black text-emerald-600 hover:text-emerald-800 hover:underline transition-colors leading-none"><i class="fa-solid fa-phone text-[10px] mr-1"></i><?php echo htmlspecialchars($row['owner_phone']); ?></a>
                                    <?php else: ?>
                                        <span class="text-[11px] text-slate-400 italic font-medium leading-none">Not Added</span>
                                    <?php endif; ?>
                                </div>
                                <?php if(!empty($row['owner_phone'])): ?>
                                <a href="tel:<?php echo htmlspecialchars($row['owner_phone']); ?>" class="w-8 h-8 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center active:scale-90 transition-transform shadow-sm"><i class="fa-solid fa-phone-volume text-xs"></i></a>
                                <?php endif; ?>
                            </div>
                            <!-- Address -->
                            <div class="flex items-start gap-2 pt-2 border-t border-slate-200">
                                <i class="fa-solid fa-location-dot text-slate-400 mt-1 text-xs"></i>
                                <p class="text-[11px] text-slate-600 font-medium line-clamp-2 leading-tight">
                                    <?php echo !empty($row['address']) ? htmlspecialchars($row['address']) : '<span class="italic text-slate-300">Address not updated</span>'; ?>
                                </p>
                            </div>
                        </div>

                        <!-- 3. Business Stats & Multi-ASM Hierarchy -->
                        <div class="lg:col-span-3 flex flex-col justify-center">
                            <div class="grid grid-cols-2 gap-2 mb-3">
                                <div class="text-center bg-white border border-slate-100 p-2 rounded-xl shadow-sm">
                                    <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest mb-1">Dues (TP)</p>
                                    <span class="font-black text-red-500 text-sm">৳<?php echo number_format($row['current_balance']); ?></span>
                                </div>
                                <div class="text-center bg-orange-50 border border-orange-100 p-2 rounded-xl shadow-sm">
                                    <p class="text-[9px] font-bold text-orange-500 uppercase tracking-widest mb-1">Margin</p>
                                    <span class="font-black text-orange-600 text-sm"><?php echo $display_margin; ?>%</span>
                                </div>
                            </div>
                            
                            <div class="bg-slate-50 p-2.5 rounded-xl border border-slate-100 flex flex-col lg:block shadow-inner h-full">
                                <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest mb-1.5"><i class="fa-solid fa-users-viewfinder mr-1"></i> Assigned Superiors</p>
                                <div class="flex flex-wrap gap-1.5 items-start mt-1">
                                    <?php 
                                    if(count($p_ids) > 0): 
                                        foreach($p_ids as $pid):
                                            if(isset($asm_map[$pid])):
                                    ?>
                                            <div class="bg-indigo-50 border border-indigo-100 text-indigo-700 px-2 py-1 rounded text-[9px] md:text-[10px] font-bold flex items-center gap-1 w-fit shadow-sm">
                                                <i class="fa-solid fa-user-tie"></i> 
                                                <?php echo htmlspecialchars($asm_map[$pid]['name']); ?>
                                                <span class="opacity-50 text-[8px] uppercase tracking-widest hidden lg:inline">(<?php echo substr($asm_map[$pid]['role'], 0, 3); ?>)</span>
                                            </div>
                                    <?php 
                                            endif;
                                        endforeach; 
                                    else: 
                                    ?>
                                        <span class="text-[9px] md:text-[10px] bg-white text-slate-400 px-2 py-1 rounded font-bold border border-slate-200 uppercase tracking-widest shadow-sm">Direct (Admin)</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        
                        <!-- 4. Actions -->
                        <div class="lg:col-span-2 flex flex-row sm:flex-row lg:flex-col justify-center gap-2 border-t border-slate-100 lg:border-none pt-3 lg:pt-0">
                            <!-- LOGIN BUTTON -->
                            <?php if(!empty($active_perms['act_login_shop'])): ?>
                            <a href="shops.php?login_as=<?php echo $row['id']; ?>" class="flex-1 lg:w-full bg-slate-800 hover:bg-slate-900 text-white px-3 py-3 rounded-xl text-xs font-black transition-all shadow-md flex justify-center items-center gap-2 active:scale-95 text-center">
                                <i class="fa-solid fa-right-to-bracket"></i> Login <span class="hidden sm:inline lg:hidden xl:inline">as Shop</span>
                            </a>
                            <?php endif; ?>
                            
                            <!-- EDIT BUTTON: ONLY ADMIN -->
                            <?php if($current_role == 'admin'): ?>
                                <button onclick="openEditModal(
                                    '<?php echo $row['id']; ?>', 
                                    '<?php echo $row['role']; ?>',
                                    '<?php echo addslashes($row['shop_name'] ?? ''); ?>', 
                                    '<?php echo addslashes($row['full_name'] ?? ''); ?>', 
                                    '<?php echo addslashes($row['owner_name'] ?? ''); ?>', 
                                    '<?php echo addslashes($row['phone'] ?? ''); ?>', 
                                    '<?php echo addslashes($row['owner_phone'] ?? ''); ?>', 
                                    '<?php echo addslashes($row['address'] ?? ''); ?>', 
                                    '<?php echo addslashes($row['username'] ?? ''); ?>',
                                    '<?php echo $display_margin; ?>', 
                                    '<?php echo addslashes($row['parent_id'] ?? ''); ?>'
                                )" class="flex-1 lg:w-full bg-white border-2 border-slate-200 hover:bg-blue-50 text-slate-600 hover:text-blue-600 hover:border-blue-300 px-3 py-3 rounded-xl text-xs font-black transition-all shadow-sm flex justify-center items-center gap-2 active:scale-95">
                                    <i class="fa-solid fa-pen"></i> Edit <span class="hidden sm:inline lg:hidden xl:inline">Details</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php 
                endforeach;
            else:
            ?>
                <div id="emptyDbRow" class="bg-white rounded-3xl border border-slate-200 p-10 md:p-12 text-center text-slate-400 flex flex-col items-center justify-center shadow-sm">
                    <div class="bg-slate-50 w-20 h-20 rounded-full flex items-center justify-center mb-4"><i class="fa-solid fa-store-slash text-3xl opacity-50"></i></div>
                    <span class="font-bold text-base md:text-lg text-slate-600">No shops created yet.</span>
                </div>
            <?php endif; ?>
            
            <!-- JS Empty State Row (Hidden by default) -->
            <div id="noResultsRow" class="hidden bg-white rounded-3xl border border-slate-200 p-10 md:p-12 text-center text-slate-400 flex flex-col items-center justify-center shadow-sm">
                <div class="bg-slate-50 w-20 h-20 rounded-full flex items-center justify-center mb-4"><i class="fa-solid fa-magnifying-glass text-3xl opacity-50"></i></div>
                <span class="font-bold text-base md:text-lg text-slate-600">No matching shops found</span>
                <p class="text-xs md:text-sm mt-1">Try adjusting your search or filters.</p>
            </div>
        </div>

        <!-- === EDIT SHOP MODAL (PREMIUM UI & MULTI ASM) === -->
        <?php if($current_role == 'admin'): ?>
        <div id="editShopModal" class="fixed inset-0 z-[100] overflow-y-auto hidden">
            <div class="fixed inset-0 bg-slate-900/70 backdrop-blur-sm transition-opacity" onclick="closeEditModal()"></div>
            <div class="flex items-center justify-center min-h-screen p-3 md:p-4 pointer-events-none">
                <div class="bg-white rounded-[2rem] shadow-2xl w-full max-w-3xl relative z-50 pointer-events-auto transform transition-all overflow-hidden animate-fade-in-up flex flex-col max-h-[90vh]">
                    
                    <!-- Header -->
                    <div class="bg-slate-900 px-5 md:px-6 py-4 md:py-5 flex justify-between items-center text-white shrink-0">
                        <h3 class="text-base md:text-xl font-black flex items-center gap-2 tracking-wide"><i class="fa-solid fa-store text-blue-400"></i> Edit Shop Details</h3>
                        <button type="button" onclick="closeEditModal()" class="w-8 h-8 flex items-center justify-center rounded-full hover:bg-white/10 transition-colors active:scale-90"><i class="fa-solid fa-xmark text-lg"></i></button>
                    </div>
                    
                    <form method="post" action="" class="p-5 md:p-8 space-y-5 overflow-y-auto custom-scrollbar flex-1">
                        <input type="hidden" name="update_shop" value="1">
                        <input type="hidden" name="edit_id" id="edit_id">
                        
                        <!-- Row 1: Type & Name -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:gap-5">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Shop Type</label>
                                <div class="relative">
                                    <select name="role" id="edit_role" required class="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-2xl focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-500/20 outline-none font-bold text-slate-800 transition-all appearance-none cursor-pointer shadow-inner text-sm">
                                        <option value="shop">Modern Trade (BP Shop)</option>
                                        <option value="retail">Retail Shop</option>
                                    </select>
                                    <i class="fa-solid fa-chevron-down absolute right-5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none text-xs"></i>
                                </div>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Shop Name</label>
                                <input type="text" name="shop_name" id="edit_shop_name" required class="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-2xl focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-500/20 outline-none font-black text-slate-800 transition-all shadow-inner text-sm">
                            </div>
                        </div>
                        
                        <!-- Row 2: BP Name & Owner Name -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:gap-5 pt-4 border-t border-slate-200/60">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">BP / Manager Name</label>
                                <input type="text" name="full_name" id="edit_full_name" required class="w-full p-3.5 bg-white border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 transition-all font-medium text-slate-700 shadow-sm text-sm">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Shop Owner Name</label>
                                <input type="text" name="owner_name" id="edit_owner_name" class="w-full p-3.5 bg-white border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 transition-all font-medium text-slate-700 shadow-sm text-sm placeholder:text-slate-300" placeholder="Optional">
                            </div>
                        </div>

                        <!-- Row 3: Address -->
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Shop Address</label>
                            <input type="text" name="address" id="edit_address" class="w-full p-3.5 bg-white border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none text-sm transition-all shadow-sm placeholder:text-slate-300" placeholder="Optional">
                        </div>

                        <!-- Row 4: Contact Information Box -->
                        <div class="bg-blue-50/50 border border-blue-100 p-4 md:p-5 rounded-2xl">
                            <h4 class="text-[11px] font-black text-blue-800 mb-4 uppercase tracking-widest flex items-center gap-2"><i class="fa-solid fa-address-book"></i> Contact Information</h4>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">BP / Manager Phone</label>
                                    <input type="tel" name="phone" id="edit_phone" placeholder="01XXXXXXXXX" class="w-full p-3.5 bg-white border border-slate-200 rounded-xl focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none font-mono font-bold text-blue-700 transition-all shadow-sm text-sm">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Shop Owner Phone</label>
                                    <input type="tel" name="owner_phone" id="edit_owner_phone" placeholder="01XXXXXXXXX" class="w-full p-3.5 bg-white border border-slate-200 rounded-xl focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 outline-none font-mono font-bold text-emerald-700 transition-all shadow-sm text-sm">
                                </div>
                            </div>
                        </div>

                        <!-- Row 5: Login Credentials -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:gap-5 pt-3 border-t border-slate-100">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Login ID (Username)</label>
                                <input type="text" name="username" id="edit_username" required autocomplete="off" class="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-2xl focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-500/20 outline-none font-mono font-bold text-slate-700 transition-all shadow-inner text-sm">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">New Password (Opt)</label>
                                <input type="text" name="new_password" autocomplete="off" class="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-2xl focus:border-blue-500 focus:bg-white focus:ring-2 focus:ring-blue-500/20 outline-none font-mono shadow-inner text-sm placeholder:font-sans placeholder:text-slate-400" placeholder="Leave blank to keep same">
                            </div>
                        </div>

                        <!-- Row 6: Multi ASM & Margin -->
                        <div class="pt-4 border-t border-slate-100 mt-2">
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                                <div class="md:col-span-1">
                                    <label class="block text-[10px] font-bold text-orange-500 uppercase tracking-widest mb-2 ml-1"><i class="fa-solid fa-percent mr-1"></i> Margin / Discount</label>
                                    <input type="number" step="0.00001" name="margin_percent" id="edit_margin" required class="w-full p-3.5 h-12 bg-orange-50 border border-orange-200 rounded-2xl focus:border-orange-500 focus:ring-2 focus:ring-orange-500/20 outline-none font-black text-xl text-orange-600 transition-all shadow-inner text-center">
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-[10px] font-bold text-blue-500 uppercase tracking-widest mb-2 ml-1"><i class="fa-solid fa-users-viewfinder mr-1"></i> Assign ASMs / Supervisors (Up to 5)</label>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <?php for($i=1; $i<=5; $i++): ?>
                                        <div class="relative">
                                            <select name="parent_id_<?php echo $i; ?>" id="edit_parent_id_<?php echo $i; ?>" class="w-full p-3 h-12 bg-white border border-slate-200 rounded-xl focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 outline-none appearance-none font-bold text-slate-700 transition-all cursor-pointer shadow-sm text-[11px] md:text-xs">
                                                <option value="">-- <?php echo $i==1 ? 'Primary ASM / Supervisor' : 'Add ASM / Supervisor '.$i; ?> --</option>
                                                <?php foreach($asms as $a): ?>
                                                    <option value="<?php echo $a['id']; ?>"><?php echo htmlspecialchars($a['full_name']); ?> (<?php echo ucfirst($a['role']); ?>)</option>
                                                <?php endforeach; ?>
                                            </select>
                                            <i class="fa-solid fa-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none text-[10px]"></i>
                                        </div>
                                        <?php endfor; ?>
                                    </div>
                                    <p class="text-[9px] text-slate-400 font-bold mt-2 ml-1 italic">* Select up to 5 members to manage this shop. The first is primary.</p>
                                </div>
                            </div>
                        </div>

                        <!-- Footer Actions -->
                        <div class="mt-6 flex flex-col sm:flex-row gap-3 pt-5 border-t border-slate-200 sticky bottom-0 bg-white pb-2">
                            <button type="button" onclick="closeEditModal()" class="w-full sm:w-1/3 py-3.5 bg-slate-100 text-slate-600 font-black text-sm rounded-2xl hover:bg-slate-200 transition-colors active:scale-95 order-2 sm:order-1">Cancel</button>
                            <button type="submit" name="update_shop" class="w-full sm:w-2/3 py-3.5 bg-blue-600 text-white font-black text-sm md:text-base rounded-2xl hover:bg-blue-700 shadow-xl shadow-blue-500/30 transition-transform active:scale-95 flex items-center justify-center gap-2 hover:-translate-y-1 order-1 sm:order-2"><i class="fa-solid fa-floppy-disk"></i> Save Shop Details</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <script>
            function openEditModal(id, role, shopName, fullName, ownerName, phone, ownerPhone, address, username, margin, parentIdsStr) {
                document.getElementById('edit_id').value = id;
                document.getElementById('edit_role').value = role;
                document.getElementById('edit_shop_name').value = shopName;
                document.getElementById('edit_full_name').value = fullName;
                document.getElementById('edit_owner_name').value = ownerName; 
                document.getElementById('edit_phone').value = phone; 
                document.getElementById('edit_owner_phone').value = ownerPhone;
                document.getElementById('edit_address').value = address;
                document.getElementById('edit_username').value = username;
                document.getElementById('edit_margin').value = margin;
                
                // Clear the 5 selects
                for(let i=1; i<=5; i++) {
                    let el = document.getElementById('edit_parent_id_' + i);
                    if(el) el.value = "";
                }
                
                // Assign multi-ASM IDs
                if (parentIdsStr && parentIdsStr.trim() !== "") {
                    let pIds = parentIdsStr.split(',');
                    for(let i=0; i<pIds.length; i++) {
                        if (i < 5) {
                            let el = document.getElementById('edit_parent_id_' + (i+1));
                            if(el) el.value = pIds[i].trim();
                        }
                    }
                }
                
                document.getElementById('editShopModal').classList.remove('hidden');
                document.body.style.overflow = 'hidden'; 
            }

            function closeEditModal() { 
                document.getElementById('editShopModal').classList.add('hidden'); 
                document.body.style.overflow = ''; 
            }

            document.addEventListener('keydown', function(event) {
                if (event.key === "Escape") closeEditModal();
            });

            // Filter logic
            let currentFilter = 'all';

            function filterShops(type) {
                currentFilter = type;
                document.querySelectorAll('.filter-btn').forEach(btn => {
                    btn.classList.remove('bg-slate-800', 'text-white', 'shadow-md');
                    btn.classList.add('text-slate-500', 'hover:bg-slate-50');
                });
                document.getElementById('btn_' + type).classList.remove('text-slate-500', 'hover:bg-slate-50');
                document.getElementById('btn_' + type).classList.add('bg-slate-800', 'text-white', 'shadow-md');
                applyFilters();
            }

            function applyFilters() {
                const query = document.getElementById('searchInput').value.toLowerCase();
                const rows = document.querySelectorAll('.shop-row');
                let visibleCount = 0;

                rows.forEach(row => {
                    const role = row.getAttribute('data-role');
                    const searchData = row.getAttribute('data-search');
                    
                    let roleMatch = (currentFilter === 'all') || (role === currentFilter);
                    let textMatch = searchData.includes(query);

                    if (roleMatch && textMatch) {
                        row.style.display = '';
                        visibleCount++;
                    } else {
                        row.style.display = 'none';
                    }
                });

                const noResultsRow = document.getElementById('noResultsRow');
                const emptyDbRow = document.getElementById('emptyDbRow');
                
                if(emptyDbRow) return; 
                
                if (visibleCount === 0) noResultsRow.classList.remove('hidden');
                else noResultsRow.classList.add('hidden');
            }
        </script>
        <?php endif; ?>

    </main>
</body>
</html>