<?php
ob_start();
session_start();

date_default_timezone_set('Asia/Dhaka');
include 'db.php';
mysqli_report(MYSQLI_REPORT_OFF);
$conn->query("SET time_zone = '+06:00'");

// 🔥 STRICT PERMISSION CHECK 🔥
$active_perms = $_SESSION['perms'] ?? [];
if (!isset($_SESSION['user_id']) || empty($active_perms['dash_retail'])) {
    header("Location: login.php");
    exit();
}

$shop_id = $_SESSION['user_id'];
$message = "";

// =================================================================
// 🚀 BACK TO ORIGIN LOGIC (IMPERSONATION RESTORE)
// =================================================================
if (isset($_GET['action']) && $_GET['action'] == 'back_to_admin') {
    if (isset($_SESSION['impersonator'])) {
        // Restore Admin/ASM Credentials
        $_SESSION['user_id'] = $_SESSION['impersonator'];
        $original_role = $_SESSION['impersonator_role'] ?? 'admin';
        $_SESSION['role'] = $original_role; 
        
        // Restore original Admin/ASM permissions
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

// =================================================================
// 🔥 DYNAMIC TAB PERMISSIONS 🔥
// =================================================================
$can_pos_sale = !empty($active_perms['tab_pos']);
$can_end_stock = !empty($active_perms['tab_end_stock']);
$can_stock = !empty($active_perms['tab_stock']);
$can_history = !empty($active_perms['tab_history']);
$can_accounts = !empty($active_perms['tab_accounts']);

// Auto-fallback Tab if something is hidden
$default_tab = 'none';
if ($can_pos_sale) $default_tab = 'sale';
elseif ($can_end_stock) $default_tab = 'recon';
elseif ($can_stock) $default_tab = 'inventory';
elseif ($can_history) $default_tab = 'perf';
elseif ($can_accounts) $default_tab = 'hisab';

// =================================================================
// 🛠️ AUTO-HEAL: UPDATE INVOICES TABLE FOR RETAIL SALES
// =================================================================
$check_tp = $conn->query("SHOW COLUMNS FROM users LIKE 'tp_balance'");
if ($check_tp && $check_tp->num_rows == 0) $conn->query("ALTER TABLE users ADD COLUMN tp_balance DECIMAL(10,2) DEFAULT 0.00 AFTER current_balance");

$check_inv_type = $conn->query("SHOW COLUMNS FROM invoices LIKE 'invoice_type'");
if ($check_inv_type && $check_inv_type->num_rows == 0) {
    $conn->query("ALTER TABLE invoices ADD COLUMN customer_name VARCHAR(100) NULL AFTER shop_id");
    $conn->query("ALTER TABLE invoices ADD COLUMN customer_phone VARCHAR(20) NULL AFTER customer_name");
    $conn->query("ALTER TABLE invoices ADD COLUMN invoice_type ENUM('wholesale', 'retail') DEFAULT 'wholesale' AFTER invoice_no");
}

// === 🛒 HANDLE RETAIL POS SALE ===
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['checkout_retail_sale'])) {
    if(!$can_pos_sale) die("Permission Denied for POS Sale.");

    $c_name = $conn->real_escape_string($_POST['customer_name'] ?? 'Walk-in Customer');
    $c_phone = $conn->real_escape_string($_POST['customer_phone'] ?? '');
    $comm_pct = isset($_POST['retail_commission']) ? floatval($_POST['retail_commission']) : 0;
    
    $p_ids = $_POST['p_id'] ?? [];
    $p_qtys = $_POST['p_qty'] ?? [];
    $p_prices = $_POST['p_price'] ?? []; 
    
    if (!empty($p_ids)) {
        $conn->begin_transaction();
        try {
            $sale_ref = "POS-" . time(); 
            $total_mrp_sale = 0; $total_tp_sale = 0; $date = date('Y-m-d H:i:s');
            
            // SEQUENTIAL INVOICE GENERATOR FOR POS SALE
            $prefix = "SALESS120326-";
            $seq_q = $conn->query("SELECT invoice_no FROM invoices WHERE invoice_no LIKE '$prefix%' ORDER BY id DESC LIMIT 1");
            if ($seq_q && $seq_q->num_rows > 0) {
                $last_inv = $seq_q->fetch_assoc()['invoice_no'];
                $parts = explode('-', $last_inv);
                $last_seq = intval(end($parts));
                $next_seq = $last_seq + 1;
            } else {
                $next_seq = 1;
            }
            $inv_no = $prefix . str_pad($next_seq, 3, "0", STR_PAD_LEFT);
            
            $stmt_inv = $conn->prepare("INSERT INTO invoices (invoice_no, invoice_type, shop_id, customer_name, customer_phone, invoice_date, total_mrp, discount_amount, final_amount) VALUES (?, 'retail', ?, ?, ?, ?, 0, 0, 0)");
            $stmt_inv->bind_param("sisss", $inv_no, $shop_id, $c_name, $c_phone, $date);
            $stmt_inv->execute();
            $invoice_id = $conn->insert_id;

            $stmt_ss = $conn->prepare("INSERT INTO shop_sales (shop_id, product_id, quantity, sale_price, total_amount, sale_ref, sale_date, customer_name, customer_phone) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt_ii = $conn->prepare("INSERT INTO invoice_items (invoice_id, product_id, quantity, unit_mrp, subtotal) VALUES (?, ?, ?, ?, ?)");

            for ($i = 0; $i < count($p_ids); $i++) {
                $pid = intval($p_ids[$i]); $qty = intval($p_qtys[$i]); $mrp = floatval($p_prices[$i]);
                $subtotal_mrp = $qty * $mrp;
                
                $p_info = $conn->query("SELECT buy_price FROM products WHERE id = $pid")->fetch_assoc();
                $subtotal_tp = $qty * $p_info['buy_price'];
                $total_mrp_sale += $subtotal_mrp; $total_tp_sale += $subtotal_tp;
                
                $curr = $conn->query("SELECT quantity FROM shop_stocks WHERE shop_id=$shop_id AND product_id=$pid");
                $curr_qty = ($curr && $curr->num_rows > 0) ? $curr->fetch_assoc()['quantity'] : 0;
                if($qty > $curr_qty) throw new Exception("Stock Low for Product ID: $pid");
                
                $conn->query("UPDATE shop_stocks SET quantity = quantity - $qty WHERE shop_id=$shop_id AND product_id=$pid");
                $stmt_ss->bind_param("iiiddssss", $shop_id, $pid, $qty, $mrp, $subtotal_mrp, $sale_ref, $date, $c_name, $c_phone);
                $stmt_ss->execute();
                $stmt_ii->bind_param("iiidd", $invoice_id, $pid, $qty, $mrp, $subtotal_mrp);
                $stmt_ii->execute();
            }
            
            $discount_amount = ($total_mrp_sale * $comm_pct) / 100;
            $final_amount = $total_mrp_sale - $discount_amount;
            
            $conn->query("UPDATE invoices SET total_mrp = $total_mrp_sale, discount_amount = $discount_amount, final_amount = $final_amount WHERE id = $invoice_id");
            $conn->query("UPDATE users SET current_balance = current_balance + $final_amount, tp_balance = tp_balance + $total_tp_sale WHERE id = $shop_id");
            
            $conn->commit();
            $message = "<div class='bg-green-100 border border-green-200 p-4 text-green-800 rounded-xl mb-4 shadow-sm flex flex-col sm:flex-row justify-between items-center gap-3 animate-fade-in-up'><div class='font-bold'><i class='fa-solid fa-circle-check text-green-600 text-xl mr-2 align-middle'></i> POS Sale Successful! Invoice: $inv_no</div><a href='print_invoice.php?id=$invoice_id' target='_blank' class='bg-green-600 text-white px-5 py-2.5 rounded-lg text-sm font-bold shadow-md hover:bg-green-700 transition-transform active:scale-95 text-center'><i class='fa-solid fa-print mr-1'></i> Print Receipt</a></div>";
        } catch (Exception $e) { 
            $conn->rollback(); 
            $message = "<div class='bg-red-100 p-4 text-red-700 rounded-xl mb-4 border-l-4 border-red-500 font-medium'>Error: ".$e->getMessage()."</div>"; 
        }
    } else { 
        $message = "<div class='bg-yellow-100 p-4 text-yellow-700 rounded-xl mb-4 shadow font-bold'><i class='fa-solid fa-triangle-exclamation mr-2'></i> Cart is empty!</div>"; 
    }
}


// === HANDLE MONTHLY STOCK RECONCILIATION ===
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['reconcile_stock'])) {
    if(!$can_end_stock) die("Permission Denied for End Stock.");

    $p_ids = $_POST['p_id'] ?? [];
    $actual_qtys = $_POST['actual_qty'] ?? [];
    $db_qtys = $_POST['db_qty'] ?? [];
    
    $total_mrp_sale = 0; $total_tp_sale = 0; $items_sold = [];
    $conn->begin_transaction();
    try {
        for ($i = 0; $i < count($p_ids); $i++) {
            $pid = intval($p_ids[$i]); $actual = intval($actual_qtys[$i]); $db = intval($db_qtys[$i]);
            $sold_qty = $db - $actual;
            if ($sold_qty > 0) {
                $p_info = $conn->query("SELECT name, buy_price, sell_price FROM products WHERE id = $pid")->fetch_assoc();
                $tp = $p_info['buy_price']; $mrp = $p_info['sell_price'];
                $subtotal_mrp = $sold_qty * $mrp; $subtotal_tp = $sold_qty * $tp;
                $total_mrp_sale += $subtotal_mrp; $total_tp_sale += $subtotal_tp;
                $items_sold[] = ['pid' => $pid, 'qty' => $sold_qty, 'mrp' => $mrp, 'subtotal' => $subtotal_mrp];
                
                $conn->query("UPDATE shop_stocks SET quantity = $actual WHERE shop_id = $shop_id AND product_id = $pid");
                
                $sale_ref = "REC-" . time(); $date = date('Y-m-d H:i:s');
                $stmt_ss = $conn->prepare("INSERT INTO shop_sales (shop_id, product_id, quantity, sale_price, total_amount, sale_ref, sale_date, customer_name) VALUES (?, ?, ?, ?, ?, ?, ?, 'Stock Reconciliation')");
                $stmt_ss->bind_param("iiiddss", $shop_id, $pid, $sold_qty, $mrp, $subtotal_mrp, $sale_ref, $date);
                $stmt_ss->execute();
            }
        }
        
        if ($total_mrp_sale > 0) {
            $date = date('Y-m-d H:i:s');
            
            // SEQUENTIAL INVOICE GENERATOR FOR RECONCILIATION
            $prefix = "MS-SS120326-";
            $seq_q = $conn->query("SELECT invoice_no FROM invoices WHERE invoice_no LIKE '$prefix%' ORDER BY id DESC LIMIT 1");
            if ($seq_q && $seq_q->num_rows > 0) {
                $last_inv = $seq_q->fetch_assoc()['invoice_no'];
                $parts = explode('-', $last_inv);
                $last_seq = intval(end($parts));
                $next_seq = $last_seq + 1;
            } else {
                $next_seq = 1;
            }
            $inv_no = $prefix . str_pad($next_seq, 3, "0", STR_PAD_LEFT);
            
            $stmt_inv = $conn->prepare("INSERT INTO invoices (invoice_no, invoice_type, shop_id, customer_name, invoice_date, total_mrp, discount_amount, final_amount) VALUES (?, 'retail', ?, 'Stock Reconciliation', ?, ?, 0, ?)");
            $stmt_inv->bind_param("sisdd", $inv_no, $shop_id, $date, $total_mrp_sale, $total_mrp_sale);
            $stmt_inv->execute();
            $invoice_id = $conn->insert_id;
            
            $stmt_ii = $conn->prepare("INSERT INTO invoice_items (invoice_id, product_id, quantity, unit_mrp, subtotal) VALUES (?, ?, ?, ?, ?)");
            foreach($items_sold as $it) {
                $stmt_ii->bind_param("iiidd", $invoice_id, $it['pid'], $it['qty'], $it['mrp'], $it['subtotal']);
                $stmt_ii->execute();
            }
            $conn->query("UPDATE users SET current_balance = current_balance + $total_mrp_sale, tp_balance = tp_balance + $total_tp_sale WHERE id = $shop_id");
            $message = "<div class='bg-blue-100 border border-blue-200 p-4 text-blue-800 rounded-xl mb-4 shadow-sm flex flex-col sm:flex-row justify-between items-center gap-3 animate-fade-in-up'><div class='font-bold'><i class='fa-solid fa-clipboard-check text-blue-600 text-xl mr-2 align-middle'></i> Stock Reconciled Successfully! Invoice: $inv_no</div><a href='print_invoice.php?id=$invoice_id' target='_blank' class='bg-blue-600 text-white px-5 py-2.5 rounded-lg text-sm font-bold shadow-md hover:bg-blue-700 transition-transform active:scale-95 text-center'><i class='fa-solid fa-print mr-1'></i> Print Invoice</a></div>";
        } else {
            $message = "<div class='bg-slate-200 p-4 text-slate-700 rounded-xl mb-4 shadow-sm font-bold'><i class='fa-solid fa-thumbs-up mr-2'></i> Stock is perfectly matched. No new sales to generate.</div>";
        }
        $conn->commit();
    } catch (Exception $e) { $conn->rollback(); $message = "<div class='bg-red-100 p-4 text-red-700 rounded-xl mb-4 border-l-4 border-red-500'>Error: ".$e->getMessage()."</div>"; }
}

