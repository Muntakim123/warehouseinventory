<?php
session_start();
include 'db.php';

// 🔥 STRICT PERMISSION CHECK 🔥
$active_perms = $_SESSION['perms'] ?? [];
if (!isset($_SESSION['user_id']) || empty($active_perms['menu_all_inv'])) {
    header("Location: login.php");
    exit();
}

// === 🛠️ AUTO-HEAL: Ensure required columns exist ===
$check_inv_type = $conn->query("SHOW COLUMNS FROM invoices LIKE 'invoice_type'");
if ($check_inv_type && $check_inv_type->num_rows == 0) {
    $conn->query("ALTER TABLE invoices ADD COLUMN customer_name VARCHAR(100) NULL AFTER shop_id");
    $conn->query("ALTER TABLE invoices ADD COLUMN customer_phone VARCHAR(20) NULL AFTER customer_name");
    $conn->query("ALTER TABLE invoices ADD COLUMN invoice_type ENUM('wholesale', 'retail') DEFAULT 'wholesale' AFTER invoice_no");
}

// === AUTO DELETE OLD TRASH (30 Days) ===
// First delete items to avoid Foreign Key Error
$conn->query("DELETE invoice_items FROM invoice_items JOIN invoices ON invoice_items.invoice_id = invoices.id WHERE invoices.is_deleted = 1 AND invoices.deleted_at < NOW() - INTERVAL 30 DAY");
// Then delete invoices
$conn->query("DELETE FROM invoices WHERE is_deleted = 1 AND deleted_at < NOW() - INTERVAL 30 DAY");

$message = "";

