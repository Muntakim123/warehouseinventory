<?php
session_start();
include 'db.php';
mysqli_report(MYSQLI_REPORT_OFF);

// 🔥 STRICT PERMISSION CHECK 🔥
$active_perms = $_SESSION['perms'] ?? [];
if (!isset($_SESSION['user_id']) || empty($active_perms['menu_invoice'])) {
    header("Location: login.php");
    exit();
}

$message = "";

// === 🛠️ AUTO-HEAL: Ensure required columns exist ===
$check_inv_type = $conn->query("SHOW COLUMNS FROM invoices LIKE 'invoice_type'");
if ($check_inv_type && $check_inv_type->num_rows == 0) {
    $conn->query("ALTER TABLE invoices ADD COLUMN invoice_type ENUM('wholesale', 'retail') DEFAULT 'wholesale' AFTER invoice_no");
}

// ==========================================
// 🛒 HANDLE INVOICE SUBMISSION
// ==========================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['create_invoice'])) {
    $shop_id = intval($_POST['shop_id']);
    $p_ids = $_POST['p_id'] ?? [];
    $p_qtys = $_POST['p_qty'] ?? [];
    
    // Receive Custom Margin, Commission & Extra Discount
    $custom_margin = isset($_POST['custom_margin']) ? floatval($_POST['custom_margin']) : 0;
    $commission_percent = isset($_POST['commission_percent']) ? floatval($_POST['commission_percent']) : 0;
    $extra_discount = isset($_POST['extra_discount']) ? floatval($_POST['extra_discount']) : 0;

    if ($shop_id > 0 && count($p_ids) > 0) {
        $conn->begin_transaction();
        try {
            // 🔥 Update the shop's margin in the database 
            $conn->query("UPDATE users SET margin_percent = $custom_margin WHERE id = $shop_id");

            // SEQUENTIAL INVOICE GENERATOR (SS120326-000)
            $prefix = "SS120326-";
            $seq_q = $conn->query("SELECT invoice_no FROM invoices WHERE invoice_no LIKE '$prefix%' ORDER BY id DESC LIMIT 1");
            if ($seq_q && $seq_q->num_rows > 0) {
                $last_inv = $seq_q->fetch_assoc()['invoice_no'];
                $parts = explode('-', $last_inv);
                $last_seq = intval(end($parts));
                $next_seq = $last_seq + 1;
            } else {
                $next_seq = 0; // Starts from 000
            }
            $inv_no = $prefix . str_pad($next_seq, 3, "0", STR_PAD_LEFT);
            $date = date('Y-m-d H:i:s');
            
            // 1. Create Invoice Header
            $stmt_inv = $conn->prepare("INSERT INTO invoices (invoice_no, shop_id, invoice_date, total_mrp, discount_amount, final_amount, invoice_type) VALUES (?, ?, ?, 0, 0, 0, 'wholesale')");
            $stmt_inv->bind_param("sis", $inv_no, $shop_id, $date);
            $stmt_inv->execute();
            $inv_id = $conn->insert_id;

            $total_mrp = 0;
            $stmt_item = $conn->prepare("INSERT INTO invoice_items (invoice_id, product_id, quantity, unit_mrp, subtotal) VALUES (?, ?, ?, ?, ?)");
            
            for ($i = 0; $i < count($p_ids); $i++) {
                $pid = intval($p_ids[$i]);
                $qty = intval($p_qtys[$i]);
                
                if ($qty <= 0) continue;

                // Check Warehouse Stock
                $prod = $conn->query("SELECT sell_price, stock_quantity, name FROM products WHERE id = $pid")->fetch_assoc();
                if ($qty > $prod['stock_quantity']) {
                    throw new Exception("Not enough stock for {$prod['name']}. Available: {$prod['stock_quantity']}");
                }
                
                $mrp = floatval($prod['sell_price']);
                $sub_mrp = $qty * $mrp;
                $total_mrp += $sub_mrp;
                
                // 2. Deduct from Warehouse
                $conn->query("UPDATE products SET stock_quantity = stock_quantity - $qty WHERE id = $pid");
                
                // 3. Add to Shop Stock
                $check_stock = $conn->query("SELECT id FROM shop_stocks WHERE shop_id = $shop_id AND product_id = $pid");
                if ($check_stock && $check_stock->num_rows > 0) {
                    $conn->query("UPDATE shop_stocks SET quantity = quantity + $qty WHERE shop_id = $shop_id AND product_id = $pid");
                } else {
                    $conn->query("INSERT INTO shop_stocks (shop_id, product_id, quantity) VALUES ($shop_id, $pid, $qty)");
                }
                
                // 4. Add Invoice Item
                $stmt_item->bind_param("iiidd", $inv_id, $pid, $qty, $mrp, $sub_mrp);
                $stmt_item->execute();
            }

            // 5. Calculate Final Values using Margin + Commission + Extra Flat Discount
            $margin_amount = ($total_mrp * $custom_margin) / 100;
            $total_tp = $total_mrp - $margin_amount; // MRP theke Margin bad dile TP ber hoy
            
            $commission_amount = ($total_tp * $commission_percent) / 100; // TP er opor Commission
            
            $total_discount = $margin_amount + $commission_amount + $extra_discount; // Combines all discounts
            
            $final = $total_mrp - $total_discount; 
            
            $conn->query("UPDATE invoices SET total_mrp = $total_mrp, discount_amount = $total_discount, final_amount = $final WHERE id = $inv_id");
            
            $conn->commit();
            $message = "<div class='bg-green-100 border border-green-200 text-green-800 p-4 rounded-xl mb-6 shadow-sm flex flex-col sm:flex-row justify-between items-center gap-4 animate-fade-in-up'>
                            <div class='font-bold'><i class='fa-solid fa-circle-check mr-2 text-xl align-middle'></i> Invoice <b>$inv_no</b> created successfully! Stock updated.</div>
                            <a href='print_invoice.php?id=$inv_id' target='_blank' class='bg-green-600 hover:bg-green-700 text-white px-6 py-2.5 rounded-xl font-bold shadow-md transition-transform active:scale-95 text-center w-full sm:w-auto'><i class='fa-solid fa-print mr-2'></i> Print Invoice</a>
                        </div>";
        } catch (Exception $e) {
            $conn->rollback();
            $message = "<div class='bg-red-100 border border-red-200 text-red-700 p-4 rounded-xl mb-6 shadow-sm font-bold flex items-center gap-3 animate-fade-in-up'><i class='fa-solid fa-triangle-exclamation text-xl'></i> " . $e->getMessage() . "</div>";
        }
    } else {
        $message = "<div class='bg-yellow-100 border border-yellow-200 text-yellow-700 p-4 rounded-xl mb-6 shadow-sm font-bold'><i class='fa-solid fa-circle-exclamation mr-2'></i> Please select a shop and add products.</div>";
    }
}

