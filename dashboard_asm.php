<?php
ob_start();

// 🔥 PERSISTENT SESSION FIX FOR WEBVIEW APP (Keep logged in for 30 Days) 🔥
ini_set('session.cookie_lifetime', 2592000); 
ini_set('session.gc_maxlifetime', 2592000); 
session_set_cookie_params(2592000);

session_start();

// 🔥 Set BD Timezone
date_default_timezone_set('Asia/Dhaka');

include 'db.php';
mysqli_report(MYSQLI_REPORT_OFF);

// Force MySQL Timezone
$conn->query("SET time_zone = '+06:00'");

// =================================================================
// 🚀 1. STRICT PERMISSION & ANTI-LOOP CHECK
// =================================================================
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$active_perms = $_SESSION['perms'] ?? [];

// 🔥 ANTI-LOOP FIX
if (empty($active_perms['dash_asm']) && $_SESSION['role'] !== 'admin') {
    session_destroy();
    die("
    <div style='text-align:center; padding:50px; font-family:sans-serif; background:#f8fafc; height:100vh;'>
        <h2 style='color:#ef4444; font-size:24px;'>Access Denied</h2>
        <p style='color:#64748b; margin-top:10px;'>Your account does not have permission to access the Area Dashboard.</p>
        <br><a href='login.php' style='display:inline-block; padding:10px 20px; background:#3b82f6; color:white; text-decoration:none; border-radius:8px; font-weight:bold;'>Login Again</a>
    </div>");
}

$asm_id = $_SESSION['user_id'];
$asm_name = $_SESSION['full_name'] ?? 'Manager';
$role_title = ($_SESSION['role'] == 'supervisor') ? 'Supervisor' : 'ASM';
$today = date('Y-m-d');
$message = "";

// Fetch current user details
$asm_info = $conn->query("SELECT username FROM users WHERE id = $asm_id")->fetch_assoc();
$my_username = $asm_info['username'] ?? '';

// =================================================================
// 🛠️ HANDLE PROFILE UPDATE
// =================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) {
    $n_name = trim($_POST['full_name']);
    $n_user = trim($_POST['username']);
    $n_pass = $_POST['new_password'];

    $chk = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
    $chk->bind_param("si", $n_user, $asm_id);
    $chk->execute();
    if ($chk->get_result()->num_rows > 0) {
        $message = "<div class='bg-red-100 p-3 md:p-4 text-red-700 rounded-xl mb-4 shadow-sm text-xs md:text-sm font-bold flex items-center gap-2 animate-fade-in-up'><i class='fa-solid fa-triangle-exclamation'></i> Username already taken!</div>";
    } else {
        if (!empty($n_pass)) {
            $hash = password_hash($n_pass, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE users SET full_name=?, username=?, password=? WHERE id=?");
            $upd->bind_param("sssi", $n_name, $n_user, $hash, $asm_id);
        } else {
            $upd = $conn->prepare("UPDATE users SET full_name=?, username=? WHERE id=?");
            $upd->bind_param("ssi", $n_name, $n_user, $asm_id);
        }
        
        if ($upd->execute()) {
            $_SESSION['full_name'] = $n_name;
            $asm_name = $n_name;
            $my_username = $n_user;
            $message = "<div class='bg-green-100 p-3 md:p-4 text-green-700 rounded-xl mb-4 shadow-sm font-bold text-xs md:text-sm flex items-center gap-2 animate-fade-in-up'><i class='fa-solid fa-check-circle'></i> Profile updated!</div>";
        } else {
            $message = "<div class='bg-red-100 p-3 md:p-4 text-red-700 rounded-xl mb-4 shadow-sm font-bold text-xs md:text-sm animate-fade-in-up'>Error updating profile.</div>";
        }
    }
}

// =================================================================
// 🚀 2. HANDLE 'BACK TO ORIGIN'
// =================================================================
if (isset($_GET['action']) && $_GET['action'] == 'back_to_admin') {
    if (isset($_SESSION['impersonator'])) {
        $_SESSION['user_id'] = $_SESSION['impersonator'];
        $original_role = isset($_SESSION['impersonator_role']) ? $_SESSION['impersonator_role'] : 'admin';
        $_SESSION['role'] = $original_role; 
        
        if (isset($_SESSION['impersonator_perms'])) {
            $_SESSION['perms'] = $_SESSION['impersonator_perms'];
        }
        
        unset($_SESSION['impersonator'], $_SESSION['impersonator_role'], $_SESSION['impersonator_perms']);
        
        if ($original_role == 'admin') header("Location: user.php"); 
        else header("Location: dashboard_asm.php"); 
        exit();
    }
}

// =================================================================
// 🚀 3. HANDLE LOGIN AS SHOP (ASM TO RETAIL/BP ACCOUNT)
// =================================================================
if (isset($_GET['login_as'])) {
    if (empty($active_perms['act_login_shop'])) {
        die("<h1>Access Denied!</h1><p>Admin has disabled your permission to login to shops.</p><a href='dashboard_asm.php' style='color:blue;'>Go Back</a>");
    }

    $login_shop_id = intval($_GET['login_as']);
    // 🔥 FIXED: Using FIND_IN_SET for Multi-ASM support
    $check_shop = $conn->query("SELECT id, role, permissions FROM users WHERE id = $login_shop_id AND FIND_IN_SET($asm_id, parent_id) > 0 AND role IN ('shop', 'retail')");
    
    if ($check_shop && $check_shop->num_rows > 0) {
        $tgt = $check_shop->fetch_assoc();

        if (!isset($_SESSION['impersonator'])) {
            $_SESSION['impersonator'] = $_SESSION['user_id'];
            $_SESSION['impersonator_role'] = $_SESSION['role']; 
            $_SESSION['impersonator_perms'] = $_SESSION['perms']; 
        }
        
        $_SESSION['user_id'] = $login_shop_id;
        $_SESSION['role'] = $tgt['role'];
        
        $shop_perms = !empty($tgt['permissions']) ? json_decode($tgt['permissions'], true) : [];
        $shop_perms['dash_retail'] = true;
        $shop_perms['tab_pos'] = !empty($active_perms['act_pos_sale']) ? ($shop_perms['tab_pos'] ?? false) : false; 
        $shop_perms['tab_end_stock'] = !empty($active_perms['act_end_stock']) ? ($shop_perms['tab_end_stock'] ?? false) : false; 
        
        $_SESSION['perms'] = $shop_perms;

        if ($tgt['role'] == 'shop') header("Location: dashboard_shop.php");
        else header("Location: dashboard_retail.php");
        exit();
    } else {
        die("<h1>Access Denied!</h1><p>You can only log into your assigned shops.</p><a href='dashboard_asm.php' style='color:blue;'>Go Back</a>");
    }
}

// =================================================================
// 🛠️ AUTO-HEAL: ORDER REQUEST TABLES
// =================================================================
$conn->query("CREATE TABLE IF NOT EXISTS order_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    asm_id INT,
    shop_id INT,
    status ENUM('pending', 'processed', 'rejected') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$conn->query("CREATE TABLE IF NOT EXISTS order_request_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    request_id INT,
    product_id INT,
    quantity INT,
    FOREIGN KEY (request_id) REFERENCES order_requests(id) ON DELETE CASCADE
)");

// =================================================================
// 🚀 HANDLE ACTIONS (Check-in, Check-out, Order Request)
// =================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    if (isset($_POST['asm_checkin'])) {
        $shop_id = intval($_POST['shop_id']);
        $lat = $_POST['lat'] ?? 0;
        $lng = $_POST['lng'] ?? 0;
        $type = $_POST['type'] ?? 'manual';
        
        $dt = new DateTime('now');
        $dt->modify('-5 minutes');
        $now_date = $dt->format('Y-m-d');
        $now_time = $dt->format('Y-m-d H:i:s');

        $stmt = $conn->prepare("INSERT INTO asm_visits (asm_id, shop_id, visit_date, time_in, lat, lng) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iisssd", $asm_id, $shop_id, $now_date, $now_time, $lat, $lng);
        if ($stmt->execute()) {
            $msg_text = ($type == 'verified') ? "GPS Verified Check-In Successful!" : "Manual Check-In Logged!";
            $message = "<div class='bg-green-100 text-green-700 p-3 rounded-xl mb-4 shadow-sm font-bold text-[11px] md:text-sm text-center animate-fade-in-up'><i class='fa-solid fa-location-dot mr-1'></i> $msg_text</div>";
        }
    }

    if (isset($_POST['asm_checkout'])) {
        $visit_id = intval($_POST['visit_id']);
        $dt = new DateTime('now');
        $dt->modify('-5 minutes');
        $now_time = $dt->format('Y-m-d H:i:s');

        $stmt = $conn->prepare("UPDATE asm_visits SET time_out = ? WHERE id = ?");
        $stmt->bind_param("si", $now_time, $visit_id);
        if ($stmt->execute()) {
            $message = "<div class='bg-orange-100 text-orange-700 p-3 rounded-xl mb-4 shadow-sm font-bold text-[11px] md:text-sm text-center animate-fade-in-up'><i class='fa-solid fa-person-walking-arrow-right mr-1'></i> Checked Out Successfully!</div>";
        }
    }
    
    if (isset($_POST['submit_order_request'])) {
        $shop_id = intval($_POST['order_shop_id']);
        $p_ids = $_POST['p_id'] ?? [];
        $p_qtys = $_POST['p_qty'] ?? [];
        
        if (!empty($shop_id) && !empty($p_ids)) {
            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare("INSERT INTO order_requests (asm_id, shop_id, status) VALUES (?, ?, 'pending')");
                $stmt->bind_param("ii", $asm_id, $shop_id);
                $stmt->execute();
                $request_id = $conn->insert_id;
                
                $stmt_items = $conn->prepare("INSERT INTO order_request_items (request_id, product_id, quantity) VALUES (?, ?, ?)");
                for ($i=0; $i<count($p_ids); $i++) {
                    $pid = intval($p_ids[$i]);
                    $qty = intval($p_qtys[$i]);
                    if($qty > 0) {
                        $stmt_items->bind_param("iii", $request_id, $pid, $qty);
                        $stmt_items->execute();
                    }
                }
                $conn->commit();
                $message = "<div class='bg-green-100 text-green-700 p-3 rounded-xl mb-4 shadow-sm font-bold text-[11px] md:text-sm text-center animate-fade-in-up'><i class='fa-solid fa-paper-plane mr-1'></i> Order Requested Successfully!</div>";
            } catch (Exception $e) {
                $conn->rollback();
                $message = "<div class='bg-red-100 text-red-700 p-3 rounded-xl mb-4 shadow-sm font-bold text-[11px] md:text-sm text-center animate-fade-in-up'>Error placing order!</div>";
            }
        } else {
            $message = "<div class='bg-yellow-100 text-yellow-700 p-3 rounded-xl mb-4 shadow-sm font-bold text-[11px] md:text-sm text-center animate-fade-in-up'>Cart is empty or Shop not selected!</div>";
        }
    }
}