// === HANDLE ACTIONS (TRASH / RESTORE / DELETE) ===
if (isset($_GET['action']) && isset($_GET['id'])) {
    
    // 🔒 Check Delete/Trash Permission
    if (empty($active_perms['act_del_inv'])) {
        $message = "<div class='bg-red-100 border border-red-200 text-red-700 px-5 py-4 rounded-2xl mb-6 shadow-sm font-bold flex items-center gap-3'><div class='bg-red-200 text-red-800 p-2 rounded-full'><i class='fa-solid fa-shield-halved'></i></div> Access Denied: You don't have permission to delete or modify invoices.</div>";
    } else {
        $id = intval($_GET['id']);
        
        // ACTION 1: MOVE TO TRASH (Revert Stock)
        if ($_GET['action'] == 'trash') {
            $inv = $conn->query("SELECT shop_id FROM invoices WHERE id=$id")->fetch_assoc();
            if ($inv) {
                $shop_id = $inv['shop_id'];
                $items = $conn->query("SELECT product_id, quantity FROM invoice_items WHERE invoice_id=$id");

                $conn->begin_transaction();
                try {
                    while($item = $items->fetch_assoc()){
                        $pid = $item['product_id'];
                        $qty = $item['quantity'];

                        // 1. Add back to Warehouse
                        $conn->query("UPDATE products SET stock_quantity = stock_quantity + $qty WHERE id = $pid");
                        // 2. Remove from Shop Stock
                        $conn->query("UPDATE shop_stocks SET quantity = quantity - $qty WHERE shop_id = $shop_id AND product_id = $pid");
                    }
                    
                    $conn->query("UPDATE invoices SET is_deleted = 1, deleted_at = NOW() WHERE id = $id");
                    $conn->commit();
                    $message = "<div class='bg-yellow-100 border border-yellow-200 text-yellow-700 px-5 py-4 rounded-2xl mb-6 shadow-sm flex items-center gap-3 animate-fade-in-up font-bold'><div class='bg-yellow-200 text-yellow-800 p-2 rounded-full'><i class='fa-solid fa-trash-arrow-up text-lg'></i></div> Invoice moved to Trash. Stock Reverted to Warehouse.</div>";
                } catch (Exception $e) {
                    $conn->rollback();
                    $message = "<div class='bg-red-100 border border-red-200 text-red-700 px-5 py-4 rounded-2xl mb-6 shadow-sm animate-fade-in-up font-bold flex items-center gap-3'><div class='bg-red-200 text-red-800 p-2 rounded-full'><i class='fa-solid fa-triangle-exclamation'></i></div> Error: " . $e->getMessage() . "</div>";
                }
            }
        }
        
        // ACTION 2: RESTORE (Apply Stock Again)
        if ($_GET['action'] == 'restore') {
            $inv = $conn->query("SELECT shop_id FROM invoices WHERE id=$id")->fetch_assoc();
            if ($inv) {
                $shop_id = $inv['shop_id'];
                $items = $conn->query("SELECT product_id, quantity FROM invoice_items WHERE invoice_id=$id");

                $conn->begin_transaction();
                try {
                    while($item = $items->fetch_assoc()){
                        $pid = $item['product_id'];
                        $qty = $item['quantity'];

                        $conn->query("UPDATE products SET stock_quantity = stock_quantity - $qty WHERE id = $pid");
                        
                        $check_shop = $conn->query("SELECT id FROM shop_stocks WHERE shop_id = $shop_id AND product_id = $pid");
                        if($check_shop->num_rows > 0) {
                            $conn->query("UPDATE shop_stocks SET quantity = quantity + $qty WHERE shop_id = $shop_id AND product_id = $pid");
                        } else {
                            $conn->query("INSERT INTO shop_stocks (shop_id, product_id, quantity) VALUES ($shop_id, $pid, $qty)");
                        }
                    }
                    
                    $conn->query("UPDATE invoices SET is_deleted = 0, deleted_at = NULL WHERE id = $id");
                    $conn->commit();
                    $message = "<div class='bg-green-100 border border-green-200 text-green-700 px-5 py-4 rounded-2xl mb-6 shadow-sm flex items-center gap-3 animate-fade-in-up font-bold'><div class='bg-green-200 text-green-800 p-2 rounded-full'><i class='fa-solid fa-rotate-left text-lg'></i></div> Invoice Restored! Stock transferred to Shop.</div>";
                } catch (Exception $e) {
                    $conn->rollback();
                    $message = "<div class='bg-red-100 border border-red-200 text-red-700 px-5 py-4 rounded-2xl mb-6 shadow-sm animate-fade-in-up font-bold flex items-center gap-3'><div class='bg-red-200 text-red-800 p-2 rounded-full'><i class='fa-solid fa-triangle-exclamation'></i></div> Error: " . $e->getMessage() . "</div>";
                }
            }
        }

        // ACTION 3: PERMANENT DELETE (Just Clear Data)
        if ($_GET['action'] == 'delete') {
            $conn->query("DELETE FROM invoice_items WHERE invoice_id = $id");
            $conn->query("DELETE FROM invoices WHERE id = $id");
            $message = "<div class='bg-red-100 border border-red-200 text-red-700 px-5 py-4 rounded-2xl mb-6 shadow-sm animate-fade-in-up font-bold flex items-center gap-3'><div class='bg-red-200 text-red-800 p-2 rounded-full'><i class='fa-solid fa-ban'></i></div> Invoice Permanently Deleted!</div>";
        }
    }
}

