<?php
/**
 * ShadowGlow Skincare — Mobile App API
 * File: app_api.php  (root এ রাখুন, db.php এর পাশে)
 * 
 * সব request: POST  /app_api.php?action=ACTION_NAME
 * Body: JSON
 * Response: JSON  { success: true/false, ... }
 */

ob_start();
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }

mysqli_report(MYSQLI_REPORT_OFF);
include 'db.php';

$action = $_GET['action'] ?? '';
$body   = json_decode(file_get_contents('php://input'), true) ?? [];

// ── helper ─────────────────────────────────────────────────────────
function res($data) { echo json_encode($data, JSON_UNESCAPED_UNICODE); ob_end_flush(); exit(); }
function ok($extra = [])  { res(array_merge(['success' => true],  $extra)); }
function err($msg)        { res(['success' => false, 'error' => $msg]); }
function safe($v)         { global $conn; return $conn->real_escape_string($v); }

// ══════════════════════════════════════════════════════════════════
// 🔐 LOGIN
// ══════════════════════════════════════════════════════════════════
if ($action === 'login') {
    $username = safe($body['username'] ?? '');
    $password = $body['password'] ?? '';

    $q = $conn->query("SELECT * FROM users WHERE username = '$username' LIMIT 1");
    if (!$q || $q->num_rows === 0) err("ভুল Username বা Password");
    $u = $q->fetch_assoc();
    if (!password_verify($password, $u['password'])) err("ভুল Username বা Password");
    if (!in_array($u['role'], ['shop', 'asm', 'admin'])) err("এই role-এর জন্য app নেই");

    unset($u['password']);
    ok(['user' => $u]);
}

// ══════════════════════════════════════════════════════════════════
// 🛍️ BP DASHBOARD
// ══════════════════════════════════════════════════════════════════
if ($action === 'bp_dashboard') {
    $shop_id = (int)($body['shop_id'] ?? 0);
    if (!$shop_id) err("shop_id প্রয়োজন");

    $today      = date('Y-m-d');
    $month_start = date('Y-m-01');
    $month_end   = date('Y-m-t');

    // attendance check
    $att = $conn->query("SELECT id FROM bp_attendance WHERE shop_id=$shop_id AND date='$today'");
    $needs_attendance = ($att && $att->num_rows === 0);

    // balance
    $uq = $conn->query("SELECT current_balance, shop_name, full_name, target_lat, target_lng FROM users WHERE id=$shop_id");
    $ui = $uq ? $uq->fetch_assoc() : [];

    // today sale
    $ts = $conn->query("SELECT COALESCE(SUM(total_amount),0) as t FROM shop_sales WHERE shop_id=$shop_id AND DATE(sale_date)='$today'");
    $today_sale = $ts ? (float)$ts->fetch_assoc()['t'] : 0;

    // monthly sale
    $ms = $conn->query("SELECT COALESCE(SUM(total_amount),0) as t FROM shop_sales WHERE shop_id=$shop_id AND DATE(sale_date) BETWEEN '$month_start' AND '$month_end'");
    $monthly_sale = $ms ? (float)$ms->fetch_assoc()['t'] : 0;

    ok([
        'needs_attendance' => $needs_attendance,
        'balance'    => (float)($ui['current_balance'] ?? 0),
        'today_sale' => $today_sale,
        'monthly_sale' => $monthly_sale,
        'shop_name'  => $ui['shop_name'] ?? '',
        'full_name'  => $ui['full_name'] ?? '',
        'target_lat' => $ui['target_lat'] ?? null,
        'target_lng' => $ui['target_lng'] ?? null,
    ]);
}