// =================================================================
// 📊 FETCH DASHBOARD DATA
// =================================================================

// 🔥 FIXED: Using FIND_IN_SET for Multi-ASM support
$shops_q = $conn->query("SELECT id, shop_name, full_name as bp_name, target_lat, target_lng FROM users WHERE FIND_IN_SET($asm_id, parent_id) > 0 AND role IN ('shop', 'retail')");
$my_shops = [];
if($shops_q){ while ($s = $shops_q->fetch_assoc()) { $my_shops[] = $s; } }

$active_visit = null;
$check_v = $conn->query("SELECT v.*, s.shop_name FROM asm_visits v JOIN users s ON v.shop_id = s.id WHERE v.asm_id = $asm_id AND v.visit_date = '$today' AND v.time_out IS NULL ORDER BY v.id DESC LIMIT 1");
if ($check_v && $check_v->num_rows > 0) {
    $active_visit = $check_v->fetch_assoc();
}

$my_visits_today = [];
$total_visit_seconds = 0;
$today_v_q = $conn->query("SELECT v.*, s.shop_name FROM asm_visits v JOIN users s ON v.shop_id = s.id WHERE v.asm_id = $asm_id AND v.visit_date = '$today' ORDER BY v.time_in DESC");
if($today_v_q){
    while ($v = $today_v_q->fetch_assoc()) {
        $my_visits_today[] = $v;
        if ($v['time_out']) {
            $total_visit_seconds += (strtotime($v['time_out']) - strtotime($v['time_in']));
        }
    }
}
$total_v_hrs = floor($total_visit_seconds / 3600);
$total_v_mins = floor(($total_visit_seconds % 3600) / 60);

$bp_perf = [];
$total_area_sale = 0;

// 🔥 FIXED: Using FIND_IN_SET for Multi-ASM support in Performance
$perf_sql = "
    SELECT u.id, u.shop_name, u.full_name as bp_name,
           a.time_in, a.time_out, a.status, a.note,
           IFNULL((SELECT SUM(total_amount) FROM shop_sales WHERE shop_id = u.id AND DATE(sale_date) = '$today'), 0) as today_sale
    FROM users u
    LEFT JOIN bp_attendance a ON u.id = a.shop_id AND a.date = '$today'
    WHERE FIND_IN_SET($asm_id, u.parent_id) > 0 AND u.role IN ('shop', 'retail')
    ORDER BY today_sale DESC
";
$perf_q = $conn->query($perf_sql);
if($perf_q){
    while ($r = $perf_q->fetch_assoc()) {
        $bp_perf[] = $r;
        $total_area_sale += $r['today_sale'];
    }
}

// 🔥 FETCH PRODUCTS & ALL SHOP STOCKS FOR POS ORDERING 🔥
$has_image_col = false;
$check_img = $conn->query("SHOW COLUMNS FROM products LIKE 'image'");
if($check_img && $check_img->num_rows > 0) { $has_image_col = true; }
$img_sql = $has_image_col ? "IFNULL(image, 'default.png') as image" : "'default.png' as image";

$stock_array = [];
$products_q = $conn->query("SELECT id as pid, name, item_no, sell_price, stock_quantity as quantity, $img_sql FROM products ORDER BY name ASC");
if($products_q){ while($p = $products_q->fetch_assoc()) { $stock_array[] = $p; } }
$stock_array_json = json_encode($stock_array, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);

