<?php
session_start();
include 'db.php';
mysqli_report(MYSQLI_REPORT_OFF);

// 🔥 STRICT PERMISSION CHECK 🔥
$active_perms = $_SESSION['perms'] ?? [];
if (!isset($_SESSION['user_id']) || empty($active_perms['menu_return'])) {
    header("Location: login.php");
    exit();
}

$message = "";

// =================================================================
// 🛠️ AUTO-HEAL: UPGRADE RETURNS TABLE FOR DAMAGE TRACKING
// =================================================================
$conn->query("CREATE TABLE IF NOT EXISTS returns (
    id INT AUTO_INCREMENT PRIMARY KEY,
    return_no VARCHAR(20) NULL,
    shop_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    condition_status ENUM('good', 'damaged') DEFAULT 'good',
    return_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reason TEXT NULL
)");

$check_cond = $conn->query("SHOW COLUMNS FROM returns LIKE 'condition_status'");
if ($check_cond && $check_cond->num_rows == 0) {
    $conn->query("ALTER TABLE returns ADD COLUMN condition_status ENUM('good', 'damaged') DEFAULT 'good' AFTER quantity");
    $conn->query("ALTER TABLE returns ADD COLUMN return_no VARCHAR(20) NULL AFTER id");
    $conn->query("ALTER TABLE returns ADD COLUMN reason TEXT NULL");
}

$check_dmg = $conn->query("SHOW COLUMNS FROM products LIKE 'damaged_stock'");
if ($check_dmg && $check_dmg->num_rows == 0) {
    $conn->query("ALTER TABLE products ADD COLUMN damaged_stock INT DEFAULT 0 AFTER stock_quantity");
}

// ==========================================
// 🛒 HANDLE RETURN SUBMISSION
// ==========================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['process_return'])) {
    $shop_id = intval($_POST['shop_id']);
    $p_ids = $_POST['p_id'] ?? [];
    $p_qtys = $_POST['p_qty'] ?? [];
    $p_dmgs = $_POST['p_dmg'] ?? []; // 🔥 NEW: Damage array
    $note = $conn->real_escape_string($_POST['note'] ?? '');

    if ($shop_id > 0 && count($p_ids) > 0) {
        $conn->begin_transaction();
        try {
            $total_returned = 0;
            $return_no = "RET-" . date('Ymd') . "-" . rand(100, 999);
            
            $stmt_return = $conn->prepare("INSERT INTO returns (return_no, shop_id, product_id, quantity, condition_status, reason) VALUES (?, ?, ?, ?, ?, ?)");
            
            for ($i = 0; $i < count($p_ids); $i++) {
                $pid = intval($p_ids[$i]);
                $total_qty = intval($p_qtys[$i]);
                $dmg_qty = intval($p_dmgs[$i]);
                
                if ($total_qty <= 0) continue;
                if ($dmg_qty > $total_qty) $dmg_qty = $total_qty; // Failsafe
                
                $good_qty = $total_qty - $dmg_qty;

                // 1. Check Shop Stock
                $check_stock = $conn->query("SELECT quantity FROM shop_stocks WHERE shop_id = $shop_id AND product_id = $pid")->fetch_assoc();
                if (!$check_stock || $check_stock['quantity'] < $total_qty) {
                    throw new Exception("Invalid return quantity! Shop does not have enough stock for Product ID: $pid");
                }
                
                // 2. Deduct Total from Shop
                $conn->query("UPDATE shop_stocks SET quantity = quantity - $total_qty WHERE shop_id = $shop_id AND product_id = $pid");
                
                // 3. Add GOOD to Warehouse Main Stock
                if ($good_qty > 0) {
                    $conn->query("UPDATE products SET stock_quantity = stock_quantity + $good_qty WHERE id = $pid");
                    $cond = 'good';
                    $stmt_return->bind_param("siiiss", $return_no, $shop_id, $pid, $good_qty, $cond, $note);
                    $stmt_return->execute();
                }
                
                // 4. Add DAMAGE to Warehouse Damaged Stock
                if ($dmg_qty > 0) {
                    $conn->query("UPDATE products SET damaged_stock = damaged_stock + $dmg_qty WHERE id = $pid");
                    $cond = 'damaged';
                    $stmt_return->bind_param("siiiss", $return_no, $shop_id, $pid, $dmg_qty, $cond, $note);
                    $stmt_return->execute();
                }
                
                $total_returned += $total_qty;
            }

            $conn->commit();
            $message = "<div class='bg-green-100 border border-green-200 text-green-800 p-4 rounded-xl mb-6 shadow-sm flex flex-col sm:flex-row justify-between items-center gap-4 animate-fade-in-up'>
                            <div class='font-bold'><i class='fa-solid fa-circle-check mr-2 text-xl align-middle'></i> Successfully processed <b>$total_returned</b> returned items!</div>
                            <a href='print_return.php?ref=$return_no' target='_blank' class='bg-orange-600 hover:bg-orange-700 text-white px-6 py-2.5 rounded-xl font-bold shadow-md transition-transform active:scale-95'><i class='fa-solid fa-print mr-2'></i> Print Challan</a>
                        </div>";
        } catch (Exception $e) {
            $conn->rollback();
            $message = "<div class='bg-red-100 border border-red-200 text-red-700 p-4 rounded-xl mb-6 shadow-sm font-bold flex items-center gap-3 animate-fade-in-up'><i class='fa-solid fa-triangle-exclamation text-xl'></i> " . $e->getMessage() . "</div>";
        }
    } else {
        $message = "<div class='bg-yellow-100 border border-yellow-200 text-yellow-700 p-4 rounded-xl mb-6 shadow-sm font-bold'><i class='fa-solid fa-circle-exclamation'></i> Please add products to the return cart.</div>";
    }
}

