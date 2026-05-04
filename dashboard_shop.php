<?php
ob_start();

// 🔥 PERSISTENT SESSION FIX FOR WEBVIEW APP (Keep logged in for 1 Year / 365 Days) 🔥
ini_set('session.cookie_lifetime', 31536000); 
ini_set('session.gc_maxlifetime', 31536000); 
session_set_cookie_params(31536000);

session_start();

date_default_timezone_set('Asia/Dhaka');
include 'db.php';
mysqli_report(MYSQLI_REPORT_OFF);
$conn->query("SET time_zone = '+06:00'");

// Access Check
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['shop', 'retail', 'admin'])) {
    header("Location: login.php");
    exit();
}

// =================================================================
// 🚀 HANDLE DYNAMIC 'BACK TO ORIGIN' SYSTEM (PERMISSIONS FIX)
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
        
        if ($original_role == 'asm' || $original_role == 'supervisor') {
            header("Location: dashboard_asm.php");
        } else {
            header("Location: shops.php"); 
        }
        exit();
    }
}

$shop_id = $_SESSION['user_id'];
$message = "";

// =================================================================
// 🛠️ HANDLE PROFILE UPDATE (USERNAME & PASSWORD)
// =================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) {
    $n_name = trim($_POST['full_name']);
    $n_user = trim($_POST['username']);
    $n_pass = $_POST['new_password'];

    $chk = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
    $chk->bind_param("si", $n_user, $shop_id);
    $chk->execute();
    if ($chk->get_result()->num_rows > 0) {
        $message = "<div class='bg-red-100 p-4 text-red-700 rounded-xl mb-4 shadow text-sm md:text-base font-bold flex items-center gap-2 animate-fade-in-up'><i class='fa-solid fa-triangle-exclamation'></i> Username already taken! Try another.</div>";
    } else {
        if (!empty($n_pass)) {
            $hash = password_hash($n_pass, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE users SET full_name=?, username=?, password=? WHERE id=?");
            $upd->bind_param("sssi", $n_name, $n_user, $hash, $shop_id);
        } else {
            $upd = $conn->prepare("UPDATE users SET full_name=?, username=? WHERE id=?");
            $upd->bind_param("ssi", $n_name, $n_user, $shop_id);
        }
        
        if ($upd->execute()) {
            $_SESSION['full_name'] = $n_name;
            $message = "<div class='bg-green-100 p-4 text-green-700 rounded-xl mb-4 shadow font-bold text-sm md:text-base flex items-center gap-2 animate-fade-in-up'><i class='fa-solid fa-check-circle'></i> Profile updated successfully!</div>";
        } else {
            $message = "<div class='bg-red-100 p-4 text-red-700 rounded-xl mb-4 shadow font-bold text-sm md:text-base animate-fade-in-up'>Error updating profile.</div>";
        }
    }
}

// =================================================================
// 🔥 AUTO CHECKOUT LOGIC (NIGHT 11:00 PM) 🔥
// =================================================================
// 1. Force checkout for any missed previous days exactly at 11:00 PM
$conn->query("UPDATE bp_attendance SET time_out = CONCAT(date, ' 23:00:00') WHERE time_out IS NULL AND date < CURDATE()");

// 2. Force checkout for today if the time is 11 PM or later (>= 23:00)
$current_hour = (int)date('H');
if ($current_hour >= 23) {
    $conn->query("UPDATE bp_attendance SET time_out = CONCAT(date, ' 23:00:00') WHERE time_out IS NULL AND date = CURDATE()");
}

// === HANDLE ATTENDANCE SUBMISSION ===
$today_dt = new DateTime('now', new DateTimeZone('Asia/Dhaka'));
$today = $today_dt->format('Y-m-d');

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // 1. Give Daily Attendance (Only GPS)
    if (isset($_POST['give_attendance'])) {
        $lat = $_POST['current_lat'];
        $lng = $_POST['current_lng'];
        $dt = new DateTime('now', new DateTimeZone('Asia/Dhaka'));
        $dt->modify('-5 minutes');
        $time_in = $dt->format('Y-m-d H:i:s'); 

        $stmt = $conn->prepare("INSERT INTO bp_attendance (shop_id, date, time_in, status, lat, lng) VALUES (?, ?, ?, 'present', ?, ?)");
        $stmt->bind_param("issss", $shop_id, $today, $time_in, $lat, $lng);
        $stmt->execute();
        header("Location: dashboard_shop.php");
        exit();
    }

    // 2. Manual Request
    if (isset($_POST['manual_attendance'])) {
        $req_time = $_POST['manual_time']; 
        $reason = $_POST['manual_reason'];
        $dt = new DateTime($today . ' ' . $req_time . ':00', new DateTimeZone('Asia/Dhaka'));
        $dt->modify('-5 minutes');
        $time_in = $dt->format('Y-m-d H:i:s');

        $stmt = $conn->prepare("INSERT INTO bp_attendance (shop_id, date, time_in, status, request_time, note) VALUES (?, ?, ?, 'manual_request', ?, ?)");
        $stmt->bind_param("issss", $shop_id, $today, $time_in, $req_time, $reason);
        $stmt->execute();
        header("Location: dashboard_shop.php");
        exit();
    }
    
    // 3. Daily Check-Out (Triggered by Custom Popup)
    if (isset($_POST['bp_checkout'])) {
        $dt = new DateTime('now', new DateTimeZone('Asia/Dhaka'));
        $dt->modify('-5 minutes');
        $time_out = $dt->format('Y-m-d H:i:s');
        
        $stmt = $conn->prepare("UPDATE bp_attendance SET time_out = ? WHERE shop_id = ? AND date = ?");
        $stmt->bind_param("sis", $time_out, $shop_id, $today);
        $stmt->execute();
        
        $message = "<div class='bg-orange-100 p-3 md:p-4 text-orange-700 rounded-xl mb-4 shadow-sm text-xs md:text-sm font-bold flex items-center gap-2 animate-fade-in-up'><i class='fa-solid fa-person-walking-arrow-right text-lg'></i> Checked out successfully! Have a great time ahead.</div>";
    }
}

// Fetch Attendance Status for CURRENT DAY
$att_check = $conn->query("SELECT * FROM bp_attendance WHERE shop_id = $shop_id AND date = '$today'");
$needs_attendance = ($att_check && $att_check->num_rows == 0);
$today_attendance = $needs_attendance ? null : $att_check->fetch_assoc();

// === SAFE DATABASE FETCHING FOR POS ===
$month_start = date('Y-m-01');
$month_end = date('Y-m-t');

$today_sale = 0;
$today_q = $conn->query("SELECT SUM(total_amount) as total FROM shop_sales WHERE shop_id = $shop_id AND DATE(sale_date) = '$today'");
if ($today_q) { $today_sale = (float)($today_q->fetch_assoc()['total'] ?? 0); }

$monthly_sale = 0;
$month_q = $conn->query("SELECT SUM(total_amount) as total FROM shop_sales WHERE shop_id = $shop_id AND DATE(sale_date) BETWEEN '$month_start' AND '$month_end'");
if ($month_q) { $monthly_sale = (float)($month_q->fetch_assoc()['total'] ?? 0); }

$shop_info_q = $conn->query("SELECT * FROM users WHERE id = $shop_id");
$shop_info = ($shop_info_q && $shop_info_q->num_rows > 0) ? $shop_info_q->fetch_assoc() : [];
$current_balance = isset($shop_info['current_balance']) ? (float)$shop_info['current_balance'] : 0;
$shop_name = !empty($shop_info['shop_name']) ? $shop_info['shop_name'] : 'Shop';
$full_name = !empty($shop_info['full_name']) ? $shop_info['full_name'] : 'BP';
$my_username = $shop_info['username'] ?? '';

// 🔥 FIXED DYNAMIC GREETING LOGIC 🔥
if ($current_hour >= 5 && $current_hour < 12) { 
    $greeting = "Good Morning"; 
    $greet_icon = "fa-sun text-yellow-500"; 
} elseif ($current_hour >= 12 && $current_hour < 17) { 
    $greeting = "Good Afternoon"; 
    $greet_icon = "fa-sun text-orange-500"; 
} elseif ($current_hour >= 17 && $current_hour < 21) { 
    $greeting = "Good Evening"; 
    $greet_icon = "fa-cloud-moon text-indigo-500"; 
} else { 
    $greeting = "Good Night"; 
    $greet_icon = "fa-star-and-crescent text-blue-800"; 
}

