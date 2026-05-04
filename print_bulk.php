<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) { die("Access Denied"); }

if (!isset($_GET['ids']) || empty($_GET['ids'])) { die("No invoices selected."); }

$ids_raw = explode(',', $_GET['ids']);
$ids = array_map('intval', $ids_raw);
$ids_str = implode(',', $ids);

// Fetch All Selected Invoices
$invoices = $conn->query("SELECT i.*, s.shop_name, s.full_name as bp_name, s.address, s.margin_percent, 
                                 asm.full_name as asm_name 
                          FROM invoices i 
                          JOIN users s ON i.shop_id = s.id 
                          LEFT JOIN users asm ON s.parent_id = asm.id
                          WHERE i.id IN ($ids_str)
                          ORDER BY FIELD(i.id, $ids_str)");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Bulk Print Invoices</title>
    <style>
        /* === RESET & BASIC === */
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { 
            font-family: 'Arial', sans-serif; 
            font-size: 12px; 
            color: #000; 
            background: #e0e0e0;
        }

        /* === A4 PAPER SETUP FOR BULK === */
        .page {
            width: 210mm;
            min-height: 297mm;
            padding-left: 15mm;
            padding-right: 15mm;
            padding-top: 45mm; /* Pad Header Space */
            padding-bottom: 20mm;
            
            margin: 10mm auto;
            background: white;
            position: relative;
            
            /* FORCE PAGE BREAK AFTER EACH INVOICE */
            page-break-after: always;
        }

        /* Remove break for the last page to avoid empty sheet */
        .page:last-of-type {
            page-break-after: auto;
            margin-bottom: 0;
        }

        /* === TOP SECTION === */
        .top-container {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            border-bottom: 1px solid #000;
            padding-bottom: 10px;
        }

        .bill-to { width: 60%; }
        .inv-details { width: 35%; text-align: right; }

        .label { font-weight: bold; font-size: 11px; text-transform: uppercase; color: #333; margin-right: 5px; }
        .val { font-weight: bold; font-size: 13px; color: #000; }
        .sub { font-size: 11px; display: block; color: #444; }

        /* === PRODUCT TABLE === */
        .product-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        
        /* Prevent table rows from breaking across pages */
        .product-table tr {
            page-break-inside: avoid !important;
            -webkit-column-break-inside: avoid;
        }
        
        .product-table thead {
            display: table-header-group; /* Repeats table header on new pages */
        }
        
        .product-table th { 
            border: 1px solid #000; 
            padding: 5px; 
            font-size: 10px; 
            font-weight: bold; 
            text-transform: uppercase; 
            text-align: center;
            background: #f9f9f9;
        }
        
        .product-table td { 
            border: 1px solid #000; 
            padding: 6px; 
            font-size: 11px;
            vertical-align: middle;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-left { text-align: left; }
        .font-bold { font-weight: bold; }

        /* === TOTALS === */
        .bottom-avoid-break {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
            -webkit-column-break-inside: avoid;
        }
        .totals-section {
            margin-top: 15px;
            display: flex;
            justify-content: flex-end;
        }
        .totals-table { width: 40%; border-collapse: collapse; }
        .totals-table td { padding: 5px; text-align: right; font-size: 13px; font-weight: bold; }
        .border-top { border-top: 1px solid #000; }

        /* === SIGNATURES === */
        .signatures {
            margin-top: 60px;
            display: flex;
            justify-content: space-between;
        }
        .sign-box {
            width: 150px;
            border-top: 1px solid #000;
            text-align: center;
            font-size: 11px;
            padding-top: 5px;
            font-weight: bold;
        }

        /* === PRINT CONTROL === */
        @media print {
            body { background: white; margin: 0; }
            .page { 
                margin: 0; 
                width: 100%; 
                height: auto;
                min-height: 100%;
                box-shadow: none; 
                border: none;
                padding-top: 45mm; 
                padding-left: 10mm;
                padding-right: 10mm;
                padding-bottom: 15mm;
            }
            .no-print { display: none; }
        }
        
        .no-print { text-align: center; padding: 15px; background: #333; color: white; margin-bottom: 20px; position: sticky; top: 0; z-index: 999; }
        .btn { background: #e74c3c; color: white; padding: 8px 15px; text-decoration: none; border-radius: 4px; font-weight: bold; cursor: pointer; border: none; margin: 0 5px; }
    </style>
</head>
<body>

    <div class="no-print">
        <button onclick="window.print()" class="btn">🖨️ Print All Invoices</button>
        <a href="all_invoices.php" class="btn" style="background:#555;">Back</a>
    </div>

    <?php while($inv = $invoices->fetch_assoc()): 
        $inv_id = $inv['id'];
        $margin_factor = 1 - ($inv['margin_percent'] / 100);

        // Fetch Items
        $items_q = $conn->query("SELECT ii.*, p.name, p.item_no, p.group_name, p.sell_price 
                                 FROM invoice_items ii 
                                 JOIN products p ON ii.product_id = p.id 
                                 WHERE ii.invoice_id = $inv_id 
                                 ORDER BY p.group_name ASC");
        
        // Grouping Logic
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
    ?>

    <!-- INVOICE PAGE START -->
    <div class="page">
        
        <!-- Top Info Section -->
        <div class="top-container">
            <div class="bill-to">
                <div style="margin-bottom: 5px;"><span class="label">Bill To:</span></div>
                <strong style="font-size: 14px;"><?php echo $inv['shop_name']; ?></strong><br>
                <span class="sub">Address: <?php echo !empty($inv['address']) ? $inv['address'] : 'N/A'; ?></span>
                <span class="sub" style="font-weight: bold; margin-top: 5px;">
                    Order Taken By: <?php echo !empty($inv['asm_name']) ? $inv['asm_name'] : 'Direct (Admin)'; ?>
                </span>
            </div>
            
            <div class="inv-details">
                <span class="label">Invoice Details:</span>
                <span class="val">Invoice #: <?php echo $inv['invoice_no']; ?></span>
                <span class="sub">Date: <?php echo date('d-M-Y', strtotime($inv['invoice_date'])); ?></span>
            </div>
        </div>

        <!-- Product Table -->
        <table class="product-table">
            <thead>
                <tr>
                    <th style="width: 5%;">SL</th>
                    <th style="width: 15%;">ITEM NO</th>
                    <th style="width: 30%;" class="text-left">PRODUCT</th>
                    <th style="width: 8%;">QTY</th>
                    <th style="width: 14%;">NEW TP</th>
                    <th style="width: 14%;">TOTAL</th>
                    <th style="width: 14%;">NEW MRP</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $sl = 1;
                $grand_total_new_tp = 0;
                $grand_total_qty = 0;

                foreach($grouped_data as $g_name => $data): 
                    $unit_mrp = $data['unit_mrp'];
                    $unit_new_tp = $unit_mrp * $margin_factor; 
                    $line_total_tp = $unit_new_tp * $data['qty'];
                    
                    $grand_total_new_tp += $line_total_tp;
                    $grand_total_qty += $data['qty'];
                ?>
                <tr>
                    <td class="text-center"><?php echo $sl++; ?></td>
                    <td class="text-center"><?php echo $data['item_no']; ?></td>
                    <td class="text-left font-bold" style="padding-left:10px;"><?php echo $g_name; ?></td>
                    <td class="text-center font-bold"><?php echo $data['qty']; ?></td>
                    <td class="text-right"><?php echo number_format($unit_new_tp, 2); ?></td>
                    <td class="text-right font-bold"><?php echo number_format($line_total_tp, 2); ?></td>
                    <td class="text-right"><?php echo number_format($unit_mrp, 2); ?></td>
                </tr>
                <?php endforeach; ?>
                
                <!-- Table Footer / Total Row -->
                <tr style="background: #f9f9f9; font-weight: bold;">
                    <td colspan="3" class="text-right" style="padding-right: 10px;">TOTAL</td>
                    <td class="text-center" style="color: #2980b9; font-size: 13px;"><?php echo $grand_total_qty; ?></td>
                    <td></td>
                    <td class="text-right" style="color: #f39c12; font-size: 13px;"><?php echo number_format($grand_total_new_tp, 2); ?></td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <!-- Totals + Signatures: avoid page break -->
        <div class="bottom-avoid-break">

            <!-- Totals Section -->
            <?php
                // Calculate Commission Safely from Final Amount
                $commission_amount = $grand_total_new_tp - $inv['final_amount'];
                if ($commission_amount < 0.1) {
                    $commission_amount = 0; // Fix any decimal precision issues
                }
                $commission_percent = ($grand_total_new_tp > 0) ? ($commission_amount / $grand_total_new_tp) * 100 : 0;
            ?>
            <div class="totals-section">
                <table class="totals-table">
                    <tr>
                        <td>Sub Total (TP):</td>
                        <td><?php echo number_format($grand_total_new_tp, 2); ?></td>
                    </tr>
                    
                    <?php if ($commission_amount > 0): ?>
                    <tr>
                        <td style="color: #e74c3c;">Commission (<?php echo round($commission_percent, 2); ?>%):</td>
                        <td style="color: #e74c3c;">- <?php echo number_format($commission_amount, 2); ?></td>
                    </tr>
                    <?php endif; ?>
                    
                    <tr>
                        <td class="border-top" style="font-size:14px;">Net Payable:</td>
                        <td class="border-top" style="font-size:14px;"><?php echo number_format($inv['final_amount'], 2); ?></td>
                    </tr>
                </table>
            </div>

            <!-- Signature Section -->
            <div class="signatures">
                <div class="sign-box">Customer Signature</div>
                <div class="sign-box">Authorized Signature</div>
            </div>

        </div>

    </div>
    <!-- END PAGE -->

    <?php endwhile; ?>

</body>
</html>