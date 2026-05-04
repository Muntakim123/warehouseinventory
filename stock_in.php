<?php
session_start();
include 'db.php';

// 🔥 STRICT PERMISSION CHECK 🔥
$active_perms = $_SESSION['perms'] ?? [];
if (!isset($_SESSION['user_id']) || empty($active_perms['menu_stock_in'])) {
    header("Location: login.php");
    exit();
}

$message = "";

// === HANDLE STOCK IN SUBMISSION ===
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['stock_in'])) {
    $ref_no = $conn->real_escape_string($_POST['ref_no']);
    $date = $_POST['date'];
    
    // Arrays
    $p_ids = $_POST['p_id'] ?? [];
    $qtys = $_POST['qty'] ?? [];
    $tps = $_POST['tp'] ?? []; // Buying Price
    
    if (!empty($p_ids)) {
        $conn->begin_transaction();
        try {
            $total_items = 0;
            $total_value = 0;
            
            for ($i = 0; $i < count($p_ids); $i++) {
                $pid = (int)$p_ids[$i];
                $qty = (int)$qtys[$i];
                $tp = (float)$tps[$i];
                
                if($qty > 0) {
                    $stmt = $conn->prepare("UPDATE products SET stock_quantity = stock_quantity + ?, buy_price = ? WHERE id = ?");
                    $stmt->bind_param("idi", $qty, $tp, $pid);
                    $stmt->execute();
                    $total_items += $qty;
                    $total_value += ($qty * $tp);
                }
            }
            
            $conn->commit();
            $message = "<div class='bg-green-100 border border-green-200 text-green-800 px-5 py-4 rounded-2xl mb-6 shadow-sm flex items-center justify-between gap-3 animate-fade-in-up font-bold'>
                            <div class='flex items-center gap-3'><div class='bg-green-200 text-green-800 p-2 rounded-full'><i class='fa-solid fa-truck-ramp-box text-lg'></i></div> Stock In Successful! Added <b>$total_items</b> items to Warehouse.</div>
                            <span class='bg-green-600 text-white px-3 py-1 rounded-lg text-sm shadow-sm'>Value: ৳" . number_format($total_value, 2) . "</span>
                        </div>";
        } catch (Exception $e) {
            $conn->rollback();
            $message = "<div class='bg-red-100 border border-red-200 text-red-700 px-5 py-4 rounded-2xl mb-6 shadow-sm animate-fade-in-up font-bold flex items-center gap-3'><div class='bg-red-200 text-red-800 p-2 rounded-full'><i class='fa-solid fa-triangle-exclamation'></i></div> Error: " . $e->getMessage() . "</div>";
        }
    } else {
        $message = "<div class='bg-yellow-100 border border-yellow-200 text-yellow-700 px-5 py-4 rounded-2xl mb-6 shadow-sm font-bold flex items-center gap-3'><i class='fa-solid fa-circle-exclamation text-xl'></i> Please add products to the stock list!</div>";
    }
}

// === FETCH STOCK STATISTICS ===
$warehouse_stock = 0; $damaged_stock = 0; $shop_stock = 0;

$prod_stats = $conn->query("SELECT SUM(stock_quantity) as w_stock, SUM(damaged_stock) as d_stock FROM products");
if ($prod_stats) {
    $row = $prod_stats->fetch_assoc();
    $warehouse_stock = $row['w_stock'] ?? 0;
    $damaged_stock = $row['d_stock'] ?? 0;
}

$shop_stats = $conn->query("SELECT SUM(quantity) as s_stock FROM shop_stocks");
if ($shop_stats) {
    $row = $shop_stats->fetch_assoc();
    $shop_stock = $row['s_stock'] ?? 0;
}

$total_inventory = $warehouse_stock + $shop_stock + $damaged_stock;

// === FETCH PRODUCTS FOR GRID ===
$has_img = ($conn->query("SHOW COLUMNS FROM products LIKE 'image'")->num_rows > 0);
$img_col = $has_img ? "IFNULL(image, 'default.png') as image" : "'default.png' as image";