// === HANDLE WITHDRAW (FROM TP BALANCE) ===
if (isset($_POST['withdraw_money'])) {
    if(!$can_accounts) die("Permission Denied for Accounts.");
    $amt = (float)$_POST['amount']; 
    $pass = $_POST['admin_password'];
    $adm = $conn->query("SELECT password FROM users WHERE role='admin' LIMIT 1")->fetch_assoc();
    
    if ($adm && password_verify($pass, $adm['password'])) {
        $bal_q = $conn->query("SELECT tp_balance FROM users WHERE id = $shop_id");
        $tp_bal = ($bal_q && $bal_q->num_rows > 0) ? $bal_q->fetch_assoc()['tp_balance'] : 0;
        
        if ($amt <= $tp_bal) {
            $conn->query("UPDATE users SET tp_balance = tp_balance - $amt WHERE id = $shop_id");
            $conn->query("INSERT INTO shop_transactions (shop_id, type, amount, note) VALUES ($shop_id, 'withdraw', $amt, 'Admin Withdraw from TP Balance')");
            $message = "<div class='bg-green-100 text-green-700 p-4 rounded-xl mb-4 font-bold shadow-sm'><i class='fa-solid fa-money-bill-transfer mr-2'></i> Withdraw Successful!</div>";
        } else { $message = "<div class='bg-red-100 text-red-700 p-4 rounded-xl mb-4 font-bold shadow-sm'>Insufficient TP Balance</div>"; }
    } else { $message = "<div class='bg-red-100 text-red-700 p-4 rounded-xl mb-4 font-bold shadow-sm'>Wrong Password</div>"; }
}

// === SAFE DATABASE FETCHING ===
$today = date('Y-m-d');
$month_start = date('Y-m-01');
$month_end = date('Y-m-t');

$today_mrp_sale = 0; $monthly_mrp_sale = 0;
$today_tp_sale = 0;  $monthly_tp_sale = 0;

$sales_q = $conn->query("SELECT s.quantity, p.buy_price, p.sell_price, s.sale_date FROM shop_sales s JOIN products p ON s.product_id = p.id WHERE s.shop_id = $shop_id AND DATE(s.sale_date) BETWEEN '$month_start' AND '$month_end'");
if ($sales_q) {
    while ($r = $sales_q->fetch_assoc()) {
        $mrp_total = $r['quantity'] * $r['sell_price'];
        $tp_total = $r['quantity'] * $r['buy_price'];
        $monthly_mrp_sale += $mrp_total; $monthly_tp_sale += $tp_total;
        if(date('Y-m-d', strtotime($r['sale_date'])) == $today) {
            $today_mrp_sale += $mrp_total; $today_tp_sale += $tp_total;
        }
    }
}

$shop_info_q = $conn->query("SELECT * FROM users WHERE id = $shop_id");
$shop_info = ($shop_info_q && $shop_info_q->num_rows > 0) ? $shop_info_q->fetch_assoc() : [];
$mrp_balance = isset($shop_info['current_balance']) ? (float)$shop_info['current_balance'] : 0;
$tp_balance = isset($shop_info['tp_balance']) ? (float)$shop_info['tp_balance'] : 0;
$shop_name = !empty($shop_info['shop_name']) ? $shop_info['shop_name'] : 'Retail Shop';
$full_name = !empty($shop_info['full_name']) ? $shop_info['full_name'] : 'Manager';

$stock_array = []; 
$total_stock_qty = 0; $total_stock_tp = 0;
$has_img = ($conn->query("SHOW COLUMNS FROM products LIKE 'image'")->num_rows > 0);
$img_col = $has_img ? "IFNULL(p.image, 'default.png') as image" : "'default.png' as image";

