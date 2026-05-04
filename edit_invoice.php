<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    die("Access Denied");
}

if (!isset($_GET['id'])) { die("Invalid ID"); }
$invoice_id = $_GET['id'];
$message = "";

// === HANDLE UPDATE ===
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_invoice'])) {
    $shop_id = $_POST['shop_id']; 
    $new_date = $_POST['invoice_date'];
    $shop_margin = $_POST['hidden_margin'];
    $commission_percent = $_POST['commission_percent'] ?? 0;
    
    // 🔥 BUG FIXED HERE: Changed 'p_id' to 'product_id' to match the HTML select name
    $p_ids = $_POST['product_id'] ?? [];
    $p_qtys = $_POST['p_qty'] ?? [];
    $p_prices = $_POST['p_price'] ?? [];
    
    if (!empty($p_ids)) {
        $conn->begin_transaction();
        try {
            // 1. REVERT OLD STOCK (Important!)
            $old_items = $conn->query("SELECT product_id, quantity FROM invoice_items WHERE invoice_id = $invoice_id");
            while($item = $old_items->fetch_assoc()) {
                // Add back to Warehouse
                $conn->query("UPDATE products SET stock_quantity = stock_quantity + {$item['quantity']} WHERE id = {$item['product_id']}");
                // Remove from Shop (Revert transfer)
                $conn->query("UPDATE shop_stocks SET quantity = quantity - {$item['quantity']} WHERE shop_id = $shop_id AND product_id = {$item['product_id']}");
            }

            // 2. DELETE OLD ITEMS
            $conn->query("DELETE FROM invoice_items WHERE invoice_id = $invoice_id");

            // 3. INSERT NEW ITEMS & DEDUCT STOCK
            $total_mrp = 0;
            
            $stmt_item = $conn->prepare("INSERT INTO invoice_items (invoice_id, product_id, quantity, unit_mrp, subtotal) VALUES (?, ?, ?, ?, ?)");
            
            for ($i = 0; $i < count($p_ids); $i++) {
                $pid = $p_ids[$i];
                $qty = (int)$p_qtys[$i];
                $mrp = (float)$p_prices[$i];
                $subtotal = $qty * $mrp;
                $total_mrp += $subtotal;

                // Check Stock (Now includes restored stock)
                $check = $conn->query("SELECT stock_quantity FROM products WHERE id = $pid")->fetch_assoc();
                if($qty > $check['stock_quantity']) throw new Exception("Insufficient Stock for Product ID: $pid");

                // Insert Item
                $stmt_item->bind_param("iiidd", $invoice_id, $pid, $qty, $mrp, $subtotal);
                $stmt_item->execute();

                // Deduct Warehouse
                $conn->query("UPDATE products SET stock_quantity = stock_quantity - $qty WHERE id = $pid");
                
                // Add to Shop Stock
                $check_shop = $conn->query("SELECT id FROM shop_stocks WHERE shop_id = $shop_id AND product_id = $pid");
                if($check_shop->num_rows > 0) {
                    $conn->query("UPDATE shop_stocks SET quantity = quantity + $qty WHERE shop_id = $shop_id AND product_id = $pid");
                } else {
                    $conn->query("INSERT INTO shop_stocks (shop_id, product_id, quantity) VALUES ($shop_id, $pid, $qty)");
                }
            }

            // 4. UPDATE INVOICE HEADER (With Commission Logic)
            $margin_discount = ($total_mrp * $shop_margin) / 100;
            $total_tp = $total_mrp - $margin_discount;
            $commission_discount = ($total_tp * $commission_percent) / 100;
            
            $total_discount = $margin_discount + $commission_discount;
            $final_amount = $total_mrp - $total_discount;
            
            $stmt_up = $conn->prepare("UPDATE invoices SET total_mrp=?, discount_amount=?, final_amount=?, invoice_date=? WHERE id=?");
            $stmt_up->bind_param("dddsi", $total_mrp, $total_discount, $final_amount, $new_date, $invoice_id);
            $stmt_up->execute();

            $conn->commit();
            $message = "<div class='bg-green-100 text-green-700 p-4 mb-4 rounded-xl border border-green-200 shadow-sm'><i class='fa-solid fa-check-circle mr-2'></i> Invoice Updated Successfully!</div>";

        } catch (Exception $e) {
            $conn->rollback();
            $message = "<div class='bg-red-100 text-red-700 p-4 mb-4 rounded-xl border border-red-200'><i class='fa-solid fa-triangle-exclamation mr-2'></i> Error: ".$e->getMessage()."</div>";
        }
    } else {
        $message = "<div class='bg-yellow-100 text-yellow-700 p-4 mb-4 rounded-xl border border-yellow-200'><i class='fa-solid fa-circle-exclamation mr-2'></i> Error: Please add products to the invoice.</div>";
    }
}

// Fetch Invoice Data
$inv_data = $conn->query("SELECT * FROM invoices WHERE id = $invoice_id")->fetch_assoc();
$shop_id = $inv_data['shop_id'];
$shop_info = $conn->query("SELECT * FROM users WHERE id = $shop_id")->fetch_assoc();
$inv_items = $conn->query("SELECT ii.*, p.name, p.stock_quantity FROM invoice_items ii JOIN products p ON ii.product_id = p.id WHERE ii.invoice_id = $invoice_id");

