<?php
session_start();
include 'db.php';

// 🔥 STRICT PERMISSION CHECK 🔥
$active_perms = $_SESSION['perms'] ?? [];
if (!isset($_SESSION['user_id']) || empty($active_perms['menu_perf'])) {
    header("Location: login.php");
    exit();
}

$message = "";

// 🔥 NEW: Dynamic Month Filter Logic 🔥
$current_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$month_name = date('F Y', strtotime($current_month . '-01'));

// =================================================================
// 🛠️ AUTO-HEAL: Ensure 'monthly_target' column exists
// =================================================================
$check_target = $conn->query("SHOW COLUMNS FROM users LIKE 'monthly_target'");
if ($check_target && $check_target->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD COLUMN monthly_target DECIMAL(10,2) DEFAULT 0.00");
}

// =================================================================
// 🚀 REAL MONTHLY SETTLEMENT INVOICE GENERATOR (MS-SS PREFIX)
// =================================================================
function runMonthlySettlement($conn, &$message, $target_month) {
    $display_month_name = date('F Y', strtotime($target_month . '-01'));
    
    $shops = $conn->query("SELECT id, shop_name FROM users WHERE role='shop'");
    $count = 0;
    
    // Sequential Invoice Number Generator (Outside the loop)
    $prefix = "MS-SS120326-";
    $seq_q = $conn->query("SELECT invoice_no FROM invoices WHERE invoice_no LIKE '$prefix%' ORDER BY id DESC LIMIT 1");
    if ($seq_q && $seq_q->num_rows > 0) {
        $last_inv = $seq_q->fetch_assoc()['invoice_no'];
        $parts = explode('-', $last_inv);
        $last_seq = intval(end($parts));
        $next_seq = $last_seq + 1;
    } else {
        $next_seq = 1; // Starts from 001
    }
    
    while($shop = $shops->fetch_assoc()) {
        $sid = $shop['id'];
        $inv_date = date('Y-m-t', strtotime($target_month . '-01')); // Last day of target month
        
        // Check if MS-SS invoice already exists for this shop & month date
        $check_inv = $conn->query("SELECT id FROM invoices WHERE shop_id = $sid AND invoice_date = '$inv_date' AND invoice_no LIKE '$prefix%'");
        if($check_inv->num_rows == 0) {
            
            // Get grouped actual sales for this month for this shop
            $sales_q = $conn->query("
                SELECT s.product_id, p.sell_price as unit_mrp, SUM(s.quantity) as total_qty, SUM(s.total_amount) as subtotal 
                FROM shop_sales s 
                JOIN products p ON s.product_id = p.id 
                WHERE s.shop_id = $sid AND DATE_FORMAT(s.sale_date, '%Y-%m') = '$target_month' 
                GROUP BY s.product_id, p.sell_price
            ");
            
            if($sales_q && $sales_q->num_rows > 0) {
                // Format: MS-SS120326-001
                $inv_no = $prefix . str_pad($next_seq, 3, "0", STR_PAD_LEFT);
                
                $total_sales = 0;
                $items_to_insert = [];
                
                while($item = $sales_q->fetch_assoc()) {
                    $total_sales += $item['subtotal'];
                    $items_to_insert[] = $item;
                }
                
                if($total_sales > 0) {
                    // 1. Insert Header
                    $stmt = $conn->prepare("INSERT INTO invoices (shop_id, invoice_no, invoice_date, total_mrp, discount_amount, final_amount) VALUES (?, ?, ?, ?, 0, ?)");
                    $stmt->bind_param("issdd", $sid, $inv_no, $inv_date, $total_sales, $total_sales);
                    $stmt->execute();
                    $new_inv_id = $conn->insert_id;
                    
                    // 2. Insert Actual Products Sold
                    $stmt_item = $conn->prepare("INSERT INTO invoice_items (invoice_id, product_id, quantity, unit_mrp, subtotal) VALUES (?, ?, ?, ?, ?)");
                    foreach($items_to_insert as $it) {
                        $stmt_item->bind_param("iiidd", $new_inv_id, $it['product_id'], $it['total_qty'], $it['unit_mrp'], $it['subtotal']);
                        $stmt_item->execute();
                    }
                    
                    $next_seq++; // Increment for the next shop
                    $count++;
                }
            }
        }
    }
    
    if($count > 0) {
        $message = "<div class='bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded-xl shadow-sm animate-fade-in-up'><i class='fa-solid fa-check-circle mr-2'></i> Successfully Generated <b>$count</b> Settlement Invoices for <b>$display_month_name</b>. Serial started correctly!</div>";
    } else {
        $message = "<div class='bg-blue-100 border-l-4 border-blue-500 text-blue-700 p-4 mb-6 rounded-xl shadow-sm animate-fade-in-up'><i class='fa-solid fa-info-circle mr-2'></i> Settlement check complete for <b>$display_month_name</b>. No new invoices generated (either already exists or 0 sales).</div>";
    }
}

// Manual Button Trigger
if (isset($_POST['run_settlement'])) {
    $target_month = $_POST['target_month'];
    runMonthlySettlement($conn, $message, $target_month);
} else {
    // AUTO TRIGGER: Last day of the month AND time is past 11 PM
    if (date('Y-m-d') == date('Y-m-t') && (int)date('H') >= 23) {
        runMonthlySettlement($conn, $message, date('Y-m'));
    }
}

// =================================================================
// 📊 FETCH PERFORMANCE DATA (Dynamic to $current_month)
// =================================================================

// 1. Shop Performance (Target vs Achieved)
$shop_perf_q = $conn->query("
    SELECT u.id, u.shop_name, u.full_name as bp_name, 
           COALESCE(u.monthly_target, 0) as target,
           COALESCE(SUM(s.total_amount), 0) as achieved
    FROM users u
    LEFT JOIN shop_sales s ON u.id = s.shop_id AND DATE_FORMAT(s.sale_date, '%Y-%m') = '$current_month'
    WHERE u.role = 'shop'
    GROUP BY u.id
    ORDER BY achieved DESC
");

$shop_perf = [];
$top_shop = null;
$total_monthly_sales = 0;

while($r = $shop_perf_q->fetch_assoc()) {
    $percent = ($r['target'] > 0) ? round(($r['achieved'] / $r['target']) * 100, 1) : 0;
    if($percent > 100) $percent = 100;
    $r['percent'] = $percent;
    $shop_perf[] = $r;
    $total_monthly_sales += $r['achieved'];
    
    if (!$top_shop) $top_shop = $r; // Since ordered by achieved DESC, first is top
}

// 2. Top ASM Performance
$asm_perf_q = $conn->query("
    SELECT a.id, a.full_name, COUNT(DISTINCT u.id) as total_shops, COALESCE(SUM(s.total_amount), 0) as total_sales
    FROM users a
    LEFT JOIN users u ON u.parent_id = a.id AND u.role = 'shop'
    LEFT JOIN shop_sales s ON s.shop_id = u.id AND DATE_FORMAT(s.sale_date, '%Y-%m') = '$current_month'
    WHERE a.role = 'asm'
    GROUP BY a.id
    ORDER BY total_sales DESC
");

$asm_perf = [];
$top_asm = null;

while($r = $asm_perf_q->fetch_assoc()) {
    $asm_perf[] = $r;
    if(!$top_asm) $top_asm = $r;
}

// 3. Withdrawal History (Filtered by Month)
$withdrawals_q = $conn->query("
    SELECT st.*, u.shop_name, u.full_name as bp_name
    FROM shop_transactions st
    JOIN users u ON st.shop_id = u.id
    WHERE st.type = 'withdraw' AND DATE_FORMAT(st.transaction_date, '%Y-%m') = '$current_month'
    ORDER BY st.transaction_date DESC
    LIMIT 10
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Performance & Settlement</title>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <style>
        .progress-bar-fill { transition: width 1.5s cubic-bezier(0.4, 0, 0.2, 1); }
        .animate-fade-in-up { animation: fadeInUp 0.6s ease-out forwards; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-6 pt-24 md:pt-6 min-h-screen">
        
        <!-- Header & Settlement Trigger -->
        <div class="flex flex-col xl:flex-row justify-between items-start xl:items-center mb-8 gap-4 animate-fade-in-up">
            <div>
                <h1 class="text-3xl font-bold text-slate-800"><i class="fa-solid fa-ranking-star text-yellow-500 mr-2"></i> Performance Board</h1>
                <p class="text-slate-500 mt-1">Shop Targets, Top ASMs, Withdrawals & Settlements (<?php echo $month_name; ?>)</p>
            </div>
            
            <div class="flex flex-wrap gap-3 items-center w-full xl:w-auto">
                <!-- 1. MONTH FILTER -->
                <form method="get" class="bg-white p-2 rounded-xl shadow-sm border border-slate-200 flex items-center gap-2">
                    <span class="text-[10px] font-bold text-slate-400 uppercase ml-2 hidden sm:block">Report Month:</span>
                    <input type="month" name="month" value="<?php echo $current_month; ?>" class="p-2 bg-slate-50 border border-slate-200 rounded-lg focus:border-blue-500 outline-none font-bold text-slate-700 cursor-pointer text-sm" onchange="this.form.submit()">
                </form>

                <!-- 2. GENERATE SETTLEMENT BUTTON -->
                <?php if(!empty($active_perms['act_perf_gen_inv'])): ?>
                <form method="post" class="w-full sm:w-auto">
                    <input type="hidden" name="target_month" value="<?php echo $current_month; ?>">
                    <button type="submit" name="run_settlement" onclick="return confirm('Generate Monthly Invoices for <?php echo $month_name; ?>?')" class="w-full bg-gradient-to-r from-slate-800 to-slate-900 hover:from-slate-700 hover:to-slate-800 text-white px-5 py-3 rounded-xl font-bold shadow-lg shadow-slate-500/30 transition-all transform hover:-translate-y-0.5 flex items-center justify-center gap-2 text-sm whitespace-nowrap">
                        <i class="fa-solid fa-file-invoice-dollar text-green-400"></i> Generate Invoices
                    </button>
                </form>
                <?php endif; ?>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- === TOP HIGHLIGHT CARDS === -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            
            <!-- Top Shop Card -->
            <div class="bg-gradient-to-br from-yellow-400 to-yellow-600 p-6 rounded-2xl shadow-lg shadow-yellow-500/30 text-white relative overflow-hidden animate-fade-in-up" style="animation-delay: 0.1s;">
                <div class="absolute -right-4 -bottom-4 opacity-20 text-9xl"><i class="fa-solid fa-trophy"></i></div>
                <p class="text-yellow-100 font-bold uppercase tracking-wider text-xs mb-2">#1 Top Selling Shop</p>
                <h3 class="text-2xl font-black mb-1"><?php echo $top_shop && $top_shop['achieved'] > 0 ? $top_shop['shop_name'] : 'N/A'; ?></h3>
                <p class="text-sm font-medium mb-4"><i class="fa-solid fa-user mr-1"></i> <?php echo $top_shop && $top_shop['achieved'] > 0 ? $top_shop['bp_name'] : '-'; ?></p>
                <div class="bg-black/20 inline-block px-4 py-2 rounded-xl backdrop-blur-sm border border-white/20">
                    <span class="text-xs uppercase mr-2">Achieved:</span> 
                    <span class="text-xl font-bold">৳<?php echo number_format($top_shop ? $top_shop['achieved'] : 0); ?></span>
                </div>
            </div>

            <!-- Top ASM Card -->
            <div class="bg-gradient-to-br from-indigo-500 to-purple-600 p-6 rounded-2xl shadow-lg shadow-purple-500/30 text-white relative overflow-hidden animate-fade-in-up" style="animation-delay: 0.2s;">
                <div class="absolute -right-4 -bottom-4 opacity-20 text-9xl"><i class="fa-solid fa-medal"></i></div>
                <p class="text-indigo-100 font-bold uppercase tracking-wider text-xs mb-2">#1 Area Manager</p>
                <h3 class="text-2xl font-black mb-1"><?php echo $top_asm && $top_asm['total_sales'] > 0 ? $top_asm['full_name'] : 'N/A'; ?></h3>
                <p class="text-sm font-medium mb-4"><i class="fa-solid fa-store mr-1"></i> Managing <?php echo $top_asm ? $top_asm['total_shops'] : 0; ?> Shops</p>
                <div class="bg-black/20 inline-block px-4 py-2 rounded-xl backdrop-blur-sm border border-white/20">
                    <span class="text-xs uppercase mr-2">Total Sales:</span> 
                    <span class="text-xl font-bold">৳<?php echo number_format($top_asm ? $top_asm['total_sales'] : 0); ?></span>
                </div>
            </div>

            <!-- Total Sales Card -->
            <div class="bg-white p-6 rounded-2xl shadow-sm border border-slate-200 relative overflow-hidden animate-fade-in-up" style="animation-delay: 0.3s;">
                <div class="absolute -right-4 -bottom-4 opacity-10 text-9xl text-green-500"><i class="fa-solid fa-chart-line"></i></div>
                <p class="text-slate-400 font-bold uppercase tracking-wider text-xs mb-2">Total Platform Sales (<?php echo date('M', strtotime($current_month . '-01')); ?>)</p>
                <h3 class="text-4xl font-black text-slate-800 mt-4 mb-2">৳ <?php echo number_format($total_monthly_sales); ?></h3>
                <p class="text-xs text-green-600 font-bold bg-green-50 inline-block px-2 py-1 rounded">Based on <?php echo $month_name; ?></p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 animate-fade-in-up" style="animation-delay: 0.4s;">
            
            <!-- === SHOP WISE TARGET VS ACHIEVED (PROGRESS BARS) === -->
            <div class="lg:col-span-2 bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
                <h3 class="font-bold text-lg text-slate-800 mb-6 flex items-center gap-2">
                    <i class="fa-solid fa-bullseye text-red-500"></i> Shop Target Completion (100%)
                </h3>
                
                <div class="space-y-6">
                    <?php if(empty($shop_perf)): ?>
                        <p class="text-center text-slate-400 italic py-8">No shops found.</p>
                    <?php else: foreach($shop_perf as $index => $sp): 
                        // Determine Color based on completion
                        $pct = $sp['percent'];
                        if($pct >= 100) { $colorClass = "bg-green-500 shadow-[0_0_10px_rgba(34,197,94,0.5)]"; $textClass = "text-green-600"; }
                        elseif($pct >= 70) { $colorClass = "bg-blue-500"; $textClass = "text-blue-600"; }
                        elseif($pct >= 40) { $colorClass = "bg-yellow-500"; $textClass = "text-yellow-600"; }
                        else { $colorClass = "bg-red-500"; $textClass = "text-red-600"; }
                    ?>
                    <div class="group">
                        <div class="flex justify-between items-end mb-1">
                            <div>
                                <span class="font-bold text-slate-700 text-sm"><?php echo $index + 1; ?>. <?php echo $sp['shop_name']; ?></span>
                                <span class="text-xs text-slate-400 ml-2">(BP: <?php echo $sp['bp_name']; ?>)</span>
                            </div>
                            <div class="text-right">
                                <span class="text-xs font-bold text-slate-500">Target: ৳<?php echo number_format($sp['target']); ?></span>
                                <span class="ml-2 font-black <?php echo $textClass; ?>"><?php echo $pct; ?>%</span>
                            </div>
                        </div>
                        
                        <div class="w-full bg-slate-100 rounded-full h-3 border border-slate-200 overflow-hidden relative">
                            <div class="h-full rounded-full progress-bar-fill <?php echo $colorClass; ?> relative" style="width: 0%;" data-width="<?php echo $pct; ?>%">
                                <?php if($pct >= 100): ?>
                                    <!-- Sparkle effect for 100% -->
                                    <div class="absolute top-0 right-0 bottom-0 left-0 bg-white/20 animate-pulse"></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="text-xs font-bold text-slate-500 mt-1">Achieved: ৳<?php echo number_format($sp['achieved']); ?></div>
                    </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>

            <div class="space-y-6">
                <!-- === ASM LEADERBOARD === -->
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
                    <h3 class="font-bold text-lg text-slate-800 mb-4 flex items-center gap-2">
                        <i class="fa-solid fa-users text-purple-500"></i> Top ASMs
                    </h3>
                    <div class="space-y-3">
                        <?php if(empty($asm_perf)): ?>
                            <p class="text-center text-slate-400 italic">No ASMs found.</p>
                        <?php else: foreach($asm_perf as $index => $asm): ?>
                            <div class="flex items-center gap-3 p-3 rounded-xl border border-slate-100 bg-slate-50 hover:bg-white hover:shadow-md transition-all">
                                <div class="w-8 h-8 rounded-full bg-purple-100 text-purple-600 flex items-center justify-center font-bold text-xs shrink-0">
                                    #<?php echo $index + 1; ?>
                                </div>
                                <div class="flex-1">
                                    <h4 class="font-bold text-slate-700 text-sm"><?php echo $asm['full_name']; ?></h4>
                                    <p class="text-[10px] text-slate-400 uppercase font-bold mt-0.5"><?php echo $asm['total_shops']; ?> Shops</p>
                                </div>
                                <div class="text-right">
                                    <div class="font-black text-blue-600">৳<?php echo number_format($asm['total_sales']); ?></div>
                                </div>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>

                <!-- === WITHDRAWAL HISTORY === -->
                <?php if(!empty($active_perms['view_perf_withdraw'])): ?>
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
                    <h3 class="font-bold text-lg text-slate-800 mb-4 flex items-center gap-2">
                        <i class="fa-solid fa-money-bill-transfer text-green-500"></i> Withdrawals
                    </h3>
                    <div class="space-y-3 overflow-y-auto max-h-80 pr-2">
                        <?php if($withdrawals_q && $withdrawals_q->num_rows > 0): while($w = $withdrawals_q->fetch_assoc()): ?>
                            <div class="border-b border-slate-100 pb-3 last:border-0 last:pb-0">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <h4 class="font-bold text-slate-700 text-sm"><?php echo $w['shop_name']; ?></h4>
                                        <p class="text-xs text-slate-400 mt-0.5"><?php echo date('d M, h:i A', strtotime($w['transaction_date'])); ?></p>
                                    </div>
                                    <div class="font-bold text-red-500 bg-red-50 px-2 py-1 rounded text-sm">- ৳<?php echo number_format($w['amount']); ?></div>
                                </div>
                                <?php if(!empty($w['note'])): ?>
                                    <p class="text-[10px] text-slate-400 mt-1 font-mono bg-slate-50 p-1 rounded inline-block"><?php echo $w['note']; ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endwhile; else: ?>
                            <p class="text-center text-slate-400 italic">No withdrawals in <?php echo $month_name; ?>.</p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

        </div>
    </main>

    <script>
        document.addEventListener("DOMContentLoaded", function() {
            setTimeout(() => {
                const bars = document.querySelectorAll('.progress-bar-fill');
                bars.forEach(bar => {
                    const width = bar.getAttribute('data-width');
                    bar.style.width = width;
                });
            }, 300); 
        });
    </script>
</body>
</html>