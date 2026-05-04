<?php
session_start();
include 'db.php';
date_default_timezone_set('Asia/Dhaka');

// Check Access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    die("Access Denied");
}

if (!isset($_GET['type']) || !isset($_GET['id']) || !isset($_GET['month'])) {
    die("Invalid Report Request.");
}

$type = $_GET['type']; // 'bp' or 'asm'
$id = intval($_GET['id']);
$month = $conn->real_escape_string($_GET['month']);
$display_month = date('F Y', strtotime($month . '-01'));

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Performance Report - <?php echo $display_month; ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Arial', sans-serif; font-size: 12px; color: #333; background: #e0e0e0; }
        .page {
            width: 210mm;
            min-height: 297mm;
            padding: 20mm;
            margin: 10mm auto;
            background: white;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
        }
        .header { text-align: center; border-bottom: 2px solid #333; padding-bottom: 15px; margin-bottom: 20px; }
        .header h1 { font-size: 24px; color: #2c3e50; text-transform: uppercase; margin-bottom: 5px; }
        .header p { font-size: 14px; color: #555; }
        
        .info-box { display: flex; justify-content: space-between; margin-bottom: 20px; background: #f8f9fa; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0; }
        .info-box div { width: 48%; }
        .info-box h3 { margin-bottom: 8px; color: #1e293b; font-size: 14px; }
        .info-box p { font-size: 13px; line-height: 1.6; }
        .info-box p strong { color: #0f172a; }

        .summary-cards { display: flex; justify-content: space-between; gap: 15px; margin-bottom: 20px; }
        .s-card { flex: 1; background: #fff; border: 1px solid #cbd5e1; border-top: 4px solid #3b82f6; padding: 15px; text-align: center; border-radius: 6px; }
        .s-card h4 { font-size: 11px; color: #64748b; text-transform: uppercase; margin-bottom: 5px; }
        .s-card p { font-size: 20px; font-weight: bold; color: #1e293b; }

        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th { background: #334155; color: white; padding: 10px; font-size: 11px; text-transform: uppercase; text-align: left; }
        td { border-bottom: 1px solid #e2e8f0; padding: 10px; font-size: 12px; }
        tr:nth-child(even) { background: #f8fafc; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        
        .signature { margin-top: 50px; display: flex; justify-content: space-between; }
        .sign-line { width: 200px; border-top: 1px solid #000; text-align: center; padding-top: 5px; font-weight: bold; }

        @media print {
            body { background: white; margin: 0; }
            .page { margin: 0; width: 100%; height: auto; box-shadow: none; border: none; padding: 10mm; }
            .no-print { display: none; }
        }
        .no-print { text-align: center; padding: 15px; background: #1e293b; }
        .btn { background: #ef4444; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; font-weight: bold; cursor: pointer; border: none; font-size: 14px; }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.print()" class="btn">🖨️ Print / Save as PDF</button>
    </div>

    <div class="page">
        <div class="header">
            <h1>Monthly Performance Report</h1>
            <p><strong>Month:</strong> <?php echo $display_month; ?></p>
        </div>

        <?php 
        // ==========================================
        // 1. BRAND PROMOTER (SHOP) REPORT GENERATION
        // ==========================================
        if ($type == 'bp') { 
            $shop = $conn->query("SELECT shop_name, full_name as bp_name, monthly_target FROM users WHERE id=$id")->fetch_assoc();
            
            // Calculate Total Sales
            $sales_q = $conn->query("SELECT SUM(total_amount) as total_sales FROM shop_sales WHERE shop_id = $id AND DATE_FORMAT(sale_date, '%Y-%m') = '$month'");
            $total_sales = $sales_q->fetch_assoc()['total_sales'] ?? 0;
            
            $target = $shop['monthly_target'];
            $achievement = ($target > 0) ? round(($total_sales / $target) * 100, 2) : 0;
            
            // Fetch Attendance
            $att_q = $conn->query("SELECT * FROM bp_attendance WHERE shop_id = $id AND DATE_FORMAT(date, '%Y-%m') = '$month' ORDER BY date ASC");
            $total_days = 0;
            $total_hours = 0;
        ?>
            <div class="info-box">
                <div>
                    <h3>Shop Information</h3>
                    <p><strong>Shop Name:</strong> <?php echo $shop['shop_name']; ?></p>
                    <p><strong>Brand Promoter:</strong> <?php echo $shop['bp_name']; ?></p>
                </div>
                <div style="text-align: right;">
                    <h3>Target vs Achievement</h3>
                    <p><strong>Monthly Target:</strong> ৳<?php echo number_format($target, 2); ?></p>
                    <p><strong>Total Sales:</strong> ৳<?php echo number_format($total_sales, 2); ?></p>
                </div>
            </div>

            <div class="summary-cards">
                <div class="s-card"><h4>Achieved</h4><p style="color: <?php echo ($achievement>=100)?'#16a34a':'#ea580c'; ?>"><?php echo $achievement; ?>%</p></div>
                <div class="s-card" id="c_days"><h4>Days Present</h4><p>0</p></div>
                <div class="s-card" id="c_hrs"><h4>Working Hours</h4><p>0 Hrs</p></div>
                <div class="s-card"><h4>Avg. Daily Sale</h4><p id="c_avg">৳0</p></div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>In Time</th>
                        <th>Out Time</th>
                        <th>Status</th>
                        <th class="text-right">Hours</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    while($row = $att_q->fetch_assoc()) {
                        if($row['status'] == 'rejected') continue; // Skip rejected
                        
                        $total_days++;
                        $in_time = strtotime($row['time_in']);
                        $out_time_raw = $row['time_out'];
                        
                        $auto = false;
                        if (empty($out_time_raw) && $row['date'] < date('Y-m-d')) {
                            // Apply 10 PM Auto Logout Logic for report
                            $out_time_raw = $row['date'] . " 22:00:00";
                            $auto = true;
                        }
                        
                        $out_time = $out_time_raw ? strtotime($out_time_raw) : null;
                        
                        $hrs = 0;
                        if($out_time) {
                            $hrs = round(($out_time - $in_time) / 3600, 1);
                            $total_hours += $hrs;
                        }
                        
                        $stat = ucfirst(str_replace('_', ' ', $row['status']));
                    ?>
                    <tr>
                        <td><?php echo date('d M, Y', strtotime($row['date'])); ?></td>
                        <td><?php echo date('h:i A', $in_time); ?></td>
                        <td><?php echo $out_time ? date('h:i A', $out_time) . ($auto ? ' (Auto)' : '') : 'Working...'; ?></td>
                        <td><?php echo $stat; ?></td>
                        <td class="text-right"><?php echo $hrs > 0 ? $hrs . ' h' : '-'; ?></td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>

            <script>
                // Update JS cards based on loop calc
                document.getElementById('c_days').querySelector('p').innerText = "<?php echo $total_days; ?>";
                document.getElementById('c_hrs').querySelector('p').innerText = "<?php echo $total_hours; ?> Hrs";
                let avg = <?php echo ($total_days > 0) ? round($total_sales / $total_days) : 0; ?>;
                document.getElementById('c_avg').innerText = "৳" + avg.toLocaleString();
            </script>
        
        <?php 
        // ==========================================
        // 2. AREA SALES MANAGER (ASM) REPORT GENERATION
        // ==========================================
        } elseif ($type == 'asm') { 
            $asm = $conn->query("SELECT full_name FROM users WHERE id=$id")->fetch_assoc();
            
            // Calculate Total Sales under ASM
            $sales_q = $conn->query("SELECT SUM(s.total_amount) as total_sales FROM shop_sales s JOIN users u ON s.shop_id = u.id WHERE u.parent_id = $id AND DATE_FORMAT(s.sale_date, '%Y-%m') = '$month'");
            $total_sales = $sales_q->fetch_assoc()['total_sales'] ?? 0;
            
            // Fetch Visits
            $visit_q = $conn->query("SELECT v.*, s.shop_name FROM asm_visits v JOIN users s ON v.shop_id = s.id WHERE v.asm_id = $id AND DATE_FORMAT(v.visit_date, '%Y-%m') = '$month' ORDER BY v.visit_date ASC");
            $total_visits = 0;
            $unique_shops = [];
            $total_duration = 0;
        ?>
            <div class="info-box">
                <div>
                    <h3>Manager Information</h3>
                    <p><strong>Name:</strong> <?php echo $asm['full_name']; ?></p>
                    <p><strong>Role:</strong> Area Manager / Supervisor</p>
                </div>
                <div style="text-align: right;">
                    <h3>Area Performance</h3>
                    <p><strong>Total Area Sales:</strong> ৳<?php echo number_format($total_sales, 2); ?></p>
                </div>
            </div>

            <div class="summary-cards" style="border-top-color: #8b5cf6;">
                <div class="s-card" style="border-top-color: #8b5cf6;"><h4>Total Area Sales</h4><p class="text-blue-600">৳<?php echo number_format($total_sales); ?></p></div>
                <div class="s-card" style="border-top-color: #8b5cf6;" id="c_visits"><h4>Total Visits</h4><p>0</p></div>
                <div class="s-card" style="border-top-color: #8b5cf6;" id="c_shops"><h4>Unique Shops Visited</h4><p>0</p></div>
                <div class="s-card" style="border-top-color: #8b5cf6;" id="c_duration"><h4>Total Time in Shops</h4><p>0 Hrs</p></div>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Shop Visited</th>
                        <th>Check In</th>
                        <th>Check Out</th>
                        <th class="text-right">Duration</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    while($row = $visit_q->fetch_assoc()) {
                        $total_visits++;
                        $unique_shops[$row['shop_id']] = true;
                        
                        $t_in = strtotime($row['time_in']);
                        $t_out = $row['time_out'] ? strtotime($row['time_out']) : null;
                        
                        $duration = "-";
                        if ($t_out) {
                            $diff = $t_out - $t_in;
                            $total_duration += $diff;
                            $mins = floor($diff / 60);
                            $hrs = floor($mins / 60);
                            $rem_mins = $mins % 60;
                            $duration = ($hrs > 0 ? "{$hrs}h " : "") . "{$rem_mins}m";
                        }
                    ?>
                    <tr>
                        <td><?php echo date('d M, Y', strtotime($row['visit_date'])); ?></td>
                        <td><strong><?php echo $row['shop_name']; ?></strong></td>
                        <td><?php echo date('h:i A', $t_in); ?></td>
                        <td><?php echo $t_out ? date('h:i A', $t_out) : 'Ongoing'; ?></td>
                        <td class="text-right"><?php echo $duration; ?></td>
                    </tr>
                    <?php } ?>
                </tbody>
            </table>

            <script>
                document.getElementById('c_visits').querySelector('p').innerText = "<?php echo $total_visits; ?>";
                document.getElementById('c_shops').querySelector('p').innerText = "<?php echo count($unique_shops); ?>";
                let t_hrs = Math.floor(<?php echo $total_duration; ?> / 3600);
                let t_mins = Math.floor((<?php echo $total_duration; ?> % 3600) / 60);
                document.getElementById('c_duration').querySelector('p').innerText = t_hrs + "h " + t_mins + "m";
            </script>
        <?php } ?>

        <div class="signature">
            <div class="sign-line">Employee Signature</div>
            <div class="sign-line">Admin Approval</div>
        </div>
    </div>
</body>
</html>