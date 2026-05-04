<?php
ob_start();
session_start();

// 🔥 SUPER FIX: Strictly set PHP to Bangladesh Timezone
date_default_timezone_set('Asia/Dhaka');

include 'db.php';
mysqli_report(MYSQLI_REPORT_OFF);

// 🔥 SUPER FIX: Force MySQL to use BD Timezone (+06:00)
$conn->query("SET time_zone = '+06:00'");

// 🔥 STRICT PERMISSION CHECK 🔥
$active_perms = $_SESSION['perms'] ?? [];
if (!isset($_SESSION['user_id']) || empty($active_perms['menu_att'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];
$message = "";

// =================================================================
// 🛠️ AUTO-HEAL (Safe Queries for All Tables)
// =================================================================
$conn->query("CREATE TABLE IF NOT EXISTS bp_attendance (
    id INT AUTO_INCREMENT PRIMARY KEY, shop_id INT, date DATE, time_in DATETIME, time_out DATETIME NULL,
    status ENUM('present', 'manual_request', 'approved', 'rejected') DEFAULT 'present',
    request_time TIME NULL, note TEXT NULL, lat DECIMAL(10,8) NULL, lng DECIMAL(10,8) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$check_out_col = $conn->query("SHOW COLUMNS FROM bp_attendance LIKE 'time_out'");
if ($check_out_col && $check_out_col->num_rows == 0) {
    $conn->query("ALTER TABLE bp_attendance ADD COLUMN time_out DATETIME NULL AFTER time_in");
}

$check_lat = $conn->query("SHOW COLUMNS FROM users LIKE 'target_lat'");
if ($check_lat && $check_lat->num_rows == 0) {
    $conn->query("ALTER TABLE users ADD COLUMN target_lat DECIMAL(10,8) NULL");
    $conn->query("ALTER TABLE users ADD COLUMN target_lng DECIMAL(10,8) NULL");
}

$conn->query("CREATE TABLE IF NOT EXISTS asm_visits (
    id INT AUTO_INCREMENT PRIMARY KEY, asm_id INT, shop_id INT, visit_date DATE, time_in DATETIME, time_out DATETIME NULL,
    lat DECIMAL(10,8) NULL, lng DECIMAL(10,8) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

// 🔥 TABLES FOR ORDER REQUEST SYSTEM 🔥
$conn->query("CREATE TABLE IF NOT EXISTS order_requests (
    id INT AUTO_INCREMENT PRIMARY KEY, asm_id INT, shop_id INT, status ENUM('pending', 'processed', 'rejected') DEFAULT 'pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");

$conn->query("CREATE TABLE IF NOT EXISTS order_request_items (
    id INT AUTO_INCREMENT PRIMARY KEY, request_id INT, product_id INT, quantity INT, FOREIGN KEY (request_id) REFERENCES order_requests(id) ON DELETE CASCADE
)");

// === HANDLE ACTIONS ===
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // 1. SET SHOP LOCATION
    if (isset($_POST['set_location'])) {
        $loc_shop_id = $_POST['shop_id'];
        $lat = $_POST['lat'];
        $lng = $_POST['lng'];

        if (!empty($lat) && !empty($lng)) {
            $stmt = $conn->prepare("UPDATE users SET target_lat = ?, target_lng = ? WHERE id = ?");
            $stmt->bind_param("ddi", $lat, $lng, $loc_shop_id);
            if ($stmt->execute()) {
                $message = "<div class='bg-green-100 text-green-700 p-4 rounded-xl mb-4 shadow-sm'><i class='fa-solid fa-location-dot mr-2'></i> Shop Location Updated Successfully!</div>";
            }
        }
    }

    // 2. HANDLE ATTENDANCE ACCEPT/DECLINE
    if (isset($_POST['action_attendance'])) {
        $att_id = intval($_POST['att_id']);
        $action = $_POST['action']; 
        $admin_note = $conn->real_escape_string($_POST['admin_note']);

        $curr_q = $conn->query("SELECT note FROM bp_attendance WHERE id = $att_id");
        $curr_note = ($curr_q && $curr_q->num_rows > 0) ? ($curr_q->fetch_assoc()['note'] ?? '') : '';
        $new_note = $curr_note . " | Admin: " . $admin_note;

        $stmt = $conn->prepare("UPDATE bp_attendance SET status = ?, note = ? WHERE id = ?");
        $stmt->bind_param("ssi", $action, $new_note, $att_id);
        if ($stmt->execute()) {
            $color = $action == 'approved' ? 'green' : 'red';
            $message = "<div class='bg-{$color}-100 text-{$color}-700 p-4 rounded-xl mb-4 shadow-sm'><i class='fa-solid fa-check-circle mr-2'></i> Request " . ucfirst($action) . " successfully!</div>";
        }
    }
    
    // 3. REJECT ORDER REQUEST
    if (isset($_POST['reject_order'])) {
        $req_id = intval($_POST['request_id']);
        $conn->query("UPDATE order_requests SET status = 'rejected' WHERE id = $req_id");
        $message = "<div class='bg-red-100 text-red-700 p-4 rounded-xl mb-4 shadow-sm font-bold'><i class='fa-solid fa-xmark mr-2'></i> Order Request Rejected!</div>";
    }
}

// === DATA PREPARATION & FILTERS ===
$active_tab = $_REQUEST['tab'] ?? 'location';

$bp_report_shop = $_REQUEST['bp_shop'] ?? '';
$bp_report_month = $_REQUEST['bp_month'] ?? date('Y-m');

$asm_report_user = $_REQUEST['asm_user'] ?? '';
$asm_report_month = $_REQUEST['asm_month'] ?? date('Y-m');

// Safe Shop Fetching
$my_shops = [];
$shops_q = $conn->query("SELECT id, shop_name, full_name, target_lat, target_lng FROM users WHERE role = 'shop' ORDER BY shop_name ASC");
if ($shops_q) { while ($s = $shops_q->fetch_assoc()) { $my_shops[] = $s; } }

// Safe ASM Fetching
$asms_sups = [];
$q = $conn->query("SELECT id, full_name, role FROM users WHERE role IN ('asm', 'supervisor') ORDER BY role ASC");
if ($q) { while($r = $q->fetch_assoc()) { $asms_sups[] = $r; } }

// FETCH PENDING ORDER REQUESTS
$pending_orders = [];
$po_q = $conn->query("
    SELECT o.id, o.created_at, a.full_name as asm_name, s.shop_name,
           (SELECT COUNT(*) FROM order_request_items WHERE request_id = o.id) as item_count
    FROM order_requests o
    JOIN users a ON o.asm_id = a.id
    JOIN users s ON o.shop_id = s.id
    WHERE o.status = 'pending'
    ORDER BY o.id DESC
");
if($po_q) { while($r = $po_q->fetch_assoc()) { $pending_orders[] = $r; } }

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Locations & Orders</title>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <style>
        [x-cloak] { display: none !important; }
        .tab-btn.active { background-color: #1e293b; color: white; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); }
        .tab-btn { color: #64748b; background: transparent; }
        .tab-btn:hover:not(.active) { background-color: #f1f5f9; }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased" x-data="{ tab: '<?php echo htmlspecialchars($active_tab, ENT_QUOTES); ?>' }">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-4 md:p-6 pt-24 md:pt-6 min-h-screen">
        
        <div class="mb-6">
            <h1 class="text-3xl font-bold text-slate-800"><i class="fa-solid fa-map-location-dot text-blue-600 mr-2"></i> Location & Orders</h1>
            <p class="text-slate-500 mt-1">Manage shop GPS, track visits, and process ASM orders.</p>
        </div>

        <?php echo $message; ?>

        <!-- TABS NAVIGATION -->
        <div class="flex flex-wrap gap-2 mb-6 bg-white p-2 rounded-xl shadow-sm border border-slate-200 w-fit">
            <button @click="tab = 'location'" :class="tab == 'location' ? 'active' : ''" class="tab-btn px-5 py-2.5 rounded-lg font-bold text-sm transition-all flex items-center gap-2">
                <i class="fa-solid fa-location-crosshairs"></i> Set Locations
            </button>
            <button @click="tab = 'bp_report'" :class="tab == 'bp_report' ? 'active' : ''" class="tab-btn px-5 py-2.5 rounded-lg font-bold text-sm transition-all flex items-center gap-2">
                <i class="fa-solid fa-user-clock"></i> BP Attendance
            </button>
            <button @click="tab = 'asm_report'" :class="tab == 'asm_report' ? 'active' : ''" class="tab-btn px-5 py-2.5 rounded-lg font-bold text-sm transition-all flex items-center gap-2">
                <i class="fa-solid fa-route"></i> ASM Visits
            </button>
            <!-- 🔥 NEW ORDER REQUESTS TAB 🔥 -->
            <button @click="tab = 'order_req'" :class="tab == 'order_req' ? 'active bg-blue-600' : 'text-blue-600 bg-blue-50'" class="tab-btn px-5 py-2.5 rounded-lg font-bold text-sm transition-all flex items-center gap-2">
                <i class="fa-solid fa-cart-arrow-down"></i> Order Requests
                <?php if(count($pending_orders) > 0): ?>
                    <span class="bg-red-500 text-white text-[10px] px-2 py-0.5 rounded-full ml-1 animate-pulse"><?php echo count($pending_orders); ?></span>
                <?php endif; ?>
            </button>
        </div>

        <!-- ============================================== -->
        <!-- TAB 1: SET SHOP LOCATIONS -->
        <!-- ============================================== -->
        <div x-cloak x-show="tab == 'location'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-1 bg-white p-6 rounded-2xl shadow-sm border border-slate-200 h-fit">
                <h3 class="font-bold text-lg mb-4 text-slate-800"><i class="fa-solid fa-thumbtack text-red-500 mr-2"></i> Update Coordinates</h3>
                <form method="post" class="space-y-4">
                    <input type="hidden" name="tab" value="location">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Select Shop</label>
                        <select name="shop_id" id="loc_shop" required class="w-full p-3 border border-slate-200 rounded-xl focus:border-blue-500 bg-slate-50 outline-none" onchange="loadShopCoords(this)">
                            <option value="">-- Choose Shop --</option>
                            <?php foreach($my_shops as $s): ?>
                                <option value="<?php echo $s['id']; ?>" data-lat="<?php echo htmlspecialchars($s['target_lat'] ?? ''); ?>" data-lng="<?php echo htmlspecialchars($s['target_lng'] ?? ''); ?>">
                                    <?php echo htmlspecialchars($s['shop_name']); ?> (BP: <?php echo htmlspecialchars($s['full_name']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Latitude</label>
                        <input type="text" name="lat" id="inp_lat" required class="w-full p-3 border border-slate-200 rounded-xl focus:border-blue-500 bg-slate-50 outline-none font-mono text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Longitude</label>
                        <input type="text" name="lng" id="inp_lng" required class="w-full p-3 border border-slate-200 rounded-xl focus:border-blue-500 bg-slate-50 outline-none font-mono text-sm">
                    </div>
                    <button type="submit" name="set_location" class="w-full py-4 bg-blue-600 text-white font-bold rounded-xl shadow-lg hover:bg-blue-700 transition-transform active:scale-95 mt-4">
                        Save Location
                    </button>
                </form>
            </div>

            <div class="lg:col-span-2 bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 bg-slate-50 border-b border-slate-100"><h3 class="font-bold text-slate-700">Current Shop Locations</h3></div>
                <div class="overflow-x-auto p-0">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-white text-xs uppercase text-slate-400">
                            <tr><th class="p-4 border-b">Shop Name</th><th class="p-4 border-b">Latitude</th><th class="p-4 border-b">Longitude</th><th class="p-4 border-b text-center">Status</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php foreach($my_shops as $s): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="p-4 font-bold text-slate-700"><?php echo htmlspecialchars($s['shop_name']); ?></td>
                                <td class="p-4 font-mono text-slate-500"><?php echo $s['target_lat'] ?: '-'; ?></td>
                                <td class="p-4 font-mono text-slate-500"><?php echo $s['target_lng'] ?: '-'; ?></td>
                                <td class="p-4 text-center">
                                    <?php if($s['target_lat']): ?>
                                        <span class="bg-green-100 text-green-700 px-2 py-1 rounded text-[10px] font-bold uppercase"><i class="fa-solid fa-check"></i> Set</span>
                                    <?php else: ?>
                                        <span class="bg-red-100 text-red-700 px-2 py-1 rounded text-[10px] font-bold uppercase"><i class="fa-solid fa-xmark"></i> Not Set</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- TAB 2: BP ATTENDANCE REPORT -->
        <!-- ============================================== -->
        <div x-cloak x-show="tab == 'bp_report'">
            <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-6 flex flex-col md:flex-row justify-between items-center gap-4">
                <form method="get" class="flex flex-wrap gap-4 items-end w-full md:w-auto">
                    <input type="hidden" name="tab" value="bp_report"> 
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Shop</label>
                        <select name="bp_shop" class="p-2.5 border border-slate-200 rounded-lg outline-none w-48 text-sm">
                            <option value="">-- Select Shop --</option>
                            <?php foreach($my_shops as $s): ?>
                                <option value="<?php echo $s['id']; ?>" <?php echo ($bp_report_shop == $s['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($s['shop_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Month</label>
                        <input type="month" name="bp_month" value="<?php echo htmlspecialchars($bp_report_month); ?>" class="p-2.5 border border-slate-200 rounded-lg outline-none text-sm">
                    </div>
                    <button type="submit" class="bg-slate-800 text-white px-5 py-2.5 rounded-lg font-bold hover:bg-slate-900 transition-colors text-sm">Filter Report</button>
                </form>

                <?php if (!empty($bp_report_shop)): ?>
                    <a href="print_performance.php?type=bp&id=<?php echo htmlspecialchars($bp_report_shop); ?>&month=<?php echo htmlspecialchars($bp_report_month); ?>" target="_blank" class="bg-red-500 hover:bg-red-600 text-white px-5 py-2.5 rounded-lg font-bold text-sm shadow-md transition-all hover:-translate-y-1 flex items-center gap-2">
                        <i class="fa-solid fa-file-pdf"></i> Generate PDF
                    </a>
                <?php endif; ?>
            </div>

            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-blue-50 text-blue-800 text-xs font-bold uppercase">
                            <tr>
                                <th class="p-4 border-b">Date</th>
                                <th class="p-4 border-b">Time In</th>
                                <th class="p-4 border-b">Time Out</th>
                                <th class="p-4 border-b text-center">Status</th>
                                <th class="p-4 border-b">Remarks & Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php 
                            if (!empty($bp_report_shop)) {
                                $safe_shop = intval($bp_report_shop);
                                $safe_month = $conn->real_escape_string($bp_report_month);
                                
                                $sql = "SELECT * FROM bp_attendance WHERE shop_id = $safe_shop AND DATE_FORMAT(date, '%Y-%m') = '$safe_month' ORDER BY date ASC";
                                $res = $conn->query($sql);
                                
                                if($res && $res->num_rows > 0) {
                                    $today_str = date('Y-m-d');
                                    while($row = $res->fetch_assoc()) {
                                        // 🕰️ Fixed BD Time Formatting
                                        $ti_dt = new DateTime($row['time_in']);
                                        $time_in_display = $ti_dt->format('h:i A');

                                        $time_out_display = "-";
                                        $time_out_raw = $row['time_out'];
                                        
                                        if (empty($time_out_raw)) {
                                            if ($row['date'] < $today_str) {
                                                $time_out_display = "10:00 PM <span class='text-[10px] text-red-500 font-bold'>(Auto)</span>";
                                            } else {
                                                $time_out_display = "<span class='text-green-500 font-medium italic'>Working...</span>";
                                            }
                                        } else {
                                            $to_dt = new DateTime($time_out_raw);
                                            $time_out_display = $to_dt->format('h:i A');
                                        }
                                        
                                        $st = $row['status'];
                                        if($st == 'present') $badge = "<span class='bg-green-100 text-green-700 px-2 py-1 rounded text-[11px] font-bold'>Verified GPS</span>";
                                        elseif($st == 'manual_request') $badge = "<span class='bg-orange-100 text-orange-700 px-2 py-1 rounded text-[11px] font-bold'>Pending Request</span>";
                                        elseif($st == 'approved') $badge = "<span class='bg-blue-100 text-blue-700 px-2 py-1 rounded text-[11px] font-bold'>Approved</span>";
                                        else $badge = "<span class='bg-red-100 text-red-700 px-2 py-1 rounded text-[11px] font-bold'>Rejected</span>";
                                        ?>
                                        <tr class="hover:bg-slate-50">
                                            <td class="p-4 font-medium text-slate-700"><?php echo date('d M, Y', strtotime($row['date'])); ?></td>
                                            <td class="p-4 font-bold text-slate-600"><?php echo $time_in_display; ?></td>
                                            <td class="p-4 font-bold text-slate-600"><?php echo $time_out_display; ?></td>
                                            <td class="p-4 text-center"><?php echo $badge; ?></td>
                                            <td class="p-4 text-xs text-slate-500 flex items-center gap-2">
                                                <div class="max-w-[200px] truncate" title="<?php echo htmlspecialchars($row['note'] ?? ''); ?>"><?php echo htmlspecialchars($row['note'] ?? '') ?: '-'; ?></div>
                                                
                                                <?php if($st == 'manual_request'): ?>
                                                    <form method="post" style="display:inline;" onsubmit="return handleAttAction(this, 'approved')">
                                                        <input type="hidden" name="att_id" value="<?php echo $row['id']; ?>">
                                                        <input type="hidden" name="action" value="approved">
                                                        <input type="hidden" name="admin_note" class="admin-note-input">
                                                        <input type="hidden" name="tab" value="bp_report">
                                                        <input type="hidden" name="bp_shop" value="<?php echo htmlspecialchars($bp_report_shop); ?>">
                                                        <input type="hidden" name="bp_month" value="<?php echo htmlspecialchars($bp_report_month); ?>">
                                                        <button type="submit" name="action_attendance" class="bg-green-500 text-white p-1.5 rounded hover:bg-green-600"><i class="fa-solid fa-check"></i></button>
                                                    </form>
                                                    <form method="post" style="display:inline;" onsubmit="return handleAttAction(this, 'rejected')">
                                                        <input type="hidden" name="att_id" value="<?php echo $row['id']; ?>">
                                                        <input type="hidden" name="action" value="rejected">
                                                        <input type="hidden" name="admin_note" class="admin-note-input">
                                                        <input type="hidden" name="tab" value="bp_report">
                                                        <input type="hidden" name="bp_shop" value="<?php echo htmlspecialchars($bp_report_shop); ?>">
                                                        <input type="hidden" name="bp_month" value="<?php echo htmlspecialchars($bp_report_month); ?>">
                                                        <button type="submit" name="action_attendance" class="bg-red-500 text-white p-1.5 rounded hover:bg-red-600"><i class="fa-solid fa-xmark"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php
                                    }
                                } else echo "<tr><td colspan='5' class='p-8 text-center text-slate-400 italic'>No attendance records found for this month.</td></tr>";
                            } else echo "<tr><td colspan='5' class='p-8 text-center text-slate-400'>Select a shop to view report.</td></tr>";
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- TAB 3: ASM / SUPERVISOR VISIT REPORT -->
        <!-- ============================================== -->
        <div x-cloak x-show="tab == 'asm_report'">
            <div class="bg-white p-4 rounded-2xl shadow-sm border border-slate-200 mb-6 flex flex-col md:flex-row justify-between items-center gap-4">
                <form method="get" class="flex flex-wrap gap-4 items-end w-full md:w-auto">
                    <input type="hidden" name="tab" value="asm_report">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">ASM / Supervisor</label>
                        <select name="asm_user" class="p-2.5 border border-slate-200 rounded-lg outline-none w-48 text-sm">
                            <option value="">-- Select Person --</option>
                            <?php foreach($asms_sups as $a): ?>
                                <option value="<?php echo $a['id']; ?>" <?php echo ($asm_report_user == $a['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($a['full_name']); ?> (<?php echo strtoupper($a['role']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Month</label>
                        <input type="month" name="asm_month" value="<?php echo htmlspecialchars($asm_report_month); ?>" class="p-2.5 border border-slate-200 rounded-lg outline-none text-sm">
                    </div>
                    <button type="submit" class="bg-purple-600 text-white px-5 py-2.5 rounded-lg font-bold hover:bg-purple-700 transition-colors text-sm">Generate</button>
                </form>

                <?php if (!empty($asm_report_user)): ?>
                    <a href="print_performance.php?type=asm&id=<?php echo htmlspecialchars($asm_report_user); ?>&month=<?php echo htmlspecialchars($asm_report_month); ?>" target="_blank" class="bg-red-500 hover:bg-red-600 text-white px-5 py-2.5 rounded-lg font-bold text-sm shadow-md transition-all hover:-translate-y-1 flex items-center gap-2">
                        <i class="fa-solid fa-file-pdf"></i> Generate PDF
                    </a>
                <?php endif; ?>
            </div>

            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-purple-50 text-purple-800 text-xs font-bold uppercase">
                            <tr>
                                <th class="p-4 border-b border-purple-100">Date</th>
                                <th class="p-4 border-b border-purple-100">Shop Visited</th>
                                <th class="p-4 border-b border-purple-100 text-center">Time In</th>
                                <th class="p-4 border-b border-purple-100 text-center">Time Out</th>
                                <th class="p-4 border-b border-purple-100 text-right">Duration</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php 
                            if (!empty($asm_report_user)) {
                                $safe_asm = intval($asm_report_user);
                                $safe_month = $conn->real_escape_string($asm_report_month);

                                $sql = "SELECT v.*, s.shop_name 
                                        FROM asm_visits v 
                                        JOIN users s ON v.shop_id = s.id 
                                        WHERE v.asm_id = $safe_asm AND DATE_FORMAT(v.visit_date, '%Y-%m') = '$safe_month' 
                                        ORDER BY v.visit_date ASC, v.time_in ASC";
                                $res = $conn->query($sql);
                                
                                if($res && $res->num_rows > 0) {
                                    while($row = $res->fetch_assoc()) {
                                        $t_in_dt = new DateTime($row['time_in']);
                                        
                                        $duration = "-";
                                        if ($row['time_out']) {
                                            $t_out_dt = new DateTime($row['time_out']);
                                            $diff = $t_out_dt->getTimestamp() - $t_in_dt->getTimestamp();
                                            $mins = floor($diff / 60);
                                            $hrs = floor($mins / 60);
                                            $rem_mins = $mins % 60;
                                            $duration = ($hrs > 0 ? "{$hrs}h " : "") . "{$rem_mins}m";
                                            $time_out_str = $t_out_dt->format('h:i A');
                                        } else {
                                            $time_out_str = '<span class="text-orange-500 text-xs italic">Ongoing</span>';
                                        }
                                        ?>
                                        <tr class="hover:bg-slate-50">
                                            <td class="p-4 font-medium text-slate-700"><?php echo date('d M, Y', strtotime($row['visit_date'])); ?></td>
                                            <td class="p-4 font-bold text-slate-800"><?php echo htmlspecialchars($row['shop_name']); ?></td>
                                            <td class="p-4 text-center text-slate-600 font-mono"><?php echo $t_in_dt->format('h:i A'); ?></td>
                                            <td class="p-4 text-center text-slate-600 font-mono"><?php echo $time_out_str; ?></td>
                                            <td class="p-4 text-right font-bold text-purple-600"><?php echo $duration; ?></td>
                                        </tr>
                                        <?php
                                    }
                                } else echo "<tr><td colspan='5' class='p-8 text-center text-slate-400 italic'>No visit logs found for this user in selected month.</td></tr>";
                            } else echo "<tr><td colspan='5' class='p-8 text-center text-slate-400'>Select ASM/Supervisor to view report.</td></tr>";
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- 🔥 TAB 4: ORDER REQUESTS (NEW FOR ASM ORDERS) 🔥 -->
        <!-- ============================================== -->
        <div x-cloak x-show="tab == 'order_req'">
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 bg-blue-50 border-b border-blue-100 flex justify-between items-center">
                    <h3 class="font-bold text-blue-800"><i class="fa-solid fa-cart-arrow-down mr-2"></i> Pending Orders from Field</h3>
                </div>
                <div class="overflow-x-auto p-0">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-white text-xs uppercase text-slate-400 border-b border-slate-200">
                            <tr>
                                <th class="p-4 border-b">Time Received</th>
                                <th class="p-4 border-b">Requested By (ASM)</th>
                                <th class="p-4 border-b">For Shop</th>
                                <th class="p-4 border-b text-center">Items Count</th>
                                <th class="p-4 border-b text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php if(empty($pending_orders)): ?>
                                <tr><td colspan="5" class="p-12 text-center text-slate-400 italic font-medium"><i class="fa-solid fa-box-open text-3xl mb-2 opacity-50 block"></i> No pending orders right now.</td></tr>
                            <?php else: foreach($pending_orders as $req): ?>
                            <tr class="hover:bg-blue-50 transition-colors">
                                <td class="p-4 font-mono text-slate-500 text-xs"><?php echo date('d M, h:i A', strtotime($req['created_at'])); ?></td>
                                <td class="p-4 font-bold text-slate-700"><?php echo htmlspecialchars($req['asm_name']); ?></td>
                                <td class="p-4 font-bold text-blue-700"><i class="fa-solid fa-store mr-1 text-blue-400"></i> <?php echo htmlspecialchars($req['shop_name']); ?></td>
                                <td class="p-4 text-center">
                                    <span class="bg-slate-100 text-slate-600 px-3 py-1 rounded-full font-black text-xs"><?php echo $req['item_count']; ?> Items</span>
                                </td>
                                <td class="p-4 text-center flex justify-center gap-2">
                                    <!-- Send to Invoice Generator -->
                                    <a href="invoice.php?req_id=<?php echo $req['id']; ?>" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-xs font-bold transition-all shadow-sm flex items-center gap-1 active:scale-95">
                                        <i class="fa-solid fa-file-invoice-dollar"></i> Create Invoice
                                    </a>
                                    
                                    <!-- Reject Form -->
                                    <form method="post" onsubmit="return confirm('Are you sure you want to reject and delete this order request?');">
                                        <input type="hidden" name="tab" value="order_req">
                                        <input type="hidden" name="request_id" value="<?php echo $req['id']; ?>">
                                        <button type="submit" name="reject_order" class="bg-red-50 hover:bg-red-500 hover:text-white text-red-500 px-3 py-2 rounded-lg text-xs font-bold transition-colors border border-red-100 shadow-sm">
                                            <i class="fa-solid fa-xmark"></i> Reject
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </main>

    <!-- JS FOR SETTING LOCATION AND ACCEPT/DECLINE PROMPT -->
    <script>
        function loadShopCoords(select) {
            if(select.value === "") {
                document.getElementById('inp_lat').value = '';
                document.getElementById('inp_lng').value = '';
                return;
            }
            const opt = select.options[select.selectedIndex];
            document.getElementById('inp_lat').value = opt.getAttribute('data-lat') || '';
            document.getElementById('inp_lng').value = opt.getAttribute('data-lng') || '';
        }

        function getCurrentGPS() {
            if(navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    (position) => {
                        document.getElementById('inp_lat').value = position.coords.latitude.toFixed(8);
                        document.getElementById('inp_lng').value = position.coords.longitude.toFixed(8);
                    },
                    (error) => {
                        alert("GPS Error. Make sure location permissions are enabled.");
                    },
                    { enableHighAccuracy: true }
                );
            } else {
                alert("Geolocation is not supported by this browser.");
            }
        }

        function handleAttAction(form, type) {
            let reason = prompt(type === 'approved' ? "Reason for Approval (Optional):" : "Reason for Rejection:");
            if (type === 'rejected' && (reason === null || reason.trim() === '')) {
                alert("Please provide a reason for rejecting the attendance.");
                return false;
            }
            form.querySelector('.admin-note-input').value = reason ? reason : (type === 'approved' ? 'Approved by Admin' : 'Rejected by Admin');
            return true;
        }
    </script>
</body>
</html>