// === TAB LOGIC ===
$view = isset($_GET['view']) ? $_GET['view'] : 'active'; 
$where_clause = ($view == 'trash') ? "WHERE i.is_deleted = 1" : "WHERE i.is_deleted = 0";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>All Invoices</title>
    <style>
        .animate-fade-in-up { animation: fadeInUp 0.4s ease-out forwards; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .hide-row { display: none !important; }
        .scrollbar-hide::-webkit-scrollbar { display: none; }
        .scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased selection:bg-blue-200">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-4 md:p-8 pt-24 md:pt-8 min-h-screen">
        
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 animate-fade-in-up gap-4">
            <div>
                <h1 class="text-3xl font-black text-slate-800 tracking-tight">Invoice Manager</h1>
                <p class="text-slate-500 mt-1 font-medium text-sm md:text-base">Manage, Filter, Print & Track all generated invoices.</p>
            </div>
            
            <div class="w-full md:w-auto shrink-0 flex gap-3">
                <a href="invoice.php" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-4 rounded-2xl font-black shadow-lg shadow-blue-500/30 transition-all transform active:scale-95 hover:-translate-y-1 flex items-center justify-center gap-2 w-full text-sm md:text-base">
                    <i class="fa-solid fa-plus text-lg"></i> Create New
                </a>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- ACTIVE / TRASH NAVIGATION -->
        <div class="flex space-x-1 mb-6 bg-white p-1.5 rounded-2xl shadow-sm border border-slate-200 w-fit animate-fade-in-up">
            <a href="all_invoices.php?view=active" class="px-6 py-2.5 rounded-xl font-bold transition-all text-sm <?php echo $view=='active' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'; ?>">
                <i class="fa-solid fa-file-invoice mr-1.5"></i> Active Invoices
            </a>
            <a href="all_invoices.php?view=trash" class="px-6 py-2.5 rounded-xl font-bold transition-all text-sm <?php echo $view=='trash' ? 'bg-red-500 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'; ?>">
                <i class="fa-solid fa-trash-can mr-1.5"></i> Trash Bin
            </a>
        </div>

        <!-- FILTER & SEARCH BAR -->
        <?php if($view == 'active'): ?>
        <div class="flex flex-col xl:flex-row gap-4 justify-between items-center mb-6 animate-fade-in-up" style="animation-delay: 0.1s;">
            <!-- Category Tabs -->
            <div class="flex w-full xl:w-auto bg-white p-1.5 rounded-2xl shadow-sm border border-slate-200 overflow-x-auto scrollbar-hide">
                <button onclick="filterInvoices('all')" id="btn_all" class="flex-1 xl:flex-none px-5 py-3 rounded-xl font-bold text-xs md:text-sm bg-slate-800 text-white shadow-md transition-all filter-btn whitespace-nowrap">All</button>
                <button onclick="filterInvoices('warehouse')" id="btn_warehouse" class="flex-1 xl:flex-none px-5 py-3 rounded-xl font-bold text-xs md:text-sm text-slate-500 hover:bg-slate-50 transition-all filter-btn whitespace-nowrap">Warehouse</button>
                <button onclick="filterInvoices('shop')" id="btn_shop" class="flex-1 xl:flex-none px-5 py-3 rounded-xl font-bold text-xs md:text-sm text-slate-500 hover:bg-slate-50 transition-all filter-btn whitespace-nowrap">Shop POS</button>
                <button onclick="filterInvoices('end_stock')" id="btn_end_stock" class="flex-1 xl:flex-none px-5 py-3 rounded-xl font-bold text-xs md:text-sm text-slate-500 hover:bg-slate-50 transition-all filter-btn whitespace-nowrap">End Stock</button>
                <button onclick="filterInvoices('monthly')" id="btn_monthly" class="flex-1 xl:flex-none px-5 py-3 rounded-xl font-bold text-xs md:text-sm text-slate-500 hover:bg-slate-50 transition-all filter-btn whitespace-nowrap">Monthly</button>
            </div>
            
            <!-- Search -->
            <div class="relative w-full xl:w-[350px] shrink-0">
                <i class="fa-solid fa-magnifying-glass absolute left-5 top-1/2 -translate-y-1/2 text-slate-400 text-lg"></i>
                <input type="text" id="searchInput" oninput="applyFilters()" placeholder="Search ID, Shop..." class="w-full pl-14 pr-4 py-4 bg-white border border-slate-200 rounded-2xl focus:outline-none focus:ring-4 focus:ring-blue-500/20 focus:border-blue-500 text-sm font-bold text-slate-700 shadow-sm transition-all">
            </div>
        </div>
        <?php endif; ?>

        <!-- INVOICE LIST -->
        <div class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden animate-fade-in-up" style="animation-delay: 0.2s;">
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 text-slate-500 text-[10px] uppercase tracking-widest font-bold border-b border-slate-100">
                            <?php if($view == 'active'): ?>
                            <th class="p-5 w-12 text-center"><input type="checkbox" onclick="toggleAll(this)" class="w-4 h-4 rounded cursor-pointer border-slate-300 text-blue-600 focus:ring-blue-500"></th>
                            <?php endif; ?>
                            <th class="p-5 border-b border-slate-100 w-12 text-center">SL</th>
                            <th class="p-5 border-b border-slate-100">Invoice Details</th>
                            <th class="p-5 border-b border-slate-100 text-center">Type</th>
                            <th class="p-5 border-b border-slate-100">Shop Name</th>
                            <th class="p-5 border-b border-slate-100 text-right">Amount</th>
                            <th class="p-5 border-b border-slate-100 text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50" id="invoiceTableBody">
                        <?php
                        $sql = "SELECT i.*, s.shop_name 
                                FROM invoices i 
                                JOIN users s ON i.shop_id = s.id 
                                $where_clause 
                                ORDER BY i.id DESC";
                        $result = $conn->query($sql);
                        $sl = 1;

                        if ($result && $result->num_rows > 0) {
                            while($row = $result->fetch_assoc()) {
                                
                                // === IDENTIFY INVOICE TYPE FOR FILTERING ===
                                $inv_no = $row['invoice_no'];
                                $inv_type_db = isset($row['invoice_type']) ? $row['invoice_type'] : 'wholesale';
                                $cust_name = isset($row['customer_name']) ? $row['customer_name'] : '';
                                
                                $filter_type = 'warehouse';
                                $badge_html = '<span class="bg-blue-50 text-blue-600 px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest border border-blue-100 flex items-center gap-1.5 w-fit mx-auto"><i class="fa-solid fa-truck-ramp-box"></i> Warehouse</span>';
                                
                                if (strpos($inv_no, 'MS-SS120326-') === 0 || (strpos($inv_no, 'SS-') === 0 && preg_match('/^SS-\d{4}-/', $inv_no))) {
                                    $filter_type = 'monthly';
                                    $badge_html = '<span class="bg-purple-50 text-purple-600 px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest border border-purple-100 flex items-center gap-1.5 w-fit mx-auto"><i class="fa-solid fa-calendar-check"></i> Monthly</span>';
                                } elseif ($inv_type_db == 'retail') {
                                    if ($cust_name == 'Stock Reconciliation') {
                                        $filter_type = 'end_stock';
                                        $badge_html = '<span class="bg-orange-50 text-orange-600 px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest border border-orange-100 flex items-center gap-1.5 w-fit mx-auto"><i class="fa-solid fa-clipboard-check"></i> End Stock</span>';
                                    } else {
                                        $filter_type = 'shop';
                                        $badge_html = '<span class="bg-green-50 text-green-600 px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest border border-green-100 flex items-center gap-1.5 w-fit mx-auto"><i class="fa-solid fa-cash-register"></i> POS Sale</span>';
                                    }
                                }

                                $search_text = strtolower($row['invoice_no'] . ' ' . $row['shop_name']);
                                ?>
                                <tr class="hover:bg-blue-50/40 transition-colors group inv-row" data-type="<?php echo $filter_type; ?>" data-search="<?php echo htmlspecialchars($search_text); ?>">
                                    
                                    <?php if($view == 'active'): ?>
                                    <td class="p-5 text-center align-middle">
                                        <input type="checkbox" name="invoice_ids[]" value="<?php echo $row['id']; ?>" class="inv-checkbox w-4 h-4 rounded cursor-pointer border-slate-300 text-blue-600 focus:ring-blue-500" onclick="updateBulkUI()">
                                    </td>
                                    <?php endif; ?>

                                    <td class="p-5 text-slate-400 font-mono text-sm font-bold text-center align-middle"><?php echo $sl++; ?></td>
                                    
                                    <td class="p-5 align-middle">
                                        <div class="font-black text-blue-600 font-mono text-sm tracking-wide">
                                            <?php echo $row['invoice_no']; ?>
                                            <?php if($view=='trash') echo "<span class='text-[10px] text-red-500 bg-red-50 border border-red-100 px-2 py-0.5 rounded ml-2 uppercase tracking-widest shadow-sm'>Deleted</span>"; ?>
                                        </div>
                                        <div class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-1">
                                            <i class="fa-regular fa-clock mr-1"></i> <?php echo date('d M, Y', strtotime($row['invoice_date'])); ?>
                                        </div>
                                    </td>

                                    <td class="p-5 text-center align-middle">
                                        <?php echo $badge_html; ?>
                                    </td>

                                    <td class="p-5 align-middle">
                                        <div class="font-bold text-slate-700 text-sm"><?php echo htmlspecialchars($row['shop_name']); ?></div>
                                        <?php if($filter_type == 'shop' && !empty($cust_name)): ?>
                                            <div class="text-[10px] text-slate-500 mt-1 font-medium"><i class="fa-solid fa-user-tag mr-1 text-slate-400"></i> <?php echo htmlspecialchars($cust_name); ?></div>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <td class="p-5 text-right align-middle">
                                        <div class="font-black text-slate-800 text-lg">৳ <?php echo number_format($row['final_amount']); ?></div>
                                    </td>
                                    
                                    <td class="p-5 text-center align-middle">
                                        <div class="flex justify-center gap-2 opacity-90 group-hover:opacity-100 transition-opacity">
                                            <?php if($view == 'active'): ?>
                                                <!-- Print -->
                                                <a href="print_invoice.php?id=<?php echo $row['id']; ?>" target="_blank" class="bg-white border border-slate-200 hover:bg-slate-100 text-slate-600 px-3 py-2 rounded-xl transition-all shadow-sm active:scale-90" title="Print Invoice">
                                                    <i class="fa-solid fa-print"></i>
                                                </a>
                                                <!-- Edit (Check Permission) -->
                                                <?php if(!empty($active_perms['act_edit_inv'])): ?>
                                                <a href="edit_invoice.php?id=<?php echo $row['id']; ?>" class="bg-blue-50 border border-blue-100 hover:bg-blue-600 hover:text-white text-blue-600 px-3 py-2 rounded-xl transition-all shadow-sm active:scale-90" title="Edit Invoice">
                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                </a>
                                                <?php endif; ?>
                                                <!-- Trash (Check Permission) -->
                                                <?php if(!empty($active_perms['act_del_inv'])): ?>
                                                <a href="all_invoices.php?action=trash&id=<?php echo $row['id']; ?>" onclick="return confirm('Move to Trash? This will REVERT the stock to Warehouse.')" class="bg-red-50 border border-red-100 hover:bg-red-500 hover:text-white text-red-500 px-3 py-2 rounded-xl transition-all shadow-sm active:scale-90" title="Move to Trash">
                                                    <i class="fa-solid fa-trash-arrow-up"></i>
                                                </a>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <!-- Trash View Actions (Check Permission) -->
                                                <?php if(!empty($active_perms['act_del_inv'])): ?>
                                                <!-- Restore -->
                                                <a href="all_invoices.php?action=restore&id=<?php echo $row['id']; ?>" class="bg-green-50 border border-green-200 hover:bg-green-500 hover:text-white text-green-700 px-4 py-2 rounded-xl transition-all font-bold text-xs flex items-center gap-1.5 shadow-sm active:scale-95" title="Restore Invoice">
                                                    <i class="fa-solid fa-rotate-left"></i> Restore
                                                </a>
                                                <!-- Permanent Delete -->
                                                <a href="all_invoices.php?action=delete&id=<?php echo $row['id']; ?>" onclick="return confirm('Delete Permanently? This cannot be undone!')" class="bg-red-600 hover:bg-red-700 text-white px-4 py-2 rounded-xl transition-all font-bold text-xs flex items-center gap-1.5 shadow-sm active:scale-95" title="Delete Forever">
                                                    <i class="fa-solid fa-ban"></i> Delete
                                                </a>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php
                            }
                        } else {
                        ?>
                            <tr id="emptyDbRow"><td colspan="<?php echo ($view=='active')?7:6; ?>" class="p-16 text-center text-slate-400 font-medium">
                                <div class="bg-slate-50 w-20 h-20 rounded-full flex items-center justify-center mx-auto mb-4"><i class="fa-solid fa-file-invoice-dollar text-3xl opacity-50"></i></div>
                                <span class="text-lg">No invoices found in <?php echo ucfirst($view); ?>.</span>
                            </td></tr>
                        <?php } ?>
                        
                        <!-- JS Empty State Row (Hidden by default) -->
                        <tr id="noResultsRow" class="hidden">
                            <td colspan="<?php echo ($view=='active')?7:6; ?>" class="p-16 text-center text-slate-400 font-medium">
                                <div class="bg-slate-50 w-20 h-20 rounded-full flex items-center justify-center mx-auto mb-4"><i class="fa-solid fa-magnifying-glass text-3xl opacity-50"></i></div>
                                <span class="text-lg">No matching invoices found</span>
                                <p class="text-sm mt-1">Try adjusting your search or filters.</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Bulk Print Bar (For Active View) -->
        <?php if($view == 'active'): ?>
        <div id="bulkActions" class="hidden fixed bottom-6 right-6 bg-slate-900 text-white p-4 px-6 rounded-2xl shadow-2xl flex items-center gap-5 z-50 animate-fade-in-up border border-slate-700">
            <div class="flex items-center gap-3 border-r border-slate-700 pr-5">
                <div class="bg-blue-500 w-8 h-8 rounded-full flex items-center justify-center font-black shadow-inner" id="selectedCount">0</div>
                <span class="font-bold text-sm tracking-wide uppercase text-slate-300">Selected</span>
            </div>
            <button onclick="printSelected()" class="bg-white text-blue-600 px-5 py-2.5 rounded-xl font-black text-sm hover:bg-blue-50 transition-all shadow-md active:scale-95 flex items-center gap-2">
                <i class="fa-solid fa-print"></i> Print Batch
            </button>
        </div>
        <?php endif; ?>

    </main>

    <!-- FILTER & SEARCH JS -->
    <script>
        let currentFilter = 'all';

        function filterInvoices(type) {
            currentFilter = type;
            
            // Update button styles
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
            const rows = document.querySelectorAll('.inv-row');
            let visibleCount = 0;

            rows.forEach(row => {
                const type = row.getAttribute('data-type');
                const searchData = row.getAttribute('data-search');
                
                let typeMatch = (currentFilter === 'all') || (type === currentFilter);
                let textMatch = searchData.includes(query);

                if (typeMatch && textMatch) {
                    row.classList.remove('hide-row');
                    visibleCount++;
                } else {
                    row.classList.add('hide-row');
                }
            });

            const noResultsRow = document.getElementById('noResultsRow');
            const emptyDbRow = document.getElementById('emptyDbRow');
            
            if(emptyDbRow) return; 
            
            if (visibleCount === 0) {
                noResultsRow.classList.remove('hidden');
            } else {
                noResultsRow.classList.add('hidden');
            }
        }

        // Checkbox Logic
        function toggleAll(source) {
            checkboxes = document.querySelectorAll('.inv-checkbox');
            for(var i=0, n=checkboxes.length;i<n;i++) {
                // Only toggle if row is visible
                if(!checkboxes[i].closest('tr').classList.contains('hide-row')) {
                    checkboxes[i].checked = source.checked;
                }
            }
            updateBulkUI();
        }

        function updateBulkUI() {
            const checkedBoxes = document.querySelectorAll('.inv-checkbox:checked');
            const count = checkedBoxes.length;
            const bulkBar = document.getElementById('bulkActions');
            if(bulkBar) {
                document.getElementById('selectedCount').innerText = count;
                if (count > 0) bulkBar.classList.remove('hidden');
                else bulkBar.classList.add('hidden');
            }
        }

        function printSelected() {
            const checkedBoxes = document.querySelectorAll('.inv-checkbox:checked');
            if (checkedBoxes.length === 0) return;
            let ids = [];
            checkedBoxes.forEach((cb) => ids.push(cb.value));
            const url = 'print_bulk.php?ids=' + ids.join(',');
            window.open(url, '_blank');
        }
    </script>
</body>
</html>