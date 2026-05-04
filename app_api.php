<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

include 'db.php';
date_default_timezone_set('Asia/Dhaka');
$conn->query("SET time_zone = '+06:00'");

// Auto-Heal: Create Table for Selfies if not exists
$conn->query("CREATE TABLE IF NOT EXISTS bp_selfies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    shop_id INT,
    image_path VARCHAR(255),
    capture_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    status ENUM('pending', 'verified') DEFAULT 'pending'
)");

$action = $_POST['action'] ?? $_GET['action'] ?? '';

$response = ["success" => false, "message" => "Invalid Action"];

switch ($action) {
    
    // ==========================================
    // 1. LOGIN API
    // ==========================================
    case 'login':
        $username = $conn->real_escape_string($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        $sql = "SELECT id, password, role, full_name, shop_name, target_lat, target_lng FROM users WHERE username = '$username' AND role IN ('shop', 'retail')";
        $result = $conn->query($sql);

        if ($result && $result->num_rows > 0) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password']) || $password === $user['password']) {
                $response = [
                    "success" => true,
                    "message" => "Login Successful",
                    "shop_id" => $user['id'],
                    "role" => $user['role'],
                    "full_name" => $user['full_name'],
                    "shop_name" => $user['shop_name'],
                    "target_lat" => $user['target_lat'],
                    "target_lng" => $user['target_lng']
                ];
            } else {
                $response = ["success" => false, "message" => "Wrong Password"];
            }
        } else {
            $response = ["success" => false, "message" => "User not found or not a shop account"];
        }
        break;

    // ==========================================
    // 2. ATTENDANCE API (Includes Late & Out of bounds logic)
    // ==========================================
    case 'attendance':
        $shop_id = (int)($_POST['shop_id'] ?? 0);
        $lat = (float)($_POST['lat'] ?? 0);
        $lng = (float)($_POST['lng'] ?? 0);
        $is_late = $_POST['is_late'] ?? 'false'; // 'true' or 'false'
        $late_reason = $conn->real_escape_string($_POST['late_reason'] ?? '');
        $is_out_of_bounds = $_POST['is_out_of_bounds'] ?? 'false'; // 'true' or 'false'
        $out_reason = $conn->real_escape_string($_POST['out_reason'] ?? '');
        
        $today = date('Y-m-d');
        $time_in = date('Y-m-d H:i:s');

        // Note formatting
        $note = "";
        if ($is_late === 'true') $note .= "LATE (After 11:30): $late_reason. ";
        if ($is_out_of_bounds === 'true') $note .= "OUT OF BOUNDS: $out_reason. ";

        $status = ($is_out_of_bounds === 'true') ? 'manual_request' : 'present';

        // Check if already checked in today
        $chk = $conn->query("SELECT id FROM bp_attendance WHERE shop_id = $shop_id AND date = '$today'");
        if ($chk->num_rows > 0) {
            $response = ["success" => false, "message" => "Already checked in today!"];
        } else {
            $stmt = $conn->prepare("INSERT INTO bp_attendance (shop_id, date, time_in, status, lat, lng, note) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isssdds", $shop_id, $today, $time_in, $status, $lat, $lng, $note);
            if ($stmt->execute()) {
                $response = [
                    "success" => true, 
                    "message" => "Attendance Logged Successfully!",
                    "status" => $status
                ];
            } else {
                $response = ["success" => false, "message" => "Database Error"];
            }
        }
        break;

    // ==========================================
    // 3. AUTO CHECKOUT (Called by Android Background Task at 11:30 PM)
    // ==========================================
    case 'auto_checkout':
        $shop_id = (int)($_POST['shop_id'] ?? 0);
        $today = date('Y-m-d');
        
        $conn->query("UPDATE bp_attendance SET time_out = CONCAT(date, ' 23:30:00') WHERE shop_id = $shop_id AND time_out IS NULL AND date = '$today'");
        
        $response = ["success" => true, "message" => "Auto checked out at 11:30 PM"];
        break;

    // ==========================================
    // 4. UPLOAD SELFIE API
    // ==========================================
    case 'upload_selfie':
        $shop_id = (int)($_POST['shop_id'] ?? 0);
        
        if (isset($_FILES['selfie_image']) && $_FILES['selfie_image']['error'] == 0) {
            $upload_dir = 'uploads/selfies/';
            if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);
            
            $ext = pathinfo($_FILES['selfie_image']['name'], PATHINFO_EXTENSION);
            $filename = "selfie_" . $shop_id . "_" . time() . "." . $ext;
            
            if (move_uploaded_file($_FILES['selfie_image']['tmp_name'], $upload_dir . $filename)) {
                $conn->query("INSERT INTO bp_selfies (shop_id, image_path) VALUES ($shop_id, '$filename')");
                $response = ["success" => true, "message" => "Selfie uploaded successfully!"];
            } else {
                $response = ["success" => false, "message" => "Failed to save image on server."];
            }
        } else {
            $response = ["success" => false, "message" => "No image received."];
        }
        break;

    // ==========================================
    // 5. FETCH POS PRODUCTS (Shop Stock)
    // ==========================================
    case 'get_products':
        $shop_id = (int)($_POST['shop_id'] ?? $_GET['shop_id'] ?? 0);
        
        $img_col = "IFNULL(p.image, 'default.png') as image";
        $sql = "SELECT ss.quantity, p.id as pid, p.name, p.item_no, p.buy_price, p.sell_price, $img_col 
                FROM shop_stocks ss 
                JOIN products p ON ss.product_id = p.id 
                WHERE ss.shop_id = $shop_id AND ss.quantity > 0 
                ORDER BY LENGTH(p.item_no) ASC, p.item_no ASC";
                
        $res = $conn->query($sql);
        $products = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $products[] = $row;
            }
        }
        $response = ["success" => true, "data" => $products];
        break;

    // ==========================================
    // 6. SUBMIT POS SALE (With Transaction & Stock Logic)
    // ==========================================
    case 'submit_sale':
        $shop_id = (int)($_POST['shop_id'] ?? 0);
        $customer_name = $conn->real_escape_string($_POST['customer_name'] ?? 'Walk-in');
        $customer_phone = $conn->real_escape_string($_POST['customer_phone'] ?? '');
        $discount_pct = (float)($_POST['discount_pct'] ?? 0);
        
        // Cart Data comes as JSON string from Android
        $cart_json = $_POST['cart_data'] ?? '[]';
        $cart = json_decode($cart_json, true);

        if ($shop_id > 0 && !empty($cart)) {
            $conn->begin_transaction();
            try {
                $sale_ref = "POS-" . time(); 
                $date = date('Y-m-d H:i:s');
                $total_mrp_sale = 0; $total_tp_sale = 0;
                
                // Invoice Number Gen
                $prefix = "SALESS120326-";
                $seq_q = $conn->query("SELECT invoice_no FROM invoices WHERE invoice_no LIKE '$prefix%' ORDER BY id DESC LIMIT 1");
                $next_seq = ($seq_q && $seq_q->num_rows > 0) ? intval(end(explode('-', $seq_q->fetch_assoc()['invoice_no']))) + 1 : 1;
                $inv_no = $prefix . str_pad($next_seq, 3, "0", STR_PAD_LEFT);
                
                $stmt_inv = $conn->prepare("INSERT INTO invoices (invoice_no, invoice_type, shop_id, customer_name, customer_phone, invoice_date, total_mrp, discount_amount, final_amount) VALUES (?, 'retail', ?, ?, ?, ?, 0, 0, 0)");
                $stmt_inv->bind_param("sisss", $inv_no, $shop_id, $customer_name, $customer_phone, $date);
                $stmt_inv->execute();
                $invoice_id = $conn->insert_id;

                $stmt_ss = $conn->prepare("INSERT INTO shop_sales (shop_id, product_id, quantity, sale_price, total_amount, sale_ref, sale_date, customer_name, customer_phone) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt_ii = $conn->prepare("INSERT INTO invoice_items (invoice_id, product_id, quantity, unit_mrp, subtotal) VALUES (?, ?, ?, ?, ?)");

                foreach ($cart as $item) {
                    $pid = (int)$item['pid']; 
                    $qty = (int)$item['qty']; 
                    $mrp = (float)$item['price'];
                    
                    $subtotal_mrp = $qty * $mrp;
                    $tp = $conn->query("SELECT buy_price FROM products WHERE id = $pid")->fetch_assoc()['buy_price'];
                    $subtotal_tp = $qty * $tp;
                    
                    $total_mrp_sale += $subtotal_mrp; 
                    $total_tp_sale += $subtotal_tp;
                    
                    // Stock Check
                    $curr_qty = $conn->query("SELECT quantity FROM shop_stocks WHERE shop_id=$shop_id AND product_id=$pid")->fetch_assoc()['quantity'] ?? 0;
                    if($qty > $curr_qty) throw new Exception("Stock Low for PID: $pid");
                    
                    $conn->query("UPDATE shop_stocks SET quantity = quantity - $qty WHERE shop_id=$shop_id AND product_id=$pid");
                    $stmt_ss->bind_param("iiiddssss", $shop_id, $pid, $qty, $mrp, $subtotal_mrp, $sale_ref, $date, $customer_name, $customer_phone);
                    $stmt_ss->execute();
                    $stmt_ii->bind_param("iiidd", $invoice_id, $pid, $qty, $mrp, $subtotal_mrp);
                    $stmt_ii->execute();
                }
                
                $discount_amount = ($total_mrp_sale * $discount_pct) / 100;
                $final_amount = $total_mrp_sale - $discount_amount;
                
                $conn->query("UPDATE invoices SET total_mrp = $total_mrp_sale, discount_amount = $discount_amount, final_amount = $final_amount WHERE id = $invoice_id");
                $conn->query("UPDATE users SET current_balance = current_balance + $final_amount, tp_balance = tp_balance + $total_tp_sale WHERE id = $shop_id");
                
                $conn->commit();
                $response = ["success" => true, "message" => "Sale Successful!", "invoice_id" => $invoice_id];
            } catch (Exception $e) {
                $conn->rollback();
                $response = ["success" => false, "message" => $e->getMessage()];
            }
        } else {
            $response = ["success" => false, "message" => "Empty cart or invalid shop"];
        }
        break;
}

echo json_encode($response);
?>