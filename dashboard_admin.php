<?php
session_start();
include 'db.php';

// Prevent strict errors if any column is missing
mysqli_report(MYSQLI_REPORT_OFF);

// Access Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: login.php");
    exit();
}

// === 1. FETCH TOTAL SALES (Today & Monthly) ===
$today = date('Y-m-d');
$month_start = date('Y-m-01');
$month_end = date('Y-m-t');

// Today's Sale
$today_sale_q = $conn->query("SELECT SUM(total_amount) as total FROM shop_sales WHERE DATE(sale_date) = '$today'");
$today_sale = $today_sale_q ? ($today_sale_q->fetch_assoc()['total'] ?? 0) : 0;

// Monthly Sale
$month_sale_q = $conn->query("SELECT SUM(total_amount) as total FROM shop_sales WHERE DATE(sale_date) BETWEEN '$month_start' AND '$month_end'");
$month_sale = $month_sale_q ? ($month_sale_q->fetch_assoc()['total'] ?? 0) : 0;

// === 2. FETCH WAREHOUSE STOCK VALUE ===
$wh_q = $conn->query("SELECT SUM(stock_quantity) as w_qty, SUM(stock_quantity * buy_price) as w_tp, SUM(stock_quantity * sell_price) as w_mrp FROM products");
$wh_data = $wh_q ? $wh_q->fetch_assoc() : [];
$w_qty = $wh_data['w_qty'] ?? 0;
$w_tp = $wh_data['w_tp'] ?? 0;
$w_mrp = $wh_data['w_mrp'] ?? 0;

// === 3. FETCH SHOP STOCK VALUE ===
$sh_q = $conn->query("SELECT SUM(ss.quantity) as s_qty, SUM(ss.quantity * p.buy_price) as s_tp, SUM(ss.quantity * p.sell_price) as s_mrp FROM shop_stocks ss JOIN products p ON ss.product_id = p.id");
$sh_data = $sh_q ? $sh_q->fetch_assoc() : [];
$s_qty = $sh_data['s_qty'] ?? 0;
$s_tp = $sh_data['s_tp'] ?? 0;
$s_mrp = $sh_data['s_mrp'] ?? 0;

