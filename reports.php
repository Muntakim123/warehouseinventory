<?php
session_start();
include 'db.php';

// 🔥 STRICT PERMISSION CHECK 🔥
$active_perms = $_SESSION['perms'] ?? [];
if (!isset($_SESSION['user_id']) || empty($active_perms['menu_reports'])) {
    header("Location: login.php");
    exit();
}

// === AUTO-HEAL: Ensure 'monthly_target' column exists in users table ===
$check_target = $conn->query("SHOW COLUMNS FROM users LIKE 'monthly_target'");
if ($check_target && $check_target->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD COLUMN monthly_target DECIMAL(10,2) DEFAULT 0.00");
}

$message = "";

// === HANDLE TARGET SETUP ===
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['set_target'])) {
    $t_shop = intval($_POST['target_shop']);
    $t_amount = floatval($_POST['target_amount']);
    
    if ($conn->query("UPDATE users SET monthly_target = $t_amount WHERE id = $t_shop")) {
        $message = "<div class='bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-xl mb-6 shadow-sm flex items-center gap-2 animate-fade-in-up'><i class='fa-solid fa-circle-check'></i> Shop Target Updated Successfully!</div>";
    } else {
        $message = "<div class='bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-xl mb-6 shadow-sm animate-fade-in-up'>Error updating target.</div>";
    }
}

// === FETCH INVENTORY DATA (Optimized Query for Warehouse, Shop, Sold & Damaged) ===
$sql = "SELECT 
            p.id, 
            p.name, 
            p.item_no, 
            p.buy_price, 
            p.sell_price, 
            p.stock_quantity as warehouse_stock,
            p.damaged_stock,
            IFNULL(ss.shop_stock, 0) as shop_stock,
            IFNULL(sl.total_sold, 0) as total_sold
        FROM products p
        LEFT JOIN (SELECT product_id, SUM(quantity) as shop_stock FROM shop_stocks GROUP BY product_id) ss ON p.id = ss.product_id
        LEFT JOIN (SELECT product_id, SUM(quantity) as total_sold FROM shop_sales GROUP BY product_id) sl ON p.id = sl.product_id
        ORDER BY p.name ASC";

$result = $conn->query($sql);

$products_data = [];

// Initialize Totals
$total_wh_qty = 0; $total_wh_tp = 0; $total_wh_mrp = 0;
$total_sh_qty = 0; $total_sh_tp = 0; $total_sh_mrp = 0;

if($result) {
    while($row = $result->fetch_assoc()) {
        $wh_qty = $row['warehouse_stock'];
        $sh_qty = $row['shop_stock'];
        $tp = $row['buy_price'];
        $mrp = $row['sell_price'];
        
        $total_wh_qty += $wh_qty;
        $total_wh_tp += ($wh_qty * $tp);
        $total_wh_mrp += ($wh_qty * $mrp);
        
        $total_sh_qty += $sh_qty;
        $total_sh_tp += ($sh_qty * $tp);
        $total_sh_mrp += ($sh_qty * $mrp);
        
        $products_data[] = $row;
    }
}

