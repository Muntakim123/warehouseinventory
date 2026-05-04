<?php
include 'db.php';

$type = $_GET['type'] ?? '';

// === SALES HISTORY ===
if ($type == 'sales') {
    $sql = "SELECT s.sale_date, u.shop_name, p.name as product_name, s.quantity, s.total_amount 
            FROM shop_sales s 
            JOIN users u ON s.shop_id = u.id 
            JOIN products p ON s.product_id = p.id 
            ORDER BY s.id DESC LIMIT 100";
    $res = $conn->query($sql);
    
    if ($res->num_rows > 0) {
        echo '<div class="overflow-x-auto">
              <table class="w-full text-left text-sm border-collapse">
                <thead class="bg-slate-100 text-xs font-bold uppercase text-slate-500 sticky top-0">
                    <tr>
                        <th class="p-4 border-b">Date & Time</th>
                        <th class="p-4 border-b">Shop Name</th>
                        <th class="p-4 border-b">Product</th>
                        <th class="p-4 border-b text-center">Qty</th>
                        <th class="p-4 border-b text-right">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50">';
        while($row = $res->fetch_assoc()) {
            echo '<tr class="hover:bg-slate-50 transition-colors">
                    <td class="p-4 text-xs text-slate-500">'.date('d M Y, h:i A', strtotime($row['sale_date'])).'</td>
                    <td class="p-4 font-bold text-slate-700">'.$row['shop_name'].'</td>
                    <td class="p-4 text-slate-600">'.$row['product_name'].'</td>
                    <td class="p-4 text-center font-mono bg-blue-50 text-blue-600 rounded">'.$row['quantity'].'</td>
                    <td class="p-4 text-right font-bold text-green-600">+ ৳ '.number_format($row['total_amount'], 2).'</td>
                  </tr>';
        }
        echo '</tbody></table></div>';
    } else {
        echo '<div class="p-10 text-center text-slate-400 italic">No sales record found.</div>';
    }
}

// === INVOICES HISTORY ===
elseif ($type == 'invoices') {
    $sql = "SELECT * FROM invoices ORDER BY id DESC LIMIT 100";
    $res = $conn->query($sql);
    echo '<div class="overflow-x-auto"><table class="w-full text-left text-sm border-collapse">
            <thead class="bg-slate-100 text-xs font-bold uppercase text-slate-500 sticky top-0">
                <tr><th class="p-4">Inv No</th><th class="p-4 text-right">Amount</th><th class="p-4 text-right">Date</th></tr>
            </thead><tbody>';
    while($row = $res->fetch_assoc()) {
        echo '<tr class="border-b border-slate-50 hover:bg-slate-50">
                <td class="p-4 font-mono text-blue-600">'.$row['invoice_no'].'</td>
                <td class="p-4 text-right font-bold text-slate-700">৳ '.number_format($row['final_amount'], 2).'</td>
                <td class="p-4 text-right text-xs text-slate-400">'.date('d M Y', strtotime($row['created_at'])).'</td>
              </tr>';
    }
    echo '</tbody></table></div>';
} 

// === PRODUCTS HISTORY ===
elseif ($type == 'products') {
    $sql = "SELECT * FROM products ORDER BY id DESC LIMIT 100";
    $res = $conn->query($sql);
    echo '<div class="overflow-x-auto"><table class="w-full text-left text-sm border-collapse">
            <thead class="bg-slate-100 text-xs font-bold uppercase text-slate-500 sticky top-0">
                <tr><th class="p-4">Name</th><th class="p-4">Item No</th><th class="p-4 text-right">TP</th><th class="p-4 text-right">MRP</th></tr>
            </thead><tbody>';
    while($row = $res->fetch_assoc()) {
        echo '<tr class="border-b border-slate-50 hover:bg-slate-50">
                <td class="p-4 font-bold text-slate-700">'.$row['name'].'</td>
                <td class="p-4 font-mono text-slate-500">'.$row['item_no'].'</td>
                <td class="p-4 text-right text-slate-600">'.$row['buy_price'].'</td>
                <td class="p-4 text-right text-blue-600 font-bold">'.$row['sell_price'].'</td>
              </tr>';
    }
    echo '</tbody></table></div>';
}

// === SHOPS HISTORY ===
elseif ($type == 'shops') {
    $sql = "SELECT * FROM users WHERE role='shop' ORDER BY id DESC LIMIT 100";
    $res = $conn->query($sql);
    echo '<div class="overflow-x-auto"><table class="w-full text-left text-sm border-collapse">
            <thead class="bg-slate-100 text-xs font-bold uppercase text-slate-500 sticky top-0">
                <tr><th class="p-4">Shop Name</th><th class="p-4">BP Name</th><th class="p-4 text-right">Date Added</th></tr>
            </thead><tbody>';
    while($row = $res->fetch_assoc()) {
        echo '<tr class="border-b border-slate-50 hover:bg-slate-50">
                <td class="p-4 font-bold text-slate-700">'.$row['shop_name'].'</td>
                <td class="p-4">'.$row['full_name'].'</td>
                <td class="p-4 text-right text-xs text-slate-400">'.date('d M Y', strtotime($row['created_at'])).'</td>
              </tr>';
    }
    echo '</tbody></table></div>';
}

// === USERS HISTORY ===
elseif ($type == 'users') {
    $sql = "SELECT * FROM users ORDER BY id DESC LIMIT 100";
    $res = $conn->query($sql);
    echo '<div class="overflow-x-auto"><table class="w-full text-left text-sm border-collapse">
            <thead class="bg-slate-100 text-xs font-bold uppercase text-slate-500 sticky top-0">
                <tr><th class="p-4">Name</th><th class="p-4">Role</th><th class="p-4 text-right">Date</th></tr>
            </thead><tbody>';
    while($row = $res->fetch_assoc()) {
        echo '<tr class="border-b border-slate-50 hover:bg-slate-50">
                <td class="p-4 font-bold text-slate-700">'.$row['full_name'].'</td>
                <td class="p-4"><span class="bg-slate-100 px-2 py-1 rounded text-xs font-bold uppercase">'.$row['role'].'</span></td>
                <td class="p-4 text-right text-xs text-slate-400">'.date('d M Y', strtotime($row['created_at'])).'</td>
              </tr>';
    }
    echo '</tbody></table></div>';
}
?>