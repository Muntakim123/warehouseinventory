<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) { die("Access Denied"); }

if (isset($_GET['ref'])) {
    $ref_no = $_GET['ref'];
    
    // Fetch Return Info
    $ret_q = $conn->query("SELECT r.*, s.shop_name, s.address, s.full_name as bp_name, 
                                  p.name as product_name, p.item_no, p.group_name 
                           FROM returns r 
                           JOIN users s ON r.shop_id = s.id 
                           JOIN products p ON r.product_id = p.id 
                           WHERE r.return_no = '$ref_no' 
                           ORDER BY p.group_name ASC");
    
    // Grouping Logic
    $grouped_data = [];
    $shop_info = [];
    
    while($row = $ret_q->fetch_assoc()){
        if(empty($shop_info)) {
            // 🔥 Fix for 1970 Date (Handles empty or 0000-00-00 dates)
            $db_date = $row['return_date'] ?? null;
            $created_at = $row['created_at'] ?? null;
            
            $valid_date = date('Y-m-d H:i:s'); // Fallback to current time
            
            // Check if created_at exists and is valid
            if (!empty($created_at) && strpos($created_at, '0000') === false) {
                $valid_date = $created_at;
            }
            // Check if return_date exists and is valid
            if (!empty($db_date) && strpos($db_date, '0000') === false) {
                $valid_date = $db_date;
            }
            
            $shop_info = [
                'name' => $row['shop_name'],
                'bp' => $row['bp_name'],
                'date' => $valid_date
            ];
        }
        
        $g_name = !empty($row['group_name']) ? $row['group_name'] : $row['product_name'];
        
        // Group by Name AND Condition (So damaged and good items of same group are separate lines)
        $key = $g_name . '_' . $row['condition_status'];
        
        if (!isset($grouped_data[$key])) {
            $grouped_data[$key] = [
                'name' => $g_name,
                'item_no' => $row['item_no'],
                'condition' => $row['condition_status'],
                'qty' => 0,
                'reason' => $row['reason'] // Takes last reason
            ];
        }
        $grouped_data[$key]['qty'] += $row['quantity'];
    }
} else {
    die("Invalid Request");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>RET_<?php echo $ref_no; ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Arial', sans-serif; font-size: 12px; color: #000; background: #f0f0f0; }
        
        .page {
            width: 210mm;
            min-height: 297mm;
            padding: 10mm;
            padding-top: 45mm; /* Pad Header Space */
            margin: 10mm auto;
            background: white;
            position: relative;
        }
        
        .top-container { display: flex; justify-content: space-between; border-bottom: 1px solid #000; padding-bottom: 10px; margin-bottom: 15px; }
        .label { font-weight: bold; font-size: 11px; text-transform: uppercase; color: #333; }
        
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th { border: 1px solid #000; padding: 5px; font-size: 10px; background: #f9f9f9; text-align: center; font-weight: bold; text-transform: uppercase; }
        td { border: 1px solid #000; padding: 6px; font-size: 11px; vertical-align: middle; }
        
        .signatures { position: absolute; bottom: 40mm; left: 15mm; right: 15mm; display: flex; justify-content: space-between; }
        .sign-box { width: 150px; border-top: 1px solid #000; text-align: center; padding-top: 5px; font-weight: bold; font-size: 11px; }
        
        @media print {
            body { background: white; margin: 0; }
            .page { margin: 0; width: 100%; height: 100%; box-shadow: none; padding-top: 45mm; padding-left: 10mm; padding-right: 10mm; }
            .no-print { display: none; }
        }
        .no-print { text-align: center; padding: 15px; background: #333; color: white; }
        .btn { background: #e74c3c; color: white; padding: 8px 15px; text-decoration: none; border-radius: 4px; font-weight: bold; cursor: pointer; border: none; }
    </style>
</head>
<body>

    <div class="no-print">
        <button onclick="window.print()" class="btn">Print Return Receipt</button>
        <a href="return.php" class="btn" style="background:#555; margin-left:10px;">Back</a>
    </div>

    <div class="page">
        <h2 style="text-align:center; text-transform:uppercase; margin-bottom:20px; border-bottom:2px solid #000; display:inline-block; padding-bottom:5px;">Return Challan</h2>
        
        <div class="top-container">
            <div style="width:60%;">
                <span class="label">Returned From:</span><br>
                <strong style="font-size:14px;"><?php echo $shop_info['name']; ?></strong><br>
                <span style="font-size:11px;">BP: <?php echo $shop_info['bp']; ?></span>
            </div>
            <div style="width:35%; text-align:right;">
                <span class="label">Return Details:</span><br>
                <strong>Ref: <?php echo $ref_no; ?></strong><br>
                <span>Date: <?php echo date('d-M-Y', strtotime($shop_info['date'])); ?></span>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th style="width:5%">SL</th>
                    <th style="width:15%">Item No</th>
                    <th style="width:35%; text-align:left;">Product (Group)</th>
                    <th style="width:15%">Condition</th>
                    <th style="width:10%">Qty</th>
                    <th style="width:20%">Reason</th>
                </tr>
            </thead>
            <tbody>
                <?php $sl = 1; foreach($grouped_data as $r): ?>
                <tr>
                    <td style="text-align:center;"><?php echo $sl++; ?></td>
                    <td style="text-align:center;"><?php echo $r['item_no']; ?></td>
                    <td style="font-weight:bold;"><?php echo $r['name']; ?></td>
                    <td style="text-align:center; text-transform:uppercase; font-size:10px;">
                        <?php echo ($r['condition'] == 'damaged') ? '<strong style="color:red;">DAMAGED</strong>' : 'GOOD'; ?>
                    </td>
                    <td style="text-align:center; font-weight:bold;"><?php echo $r['qty']; ?></td>
                    <td><?php echo $r['reason']; ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="signatures">
            <div class="sign-box">Shop Signature</div>
            <div class="sign-box">Received By (Admin)</div>
        </div>
    </div>

</body>
</html>