// === FETCH MONTHLY SALE VS TARGET (TP BASED) FOR LINE GRAPH ===
$current_month = date('Y-m');
$chart_q = $conn->query("
    SELECT 
        u.id, 
        u.shop_name, 
        IFNULL(u.monthly_target, 0) as monthly_target,
        IFNULL(SUM(s.quantity * p.buy_price), 0) as total_tp_sale
    FROM users u
    LEFT JOIN shop_sales s ON u.id = s.shop_id AND DATE_FORMAT(s.sale_date, '%Y-%m') = '$current_month'
    LEFT JOIN products p ON s.product_id = p.id
    WHERE u.role IN ('shop', 'retail')
    GROUP BY u.id
    ORDER BY u.shop_name ASC
");

$shop_list = [];
$chart_labels = [];
$chart_targets = [];
$chart_achieved = [];

if($chart_q) {
    while($row = $chart_q->fetch_assoc()) {
        $shop_list[] = $row; 
        $chart_labels[] = $row['shop_name'];
        $chart_targets[] = (float)$row['monthly_target'];
        $chart_achieved[] = (float)$row['total_tp_sale'];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory & Target Reports</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .animate-fade-in-up { animation: fadeInUp 0.4s ease-out forwards; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px;}
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-4 md:p-6 pt-24 md:pt-6 min-h-screen">
        
        <!-- Header -->
        <div class="mb-8 animate-fade-in-up">
            <h1 class="text-3xl font-black text-slate-800 tracking-tight"><i class="fa-solid fa-chart-line text-blue-600 mr-2"></i> Reports & Targets</h1>
            <p class="text-slate-500 mt-1 font-medium">Track monthly targets, shop performance, and life-time inventory valuation.</p>
        </div>

        <?php echo $message; ?>

        <!-- === SUMMARY CARDS === -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8 animate-fade-in-up" style="animation-delay: 0.1s;">
            <!-- Warehouse Summary -->
            <div class="bg-white p-6 rounded-3xl shadow-sm border border-blue-100 relative overflow-hidden">
                <div class="absolute -right-6 -top-6 text-blue-50 opacity-50 text-9xl"><i class="fa-solid fa-warehouse"></i></div>
                <h3 class="text-lg font-bold text-blue-800 mb-4 border-b border-blue-100 pb-3 relative z-10"><i class="fa-solid fa-warehouse mr-2"></i> Warehouse Summary</h3>
                <div class="grid grid-cols-3 gap-4 relative z-10">
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Total Items</p>
                        <h4 class="text-2xl font-black text-slate-700 tracking-tight"><?php echo number_format($total_wh_qty); ?></h4>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Total TP Value</p>
                        <h4 class="text-xl font-bold text-blue-600">৳ <?php echo number_format($total_wh_tp, 2); ?></h4>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Total MRP Value</p>
                        <h4 class="text-xl font-bold text-green-600">৳ <?php echo number_format($total_wh_mrp, 2); ?></h4>
                    </div>
                </div>
            </div>

            <!-- Shops Summary -->
            <div class="bg-white p-6 rounded-3xl shadow-sm border border-purple-100 relative overflow-hidden">
                <div class="absolute -right-6 -top-6 text-purple-50 opacity-50 text-9xl"><i class="fa-solid fa-store"></i></div>
                <h3 class="text-lg font-bold text-purple-800 mb-4 border-b border-purple-100 pb-3 relative z-10"><i class="fa-solid fa-store mr-2"></i> All Shops Summary</h3>
                <div class="grid grid-cols-3 gap-4 relative z-10">
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Total Items</p>
                        <h4 class="text-2xl font-black text-slate-700 tracking-tight"><?php echo number_format($total_sh_qty); ?></h4>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Total TP Value</p>
                        <h4 class="text-xl font-bold text-purple-600">৳ <?php echo number_format($total_sh_tp, 2); ?></h4>
                    </div>
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Total MRP Value</p>
                        <h4 class="text-xl font-bold text-orange-500">৳ <?php echo number_format($total_sh_mrp, 2); ?></h4>
                    </div>
                </div>
            </div>
        </div>

        <!-- === TARGET SETTING & LINE GRAPH === -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8 animate-fade-in-up" style="animation-delay: 0.2s;">
            
            <!-- Set Target Form -->
            <div class="bg-white p-6 rounded-3xl shadow-sm border border-slate-200 lg:col-span-1 h-fit">
                <h3 class="font-bold text-slate-800 mb-5"><i class="fa-solid fa-bullseye text-orange-500 mr-2 text-lg"></i> Set Monthly Target</h3>
                <form method="post" action="">
                    <div class="space-y-4">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Select Shop</label>
                            <div class="relative">
                                <select name="target_shop" required class="w-full p-4 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white appearance-none font-medium transition-all cursor-pointer">
                                    <option value="">-- Choose a Shop --</option>
                                    <?php foreach($shop_list as $s): ?>
                                        <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['shop_name']); ?> (Current: ৳<?php echo $s['monthly_target']; ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                                <i class="fa-solid fa-chevron-down absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
                            </div>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Target Amount (TP ৳)</label>
                            <input type="number" step="0.01" name="target_amount" required placeholder="e.g. 50000" class="w-full p-4 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white font-black text-xl text-slate-700 transition-all">
                        </div>
                        <button type="submit" name="set_target" class="w-full py-4 bg-slate-800 hover:bg-slate-900 text-white font-bold rounded-2xl shadow-lg active:scale-95 transition-transform flex items-center justify-center gap-2 mt-2">
                            <i class="fa-solid fa-floppy-disk"></i> Save Target
                        </button>
                    </div>
                </form>
            </div>

            <!-- Line Graph -->
            <div class="bg-white p-6 rounded-3xl shadow-sm border border-slate-200 lg:col-span-2 flex flex-col">
                <h3 class="font-bold text-slate-800 mb-1"><i class="fa-solid fa-chart-area text-blue-500 mr-2 text-lg"></i> Monthly Sales Performance</h3>
                <p class="text-[10px] font-bold text-slate-400 mb-4 uppercase tracking-widest">Target vs Achieved (Calculated in TP ৳)</p>
                <div class="relative flex-grow w-full min-h-[250px]">
                    <canvas id="targetChart"></canvas>
                </div>
            </div>
            
        </div>

        <!-- === DETAILED TABLE WITH LTQT === -->
        <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden animate-fade-in-up" style="animation-delay: 0.3s;">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row justify-between items-start sm:items-center bg-slate-50 gap-4">
                <h3 class="font-bold text-slate-800 text-base tracking-wide"><i class="fa-solid fa-list-check mr-2 text-blue-500"></i> Lifetime Product Wise Report</h3>
                <div class="relative w-full sm:w-auto">
                    <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                    <input type="text" id="searchInput" onkeyup="filterTable()" placeholder="Search product..." class="w-full sm:w-72 pl-10 pr-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-blue-500 transition-all shadow-sm">
                </div>
            </div>
            
            <div class="overflow-x-auto p-1 custom-scrollbar">
                <table class="w-full text-left text-sm whitespace-nowrap" id="reportTable">
                    <thead class="bg-slate-100 text-[10px] font-bold uppercase text-slate-500 tracking-wider">
                        <tr>
                            <th class="p-4 rounded-tl-xl border-r border-slate-200">SL</th>
                            <th class="p-4 border-r border-slate-200">Item No</th>
                            <th class="p-4 border-r border-slate-200 min-w-[200px]">Product Name</th>
                            <th class="p-4 text-right border-r border-slate-200">TP / MRP</th>
                            <th class="p-4 text-center bg-blue-50 border-r border-blue-100 text-blue-800">Warehouse Qty</th>
                            <th class="p-4 text-center bg-purple-50 border-r border-purple-100 text-purple-800">Shop Qty</th>
                            <th class="p-4 text-center bg-orange-50 border-r border-orange-100 text-orange-800">Sold Qty</th>
                            <th class="p-4 text-center bg-slate-800 text-white rounded-tr-xl">LTQT (Total)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php 
                        $sl = 1;
                        if(empty($products_data)){
                            echo "<tr><td colspan='8' class='p-10 text-center text-slate-400 italic'>No products found.</td></tr>";
                        }
                        foreach($products_data as $p): 
                            $wh_qty = $p['warehouse_stock'];
                            $sh_qty = $p['shop_stock'];
                            $sold_qty = $p['total_sold'];
                            $dmg_qty = $p['damaged_stock'] ?? 0;
                            
                            // LTQT Formula: Warehouse + Shop + Sold + Damaged
                            $ltqt = $wh_qty + $sh_qty + $sold_qty + $dmg_qty;
                        ?>
                        <tr class="hover:bg-slate-50 transition-colors group">
                            <td class="p-4 text-slate-400 font-mono text-xs"><?php echo $sl++; ?></td>
                            <td class="p-4 font-mono text-slate-500 font-bold text-xs"><?php echo htmlspecialchars($p['item_no']); ?></td>
                            <td class="p-4 font-bold text-slate-800"><?php echo htmlspecialchars($p['name']); ?></td>
                            <td class="p-4 text-right">
                                <div class="text-slate-500 text-[10px] font-bold uppercase tracking-wider">TP: ৳<?php echo number_format($p['buy_price'], 2); ?></div>
                                <div class="text-blue-600 font-black text-xs">MRP: ৳<?php echo number_format($p['sell_price'], 2); ?></div>
                            </td>
                            <td class="p-4 text-center bg-blue-50/50 font-black text-blue-600 text-sm border-x border-slate-50"><?php echo $wh_qty; ?></td>
                            <td class="p-4 text-center bg-purple-50/50 font-black text-purple-600 text-sm border-r border-slate-50"><?php echo $sh_qty; ?></td>
                            <td class="p-4 text-center bg-orange-50/50 font-black text-orange-600 text-sm border-r border-slate-50"><?php echo $sold_qty; ?></td>
                            <td class="p-4 text-center font-black text-slate-800 text-base bg-slate-100 border-l-2 border-slate-300"><?php echo $ltqt; ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <div class="bg-slate-50 p-4 border-t border-slate-100 flex items-start gap-3">
                <i class="fa-solid fa-circle-info text-blue-500 mt-0.5"></i>
                <div class="text-[10px] text-slate-500 uppercase font-bold tracking-widest leading-relaxed">
                    <span class="text-slate-700">LTQT (Life Time Quantity) Calculation:</span><br>
                    LTQT = [Warehouse Stock] + [Current Shop Stock] + [Total Sold] + [Damaged Stock]
                </div>
            </div>
        </div>

    </main>

    <!-- === CHART SCRIPTS === -->
    <script>
        // Target Line Graph
        const labelsTarget = <?php echo json_encode($chart_labels, JSON_INVALID_UTF8_SUBSTITUTE); ?>;
        const dataTargets = <?php echo json_encode($chart_targets); ?>;
        const dataAchieved = <?php echo json_encode($chart_achieved); ?>;

        const ctxTarget = document.getElementById('targetChart').getContext('2d');
        new Chart(ctxTarget, {
            type: 'line',
            data: {
                labels: labelsTarget,
                datasets: [
                    {
                        label: 'Monthly Target (TP ৳)',
                        data: dataTargets,
                        borderColor: '#f97316', // Orange
                        backgroundColor: 'rgba(249, 115, 22, 0.1)',
                        borderWidth: 2,
                        tension: 0.4,
                        fill: false,
                        pointBackgroundColor: '#f97316'
                    },
                    {
                        label: 'Achieved Sale (TP ৳)',
                        data: dataAchieved,
                        borderColor: '#3b82f6', // Blue
                        backgroundColor: 'rgba(59, 130, 246, 0.2)',
                        borderWidth: 3,
                        tension: 0.4,
                        fill: true,
                        pointBackgroundColor: '#3b82f6'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    legend: { 
                        position: 'top',
                        labels: { font: { family: "'Inter', sans-serif", weight: 'bold' } }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.dataset.label || '';
                                if (label) { label += ': '; }
                                if (context.parsed.y !== null) {
                                    label += '৳ ' + context.parsed.y.toLocaleString('en-US');
                                }
                                return label;
                            }
                        }
                    }
                },
                scales: {
                    y: { 
                        beginAtZero: true,
                        ticks: { callback: function(value) { return '৳ ' + value.toLocaleString(); } }
                    },
                    x: {
                        ticks: { font: { family: "'Inter', sans-serif" } }
                    }
                }
            }
        });

        // Search Filter for Table
        function filterTable() {
            var input, filter, table, tr, tdName, tdItem, i, txtValueName, txtValueItem;
            input = document.getElementById("searchInput");
            filter = input.value.toUpperCase();
            table = document.getElementById("reportTable");
            tr = table.getElementsByTagName("tr");

            for (i = 1; i < tr.length; i++) {
                tdItem = tr[i].getElementsByTagName("td")[1];
                tdName = tr[i].getElementsByTagName("td")[2];
                
                if (tdName || tdItem) {
                    txtValueName = tdName.textContent || tdName.innerText;
                    txtValueItem = tdItem.textContent || tdItem.innerText;
                    
                    if (txtValueName.toUpperCase().indexOf(filter) > -1 || txtValueItem.toUpperCase().indexOf(filter) > -1) {
                        tr[i].style.display = "";
                    } else {
                        tr[i].style.display = "none";
                    }
                }
            }
        }
    </script>

</body>
</html>