// === 4. FETCH RECENT ACTIVITIES (For Dashboard Cards) ===
// Recent Shop Sales
$rec_sales = $conn->query("SELECT s.sale_date, u.shop_name, p.name as product_name, s.quantity, s.total_amount 
                           FROM shop_sales s 
                           JOIN users u ON s.shop_id = u.id 
                           JOIN products p ON s.product_id = p.id 
                           ORDER BY s.id DESC LIMIT 5");

// Recent Products
$rec_prod = $conn->query("SELECT name, created_at FROM products ORDER BY id DESC LIMIT 5");
// Recent Invoices
$rec_inv = $conn->query("SELECT invoice_no, final_amount, created_at FROM invoices ORDER BY id DESC LIMIT 5");
// Recent Shops
$rec_shop = $conn->query("SELECT shop_name, full_name, created_at FROM users WHERE role='shop' OR role='retail' ORDER BY id DESC LIMIT 5");
// Recent ASM/BP
$rec_user = $conn->query("SELECT full_name, role, created_at FROM users ORDER BY id DESC LIMIT 5");

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Admin Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { -webkit-tap-highlight-color: transparent; }
        .animate-fade-in-up { animation: fadeInUp 0.4s ease-out forwards; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px;}
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased" x-data="{ showHistoryModal: false, historyType: '' }">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-3 md:p-6 pt-24 md:pt-6 min-h-screen">
        
        <!-- Header -->
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-5 md:mb-6 animate-fade-in-up gap-3">
            <div>
                <h1 class="text-2xl md:text-3xl font-black text-slate-800 tracking-tight">Dashboard</h1>
                <p class="text-slate-500 mt-1 font-medium text-xs md:text-sm">Overview of Sales, Stock & Activities.</p>
            </div>
            <div class="flex items-center gap-2 bg-white px-3 md:px-4 py-2 md:py-2.5 rounded-xl shadow-sm border border-slate-100">
                <div class="w-2 h-2 md:w-2.5 md:h-2.5 rounded-full bg-green-500 animate-pulse shadow-sm shadow-green-500"></div>
                <span class="text-[10px] md:text-xs font-bold text-slate-600 uppercase tracking-widest">System Live</span>
            </div>
        </div>

        <!-- ========================================================= -->
        <!-- ROW 1: WAREHOUSE & SHOP STOCK GRID (Matching the image) -->
        <!-- ========================================================= -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 md:gap-5 mb-5 md:mb-6 animate-fade-in-up" style="animation-delay: 0.05s;">
            
            <!-- Warehouse Summary -->
            <div class="bg-white p-4 md:p-6 rounded-2xl md:rounded-3xl shadow-sm border border-slate-200 relative overflow-hidden">
                <div class="absolute -right-6 -top-6 text-blue-50 opacity-40 text-[120px] pointer-events-none"><i class="fa-solid fa-warehouse"></i></div>
                <h3 class="text-sm md:text-base font-bold text-blue-700 mb-4 flex items-center gap-2 relative z-10"><i class="fa-solid fa-warehouse text-blue-500"></i> Warehouse Stock</h3>
                
                <div class="grid grid-cols-3 gap-2 md:gap-4 relative z-10">
                    <div>
                        <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest mb-0.5 md:mb-1">Quantity</p>
                        <h4 class="text-base md:text-xl font-black text-slate-800 tracking-tight"><?php echo number_format($w_qty); ?></h4>
                    </div>
                    <div>
                        <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest mb-0.5 md:mb-1">Total TP</p>
                        <h4 class="text-xs md:text-base font-bold text-blue-600 truncate">৳ <?php echo number_format($w_tp, 2); ?></h4>
                    </div>
                    <div>
                        <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest mb-0.5 md:mb-1">Total MRP</p>
                        <h4 class="text-xs md:text-base font-bold text-green-600 truncate">৳ <?php echo number_format($w_mrp, 2); ?></h4>
                    </div>
                </div>
            </div>

            <!-- Shops Summary -->
            <div class="bg-white p-4 md:p-6 rounded-2xl md:rounded-3xl shadow-sm border border-slate-200 relative overflow-hidden">
                <div class="absolute -right-6 -top-6 text-purple-50 opacity-40 text-[120px] pointer-events-none"><i class="fa-solid fa-store"></i></div>
                <h3 class="text-sm md:text-base font-bold text-purple-700 mb-4 flex items-center gap-2 relative z-10"><i class="fa-solid fa-store text-purple-500"></i> All Shops Stock</h3>
                
                <div class="grid grid-cols-3 gap-2 md:gap-4 relative z-10">
                    <div>
                        <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest mb-0.5 md:mb-1">Quantity</p>
                        <h4 class="text-base md:text-xl font-black text-slate-800 tracking-tight"><?php echo number_format($s_qty); ?></h4>
                    </div>
                    <div>
                        <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest mb-0.5 md:mb-1">Total TP</p>
                        <h4 class="text-xs md:text-base font-bold text-purple-600 truncate">৳ <?php echo number_format($s_tp, 2); ?></h4>
                    </div>
                    <div>
                        <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest mb-0.5 md:mb-1">Total MRP</p>
                        <h4 class="text-xs md:text-base font-bold text-orange-500 truncate">৳ <?php echo number_format($s_mrp, 2); ?></h4>
                    </div>
                </div>
            </div>

        </div>

        <!-- ========================================================= -->
        <!-- ROW 2: SALES STATS GRID (Today & Monthly) -->
        <!-- ========================================================= -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:gap-5 mb-5 md:mb-6 animate-fade-in-up" style="animation-delay: 0.1s;">
            <!-- Today Sale -->
            <div class="bg-blue-600 p-5 md:p-6 rounded-2xl md:rounded-3xl shadow-md text-white relative overflow-hidden flex flex-col justify-center">
                <div class="absolute top-0 right-0 w-24 h-24 bg-white/10 rounded-full -mr-8 -mt-8 blur-xl pointer-events-none"></div>
                <p class="text-blue-200 text-[9px] md:text-[10px] font-bold uppercase tracking-widest mb-1 md:mb-1.5 opacity-90">Today's Sale</p>
                <h3 class="text-3xl md:text-4xl font-black tracking-tight mb-2 md:mb-3">৳ <?php echo number_format($today_sale); ?></h3>
                <div class="text-[8px] md:text-[9px] font-bold uppercase tracking-widest bg-white/20 inline-block px-3 py-1 md:py-1.5 rounded-lg w-fit">All Shops Combined</div>
            </div>

            <!-- Monthly Sale -->
            <div class="bg-white p-5 md:p-6 rounded-2xl md:rounded-3xl shadow-sm border border-slate-200 flex justify-between items-center">
                <div>
                    <p class="text-[9px] md:text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1 md:mb-1.5">Monthly Sale</p>
                    <h3 class="text-2xl md:text-3xl font-black text-slate-800 tracking-tight">৳ <?php echo number_format($month_sale); ?></h3>
                </div>
                <div class="w-10 h-10 md:w-12 md:h-12 bg-purple-50 text-purple-500 rounded-xl flex items-center justify-center text-lg md:text-xl shadow-inner border border-purple-100">
                    <i class="fa-solid fa-calendar-check"></i>
                </div>
            </div>
        </div>

        <!-- ========================================================= -->
        <!-- ROW 3: 🔥 LIVE FIELD UPDATES (BP & ASM ATTENDANCE) 🔥 -->
        <!-- ========================================================= -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 md:gap-5 mb-5 md:mb-6 animate-fade-in-up" style="animation-delay: 0.15s;">
            
            <!-- Live BP Attendance -->
            <div class="bg-white rounded-2xl md:rounded-3xl shadow-sm border border-slate-200 overflow-hidden flex flex-col h-[350px] md:h-[400px]">
                <div class="p-3 md:p-4 border-b border-slate-100 flex justify-between items-center bg-slate-50 shrink-0">
                    <h3 class="font-bold text-slate-700 flex items-center gap-1.5 md:gap-2 text-xs md:text-sm"><i class="fa-solid fa-user-clock text-blue-500"></i> Live BP Attendance</h3>
                    <div class="flex items-center gap-2">
                        <span class="flex items-center gap-1 md:gap-1.5 text-[8px] md:text-[9px] font-black uppercase tracking-widest text-green-600 bg-green-50 px-2 md:px-2.5 py-1 rounded border border-green-100 shadow-sm"><span class="w-1.5 h-1.5 rounded-full bg-green-500 animate-pulse"></span> Live</span>
                        <!-- 🔥 VIEW ALL BUTTON ADDED HERE 🔥 -->
                        <button onclick="openFullAttModal()" class="text-[9px] md:text-[10px] font-bold text-blue-600 hover:text-white hover:bg-blue-600 bg-white px-2 md:px-3 py-1 md:py-1 rounded-full shadow-sm border border-slate-200 transition-colors cursor-pointer"><i class="fa-solid fa-expand"></i> View All</button>
                    </div>
                </div>
                <div id="live_bp_box" class="flex-1 overflow-y-auto custom-scrollbar p-0 bg-slate-50/50">
                    <!-- Data loads here via AJAX -->
                    <div class="p-10 flex justify-center items-center h-full"><i class="fa-solid fa-circle-notch fa-spin text-blue-500 text-2xl md:text-3xl opacity-50"></i></div>
                </div>
            </div>

            <!-- Live ASM Visits -->
            <div class="bg-white rounded-2xl md:rounded-3xl shadow-sm border border-slate-200 overflow-hidden flex flex-col h-[350px] md:h-[400px]">
                <div class="p-3 md:p-4 border-b border-slate-100 flex justify-between items-center bg-slate-50 shrink-0">
                    <h3 class="font-bold text-slate-700 flex items-center gap-1.5 md:gap-2 text-xs md:text-sm"><i class="fa-solid fa-route text-indigo-500"></i> Live Area Visits</h3>
                    <span class="flex items-center gap-1 md:gap-1.5 text-[8px] md:text-[9px] font-black uppercase tracking-widest text-green-600 bg-green-50 px-2 md:px-2.5 py-1 rounded border border-green-100 shadow-sm"><span class="w-1.5 h-1.5 rounded-full bg-green-500 animate-pulse"></span> Live</span>
                </div>
                <div id="live_asm_box" class="flex-1 overflow-y-auto custom-scrollbar p-0">
                    <!-- Data loads here via AJAX -->
                    <div class="p-10 flex justify-center items-center h-full"><i class="fa-solid fa-circle-notch fa-spin text-indigo-500 text-2xl md:text-3xl opacity-50"></i></div>
                </div>
            </div>

        </div>

        <!-- ========================================================= -->
        <!-- ROW 4: RECENT ACTIVITIES SECTION -->
        <!-- ========================================================= -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 md:gap-5 animate-fade-in-up" style="animation-delay: 0.2s;">
            
            <!-- RECENT SHOP SALES (Full Width on Desktop) -->
            <div class="bg-white rounded-2xl md:rounded-3xl shadow-sm border border-slate-200 overflow-hidden lg:col-span-2">
                <div class="p-3 md:p-4 border-b border-slate-100 flex justify-between items-center bg-green-50/50">
                    <h3 class="font-bold text-slate-700 flex items-center gap-1.5 md:gap-2 text-xs md:text-sm">
                        <i class="fa-solid fa-cash-register text-green-500"></i> Recent Shop Sales
                    </h3>
                    <button onclick="openHistory('sales')" class="text-[9px] md:text-[10px] font-bold text-blue-600 hover:text-white hover:bg-blue-600 bg-white px-2.5 md:px-3 py-1 md:py-1.5 rounded-full shadow-sm border border-slate-200 transition-colors">Show All</button>
                </div>
                <div class="overflow-x-auto custom-scrollbar p-0.5 md:p-1">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-50 text-[9px] md:text-[10px] uppercase text-slate-400 font-bold tracking-wider">
                            <tr>
                                <th class="p-3 md:p-4 rounded-tl-lg">Shop Name</th>
                                <th class="p-3 md:p-4">Product Details</th>
                                <th class="p-3 md:p-4 text-right">Amount</th>
                                <th class="p-3 md:p-4 text-right rounded-tr-lg">Time</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php if($rec_sales && $rec_sales->num_rows > 0): while($row = $rec_sales->fetch_assoc()): ?>
                            <tr class="hover:bg-green-50/50 transition-colors">
                                <td class="p-3 md:p-4 font-bold text-slate-700 text-xs md:text-sm truncate max-w-[120px] md:max-w-none"><?php echo $row['shop_name']; ?></td>
                                <td class="p-3 md:p-4">
                                    <div class="text-slate-700 font-medium text-[10px] md:text-sm truncate w-32 md:w-48"><?php echo $row['product_name']; ?></div>
                                    <div class="text-[8px] md:text-xs text-slate-400 font-bold tracking-wider uppercase mt-0.5 md:mt-1">Qty: <?php echo $row['quantity']; ?></div>
                                </td>
                                <td class="p-3 md:p-4 text-right font-black text-green-600 text-xs md:text-base">+ ৳<?php echo number_format($row['total_amount']); ?></td>
                                <td class="p-3 md:p-4 text-right text-[9px] md:text-xs font-mono text-slate-400 font-bold"><?php echo date('d M, h:i A', strtotime($row['sale_date'])); ?></td>
                            </tr>
                            <?php endwhile; else: ?>
                            <tr><td colspan="4" class="p-8 text-center text-slate-400 text-xs italic">No recent sales.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Recent Invoices -->
            <div class="bg-white rounded-2xl md:rounded-3xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-3 md:p-4 border-b border-slate-100 flex justify-between items-center bg-slate-50">
                    <h3 class="font-bold text-slate-700 text-xs md:text-sm"><i class="fa-solid fa-file-invoice mr-1.5 md:mr-2 text-blue-500"></i> Recent Invoices</h3>
                    <button onclick="openHistory('invoices')" class="text-[9px] md:text-[10px] font-bold text-slate-500 hover:text-blue-600 uppercase tracking-widest">Show All</button>
                </div>
                <div class="overflow-x-auto custom-scrollbar p-0.5 md:p-1">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <tbody class="divide-y divide-slate-50">
                            <?php if($rec_inv && $rec_inv->num_rows > 0): while($row = $rec_inv->fetch_assoc()): ?>
                            <tr class="hover:bg-blue-50 transition-colors">
                                <td class="p-3 md:p-4 font-mono text-blue-600 text-[11px] md:text-sm font-bold"><?php echo $row['invoice_no']; ?></td>
                                <td class="p-3 md:p-4 text-right font-black text-slate-700 text-xs md:text-base">৳ <?php echo number_format($row['final_amount']); ?></td>
                                <td class="p-3 md:p-4 text-right text-[9px] md:text-[10px] font-bold uppercase text-slate-400 tracking-wider"><?php echo date('d M', strtotime($row['created_at'])); ?></td>
                            </tr>
                            <?php endwhile; else: ?>
                            <tr><td colspan="3" class="p-8 text-center text-slate-400 text-xs italic">No recent invoices.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Recent Products -->
            <div class="bg-white rounded-2xl md:rounded-3xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-3 md:p-4 border-b border-slate-100 flex justify-between items-center bg-slate-50">
                    <h3 class="font-bold text-slate-700 text-xs md:text-sm"><i class="fa-solid fa-box-open mr-1.5 md:mr-2 text-orange-500"></i> New Products</h3>
                    <button onclick="openHistory('products')" class="text-[9px] md:text-[10px] font-bold text-slate-500 hover:text-blue-600 uppercase tracking-widest">Show All</button>
                </div>
                <div class="overflow-x-auto custom-scrollbar p-0.5 md:p-1">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <tbody class="divide-y divide-slate-50">
                            <?php if($rec_prod && $rec_prod->num_rows > 0): while($row = $rec_prod->fetch_assoc()): ?>
                            <tr class="hover:bg-orange-50/50 transition-colors">
                                <td class="p-3 md:p-4 font-bold text-slate-700 text-[11px] md:text-sm truncate max-w-[120px] md:max-w-[150px]"><?php echo $row['name']; ?></td>
                                <td class="p-3 md:p-4 text-right"><span class="bg-green-50 border border-green-100 text-green-600 px-2 py-0.5 rounded text-[8px] md:text-[9px] font-bold uppercase tracking-widest shadow-sm">Added</span></td>
                                <td class="p-3 md:p-4 text-right text-[9px] md:text-[10px] font-bold uppercase text-slate-400 tracking-wider"><?php echo date('d M', strtotime($row['created_at'])); ?></td>
                            </tr>
                            <?php endwhile; else: ?>
                            <tr><td colspan="3" class="p-8 text-center text-slate-400 text-xs italic">No recent products.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- ========================================================================= -->
        <!-- MODALS -->
        <!-- ========================================================================= -->

        <!-- === HISTORY POPUP MODAL (MANUAL JS CONTROL) === -->
        <div id="historyModal" class="fixed inset-0 z-[200] hidden" role="dialog" aria-modal="true">
            <!-- Backdrop -->
            <div class="fixed inset-0 bg-slate-900/70 backdrop-blur-sm transition-opacity" onclick="closeHistoryModal()"></div>
            <div class="flex items-center justify-center min-h-screen p-3 md:p-4 pointer-events-none">
                <div class="bg-white rounded-[2rem] shadow-2xl w-full max-w-4xl relative z-50 overflow-hidden h-[85vh] flex flex-col pointer-events-auto transform transition-all scale-100 animate-fade-in-up">
                    <div class="flex-1 overflow-y-auto p-0 custom-scrollbar" id="historyContent">
                        <!-- Content Loads Here via AJAX -->
                    </div>
                </div>
            </div>
        </div>

        <!-- === FULL SCREEN BP ATTENDANCE MODAL === -->
        <div id="fullAttModal" class="fixed inset-0 z-[200] hidden" role="dialog" aria-modal="true">
            <!-- Backdrop -->
            <div class="fixed inset-0 bg-slate-900/70 backdrop-blur-sm transition-opacity" onclick="closeFullAttModal()"></div>
            <div class="flex items-center justify-center min-h-screen p-3 md:p-6 pointer-events-none">
                <div class="bg-white rounded-[2rem] shadow-2xl w-full max-w-5xl relative z-50 overflow-hidden h-[90vh] flex flex-col pointer-events-auto transform transition-all scale-100 animate-fade-in-up">
                    
                    <div class="flex justify-between items-center bg-slate-800 p-4 md:p-5 border-b border-slate-700 z-10 shrink-0">
                        <h3 class="font-black text-lg md:text-xl text-white tracking-wide flex items-center gap-3">
                            <i class="fa-solid fa-users-viewfinder text-blue-400"></i> Full BP Attendance Board
                        </h3>
                        <div class="flex items-center gap-3">
                            <span class="flex items-center gap-1.5 text-[10px] font-black uppercase tracking-widest text-green-400 bg-green-400/10 px-3 py-1.5 rounded border border-green-400/20"><span class="w-2 h-2 rounded-full bg-green-400 animate-pulse"></span> Live Syncing</span>
                            <button onclick="closeFullAttModal()" class="bg-white/10 text-white hover:bg-red-500 p-2 rounded-full transition-all duration-300 w-8 h-8 flex items-center justify-center">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    </div>

                    <div class="flex-1 overflow-y-auto p-2 md:p-4 custom-scrollbar bg-slate-50" id="full_live_bp_box">
                        <!-- Data Loads Here via AJAX (Same data as small box) -->
                    </div>
                </div>
            </div>
        </div>

    </main>

    <!-- SCRIPTS -->
    <script>
        // =====================================
        // LIVE ATTENDANCE AJAX
        // =====================================
        function loadLiveAttendance() {
            // Load BP Attendance
            fetch('fetch_live_attendance.php?type=bp')
                .then(response => response.text())
                .then(html => {
                    const bpBox = document.getElementById('live_bp_box');
                    if(bpBox) bpBox.innerHTML = html;
                    
                    // Also sync the full screen modal if it exists
                    const fullBpBox = document.getElementById('full_live_bp_box');
                    if(fullBpBox) fullBpBox.innerHTML = html;
                })
                .catch(err => console.error(err));

            // Load ASM Visits
            fetch('fetch_live_attendance.php?type=asm')
                .then(response => response.text())
                .then(html => {
                    const asmBox = document.getElementById('live_asm_box');
                    if(asmBox) asmBox.innerHTML = html;
                })
                .catch(err => console.error(err));
        }

        // Run initially
        loadLiveAttendance();

        // Refresh every 5 seconds without reloading page
        setInterval(loadLiveAttendance, 5000);


        // =====================================
        // MODALS JS LOGIC
        // =====================================
        
        // --- History Modal ---
        window.openHistory = function(type) {
            const modal = document.getElementById('historyModal');
            const contentDiv = document.getElementById('historyContent');
            
            modal.classList.remove('hidden');
            modal.classList.add('flex');

            contentDiv.innerHTML = '<div class="flex justify-center items-center h-full"><i class="fa-solid fa-circle-notch fa-spin text-4xl text-blue-500"></i></div>';

            fetch('fetch_history.php?type=' + type)
                .then(response => response.text())
                .then(data => {
                    contentDiv.innerHTML = data;
                })
                .catch(error => {
                    console.error('Error:', error);
                    contentDiv.innerHTML = '<div class="text-center text-red-500 p-10 font-bold">Failed to load data.</div>';
                });
        }

        window.closeHistoryModal = function() {
            const modal = document.getElementById('historyModal');
            if(modal) {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        }
        
        // --- Full Attendance Modal ---
        window.openFullAttModal = function() {
            const modal = document.getElementById('fullAttModal');
            if(modal) {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
            }
        }

        window.closeFullAttModal = function() {
            const modal = document.getElementById('fullAttModal');
            if(modal) {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        }

        // --- Escape Key ---
        document.addEventListener('keydown', function(event) {
            if (event.key === "Escape") {
                closeHistoryModal();
                closeFullAttModal();
            }
        });
    </script>

</body>
</html>