$stock_list = $conn->query("SELECT ss.quantity, p.id as pid, p.name, p.item_no, IFNULL(p.buy_price, 0) as buy_price, IFNULL(p.sell_price, 0) as sell_price, $img_col 
                            FROM shop_stocks ss 
                            JOIN products p ON ss.product_id = p.id 
                            WHERE ss.shop_id = $shop_id AND ss.quantity > 0
                            ORDER BY p.name ASC");
if ($stock_list) { 
    while($s = $stock_list->fetch_assoc()) { 
        $stock_array[] = $s; 
        $total_stock_qty += $s['quantity'];
        $total_stock_tp += ($s['quantity'] * $s['buy_price']);
    } 
}

$trans_list = $conn->query("SELECT * FROM shop_transactions WHERE shop_id = $shop_id ORDER BY id DESC LIMIT 10");

$prod_monthly = []; $prod_lifetime = [];
$pm_q = $conn->query("SELECT p.name, p.item_no, p.image, SUM(s.quantity) as qty, SUM(s.quantity * p.sell_price) as mrp_total, SUM(s.quantity * p.buy_price) as tp_total FROM shop_sales s JOIN products p ON s.product_id = p.id WHERE s.shop_id = $shop_id AND DATE(s.sale_date) BETWEEN '$month_start' AND '$month_end' GROUP BY p.id ORDER BY qty DESC");
if($pm_q) { while($r = $pm_q->fetch_assoc()) $prod_monthly[] = $r; }

$pl_q = $conn->query("SELECT p.name, p.item_no, p.image, SUM(s.quantity) as qty, SUM(s.quantity * p.sell_price) as mrp_total, SUM(s.quantity * p.buy_price) as tp_total FROM shop_sales s JOIN products p ON s.product_id = p.id WHERE s.shop_id = $shop_id GROUP BY p.id ORDER BY qty DESC");
if($pl_q) { while($r = $pl_q->fetch_assoc()) $prod_lifetime[] = $r; }

$stock_array_json = json_encode($stock_array, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Retail Shop Dashboard</title>
    <script>window.STOCK_DATA = <?php echo $stock_array_json ?: '[]'; ?>;</script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap');
        body { font-family: 'Inter', sans-serif; background-color: #f1f5f9; }
        .scrollbar-hide::-webkit-scrollbar { display: none; }
        .scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }
        [x-cloak] { display: none !important; }
        input[type=number]::-webkit-inner-spin-button, input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
        input[type=number] { -moz-appearance: textfield; }
        .product-card:focus, .pos-product-card:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.3); background-color: #eff6ff; }
        .animate-fade-in-up { animation: fadeInUp 0.4s ease-out forwards; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
    </style>
</head>

<body class="text-slate-800 antialiased selection:bg-blue-200" x-data="{ tab: '<?php echo $default_tab; ?>' }" @switch-tab.window="tab = $event.detail">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-3 md:p-6 pt-20 md:pt-6 pb-24 min-h-screen">
        
        <?php if(isset($_SESSION['impersonator'])): 
            $imp_role = $_SESSION['impersonator_role'] ?? 'admin';
            $back_text = ($imp_role == 'admin') ? 'Back to Admin' : 'Back to Dashboard';
        ?>
        <div class="bg-red-600 text-white p-3 rounded-2xl shadow-lg shadow-red-500/20 mb-5 flex justify-between items-center animate-fade-in-up border border-red-500">
            <div class="flex items-center gap-2 font-bold"><div class="bg-white/20 p-2 rounded-xl"><i class="fa-solid fa-user-secret text-xl"></i></div><span><?php echo ucfirst($imp_role); ?> View</span></div>
            <a href="dashboard_retail.php?action=back_to_admin" class="bg-white text-red-600 px-4 py-2 rounded-xl font-bold shadow-md text-sm active:scale-95 transition-transform"><i class="fa-solid fa-arrow-left mr-2"></i> <?php echo $back_text; ?></a>
        </div>
        <?php endif; ?>

        <!-- APP HEADER & STATS -->
        <div class="mb-5 px-1">
            <h1 class="text-3xl font-black text-slate-800 leading-tight tracking-tight"><?php echo htmlspecialchars($shop_name); ?></h1>
            <p class="text-xs font-bold text-slate-500 uppercase tracking-widest mt-1.5"><i class="fa-solid fa-store mr-1 text-blue-500"></i> Retail / POS App</p>
        </div>

        <div class="flex overflow-x-auto gap-4 mb-6 pb-2 snap-x scrollbar-hide px-1">
            <?php if($can_accounts): ?>
            <div class="min-w-[220px] flex-1 bg-gradient-to-br from-blue-600 to-blue-800 text-white p-5 rounded-3xl shadow-lg shadow-blue-500/30 snap-center shrink-0 relative overflow-hidden">
                <div class="absolute -right-4 -bottom-4 text-white/10 text-7xl"><i class="fa-solid fa-wallet"></i></div>
                <span class="text-[10px] text-blue-200 uppercase font-bold tracking-widest block mb-1">Withdrawable TP</span>
                <div class="text-3xl font-black text-white">৳ <?php echo number_format($tp_balance, 2); ?></div>
            </div>
            <?php endif; ?>
            <div class="min-w-[180px] flex-1 bg-white p-5 rounded-3xl shadow-sm border border-slate-100 snap-center shrink-0">
                <span class="text-[10px] text-slate-400 uppercase font-bold tracking-widest block mb-1">This Month (MRP)</span>
                <div class="text-2xl font-black text-green-500">৳ <?php echo number_format($monthly_mrp_sale, 2); ?></div>
            </div>
            <div class="min-w-[180px] flex-1 bg-white p-5 rounded-3xl shadow-sm border border-slate-100 snap-center shrink-0">
                <span class="text-[10px] text-slate-400 uppercase font-bold tracking-widest block mb-1">This Month (TP)</span>
                <div class="text-2xl font-black text-purple-500">৳ <?php echo number_format($monthly_tp_sale, 2); ?></div>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- 🔥 DYNAMIC PERMISSION TABS 🔥 -->
        <?php if($default_tab !== 'none'): ?>
        <div class="flex w-full mb-6 bg-white p-1.5 rounded-2xl shadow-sm border border-slate-200 overflow-x-auto scrollbar-hide gap-1.5 animate-fade-in-up">
            <?php if($can_pos_sale): ?>
            <button @click="tab = 'sale'" :class="tab === 'sale' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 py-3 px-4 rounded-xl font-bold text-xs md:text-sm transition-all whitespace-nowrap active:scale-95 flex items-center gap-2">
                <i class="fa-solid fa-cash-register"></i> POS
            </button>
            <?php endif; ?>
            
            <?php if($can_end_stock): ?>
            <button @click="tab = 'recon'" :class="tab === 'recon' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 py-3 px-4 rounded-xl font-bold text-xs md:text-sm transition-all whitespace-nowrap active:scale-95 flex items-center gap-2">
                <i class="fa-solid fa-clipboard-check"></i> End Stock
            </button>
            <?php endif; ?>
            
            <?php if($can_stock): ?>
            <button @click="tab = 'inventory'" :class="tab === 'inventory' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 py-3 px-4 rounded-xl font-bold text-xs md:text-sm transition-all whitespace-nowrap active:scale-95 flex items-center gap-2">
                <i class="fa-solid fa-boxes-stacked"></i> Inventory
            </button>
            <?php endif; ?>

            <?php if($can_history): ?>
            <button @click="tab = 'perf'" :class="tab === 'perf' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 py-3 px-4 rounded-xl font-bold text-xs md:text-sm transition-all whitespace-nowrap active:scale-95 flex items-center gap-2">
                <i class="fa-solid fa-chart-pie"></i> Sales History
            </button>
            <?php endif; ?>

            <?php if($can_accounts): ?>
            <button @click="tab = 'hisab'" :class="tab === 'hisab' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 py-3 px-4 rounded-xl font-bold text-xs md:text-sm transition-all whitespace-nowrap active:scale-95 flex items-center gap-2">
                <i class="fa-solid fa-wallet"></i> Account
            </button>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="bg-red-50 text-red-500 p-6 rounded-2xl text-center border border-red-200">
            <i class="fa-solid fa-lock text-4xl mb-3"></i>
            <h3 class="font-bold text-lg">No Features Enabled</h3>
            <p class="text-sm">Admin has not enabled any app features for this account.</p>
        </div>
        <?php endif; ?>

        <!-- ======================================================= -->
        <!-- 🔥 TAB 1: RETAIL POS (RESTRICTED) 🔥 -->
        <!-- ======================================================= -->
        <?php if($can_pos_sale): ?>
        <div x-cloak x-show="tab === 'sale'" class="flex flex-col lg:flex-row gap-5 pb-6 animate-fade-in-up">
            <div class="w-full lg:w-2/3 flex flex-col gap-4">
                <div class="bg-white p-3 rounded-3xl shadow-sm border border-slate-200 sticky top-[60px] md:top-4 z-30">
                    <div class="relative">
                        <i class="fa-solid fa-magnifying-glass absolute left-5 top-1/2 -translate-y-1/2 text-slate-400 text-lg"></i>
                        <input type="text" id="posSearch" placeholder="Search product... (Press ↓ to jump)" autocomplete="off"
                               class="w-full pl-12 pr-4 py-3.5 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:ring-2 focus:ring-blue-500 font-bold text-sm md:text-base transition-all"
                               oninput="filterPosGrid()">
                    </div>
                </div>

                <div class="bg-white p-3 md:p-5 rounded-3xl shadow-sm border border-slate-200 h-[45vh] min-h-[350px] overflow-y-auto">
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 md:gap-4 p-1" id="posGrid"></div>
                    <div id="posNoResults" class="hidden text-center p-10 text-slate-400 flex flex-col items-center">
                        <div class="bg-slate-50 w-20 h-20 rounded-full flex items-center justify-center mb-3"><i class="fa-solid fa-box-open text-4xl opacity-50"></i></div>
                        <span class="font-medium">No products in stock</span>
                    </div>
                </div>
            </div>

            <div class="w-full lg:w-1/3">
                <div class="bg-white rounded-3xl shadow-lg shadow-slate-200/50 border border-slate-200 p-5 min-h-[250px] flex flex-col lg:sticky lg:top-24">
                    <div class="flex justify-between items-center mb-4 pb-3 border-b border-slate-100">
                        <h3 class="font-bold text-slate-800 text-base"><i class="fa-solid fa-cart-shopping text-blue-500 mr-2"></i> Current Sale</h3>
                        <div class="flex items-center gap-2">
                            <span class="text-[10px] bg-blue-100 text-blue-700 px-3 py-1.5 rounded-lg font-black uppercase tracking-widest" id="posCartCount">0</span>
                            <button type="button" onclick="clearPosCart()" class="text-red-500 hover:bg-red-50 p-1.5 rounded-lg transition-colors" title="Clear Cart"><i class="fa-solid fa-trash-can text-sm"></i></button>
                        </div>
                    </div>
                    
                    <form id="posForm" method="post" class="flex-1 flex flex-col">
                        <input type="hidden" name="checkout_retail_sale" value="1">
                        
                        <div class="space-y-3 mb-5 bg-slate-50 p-4 rounded-2xl border border-slate-100 shadow-inner">
                            <div class="relative">
                                <i class="fa-solid fa-user absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                                <input type="text" name="customer_name" class="w-full pl-8 pr-3 py-2.5 border border-slate-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-xs font-bold text-slate-700 transition-all" placeholder="Customer Name (Optional)">
                            </div>
                            <div class="relative">
                                <i class="fa-solid fa-phone absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                                <input type="tel" name="customer_phone" inputmode="tel" class="w-full pl-8 pr-3 py-2.5 border border-slate-200 rounded-xl bg-white focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-xs font-bold text-slate-700 transition-all" placeholder="Mobile Number (Optional)">
                            </div>
                        </div>

                        <div class="overflow-x-auto flex-1 mb-5 max-h-56 overflow-y-auto border border-slate-100 rounded-2xl custom-scrollbar">
                            <table class="w-full text-left text-sm whitespace-nowrap">
                                <thead class="text-slate-400 text-[10px] uppercase bg-slate-50 font-bold tracking-wider sticky top-0 z-10 shadow-sm">
                                    <tr>
                                        <th class="p-3">Item</th>
                                        <th class="w-20 p-3 text-center">Qty</th>
                                        <th class="w-20 p-3 text-right">Price</th>
                                        <th class="w-8 p-3 text-center"></th>
                                    </tr>
                                </thead>
                                <tbody id="posBody" class="divide-y divide-slate-50">
                                    <tr><td colspan='4' class='text-center text-slate-400 py-10 text-[11px] italic font-medium'>Cart is empty. Add items from grid.</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="bg-slate-50 p-4 rounded-2xl mb-5 border border-slate-200 shadow-sm space-y-3">
                            <div class="flex justify-between items-center text-xs font-bold text-slate-500 uppercase tracking-wide">
                                <span>Total MRP</span>
                                <span class="text-sm text-slate-700">৳ <span id="posTotalMrp">0.00</span></span>
                            </div>
                            <div class="flex justify-between items-center text-xs font-bold text-orange-600 border-t border-slate-200 pt-3">
                                <span class="flex items-center gap-2 uppercase tracking-wide">
                                    Discount 
                                    <input type="number" name="retail_commission" id="retail_commission" value="0" min="0" max="100" step="0.01" class="w-16 p-1.5 border border-orange-200 rounded-lg text-center text-xs focus:outline-none focus:ring-2 focus:ring-orange-500 bg-white shadow-inner text-orange-700 transition-all" oninput="renderPosTable()"> %
                                </span>
                                <span class="text-sm font-black">- ৳ <span id="posCommissionVal">0.00</span></span>
                            </div>
                        </div>

                        <div class="bg-slate-800 text-white p-5 rounded-2xl mb-5 flex justify-between items-center shadow-lg relative overflow-hidden">
                            <div class="absolute -right-4 -bottom-4 text-white/5 text-6xl"><i class="fa-solid fa-receipt"></i></div>
                            <span class="text-xs font-bold uppercase tracking-widest text-slate-300 relative z-10">Net Payable</span>
                            <span class="text-3xl font-black text-green-400 relative z-10">৳ <span id="posTotalVal">0.00</span></span>
                        </div>

                        <button type="button" onclick="submitPosSale()" class="w-full py-4 bg-blue-600 hover:bg-blue-700 text-white font-black text-sm rounded-2xl shadow-xl shadow-blue-500/30 active:scale-95 transition-all flex items-center justify-center gap-2 mt-auto hover:-translate-y-1">
                            <i class="fa-solid fa-print text-lg"></i> Checkout & Print
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ======================================================= -->
        <!-- 🔥 TAB 2: END STOCK RECONCILIATION (RESTRICTED) 🔥 -->
        <!-- ======================================================= -->
        <?php if($can_end_stock): ?>
        <div x-cloak x-show="tab === 'recon'" class="flex flex-col lg:flex-row gap-5 pb-6 animate-fade-in-up">
            <div class="w-full lg:w-2/3 flex flex-col gap-4">
                <div class="bg-orange-50 border border-orange-200 p-4 md:p-5 rounded-3xl flex items-start gap-4 shadow-sm">
                    <div class="bg-orange-100 p-2.5 rounded-full"><i class="fa-solid fa-clipboard-check text-orange-500 text-xl"></i></div>
                    <div>
                        <h4 class="font-bold text-orange-800 text-sm md:text-base">Monthly Stock Reconciliation</h4>
                        <p class="text-xs text-orange-600/80 mt-1 leading-relaxed">Search and select products. Enter the <b>Actual Quantity Left</b> in the shop. System will auto-calculate what was sold and generate an invoice automatically.</p>
                    </div>
                </div>

                <div class="bg-white p-3 rounded-3xl shadow-sm border border-slate-200 sticky top-[60px] md:top-4 z-30">
                    <div class="relative">
                        <i class="fa-solid fa-magnifying-glass absolute left-5 top-1/2 -translate-y-1/2 text-slate-400 text-lg"></i>
                        <input type="text" id="reconSearch" placeholder="Search to reconcile... (Press ↓ to jump to grid)" autocomplete="off"
                               class="w-full pl-12 pr-4 py-3.5 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:ring-2 focus:ring-blue-500 font-bold text-sm md:text-base transition-all"
                               oninput="filterReconGrid()">
                    </div>
                </div>

                <div class="bg-white p-3 md:p-5 rounded-3xl shadow-sm border border-slate-200 h-[45vh] min-h-[350px] overflow-y-auto">
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 md:gap-4 p-1" id="reconGrid"></div>
                    <div id="reconNoResults" class="hidden text-center p-10 text-slate-400 flex flex-col items-center">
                        <div class="bg-slate-50 w-20 h-20 rounded-full flex items-center justify-center mb-3"><i class="fa-solid fa-clipboard-list text-4xl opacity-50"></i></div>
                        <span class="font-medium">No products found</span>
                    </div>
                </div>
            </div>

            <div class="w-full lg:w-1/3">
                <div class="bg-white rounded-3xl shadow-lg shadow-slate-200/50 border border-slate-200 p-5 min-h-[250px] flex flex-col lg:sticky lg:top-24">
                    <div class="flex justify-between items-center mb-4 pb-3 border-b border-slate-100">
                        <h3 class="font-bold text-slate-800 text-base"><i class="fa-solid fa-list-check text-blue-500 mr-2"></i> Settlement List</h3>
                        <div class="flex items-center gap-2">
                            <span class="text-[10px] bg-blue-100 text-blue-700 px-3 py-1.5 rounded-lg font-black uppercase tracking-widest" id="reconCount">0</span>
                            <button type="button" onclick="clearReconCart()" class="text-red-500 hover:bg-red-50 p-1.5 rounded-lg transition-colors" title="Clear List"><i class="fa-solid fa-trash-can text-sm"></i></button>
                        </div>
                    </div>
                    
                    <form id="reconForm" method="post" class="flex-1 flex flex-col">
                        <input type="hidden" name="reconcile_stock" value="1">
                        
                        <div class="overflow-x-auto flex-1 mb-5 max-h-60 overflow-y-auto border border-slate-100 rounded-2xl custom-scrollbar">
                            <table class="w-full text-left text-sm whitespace-nowrap">
                                <thead class="text-slate-400 text-[9px] uppercase bg-slate-50 font-bold tracking-wider sticky top-0 z-10 shadow-sm">
                                    <tr>
                                        <th class="p-3 rounded-tl-lg">Product</th>
                                        <th class="w-12 p-3 text-center">DB</th>
                                        <th class="w-20 p-3 text-center text-blue-600">Left</th>
                                        <th class="w-12 p-3 text-center text-green-500">Sold</th>
                                        <th class="w-8 p-3 text-center rounded-tr-lg"></th>
                                    </tr>
                                </thead>
                                <tbody id="reconBody" class="divide-y divide-slate-50">
                                    <tr><td colspan='5' class='text-center text-slate-400 py-10 text-[11px] italic font-medium'>List is empty. Select from grid.</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="bg-emerald-50 p-4 rounded-2xl mb-5 border border-emerald-100 shadow-inner">
                            <div class="flex justify-between items-center text-xs font-bold text-emerald-700 uppercase tracking-widest">
                                <span>Total Sold Calc</span>
                                <span class="text-emerald-600 text-lg font-black" id="totalSoldCalc">0 Items</span>
                            </div>
                        </div>

                        <button type="button" onclick="submitRecon()" class="w-full py-4 bg-blue-600 hover:bg-blue-700 text-white font-black text-sm rounded-2xl shadow-xl shadow-blue-500/30 active:scale-95 transition-all flex items-center justify-center gap-2 mt-auto hover:-translate-y-1">
                            <i class="fa-solid fa-file-invoice-dollar text-lg"></i> Process Settlement
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ======================================================= -->
        <!-- TAB 3: SHOP STOCK OVERVIEW -->
        <!-- ======================================================= -->
        <?php if($can_stock): ?>
        <div x-cloak x-show="tab === 'inventory'" class="space-y-5 animate-fade-in-up">
            <div class="grid grid-cols-2 gap-4">
                <div class="bg-white p-6 rounded-3xl shadow-sm border border-slate-100 flex flex-col justify-center items-center text-center hover:shadow-md transition-shadow">
                    <div class="bg-blue-50 w-12 h-12 rounded-full flex items-center justify-center mb-2"><i class="fa-solid fa-cubes text-blue-500 text-xl"></i></div>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Total Items in Shop</p>
                    <h3 class="text-4xl font-black text-blue-600 tracking-tight"><?php echo number_format($total_stock_qty); ?></h3>
                </div>
                <div class="bg-white p-6 rounded-3xl shadow-sm border border-slate-100 flex flex-col justify-center items-center text-center hover:shadow-md transition-shadow">
                    <div class="bg-purple-50 w-12 h-12 rounded-full flex items-center justify-center mb-2"><i class="fa-solid fa-tags text-purple-500 text-xl"></i></div>
                    <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Total Stock Value (TP)</p>
                    <h3 class="text-3xl font-black text-purple-600 tracking-tight">৳ <?php echo number_format($total_stock_tp); ?></h3>
                </div>
            </div>

            <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-5 bg-slate-50 border-b border-slate-100 flex justify-between items-center">
                    <h3 class="font-bold text-slate-800 text-base"><i class="fa-solid fa-boxes-stacked text-blue-500 mr-2"></i> Current Inventory</h3>
                </div>
                <div class="overflow-x-auto p-1">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-100 text-[10px] font-bold uppercase text-slate-500 tracking-wider">
                            <tr>
                                <th class="p-4 rounded-tl-lg">Product Name</th>
                                <th class="p-4 text-center">Stock</th>
                                <th class="p-4 text-right">Unit TP</th>
                                <th class="p-4 text-right rounded-tr-lg">Total TP</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php if (empty($stock_array)): echo "<tr><td colspan='4' class='p-10 text-center text-slate-400 italic'>No stock available.</td></tr>"; else: foreach($stock_array as $s): ?>
                                <tr class="hover:bg-blue-50/50 transition-colors">
                                    <td class="p-4">
                                        <div class="flex items-center gap-3">
                                            <img src="uploads/products/<?php echo htmlspecialchars($s['image']); ?>" onerror="this.src='https://via.placeholder.com/100'" class="w-10 h-10 rounded-lg object-cover border border-slate-200 bg-white">
                                            <div>
                                                <div class="font-bold text-slate-800 text-sm"><?php echo htmlspecialchars($s['name']); ?></div>
                                                <div class="text-[10px] text-slate-400 font-mono tracking-wider"><?php echo htmlspecialchars($s['item_no']); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="p-4 text-center"><span class="bg-blue-100 text-blue-700 px-3 py-1.5 rounded-lg font-black"><?php echo $s['quantity']; ?></span></td>
                                    <td class="p-4 text-right text-slate-500 font-medium">৳<?php echo number_format($s['buy_price'], 2); ?></td>
                                    <td class="p-4 text-right font-black text-purple-600">৳<?php echo number_format($s['quantity'] * $s['buy_price'], 2); ?></td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ======================================================= -->
        <!-- TAB 4: PRODUCT WISE PERFORMANCE / HISTORY -->
        <!-- ======================================================= -->
        <?php if($can_history): ?>
        <div x-cloak x-show="tab === 'perf'" class="space-y-5 animate-fade-in-up">
            <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-5 bg-gradient-to-r from-purple-50 to-white border-b border-purple-100"><h3 class="font-bold text-purple-800 text-base"><i class="fa-solid fa-calendar-check mr-2"></i> This Month's Top Products</h3></div>
                <div class="overflow-x-auto p-1">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500 tracking-wider">
                            <tr><th class="p-4 rounded-tl-lg">Product</th><th class="p-4 text-center">Qty Sold</th><th class="p-4 text-right">TP Value</th><th class="p-4 text-right rounded-tr-lg">MRP Value</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php if(empty($prod_monthly)): echo "<tr><td colspan='4' class='p-10 text-center text-slate-400'>No sales this month.</td></tr>"; else: foreach($prod_monthly as $pm): 
                                $imgPath = !empty($pm['image']) ? $pm['image'] : 'default.png';
                            ?>
                            <tr class="hover:bg-purple-50/50 transition-colors">
                                <td class="p-4 flex items-center gap-3">
                                    <img src="uploads/products/<?php echo $imgPath; ?>" onerror="this.src='https://via.placeholder.com/100'" class="w-10 h-10 rounded-lg object-cover border border-slate-200 bg-white">
                                    <div>
                                        <div class="font-bold text-slate-800 text-sm"><?php echo htmlspecialchars($pm['name']); ?></div>
                                        <div class="text-[10px] text-slate-400 font-mono tracking-wider"><?php echo htmlspecialchars($pm['item_no']); ?></div>
                                    </div>
                                </td>
                                <td class="p-4 text-center"><span class="bg-purple-100 text-purple-700 font-bold px-3 py-1.5 rounded-lg"><?php echo $pm['qty']; ?></span></td>
                                <td class="p-4 text-right font-bold text-slate-500 text-sm">৳<?php echo number_format($pm['tp_total']); ?></td>
                                <td class="p-4 text-right font-black text-green-600 text-sm">৳<?php echo number_format($pm['mrp_total']); ?></td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-5 bg-gradient-to-r from-green-50 to-white border-b border-green-100"><h3 class="font-bold text-green-800 text-base"><i class="fa-solid fa-infinity mr-2 text-lg"></i> Lifetime Bestsellers</h3></div>
                <div class="overflow-x-auto p-1">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 text-[10px] font-bold uppercase text-slate-500 tracking-wider">
                            <tr><th class="p-4 rounded-tl-lg">Product</th><th class="p-4 text-center">Qty Sold</th><th class="p-4 text-right">TP Value</th><th class="p-4 text-right rounded-tr-lg">MRP Value</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php if(empty($prod_lifetime)): echo "<tr><td colspan='4' class='p-10 text-center text-slate-400'>No sales recorded yet.</td></tr>"; else: foreach($prod_lifetime as $pl): 
                                $imgPath = !empty($pl['image']) ? $pl['image'] : 'default.png';
                            ?>
                            <tr class="hover:bg-green-50/50 transition-colors">
                                <td class="p-4 flex items-center gap-3">
                                    <img src="uploads/products/<?php echo $imgPath; ?>" onerror="this.src='https://via.placeholder.com/100'" class="w-10 h-10 rounded-lg object-cover border border-slate-200 bg-white">
                                    <div>
                                        <div class="font-bold text-slate-800 text-sm"><?php echo htmlspecialchars($pl['name']); ?></div>
                                    </div>
                                </td>
                                <td class="p-4 text-center"><span class="bg-green-100 text-green-700 font-bold px-3 py-1.5 rounded-lg"><?php echo $pl['qty']; ?></span></td>
                                <td class="p-4 text-right font-bold text-slate-500 text-sm">৳<?php echo number_format($pl['tp_total']); ?></td>
                                <td class="p-4 text-right font-black text-green-600 text-sm">৳<?php echo number_format($pl['mrp_total']); ?></td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ======================================================= -->
        <!-- TAB 5: ACCOUNTS & WITHDRAW -->
        <!-- ======================================================= -->
        <?php if($can_accounts): ?>
        <div x-cloak x-show="tab === 'hisab'" class="flex flex-col gap-5 animate-fade-in-up">
            <div class="bg-gradient-to-br from-slate-800 to-slate-900 text-white p-8 rounded-3xl shadow-xl text-center relative overflow-hidden border border-slate-700">
                <div class="absolute -right-4 -bottom-4 text-white/5 text-[150px] leading-none"><i class="fa-solid fa-money-bill-wave"></i></div>
                <p class="text-slate-400 text-xs font-bold uppercase tracking-widest mb-2 relative z-10">Available TP Balance</p>
                <div class="text-5xl font-black text-green-400 mb-8 relative z-10 tracking-tight">৳ <?php echo number_format($tp_balance, 2); ?></div>
                <button onclick="document.getElementById('withdrawModal').style.display='flex';" class="w-full sm:w-2/3 mx-auto py-4 bg-green-500 text-white font-black text-lg rounded-2xl active:scale-95 transition-transform shadow-lg shadow-green-500/40 relative z-10 flex items-center justify-center gap-2 hover:-translate-y-1">
                    <i class="fa-solid fa-money-bill-transfer"></i> Request TP Withdraw
                </button>
            </div>
            
            <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                    <h3 class="font-bold text-slate-800 text-base"><i class="fa-solid fa-clock-rotate-left text-blue-500 mr-2"></i> Transaction History</h3>
                </div>
                <div class="p-2 divide-y divide-slate-50">
                    <?php if($trans_list && $trans_list->num_rows > 0): while($tr=$trans_list->fetch_assoc()): ?>
                        <div class="flex justify-between items-center p-4 hover:bg-slate-50 rounded-xl transition-colors">
                            <div class="flex gap-3 items-center">
                                <div class="bg-red-50 text-red-500 w-10 h-10 rounded-full flex items-center justify-center text-lg"><i class="fa-solid fa-arrow-up-right-from-square"></i></div>
                                <div>
                                    <span class="font-black text-slate-800 uppercase text-[11px] tracking-wider"><?php echo $tr['type']; ?></span><br>
                                    <span class="text-[10px] font-bold text-slate-400"><?php echo date('d M Y, h:i A', strtotime($tr['transaction_date'])); ?></span>
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="font-black text-red-500 text-base">- ৳<?php echo number_format((float)$tr['amount'], 0); ?></div>
                                <span class="text-[9px] text-slate-500 font-bold bg-slate-100 px-2 py-0.5 rounded uppercase tracking-wider"><?php echo htmlspecialchars($tr['note']); ?></span>
                            </div>
                        </div>
                    <?php endwhile; else: ?>
                        <div class="p-10 text-center text-slate-400 font-medium flex flex-col items-center">
                            <div class="bg-slate-50 w-16 h-16 rounded-full flex items-center justify-center mb-3"><i class="fa-solid fa-receipt text-2xl opacity-50"></i></div>
                            No withdrawals yet.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- ======================================================= -->
        <!-- MODALS -->
        <!-- ======================================================= -->
        
        <?php if($can_accounts): ?>
        <!-- Withdraw Modal -->
        <div id="withdrawModal" class="fixed inset-0 z-[100] bg-slate-900/60 backdrop-blur-md items-center justify-center p-4" style="display: none;">
            <div class="bg-white rounded-[2rem] w-full max-w-sm overflow-hidden shadow-2xl animate-fade-in-up">
                <div class="bg-slate-900 p-6 text-white flex justify-between items-center">
                    <span class="font-black flex items-center gap-2 text-lg tracking-wide"><i class="fa-solid fa-lock text-green-400"></i> Admin Auth</span>
                    <button type="button" onclick="document.getElementById('withdrawModal').style.display='none';" class="w-8 h-8 flex items-center justify-center rounded-full bg-white/10 hover:bg-red-500 transition-colors"><i class="fa-solid fa-xmark text-sm"></i></button>
                </div>
                <form method="post" class="p-6 space-y-6">
                    <div class="text-center mb-2">
                        <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest">Withdrawing from TP</p>
                        <p class="text-3xl font-black text-slate-800 tracking-tight mt-1">Max: ৳<?php echo number_format($tp_balance, 2); ?></p>
                    </div>
                    <div>
                        <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-2 mb-1 block">Amount to Withdraw</label>
                        <input type="number" inputmode="numeric" name="amount" max="<?php echo $tp_balance; ?>" required class="w-full p-4 border-2 border-slate-200 bg-slate-50 rounded-2xl font-black text-3xl text-center focus:border-green-500 focus:bg-white focus:ring-4 focus:ring-green-500/20 outline-none text-green-600 transition-all" placeholder="৳ 0">
                    </div>
                    <div>
                        <label class="text-[10px] font-bold text-slate-400 uppercase tracking-widest ml-2 mb-1 block">Admin Password</label>
                        <input type="password" name="admin_password" required class="w-full p-4 border-2 border-slate-200 bg-slate-50 rounded-2xl text-center font-bold text-lg focus:border-green-500 focus:bg-white focus:ring-4 focus:ring-green-500/20 outline-none transition-all" placeholder="••••••••">
                    </div>
                    <div class="flex gap-3 pt-2">
                        <button type="button" onclick="document.getElementById('withdrawModal').style.display='none';" class="flex-1 py-4 bg-slate-100 rounded-2xl font-bold text-slate-600 hover:bg-slate-200 transition-colors">Cancel</button>
                        <button type="submit" name="withdraw_money" class="flex-1 py-4 bg-green-500 hover:bg-green-600 text-white font-black text-lg rounded-2xl shadow-lg shadow-green-500/30 active:scale-95 transition-all">Confirm</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- POS / RECON QTY MODAL (Shared) -->
        <div id="qtyModal" class="fixed inset-0 z-[120] bg-slate-900/60 backdrop-blur-md p-4 flex items-center justify-center" style="display: none;">
            <div class="bg-white rounded-[2rem] shadow-2xl w-full max-w-xs p-6 relative z-10 animate-fade-in-up flex flex-col items-center">
                <button type="button" onclick="closeQtyModal()" class="absolute top-4 right-4 text-slate-400 hover:text-red-500 p-2 bg-slate-50 hover:bg-red-50 rounded-full active:scale-90 transition-all w-8 h-8 flex items-center justify-center"><i class="fa-solid fa-xmark text-sm"></i></button>
                
                <div class="bg-white p-2 rounded-3xl shadow-lg border border-slate-100 mb-4 -mt-12 relative z-20">
                    <img id="modal_product_image" src="" alt="Product" class="w-20 h-20 rounded-2xl object-cover">
                </div>
                
                <h3 class="font-black text-lg text-slate-800 text-center leading-tight mb-1" id="modal_product_name">Product Name</h3>
                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-6 bg-slate-100 px-4 py-1.5 rounded-full border border-slate-200">DB Stock: <span id="modal_product_stock" class="text-blue-600 font-black text-sm">0</span></p>
                
                <div class="w-full mb-6">
                    <label id="qtyModalLabel" class="block text-center text-[10px] font-bold text-slate-400 mb-2 uppercase tracking-widest">Quantity</label>
                    <input type="number" id="shared_qty_input" value="1" min="0" inputmode="numeric" pattern="[0-9]*"
                           class="w-full py-4 px-4 text-center text-5xl font-black text-blue-600 bg-blue-50 border-2 border-blue-200 rounded-2xl focus:outline-none focus:border-blue-600 focus:bg-white focus:ring-4 focus:ring-blue-500/20 transition-all shadow-inner">
                </div>
                
                <button type="button" onclick="confirmQtyModal()" class="w-full py-4 bg-blue-600 hover:bg-blue-700 text-white rounded-2xl font-black text-lg shadow-lg shadow-blue-500/40 active:scale-95 transition-all flex items-center justify-center gap-2">
                    <i class="fa-solid fa-check"></i> Add/Save Item
                </button>
            </div>
        </div>

    </main>

    <!-- CORE JAVASCRIPT FOR GRIDS -->
    <script>
        const stockData = window.STOCK_DATA || [];
        
        let currentModalMode = 'pos';
        let activeItem = null;
        let activeIndex = -1;
        let filteredList = [];

        let posCart = [];
        let reconCart = [];

        document.addEventListener('DOMContentLoaded', () => {
            renderPosGrid(stockData);
            renderReconGrid(stockData);
        });

        // ==========================================
        // SHARED MODAL & KEYBOARD LOGIC
        // ==========================================
        function openQtyModal(item, index, mode) {
            currentModalMode = mode;
            activeItem = item;
            activeIndex = index;
            
            document.getElementById('modal_product_name').innerText = item.name;
            document.getElementById('modal_product_stock').innerText = item.quantity;
            document.getElementById('modal_product_image').src = item.image && item.image.trim() !== '' ? `uploads/products/${item.image}` : `uploads/products/default.png`;
            
            const input = document.getElementById('shared_qty_input');
            const label = document.getElementById('qtyModalLabel');

            if(mode === 'pos') {
                label.innerText = "Sale Quantity";
                const existing = posCart.find(i => i.pid === item.pid);
                input.value = existing ? existing.qty : 1;
            } else {
                label.innerText = "Physically Left in Shop?";
                const existing = reconCart.find(i => i.pid === item.pid);
                input.value = existing ? existing.actual : 0;
            }

            document.getElementById('qtyModal').style.display = 'flex'; 
            setTimeout(() => { input.focus(); input.select(); }, 50);
        }

        function closeQtyModal(nextIndex = -1) { 
            document.getElementById('qtyModal').style.display = 'none'; 
            activeItem = null; 
            
            if (nextIndex !== -1 && nextIndex < filteredList.length) {
                setTimeout(() => focusCard(nextIndex, currentModalMode), 50);
            } else {
                let searchBox = document.getElementById(currentModalMode === 'pos' ? 'posSearch' : 'reconSearch');
                if(searchBox) searchBox.focus();
            }
        }

        function confirmQtyModal() {
            const input = document.getElementById('shared_qty_input');
            let val = parseInt(input.value);
            if (isNaN(val) || val < 0) val = 0;
            
            let nextIdx = -1;
            if (activeItem) {
                let dbStock = parseInt(activeItem.quantity);
                if (currentModalMode === 'pos') {
                    if(val < 1) val = 1;
                    if(val > dbStock) { alert("Max shop stock is " + dbStock); val = dbStock; }
                    addToPosCart(activeItem, val);
                } else {
                    if(val > dbStock) { alert("Cannot have more left than DB stock (" + dbStock + ")"); val = dbStock; }
                    addToReconCart(activeItem, val);
                }
                nextIdx = activeIndex + 1; // Prepare to auto jump to next item
            }
            closeQtyModal(nextIdx);
        }

        const qtyInputEl = document.getElementById('shared_qty_input');
        if(qtyInputEl) {
            qtyInputEl.addEventListener('keydown', function(e) { 
                if (e.key === 'Enter') { e.preventDefault(); confirmQtyModal(); } 
            });
        }

        function focusCard(index, prefix) {
            if (index >= 0 && index < filteredList.length) {
                const card = document.querySelector(`.${prefix}-card[data-index="${index}"]`);
                if (card) { card.focus(); card.scrollIntoView({ behavior: "smooth", block: "center" }); }
            }
        }

        // ==========================================
        // POS SALES LOGIC
        // ==========================================
        function renderPosGrid(list) {
            const grid = document.getElementById('posGrid');
            if(!grid) return; // Prevent JS error if tab is hidden
            
            filteredList = list;
            const noResults = document.getElementById('posNoResults');
            grid.innerHTML = '';
            
            if(!list || list.length === 0) { grid.classList.add('hidden'); noResults.classList.remove('hidden'); return; }
            grid.classList.remove('hidden'); noResults.classList.add('hidden');
            
            list.forEach((item, index) => {
                const inCart = posCart.find(i => i.pid === item.pid);
                const borderClass = inCart ? 'border-blue-400 bg-blue-50/50 ring-2 ring-blue-400/20' : 'border-slate-100 bg-white hover:border-slate-300';
                const imgPath = item.image && item.image.trim() !== '' ? `uploads/products/${item.image}` : `uploads/products/default.png`;
                
                const card = document.createElement('div');
                card.className = `pos-card border-2 rounded-2xl p-2 md:p-3 flex flex-col items-center text-center cursor-pointer active:scale-95 transition-all shadow-sm ${borderClass}`;
                card.setAttribute('tabindex', '0'); 
                card.dataset.index = index;
                
                card.onclick = () => openQtyModal(item, index, 'pos');
                card.addEventListener('keydown', function(e) { handleGridKeyboard(e, this, item, index, 'pos'); });
                
                card.innerHTML = `
                    ${inCart ? `<div class="absolute top-2 right-2 bg-blue-600 text-white rounded-full w-5 h-5 flex items-center justify-center text-[10px] font-black shadow-md border border-white z-10">${inCart.qty}</div>` : ''}
                    <div class="bg-white p-1 rounded-xl mb-2 w-14 h-14 md:w-16 md:h-16 shadow-sm border border-slate-100 flex items-center justify-center">
                        <img src="${imgPath}" onerror="this.src='https://via.placeholder.com/150?text=No+Image'" class="max-w-full max-h-full object-cover rounded-lg">
                    </div>
                    <h4 class="font-bold text-[10px] md:text-[11px] text-slate-800 leading-tight h-8 overflow-hidden">${item.name}</h4>
                    <div class="mt-auto bg-slate-50 text-slate-500 text-[9px] font-bold px-2 py-1 rounded-lg border border-slate-200 w-full flex justify-between items-center shadow-inner uppercase tracking-wider"><span>৳${item.sell_price}</span> <span class="text-blue-600 font-black text-[10px]">${item.quantity}</span></div>
                `;
                grid.appendChild(card);
            });
        }

        function filterPosGrid() {
            const query = document.getElementById('posSearch').value.toLowerCase();
            renderPosGrid(stockData.filter(item => item.name.toLowerCase().includes(query) || (item.item_no && item.item_no.toLowerCase().includes(query))));
        }
        
        let pSearch = document.getElementById('posSearch');
        if(pSearch) pSearch.addEventListener('keydown', function(e) { if (e.key === 'ArrowDown') { e.preventDefault(); focusCard(0, 'pos'); } });

        function addToPosCart(item, qty) {
            const existing = posCart.find(i => i.pid === item.pid);
            if (existing) existing.qty = qty; 
            else posCart.push({ pid: item.pid, name: item.name, price: parseFloat(item.sell_price), db: parseInt(item.quantity), qty: qty });
            renderPosGrid(filteredList);
            renderPosTable();
        }

        function remPos(pid){ posCart = posCart.filter(i => i.pid !== pid); renderPosGrid(filteredList); renderPosTable(); }
        function clearPosCart(){ if(confirm("Clear current POS cart?")){ posCart = []; renderPosGrid(filteredList); renderPosTable(); document.getElementById('retail_commission').value = 0; } }
        
        function updateDirectPosQty(pid, val){
            let qty = parseInt(val);
            if(isNaN(qty) || qty < 1) qty = 1;
            const item = posCart.find(i => i.pid === pid);
            if(item) {
                if(qty > item.db) { alert("Max shop stock is " + item.db); qty = item.db; }
                item.qty = qty;
                renderPosGrid(filteredList); 
                renderPosTable();
            }
        }

        function renderPosTable(){
            const b = document.getElementById('posBody'); 
            if(!b) return;
            b.innerHTML = '';
            let total = 0;

            if(posCart.length === 0) { b.innerHTML = "<tr><td colspan='4' class='text-center text-slate-400 py-10 text-[11px] italic font-medium'>Cart is empty. Add items from grid.</td></tr>"; } 
            else {
                posCart.forEach(c => { 
                    let sub = c.qty * c.price; total += sub;
                    b.innerHTML += `
                    <tr class="border-b border-slate-100 bg-white hover:bg-slate-50 transition-colors">
                        <td class="p-2 py-2.5">
                            <div class="font-bold text-slate-800 text-[11px] leading-tight truncate w-32 md:w-48">${c.name}</div>
                            <input type="hidden" name="p_id[]" value="${c.pid}"><input type="hidden" name="p_price[]" value="${c.price}">
                        </td>
                        <td class="p-2 text-center w-20">
                            <input type="number" inputmode="numeric" name="p_qty[]" value="${c.qty}" min="1" max="${c.db}" onchange="updateDirectPosQty(${c.pid}, this.value)" class="w-14 p-1.5 border border-blue-200 rounded-lg text-center font-black text-blue-600 bg-blue-50 text-[11px] focus:outline-none focus:ring-2 focus:ring-blue-500 shadow-inner transition-all">
                        </td>
                        <td class="p-2 text-right font-black text-slate-600 text-[11px]">৳${sub.toFixed(2)}</td>
                        <td class="p-2 text-center w-8">
                            <button type="button" onclick="remPos(${c.pid})" class="text-red-400 p-1.5 hover:bg-red-50 hover:text-red-600 rounded-lg active:scale-90 transition-all"><i class="fa-solid fa-xmark text-sm"></i></button>
                        </td>
                    </tr>`; 
                });
            }
            
            let commPctEl = document.getElementById('retail_commission');
            let commPct = commPctEl ? parseFloat(commPctEl.value) || 0 : 0;
            let commVal = (total * commPct) / 100;
            let net = total - commVal;
            
            if(document.getElementById('posCartCount')) document.getElementById('posCartCount').innerText = posCart.length; 
            if(document.getElementById('posTotalMrp')) document.getElementById('posTotalMrp').innerText = total.toFixed(2);
            if(document.getElementById('posCommissionVal')) document.getElementById('posCommissionVal').innerText = commVal.toFixed(2);
            if(document.getElementById('posTotalVal')) document.getElementById('posTotalVal').innerText = net.toFixed(2); 
        }

        function submitPosSale() { 
            if(posCart.length === 0) { alert("Cart is empty!"); return; } 
            if(!confirm("Process sale and print invoice?")) return; 
            document.getElementById('posForm').submit(); 
        }

        // ==========================================
        // RECONCILIATION LOGIC
        // ==========================================
        function renderReconGrid(list) {
            const grid = document.getElementById('reconGrid');
            if(!grid) return; 
            
            filteredList = list;
            const noResults = document.getElementById('reconNoResults');
            grid.innerHTML = '';
            
            if(!list || list.length === 0) { grid.classList.add('hidden'); noResults.classList.remove('hidden'); return; }
            grid.classList.remove('hidden'); noResults.classList.add('hidden');
            
            list.forEach((item, index) => {
                const inCart = reconCart.find(i => i.pid === item.pid);
                const borderClass = inCart ? 'border-orange-400 bg-orange-50/50 ring-2 ring-orange-400/20' : 'border-slate-100 bg-white hover:border-slate-300';
                const imgPath = item.image && item.image.trim() !== '' ? `uploads/products/${item.image}` : `uploads/products/default.png`;
                
                const card = document.createElement('div');
                card.className = `recon-card border-2 rounded-2xl p-2 md:p-3 flex flex-col items-center text-center cursor-pointer active:scale-95 transition-all shadow-sm ${borderClass}`;
                card.setAttribute('tabindex', '0'); 
                card.dataset.index = index;
                
                card.onclick = () => openQtyModal(item, index, 'recon');
                card.addEventListener('keydown', function(e) { handleGridKeyboard(e, this, item, index, 'recon'); });
                
                card.innerHTML = `
                    ${inCart ? '<div class="absolute top-2 right-2 bg-orange-500 text-white rounded-full w-5 h-5 flex items-center justify-center text-[10px] shadow-md border border-white z-10"><i class="fa-solid fa-check"></i></div>' : ''}
                    <div class="bg-white p-1 rounded-xl mb-2 w-14 h-14 md:w-16 md:h-16 shadow-sm border border-slate-100 flex items-center justify-center">
                        <img src="${imgPath}" onerror="this.src='https://via.placeholder.com/150?text=No+Image'" class="max-w-full max-h-full object-cover rounded-lg">
                    </div>
                    <h4 class="font-bold text-[10px] md:text-[11px] text-slate-800 leading-tight h-8 overflow-hidden">${item.name}</h4>
                    <div class="mt-auto bg-slate-50 text-slate-500 text-[9px] md:text-[10px] font-bold px-2 py-1 rounded-lg w-full flex justify-between uppercase tracking-wider border border-slate-200 shadow-inner"><span>DB:</span> <span class="text-blue-600 font-black">${item.quantity}</span></div>
                `;
                grid.appendChild(card);
            });
        }

        function filterReconGrid() {
            const query = document.getElementById('reconSearch').value.toLowerCase();
            renderReconGrid(stockData.filter(item => item.name.toLowerCase().includes(query) || (item.item_no && item.item_no.toLowerCase().includes(query))));
        }
        
        let rSearch = document.getElementById('reconSearch');
        if(rSearch) rSearch.addEventListener('keydown', function(e) { if (e.key === 'ArrowDown') { e.preventDefault(); focusCard(0, 'recon'); } });

        function addToReconCart(item, actualLeft) {
            const existing = reconCart.find(i => i.pid === item.pid);
            if (existing) existing.actual = actualLeft; 
            else reconCart.push({ pid: item.pid, name: item.name, db: parseInt(item.quantity), actual: actualLeft }); 
            renderReconGrid(filteredList);
            renderReconTable();
        }

        function remRecon(pid){ reconCart = reconCart.filter(i => i.pid !== pid); renderReconGrid(filteredList); renderReconTable(); }
        function clearReconCart(){ if(confirm("Clear settlement list?")){ reconCart = []; renderReconGrid(filteredList); renderReconTable(); } }
        
        function updateDirectReconQty(pid, val){
            let actualLeft = parseInt(val);
            if(isNaN(actualLeft) || actualLeft < 0) actualLeft = 0;
            const item = reconCart.find(i => i.pid === pid);
            if(item) {
                if(actualLeft > item.db) { alert("Cannot exceed DB stock (" + item.db + ")"); actualLeft = item.db; }
                item.actual = actualLeft;
                renderReconGrid(filteredList); 
                renderReconTable();
            }
        }

        function renderReconTable(){
            const b = document.getElementById('reconBody'); 
            if(!b) return;
            b.innerHTML = '';
            let totalSold = 0;

            if(reconCart.length === 0) { b.innerHTML = "<tr><td colspan='5' class='text-center text-slate-400 py-10 text-[11px] italic font-medium'>List is empty. Select from grid.</td></tr>"; } 
            else {
                reconCart.forEach(c => { 
                    let sold = c.db - c.actual; totalSold += sold;
                    let soldClass = sold > 0 ? 'text-green-500 font-black' : 'text-slate-300 font-medium';
                    b.innerHTML += `
                    <tr class="border-b border-slate-100 bg-white hover:bg-slate-50 transition-colors">
                        <td class="p-2 py-3">
                            <div class="font-bold text-slate-800 text-[11px] whitespace-normal leading-tight md:text-xs">${c.name}</div>
                            <input type="hidden" name="p_id[]" value="${c.pid}"><input type="hidden" name="db_qty[]" value="${c.db}"><input type="hidden" name="actual_qty[]" value="${c.actual}">
                        </td>
                        <td class="p-2 text-center font-mono text-[11px] md:text-xs text-slate-400 font-black bg-slate-50 border-x border-slate-100">${c.db}</td>
                        <td class="p-2 text-center w-20">
                            <input type="number" inputmode="numeric" name="actual_qty[]" value="${c.actual}" min="0" max="${c.db}" onchange="updateDirectReconQty(${c.pid}, this.value)" class="w-14 p-1.5 border border-blue-200 rounded-lg text-center font-black text-blue-600 bg-blue-50 focus:outline-none focus:ring-2 focus:ring-blue-500 shadow-inner text-xs md:text-sm transition-all">
                        </td>
                        <td class="p-2 text-center ${soldClass} text-sm bg-slate-50 border-l border-slate-100">${sold}</td>
                        <td class="p-2 text-center w-8">
                            <button type="button" onclick="remRecon(${c.pid})" class="text-red-400 p-1.5 hover:bg-red-50 hover:text-red-600 rounded-lg active:scale-90 transition-all"><i class="fa-solid fa-trash text-[10px]"></i></button>
                        </td>
                    </tr>`; 
                });
            }
            if(document.getElementById('reconCount')) document.getElementById('reconCount').innerText = reconCart.length; 
            if(document.getElementById('totalSoldCalc')) document.getElementById('totalSoldCalc').innerText = totalSold + " Items Sold"; 
        }

        function submitRecon() { 
            if(reconCart.length === 0) { alert("Please add products!"); return; } 
            let totalSold = 0; reconCart.forEach(c => { totalSold += (c.db - c.actual); });
            let msg = totalSold > 0 ? "Process " + totalSold + " sold items. This generates invoice. Confirm?" : "No sales calculated. Verify stock. Confirm?";
            if(!confirm(msg)) return; 
            document.getElementById('reconForm').submit(); 
        }

        // ==========================================
        // GLOBAL GRID KEYBOARD HANDLER
        // ==========================================
        function handleGridKeyboard(e, el, item, index, prefix) {
            let cols = window.innerWidth >= 1024 ? 4 : (window.innerWidth >= 640 ? 3 : 2);
            if (e.key === 'ArrowRight') { e.preventDefault(); focusCard(index + 1, prefix); } 
            else if (e.key === 'ArrowLeft') { e.preventDefault(); focusCard(index - 1, prefix); } 
            else if (e.key === 'ArrowDown') { e.preventDefault(); focusCard(index + cols, prefix); } 
            else if (e.key === 'ArrowUp') { 
                e.preventDefault(); 
                if (index - cols >= 0) focusCard(index - cols, prefix); 
                else {
                    let searchBox = document.getElementById(prefix + 'Search');
                    if(searchBox) searchBox.focus();
                }
            }
            else if (e.key === 'Enter') { e.preventDefault(); openQtyModal(item, index, prefix); }
        }
    </script>
</body>
</html>