// ==========================================
// 📊 FETCH DATA FOR UI
// ==========================================
// 1. Fetch Shops
$shops = [];
$shop_q = $conn->query("SELECT id, shop_name, full_name, margin_percent, role FROM users WHERE role IN ('shop', 'retail') ORDER BY shop_name ASC");
if ($shop_q) {
    while($s = $shop_q->fetch_assoc()) $shops[] = $s;
}

// 2. Fetch Warehouse Products
$has_img = ($conn->query("SHOW COLUMNS FROM products LIKE 'image'")->num_rows > 0);
$img_col = $has_img ? "IFNULL(image, 'default.png') as image" : "'default.png' as image";

$products = [];
// 🔥 FIX: Sorted products by Item Code (LP Serial) properly
$prod_q = $conn->query("SELECT id as pid, name, item_no, sell_price, stock_quantity, $img_col FROM products WHERE stock_quantity > 0 ORDER BY LENGTH(item_no) ASC, item_no ASC, name ASC");
if ($prod_q) {
    while($p = $prod_q->fetch_assoc()) $products[] = $p;
}
$products_json = json_encode($products, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Create Wholesale Invoice</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { -webkit-tap-highlight-color: transparent; }
        .animate-fade-in-up { animation: fadeInUp 0.4s ease-out forwards; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .custom-scrollbar::-webkit-scrollbar { width: 5px; height: 5px;}
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .product-card:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.2); }
        /* Disable number spin arrows cleanly */
        input[type=number]::-webkit-inner-spin-button, 
        input[type=number]::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }
        input[type=number] { -moz-appearance: textfield; }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased selection:bg-blue-200">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-3 md:p-6 pt-20 md:pt-6 min-h-screen">
        
        <!-- Header -->
        <div class="mb-5 fade-in-up flex items-center justify-between">
            <div>
                <h1 class="text-2xl md:text-3xl font-black text-slate-800 tracking-tight flex items-center gap-3">
                    <i class="fa-solid fa-file-invoice-dollar text-blue-600"></i> Create Invoice
                </h1>
                <p class="text-slate-500 mt-1 font-medium text-xs md:text-sm">Issue stock to shops and generate billing.</p>
            </div>
            <div class="hidden md:block">
                <span class="bg-blue-50 text-blue-600 px-4 py-2 rounded-xl font-bold border border-blue-100 shadow-sm text-sm"><i class="fa-regular fa-calendar mr-1"></i> <?php echo date('d M, Y'); ?></span>
            </div>
        </div>

        <?php echo $message; ?>

        <div class="flex flex-col lg:flex-row gap-5 animate-fade-in-up" style="animation-delay: 0.1s;">
            
            <!-- LEFT: PRODUCT SELECTION GRID -->
            <div class="w-full lg:w-3/5 flex flex-col gap-4">
                
                <!-- Search Bar -->
                <div class="bg-white p-2.5 md:p-3 rounded-2xl shadow-sm border border-slate-200 sticky top-16 md:top-4 z-30">
                    <div class="relative">
                        <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-slate-400 text-lg"></i>
                        <input type="text" id="productSearch" placeholder="Search product... (Press ↓)" autocomplete="off"
                               class="w-full pl-11 pr-4 py-3 md:py-3.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 font-bold text-sm md:text-base transition-all shadow-inner"
                               oninput="filterGrid()">
                    </div>
                </div>

                <!-- Product Grid -->
                <div class="bg-white p-3 md:p-4 rounded-2xl shadow-sm border border-slate-200 h-[45vh] md:h-[50vh] min-h-[400px] overflow-y-auto custom-scrollbar relative">
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2.5 md:gap-4" id="productGrid">
                        <!-- JS WILL POPULATE -->
                    </div>
                    <div id="noResults" class="hidden absolute inset-0 flex flex-col items-center justify-center text-slate-400">
                        <div class="bg-slate-50 w-20 h-20 rounded-full flex items-center justify-center mb-3"><i class="fa-solid fa-box-open text-4xl opacity-50"></i></div>
                        <span class="font-bold text-base md:text-lg text-slate-600">No products found</span>
                        <p class="text-xs md:text-sm mt-1">Warehouse stock might be empty.</p>
                    </div>
                </div>
            </div>

            <!-- RIGHT: CART & CHECKOUT -->
            <div class="w-full lg:w-2/5">
                <div class="bg-white rounded-3xl shadow-lg shadow-slate-200/50 border border-slate-200 p-4 md:p-5 min-h-[300px] flex flex-col sticky top-4">
                    
                    <form id="invoiceForm" method="post" class="flex-1 flex flex-col">
                        <input type="hidden" name="create_invoice" value="1">
                        
                        <!-- Shop Selector & Margin Block -->
                        <div class="mb-4 bg-slate-50 p-3 md:p-4 rounded-2xl border border-slate-200 shadow-inner">
                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1">Billing To (Select Shop)</label>
                            <div class="relative">
                                <select name="shop_id" id="shopSelect" required onchange="updateShopMargin()" class="w-full p-3 md:p-3.5 bg-white border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 font-bold text-slate-700 appearance-none shadow-sm cursor-pointer transition-all text-sm">
                                    <option value="" disabled selected>-- Choose BP / Retail Shop --</option>
                                    <?php foreach($shops as $s): ?>
                                        <option value="<?php echo $s['id']; ?>" data-margin="<?php echo $s['margin_percent']; ?>">
                                            <?php echo htmlspecialchars($s['shop_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <i class="fa-solid fa-chevron-down absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
                            </div>
                            
                            <!-- 🔥 TRIPLE DISCOUNT FIELDS: MARGIN %, COMMISSION % AND FLAT DISCOUNT ৳ 🔥 -->
                            <div class="grid grid-cols-3 gap-2 mt-3">
                                <!-- Margin (%) -->
                                <div class="flex flex-col justify-center bg-white p-2 rounded-xl border border-slate-200 shadow-sm text-center">
                                    <span class="text-[8px] md:text-[9px] font-bold text-slate-500 uppercase tracking-widest mb-1"><i class="fa-solid fa-percent text-orange-500 mr-1"></i> Margin</span>
                                    <input type="number" name="custom_margin" id="custom_margin" value="0" step="0.01" min="0" max="100" class="w-full p-1.5 text-center border border-slate-200 rounded-md text-orange-600 font-black text-sm md:text-base focus:outline-none focus:border-orange-500 transition-all bg-slate-50" oninput="calculateCart()">
                                </div>
                                
                                <!-- Commission (%) -->
                                <div class="flex flex-col justify-center bg-white p-2 rounded-xl border border-slate-200 shadow-sm text-center">
                                    <span class="text-[8px] md:text-[9px] font-bold text-slate-500 uppercase tracking-widest mb-1"><i class="fa-solid fa-hand-holding-dollar text-purple-500 mr-1"></i> Commission</span>
                                    <input type="number" name="commission_percent" id="commission_percent" value="0" step="0.01" min="0" max="100" class="w-full p-1.5 text-center border border-slate-200 rounded-md text-purple-600 font-black text-sm md:text-base focus:outline-none focus:border-purple-500 transition-all bg-slate-50" oninput="calculateCart()">
                                </div>

                                <!-- Extra Flat Discount (৳) -->
                                <div class="flex flex-col justify-center bg-white p-2 rounded-xl border border-slate-200 shadow-sm text-center">
                                    <span class="text-[8px] md:text-[9px] font-bold text-slate-500 uppercase tracking-widest mb-1"><i class="fa-solid fa-minus text-red-500 mr-1"></i> Extra (৳)</span>
                                    <input type="number" name="extra_discount" id="extra_discount" value="0" step="0.01" min="0" class="w-full p-1.5 text-center border border-slate-200 rounded-md text-red-600 font-black text-sm md:text-base focus:outline-none focus:border-red-500 transition-all bg-slate-50" oninput="calculateCart()">
                                </div>
                            </div>
                        </div>

                        <!-- Cart Header -->
                        <div class="flex justify-between items-center mb-3 pb-2 border-b border-slate-100 px-1">
                            <h3 class="font-bold text-slate-800 text-sm md:text-base"><i class="fa-solid fa-cart-arrow-down text-blue-500 mr-1.5"></i> Cart Items</h3>
                            <button type="button" onclick="clearCart()" class="text-[10px] bg-red-50 text-red-500 hover:bg-red-500 hover:text-white px-2.5 py-1.5 rounded-lg font-bold uppercase tracking-wider transition-colors active:scale-90"><i class="fa-solid fa-trash mr-1"></i> Clear</button>
                        </div>
                        
                        <!-- Cart Table (With +/- Buttons for Glitch Free Input) -->
                        <div class="overflow-x-auto flex-1 mb-4 max-h-[30vh] md:max-h-52 overflow-y-auto border border-slate-100 rounded-xl custom-scrollbar shadow-inner bg-slate-50/50">
                            <table class="w-full text-left text-sm whitespace-nowrap">
                                <thead class="text-slate-400 text-[9px] md:text-[10px] uppercase bg-slate-100 font-bold tracking-wider sticky top-0 z-10 shadow-sm">
                                    <tr>
                                        <th class="p-2 md:p-3 rounded-tl-xl">Item</th>
                                        <th class="w-24 md:w-28 p-2 md:p-3 text-center">Qty</th>
                                        <th class="w-16 p-2 md:p-3 text-right">Sub</th>
                                        <th class="w-8 p-2 md:p-3 text-center rounded-tr-xl"></th>
                                    </tr>
                                </thead>
                                <tbody id="cartBody" class="divide-y divide-slate-100 bg-white">
                                    <tr><td colspan='4' class='text-center text-slate-400 py-10 text-[10px] md:text-xs italic font-medium'>Cart is empty. Select from grid.</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Calculations -->
                        <div class="bg-slate-50 p-4 rounded-2xl mb-4 border border-slate-200 shadow-sm space-y-2">
                            <div class="flex justify-between items-center text-xs md:text-sm font-bold text-slate-500 tracking-wide">
                                <span>Total MRP</span>
                                <span class="text-slate-700">৳ <span id="cartTotalMrp">0.00</span></span>
                            </div>
                            <div class="flex justify-between items-center text-[10px] md:text-xs font-bold text-orange-600 border-t border-slate-200/50 pt-2">
                                <span>Margin Discount (<span id="marginValDisplay">0</span>%)</span>
                                <span>- ৳ <span id="cartMarginDiscount">0.00</span></span>
                            </div>
                            <div class="flex justify-between items-center text-[10px] md:text-xs font-bold text-purple-600 border-t border-slate-200/50 pt-2">
                                <span>Commission on TP (<span id="commValDisplay">0</span>%)</span>
                                <span>- ৳ <span id="cartCommissionDiscount">0.00</span></span>
                            </div>
                            <div class="flex justify-between items-center text-[10px] md:text-xs font-bold text-red-500 border-t border-slate-200/50 pt-2">
                                <span>Extra Flat Discount</span>
                                <span>- ৳ <span id="cartExtraDiscount">0.00</span></span>
                            </div>
                        </div>

                        <div class="bg-slate-800 text-white p-4 md:p-5 rounded-2xl mb-5 flex justify-between items-center shadow-lg relative overflow-hidden">
                            <div class="absolute -right-4 -bottom-4 text-white/5 text-6xl"><i class="fa-solid fa-receipt"></i></div>
                            <span class="text-[10px] md:text-xs font-bold uppercase tracking-widest text-slate-300 relative z-10">Net Payable</span>
                            <span class="text-2xl md:text-3xl font-black text-green-400 relative z-10">৳ <span id="cartFinal">0.00</span></span>
                        </div>

                        <button type="button" onclick="submitInvoice()" class="w-full py-4 bg-blue-600 hover:bg-blue-700 text-white font-black text-sm md:text-base rounded-2xl shadow-xl shadow-blue-500/30 active:scale-95 transition-transform flex items-center justify-center gap-2 mt-auto">
                            <i class="fa-solid fa-paper-plane text-lg"></i> Issue Invoice
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ======================================================= -->
        <!-- QTY MODAL -->
        <!-- ======================================================= -->
        <div id="qtyModal" class="fixed inset-0 z-[100] bg-black/80 backdrop-blur-sm p-4 flex items-center justify-center" style="display: none;">
            <div class="bg-white rounded-[2rem] shadow-2xl w-full max-w-xs p-6 relative z-10 animate-fade-in-up flex flex-col items-center mt-10">
                <button type="button" onclick="closeQtyModal()" class="absolute top-4 right-4 text-slate-400 hover:text-red-500 p-2 bg-slate-50 hover:bg-red-50 rounded-full transition-all w-8 h-8 flex items-center justify-center active:scale-90"><i class="fa-solid fa-xmark text-sm"></i></button>
                
                <div class="bg-white p-2 rounded-3xl shadow-lg border-4 border-white mb-4 -mt-16 relative z-20 w-24 h-24 overflow-hidden flex items-center justify-center">
                    <img id="modal_product_image" src="" alt="Product" class="max-w-full max-h-full object-cover rounded-xl">
                </div>
                
                <h3 class="font-black text-base md:text-lg text-slate-800 text-center leading-tight mb-1.5" id="modal_product_name">Product Name</h3>
                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-5 bg-blue-50 px-3 py-1 rounded-full border border-blue-100 text-blue-700 shadow-inner">Wh Stock: <span id="modal_product_stock" class="font-black">0</span></p>
                
                <div class="w-full mb-6">
                    <label id="qtyModalLabel" class="block text-center text-[10px] font-bold text-slate-400 mb-2 uppercase tracking-widest">Issue Quantity</label>
                    <input type="number" id="qty_input" value="1" min="1" inputmode="numeric" pattern="[0-9]*"
                           class="w-full py-4 text-center text-4xl md:text-5xl font-black text-blue-600 bg-slate-50 border-2 border-blue-200 rounded-2xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all shadow-inner">
                </div>
                
                <button type="button" onclick="confirmQty()" class="w-full py-4 bg-blue-600 hover:bg-blue-700 text-white rounded-2xl font-black text-base md:text-lg shadow-xl shadow-blue-500/40 active:scale-95 transition-transform flex items-center justify-center gap-2">
                    <i class="fa-solid fa-cart-plus"></i> Add to Invoice
                </button>
            </div>
        </div>

    </main>

    <script>
        const PRODUCTS = <?php echo $products_json ?: '[]'; ?>;
        let filteredList = [];
        let cart = [];
        let activeItem = null;
        let activeIndex = -1;

        document.addEventListener('DOMContentLoaded', () => {
            renderGrid(PRODUCTS);
        });

        // === SHOP SELECTION & MARGIN ===
        function updateShopMargin() {
            const select = document.getElementById('shopSelect');
            if(select.value === "") return;
            const selectedOpt = select.options[select.selectedIndex];
            let dbMargin = parseFloat(selectedOpt.getAttribute('data-margin')) || 0;
            
            document.getElementById('custom_margin').value = dbMargin;
            calculateCart();
        }

        // === GRID LOGIC ===
        function renderGrid(list) {
            const grid = document.getElementById('productGrid');
            const noRes = document.getElementById('noResults');
            filteredList = list;
            grid.innerHTML = '';
            
            if(list.length === 0) {
                grid.classList.add('hidden');
                noRes.classList.remove('hidden');
                return;
            }
            grid.classList.remove('hidden');
            noRes.classList.add('hidden');

            list.forEach((item, index) => {
                const inCart = cart.find(i => i.pid === item.pid);
                const borderClass = inCart ? 'border-blue-500 bg-blue-50/30 shadow-md ring-2 ring-blue-500/20' : 'border-slate-100 bg-white hover:border-blue-300 hover:shadow-md';
                const imgPath = `uploads/products/${item.image}`;
                
                let shortName = item.name.length > 22 ? item.name.substring(0, 20) + '..' : item.name;

                const div = document.createElement('div');
                div.className = `product-card border-2 rounded-2xl p-2.5 flex flex-col items-center text-center cursor-pointer transition-all active:scale-95 ${borderClass}`;
                div.setAttribute('tabindex', '0');
                div.dataset.index = index;
                div.onclick = () => openModal(item, index);
                div.onkeydown = (e) => handleKey(e, item, index);

                div.innerHTML = `
                    ${inCart ? `<div class="absolute top-2 right-2 bg-blue-600 text-white rounded-full w-5 h-5 flex items-center justify-center text-[10px] font-black shadow-lg z-10">${inCart.qty}</div>` : ''}
                    <div class="relative w-12 h-12 md:w-16 md:h-16 mb-2 shrink-0 flex items-center justify-center">
                        <img src="${imgPath}" onerror="this.src='https://via.placeholder.com/150?text=No+Img'" class="max-w-full max-h-full object-cover rounded-xl shadow-sm border border-slate-100">
                    </div>
                    <h4 class="font-bold text-[10px] md:text-xs text-slate-800 leading-tight h-7 md:h-8 overflow-hidden px-1">${shortName}</h4>
                    <div class="mt-auto bg-slate-50 border border-slate-100 text-slate-500 text-[9px] font-bold px-1.5 py-1 rounded w-full flex justify-between uppercase tracking-wider shadow-inner mt-1">
                        <span>৳${parseFloat(item.sell_price).toFixed(0)}</span> <span class="text-blue-600">W: ${item.stock_quantity}</span>
                    </div>
                `;
                grid.appendChild(div);
            });
        }

        function filterGrid() {
            const q = document.getElementById('productSearch').value.toLowerCase();
            const res = PRODUCTS.filter(i => i.name.toLowerCase().includes(q) || (i.item_no && i.item_no.toLowerCase().includes(q)));
            renderGrid(res);
        }

        function handleKey(e, item, index) {
            let cols = window.innerWidth >= 1024 ? 5 : (window.innerWidth >= 768 ? 4 : (window.innerWidth >= 640 ? 3 : 2));
            if (e.key === 'ArrowRight') { e.preventDefault(); focusIdx(index + 1); }
            else if (e.key === 'ArrowLeft') { e.preventDefault(); focusIdx(index - 1); }
            else if (e.key === 'ArrowDown') { e.preventDefault(); focusIdx(index + cols); }
            else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if(index - cols >= 0) focusIdx(index - cols);
                else document.getElementById('productSearch').focus();
            }
            else if (e.key === 'Enter') { e.preventDefault(); openModal(item, index); }
        }

        function focusIdx(i) {
            if(i >= 0 && i < filteredList.length) {
                const c = document.querySelector(`.product-card[data-index="${i}"]`);
                if(c) { c.focus(); c.scrollIntoView({behavior: "smooth", block: "center"}); }
            }
        }

        // === MODAL LOGIC ===
        function openModal(item, index) {
            activeItem = item;
            activeIndex = index;
            document.getElementById('modal_product_name').innerText = item.name;
            document.getElementById('modal_product_stock').innerText = item.stock_quantity;
            document.getElementById('modal_product_image').src = `uploads/products/${item.image}`;
            
            const inp = document.getElementById('qty_input');
            const exist = cart.find(c => c.pid === item.pid);
            inp.value = exist ? exist.qty : 1;
            
            document.getElementById('qtyModal').style.display = 'flex';
            document.body.style.overflow = 'hidden'; 
            setTimeout(() => { inp.focus(); inp.select(); }, 50);
        }

        function closeModal(nextIdx = -1) {
            document.getElementById('qtyModal').style.display = 'none';
            document.body.style.overflow = '';
            activeItem = null;
            if(nextIdx !== -1 && nextIdx < filteredList.length) setTimeout(()=> focusIdx(nextIdx), 50);
            else {
                let search = document.getElementById('productSearch');
                if(search) search.focus();
            }
        }

        function confirmQty() {
            let q = parseInt(document.getElementById('qty_input').value);
            if(isNaN(q) || q < 1) q = 1;
            
            if(activeItem) {
                let max = parseInt(activeItem.stock_quantity);
                if(q > max) { alert(`Max warehouse stock is ${max}`); q = max; }
                
                const exist = cart.find(c => c.pid === activeItem.pid);
                if(exist) exist.qty = q;
                else cart.push({pid: activeItem.pid, name: activeItem.name, price: parseFloat(activeItem.sell_price), max: max, qty: q});
                
                renderGrid(filteredList);
                renderCartTable();
                closeModal(activeIndex + 1); 
            }
        }

        document.getElementById('qty_input').addEventListener('keydown', e => { if(e.key === 'Enter'){ e.preventDefault(); confirmQty(); } });

        // 🔥 FIX: Modal closing on ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeQtyModal();
            }
        });

        // === 🚀 GLITCH-FREE CART LOGIC ===
        function renderCartTable() {
            const tbody = document.getElementById('cartBody');
            tbody.innerHTML = '';
            
            if(cart.length === 0) {
                tbody.innerHTML = "<tr><td colspan='4' class='text-center text-slate-400 py-10 text-[10px] md:text-xs italic font-medium'>Cart is empty. Select from grid.</td></tr>";
            } else {
                cart.forEach((c, i) => {
                    let sub = c.price * c.qty;
                    let shortName = c.name.length > 20 ? c.name.substring(0, 18) + '..' : c.name;
                    tbody.innerHTML += `
                        <tr class="hover:bg-slate-50 transition-colors border-b border-slate-50">
                            <td class="p-2 py-2.5 rounded-l-lg">
                                <div class="font-bold text-slate-800 text-[10px] md:text-[11px] leading-tight whitespace-normal">${shortName}</div>
                                <div class="text-[9px] text-slate-400 font-mono mt-0.5">৳${parseFloat(c.price).toFixed(0)}</div>
                                <input type="hidden" name="p_id[]" value="${c.pid}">
                                <input type="hidden" name="p_price[]" value="${c.price}">
                            </td>
                            <td class="p-2 text-center w-24 md:w-28">
                                <div class="flex items-center justify-between bg-slate-100 rounded-lg p-0.5 border border-slate-200 shadow-inner w-[85px] mx-auto">
                                    <button type="button" onclick="changeQty(${i}, -1)" class="w-6 h-6 flex items-center justify-center bg-white rounded text-slate-500 hover:text-red-500 shadow-sm active:scale-90 transition-transform"><i class="fa-solid fa-minus text-[10px]"></i></button>
                                    <input type="number" inputmode="numeric" name="p_qty[]" value="${c.qty}" onchange="directQtyChange(${i}, this.value)" class="w-8 text-center font-bold text-blue-600 bg-transparent outline-none text-xs" min="1" max="${c.max}">
                                    <button type="button" onclick="changeQty(${i}, 1)" class="w-6 h-6 flex items-center justify-center bg-white rounded text-slate-500 hover:text-green-500 shadow-sm active:scale-90 transition-transform"><i class="fa-solid fa-plus text-[10px]"></i></button>
                                </div>
                            </td>
                            <td class="p-2 text-right font-black text-slate-600 text-[11px] w-16 md:w-20" id="subtotal-${i}">৳${sub.toFixed(0)}</td>
                            <td class="p-2 text-center w-8 md:w-10 rounded-r-lg">
                                <button type="button" onclick="remCart(${i})" class="text-red-400 p-1.5 hover:bg-red-50 hover:text-red-600 rounded-lg active:scale-90 transition-all"><i class="fa-solid fa-trash text-[10px] md:text-xs"></i></button>
                            </td>
                        </tr>
                    `;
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
            renderGrid(filteredList);
        }

        function directQtyChange(idx, val) {
            let q = parseInt(val);
            if(isNaN(q) || q < 1) q = 1;
            if(q > cart[idx].max) { alert(`Max stock: ${cart[idx].max}`); q = cart[idx].max; }
            cart[idx].qty = q;
            renderCartTable();
            renderGrid(filteredList);
        }

        function remCart(idx) {
            cart.splice(idx, 1);
            renderGrid(filteredList);
            renderCartTable();
        }

        function clearCart() {
            if(confirm("Clear the entire invoice cart?")) {
                cart = [];
                renderGrid(filteredList);
                renderCartTable();
            }
        }

        function calculateCart() {
            let totalMrp = 0;
            cart.forEach(c => { totalMrp += (c.qty * c.price); });
            
            // Read Custom Editable Margin, Commission & Extra Discount
            let currentMargin = parseFloat(document.getElementById('custom_margin').value) || 0;
            let currentCommission = parseFloat(document.getElementById('commission_percent').value) || 0;
            let extraDisc = parseFloat(document.getElementById('extra_discount').value) || 0;
            
            // Calc
            let marginDisc = (totalMrp * currentMargin) / 100;
            let tpValue = totalMrp - marginDisc; // Get TP Value
            
            let commDisc = (tpValue * currentCommission) / 100; // Commission applied to TP
            
            let totalDisc = marginDisc + commDisc + extraDisc; // Total discount logic
            let final = totalMrp - totalDisc;

            // Updates View
            document.getElementById('cartTotalMrp').innerText = totalMrp.toFixed(2);
            
            document.getElementById('marginValDisplay').innerText = currentMargin;
            document.getElementById('cartMarginDiscount').innerText = marginDisc.toFixed(2);
            
            document.getElementById('commValDisplay').innerText = currentCommission;
            document.getElementById('cartCommissionDiscount').innerText = commDisc.toFixed(2);
            
            document.getElementById('cartExtraDiscount').innerText = extraDisc.toFixed(2);
            document.getElementById('cartFinal').innerText = final.toFixed(2);
        }

        function submitInvoice() {
            const shopSelect = document.getElementById('shopSelect').value;
            if(!shopSelect) { alert("Please select a Shop first!"); return; }
            if(cart.length === 0) { alert("Please add products to the invoice!"); return; }
            
            if(confirm("Issue this Invoice? Stock will be deducted from warehouse and sent to the shop.")) {
                const btn = event.currentTarget;
                btn.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin text-lg"></i> Processing...';
                btn.disabled = true;
                document.getElementById('invoiceForm').submit();
            }
        }
    </script>
</body>
</html>