// ==========================================
// 📊 FETCH DATA FOR UI
// ==========================================
// 1. Fetch Shops
$shops = [];
$shop_q = $conn->query("SELECT id, shop_name, full_name, role FROM users WHERE role IN ('shop', 'retail') ORDER BY shop_name ASC");
if ($shop_q) {
    while($s = $shop_q->fetch_assoc()) $shops[] = $s;
}

// 2. Determine Selected Shop
$selected_shop_id = isset($_GET['shop_id']) ? intval($_GET['shop_id']) : 0;
$selected_shop_name = "Select a Shop";

// 3. Fetch Selected Shop's Products
$products = [];
if ($selected_shop_id > 0) {
    foreach($shops as $s) {
        if($s['id'] == $selected_shop_id) { $selected_shop_name = $s['shop_name']; break; }
    }
    
    $has_img = ($conn->query("SHOW COLUMNS FROM products LIKE 'image'")->num_rows > 0);
    $img_col = $has_img ? "IFNULL(p.image, 'default.png') as image" : "'default.png' as image";

    $prod_q = $conn->query("
        SELECT p.id as pid, p.name, p.item_no, p.sell_price, ss.quantity as stock_quantity, $img_col 
        FROM shop_stocks ss
        JOIN products p ON ss.product_id = p.id 
        WHERE ss.shop_id = $selected_shop_id AND ss.quantity > 0 
        ORDER BY p.name ASC
    ");
    
    if ($prod_q) {
        while($p = $prod_q->fetch_assoc()) $products[] = $p;
    }
}
$products_json = json_encode($products, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Return Items</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .animate-fade-in-up { animation: fadeInUp 0.4s ease-out forwards; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px;}
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .product-card:focus { outline: none; border-color: #f97316; box-shadow: 0 0 0 4px rgba(249, 115, 22, 0.2); }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased selection:bg-orange-200">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-4 md:p-6 pt-24 md:pt-6 min-h-screen">
        
        <!-- Header -->
        <div class="mb-6 fade-in-up flex items-center justify-between">
            <div>
                <h1 class="text-3xl font-black text-slate-800 tracking-tight flex items-center gap-3">
                    <i class="fa-solid fa-rotate-left text-orange-500"></i> Return Items
                </h1>
                <p class="text-slate-500 mt-1 font-medium text-sm">Take back products from shop and add to warehouse.</p>
            </div>
            <div class="hidden md:block">
                <span class="bg-orange-50 text-orange-600 px-4 py-2 rounded-xl font-bold border border-orange-100 shadow-sm text-sm"><i class="fa-regular fa-calendar mr-1"></i> <?php echo date('d M, Y'); ?></span>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- SHOP SELECTOR -->
        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 mb-6 animate-fade-in-up">
            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1"><i class="fa-solid fa-store text-blue-500 mr-1"></i> Select Shop to Return From</label>
            <div class="relative max-w-lg">
                <select id="shopSelector" onchange="window.location.href='return.php?shop_id='+this.value;" class="w-full p-4 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-orange-500 focus:ring-2 focus:ring-orange-500/20 font-black text-lg text-slate-700 appearance-none shadow-inner cursor-pointer transition-all">
                    <option value="0">-- Choose a Shop --</option>
                    <?php foreach($shops as $s): ?>
                        <option value="<?php echo $s['id']; ?>" <?php if($selected_shop_id == $s['id']) echo 'selected'; ?>>
                            <?php echo htmlspecialchars($s['shop_name']); ?> (<?php echo htmlspecialchars($s['full_name']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <i class="fa-solid fa-chevron-down absolute right-5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
            </div>
        </div>

        <?php if ($selected_shop_id > 0): ?>
        <div class="flex flex-col lg:flex-row gap-6 animate-fade-in-up" style="animation-delay: 0.1s;">
            
            <!-- LEFT: PRODUCT SELECTION GRID (Shows Shop's Stock) -->
            <div class="w-full lg:w-3/5 flex flex-col gap-4">
                
                <!-- Search Bar -->
                <div class="bg-white p-3 rounded-2xl shadow-sm border border-slate-200 sticky top-20 md:top-4 z-30">
                    <div class="relative">
                        <i class="fa-solid fa-magnifying-glass absolute left-5 top-1/2 -translate-y-1/2 text-slate-400 text-lg"></i>
                        <input type="text" id="productSearch" placeholder="Search product in <?php echo addslashes($selected_shop_name); ?>... (Press ↓)" autocomplete="off"
                               class="w-full pl-12 pr-4 py-3.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-orange-500 font-bold text-sm md:text-base transition-all shadow-inner"
                               oninput="filterGrid()">
                    </div>
                </div>

                <!-- Product Grid -->
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 h-[50vh] min-h-[400px] overflow-y-auto custom-scrollbar relative">
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3 md:gap-4" id="productGrid">
                        <!-- JS WILL POPULATE -->
                    </div>
                    <div id="noResults" class="hidden absolute inset-0 flex flex-col items-center justify-center text-slate-400">
                        <div class="bg-slate-50 w-24 h-24 rounded-full flex items-center justify-center mb-4"><i class="fa-solid fa-box-open text-5xl opacity-50"></i></div>
                        <span class="font-bold text-lg text-slate-600">No products found</span>
                        <p class="text-sm mt-1">This shop has no stock of this item.</p>
                    </div>
                </div>
            </div>

            <!-- RIGHT: RETURN CART & SUBMIT -->
            <div class="w-full lg:w-2/5">
                <div class="bg-white rounded-3xl shadow-lg shadow-slate-200/50 border border-slate-200 p-5 md:p-6 min-h-[300px] flex flex-col sticky top-4">
                    
                    <form id="returnForm" method="post" class="flex-1 flex flex-col">
                        <input type="hidden" name="process_return" value="1">
                        <input type="hidden" name="shop_id" value="<?php echo $selected_shop_id; ?>">
                        
                        <div class="flex justify-between items-center mb-4 pb-3 border-b border-slate-100">
                            <h3 class="font-bold text-slate-800 text-base"><i class="fa-solid fa-box-archive text-orange-500 mr-1.5"></i> Return Cart</h3>
                            <button type="button" onclick="clearCart()" class="text-[10px] bg-red-50 text-red-500 hover:bg-red-500 hover:text-white px-2.5 py-1.5 rounded-lg font-bold uppercase tracking-wider transition-colors"><i class="fa-solid fa-trash mr-1"></i> Clear</button>
                        </div>
                        
                        <div class="overflow-x-auto flex-1 mb-5 max-h-60 overflow-y-auto border border-slate-100 rounded-xl custom-scrollbar shadow-inner">
                            <table class="w-full text-left text-sm whitespace-nowrap">
                                <thead class="text-slate-400 text-[10px] uppercase bg-slate-50 font-bold tracking-wider sticky top-0 z-10">
                                    <tr>
                                        <th class="p-3 rounded-tl-xl">Product</th>
                                        <th class="w-20 p-3 text-center">Rtn Qty</th>
                                        <th class="w-20 p-3 text-center text-red-500">Damage</th>
                                        <th class="w-8 p-3 text-center rounded-tr-xl"></th>
                                    </tr>
                                </thead>
                                <tbody id="cartBody" class="divide-y divide-slate-50">
                                    <tr><td colspan='4' class='text-center text-slate-400 py-10 text-xs italic font-medium'>Cart is empty. Select from grid.</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Note / Remarks -->
                        <div class="mb-5">
                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1">Return Note / Reason (Optional)</label>
                            <input type="text" name="note" class="w-full p-3.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-orange-500 focus:ring-2 focus:ring-orange-500/20 text-sm shadow-inner transition-all" placeholder="e.g. Expired, Stock Adjust...">
                        </div>

                        <div class="bg-orange-50 text-orange-800 p-5 rounded-2xl mb-5 flex justify-between items-center shadow-inner border border-orange-100">
                            <span class="text-xs font-bold uppercase tracking-widest text-orange-600/80">Total Items</span>
                            <span class="text-3xl font-black"><span id="cartCount">0</span></span>
                        </div>

                        <button type="button" onclick="submitReturn()" class="w-full py-4 bg-orange-500 hover:bg-orange-600 text-white font-black text-sm rounded-2xl shadow-xl shadow-orange-500/30 active:scale-95 transition-all flex items-center justify-center gap-2 hover:-translate-y-1 mt-auto">
                            <i class="fa-solid fa-arrow-right-arrow-left text-lg"></i> Process Return
                        </button>
                    </form>
                </div>
            </div>
        </div>
        <?php else: ?>
            <!-- IF NO SHOP IS SELECTED -->
            <div class="bg-white border border-slate-200 rounded-3xl p-16 text-center shadow-sm animate-fade-in-up flex flex-col items-center">
                <div class="w-24 h-24 bg-slate-50 rounded-full flex items-center justify-center mb-4"><i class="fa-solid fa-store text-5xl text-slate-300"></i></div>
                <h3 class="text-xl font-bold text-slate-700 mb-2">Select a Shop</h3>
                <p class="text-slate-500 text-sm max-w-sm">Please select a shop from the dropdown above to view their current inventory and process returns.</p>
            </div>
        <?php endif; ?>

        <!-- ======================================================= -->
        <!-- QTY MODAL -->
        <!-- ======================================================= -->
        <div id="qtyModal" class="fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm p-4 flex items-center justify-center" style="display: none;">
            <div class="bg-white rounded-3xl shadow-2xl w-full max-w-xs p-6 relative z-10 animate-fade-in-up flex flex-col items-center">
                <button type="button" onclick="closeQtyModal()" class="absolute top-4 right-4 text-slate-400 hover:text-red-500 p-2 bg-slate-50 hover:bg-red-50 rounded-full transition-all w-8 h-8 flex items-center justify-center"><i class="fa-solid fa-xmark text-sm"></i></button>
                
                <div class="bg-white p-2 rounded-3xl shadow-lg border border-slate-100 mb-4 -mt-12 relative z-20">
                    <img id="modal_product_image" src="" alt="Product" class="w-20 h-20 rounded-2xl object-cover">
                </div>
                
                <h3 class="font-black text-lg text-slate-800 text-center leading-tight mb-1" id="modal_product_name">Product Name</h3>
                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-5 bg-orange-50 px-4 py-1.5 rounded-full border border-orange-100 text-orange-700">Shop Stock: <span id="modal_product_stock" class="font-black">0</span></p>
                
                <div class="w-full mb-6">
                    <label id="qtyModalLabel" class="block text-center text-[10px] font-bold text-slate-400 mb-2 uppercase tracking-widest">Return Quantity</label>
                    <input type="number" id="qty_input" value="1" min="1" inputmode="numeric"
                           class="w-full py-4 px-4 text-center text-5xl font-black text-orange-600 bg-slate-50 border-2 border-slate-200 rounded-2xl focus:outline-none focus:border-orange-500 focus:bg-white focus:ring-4 focus:ring-orange-500/20 transition-all shadow-inner">
                </div>
                
                <button type="button" onclick="confirmQty()" class="w-full py-4 bg-orange-500 hover:bg-orange-600 text-white rounded-2xl font-black text-lg shadow-lg shadow-orange-500/40 active:scale-95 transition-all flex items-center justify-center gap-2">
                    <i class="fa-solid fa-plus"></i> Add to Cart
                </button>
            </div>
        </div>

    </main>

    <?php if ($selected_shop_id > 0): ?>
    <script>
        // GLOBALS
        const PRODUCTS = <?php echo $products_json ?: '[]'; ?>;
        let filteredList = [];
        let cart = [];
        let activeItem = null;
        let activeIndex = -1;

        document.addEventListener('DOMContentLoaded', () => {
            renderGrid(PRODUCTS);
        });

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
                const borderClass = inCart ? 'border-orange-500 bg-orange-50/30 shadow-md ring-2 ring-orange-500/20' : 'border-slate-200 bg-white hover:border-orange-300 hover:shadow-md';
                const imgPath = `uploads/products/${item.image}`;

                const div = document.createElement('div');
                div.className = `product-card border-2 rounded-2xl p-3 flex flex-col items-center text-center cursor-pointer transition-all ${borderClass}`;
                div.setAttribute('tabindex', '0');
                div.dataset.index = index;
                div.onclick = () => openModal(item, index);
                div.onkeydown = (e) => handleKey(e, item, index);

                div.innerHTML = `
                    ${inCart ? `<div class="absolute top-2 right-2 bg-orange-500 text-white rounded-full w-6 h-6 flex items-center justify-center text-xs font-black shadow-lg z-10 animate-fade-in-up">${inCart.qty}</div>` : ''}
                    <div class="relative w-16 h-16 mb-2">
                        <img src="${imgPath}" onerror="this.src='https://via.placeholder.com/150?text=No+Img'" class="w-full h-full object-cover rounded-xl shadow-sm border border-slate-100">
                    </div>
                    <h4 class="font-bold text-[10px] md:text-[11px] text-slate-800 leading-tight h-8 overflow-hidden px-1">${item.name}</h4>
                    <div class="mt-auto bg-slate-50 border border-slate-200 text-slate-500 text-[9px] font-bold px-2 py-1 rounded-lg w-full flex justify-between uppercase tracking-wider shadow-inner">
                        <span>${item.item_no}</span> <span class="text-orange-600">Left: ${item.stock_quantity}</span>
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
            let cols = window.innerWidth >= 768 ? 4 : (window.innerWidth >= 640 ? 3 : 2);
            if(window.innerWidth >= 1024) cols = 4;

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
            setTimeout(() => { inp.focus(); inp.select(); }, 50);
        }

        function closeModal(nextIdx = -1) {
            document.getElementById('qtyModal').style.display = 'none';
            activeItem = null;
            if(nextIdx !== -1 && nextIdx < filteredList.length) setTimeout(()=> focusIdx(nextIdx), 50);
            else document.getElementById('productSearch').focus();
        }

        function confirmQty() {
            let q = parseInt(document.getElementById('qty_input').value);
            if(isNaN(q) || q < 1) q = 1;
            
            if(activeItem) {
                let max = parseInt(activeItem.stock_quantity);
                if(q > max) { alert(`Shop only has ${max} items.`); q = max; }
                
                const exist = cart.find(c => c.pid === activeItem.pid);
                if(exist) exist.qty = q;
                else cart.push({pid: activeItem.pid, name: activeItem.name, max: max, qty: q, dmg: 0});
                
                renderGrid(filteredList);
                renderCartTable();
                closeModal(activeIndex + 1); // jump to next
            }
        }

        document.getElementById('qty_input').addEventListener('keydown', e => { if(e.key === 'Enter'){ e.preventDefault(); confirmQty(); } });

        // === CART LOGIC ===
        function renderCartTable() {
            const tbody = document.getElementById('cartBody');
            tbody.innerHTML = '';
            
            if(cart.length === 0) {
                tbody.innerHTML = "<tr><td colspan='4' class='text-center text-slate-400 py-10 text-xs italic font-medium'>Cart is empty. Select from grid.</td></tr>";
                document.getElementById('cartCount').innerText = '0';
            } else {
                let totalItems = 0;
                cart.forEach((c, i) => {
                    totalItems += c.qty;
                    tbody.innerHTML += `
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="p-2 py-3">
                                <div class="font-bold text-slate-800 text-[11px] leading-tight whitespace-normal">${c.name}</div>
                                <input type="hidden" name="p_id[]" value="${c.pid}">
                            </td>
                            <td class="p-2 text-center">
                                <input type="number" inputmode="numeric" name="p_qty[]" value="${c.qty}" min="1" max="${c.max}" onchange="updateCartQty(${i}, this.value)" class="w-16 p-2 border border-slate-300 rounded-lg text-center font-bold text-orange-600 focus:outline-none focus:border-orange-500 bg-slate-50 text-[11px] shadow-inner transition-all">
                            </td>
                            <td class="p-2 text-center">
                                <input type="number" inputmode="numeric" name="p_dmg[]" value="${c.dmg || 0}" min="0" max="${c.qty}" onchange="updateDmgQty(${i}, this.value)" class="w-16 p-2 border border-red-200 rounded-lg text-center font-bold text-red-500 focus:outline-none focus:border-red-500 bg-red-50 text-[11px] shadow-inner transition-all" placeholder="0">
                            </td>
                            <td class="p-2 text-center">
                                <button type="button" onclick="remCart(${i})" class="text-red-400 p-2 hover:bg-red-50 hover:text-red-600 rounded-lg active:scale-90 transition-all"><i class="fa-solid fa-trash text-sm"></i></button>
                            </td>
                        </tr>
                    `;
                });
                document.getElementById('cartCount').innerText = totalItems;
            }
        }

        function updateCartQty(idx, val) {
            let q = parseInt(val);
            if(isNaN(q) || q < 1) q = 1;
            if(q > cart[idx].max) { alert(`Shop only has ${cart[idx].max} stock`); q = cart[idx].max; }
            cart[idx].qty = q;
            // Prevent damage from being more than new total qty
            if(cart[idx].dmg > q) cart[idx].dmg = q;
            
            renderGrid(filteredList);
            renderCartTable();
        }

        function updateDmgQty(idx, val) {
            let d = parseInt(val);
            if(isNaN(d) || d < 0) d = 0;
            if(d > cart[idx].qty) { 
                alert(`Damage quantity cannot exceed the total return quantity (${cart[idx].qty})`); 
                d = cart[idx].qty; 
            }
            cart[idx].dmg = d;
            renderCartTable();
        }

        function remCart(idx) {
            cart.splice(idx, 1);
            renderGrid(filteredList);
            renderCartTable();
        }

        function clearCart() {
            if(confirm("Clear the return cart?")) {
                cart = [];
                renderGrid(filteredList);
                renderCartTable();
            }
        }

        function submitReturn() {
            if(cart.length === 0) { alert("Please add products to return!"); return; }
            if(confirm("Process this return? Stock will be updated accordingly.")) {
                document.getElementById('returnForm').submit();
            }
        }
    </script>
    <?php endif; ?>
</body>
</html>