// Reverse Calculate Old Commission
$old_mrp = $inv_data['total_mrp'];
$old_final = $inv_data['final_amount'];
$shop_margin = $shop_info['margin_percent'];

$old_tp = $old_mrp - ($old_mrp * $shop_margin / 100);
$old_comm_amt = $old_tp - $old_final;
$old_comm_pct = ($old_tp > 0) ? ($old_comm_amt / $old_tp) * 100 : 0;
if ($old_comm_pct < 0.1) $old_comm_pct = 0; // Fix precision error
$old_comm_pct = round($old_comm_pct, 2);

// Fetch Products for Dropdown
$products = $conn->query("SELECT * FROM products ORDER BY name ASC");
$prod_arr = []; while($p = $products->fetch_assoc()) $prod_arr[] = $p;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Invoice</title>
</head>
<body class="bg-slate-50 font-sans text-slate-800">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-6 pt-24 md:pt-6 min-h-screen">
        <div class="mb-6 flex flex-col md:flex-row justify-between items-center">
            <div>
                <h1 class="text-3xl font-bold text-slate-800">Edit Invoice #<?php echo $inv_data['invoice_no']; ?></h1>
                <p class="text-slate-500 mt-1">Modify products, quantities, or commission.</p>
            </div>
            <a href="all_invoices.php" class="bg-white border border-slate-200 text-slate-600 px-4 py-2 rounded-lg font-bold hover:bg-slate-50 shadow-sm mt-4 md:mt-0 transition-colors"><i class="fa-solid fa-arrow-left mr-2"></i> Back to List</a>
        </div>
        
        <?php echo $message; ?>

        <form method="post" id="invoiceForm" class="bg-white rounded-2xl shadow-sm border border-slate-200 p-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6 pb-6 border-b border-slate-100">
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Shop</label>
                    <input type="text" value="<?php echo $shop_info['shop_name']; ?>" disabled class="w-full p-3 bg-slate-100 border border-slate-200 rounded-xl text-slate-500 font-bold cursor-not-allowed">
                    <input type="hidden" name="shop_id" value="<?php echo $shop_id; ?>">
                    <input type="hidden" name="hidden_margin" id="hidden_margin" value="<?php echo $shop_info['margin_percent']; ?>">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Date</label>
                    <input type="date" name="invoice_date" value="<?php echo $inv_data['invoice_date']; ?>" class="w-full p-3 bg-slate-50 border border-slate-200 focus:border-blue-500 rounded-xl outline-none">
                </div>
            </div>

            <div class="overflow-x-auto mb-6 border border-slate-200 rounded-xl">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-100 text-xs font-bold uppercase text-slate-500">
                        <tr>
                            <th class="p-4 rounded-tl-xl">Product</th>
                            <th class="p-4 w-32">Price</th>
                            <th class="p-4 w-24 text-center">Qty</th>
                            <th class="p-4 w-32 text-right">Total</th>
                            <th class="p-4 w-12 text-center rounded-tr-xl"></th>
                        </tr>
                    </thead>
                    <tbody id="invoice_body" class="divide-y divide-slate-100">
                        <?php while($item = $inv_items->fetch_assoc()): ?>
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="p-3">
                                <select name="product_id[]" class="w-full p-2 border border-slate-200 rounded-lg outline-none focus:border-blue-500" onchange="loadProductData(this)" required>
                                    <?php foreach($prod_arr as $p): ?>
                                        <option value="<?php echo $p['id']; ?>" data-price="<?php echo $p['sell_price']; ?>" <?php echo ($p['id'] == $item['product_id']) ? 'selected' : ''; ?>>
                                            <?php echo $p['name']; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td class="p-3">
                                <input type="number" name="p_price[]" value="<?php echo $item['unit_mrp']; ?>" class="w-full bg-slate-50 border border-slate-200 p-2 rounded-lg text-slate-500" readonly>
                            </td>
                            <td class="p-3">
                                <input type="number" name="p_qty[]" value="<?php echo $item['quantity']; ?>" class="w-full border border-slate-200 p-2 rounded-lg font-bold text-center text-blue-600 focus:border-blue-500 outline-none" min="1" oninput="calcRow(this)">
                            </td>
                            <td class="p-3 text-right font-bold text-slate-700">
                                ৳ <span class="row-total"><?php echo $item['subtotal']; ?></span>
                            </td>
                            <td class="p-3 text-center">
                                <button type="button" onclick="this.closest('tr').remove(); calculateFinal();" class="text-red-400 hover:text-red-600 p-2 bg-red-50 rounded-lg hover:bg-red-100 transition-colors">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            
            <button type="button" onclick="addRow()" class="mb-6 bg-slate-100 text-slate-600 px-4 py-2 rounded-lg font-bold text-sm hover:bg-slate-200 transition-colors border border-slate-200 shadow-sm"><i class="fa-solid fa-plus mr-1"></i> Add Product</button>

            <div class="flex justify-end border-t border-slate-100 pt-6">
                <div class="w-full md:w-1/3 space-y-3 bg-slate-50 p-6 rounded-2xl border border-slate-100">
                    <div class="flex justify-between items-center text-slate-500 font-medium">
                        <span>Total MRP:</span>
                        <span class="font-bold text-slate-700">৳ <span id="grand_total_mrp">0.00</span></span>
                    </div>
                    <div class="flex justify-between items-center text-green-600">
                        <span>Less Margin (<span id="margin_txt"><?php echo $shop_info['margin_percent']; ?></span>%):</span>
                        <span class="font-bold">- ৳ <span id="discount_val">0.00</span></span>
                    </div>

                    <!-- COMMISSION SYSTEM ADDED HERE -->
                    <div class="flex justify-between items-center text-orange-600">
                        <span class="flex items-center gap-2 font-medium">
                            Commission 
                            <input type="number" name="commission_percent" id="commission_input" value="<?php echo $old_comm_pct; ?>" min="0" max="100" step="0.01" 
                                   class="w-16 p-1 border border-orange-300 rounded text-center text-sm font-bold focus:outline-none focus:ring-2 focus:ring-orange-500 bg-white" 
                                   oninput="calculateFinal()"> %
                        </span>
                        <span class="font-bold">- ৳ <span id="commission_val">0.00</span></span>
                    </div>

                    <div class="flex justify-between items-center text-xl font-bold border-t border-slate-200 pt-4 mt-4">
                        <span>Net Payable:</span>
                        <span class="text-blue-600">৳ <span id="net_payable">0.00</span></span>
                    </div>
                    
                    <button type="submit" name="update_invoice" class="w-full bg-yellow-500 text-white py-4 rounded-xl font-bold hover:bg-yellow-600 shadow-lg shadow-yellow-500/30 mt-6 transition-transform hover:-translate-y-1 text-lg">
                        <i class="fa-solid fa-floppy-disk mr-2"></i> Update Invoice
                    </button>
                </div>
            </div>
        </form>
    </main>

    <script>
        var products = <?php echo json_encode($prod_arr); ?>;
        
        function addRow() {
            var html = `<tr class="border-b border-slate-100 hover:bg-slate-50 transition-colors">
                <td class="p-3">
                    <select name="product_id[]" class="w-full p-2 border border-slate-200 rounded-lg outline-none focus:border-blue-500" onchange="loadProductData(this)" required>
                        <option value="">-- Select Product --</option>
                        ${products.map(p => `<option value="${p.id}" data-price="${p.sell_price}">${p.name}</option>`).join('')}
                    </select>
                </td>
                <td class="p-3"><input type="number" name="p_price[]" class="w-full bg-slate-50 border border-slate-200 p-2 rounded-lg text-slate-500" readonly value="0"></td>
                <td class="p-3"><input type="number" name="p_qty[]" class="w-full border border-slate-200 p-2 rounded-lg font-bold text-center text-blue-600 focus:border-blue-500 outline-none" value="1" min="1" oninput="calcRow(this)"></td>
                <td class="p-3 text-right font-bold text-slate-700">৳ <span class="row-total">0.00</span></td>
                <td class="p-3 text-center"><button type="button" onclick="this.closest('tr').remove(); calculateFinal();" class="text-red-400 hover:text-red-600 p-2 bg-red-50 rounded-lg hover:bg-red-100 transition-colors"><i class="fa-solid fa-trash"></i></button></td>
            </tr>`;
            document.getElementById("invoice_body").insertAdjacentHTML('beforeend', html);
        }

        function loadProductData(select) {
            var row = select.closest('tr');
            var opt = select.options[select.selectedIndex];
            row.querySelector('input[name="p_price[]"]').value = opt.getAttribute("data-price");
            calcRow(select);
        }

        function calcRow(el) {
            var row = el.closest('tr');
            var price = parseFloat(row.querySelector('input[name="p_price[]"]').value) || 0;
            var qty = parseFloat(row.querySelector('input[name="p_qty[]"]').value) || 0;
            row.querySelector('.row-total').innerText = (price * qty).toFixed(2);
            calculateFinal();
        }

        function calculateFinal() {
            var total = 0;
            document.querySelectorAll('.row-total').forEach(el => total += parseFloat(el.innerText) || 0);
            
            var margin = parseFloat(document.getElementById("hidden_margin").value) || 0;
            var marginDisc = (total * margin) / 100;
            
            var totalTp = total - marginDisc;
            
            var commPct = parseFloat(document.getElementById("commission_input").value) || 0;
            var commDisc = (totalTp * commPct) / 100;
            
            var net = totalTp - commDisc;

            document.getElementById("grand_total_mrp").innerText = total.toFixed(2);
            document.getElementById("discount_val").innerText = marginDisc.toFixed(2);
            document.getElementById("commission_val").innerText = commDisc.toFixed(2);
            document.getElementById("net_payable").innerText = net.toFixed(2);
        }
        
        window.onload = calculateFinal;
    </script>
</body>
</html>