// Fetch Shop Stocks for the shops under this ASM
$shop_stock_data = [];
if (!empty($my_shops)) {
    $shop_ids = array_column($my_shops, 'id');
    $ids_str = implode(',', $shop_ids);
    $ss_q = $conn->query("SELECT shop_id, product_id, quantity FROM shop_stocks WHERE shop_id IN ($ids_str)");
    if ($ss_q) {
        while($ss = $ss_q->fetch_assoc()) {
            $shop_stock_data[$ss['shop_id']][$ss['product_id']] = $ss['quantity'];
        }
    }
}
$shop_stock_json = json_encode($shop_stock_data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title><?php echo $role_title; ?> App</title>
    
    <script>
        window.STOCK_DATA = <?php echo $stock_array_json ?: '[]'; ?>;
        window.SHOP_STOCK_DATA = <?php echo $shop_stock_json ?: '{}'; ?>;
    </script>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    
    <style>
        body { -webkit-tap-highlight-color: transparent; overscroll-behavior-y: none; touch-action: manipulation; }
        .scrollbar-hide::-webkit-scrollbar { display: none; }
        .scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }
        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(0,0,0,0.1); border-radius: 10px; }
        .animate-fade-in-up { animation: fadeInUp 0.4s ease-out forwards; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        [x-cloak] { display: none !important; }
        input[type=number]::-webkit-inner-spin-button, input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased" x-data="{ tab: 'overview', showProfile: false }">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-3 md:p-6 pt-20 md:pt-6 pb-24 min-h-screen relative">
        
        <!-- App Header (Mobile Friendly) -->
        <div class="mb-4 md:mb-5 flex justify-between items-center bg-white p-3 md:p-4 rounded-2xl shadow-sm border border-slate-200">
            <div class="flex items-center gap-2 md:gap-3">
                <div class="w-10 h-10 bg-blue-100 text-blue-600 rounded-full flex items-center justify-center font-bold text-lg shrink-0">
                    <i class="fa-solid fa-user-tie"></i>
                </div>
                <div>
                    <h1 class="text-sm md:text-lg font-black text-slate-800 leading-tight truncate w-32 sm:w-auto">Area Dashboard</h1>
                    <p class="text-[9px] md:text-[10px] font-bold text-slate-400 uppercase tracking-widest truncate w-32 sm:w-auto"><?php echo htmlspecialchars($asm_name); ?></p>
                </div>
            </div>
            
            <div class="flex items-center gap-2 md:gap-3 shrink-0">
                <?php if(!isset($_SESSION['impersonator'])): ?>
                <button @click="showProfile = true" class="w-9 h-9 md:w-10 md:h-10 bg-slate-50 border border-slate-200 rounded-full shadow-sm flex items-center justify-center text-slate-500 hover:text-blue-600 hover:bg-blue-50 transition-colors shrink-0">
                    <i class="fa-solid fa-user-gear text-sm md:text-base"></i>
                </button>
                <?php endif; ?>

                <?php if(isset($_SESSION['impersonator'])): ?>
                <a href="dashboard_asm.php?action=back_to_admin" class="bg-red-50 text-red-600 hover:bg-red-500 hover:text-white px-2 py-1.5 md:px-3 md:py-2 rounded-lg text-[10px] md:text-xs font-bold transition-all shadow-sm active:scale-95 flex items-center gap-1 shrink-0 border border-red-100">
                    <i class="fa-solid fa-arrow-left"></i> Exit
                </a>
                <?php else: ?>
                <div class="text-[9px] md:text-[10px] font-bold bg-slate-100 text-slate-600 px-2 md:px-3 py-1.5 rounded-lg border border-slate-200">
                    <?php echo date('d M'); ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- 🔥 TABS (Mobile Friendly Scrollable) 🔥 -->
        <div class="flex w-full mb-4 md:mb-5 bg-white p-1 rounded-xl shadow-sm border border-slate-200 overflow-x-auto scrollbar-hide gap-1">
            <button @click="tab = 'overview'" :class="tab === 'overview' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 min-w-[75px] py-2.5 px-2 rounded-lg font-bold text-[10px] md:text-xs transition-all whitespace-nowrap flex flex-col sm:flex-row items-center justify-center gap-1">
                <i class="fa-solid fa-location-dot text-sm"></i> <span class="hidden sm:inline">My Visits</span><span class="sm:hidden">Visits</span>
            </button>
            <button @click="tab = 'bp'" :class="tab === 'bp' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 min-w-[75px] py-2.5 px-2 rounded-lg font-bold text-[10px] md:text-xs transition-all whitespace-nowrap flex flex-col sm:flex-row items-center justify-center gap-1">
                <i class="fa-solid fa-users text-sm"></i> BP Status
            </button>
            <button @click="tab = 'order'" :class="tab === 'order' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 min-w-[75px] py-2.5 px-2 rounded-lg font-bold text-[10px] md:text-xs transition-all whitespace-nowrap flex flex-col sm:flex-row items-center justify-center gap-1">
                <i class="fa-solid fa-cart-shopping text-sm"></i> Order
            </button>
        </div>

        <!-- STATS CARDS (Mobile Grid) -->
        <div x-show="tab !== 'order'" class="grid grid-cols-2 gap-2.5 md:gap-4 mb-5 md:mb-6">
            <div class="bg-white p-3.5 md:p-5 rounded-2xl shadow-sm border border-slate-100 relative overflow-hidden flex flex-col justify-center">
                <div class="absolute -right-3 -bottom-3 text-green-50 opacity-40 text-6xl md:text-7xl"><i class="fa-solid fa-chart-line"></i></div>
                <p class="text-[9px] md:text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-0.5">Area Sales</p>
                <h3 class="text-lg md:text-2xl font-black text-green-600 truncate">৳ <?php echo number_format($total_area_sale); ?></h3>
            </div>
            <div class="bg-white p-3.5 md:p-5 rounded-2xl shadow-sm border border-slate-100 relative overflow-hidden flex flex-col justify-center">
                <div class="absolute -right-3 -bottom-3 text-orange-50 opacity-40 text-6xl md:text-7xl"><i class="fa-solid fa-clock"></i></div>
                <p class="text-[9px] md:text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-0.5">Time Spent</p>
                <h3 class="text-lg md:text-2xl font-black text-orange-500 truncate"><?php echo $total_v_hrs; ?>h <?php echo $total_v_mins; ?>m</h3>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- TAB 1: OVERVIEW & VISITS -->
        <!-- ============================================== -->
        <div x-cloak x-show="tab === 'overview'" class="space-y-4 animate-fade-in-up">
            
            <div class="bg-gradient-to-br from-blue-600 to-blue-800 rounded-3xl shadow-lg shadow-blue-500/30 p-5 md:p-6 text-white text-center relative overflow-hidden border border-blue-500">
                <div class="absolute inset-0 bg-[url('https://www.transparenttextures.com/patterns/cubes.png')] opacity-10"></div>
                <div class="relative z-10">
                    <?php if ($active_visit): ?>
                        <div class="w-14 h-14 md:w-16 md:h-16 bg-white/20 rounded-full flex items-center justify-center text-xl md:text-2xl mx-auto mb-2 md:mb-3 backdrop-blur-sm shadow-inner animate-pulse">
                            <i class="fa-solid fa-store"></i>
                        </div>
                        <h3 class="text-xs font-bold text-blue-200 uppercase tracking-wider mb-1">Active Visit</h3>
                        <p class="text-lg md:text-xl font-black mb-2 md:mb-3 truncate px-2"><?php echo htmlspecialchars($active_visit['shop_name']); ?></p>
                        <p class="text-[10px] md:text-xs font-mono bg-black/20 inline-block px-3 py-1 rounded-full mb-4 md:mb-5 font-bold shadow-inner border border-white/10">IN: <?php echo date('h:i A', strtotime($active_visit['time_in'])); ?></p>
                        
                        <form method="post">
                            <input type="hidden" name="visit_id" value="<?php echo $active_visit['id']; ?>">
                            <button type="submit" name="asm_checkout" class="w-full py-3.5 bg-red-500 hover:bg-red-600 text-white font-black text-sm md:text-lg rounded-xl shadow-lg active:scale-95 transition-transform flex justify-center items-center gap-2">
                                <i class="fa-solid fa-person-walking-arrow-right"></i> Check Out
                            </button>
                        </form>

                    <?php else: ?>
                        <div id="gpsScanner" class="py-2">
                            <div class="w-14 h-14 md:w-16 md:h-16 bg-white/20 rounded-full flex items-center justify-center text-xl md:text-2xl mx-auto mb-3 backdrop-blur-sm animate-spin-slow relative shadow-inner">
                                <i class="fa-solid fa-satellite-dish absolute animate-pulse"></i>
                            </div>
                            <h3 class="text-base md:text-lg font-bold mb-1">Scanning GPS...</h3>
                            <p class="text-blue-200 text-[10px] md:text-xs mb-3 px-4">Detecting nearby shops (50m radius).</p>
                        </div>

                        <!-- NEARBY SHOPS PANEL -->
                        <div id="nearbyPanel" class="hidden text-left mt-2 animate-fade-in-up">
                            <h3 class="text-xs font-bold text-green-300 uppercase tracking-wider mb-2 md:mb-3 text-center"><i class="fa-solid fa-location-crosshairs"></i> Nearby Shops</h3>
                            <div id="nearbyShopsList" class="space-y-2 max-h-40 md:max-h-48 overflow-y-auto custom-scrollbar pr-1">
                                <!-- JS Populated -->
                            </div>
                            <div class="mt-3 text-center border-t border-white/10 pt-3">
                                <button type="button" onclick="showManual()" class="text-[10px] md:text-xs text-blue-300 hover:text-white transition-colors underline underline-offset-2">Don't see your shop? Manual Check-In</button>
                            </div>
                        </div>

                        <form id="autoCheckinForm" method="post" class="hidden">
                            <input type="hidden" name="asm_checkin" value="1">
                            <input type="hidden" name="type" value="verified"> 
                            <input type="hidden" name="shop_id" id="auto_shop_id">
                            <input type="hidden" name="lat" id="auto_lat">
                            <input type="hidden" name="lng" id="auto_lng">
                        </form>

                        <div id="manualPanel" class="hidden bg-black/20 p-3 md:p-4 rounded-2xl backdrop-blur-sm text-left mt-2 border border-white/10 animate-fade-in-up">
                            <p class="text-[10px] font-bold text-yellow-300 uppercase tracking-wider mb-2 text-center"><i class="fa-solid fa-triangle-exclamation"></i> GPS Out of Range</p>
                            <form method="post">
                                <input type="hidden" name="asm_checkin" value="1">
                                <input type="hidden" name="type" value="manual">
                                <select name="shop_id" required class="w-full p-3 bg-white text-slate-800 border-none rounded-xl mb-3 font-bold text-xs md:text-sm outline-none appearance-none text-center shadow-inner cursor-pointer">
                                    <option value="">-- Tap to Select Shop --</option>
                                    <?php foreach($my_shops as $s): ?>
                                        <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['shop_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="w-full py-3 bg-white hover:bg-slate-100 text-blue-700 font-black text-sm md:text-base rounded-xl shadow active:scale-95 transition-transform">
                                    Manual Check-In
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 🔥 NEW: BP ATTENDANCE TODAY (Team Status) 🔥 -->
            <div class="mt-4">
                <h3 class="font-bold text-slate-700 text-xs md:text-sm mb-2 md:mb-3 ml-1 uppercase tracking-wider flex items-center gap-1.5"><i class="fa-solid fa-user-clock text-blue-500"></i> BP Attendance Today</h3>
                <div class="space-y-2 md:space-y-2.5 max-h-[35vh] overflow-y-auto custom-scrollbar pr-1">
                    <?php if(empty($bp_perf)): ?>
                        <div class="bg-white p-5 rounded-2xl text-center text-slate-400 italic shadow-sm border border-slate-100 text-xs md:text-sm">No BP assigned under you.</div>
                    <?php else: foreach($bp_perf as $bp): 
                        $t_in = $bp['time_in'] ? date('h:i A', strtotime($bp['time_in'])) : 'Absent';
                        $t_out = $bp['time_out'] ? date('h:i A', strtotime($bp['time_out'])) : ($bp['time_in'] ? 'Working...' : '-');
                        $status_color = $bp['time_in'] ? ($bp['time_out'] ? 'text-slate-600' : 'text-green-500 animate-pulse') : 'text-red-400';
                    ?>
                        <div class="bg-white p-3 rounded-xl shadow-sm border border-slate-100 flex justify-between items-center">
                            <div class="flex-1 min-w-0 pr-2">
                                <h4 class="font-bold text-slate-800 text-[11px] md:text-xs truncate w-full"><?php echo htmlspecialchars($bp['shop_name']); ?> <span class="text-[9px] text-slate-400 font-medium">(<?php echo htmlspecialchars($bp['bp_name']); ?>)</span></h4>
                                <div class="text-[9px] md:text-[10px] font-mono mt-1">
                                    <span class="text-slate-400">IN:</span> <span class="font-bold <?php echo $bp['time_in'] ? 'text-blue-600' : 'text-red-400'; ?>"><?php echo $t_in; ?></span>
                                    <span class="mx-1 text-slate-200">|</span>
                                    <span class="text-slate-400">OUT:</span> <span class="font-bold <?php echo $status_color; ?>"><?php echo $t_out; ?></span>
                                </div>
                            </div>
                            <?php if($bp['status'] == 'present'): ?>
                                <div class="bg-green-50 text-green-600 w-7 h-7 rounded-lg flex items-center justify-center shrink-0"><i class="fa-solid fa-location-dot text-[10px]"></i></div>
                            <?php elseif($bp['status'] == 'manual_request'): ?>
                                <div class="bg-orange-50 text-orange-600 w-7 h-7 rounded-lg flex items-center justify-center shrink-0"><i class="fa-solid fa-clock-rotate-left text-[10px]"></i></div>
                            <?php elseif($bp['time_in']): ?>
                                <div class="bg-blue-50 text-blue-600 w-7 h-7 rounded-lg flex items-center justify-center shrink-0"><i class="fa-solid fa-check text-[10px]"></i></div>
                            <?php else: ?>
                                <div class="bg-red-50 text-red-400 w-7 h-7 rounded-lg flex items-center justify-center shrink-0"><i class="fa-solid fa-xmark text-[10px]"></i></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>

            <!-- TODAY'S VISIT HISTORY -->
            <div class="mt-4">
                <h3 class="font-bold text-slate-700 text-xs md:text-sm mb-2 md:mb-3 ml-1 uppercase tracking-wider flex items-center gap-1.5"><i class="fa-solid fa-timeline text-purple-500"></i> Visit Log Today</h3>
                <div class="space-y-2 md:space-y-3">
                    <?php if(empty($my_visits_today)): ?>
                        <div class="bg-white p-5 rounded-2xl text-center text-slate-400 italic shadow-sm border border-slate-100 text-xs md:text-sm">No shops visited today.</div>
                    <?php else: foreach($my_visits_today as $v): 
                        $t_in = strtotime($v['time_in']);
                        $t_out = $v['time_out'] ? strtotime($v['time_out']) : null;
                        $duration = "-";
                        if ($t_out) {
                            $diff = $t_out - $t_in;
                            $hrs = floor($diff / 3600);
                            $mins = floor(($diff % 3600) / 60);
                            $duration = ($hrs > 0 ? "{$hrs}h " : "") . "{$mins}m";
                        }
                    ?>
                        <div class="bg-white p-3 md:p-4 rounded-xl shadow-sm border border-slate-100 flex justify-between items-center">
                            <div class="flex-1 min-w-0 pr-2">
                                <h4 class="font-bold text-slate-800 text-xs md:text-sm truncate w-full"><?php echo htmlspecialchars($v['shop_name']); ?></h4>
                                <div class="text-[9px] md:text-[10px] text-slate-500 font-mono mt-0.5 md:mt-1">
                                    IN: <span class="text-slate-700 font-bold"><?php echo date('h:i A', $t_in); ?></span>
                                    <span class="mx-1 text-slate-300">|</span>
                                    OUT: <span class="text-slate-700 font-bold"><?php echo $t_out ? date('h:i A', $t_out) : '<span class="text-blue-500 animate-pulse">Now</span>'; ?></span>
                                </div>
                            </div>
                            <div class="bg-purple-50 text-purple-600 px-2.5 py-1 md:px-3 md:py-1.5 rounded-lg font-black text-[10px] md:text-xs shrink-0">
                                <?php echo $duration; ?>
                            </div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- TAB 2: BP PERFORMANCE & RETAIL LOGIN -->
        <!-- ============================================== -->
        <div x-cloak x-show="tab === 'bp'" class="space-y-3 pb-6 animate-fade-in-up">
            <?php if(empty($bp_perf)): ?>
                <div class="bg-white p-6 rounded-2xl text-center text-slate-400 italic shadow-sm border border-slate-100 text-xs md:text-sm">No shops assigned under you.</div>
            <?php else: 
                $rank = 1;
                foreach($bp_perf as $bp): 
                    $time_in = $bp['time_in'] ? date('h:i A', strtotime($bp['time_in'])) : '<span class="text-red-400 text-[9px] uppercase">Absent</span>';
                    $time_out = $bp['time_out'] ? date('h:i A', strtotime($bp['time_out'])) : ($bp['time_in'] ? '<span class="text-green-500 text-[9px] uppercase animate-pulse">Working</span>' : '-');
                    
                    $status = $bp['status'];
                    $badge = "";
                    if ($status == 'present') $badge = "<span class='text-green-600'><i class='fa-solid fa-location-dot'></i> Verified</span>";
                    elseif ($status == 'manual_request') $badge = "<span class='text-orange-500'><i class='fa-solid fa-clock-rotate-left'></i> Pending</span>";
                    elseif ($status == 'approved') $badge = "<span class='text-blue-600'><i class='fa-solid fa-check'></i> Approved</span>";
                    elseif ($status == 'rejected') $badge = "<span class='text-red-500'><i class='fa-solid fa-xmark'></i> Rejected</span>";
            ?>
                <div class="bg-white p-3.5 md:p-4 rounded-xl shadow-sm border border-slate-100 relative overflow-hidden <?php echo ($rank <= 3 && $bp['today_sale'] > 0) ? 'bg-yellow-50/30 border-yellow-100' : ''; ?>">
                    <?php if($rank <= 3 && $bp['today_sale'] > 0): ?>
                        <div class="absolute top-0 right-0 w-6 h-6 md:w-8 md:h-8 bg-yellow-400 text-white flex items-center justify-center font-bold text-[8px] md:text-[10px] rounded-bl-lg shadow-sm"><i class="fa-solid fa-trophy"></i></div>
                    <?php endif; ?>
                    
                    <div class="flex justify-between items-start mb-2.5 md:mb-3 pr-6 md:pr-8">
                        <div class="flex-1 min-w-0 pr-2">
                            <h4 class="font-bold text-slate-800 text-xs md:text-sm leading-tight mb-0.5 truncate w-full"><?php echo htmlspecialchars($bp['shop_name']); ?></h4>
                            <p class="text-[9px] md:text-[10px] font-bold text-slate-400 uppercase tracking-wider truncate w-full"><i class="fa-solid fa-user mr-1"></i> <?php echo htmlspecialchars($bp['bp_name']); ?></p>
                        </div>
                        
                        <?php if(!empty($active_perms['act_login_shop'])): ?>
                        <a href="dashboard_asm.php?login_as=<?php echo $bp['id']; ?>" class="bg-blue-50 text-blue-600 border border-blue-100 hover:bg-blue-600 hover:text-white px-2.5 py-1.5 rounded-lg text-[9px] md:text-[10px] font-black shadow-sm transition-all flex items-center gap-1 active:scale-95 shrink-0">
                            <i class="fa-solid fa-right-to-bracket"></i> Login
                        </a>
                        <?php endif; ?>
                    </div>

                    <div class="grid grid-cols-2 gap-1.5 md:gap-2 bg-slate-50 p-2 rounded-lg border border-slate-100 mb-2 md:mb-3 shadow-inner">
                        <div class="text-center border-r border-slate-200">
                            <p class="text-[8px] md:text-[9px] font-bold text-slate-400 uppercase mb-0.5">Time In</p>
                            <p class="text-[10px] md:text-xs font-mono font-bold text-slate-700"><?php echo $time_in; ?></p>
                        </div>
                        <div class="text-center">
                            <p class="text-[8px] md:text-[9px] font-bold text-slate-400 uppercase mb-0.5">Time Out</p>
                            <p class="text-[10px] md:text-xs font-mono font-bold text-slate-700"><?php echo $time_out; ?></p>
                        </div>
                    </div>

                    <div class="flex justify-between items-end">
                        <div class="text-[9px] md:text-[10px] font-bold uppercase tracking-wider">
                            <?php if($status): echo $badge; else: ?><span class="text-slate-400">Not Logged In</span><?php endif; ?>
                        </div>
                        <div class="text-right">
                            <p class="text-[8px] md:text-[9px] font-bold text-slate-400 uppercase mb-0.5">Today's Sale</p>
                            <p class="text-sm md:text-lg font-black <?php echo ($bp['today_sale'] > 0) ? 'text-green-600' : 'text-slate-300'; ?>">৳<?php echo number_format($bp['today_sale']); ?></p>
                        </div>
                    </div>
                </div>
            <?php $rank++; endforeach; endif; ?>
        </div>

        <!-- ============================================== -->
        <!-- TAB 3: PLACE ORDER TO ADMIN (MOBILE OPTIMIZED POS UI) -->
        <!-- ============================================== -->
        <div x-cloak x-show="tab === 'order'" class="flex flex-col gap-3 md:gap-4 pb-6 animate-fade-in-up">
            
            <div class="bg-white p-3 md:p-4 rounded-xl shadow-sm border border-slate-200">
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1.5">Order For Shop</label>
                <div class="relative">
                    <i class="fa-solid fa-store absolute left-3 md:left-4 top-1/2 -translate-y-1/2 text-slate-400 text-xs md:text-sm"></i>
                    <select id="orderShopSelect" onchange="onOrderShopChange()" class="w-full pl-9 md:pl-12 pr-4 py-3 md:py-4 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:border-blue-500 font-bold text-slate-700 appearance-none text-xs md:text-sm shadow-inner cursor-pointer">
                        <option value="">-- Tap to Select Shop --</option>
                        <?php foreach($my_shops as $s): ?>
                            <option value="<?php echo $s['id']; ?>" <?php echo ($active_visit && $active_visit['shop_id'] == $s['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($s['shop_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <i class="fa-solid fa-chevron-down absolute right-3 md:right-4 top-1/2 -translate-y-1/2 text-slate-400 text-[10px] md:text-xs pointer-events-none"></i>
                </div>
            </div>

            <!-- Search Bar -->
            <div class="bg-white p-2 md:p-3 rounded-xl shadow-sm border border-slate-200 sticky top-[72px] md:top-4 z-30">
                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 md:left-4 top-1/2 -translate-y-1/2 text-slate-400 text-sm md:text-lg"></i>
                    <input type="text" id="productSearch" placeholder="Search Product..." autocomplete="off"
                           class="w-full pl-9 md:pl-12 pr-4 py-2.5 md:py-4 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 font-bold text-xs md:text-sm transition-all"
                           oninput="filterQuickGrid()">
                </div>
            </div>

            <!-- Quick Add Grid (Mobile Compact) -->
            <div class="bg-white p-2.5 md:p-3 rounded-xl shadow-sm border border-slate-200 h-[35vh] md:h-[40vh] min-h-[250px] overflow-y-auto custom-scrollbar">
                <div class="grid grid-cols-3 sm:grid-cols-4 lg:grid-cols-5 gap-2 md:gap-3" id="quickGrid"></div>
                <div id="noResultsGrid" class="hidden text-center p-6 text-slate-400">
                    <i class="fa-solid fa-box-open text-3xl mb-1.5 opacity-30"></i><br><span id="noResultText" class="text-xs font-medium">No products found</span>
                </div>
            </div>

            <!-- Order Cart Table (GLITCH-FREE Mobile View) -->
            <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-2.5 md:p-3 flex flex-col">
                <h3 class="font-bold mb-2 pb-2 border-b border-slate-100 text-slate-800 flex justify-between items-center text-xs md:text-sm px-1">
                    <span><i class="fa-solid fa-cart-arrow-down text-blue-500 mr-1"></i> Cart</span>
                    <span class="text-[9px] bg-blue-100 text-blue-700 px-2 py-0.5 rounded-full font-black uppercase tracking-widest" id="cartCount">0 Items</span>
                </h3>
                
                <form id="orderForm" method="post" class="flex-1 flex flex-col">
                    <input type="hidden" name="submit_order_request" value="1">
                    <input type="hidden" name="order_shop_id" id="hiddenOrderShopId">
                    
                    <div class="overflow-x-auto flex-1 mb-3 max-h-[30vh] overflow-y-auto custom-scrollbar border border-slate-100 rounded-lg shadow-inner bg-slate-50/50">
                        <table class="w-full text-left whitespace-nowrap">
                            <thead class="text-slate-400 text-[8px] md:text-[10px] uppercase bg-slate-100 font-bold tracking-wider sticky top-0 z-10">
                                <tr>
                                    <th class="p-2 rounded-tl-lg">Item</th>
                                    <th class="w-24 md:w-28 p-2 text-center">Req Qty</th>
                                    <th class="w-8 p-2 rounded-tr-lg"></th>
                                </tr>
                            </thead>
                            <tbody id="cartBody" class="divide-y divide-slate-50 bg-white">
                                <tr><td colspan='3' class='text-center text-slate-400 py-6 text-[10px] italic font-medium'>Cart is empty. Tap grid to add.</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <button type="button" onclick="submitOrderRequest()" class="w-full py-3.5 bg-slate-800 text-white font-black text-xs md:text-sm rounded-xl shadow-md active:scale-95 transition-transform flex items-center justify-center gap-2 mt-auto">
                        <i class="fa-solid fa-paper-plane"></i> Request to Admin
                    </button>
                </form>
            </div>
            
        </div>

        <!-- ========================================================================= -->
        <!-- MODALS -->
        <!-- ========================================================================= -->

        <!-- Profile / Settings Modal -->
        <div x-cloak x-show="showProfile" class="fixed inset-0 z-[200] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
            <div @click.away="showProfile = false" class="bg-white rounded-3xl w-full max-w-sm shadow-2xl flex flex-col overflow-hidden animate-fade-in-up">
                <div class="bg-slate-800 p-5 text-white flex justify-between items-center shrink-0">
                    <h3 class="font-bold text-base md:text-lg flex items-center gap-2"><i class="fa-solid fa-user-gear text-blue-400"></i> Profile Settings</h3>
                    <button @click="showProfile = false" type="button" class="w-8 h-8 bg-white/10 hover:bg-red-500 rounded-full flex items-center justify-center transition-colors"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form method="post" class="p-5 space-y-4">
                    <input type="hidden" name="update_profile" value="1">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Full Name</label>
                        <input type="text" name="full_name" value="<?php echo htmlspecialchars($asm_name); ?>" required class="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all text-sm font-bold text-slate-700 shadow-inner">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Login ID (Username)</label>
                        <input type="text" name="username" value="<?php echo htmlspecialchars($my_username); ?>" required autocomplete="off" class="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all text-sm font-mono font-bold text-blue-700 shadow-inner">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">New Password (Optional)</label>
                        <input type="text" name="new_password" autocomplete="off" placeholder="Leave blank to keep same" class="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all text-sm font-mono placeholder:font-normal shadow-inner">
                    </div>
                    <div class="pt-2 flex gap-3">
                        <button type="button" @click="showProfile = false" class="flex-1 py-3.5 bg-slate-100 rounded-xl font-bold text-xs md:text-sm text-slate-600 active:bg-slate-200 transition-colors">Cancel</button>
                        <button type="submit" class="flex-1 py-3.5 bg-blue-600 text-white font-black text-xs md:text-sm rounded-xl active:scale-95 transition-transform shadow-md shadow-blue-500/30 flex items-center justify-center gap-1"><i class="fa-solid fa-floppy-disk"></i> Update</button>
                    </div>
                </form>
            </div>
        </div>

    </main>

    <!-- === MOBILE OPTIMIZED QUANTITY POPUP MODAL (For Order Tab) === -->
    <div id="qtyModal" class="fixed inset-0 z-[120] bg-black/80 backdrop-blur-sm p-4 flex items-center justify-center" style="display: none;" onclick="if(event.target===this) closeQtyModal();">
        <div class="bg-white rounded-[2rem] shadow-2xl w-full max-w-xs p-5 relative z-10 animate-fade-in-up flex flex-col items-center mt-10">
            <button type="button" onclick="closeQtyModal()" class="absolute top-3 right-3 text-slate-400 hover:text-red-500 p-2 bg-slate-50 rounded-full active:scale-90 w-7 h-7 flex items-center justify-center transition-colors"><i class="fa-solid fa-xmark text-xs"></i></button>
            
            <div class="w-20 h-20 md:w-24 md:h-24 rounded-2xl object-cover border-4 border-white shadow-lg mb-2.5 -mt-12 bg-white overflow-hidden flex items-center justify-center">
                <img id="modal_product_image" src="" alt="Product" class="max-w-full max-h-full object-cover">
            </div>
            <h3 class="font-black text-sm md:text-base text-slate-800 text-center leading-tight mb-1" id="modal_product_name">Product Name</h3>
            <p class="text-[9px] font-bold text-slate-500 uppercase tracking-widest mb-4 bg-slate-100 px-2.5 py-1 rounded-full shadow-inner border border-slate-200">Shop Stock: <span id="modal_product_stock" class="text-blue-600 font-black">0</span></p>
            
            <div class="w-full mb-5">
                <label class="block text-center text-[9px] md:text-[10px] font-bold text-slate-400 mb-1.5 uppercase tracking-widest">Req Quantity</label>
                <input type="number" id="quick_qty_input" value="1" min="1" inputmode="numeric" pattern="[0-9]*"
                       class="w-full py-3.5 px-4 text-center text-3xl md:text-4xl font-black text-blue-600 bg-blue-50 border-2 border-blue-200 rounded-xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all shadow-inner">
            </div>
            
            <button type="button" onclick="confirmQty()" class="w-full py-3.5 bg-blue-600 active:bg-blue-700 text-white rounded-xl font-black text-sm shadow-md shadow-blue-500/40 active:scale-95 transition-transform flex items-center justify-center gap-2">
                <i class="fa-solid fa-cart-plus"></i> Add
            </button>
        </div>
    </div>

    <!-- AUTO GPS CHECK-IN LOGIC -->
    <script>
        const myShops = <?php echo json_encode($my_shops); ?>;
        const hasActiveVisit = <?php echo $active_visit ? 'true' : 'false'; ?>;

        function getDistance(lat1, lon1, lat2, lon2) {
            var R = 6371e3; 
            var dLat = (lat2-lat1) * Math.PI / 180;
            var dLon = (lon2-lon1) * Math.PI / 180;
            var a = Math.sin(dLat/2) * Math.sin(dLat/2) + Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * Math.sin(dLon/2) * Math.sin(dLon/2);
            var c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
            return R * c;
        }

        function checkLocation() {
            if (hasActiveVisit) return;
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition((pos) => {
                    let cLat = pos.coords.latitude;
                    let cLng = pos.coords.longitude;
                    let nearbyShops = [];

                    myShops.forEach(s => {
                        if (s.target_lat && s.target_lng) {
                            let dist = getDistance(cLat, cLng, parseFloat(s.target_lat), parseFloat(s.target_lng));
                            if (dist <= 50) { 
                                s.current_distance = Math.round(dist);
                                nearbyShops.push(s);
                            }
                        }
                    });

                    if (nearbyShops.length > 0) {
                        showNearbyShops(nearbyShops, cLat, cLng);
                    } else {
                        showManual();
                    }
                }, (err) => { showManual(); }, { enableHighAccuracy: true, timeout: 10000 });
            } else { showManual(); }
        }

        function showNearbyShops(shops, lat, lng) {
            document.getElementById('gpsScanner').classList.add('hidden');
            document.getElementById('manualPanel').classList.add('hidden');
            
            let container = document.getElementById('nearbyPanel');
            let listHTML = '';
            
            shops.sort((a, b) => a.current_distance - b.current_distance);

            shops.forEach(s => {
                listHTML += `
                    <div class="bg-slate-100 p-2.5 rounded-xl mb-2 flex justify-between items-center border border-slate-200 shadow-sm active:bg-slate-200 transition-colors">
                        <div class="text-left flex-1 min-w-0 pr-2">
                            <h4 class="font-bold text-slate-800 text-xs truncate w-full">${s.shop_name}</h4>
                            <p class="text-[9px] text-green-600 uppercase tracking-widest font-bold mt-0.5"><i class="fa-solid fa-location-crosshairs mr-1"></i> ${s.current_distance}m away</p>
                        </div>
                        <button type="button" onclick="verifyAndCheckIn(${s.id}, ${lat}, ${lng})" class="bg-green-500 active:bg-green-600 text-white px-3 py-1.5 rounded-lg text-[10px] font-bold shadow active:scale-95 flex items-center gap-1 shrink-0">
                            <i class="fa-solid fa-check"></i> In
                        </button>
                    </div>
                `;
            });

            document.getElementById('nearbyShopsList').innerHTML = listHTML;
            container.classList.remove('hidden');
        }

        function verifyAndCheckIn(shopId, lat, lng) {
            document.getElementById('auto_shop_id').value = shopId;
            document.getElementById('auto_lat').value = lat;
            document.getElementById('auto_lng').value = lng;
            document.getElementById('autoCheckinForm').submit();
        }

        function showManual() {
            const scanner = document.getElementById('gpsScanner');
            const manual = document.getElementById('manualPanel');
            const nearby = document.getElementById('nearbyPanel');
            
            if (scanner) scanner.classList.add('hidden');
            if (nearby) nearby.classList.add('hidden');
            if (manual) manual.classList.remove('hidden');
        }

        window.addEventListener('load', () => {
            if (!hasActiveVisit) setTimeout(checkLocation, 1000); 
        });

        // ==========================================
        // 🔥 SHOP SPECIFIC STOCK LOGIC (POS UI) 🔥
        // ==========================================
        let stockData = window.STOCK_DATA || [];
        let shopStockData = window.SHOP_STOCK_DATA || {}; // Object: {shop_id: {pid: qty}}
        let currentOrderShopId = "";
        let cart = [];
        let activeQuickItem = null;

        document.addEventListener('DOMContentLoaded', () => {
            currentOrderShopId = document.getElementById('orderShopSelect').value;
            if (stockData && stockData.length > 0) renderQuickGrid(stockData);
            else document.getElementById('noResultsGrid').classList.remove('hidden');
        });

        // Triggered when Dropdown changes
        function onOrderShopChange() {
            currentOrderShopId = document.getElementById('orderShopSelect').value;
            filterQuickGrid(); // Re-render grid to show new stock numbers
        }

        function renderQuickGrid(list) {
            const grid = document.getElementById('quickGrid');
            const noResults = document.getElementById('noResultsGrid');
            grid.innerHTML = '';
            if(!list || list.length === 0) { grid.classList.add('hidden'); noResults.classList.remove('hidden'); return; }
            grid.classList.remove('hidden'); noResults.classList.add('hidden');
            
            list.forEach(item => {
                const imgPath = item.image && item.image.trim() !== '' ? `uploads/products/${item.image}` : `uploads/products/default.png`;
                const card = document.createElement('div');
                card.className = "bg-white border border-slate-100 rounded-xl p-1.5 flex flex-col items-center text-center cursor-pointer active:scale-95 transition-transform shadow-sm";
                card.onclick = () => openQtyModal(item);
                
                let shortName = item.name.length > 18 ? item.name.substring(0, 16) + '..' : item.name;
                
                // Get stock for selected shop
                let shopQtyText = "";
                if (currentOrderShopId !== "") {
                    let sQty = shopStockData[currentOrderShopId]?.[item.pid] || 0;
                    shopQtyText = `<span>Shop:</span> <span class="text-blue-600">${sQty}</span>`;
                } else {
                    shopQtyText = `<span class="text-slate-400 w-full text-center">Select Shop</span>`;
                }
                
                card.innerHTML = `
                    <div class="bg-white p-1 rounded-lg mb-1 w-10 h-10 md:w-14 md:h-14 shadow-sm border border-slate-100 flex items-center justify-center shrink-0">
                        <img src="${imgPath}" onerror="this.src='https://via.placeholder.com/150?text=No+Img'" class="max-w-full max-h-full object-cover rounded">
                    </div>
                    <h4 class="font-bold text-[8px] md:text-[10px] text-slate-700 leading-tight h-6 overflow-hidden w-full px-0.5">${shortName}</h4>
                    <div class="mt-0.5 bg-slate-50 border border-slate-100 text-slate-500 text-[8px] font-bold px-1 py-0.5 rounded w-full flex justify-between uppercase tracking-wider shadow-inner">
                        ${shopQtyText}
                    </div>
                `;
                grid.appendChild(card);
            });
        }

        function filterQuickGrid() {
            const query = document.getElementById('productSearch').value.toLowerCase();
            const filtered = stockData.filter(item => item.name.toLowerCase().includes(query) || (item.item_no && item.item_no.toLowerCase().includes(query)));
            renderQuickGrid(filtered);
        }

        function openQtyModal(item) {
            if (currentOrderShopId === "") {
                alert("Please select a Shop from the dropdown first!");
                return;
            }
            
            activeQuickItem = item;
            document.getElementById('modal_product_name').innerText = item.name;
            
            // Show Shop Stock in Modal
            let sQty = shopStockData[currentOrderShopId]?.[item.pid] || 0;
            document.getElementById('modal_product_stock').innerText = sQty;
            
            const imgPath = item.image && item.image.trim() !== '' ? `uploads/products/${item.image}` : `uploads/products/default.png`;
            document.getElementById('modal_product_image').src = imgPath;
            document.getElementById('qtyModal').style.display = 'flex'; 
            document.body.style.overflow = 'hidden'; 
            
            const input = document.getElementById('quick_qty_input');
            input.value = '1';
            setTimeout(() => { input.focus(); input.select(); }, 50);
        }

        function closeQtyModal() { 
            document.getElementById('qtyModal').style.display = 'none'; 
            document.body.style.overflow = '';
            activeQuickItem = null; 
        }

        function confirmQty() {
            const input = document.getElementById('quick_qty_input');
            let qty = parseInt(input.value);
            if (isNaN(qty) || qty < 1) qty = 1;
            if (activeQuickItem) processAddToCart(activeQuickItem, qty);
            closeQtyModal();
        }

        // Handle enter key in modal
        const qtyInput = document.getElementById('quick_qty_input');
        if (qtyInput) {
            qtyInput.addEventListener('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); confirmQty(); } });
        }

        // Glitch-Free Button Logic
        function changeQty(idx, change) {
            let q = cart[idx].qty + change;
            if(q < 1) q = 1;
            cart[idx].qty = q;
            renderCart();
        }

        function directQtyChange(idx, val) {
            let q = parseInt(val);
            if(isNaN(q) || q < 1) q = 1;
            cart[idx].qty = q;
            renderCart();
        }

        function processAddToCart(item, inputQty) {
            const existing = cart.find(i => i.pid === item.pid);
            if (existing) { existing.qty += inputQty; } 
            else { cart.push({ pid: item.pid, name: item.name, qty: inputQty }); }
            renderCart();
        }

        function removeFromCart(i){ cart.splice(i,1); renderCart(); }

        function renderCart(){
            const b = document.getElementById('cartBody'); 
            b.innerHTML = '';
            if(cart.length === 0) { 
                b.innerHTML = "<tr><td colspan='3' class='text-center text-slate-400 py-8 text-[10px] md:text-xs italic'>Cart is empty. Tap a product above.</td></tr>"; 
            } else {
                cart.forEach((c,i)=>{ 
                    let shortName = c.name.length > 20 ? c.name.substring(0, 18) + '..' : c.name;
                    b.innerHTML += `
                    <tr class="border-b border-slate-50 bg-white">
                        <td class="p-1.5 py-2 md:p-2 rounded-l-lg">
                            <div class="font-bold text-slate-700 text-[9px] md:text-xs whitespace-normal leading-tight">${shortName}</div>
                            <input type="hidden" name="p_id[]" value="${c.pid}">
                        </td>
                        <td class="p-1.5 text-center w-20 md:w-28">
                            <div class="flex items-center justify-between bg-slate-100 rounded-md p-0.5 border border-slate-200 shadow-inner w-[70px] md:w-[85px] mx-auto">
                                <button type="button" onclick="changeQty(${i}, -1)" class="w-5 h-5 flex items-center justify-center bg-white rounded text-slate-500 active:text-red-500 shadow-sm active:scale-90 transition-transform"><i class="fa-solid fa-minus text-[8px]"></i></button>
                                <input type="number" inputmode="numeric" name="p_qty[]" value="${c.qty}" onchange="directQtyChange(${i}, this.value)" class="w-6 text-center font-bold text-blue-600 bg-transparent outline-none text-[10px]" min="1">
                                <button type="button" onclick="changeQty(${i}, 1)" class="w-5 h-5 flex items-center justify-center bg-white rounded text-slate-500 active:text-green-500 shadow-sm active:scale-90 transition-transform"><i class="fa-solid fa-plus text-[8px]"></i></button>
                            </div>
                        </td>
                        <td class="p-1.5 text-center w-8 rounded-tr-lg">
                            <button type="button" onclick="removeFromCart(${i})" class="text-red-400 bg-red-50 p-1.5 rounded active:scale-90 transition-transform"><i class="fa-solid fa-trash text-[9px]"></i></button>
                        </td>
                    </tr>`; 
                });
            }
            document.getElementById('cartCount').innerText = cart.length + " Items"; 
        }

        function submitOrderRequest() { 
            const shopSelect = document.getElementById('orderShopSelect').value;
            if(shopSelect === "") { alert("Please select a Shop from the top dropdown first!"); return; }
            if(cart.length === 0) { alert("Please add products to cart!"); return; } 
            if(!confirm("Send this order request to Admin?")) return; 
            
            document.getElementById('hiddenOrderShopId').value = shopSelect;
            
            const btn = event.currentTarget;
            btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin text-sm"></i> Wait...';
            btn.disabled = true;
            
            document.getElementById('orderForm').submit(); 
        }
    </script>
</body>
</html>