$products = [];
$prod_q = $conn->query("SELECT id as pid, name, item_no, buy_price as tp, sell_price as mrp, stock_quantity as wh_qty, $img_col FROM products ORDER BY name ASC");
if ($prod_q) {
    while($p = $prod_q->fetch_assoc()) $products[] = $p;
}
$products_json = json_encode($products, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Warehouse Stock In</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .animate-fade-in-up { animation: fadeInUp 0.4s ease-out forwards; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; height: 6px;}
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        .product-card:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.2); }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased selection:bg-blue-200">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-4 md:p-6 pt-24 md:pt-6 min-h-screen">
        
        <!-- Header -->
        <div class="mb-6 fade-in-up flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
            <div>
                <h1 class="text-3xl font-black text-slate-800 tracking-tight flex items-center gap-3">
                    <i class="fa-solid fa-truck-ramp-box text-blue-600"></i> Stock Entry
                </h1>
                <p class="text-slate-500 mt-1 font-medium text-sm">Add new inventory to the central warehouse.</p>
            </div>
            <div class="bg-white px-4 py-2.5 rounded-xl shadow-sm border border-slate-200 flex items-center gap-3 w-full md:w-auto">
                <span class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">Entry Ref</span>
                <span class="font-mono font-black text-lg text-blue-600 tracking-wider">IN-<?php echo date('ymd-Hi'); ?></span>
            </div>
        </div>

        <!-- === STOCK SUMMARY CARDS === -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6 animate-fade-in-up">
            <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Total Inventory</p>
                        <h3 class="text-2xl font-black text-slate-800"><?php echo number_format($total_inventory); ?></h3>
                    </div>
                    <div class="bg-slate-100 text-slate-500 p-2 rounded-lg"><i class="fa-solid fa-layer-group text-lg"></i></div>
                </div>
            </div>
            <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Warehouse</p>
                        <h3 class="text-2xl font-black text-blue-600"><?php echo number_format($warehouse_stock); ?></h3>
                    </div>
                    <div class="bg-blue-50 text-blue-600 p-2 rounded-lg"><i class="fa-solid fa-warehouse text-lg"></i></div>
                </div>
            </div>
            <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">In Shops</p>
                        <h3 class="text-2xl font-black text-purple-600"><?php echo number_format($shop_stock); ?></h3>
                    </div>
                    <div class="bg-purple-50 text-purple-600 p-2 rounded-lg"><i class="fa-solid fa-store text-lg"></i></div>
                </div>
            </div>
            <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex flex-col justify-between">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Damaged</p>
                        <h3 class="text-2xl font-black text-red-600"><?php echo number_format($damaged_stock); ?></h3>
                    </div>
                    <div class="bg-red-50 text-red-600 p-2 rounded-lg"><i class="fa-solid fa-triangle-exclamation text-lg"></i></div>
                </div>
            </div>
        </div>

        <?php echo $message; ?>

        <div class="flex flex-col lg:flex-row gap-6 animate-fade-in-up" style="animation-delay: 0.1s;">
            
            <!-- LEFT: PRODUCT SELECTION GRID -->
            <div class="w-full lg:w-1/2 xl:w-3/5 flex flex-col gap-4">
                
                <!-- Search Bar -->
                <div class="bg-white p-3 rounded-2xl shadow-sm border border-slate-200 sticky top-20 md:top-4 z-30">
                    <div class="relative">
                        <i class="fa-solid fa-magnifying-glass absolute left-5 top-1/2 -translate-y-1/2 text-slate-400 text-lg"></i>
                        <input type="text" id="productSearch" placeholder="Search product by Name or Item Code... (Press ↓)" autocomplete="off"
                               class="w-full pl-12 pr-4 py-3.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500 font-bold text-sm md:text-base transition-all shadow-inner"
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
                        <p class="text-sm mt-1">Please check the spelling or add it from Products page.</p>
                    </div>
                </div>
            </div>

            <!-- RIGHT: STOCK IN CART -->
            <div class="w-full lg:w-1/2 xl:w-2/5">
                <div class="bg-white rounded-3xl shadow-lg shadow-slate-200/50 border border-slate-200 p-5 md:p-6 min-h-[300px] flex flex-col sticky top-4">
                    
                    <form id="stockInForm" method="post" class="flex-1 flex flex-col">
                        <input type="hidden" name="stock_in" value="1">
                        
                        <!-- Entry Details -->
                        <div class="grid grid-cols-2 gap-4 mb-5 bg-blue-50/50 p-4 rounded-2xl border border-blue-100">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Chalan / Ref No</label>
                                <input type="text" name="ref_no" required class="w-full p-3 bg-white border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 font-bold text-slate-700 shadow-sm transition-all text-sm" placeholder="e.g. CH-2049">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Entry Date</label>
                                <input type="date" name="date" required value="<?php echo date('Y-m-d'); ?>" class="w-full p-3 bg-white border border-slate-200 rounded-xl focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 font-bold text-slate-700 shadow-sm transition-all text-sm">
                            </div>
                        </div>

                        <!-- Cart Table -->
                        <div class="flex justify-between items-center mb-3 pb-2 border-b border-slate-100">
                            <h3 class="font-bold text-slate-800 text-sm"><i class="fa-solid fa-boxes-packing text-blue-500 mr-1.5"></i> Items to Stock</h3>
                            <button type="button" onclick="clearCart()" class="text-[10px] bg-red-50 text-red-500 hover:bg-red-500 hover:text-white px-2.5 py-1 rounded font-bold uppercase tracking-wider transition-colors"><i class="fa-solid fa-trash mr-1"></i> Clear</button>
                        </div>
                        
                        <div class="overflow-x-auto flex-1 mb-5 max-h-[35vh] overflow-y-auto border border-slate-100 rounded-xl custom-scrollbar shadow-inner">
                            <table class="w-full text-left text-sm whitespace-nowrap">
                                <thead class="text-slate-400 text-[10px] uppercase bg-slate-50 font-bold tracking-wider sticky top-0 z-10">
                                    <tr>
                                        <th class="p-3">Product</th>
                                        <th class="w-20 p-3 text-center">TP (৳)</th>
                                        <th class="w-16 p-3 text-center">Qty</th>
                                        <th class="w-20 p-3 text-right">Sub</th>
                                        <th class="w-8 p-3 text-center"></th>
                                    </tr>
                                </thead>
                                <tbody id="cartBody" class="divide-y divide-slate-50">
                                    <tr><td colspan='5' class='text-center text-slate-400 py-10 text-xs italic font-medium'>List is empty. Search & tap a product.</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Calculations -->
                        <div class="bg-slate-800 text-white p-5 rounded-2xl mb-5 flex justify-between items-center shadow-lg relative overflow-hidden">
                            <div class="absolute -right-4 -bottom-4 text-white/5 text-6xl"><i class="fa-solid fa-calculator"></i></div>
                            <div>
                                <span class="text-[10px] font-bold uppercase tracking-widest text-slate-400 block mb-0.5">Total Quantity</span>
                                <span class="text-xl font-black text-blue-400"><span id="cartTotalQty">0</span> Units</span>
                            </div>
                            <div class="text-right">
                                <span class="text-[10px] font-bold uppercase tracking-widest text-slate-400 block mb-0.5 relative z-10">Total TP Value</span>
                                <span class="text-2xl font-black text-green-400 relative z-10">৳ <span id="cartFinalVal">0.00</span></span>
                            </div>
                        </div>

                        <button type="button" onclick="submitStockIn()" class="w-full py-4 bg-blue-600 hover:bg-blue-700 text-white font-black text-sm rounded-2xl shadow-xl shadow-blue-500/30 active:scale-95 transition-all flex items-center justify-center gap-2 hover:-translate-y-1 mt-auto">
                            <i class="fa-solid fa-floppy-disk text-lg"></i> Save Stock to Warehouse
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- ======================================================= -->
        <!-- QTY & TP MODAL -->
        <!-- ======================================================= -->
        <div id="qtyModal" class="fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm p-4 flex items-center justify-center" style="display: none;">
            <div class="bg-white rounded-3xl shadow-2xl w-full max-w-sm p-6 relative z-10 animate-fade-in-up flex flex-col items-center">
                <button type="button" onclick="closeQtyModal()" class="absolute top-4 right-4 text-slate-400 hover:text-red-500 p-2 bg-slate-50 hover:bg-red-50 rounded-full transition-all w-8 h-8 flex items-center justify-center"><i class="fa-solid fa-xmark text-sm"></i></button>
                
                <div class="bg-white p-2 rounded-3xl shadow-lg border border-slate-100 mb-4 -mt-12 relative z-20">
                    <img id="modal_product_image" src="" alt="Product" class="w-20 h-20 rounded-2xl object-cover">
                </div>
                
                <h3 class="font-black text-lg text-slate-800 text-center leading-tight mb-1" id="modal_product_name">Product Name</h3>
                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-5 bg-blue-50 px-4 py-1.5 rounded-full border border-blue-100 text-blue-700">Current WH: <span id="modal_product_stock" class="font-black">0</span></p>
                
                <div class="w-full grid grid-cols-2 gap-4 mb-6">
                    <div>
                        <label class="block text-center text-[10px] font-bold text-slate-400 mb-2 uppercase tracking-widest">Incoming Qty</label>
                        <input type="number" id="qty_input" value="1" min="1" inputmode="numeric"
                               class="w-full py-4 px-2 text-center text-3xl font-black text-blue-600 bg-slate-50 border-2 border-slate-200 rounded-2xl focus:outline-none focus:border-blue-600 focus:bg-white focus:ring-4 focus:ring-blue-500/20 transition-all shadow-inner">
                    </div>
                    <div>
                        <label class="block text-center text-[10px] font-bold text-slate-400 mb-2 uppercase tracking-widest">Update TP (৳)</label>
                        <input type="number" id="tp_input" step="0.01" min="0" inputmode="decimal"
                               class="w-full py-4 px-2 text-center text-3xl font-black text-slate-700 bg-slate-50 border-2 border-slate-200 rounded-2xl focus:outline-none focus:border-green-500 focus:bg-white focus:ring-4 focus:ring-green-500/20 transition-all shadow-inner">
                    </div>
                </div>
                
                <button type="button" onclick="confirmQty()" class="w-full py-4 bg-blue-600 hover:bg-blue-700 text-white rounded-2xl font-black text-lg shadow-lg shadow-blue-500/40 active:scale-95 transition-all flex items-center justify-center gap-2">
                    <i class="fa-solid fa-plus"></i> Add to List
                </button>
            </div>
        </div>

    </main>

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
                const borderClass = inCart ? 'border-blue-500 bg-blue-50/30 shadow-md ring-2 ring-blue-500/20' : 'border-slate-200 bg-white hover:border-blue-300 hover:shadow-md';
                const imgPath = `uploads/products/${item.image}`;

                const div = document.createElement('div');
                div.className = `product-card border-2 rounded-2xl p-3 flex flex-col items-center text-center cursor-pointer transition-all ${borderClass}`;
                div.setAttribute('tabindex', '0');
                div.dataset.index = index;
                div.onclick = () => openModal(item, index);
                div.onkeydown = (e) => handleKey(e, item, index);

                div.innerHTML = `
                    ${inCart ? `<div class="absolute top-2 right-2 bg-blue-600 text-white rounded-full w-6 h-6 flex items-center justify-center text-xs font-black shadow-lg z-10 animate-fade-in-up">${inCart.qty}</div>` : ''}
                    <div class="relative w-16 h-16 mb-2">
                        <img src="${imgPath}" onerror="this.src='https://via.placeholder.com/150?text=No+Img'" class="w-full h-full object-cover rounded-xl shadow-sm border border-slate-100">
                    </div>
                    <h4 class="font-bold text-[10px] md:text-[11px] text-slate-800 leading-tight h-8 overflow-hidden px-1">${item.name}</h4>
                    <div class="mt-auto bg-slate-50 border border-slate-200 text-slate-500 text-[9px] font-bold px-2 py-1 rounded-lg w-full flex justify-between uppercase tracking-wider shadow-inner">
                        <span>৳${item.tp}</span> <span class="text-blue-600">WH: ${item.wh_qty}</span>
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
            if(window.innerWidth >= 1024) cols = 4; // roughly based on tailwind classes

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
            document.getElementById('modal_product_stock').innerText = item.wh_qty;
            document.getElementById('modal_product_image').src = `uploads/products/${item.image}`;
            
            const inpQty = document.getElementById('qty_input');
            const inpTp = document.getElementById('tp_input');
            
            const exist = cart.find(c => c.pid === item.pid);
            inpQty.value = exist ? exist.qty : 1;
            inpTp.value = exist ? exist.tp : item.tp; // Default to current DB TP or cart TP
            
            document.getElementById('qtyModal').style.display = 'flex';
            setTimeout(() => { inpQty.focus(); inpQty.select(); }, 50);
        }

        function closeModal(nextIdx = -1) {
            document.getElementById('qtyModal').style.display = 'none';
            activeItem = null;
            if(nextIdx !== -1 && nextIdx < filteredList.length) setTimeout(()=> focusIdx(nextIdx), 50);
            else document.getElementById('productSearch').focus();
        }

        function closeQtyModal() {
            closeModal();
        }

        function confirmQty() {
            let q = parseInt(document.getElementById('qty_input').value);
            let tp = parseFloat(document.getElementById('tp_input').value);
            
            if(isNaN(q) || q < 1) q = 1;
            if(isNaN(tp) || tp < 0) tp = 0;
            
            if(activeItem) {
                const exist = cart.find(c => c.pid === activeItem.pid);
                if(exist) {
                    exist.qty = q;
                    exist.tp = tp;
                } else {
                    cart.push({
                        pid: activeItem.pid, 
                        name: activeItem.name, 
                        item_no: activeItem.item_no,
                        tp: tp, 
                        qty: q
                    });
                }
                
                renderGrid(filteredList);
                renderCartTable();
                closeModal(activeIndex + 1); // jump to next
            }
        }

        // Handle Enter in inputs inside modal
        document.getElementById('qty_input').addEventListener('keydown', e => { if(e.key === 'Enter'){ e.preventDefault(); document.getElementById('tp_input').focus(); document.getElementById('tp_input').select(); } });
        document.getElementById('tp_input').addEventListener('keydown', e => { if(e.key === 'Enter'){ e.preventDefault(); confirmQty(); } });

        // === CART LOGIC ===
        function renderCartTable() {
            const tbody = document.getElementById('cartBody');
            tbody.innerHTML = '';
            
            if(cart.length === 0) {
                tbody.innerHTML = "<tr><td colspan='5' class='text-center text-slate-400 py-10 text-xs italic font-medium'>List is empty. Search & tap a product.</td></tr>";
            } else {
                cart.forEach((c, i) => {
                    let sub = c.tp * c.qty;
                    tbody.innerHTML += `
                        <tr class="hover:bg-slate-50 transition-colors border-b border-slate-100">
                            <td class="p-2 py-3">
                                <div class="font-bold text-slate-800 text-[11px] leading-tight truncate w-32 md:w-40">${c.name}</div>
                                <div class="text-[9px] text-slate-400 font-mono mt-0.5">${c.item_no || ''}</div>
                                <input type="hidden" name="p_id[]" value="${c.pid}">
                            </td>
                            <td class="p-2 text-center">
                                <input type="number" step="0.01" name="tp[]" value="${c.tp}" onchange="updateCartItem(${i}, 'tp', this.value)" class="w-16 p-1.5 border border-slate-300 rounded-lg text-center font-bold text-slate-600 focus:outline-none focus:border-blue-500 bg-white text-[11px] shadow-sm transition-all">
                            </td>
                            <td class="p-2 text-center">
                                <input type="number" inputmode="numeric" name="qty[]" value="${c.qty}" min="1" onchange="updateCartItem(${i}, 'qty', this.value)" class="w-14 p-1.5 border border-blue-200 rounded-lg text-center font-bold text-blue-600 focus:outline-none focus:border-blue-500 bg-blue-50 text-[11px] shadow-inner transition-all">
                            </td>
                            <td class="p-2 text-right font-black text-slate-600 text-[11px]">৳${sub.toFixed(2)}</td>
                            <td class="p-2 text-center">
                                <button type="button" onclick="remCart(${i})" class="text-red-400 p-1.5 hover:bg-red-50 hover:text-red-600 rounded-lg active:scale-90 transition-all"><i class="fa-solid fa-xmark text-sm"></i></button>
                            </td>
                        </tr>
                    `;
                });
            }
            calculateCart();
        }

        function updateCartItem(idx, field, val) {
            if(field === 'qty') {
                let q = parseInt(val);
                if(isNaN(q) || q < 1) q = 1;
                cart[idx].qty = q;
            } else if (field === 'tp') {
                let p = parseFloat(val);
                if(isNaN(p) || p < 0) p = 0;
                cart[idx].tp = p;
            }
            renderGrid(filteredList);
            renderCartTable();
        }

        function remCart(idx) {
            cart.splice(idx, 1);
            renderGrid(filteredList);
            renderCartTable();
        }

        function clearCart() {
            if(confirm("Clear the entire stock list?")) {
                cart = [];
                renderGrid(filteredList);
                renderCartTable();
            }
        }

        function calculateCart() {
            let totalQty = 0;
            let totalVal = 0;
            
            cart.forEach(c => { 
                totalQty += c.qty;
                totalVal += (c.qty * c.tp); 
            });

            document.getElementById('cartTotalQty').innerText = totalQty;
            document.getElementById('cartFinalVal').innerText = totalVal.toFixed(2);
        }

        function submitStockIn() {
            if(cart.length === 0) { alert("Please add products to the list!"); return; }
            if(confirm("Save stock to Warehouse? TP prices will also be updated.")) {
                document.getElementById('stockInForm').submit();
            }
        }
    </script>
</body>
</html>