// ══════════════════════════════════════════════════════════════════
// 📍 BP ATTENDANCE
// ══════════════════════════════════════════════════════════════════
if ($action === 'bp_attendance') {
    $shop_id = (int)($body['shop_id'] ?? 0);
    $type    = $body['type'] ?? 'gps'; // gps | manual
    $today   = date('Y-m-d');

    // already given today?
    $ck = $conn->query("SELECT id FROM bp_attendance WHERE shop_id=$shop_id AND date='$today'");
    if ($ck && $ck->num_rows > 0) err("আজকে ইতিমধ্যে attendance দেওয়া হয়েছে");

    if ($type === 'gps') {
        $lat = (float)($body['lat'] ?? 0);
        $lng = (float)($body['lng'] ?? 0);
        $time_in = date('Y-m-d H:i:s', strtotime('-4 minutes'));

        $stmt = $conn->prepare("INSERT INTO bp_attendance (shop_id, date, time_in, status, lat, lng) VALUES (?,?,?,'present',?,?)");
        $stmt->bind_param("issdd", $shop_id, $today, $time_in, $lat, $lng);
        $stmt->execute();
        ok(['message' => 'Attendance recorded']);
    } else {
        $req_time  = safe($body['manual_time'] ?? '');
        $note      = safe($body['note'] ?? '');
        $base_dt   = $today . ' ' . $req_time . ':00';
        $time_in   = date('Y-m-d H:i:s', strtotime($base_dt . ' -4 minutes'));

        $stmt = $conn->prepare("INSERT INTO bp_attendance (shop_id, date, time_in, status, request_time, note) VALUES (?,?,?,'manual_request',?,?)");
        $stmt->bind_param("issss", $shop_id, $today, $time_in, $req_time, $note);
        $stmt->execute();
        ok(['message' => 'Manual request submitted']);
    }
}