// =================================================================
// 🛒 🔥 SMART POS LOGIC (SELL AT MRP, BILL AT TP) 🔥 🛒
// =================================================================
if (isset($_POST['checkout_sale'])) {
    if ($today_attendance && !empty($today_attendance['time_out']) && !isset($_SESSION['impersonator'])) {
        $message = "<div class='bg-red-100 p-4 text-red-700 rounded-xl mb-4 border-l-4 border-red-500 text-sm md:text-base font-bold shadow-sm'><i class='fa-solid fa-lock mr-2'></i> Sale Failed: You have already checked out for today!</div>";
    } else {
        $p_ids = $_POST['p_id'] ?? []; 
        $p_qtys = $_POST['p_qty'] ?? []; 
        $p_prices = $_POST['p_price'] ?? []; 
        
        $cust_name = $conn->real_escape_string($_POST['customer_name'] ?? ''); 
        $cust_phone = $conn->real_escape_string($_POST['customer_phone'] ?? '');
        $discount_pct = isset($_POST['retail_commission']) ? (float)$_POST['retail_commission'] : 0;
        
        if (!empty($p_ids)) {
            $conn->begin_transaction();
            try {
                $sale_ref = "POS-" . time(); 
                $inv_no = "INV-" . date('Ymd') . "-" . rand(100, 999);
                $total_mrp = 0; 
                $total_tp = 0; 
                $date = date('Y-m-d H:i:s');
                
                $stmt_inv = $conn->prepare("INSERT INTO invoices (shop_id, invoice_no, invoice_date, total_mrp, discount_amount, final_amount, invoice_type, customer_name, customer_phone) VALUES (?, ?, ?, 0, 0, 0, 'retail', ?, ?)");
                $stmt_inv->bind_param("issss", $shop_id, $inv_no, $date, $cust_name, $cust_phone);
                $stmt_inv->execute();
                $invoice_id = $conn->insert_id;

                for ($i = 0; $i < count($p_ids); $i++) {
                    $pid = (int)$p_ids[$i]; 
                    $qty = (int)$p_qtys[$i]; 
                    $mrp = (float)$p_prices[$i]; 
                    
                    $curr = $conn->query("SELECT quantity FROM shop_stocks WHERE shop_id=$shop_id AND product_id=$pid");
                    $curr_qty = ($curr && $curr->num_rows > 0) ? $curr->fetch_assoc()['quantity'] : 0;
                    
                    if($qty > $curr_qty) throw new Exception("Stock Low for Product ID: $pid");
                    
                    $prod_q = $conn->query("SELECT buy_price FROM products WHERE id=$pid")->fetch_assoc();
                    $tp = (float)$prod_q['buy_price'];
                    
                    $sub_mrp = $qty * $mrp;
                    $sub_tp = $qty * $tp;
                    
                    $conn->query("UPDATE shop_stocks SET quantity = quantity - $qty WHERE shop_id=$shop_id AND product_id=$pid");
                    $conn->query("INSERT INTO shop_sales (shop_id, product_id, quantity, sale_price, total_amount, sale_ref, sale_date, customer_name, customer_phone) VALUES ($shop_id, $pid, $qty, $mrp, $sub_mrp, '$sale_ref', '$date', '$cust_name', '$cust_phone')");
                    $conn->query("INSERT INTO invoice_items (invoice_id, product_id, quantity, unit_mrp, subtotal) VALUES ($invoice_id, $pid, $qty, $mrp, $sub_mrp)");
                    
                    $total_mrp += $sub_mrp;
                    $total_tp += $sub_tp;
                }
                
                $discount_amount = ($total_mrp * $discount_pct) / 100;
                $final_customer_amount = $total_mrp - $discount_amount;
                
                $conn->query("UPDATE invoices SET total_mrp = $total_mrp, discount_amount = $discount_amount, final_amount = $final_customer_amount WHERE id = $invoice_id");
                $conn->query("UPDATE users SET current_balance = current_balance + $total_tp WHERE id = $shop_id");
                $conn->commit();
                
                $today_sale += $total_mrp; $monthly_sale += $total_mrp; $current_balance += $total_tp;
                
                $message = "<div class='bg-green-100 p-4 text-green-700 rounded-xl mb-4 shadow flex flex-col sm:flex-row justify-between items-center gap-3 animate-fade-in-up'>
                    <div class='font-bold'><i class='fa-solid fa-check-circle mr-1'></i> Sale Successful! Net Payable: ৳$final_customer_amount</div>
                    <button onclick=\"window.dispatchEvent(new CustomEvent('switch-tab', {detail: 'history'}))\" class='bg-blue-600 text-white px-4 py-2 rounded-lg font-bold hover:bg-blue-700 w-full sm:w-auto text-center active:scale-95 transition-transform'><i class='fa-solid fa-clock-rotate-left mr-1'></i> View in History</button>
                </div>";

                // 🔥 AUTO-PRINT SCRIPT INJECTION 🔥
                $message .= "<script>
                    document.addEventListener('DOMContentLoaded', function() {
                        setTimeout(function() {
                            if(window.RECENT_SALES_DATA && window.RECENT_SALES_DATA.length > 0) {
                                openInvoiceModal(0);
                            }
                        }, 400); // slight delay to ensure UI is ready
                    });
                </script>";

            } catch (Exception $e) { $conn->rollback(); $message = "<div class='bg-red-100 p-4 text-red-700 rounded-xl mb-4 border-l-4 border-red-500 text-sm md:text-base font-bold'>Error: ".$e->getMessage()."</div>"; }
        } else { $message = "<div class='bg-yellow-100 p-4 text-yellow-700 rounded-xl mb-4 text-sm md:text-base font-bold'>Cart is empty!</div>"; }
    }
}

// === WITHDRAW LOGIC ===
if (isset($_POST['withdraw_money'])) {
    $amt = (float)$_POST['amount']; $pass = $_POST['admin_password'];
    $adm = $conn->query("SELECT password FROM users WHERE role='admin' LIMIT 1")->fetch_assoc();
    if ($adm && password_verify($pass, $adm['password'])) {
        $bal_q = $conn->query("SELECT current_balance FROM users WHERE id = $shop_id");
        $bal = ($bal_q && $bal_q->num_rows > 0) ? $bal_q->fetch_assoc()['current_balance'] : 0;
        
        if ($amt <= $bal) {
            $conn->query("UPDATE users SET current_balance = current_balance - $amt WHERE id = $shop_id");
            $conn->query("INSERT INTO shop_transactions (shop_id, type, amount, note) VALUES ($shop_id, 'withdraw', $amt, 'Admin Withdraw')");
            $current_balance -= $amt; 
            $message = "<div class='bg-green-100 text-green-700 p-4 rounded-xl font-bold'>Withdraw Successful!</div>";
        } else { $message = "<div class='bg-red-100 text-red-700 p-4 rounded-xl font-bold'>Insufficient Funds</div>"; }
    } else { $message = "<div class='bg-red-100 text-red-700 p-4 rounded-xl font-bold'>Wrong Password</div>"; }
}

// === FETCH DATA ===
$img_select = ($conn->query("SHOW COLUMNS FROM products LIKE 'image'")->num_rows > 0) ? "IFNULL(p.image, 'default.png') as image" : "'default.png' as image";

$stock_array = []; 
$total_stock_qty = 0;
$total_stock_tp = 0;

