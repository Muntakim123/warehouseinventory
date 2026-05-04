<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) { die("Access Denied"); }

if (isset($_GET['id'])) {
    $invoice_id = intval($_GET['id']);
    
    // Check if 'invoice_type', 'customer_name', 'customer_phone' exist
    $has_retail_cols = ($conn->query("SHOW COLUMNS FROM invoices LIKE 'invoice_type'")->num_rows > 0);
    
    $select_cols = "i.*, s.shop_name, s.address, s.margin_percent, s.full_name as bp_name, asm.full_name as asm_name";
    if ($has_retail_cols) {
        $select_cols .= ", i.invoice_type, i.customer_name, i.customer_phone";
    }

    $inv_q = $conn->query("SELECT $select_cols
                           FROM invoices i 
                           JOIN users s ON i.shop_id = s.id 
                           LEFT JOIN users asm ON s.parent_id = asm.id
                           WHERE i.id = $invoice_id");
    
    if(!$inv_q || $inv_q->num_rows == 0) die("Invoice Not Found");
    $inv = $inv_q->fetch_assoc();
    
    // Determine Invoice Type
    $is_retail = (isset($inv['invoice_type']) && $inv['invoice_type'] == 'retail');
    
    // For Retail, Margin is ignored for the customer
    $margin_percent = $is_retail ? 0 : $inv['margin_percent'];
    $margin_factor = 1 - ($margin_percent / 100);

    // Get Items
    $items_q = $conn->query("SELECT ii.*, p.name, p.item_no, p.group_name, p.sell_price 
                             FROM invoice_items ii 
                             JOIN products p ON ii.product_id = p.id 
                             WHERE ii.invoice_id = $invoice_id 
                             ORDER BY p.group_name ASC");
    
    $grouped_data = [];
    while($row = $items_q->fetch_assoc()){
        $g_name = !empty($row['group_name']) ? $row['group_name'] : $row['name'];
        if (!isset($grouped_data[$g_name])) {
            $grouped_data[$g_name] = [
                'item_no' => $row['item_no'],
                'qty' => 0,
                'unit_mrp' => $row['unit_mrp'],
                'subtotal_mrp' => 0
            ];
        }
        $grouped_data[$g_name]['qty'] += $row['quantity'];
        $grouped_data[$g_name]['subtotal_mrp'] += $row['subtotal'];
    }
} else {
    die("Invalid Invoice ID");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>INV_<?php echo $inv['invoice_no']; ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Arial', sans-serif; font-size: 12px; color: #000; background: #f0f0f0; }

        .page {
            width: 210mm;
            min-height: 297mm;
            padding: 10mm; 
            padding-top: 45mm; 
            margin: 10mm auto;
            background: white;
            position: relative;
        }

        .top-container { display: flex; justify-content: space-between; margin-bottom: 20px; border-bottom: 1px solid #000; padding-bottom: 10px; }
        .bill-to { width: 55%; }
        .inv-details { width: 40%; text-align: right; }

        .label { font-weight: bold; font-size: 11px; text-transform: uppercase; color: #333; }
        .val { font-weight: bold; font-size: 14px; display: block; margin-bottom: 2px; }
        .sub { font-size: 12px; display: block; margin-top: 3px;}

        .product-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .product-table th { border: 1px solid #000; padding: 6px; font-size: 11px; font-weight: bold; text-transform: uppercase; text-align: center; background: #fff; }
        .product-table td { border: 1px solid #000; padding: 6px; font-size: 12px; vertical-align: middle; }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; font-weight: bold; padding-left: 10px !important;}

        .totals-section { margin-top: 15px; display: flex; justify-content: flex-end; }
        .totals-table { width: 40%; border-collapse: collapse; }
        .totals-table td { padding: 5px; text-align: right; font-size: 13px; font-weight: bold; }
        .border-top { border-top: 1px solid #000; }

        .signatures { margin-top: 60px; display: flex; justify-content: space-between; }
        .sign-box { width: 150px; border-top: 1px solid #000; text-align: center; font-size: 11px; padding-top: 5px; font-weight: bold; }

        @media print {
            body { background: white; margin: 0; }
            .page { margin: 0; width: 100%; height: auto; box-shadow: none; border: none; padding-top: 40mm; padding-left: 10mm; padding-right: 10mm; }
            .no-print { display: none; }
        }
        
        .no-print { text-align: center; padding: 15px; background: #333; }
        .btn { background: #e74c3c; color: white; padding: 8px 15px; text-decoration: none; border-radius: 4px; font-weight: bold; cursor: pointer; border: none; }
    </style>
</head>
<body>

    <div class="no-print">
        <button onclick="window.print()" class="btn">Print Receipt</button>
    </div>

    <div class="page">
        
        <?php if($is_retail): ?>
            <h2 style="text-align:center; text-transform:uppercase; margin-bottom:15px; font-size: 20px; font-weight:900;">Retail Sale Receipt</h2>
        <?php endif; ?>

        <!-- Top Info Section -->
        <div class="top-container">
            <div class="bill-to">
                <span class="label">Bill To:</span>
                
                <!-- 🔥 DYNAMIC BILL TO LOGIC 🔥 -->
                <?php if($is_retail): ?>
                    <span class="val"><?php echo !empty($inv['customer_name']) ? $inv['customer_name'] : 'Walk-in Customer'; ?></span>
                    <span class="sub">Phone: <?php echo !empty($inv['customer_phone']) ? $inv['customer_phone'] : 'N/A'; ?></span>
                    <span class="sub" style="font-weight: bold; margin-top: 8px;">Order Taken By: <?php echo $inv['shop_name']; ?></span>
                <?php else: ?>
                    <span class="val"><?php echo $inv['shop_name']; ?></span>
                    <span class="sub">Address: <?php echo !empty($inv['address']) ? $inv['address'] : 'N/A'; ?></span>
                    <span class="sub" style="font-weight: bold; margin-top: 8px;">Order Taken By: <?php echo !empty($inv['asm_name']) ? $inv['asm_name'] : 'Direct (Admin)'; ?></span>
                <?php endif; ?>
            </div>
            
            <div class="inv-details">
                <span class="label">Invoice Details:</span>
                <span class="val" style="font-size: 13px;">Invoice #: <?php echo $inv['invoice_no']; ?></span>
                <span class="sub">Date: <?php echo date('d M Y, h:i A', strtotime($inv['created_at'])); ?></span>
            </div>
        </div>

        <!-- Product Table -->
        <table class="product-table">
            <thead>
                <tr>
                    <th style="width: 5%;">SL</th>
                    <th style="width: 15%;">Item Code</th>
                    <th style="width: <?php echo $is_retail ? '45%' : '30%'; ?>;" class="text-left">Product Details</th>
                    <th style="width: 10%;">Qty</th>
                    
                    <!-- Dynamic Headers based on type -->
                    <?php if($is_retail): ?>
                        <th style="width: 10%;">Price</th>
                        <th style="width: 15%;">Total</th>
                    <?php else: ?>
                        <th style="width: 14%;">New TP</th>
                        <th style="width: 14%;">Total</th>
                        <th style="width: 12%;">New MRP</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php 
                $sl = 1;
                $grand_total_calc = 0;
                $grand_total_qty = 0;

                foreach($grouped_data as $g_name => $data): 
                    $unit_mrp = $data['unit_mrp'];
                    $unit_calc_price = $unit_mrp * $margin_factor; 
                    $line_total = $unit_calc_price * $data['qty'];
                    
                    $grand_total_calc += $line_total;
                    $grand_total_qty += $data['qty'];
                ?>
                <tr>
                    <td class="text-center"><?php echo $sl++; ?></td>
                    <td class="text-center"><?php echo $data['item_no']; ?></td>
                    <td class="text-left"><?php echo $g_name; ?></td>
                    <td class="text-center font-bold" style="font-size: 14px;"><?php echo $data['qty']; ?></td>
                    
                    <?php if($is_retail): ?>
                        <td class="text-right"><?php echo number_format($unit_calc_price, 2); ?></td>
                        <td class="text-right font-bold"><?php echo number_format($line_total, 2); ?></td>
                    <?php else: ?>
                        <td class="text-right"><?php echo number_format($unit_calc_price, 2); ?></td>
                        <td class="text-right font-bold"><?php echo number_format($line_total, 2); ?></td>
                        <td class="text-right"><?php echo number_format($unit_mrp, 2); ?></td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
                
                <!-- Table Footer / Total Row -->
                <tr style="background: #f9f9f9; font-weight: bold;">
                    <td colspan="3" class="text-right" style="padding-right: 10px;">TOTAL ITEMS</td>
                    <td class="text-center" style="font-size: 14px; color: #2980b9;"><?php echo $grand_total_qty; ?></td> 
                    
                    <?php if($is_retail): ?>
                        <td></td>
                        <td class="text-right" style="font-size: 14px; color: #e67e22;"><?php echo number_format($grand_total_calc, 2); ?></td>
                    <?php else: ?>
                        <td></td>
                        <td class="text-right" style="font-size: 14px; color: #e67e22;"><?php echo number_format($grand_total_calc, 2); ?></td>
                        <td></td>
                    <?php endif; ?>
                </tr>
            </tbody>
        </table>

        <!-- Totals Section -->
        <div class="totals-section">
            <table class="totals-table">
                <?php if(!$is_retail): 
                    // WHOLESALE CALCULATION
                    $commission_amount = $grand_total_calc - $inv['final_amount'];
                    if ($commission_amount < 0.1) $commission_amount = 0;
                    $commission_percent = ($grand_total_calc > 0) ? ($commission_amount / $grand_total_calc) * 100 : 0;
                ?>
                    <tr>
                        <td>Sub Total (TP):</td>
                        <td><?php echo number_format($grand_total_calc, 2); ?></td>
                    </tr>
                    <?php if ($commission_amount > 0): ?>
                    <tr>
                        <td style="color: #e74c3c;">Commission (<?php echo round($commission_percent, 2); ?>%):</td>
                        <td style="color: #e74c3c;">- <?php echo number_format($commission_amount, 2); ?></td>
                    </tr>
                    <?php endif; ?>
                
                <?php else: 
                    // 🔥 RETAIL CALCULATION (NEW) 🔥
                    $ret_discount = $inv['discount_amount'];
                    $ret_comm_pct = ($inv['total_mrp'] > 0) ? ($ret_discount / $inv['total_mrp']) * 100 : 0;
                ?>
                    <tr>
                        <td>Sub Total (MRP):</td>
                        <td><?php echo number_format($inv['total_mrp'], 2); ?></td>
                    </tr>
                    <?php if ($ret_discount > 0): ?>
                    <tr>
                        <td style="color: #e74c3c;">Discount (<?php echo round($ret_comm_pct, 2); ?>%):</td>
                        <td style="color: #e74c3c;">- <?php echo number_format($ret_discount, 2); ?></td>
                    </tr>
                    <?php endif; ?>
                <?php endif; ?>
                
                <tr>
                    <td class="border-top" style="font-size:15px;">Net Payable:</td>
                    <td class="border-top" style="font-size:15px;">৳ <?php echo number_format($inv['final_amount'], 2); ?></td>
                </tr>
            </table>
        </div>

        <!-- Signature Section -->
        <div class="signatures">
            <div class="sign-box">Customer Signature</div>
            <div class="sign-box">Authorized Signature</div>
        </div>

        <?php if($is_retail): ?>
            <div style="text-align: center; margin-top: 30px; font-size: 10px; color: #777;">
                Thank you for shopping with us! This is a system-generated receipt.
            </div>
        <?php endif; ?>

    </div>

</body>
</html>