// ══════════════════════════════════════════════════════════════════
// 📦 BP STOCK
// ══════════════════════════════════════════════════════════════════
if ($action === 'bp_stock') {
    $shop_id = (int)($body['shop_id'] ?? 0);
    $q = $conn->query("
        SELECT ss.quantity, p.id as pid, p.name, p.item_no,
               IFNULL(p.buy_price,0) as buy_price,
               IFNULL(p.sell_price,0) as sell_price,
               IFNULL(p.image,'default.png') as image
        FROM shop_stocks ss
        JOIN products p ON ss.product_id = p.id
        WHERE ss.shop_id=$shop_id AND ss.quantity > 0
        ORDER BY p.name
    ");
    $products = [];
    if ($q) { while ($r = $q->fetch_assoc()) $products[] = $r; }
    ok(['products' => $products]);
}

// ══════════════════════════════════════════════════════════════════
// 🛒 BP POS SALE
// ══════════════════════════════════════════════════════════════════
if ($action === 'bp_pos_sale') {
    $shop_id   = (int)($body['shop_id'] ?? 0);
    $items     = $body['items'] ?? [];
    $cust_name  = safe($body['customer_name'] ?? '');
    $cust_phone = safe($body['customer_phone'] ?? '');

    if (empty($items)) err("Cart খালি");

    $conn->begin_transaction();
    try {
        $sale_ref = "POS-" . time();
        $inv_no   = "INV-" . date('Ymd') . "-" . rand(100, 999);
        $date     = date('Y-m-d H:i:s');
        $total    = 0;

        $stmt_inv = $conn->prepare("INSERT INTO invoices (shop_id, invoice_no, invoice_date, total_mrp, discount_amount, final_amount) VALUES (?,?,?,0,0,0)");
        $stmt_inv->bind_param("iss", $shop_id, $inv_no, $date);
        $stmt_inv->execute();
        $invoice_id = $conn->insert_id;

        foreach ($items as $item) {
            $pid   = (int)$item['p_id'];
            $qty   = (int)$item['p_qty'];
            $price = (float)$item['p_price'];
            $sub   = $qty * $price;

            // stock check
            $ck = $conn->query("SELECT quantity FROM shop_stocks WHERE shop_id=$shop_id AND product_id=$pid");
            $curr_qty = ($ck && $ck->num_rows > 0) ? (int)$ck->fetch_assoc()['quantity'] : 0;
            if ($qty > $curr_qty) throw new Exception("Stock শেষ! Product ID: $pid (আছে: $curr_qty)");

            $conn->query("UPDATE shop_stocks SET quantity=quantity-$qty WHERE shop_id=$shop_id AND product_id=$pid");
            $conn->query("INSERT INTO shop_sales (shop_id,product_id,quantity,sale_price,total_amount,sale_ref,sale_date,customer_name,customer_phone) VALUES ($shop_id,$pid,$qty,$price,$sub,'$sale_ref','$date','$cust_name','$cust_phone')");
            $conn->query("INSERT INTO invoice_items (invoice_id,product_id,quantity,unit_mrp,subtotal) VALUES ($invoice_id,$pid,$qty,$price,$sub)");
            $total += $sub;
        }

        $conn->query("UPDATE invoices SET total_mrp=$total, final_amount=$total WHERE id=$invoice_id");
        $conn->query("UPDATE users SET current_balance=current_balance+$total WHERE id=$shop_id");
        $conn->commit();

        ok(['total' => $total, 'sale_ref' => $sale_ref, 'invoice_no' => $inv_no]);
    } catch (Exception $e) {
        $conn->rollback();
        err($e->getMessage());
    }
}

// ══════════════════════════════════════════════════════════════════
// 📋 BP HISTORY
// ══════════════════════════════════════════════════════════════════
if ($action === 'bp_history') {
    $shop_id = (int)($body['shop_id'] ?? 0);
    $q = $conn->query("
        SELECT sale_ref, SUM(total_amount) as total, MAX(sale_date) as s_date,
               MAX(customer_name) as c_name, MAX(customer_phone) as c_phone
        FROM shop_sales WHERE shop_id=$shop_id AND sale_ref IS NOT NULL
        GROUP BY sale_ref ORDER BY MAX(sale_date) DESC LIMIT 50
    ");
    $sales = [];
    if ($q) {
        while ($r = $q->fetch_assoc()) {
            $ref = $conn->real_escape_string($r['sale_ref']);
            $items_q = $conn->query("SELECT p.name, s.quantity, s.sale_price, s.total_amount FROM shop_sales s JOIN products p ON s.product_id=p.id WHERE s.sale_ref='$ref'");
            $r['items'] = [];
            if ($items_q) { while ($i = $items_q->fetch_assoc()) $r['items'][] = $i; }
            $sales[] = $r;
        }
    }
    ok(['sales' => $sales]);
}

// ══════════════════════════════════════════════════════════════════
// 💰 BP TRANSACTIONS
// ══════════════════════════════════════════════════════════════════
if ($action === 'bp_transactions') {
    $shop_id = (int)($body['shop_id'] ?? 0);
    $q = $conn->query("SELECT * FROM shop_transactions WHERE shop_id=$shop_id ORDER BY id DESC LIMIT 20");
    $txns = [];
    if ($q) { while ($r = $q->fetch_assoc()) $txns[] = $r; }
    ok(['transactions' => $txns]);
}

// ══════════════════════════════════════════════════════════════════
// 💸 BP WITHDRAW
// ══════════════════════════════════════════════════════════════════
if ($action === 'bp_withdraw') {
    $shop_id = (int)($body['shop_id'] ?? 0);
    $amount  = (float)($body['amount'] ?? 0);
    $pass    = $body['admin_password'] ?? '';

    if ($amount <= 0) err("পরিমাণ সঠিক নয়");

    $adm = $conn->query("SELECT password FROM users WHERE role='admin' LIMIT 1");
    if (!$adm || $adm->num_rows === 0) err("Admin পাওয়া যায়নি");
    $adm_row = $adm->fetch_assoc();
    if (!password_verify($pass, $adm_row['password'])) err("Admin Password ভুল");

    $bal_q = $conn->query("SELECT current_balance FROM users WHERE id=$shop_id");
    $bal   = $bal_q ? (float)$bal_q->fetch_assoc()['current_balance'] : 0;
    if ($amount > $bal) err("Insufficient balance (আছে: ৳$bal)");

    $conn->query("UPDATE users SET current_balance=current_balance-$amount WHERE id=$shop_id");
    $conn->query("INSERT INTO shop_transactions (shop_id,type,amount,note) VALUES ($shop_id,'withdraw',$amount,'App Withdraw')");
    ok(['message' => 'Withdraw successful', 'new_balance' => $bal - $amount]);
}

// ══════════════════════════════════════════════════════════════════
// 🗺️ ASM — MY SHOPS
// ══════════════════════════════════════════════════════════════════
if ($action === 'asm_shops') {
    $asm_id = (int)($body['asm_id'] ?? 0);
    $q = $conn->query("
        SELECT id, full_name, shop_name, address,
               target_lat, target_lng, current_balance, monthly_target
        FROM users WHERE parent_id=$asm_id AND role='shop'
        ORDER BY shop_name
    ");
    $shops = [];
    if ($q) { while ($r = $q->fetch_assoc()) $shops[] = $r; }
    ok(['shops' => $shops]);
}

// ══════════════════════════════════════════════════════════════════
// 📍 ASM — TODAY'S VISITS
// ══════════════════════════════════════════════════════════════════
if ($action === 'asm_visits_today') {
    $asm_id = (int)($body['asm_id'] ?? 0);
    $today  = date('Y-m-d');
    $q = $conn->query("
        SELECT av.*, u.shop_name, u.address as shop_address
        FROM asm_visits av
        LEFT JOIN users u ON av.shop_id = u.id
        WHERE av.asm_id=$asm_id AND av.visit_date='$today'
        ORDER BY av.time_in ASC
    ");
    $visits = [];
    if ($q) { while ($r = $q->fetch_assoc()) $visits[] = $r; }
    ok(['visits' => $visits]);
}

// ══════════════════════════════════════════════════════════════════
// ✅ ASM — AUTO CHECK-IN
// ══════════════════════════════════════════════════════════════════
if ($action === 'asm_checkin') {
    $asm_id  = (int)($body['asm_id'] ?? 0);
    $shop_id = (int)($body['shop_id'] ?? 0);
    $lat     = (float)($body['lat'] ?? 0);
    $lng     = (float)($body['lng'] ?? 0);
    $today   = date('Y-m-d');
    $time_in = date('Y-m-d H:i:s');

    // prevent duplicate active visit for same shop same day
    $ck = $conn->query("SELECT id FROM asm_visits WHERE asm_id=$asm_id AND shop_id=$shop_id AND visit_date='$today' AND time_out IS NULL");
    if ($ck && $ck->num_rows > 0) {
        ok(['visit_id' => $ck->fetch_assoc()['id'], 'already' => true]);
    }

    $stmt = $conn->prepare("INSERT INTO asm_visits (asm_id, shop_id, visit_date, time_in, lat, lng) VALUES (?,?,?,?,?,?)");
    $stmt->bind_param("iissdd", $asm_id, $shop_id, $today, $time_in, $lat, $lng);
    $stmt->execute();
    ok(['visit_id' => $conn->insert_id]);
}

// ══════════════════════════════════════════════════════════════════
// 🚪 ASM — AUTO CHECK-OUT
// ══════════════════════════════════════════════════════════════════
if ($action === 'asm_checkout') {
    $visit_id = (int)($body['visit_id'] ?? 0);
    $lat      = (float)($body['lat'] ?? 0);
    $lng      = (float)($body['lng'] ?? 0);
    $time_out = date('Y-m-d H:i:s');

    // get time_in to calc duration
    $vq = $conn->query("SELECT time_in FROM asm_visits WHERE id=$visit_id");
    if (!$vq || $vq->num_rows === 0) err("Visit not found");
    $v  = $vq->fetch_assoc();
    $duration = max(1, round((strtotime($time_out) - strtotime($v['time_in'])) / 60));

    $conn->query("UPDATE asm_visits SET time_out='$time_out', lng=$lng WHERE id=$visit_id");
    ok(['duration' => $duration, 'time_out' => $time_out]);
}

// ══════════════════════════════════════════════════════════════════
// ➕ ASM — MANUAL VISIT
// ══════════════════════════════════════════════════════════════════
if ($action === 'asm_manual_visit') {
    $asm_id   = (int)($body['asm_id'] ?? 0);
    $shop_id  = (int)($body['shop_id'] ?? 0);
    $today    = date('Y-m-d');
    $lat      = $body['lat'] ? (float)$body['lat'] : null;
    $lng      = $body['lng'] ? (float)$body['lng'] : null;

    $ti_raw = $body['time_in'] ?? '';
    $to_raw = $body['time_out'] ?? '';
    $time_in  = $today . ' ' . $ti_raw . ':00';
    $time_out = $to_raw ? ($today . ' ' . $to_raw . ':00') : null;

    $stmt = $conn->prepare("INSERT INTO asm_visits (asm_id, shop_id, visit_date, time_in, time_out, lat, lng, is_manual) VALUES (?,?,?,?,?,?,?,1)");
    $lat_val = $lat ?? 0; $lng_val = $lng ?? 0;
    $stmt->bind_param("iisssddi", $asm_id, $shop_id, $today, $time_in, $time_out, $lat_val, $lng_val);
    
    // fix: use bind properly for nullable time_out
    $stmt2 = $conn->prepare("INSERT INTO asm_visits (asm_id, shop_id, visit_date, time_in, time_out, lat, lng, is_manual) VALUES (?,?,?,?,?,?,?,1)");
    $stmt2->bind_param("iisssdd", $asm_id, $shop_id, $today, $time_in, $time_out, $lat_val, $lng_val);
    $stmt2->execute();
    ok(['visit_id' => $conn->insert_id]);
}

// ══════════════════════════════════════════════════════════════════
// 📊 ASM — REPORT
// ══════════════════════════════════════════════════════════════════
if ($action === 'asm_report') {
    $asm_id = (int)($body['asm_id'] ?? 0);
    $today  = date('Y-m-d');

    // today visits
    $tv = $conn->query("SELECT COUNT(*) as c FROM asm_visits WHERE asm_id=$asm_id AND visit_date='$today'");
    $today_visits = $tv ? (int)$tv->fetch_assoc()['c'] : 0;

    // shops covered today
    $sc = $conn->query("SELECT COUNT(DISTINCT shop_id) as c FROM asm_visits WHERE asm_id=$asm_id AND visit_date='$today'");
    $shops_covered = $sc ? (int)$sc->fetch_assoc()['c'] : 0;

    // total minutes today (completed visits)
    $tm = $conn->query("SELECT SUM(TIMESTAMPDIFF(MINUTE, time_in, time_out)) as m FROM asm_visits WHERE asm_id=$asm_id AND visit_date='$today' AND time_out IS NOT NULL");
    $total_minutes = $tm ? (int)($tm->fetch_assoc()['m'] ?? 0) : 0;

    // total visits all time
    $all = $conn->query("SELECT COUNT(*) as c FROM asm_visits WHERE asm_id=$asm_id");
    $total_visits = $all ? (int)$all->fetch_assoc()['c'] : 0;

    // today detail
    $dq = $conn->query("
        SELECT av.*, u.shop_name, u.address
        FROM asm_visits av
        LEFT JOIN users u ON av.shop_id = u.id
        WHERE av.asm_id=$asm_id AND av.visit_date='$today'
        ORDER BY av.time_in
    ");
    $today_detail = [];
    if ($dq) { while ($r = $dq->fetch_assoc()) $today_detail[] = $r; }

    ok([
        'today_visits'  => $today_visits,
        'shops_covered' => $shops_covered,
        'total_minutes' => $total_minutes,
        'total_visits'  => $total_visits,
        'today_detail'  => $today_detail,
    ]);
}

// ══════════════════════════════════════════════════════════════════
// ❓ UNKNOWN ACTION
// ══════════════════════════════════════════════════════════════════
err("Unknown action: $action");