// 🔥 FIX: Sorted shop stocks by Item Code (LP Serial) properly
$stock_list = $conn->query("SELECT ss.quantity, p.id as pid, p.name, p.item_no, IFNULL(p.buy_price, 0) as buy_price, IFNULL(p.sell_price, 0) as sell_price, $img_select 
                            FROM shop_stocks ss JOIN products p ON ss.product_id = p.id 
                            WHERE ss.shop_id = $shop_id AND ss.quantity > 0 
                            ORDER BY LENGTH(p.item_no) ASC, p.item_no ASC, p.name ASC");
if ($stock_list) { 
    while($s = $stock_list->fetch_assoc()) { 
        $stock_array[] = $s; 
        $total_stock_qty += $s['quantity'];
        $total_stock_tp += ($s['quantity'] * $s['buy_price']);
    } 
}

$trans_list = $conn->query("SELECT * FROM shop_transactions WHERE shop_id = $shop_id ORDER BY id DESC LIMIT 10");

// Recent Sales (Invoices)
$recent_sales = [];
$recent_sales_q = $conn->query("SELECT id as inv_id, invoice_no, invoice_date as s_date, customer_name as c_name, customer_phone as c_phone, total_mrp, discount_amount, final_amount 
                                FROM invoices WHERE shop_id = $shop_id AND invoice_type = 'retail' ORDER BY id DESC LIMIT 100");
if ($recent_sales_q) {
    while($r = $recent_sales_q->fetch_assoc()) {
        $inv_id = $r['inv_id'];
        $items_q = $conn->query("SELECT p.name, ii.quantity, ii.unit_mrp as sale_price, ii.subtotal as total_amount FROM invoice_items ii JOIN products p ON ii.product_id = p.id WHERE ii.invoice_id = $inv_id");
        $items = [];
        if ($items_q) { while($i = $items_q->fetch_assoc()) $items[] = $i; }
        $r['items'] = $items; 
        $r['sale_ref'] = $r['invoice_no'];
        $recent_sales[] = $r;
    }
}
$recent_sales_json = json_encode($recent_sales, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
$stock_array_json = json_encode($stock_array, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);

// 🔥 FETCH PRODUCT WISE HISTORY (LIFETIME & MONTHLY) 🔥
$prod_monthly = []; $prod_lifetime = [];
$pm_q = $conn->query("SELECT p.name, p.item_no, $img_select, SUM(s.quantity) as qty, SUM(s.total_amount) as mrp_total FROM shop_sales s JOIN products p ON s.product_id = p.id WHERE s.shop_id = $shop_id AND DATE(s.sale_date) BETWEEN '$month_start' AND '$month_end' GROUP BY p.id ORDER BY qty DESC");
if($pm_q) { while($r = $pm_q->fetch_assoc()) $prod_monthly[] = $r; }

$pl_q = $conn->query("SELECT p.name, p.item_no, $img_select, SUM(s.quantity) as qty, SUM(s.total_amount) as mrp_total FROM shop_sales s JOIN products p ON s.product_id = p.id WHERE s.shop_id = $shop_id GROUP BY p.id ORDER BY qty DESC");
if($pl_q) { while($r = $pl_q->fetch_assoc()) $prod_lifetime[] = $r; }

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <title>Shop POS App</title>
    
    <script>
        window.RECENT_SALES_DATA = <?php echo $recent_sales_json ?: '[]'; ?>;
        window.STOCK_DATA = <?php echo $stock_array_json ?: '[]'; ?>;
        window.SHOP_NAME = "<?php echo addslashes($shop_name); ?>";
        window.BP_NAME = "<?php echo addslashes($full_name); ?>";
    </script>
    
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    
    <style>
        body { -webkit-tap-highlight-color: transparent; }
        .scrollbar-hide::-webkit-scrollbar { display: none; }
        .scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }
        .custom-scrollbar::-webkit-scrollbar { width: 4px; height: 4px;}
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .scroll-smooth { scroll-behavior: smooth; }
        [x-cloak] { display: none !important; }
        <?php if($needs_attendance): ?> body { overflow: hidden; } <?php endif; ?>
        .animate-fade-in-up { animation: fadeInUp 0.4s ease-out forwards; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        input[type=number]::-webkit-inner-spin-button, input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
    </style>
</head>

<body class="bg-slate-50 font-sans text-slate-800 antialiased" 
      x-data="{ tab: 'sale', recentSales: window.RECENT_SALES_DATA, showProfile: false, showCheckoutModal: false }"
      @switch-tab.window="tab = $event.detail">

    <!-- 📍 SMART ATTENDANCE POPUP OVERLAY 📍 -->
    <?php if($needs_attendance): ?>
    <div id="attendanceOverlay" class="fixed inset-0 z-[9999] bg-slate-900/95 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto">
        <div class="bg-white rounded-3xl w-full max-w-sm shadow-2xl flex flex-col overflow-hidden animate-fade-in-up">
            <div class="bg-blue-600 p-6 text-white text-center relative">
                <i class="fa-solid fa-map-location-dot text-4xl mb-2"></i>
                <h2 class="text-xl font-bold mt-2">Daily Attendance</h2>
                <p class="text-blue-100 text-xs mt-1">Verify location to securely check-in.</p>
            </div>
            <input type="hidden" id="target_lat" value="<?php echo $shop_info['target_lat'] ?? ''; ?>">
            <input type="hidden" id="target_lng" value="<?php echo $shop_info['target_lng'] ?? ''; ?>">

            <div id="auto_section" class="p-5">
                <div id="mapContainer" class="w-full h-32 bg-slate-100 rounded-xl mb-4 overflow-hidden relative border border-slate-200">
                    <iframe id="mapIframe" width="100%" height="100%" frameborder="0" scrolling="no" src="about:blank"></iframe>
                    <div id="mapLoading" class="absolute inset-0 flex flex-col items-center justify-center bg-slate-100">
                        <i class="fa-solid fa-satellite-dish text-3xl text-blue-400 animate-pulse mb-2"></i>
                        <span class="text-[10px] text-slate-500 font-bold uppercase tracking-wider">Acquiring GPS...</span>
                    </div>
                </div>
                <div id="geoMsg" class="text-center font-bold text-xs mb-4 p-3 rounded-lg bg-slate-50 border border-slate-100 text-slate-500">Waiting for location permissions...</div>
                <form method="post" id="autoAttForm">
                    <input type="hidden" name="current_lat" id="current_lat">
                    <input type="hidden" name="current_lng" id="current_lng">
                    <input type="hidden" name="give_attendance" value="1">
                    <button type="submit" id="btnCheckIn" disabled class="w-full py-3.5 bg-green-500 text-white font-black rounded-xl shadow-lg transition-transform active:scale-95 disabled:opacity-50 flex items-center justify-center gap-2 text-base"><i class="fa-solid fa-location-dot"></i> Verify & Check-In</button>
                </form>
                <div class="mt-5 text-center border-t border-slate-100 pt-4">
                    <p class="text-[10px] text-slate-400 mb-1.5">GPS failing or outside range?</p>
                    <button type="button" onclick="toggleManual()" class="text-slate-600 font-bold hover:underline text-xs">Use Manual Request</button>
                </div>
            </div>

            <div id="manual_section" class="p-5 hidden">
                <div class="bg-orange-50 border border-orange-200 p-3 rounded-xl mb-4">
                    <h4 class="font-bold text-orange-700 flex items-center gap-1.5 text-sm mb-1"><i class="fa-solid fa-clock-rotate-left"></i> Manual Request</h4>
                    <p class="text-[10px] text-orange-600 leading-tight">Submit manual attendance. Admin will verify this request.</p>
                </div>
                <form method="post">
                    <div class="space-y-3 mb-5">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1.5">Select Time</label>
                            <input type="time" name="manual_time" required class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl focus:border-blue-500 font-bold text-base text-slate-700 cursor-pointer">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1.5">Reason</label>
                            <textarea name="manual_reason" required rows="2" class="w-full p-3 bg-slate-50 border border-slate-200 rounded-xl focus:border-blue-500 text-xs"></textarea>
                        </div>
                    </div>
                    <button type="submit" name="manual_attendance" class="w-full py-3.5 bg-orange-500 hover:bg-orange-600 text-white font-black rounded-xl shadow-lg transition-transform active:scale-95 flex items-center justify-center gap-2 text-base"><i class="fa-solid fa-paper-plane"></i> Submit Request</button>
                </form>
                <div class="mt-5 text-center border-t border-slate-100 pt-3">
                    <button type="button" onclick="toggleAuto()" class="text-slate-400 font-bold hover:text-slate-600 text-xs flex items-center justify-center gap-1 mx-auto"><i class="fa-solid fa-arrow-left"></i> Back to Map</button>
                </div>
            </div>
        </div>
    </div>
    <script>
        let currentLat = null; let currentLng = null;
        const targetLat = parseFloat(document.getElementById('target_lat').value) || null;
        const targetLng = parseFloat(document.getElementById('target_lng').value) || null;
        function initGeolocation() { if(navigator.geolocation) { navigator.geolocation.getCurrentPosition(showPosition, showErrorPos, { enableHighAccuracy: true, timeout: 10000 }); } else { updateMsg("Geolocation not supported.", "#dc2626"); } }
        function showPosition(position) {
            currentLat = position.coords.latitude; currentLng = position.coords.longitude;
            document.getElementById('current_lat').value = currentLat; document.getElementById('current_lng').value = currentLng;
            document.getElementById('mapLoading').style.display = 'none';
            document.getElementById('mapIframe').src = `https://www.openstreetmap.org/export/embed.html?bbox=${currentLng-0.003},${currentLat-0.003},${currentLng+0.003},${currentLat+0.003}&layer=mapnik&marker=${currentLat},${currentLng}`;
            const btn = document.getElementById('btnCheckIn');
            if(!targetLat || !targetLng) { updateMsg("Admin map missing. Use Manual Request.", "#ea580c"); btn.disabled = true; return; }
            const dist = getDistance(currentLat, currentLng, targetLat, targetLng);
            if(dist <= 80) { updateMsg(`GPS Verified! Dist: ${Math.round(dist)}m`, "#16a34a"); btn.disabled = false; } 
            else { updateMsg(`Too far (${Math.round(dist)}m). Max 80m.`, "#dc2626"); btn.disabled = true; }
        }
        function showErrorPos(error) { document.getElementById('mapLoading').style.display = 'none'; updateMsg("Error getting location. Ensure GPS is ON.", "#dc2626"); }
        function updateMsg(text, color) { const el = document.getElementById('geoMsg'); el.innerText = text; el.style.color = color; el.style.backgroundColor = color+'11'; el.style.borderColor = color+'33'; }
        function getDistance(lat1, lon1, lat2, lon2) { var R = 6371e3; var dLat = (lat2-lat1)*Math.PI/180; var dLon = (lon2-lon1)*Math.PI/180; var a = Math.sin(dLat/2)*Math.sin(dLat/2) + Math.cos(lat1*Math.PI/180)*Math.cos(lat2*Math.PI/180)*Math.sin(dLon/2)*Math.sin(dLon/2); var c = 2*Math.atan2(Math.sqrt(a), Math.sqrt(1-a)); return R * c; }
        function toggleManual() { document.getElementById('auto_section').classList.add('hidden'); document.getElementById('manual_section').classList.remove('hidden'); }
        function toggleAuto() { document.getElementById('manual_section').classList.add('hidden'); document.getElementById('auto_section').classList.remove('hidden'); if(!currentLat) initGeolocation(); }
        window.onload = () => { initGeolocation(); };
    </script>
    <?php endif; ?>

    <!-- ========================================================================= -->
    <!-- NORMAL DASHBOARD RENDERED BELOW -->
    
    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-3 md:p-6 pt-20 md:pt-6 pb-24 min-h-screen relative <?php if($needs_attendance) echo 'opacity-0 blur-sm pointer-events-none'; ?>">

        <!-- 🔥 DYNAMIC HEADER & GREETING 🔥 -->
        <div class="mb-5 md:mb-6 animate-fade-in-up flex justify-between items-start">
            <div>
                <h1 class="text-2xl md:text-3xl font-black text-slate-800 leading-tight tracking-tight">
                    <i class="fa-solid <?php echo $greet_icon; ?> mr-1 md:mr-2"></i> <?php echo $greeting; ?>, <br class="md:hidden">
                    <span class="text-blue-600"><?php echo htmlspecialchars($full_name); ?></span>!
                </h1>
                <p class="text-[10px] md:text-xs font-bold text-slate-500 uppercase tracking-widest mt-1.5 flex items-center gap-1.5"><i class="fa-solid fa-store"></i> <?php echo htmlspecialchars($shop_name); ?></p>
            </div>
            
            <div class="flex items-center gap-2 md:gap-3 shrink-0">
                <!-- 🔥 CHECK OUT BUTTON (Triggers Modal) 🔥 -->
                <?php if(!isset($_SESSION['impersonator'])): ?>
                    <?php if($today_attendance && empty($today_attendance['time_out'])): ?>
                        <button @click="showCheckoutModal = true" type="button" class="bg-red-500 hover:bg-red-600 text-white px-3 md:px-4 py-2 md:py-2.5 rounded-full shadow-sm flex items-center justify-center font-bold transition-colors shrink-0 text-[10px] md:text-xs active:scale-95">
                            <i class="fa-solid fa-person-walking-arrow-right md:mr-1.5"></i> <span class="hidden md:inline">Check Out</span>
                        </button>
                    <?php elseif($today_attendance && !empty($today_attendance['time_out'])): ?>
                        <div class="bg-slate-100 text-slate-400 px-3 md:px-4 py-2 md:py-2.5 rounded-full shadow-sm flex items-center justify-center font-bold shrink-0 text-[10px] md:text-xs border border-slate-200">
                            <i class="fa-solid fa-check-double md:mr-1.5"></i> <span class="hidden md:inline">Checked Out</span>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if(!isset($_SESSION['impersonator'])): ?>
                <button @click="showProfile = true" class="w-10 h-10 md:w-12 md:h-12 bg-white border border-slate-200 rounded-full shadow-sm flex items-center justify-center text-slate-500 hover:text-blue-600 hover:bg-blue-50 transition-colors shrink-0">
                    <i class="fa-solid fa-user-gear text-lg md:text-xl"></i>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- APP-LIKE HORIZONTAL SCROLL STATS -->
        <div class="flex overflow-x-auto gap-3 md:gap-4 mb-5 pb-2 snap-x scrollbar-hide">
            
            <?php if ($current_balance > 0): ?>
            <div class="min-w-[80vw] sm:min-w-[240px] md:flex-1 bg-gradient-to-r from-slate-800 to-slate-900 text-white p-5 md:p-6 rounded-2xl shadow-md border border-slate-700 relative overflow-hidden snap-center shrink-0 animate-fade-in-up">
                <div class="absolute -right-4 -top-4 text-white/5 text-[5rem] md:text-7xl"><i class="fa-solid fa-wallet"></i></div>
                <span class="text-[10px] md:text-xs text-slate-400 uppercase font-bold tracking-widest mb-1 block">Total TP Dues</span>
                <div class="text-2xl md:text-3xl font-extrabold text-red-400">৳ <?php echo number_format($current_balance, 2); ?></div>
            </div>
            <?php endif; ?>

            <div class="min-w-[45vw] sm:min-w-[200px] md:flex-1 bg-white p-5 rounded-2xl shadow-sm border border-blue-100 relative overflow-hidden snap-center shrink-0">
                <div class="absolute -right-2 -top-2 text-blue-50 text-[4rem] md:text-7xl"><i class="fa-solid fa-bolt"></i></div>
                <span class="text-[10px] md:text-xs text-slate-400 uppercase font-bold tracking-widest mb-1 block">Today (MRP)</span>
                <div class="text-xl md:text-3xl font-bold text-blue-600">৳ <?php echo number_format($today_sale); ?></div>
            </div>
            <div class="min-w-[45vw] sm:min-w-[200px] md:flex-1 bg-white p-5 rounded-2xl shadow-sm border border-purple-100 relative overflow-hidden snap-center shrink-0">
                <div class="absolute -right-2 -top-2 text-purple-50 text-[4rem] md:text-7xl"><i class="fa-solid fa-chart-line"></i></div>
                <span class="text-[10px] md:text-xs text-slate-400 uppercase font-bold tracking-widest mb-1 block">Month (MRP)</span>
                <div class="text-xl md:text-3xl font-bold text-purple-600">৳ <?php echo number_format($monthly_sale); ?></div>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- TABS -->
        <div class="flex space-x-2 mb-5 bg-white p-1.5 rounded-xl shadow-sm overflow-x-auto scrollbar-hide border border-slate-100">
            <button @click="tab = 'sale'" :class="tab === 'sale' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 min-w-[80px] py-3 px-2 rounded-lg font-bold text-[11px] md:text-sm transition-all whitespace-nowrap active:scale-95 flex flex-col sm:flex-row items-center justify-center gap-1 md:gap-2">
                <i class="fa-solid fa-cash-register text-sm md:text-base"></i> POS
            </button>
            <button @click="tab = 'history'" :class="tab === 'history' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 min-w-[80px] py-3 px-2 rounded-lg font-bold text-[11px] md:text-sm transition-all whitespace-nowrap active:scale-95 flex flex-col sm:flex-row items-center justify-center gap-1 md:gap-2">
                <i class="fa-solid fa-clock-rotate-left text-sm md:text-base"></i> History
            </button>
            <button @click="tab = 'parcel'" :class="tab === 'parcel' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 min-w-[80px] py-3 px-2 rounded-lg font-bold text-[11px] md:text-sm transition-all whitespace-nowrap active:scale-95 flex flex-col sm:flex-row items-center justify-center gap-1 md:gap-2">
                <i class="fa-solid fa-boxes-stacked text-sm md:text-base"></i> Stock
            </button>
            <button @click="tab = 'hisab'" :class="tab === 'hisab' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 min-w-[80px] py-3 px-2 rounded-lg font-bold text-[11px] md:text-sm transition-all whitespace-nowrap active:scale-95 flex flex-col sm:flex-row items-center justify-center gap-1 md:gap-2">
                <i class="fa-solid fa-wallet text-sm md:text-base"></i> Acc
            </button>
        </div>

        <!-- === TAB 1: POS === -->
        <div x-cloak x-show="tab === 'sale'" class="flex flex-col gap-4 animate-fade-in-up">
            
            <?php if($today_attendance && !empty($today_attendance['time_out']) && !isset($_SESSION['impersonator'])): ?>
            <div class="bg-white rounded-3xl shadow-sm border border-red-100 p-10 flex flex-col items-center justify-center h-[50vh] text-center mt-4">
                <div class="w-24 h-24 bg-red-50 text-red-500 rounded-full flex items-center justify-center text-5xl mb-5 shadow-inner border border-red-100">
                    <i class="fa-solid fa-lock"></i>
                </div>
                <h2 class="text-2xl md:text-3xl font-black text-slate-800 mb-2">POS Locked</h2>
                <p class="text-slate-500 font-medium max-w-md">You have checked out for the day. Sales are disabled until your next shift.</p>
            </div>
            <?php else: ?>
            
            <div class="bg-white p-2 md:p-3 rounded-2xl shadow-sm border border-slate-200 sticky top-16 md:top-4 z-30">
                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 text-base md:text-lg"></i>
                    <input type="text" id="productSearch" placeholder="Search product..." autocomplete="off"
                           class="w-full pl-10 md:pl-12 pr-4 py-3 md:py-3.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 font-bold text-sm md:text-base transition-all"
                           oninput="filterQuickGrid()">
                </div>
            </div>

            <!-- Product Grid -->
            <div class="bg-white p-2.5 md:p-4 rounded-2xl shadow-sm border border-slate-200 h-[35vh] md:h-[350px] overflow-y-auto custom-scrollbar">
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-2.5 md:gap-4" id="quickGrid"></div>
                <div id="noResultsGrid" class="hidden text-center p-8 text-slate-400">
                    <i class="fa-solid fa-box-open text-4xl mb-2 opacity-30"></i><br><span id="noResultText" class="text-xs md:text-sm">No matching products</span>
                </div>
            </div>

            <!-- Cart Section -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-3 md:p-5 flex flex-col">
                <div class="flex justify-between items-center mb-3 pb-2 border-b border-slate-100">
                    <h3 class="font-bold text-slate-800 text-sm md:text-base flex items-center gap-1.5"><i class="fa-solid fa-cart-shopping text-blue-500"></i> Cart</h3>
                    <span class="text-[10px] bg-blue-100 text-blue-700 px-2 py-1 rounded-full font-black tracking-widest uppercase" id="cartCount">0 Item</span>
                </div>
                
                <form id="posForm" method="post" class="flex flex-col flex-1">
                    <input type="hidden" name="checkout_sale" value="1">
                    
                    <div class="overflow-x-auto mb-4 max-h-[25vh] md:max-h-60 overflow-y-auto custom-scrollbar border border-slate-100 rounded-xl shadow-inner bg-slate-50/50">
                        <table class="w-full text-left whitespace-nowrap">
                            <thead class="text-slate-400 text-[9px] md:text-[10px] uppercase bg-slate-100 font-bold tracking-wider sticky top-0 z-10 shadow-sm">
                                <tr>
                                    <th class="p-2 md:p-3 rounded-tl-xl">Item</th>
                                    <th class="w-24 md:w-28 p-2 md:p-3 text-center">Qty</th>
                                    <th class="p-2 md:p-3 text-right hidden sm:table-cell">Price</th>
                                    <th class="p-2 md:p-3 text-right">Sub</th>
                                    <th class="w-8 md:w-10 p-2 md:p-3 text-center rounded-tr-xl"></th>
                                </tr>
                            </thead>
                            <tbody id="cartBody" class="divide-y divide-slate-100 bg-white">
                                <tr><td colspan='5' class='text-center text-slate-400 py-6 text-[10px] md:text-xs italic'>Cart is empty. Tap grid to add.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    
                    <div class="space-y-2 mb-4 bg-slate-50 p-3 rounded-xl border border-slate-100">
                        <input type="text" id="cust_name" name="customer_name" class="w-full p-2.5 border border-slate-200 rounded-lg focus:outline-none focus:border-blue-500 text-xs md:text-sm font-bold text-slate-700" placeholder="Customer Name (Optional)">
                        <input type="tel" id="cust_phone" name="customer_phone" inputmode="tel" class="w-full p-2.5 border border-slate-200 rounded-lg focus:outline-none focus:border-blue-500 text-xs md:text-sm font-bold text-slate-700" placeholder="Mobile Number (Optional)">
                    </div>

                    <div class="bg-slate-50 p-3 rounded-xl border border-slate-100 mb-4 space-y-3">
                        <div class="flex justify-between items-center text-xs md:text-sm font-bold text-slate-500 uppercase tracking-wide">
                            <span>Total MRP</span>
                            <span class="text-sm md:text-base text-slate-700">৳ <span id="cartTotalMrp">0.00</span></span>
                        </div>
                        <div class="flex justify-between items-center text-xs md:text-sm font-bold text-orange-600 border-t border-slate-200 pt-3">
                            <span class="flex items-center gap-2 uppercase tracking-wide">
                                Discount 
                                <input type="number" name="retail_commission" id="retail_commission" value="0" min="0" max="100" step="0.01" class="w-16 p-1.5 border border-orange-200 rounded-lg text-center text-xs focus:outline-none focus:ring-2 focus:ring-orange-500 bg-white shadow-inner text-orange-700 transition-all" oninput="calculateCart()"> %
                            </span>
                            <span class="text-sm md:text-base font-black">- ৳ <span id="cartDiscount">0.00</span></span>
                        </div>
                    </div>

                    <div class="flex justify-between items-center bg-slate-800 text-white p-4 rounded-xl mb-4 shadow-lg">
                        <span class="text-[10px] md:text-xs font-bold uppercase tracking-widest text-slate-300">Net Payable</span> 
                        <span class="text-xl md:text-2xl font-black text-green-400">৳ <span id="cartFinal">0.00</span></span>
                    </div>

                    <button type="button" onclick="submitSale()" class="w-full py-4 bg-blue-600 text-white font-black text-sm md:text-lg rounded-xl hover:bg-blue-700 shadow-lg shadow-blue-500/30 transition-transform active:scale-95 flex justify-center items-center gap-2 mt-auto">
                        <i class="fa-solid fa-check-circle"></i> Confirm Sale
                    </button>
                </form>
            </div>
            
            <?php endif; ?>
        </div>

        <!-- === TAB 2: HISTORY (RECENT, MONTHLY & LIFETIME) === -->
        <div x-cloak x-show="tab === 'history'" class="flex flex-col gap-4 animate-fade-in-up">
            
            <!-- Recent Sales Invoices -->
            <div class="bg-white p-3 md:p-5 rounded-2xl shadow-sm border border-slate-200">
                <h3 class="font-bold text-sm md:text-base mb-3 md:mb-4 text-slate-800 flex items-center gap-2 border-b border-slate-100 pb-2">
                    <i class="fa-solid fa-clock-rotate-left text-blue-500"></i> Recent Sales
                </h3>
                <div class="overflow-x-auto custom-scrollbar max-h-80">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-500 font-bold tracking-wider sticky top-0 z-10">
                            <tr>
                                <th class="p-2 md:p-3 rounded-tl-lg">Details</th>
                                <th class="p-2 md:p-3 text-right">Total</th>
                                <th class="p-2 md:p-3 text-center rounded-tr-lg">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <template x-for="(sale, index) in recentSales" :key="index">
                                <tr class="hover:bg-slate-50">
                                    <td class="p-2 md:p-3">
                                        <div class="font-mono text-blue-600 text-[10px] md:text-xs font-bold" x-text="sale.sale_ref"></div>
                                        <div class="text-slate-700 text-xs md:text-sm font-bold truncate max-w-[120px] md:max-w-[200px]" x-text="sale.c_name || 'Walk-in'"></div>
                                        <div class="text-[9px] md:text-[10px] text-slate-400 font-medium mt-0.5" x-text="formatDate(sale.s_date)"></div>
                                    </td>
                                    <td class="p-2 md:p-3 text-right font-black text-green-600 text-sm md:text-base">৳<span x-text="parseFloat(sale.final_amount).toFixed(0)"></span></td>
                                    <td class="p-2 md:p-3 text-center">
                                        <button type="button" @click="openInvoiceModal(index)" class="bg-blue-50 text-blue-600 active:bg-blue-600 active:text-white px-2.5 py-1.5 md:px-3 md:py-2 rounded-lg text-[10px] md:text-xs font-bold transition-colors shadow-sm border border-blue-100">
                                            <i class="fa-solid fa-print"></i>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="recentSales.length === 0">
                                <td colspan="3" class="p-8 text-center text-slate-400 text-xs italic font-medium">No sales history found.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- This Month's Top Products -->
            <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 md:p-5 bg-gradient-to-r from-purple-50 to-white border-b border-purple-100">
                    <h3 class="font-bold text-purple-800 text-sm md:text-base"><i class="fa-solid fa-calendar-check mr-2 text-lg"></i> This Month's Top Products</h3>
                </div>
                <div class="overflow-x-auto p-1 custom-scrollbar max-h-80">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500 tracking-wider sticky top-0 z-10">
                            <tr><th class="p-4 rounded-tl-lg">Product</th><th class="p-4 text-center">Qty Sold</th><th class="p-4 text-right rounded-tr-lg">MRP Value</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php if(empty($prod_monthly)): echo "<tr><td colspan='3' class='p-10 text-center text-slate-400 text-xs'>No sales this month.</td></tr>"; else: foreach($prod_monthly as $pm): ?>
                            <tr class="hover:bg-purple-50 transition-colors">
                                <td class="p-4 flex items-center gap-3">
                                    <img src="uploads/products/<?php echo htmlspecialchars($pm['image']); ?>" onerror="this.src='https://via.placeholder.com/100'" class="w-10 h-10 rounded-lg object-cover border border-slate-200 bg-white shrink-0">
                                    <div>
                                        <div class="font-bold text-slate-800 text-xs md:text-sm whitespace-normal leading-tight"><?php echo htmlspecialchars($pm['name']); ?></div>
                                        <div class="text-[9px] text-slate-400 font-mono tracking-wider mt-0.5"><?php echo htmlspecialchars($pm['item_no']); ?></div>
                                    </div>
                                </td>
                                <td class="p-4 text-center"><span class="bg-purple-100 text-purple-700 font-bold px-3 py-1.5 rounded-lg text-xs"><?php echo $pm['qty']; ?></span></td>
                                <td class="p-4 text-right font-black text-green-600 text-xs md:text-sm">৳<?php echo number_format($pm['mrp_total']); ?></td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Lifetime Bestsellers -->
            <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 md:p-5 bg-gradient-to-r from-green-50 to-white border-b border-green-100">
                    <h3 class="font-bold text-green-800 text-sm md:text-base"><i class="fa-solid fa-infinity mr-2 text-lg"></i> Lifetime Bestsellers</h3>
                </div>
                <div class="overflow-x-auto p-1 custom-scrollbar max-h-80">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500 tracking-wider sticky top-0 z-10">
                            <tr><th class="p-4 rounded-tl-lg">Product</th><th class="p-4 text-center">Qty Sold</th><th class="p-4 text-right rounded-tr-lg">MRP Value</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php if(empty($prod_lifetime)): echo "<tr><td colspan='3' class='p-10 text-center text-slate-400 text-xs'>No sales recorded yet.</td></tr>"; else: foreach($prod_lifetime as $pl): ?>
                            <tr class="hover:bg-green-50 transition-colors">
                                <td class="p-4 flex items-center gap-3">
                                    <img src="uploads/products/<?php echo htmlspecialchars($pl['image']); ?>" onerror="this.src='https://via.placeholder.com/100'" class="w-10 h-10 rounded-lg object-cover border border-slate-200 bg-white shrink-0">
                                    <div class="whitespace-normal leading-tight font-bold text-slate-800 text-xs md:text-sm"><?php echo htmlspecialchars($pl['name']); ?></div>
                                </td>
                                <td class="p-4 text-center"><span class="bg-green-100 text-green-700 font-bold px-3 py-1.5 rounded-lg text-xs"><?php echo $pl['qty']; ?></span></td>
                                <td class="p-4 text-right font-black text-green-600 text-xs md:text-sm">৳<?php echo number_format($pl['mrp_total']); ?></td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- === TAB 3: STOCK === -->
        <div x-cloak x-show="tab === 'parcel'" class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden animate-fade-in-up">
            <div class="p-3 md:p-4 bg-slate-50 border-b border-slate-100">
                <h3 class="font-bold text-slate-800 text-sm md:text-base flex items-center gap-2"><i class="fa-solid fa-boxes-stacked text-blue-500"></i> Current Inventory</h3>
            </div>
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left text-sm whitespace-nowrap">
                    <thead class="bg-slate-100 text-slate-500 font-bold text-[10px] uppercase tracking-wider">
                        <tr><th class="p-2 md:p-3">Product</th><th class="p-2 md:p-3 text-center">Qty</th><th class="p-2 md:p-3 text-right">MRP</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if (empty($stock_array)): ?>
                            <tr><td colspan="3" class="p-8 text-center text-slate-400 text-xs font-medium">No stock available.</td></tr>
                        <?php else: foreach($stock_array as $s): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="p-2 md:p-3">
                                    <div class="font-bold text-slate-700 text-xs md:text-sm whitespace-normal leading-tight"><?php echo htmlspecialchars($s['name']); ?></div>
                                    <div class="font-mono text-slate-400 text-[9px] md:text-[10px] mt-0.5"><?php echo htmlspecialchars($s['item_no']); ?></div>
                                </td>
                                <td class="p-2 md:p-3 text-center"><span class="bg-green-100 text-green-700 px-2 py-1 rounded-lg font-black text-xs md:text-sm border border-green-200"><?php echo $s['quantity']; ?></span></td>
                                <td class="p-2 md:p-3 text-right font-bold text-slate-600 text-xs md:text-sm">৳<?php echo number_format((float)$s['sell_price'], 0); ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- === TAB 4: ACCOUNTS === -->
        <div x-cloak x-show="tab === 'hisab'" class="flex flex-col gap-4 animate-fade-in-up">
            
            <?php if ($current_balance > 0): ?>
            <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 text-center">
                <div class="w-12 h-12 bg-red-50 text-red-500 rounded-full flex items-center justify-center text-xl mx-auto mb-2"><i class="fa-solid fa-vault"></i></div>
                <p class="text-slate-500 text-[10px] md:text-xs font-bold uppercase tracking-widest mb-1">Total Shop Dues (TP Base)</p>
                <div class="text-3xl md:text-4xl font-black text-slate-800 mb-5 tracking-tight">৳ <?php echo number_format($current_balance, 2); ?></div>
                <button onclick="document.getElementById('withdrawModal').style.display='flex';" class="w-full py-3.5 bg-slate-800 text-white font-bold text-sm md:text-base rounded-xl active:scale-95 transition-transform shadow-md"><i class="fa-solid fa-hand-holding-dollar mr-1"></i> Admin Withdraw</button>
            </div>
            <?php endif; ?>
            
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-3 md:p-4 bg-slate-50 border-b border-slate-100">
                    <h3 class="font-bold text-slate-800 text-sm md:text-base flex items-center gap-2"><i class="fa-solid fa-clock-rotate-left text-blue-500"></i> Withdraw History</h3>
                </div>
                <div class="divide-y divide-slate-100">
                    <?php if($trans_list && $trans_list->num_rows > 0): while($tr=$trans_list->fetch_assoc()): ?>
                        <div class="flex justify-between items-center p-3 md:p-4 hover:bg-slate-50 transition-colors">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 rounded-full bg-red-50 text-red-500 flex items-center justify-center shrink-0"><i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i></div>
                                <div>
                                    <div class="text-[10px] md:text-[11px] text-slate-400 font-bold"><?php echo date('d M Y, h:i A', strtotime($tr['transaction_date'])); ?></div>
                                    <div class="font-bold text-slate-700 text-xs md:text-sm leading-tight mt-0.5"><?php echo htmlspecialchars($tr['note']); ?></div>
                                </div>
                            </div>
                            <div class="font-black text-red-500 text-sm md:text-base">-৳<?php echo number_format((float)$tr['amount'], 0); ?></div>
                        </div>
                    <?php endwhile; else: ?>
                        <div class='p-10 text-slate-400 text-xs text-center font-medium italic flex flex-col items-center justify-center gap-2'>
                            <div class="w-14 h-14 bg-slate-50 rounded-full flex items-center justify-center mb-1"><i class="fa-solid fa-folder-open text-2xl opacity-50"></i></div>
                            <span>No withdraw history found.</span>
                        </div>
                    <?php endif; ?>
                </div>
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
                <form method="post" class="p-6 space-y-4">
                    <input type="hidden" name="update_profile" value="1">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Full Name</label>
                        <input type="text" name="full_name" value="<?php echo htmlspecialchars($full_name); ?>" required class="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all text-sm font-bold text-slate-700 shadow-inner">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Login ID (Username)</label>
                        <input type="text" name="username" value="<?php echo htmlspecialchars($my_username); ?>" required autocomplete="off" class="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all text-sm font-mono font-bold text-blue-700 shadow-inner">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">New Password (Optional)</label>
                        <input type="text" name="new_password" autocomplete="off" placeholder="Leave blank to keep same" class="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all text-sm font-mono placeholder:font-normal shadow-inner">
                    </div>
                    <div class="pt-4 flex gap-3">
                        <button type="button" @click="showProfile = false" class="flex-1 py-3.5 bg-slate-100 rounded-xl font-bold text-sm text-slate-600 active:bg-slate-200 transition-colors">Cancel</button>
                        <button type="submit" class="flex-1 py-3.5 bg-blue-600 text-white font-black text-sm rounded-xl active:scale-95 transition-transform shadow-md shadow-blue-500/30 flex items-center justify-center gap-1"><i class="fa-solid fa-floppy-disk"></i> Update</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Withdraw Modal -->
        <div id="withdrawModal" class="fixed inset-0 z-[100] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;" onclick="if(event.target===this) this.style.display='none';">
            <div class="bg-white rounded-3xl w-full max-w-sm overflow-hidden shadow-2xl animate-fade-in-up">
                <div class="bg-slate-800 p-5 text-white font-bold flex justify-between items-center">
                    <span class="flex items-center gap-2 tracking-wide"><i class="fa-solid fa-lock text-green-400"></i> Admin Auth</span>
                    <button type="button" onclick="document.getElementById('withdrawModal').style.display='none';" class="w-8 h-8 bg-white/10 hover:bg-red-500 rounded-full flex items-center justify-center transition-colors"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form method="post" class="p-6 space-y-5">
                    <div class="text-center mb-2">
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Max Available</p>
                        <p class="text-2xl font-black text-slate-800 tracking-tight">৳ <?php echo number_format($current_balance, 2); ?></p>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1.5 ml-1">Withdraw Amount</label>
                        <input type="number" inputmode="numeric" name="amount" required class="w-full p-4 bg-slate-50 border-2 border-slate-200 rounded-2xl font-black text-2xl text-center text-green-600 focus:outline-none focus:border-green-500 focus:bg-white transition-all shadow-inner" placeholder="৳ 0">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1.5 ml-1">Admin Password</label>
                        <input type="password" name="admin_password" required class="w-full p-4 bg-slate-50 border-2 border-slate-200 rounded-2xl text-center font-bold focus:outline-none focus:border-green-500 focus:bg-white transition-all shadow-inner" placeholder="••••••••">
                    </div>
                    <div class="flex gap-3 pt-2">
                        <button type="button" onclick="document.getElementById('withdrawModal').style.display='none';" class="flex-1 py-4 bg-slate-100 rounded-2xl font-bold text-sm text-slate-600 active:bg-slate-200 transition-colors">Cancel</button>
                        <button type="submit" name="withdraw_money" class="flex-1 py-4 bg-green-500 text-white font-black text-lg rounded-2xl active:scale-95 transition-transform shadow-lg shadow-green-500/30">Confirm</button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Check Out Confirmation Modal -->
        <div x-cloak x-show="showCheckoutModal" class="fixed inset-0 z-[200] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
            <div @click.away="showCheckoutModal = false" class="bg-white rounded-3xl w-full max-w-sm shadow-2xl flex flex-col overflow-hidden animate-fade-in-up">
                <div class="bg-red-600 p-6 text-white text-center relative">
                    <button @click="showCheckoutModal = false" type="button" class="absolute top-4 right-4 w-8 h-8 bg-white/10 hover:bg-white/20 rounded-full flex items-center justify-center transition-colors"><i class="fa-solid fa-xmark"></i></button>
                    <div class="w-16 h-16 bg-white/20 rounded-full flex items-center justify-center text-3xl mx-auto mb-3 backdrop-blur-sm shadow-inner">
                        <i class="fa-solid fa-person-walking-arrow-right"></i>
                    </div>
                    <h3 class="font-black text-xl tracking-wide">Ready to Check Out?</h3>
                </div>
                <div class="p-6 text-center space-y-4">
                    <p class="text-slate-600 font-medium text-sm leading-relaxed">Are you sure you want to end your shift today? <br><br><b class="text-red-500">Note:</b> You cannot check in again today once you check out.</p>
                    
                    <form method="post" class="flex gap-3 pt-4 border-t border-slate-100">
                        <input type="hidden" name="bp_checkout" value="1">
                        <button type="button" @click="showCheckoutModal = false" class="flex-1 py-3.5 bg-slate-100 rounded-xl font-bold text-sm text-slate-600 active:bg-slate-200 transition-colors">Cancel</button>
                        <button type="submit" class="flex-1 py-3.5 bg-red-600 text-white font-black text-sm rounded-xl active:scale-95 transition-transform shadow-md shadow-red-500/30 flex items-center justify-center gap-2 hover:bg-red-700">Confirm</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- View Thermal Invoice Modal (Updated for Print after Sale) -->
        <div id="invoiceModal" class="fixed inset-0 z-[200] bg-black/70 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;" onclick="if(event.target===this) this.style.display='none';">
            <div class="bg-white w-full max-w-sm shadow-2xl flex flex-col max-h-[90vh] overflow-hidden animate-fade-in-up rounded-3xl">
                <div class="p-4 border-b flex justify-between items-center bg-slate-800 text-white shrink-0">
                    <h3 class="font-bold text-sm md:text-base tracking-wide"><i class="fa-solid fa-receipt text-blue-400 mr-2"></i> Thermal Receipt</h3>
                    <button type="button" onclick="document.getElementById('invoiceModal').style.display='none';" class="w-8 h-8 rounded-full bg-white/10 hover:bg-red-500 flex items-center justify-center transition-colors"><i class="fa-solid fa-xmark"></i></button>
                </div>
                
                <div class="p-5 overflow-y-auto bg-white custom-scrollbar flex-1" style="font-family: monospace; color: #000;">
                    <div id="printInvoiceArea" class="w-full mx-auto">
                        <div style="text-align: center; margin-bottom: 12px;">
                            <h2 style="font-size: 16px; font-weight: bold; text-transform: uppercase; margin: 0; line-height: 1.2;"><?php echo htmlspecialchars($shop_name); ?></h2>
                            <p style="font-size: 11px; margin: 4px 0 0 0; color: #444;">BP: <?php echo htmlspecialchars($full_name); ?></p>
                        </div>
                        <div style="border-bottom: 1px dashed #000; margin: 8px 0;"></div>
                        <div style="font-size: 11px; margin-bottom: 10px; line-height: 1.5;">
                            <div style="display: flex; justify-content: space-between;"><span>Ref:</span> <span id="invRef" style="font-weight: bold;"></span></div>
                            <div style="display: flex; justify-content: space-between;"><span>Date:</span> <span id="invDate"></span></div>
                            <div style="display: flex; justify-content: space-between;"><span>Cust:</span> <span id="invCustomer" style="font-weight: bold;"></span></div>
                            <div style="text-align: right;" id="invPhone"></div>
                        </div>
                        <table style="width: 100%; font-size: 11px; border-collapse: collapse; text-align: left; margin-bottom: 5px;">
                            <thead>
                                <tr style="border-top: 1px dashed #000; border-bottom: 1px dashed #000;">
                                    <th style="padding: 6px 0; text-align: left;">Item</th>
                                    <th style="padding: 6px 0; text-align: center; width: 20%;">Qty</th>
                                    <th style="padding: 6px 0; text-align: right; width: 25%;">Tk</th>
                                </tr>
                            </thead>
                            <tbody id="invItems"></tbody>
                        </table>
                        
                        <div style="border-top: 1px dashed #000; margin-top: 5px; padding-top: 6px;">
                            <div style="display: flex; justify-content: space-between; font-size: 12px;">
                                <span>Sub Total:</span>
                                <span>৳<span id="invSubTotal"></span></span>
                            </div>
                            <div id="invDiscountRow" style="display: none; justify-content: space-between; font-size: 12px; margin-top: 2px;">
                                <span>Discount:</span>
                                <span style="color: #e74c3c;">-৳<span id="invDiscount"></span></span>
                            </div>
                            <div style="display: flex; justify-content: space-between; font-weight: bold; font-size: 14px; margin-top: 4px; border-top: 1px dashed #ccc; padding-top: 4px;">
                                <span>Net Payable:</span>
                                <span>৳<span id="invTotal"></span></span>
                            </div>
                        </div>
                        
                        <div style="border-bottom: 1px dashed #000; margin: 12px 0 8px 0;"></div>
                        <div style="text-align: center; font-size: 10px; color: #555; line-height: 1.4;">
                            Thank you for shopping!<br>Software generated receipt.
                        </div>
                    </div>
                </div>
                
                <div class="p-4 border-t bg-slate-50 flex gap-3 shrink-0">
                    <button type="button" onclick="document.getElementById('invoiceModal').style.display='none';" class="flex-1 py-3.5 rounded-xl font-bold bg-slate-200 text-slate-700 text-sm active:bg-slate-300 transition-colors">Close</button>
                    <button type="button" onclick="printPosReceipt('printInvoiceArea')" class="flex-1 bg-blue-600 text-white py-3.5 rounded-xl font-black text-sm flex items-center justify-center gap-2 active:scale-95 shadow-md shadow-blue-500/30 transition-transform"><i class="fa-solid fa-print"></i> Print</button>
                </div>
            </div>
        </div>

        <!-- === MOBILE OPTIMIZED QUANTITY POPUP MODAL === -->
        <div id="qtyModal" class="fixed inset-0 z-[120] bg-black/80 backdrop-blur-sm flex items-center justify-center p-4" style="display: none;" onclick="if(event.target===this) closeQtyModal();">
            <div class="bg-white rounded-[2rem] shadow-2xl w-full max-w-xs p-6 relative z-10 animate-fade-in-up flex flex-col items-center mt-10">
                <button type="button" onclick="closeQtyModal()" class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 p-2 bg-slate-50 rounded-full active:scale-90 w-8 h-8 flex items-center justify-center"><i class="fa-solid fa-xmark text-sm"></i></button>
                
                <div class="w-24 h-24 rounded-2xl border-4 border-white shadow-lg mb-4 -mt-16 bg-white overflow-hidden flex items-center justify-center">
                    <img id="modal_product_image" src="" alt="Product" class="max-w-full max-h-full object-cover">
                </div>
                
                <h3 class="font-black text-base md:text-lg text-slate-800 text-center leading-tight mb-1.5" id="modal_product_name">Product Name</h3>
                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-6 bg-slate-100 px-3 py-1 rounded-full shadow-inner">In Shop: <span id="modal_product_stock" class="text-blue-600 font-black">0</span></p>
                
                <div class="w-full mb-6">
                    <label class="block text-center text-[10px] font-bold text-slate-400 mb-2 uppercase tracking-widest">Qty to Sell</label>
                    <input type="number" id="quick_qty_input" value="1" min="1" inputmode="numeric" pattern="[0-9]*"
                           class="w-full py-4 text-center text-4xl md:text-5xl font-black text-blue-600 bg-blue-50 border-2 border-blue-200 rounded-2xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all shadow-inner">
                </div>
                
                <button type="button" onclick="confirmQty()" class="w-full py-4 bg-blue-600 text-white rounded-2xl font-black text-base md:text-lg shadow-xl shadow-blue-500/40 active:scale-95 transition-transform flex items-center justify-center gap-2">
                    <i class="fa-solid fa-cart-plus"></i> Confirm
                </button>
            </div>
        </div>

    </main>

    <!-- POS AND INVOICE JS -->
    <script>
        function formatDate(dateStr) {
            if(!dateStr) return '';
            const d = new Date(dateStr);
            let hours = d.getHours();
            let ampm = hours >= 12 ? 'PM' : 'AM';
            hours = hours % 12;
            hours = hours ? hours : 12; 
            let mins = d.getMinutes().toString().padStart(2, '0');
            return d.getDate() + ' ' + d.toLocaleString('en-GB', { month: 'short' }) + ', ' + hours + ':' + mins + ' ' + ampm;
        }
        
        function openInvoiceModal(index) {
            if(!window.RECENT_SALES_DATA || window.RECENT_SALES_DATA.length === 0) return;
            const sale = window.RECENT_SALES_DATA[index];
            if(!sale) return;
            
            document.getElementById('invRef').innerText = sale.sale_ref;
            document.getElementById('invDate').innerText = formatDate(sale.s_date);
            document.getElementById('invCustomer').innerText = sale.c_name || 'Walk-in';
            document.getElementById('invPhone').innerText = sale.c_phone || '';
            
            const tbody = document.getElementById('invItems');
            tbody.innerHTML = '';
            sale.items.forEach(item => {
                let shortName = item.name.length > 18 ? item.name.substring(0, 16) + '..' : item.name;
                tbody.innerHTML += `<tr><td style="padding: 6px 0; text-align: left; line-height: 1.2;">${shortName}</td><td style="padding: 6px 0; text-align: center; font-weight: bold;">${item.quantity}</td><td style="padding: 6px 0; text-align: right; font-weight: bold;">${parseFloat(item.total_amount).toFixed(0)}</td></tr>`;
            });
            
            document.getElementById('invSubTotal').innerText = parseFloat(sale.total_mrp).toFixed(2);
            
            if(parseFloat(sale.discount_amount) > 0) {
                document.getElementById('invDiscountRow').style.display = 'flex';
                document.getElementById('invDiscount').innerText = parseFloat(sale.discount_amount).toFixed(2);
            } else {
                document.getElementById('invDiscountRow').style.display = 'none';
            }
            
            document.getElementById('invTotal').innerText = parseFloat(sale.final_amount).toFixed(2);
            document.getElementById('invoiceModal').style.display = 'flex';
        }

        function printPosReceipt(divId) {
            var content = document.getElementById(divId).innerHTML;
            var win = window.open('', '', 'height=600,width=400');
            win.document.write('<html><head><title>Thermal Receipt</title><style>@page { margin: 0; } body { font-family: "Courier New", Courier, monospace; font-size: 11px; color: #000; padding: 0; margin: 0; } .receipt-wrapper { width: 58mm; padding: 4mm; margin: 0 auto; }</style></head><body><div class="receipt-wrapper">' + content + '</div></body></html>');
            win.document.close();
            setTimeout(() => { win.print(); }, 300);
        }

        // === POS QUICK ADD LOGIC ===
        let stockData = [];
        try {
            const rawData = '<?php echo $stock_array ? addslashes(json_encode($stock_array)) : "[]"; ?>';
            stockData = JSON.parse(rawData) || [];
        } catch (e) { stockData = []; }
        
        let cart = [];
        let activeQuickItem = null;

        document.addEventListener('DOMContentLoaded', () => {
            if (stockData && stockData.length > 0) renderQuickGrid(stockData);
            else { 
                let g = document.getElementById('quickGrid');
                let nr = document.getElementById('noResultsGrid');
                if(g && nr) { g.classList.add('hidden'); nr.classList.remove('hidden'); document.getElementById('noResultText').innerText = "Stock is empty."; }
            }
        });

        function renderQuickGrid(list) {
            const grid = document.getElementById('quickGrid');
            const noResults = document.getElementById('noResultsGrid');
            if(!grid || !noResults) return;
            grid.innerHTML = '';
            if(!list || list.length === 0) { grid.classList.add('hidden'); noResults.classList.remove('hidden'); return; }
            grid.classList.remove('hidden'); noResults.classList.add('hidden');
            
            list.forEach(item => {
                const imgPath = item.image && item.image.trim() !== '' ? `uploads/products/${item.image}` : `uploads/products/default.png`;
                const card = document.createElement('div');
                card.className = "bg-white border border-slate-100 rounded-2xl p-2 flex flex-col items-center text-center cursor-pointer active:scale-95 transition-all shadow-sm";
                card.onclick = () => openQtyModal(item);
                
                let shortName = item.name.length > 25 ? item.name.substring(0, 23) + '..' : item.name;
                
                card.innerHTML = `
                    <div class="bg-white p-1 rounded-xl mb-1.5 w-12 h-12 md:w-16 md:h-16 shadow-sm border border-slate-100 flex items-center justify-center shrink-0">
                        <img src="${imgPath}" onerror="this.src='https://via.placeholder.com/150?text=No+Img'" class="max-w-full max-h-full object-cover rounded-lg">
                    </div>
                    <h4 class="font-bold text-[9px] md:text-[11px] text-slate-700 leading-tight h-7 overflow-hidden w-full px-1">${shortName}</h4>
                    <div class="mt-auto bg-slate-50 border border-slate-100 text-slate-500 text-[9px] font-bold px-1.5 py-0.5 rounded flex justify-between w-full shadow-inner mt-1">
                        <span>৳${parseFloat(item.sell_price).toFixed(0)}</span> <span class="text-blue-600 font-black">Stock: ${item.quantity}</span>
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
            activeQuickItem = item;
            document.getElementById('modal_product_name').innerText = item.name;
            document.getElementById('modal_product_stock').innerText = item.quantity;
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

        const qtyInput = document.getElementById('quick_qty_input');
        if (qtyInput) {
            qtyInput.addEventListener('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); confirmQty(); } });
        }

        function processAddToCart(item, inputQty) {
            const existing = cart.find(i => i.pid === item.pid);
            const stockLimit = parseInt(item.quantity);
            if (existing) {
                if(existing.qty + inputQty > stockLimit) { alert(`Max Shop stock is ${stockLimit}.`); return; }
                existing.qty += inputQty;
            } else {
                if (inputQty > stockLimit) { alert(`Added available stock (${stockLimit}) only.`); inputQty = stockLimit; }
                cart.push({ pid: item.pid, name: item.name, price: parseFloat(item.sell_price), max: stockLimit, qty: inputQty });
            }
            renderCartTable();
        }

        function renderCartTable() {
            const tbody = document.getElementById('cartBody'); 
            tbody.innerHTML = ''; 
            
            if(cart.length === 0) { 
                tbody.innerHTML = "<tr><td colspan='5' class='text-center text-slate-400 py-6 text-[10px] md:text-xs italic'>Cart is empty. Tap a product.</td></tr>"; 
            } else {
                cart.forEach((c,i)=>{ 
                    let shortName = c.name.length > 20 ? c.name.substring(0, 18) + '..' : c.name;
                    tbody.innerHTML += `
                    <tr class="border-b border-slate-100 bg-white">
                        <td class="p-2 py-2.5 rounded-l-xl">
                            <div class="font-bold text-slate-800 text-[10px] md:text-xs whitespace-normal leading-tight">${shortName}</div>
                            <div class="text-[9px] text-slate-400 sm:hidden mt-0.5">৳${c.price}</div>
                            <input type="hidden" name="p_id[]" value="${c.pid}"><input type="hidden" name="p_price[]" value="${c.price}">
                        </td>
                        <td class="p-2 text-center w-24 md:w-28">
                            <div class="flex items-center justify-between bg-slate-100 rounded-lg p-0.5 border border-slate-200 shadow-inner w-[85px] mx-auto">
                                <button type="button" onclick="changeQty(${i}, -1)" class="w-6 h-6 flex items-center justify-center bg-white rounded text-slate-500 hover:text-red-500 shadow-sm active:scale-90 transition-transform"><i class="fa-solid fa-minus text-[10px]"></i></button>
                                <input type="number" inputmode="numeric" name="p_qty[]" value="${c.qty}" onchange="directQtyChange(${i}, this.value)" class="w-8 text-center font-bold text-blue-600 bg-transparent outline-none text-xs" min="1" max="${c.max}">
                                <button type="button" onclick="changeQty(${i}, 1)" class="w-6 h-6 flex items-center justify-center bg-white rounded text-slate-500 hover:text-green-500 shadow-sm active:scale-90 transition-transform"><i class="fa-solid fa-plus text-[10px]"></i></button>
                            </div>
                        </td>
                        <td class="p-2 text-right text-slate-400 font-medium text-[10px] md:text-xs hidden sm:table-cell w-16">৳${c.price}</td>
                        <td class="p-2 text-right font-black text-slate-800 text-[11px] md:text-sm w-16">৳${(c.price*c.qty).toFixed(0)}</td>
                        <td class="p-2 text-center rounded-r-xl w-8 md:w-10">
                            <button type="button" onclick="remCart(${i})" class="text-red-400 hover:text-red-600 bg-red-50 p-1.5 md:p-2 rounded-lg active:scale-90 transition-transform"><i class="fa-solid fa-trash text-[10px] md:text-xs"></i></button>
                        </td>
                    </tr>`; 
                });
            }
            calculateCart();
        }

        function changeQty(idx, change) {
            let q = cart[idx].qty + change;
            if(q < 1) q = 1;
            if(q > cart[idx].max) { alert(`Max stock: ${cart[idx].max}`); q = cart[idx].max; }
            cart[idx].qty = q;
            renderCartTable();
        }

        function directQtyChange(idx, val) {
            let q = parseInt(val);
            if(isNaN(q) || q < 1) q = 1;
            if(q > cart[idx].max) { alert(`Max stock: ${cart[idx].max}`); q = cart[idx].max; }
            cart[idx].qty = q;
            renderCartTable();
        }

        function remCart(idx) {
            cart.splice(idx, 1);
            renderCartTable();
        }

        function calculateCart() {
            let totalMrp = 0;
            let totalItems = 0;
            cart.forEach(c => { 
                totalMrp += (c.qty * c.price); 
                totalItems += c.qty;
            });
            
            let discPct = parseFloat(document.getElementById('retail_commission').value) || 0;
            let discVal = (totalMrp * discPct) / 100;
            let final = totalMrp - discVal;

            document.getElementById('cartCount').innerText = totalItems + " Item" + (totalItems !== 1 ? 's' : ''); 
            document.getElementById('cartTotalMrp').innerText = totalMrp.toFixed(2);
            document.getElementById('cartDiscount').innerText = discVal.toFixed(2);
            document.getElementById('cartFinal').innerText = final.toFixed(2);
        }

        function submitSale() { 
            if(cart.length===0) { alert("Cart is empty!"); return; } 
            if(!confirm("Process Sale?")) return; 
            
            const btn = event.currentTarget;
            btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin text-lg"></i> Processing...';
            btn.disabled = true;
            
            document.getElementById('posForm').submit(); 
        }

        // =================================================================
        // 🔥 AUTO-RELOAD AT MIDNIGHT & VISIBILITY CHECK FOR WEBVIEW APP 🔥
        // =================================================================
        function scheduleMidnightRefresh() {
            var now = new Date();
            var night = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1, 0, 0, 5); // 12:00:05 AM tomorrow
            var msToMidnight = night.getTime() - now.getTime();
            
            setTimeout(function() {
                window.location.reload(true);
            }, msToMidnight);
        }
        
        // Start the timer
        scheduleMidnightRefresh();

        // If the app is kept in background and user opens it the next day
        let loadedDate = new Date().getDate();
        document.addEventListener("visibilitychange", function() {
            if (document.visibilityState === 'visible') {
                if (new Date().getDate() !== loadedDate) {
                    // Date changed while in background! Refreshing...
                    window.location.reload(true);
                }
            }
        });
    </script>
</body>
</html>