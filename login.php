<?php
ob_start();
session_start();
include 'db.php';

// 🔥 FIX: Check if already logged in, route strictly to appropriate dashboards
if (isset($_SESSION['user_id'])) {
    $sess_role = strtolower($_SESSION['role']);
    if ($sess_role == 'admin') header("Location: dashboard_admin.php");
    elseif ($sess_role == 'asm' || $sess_role == 'supervisor') header("Location: dashboard_asm.php");
    elseif ($sess_role == 'shop') header("Location: dashboard_shop.php"); // Modern Trade goes to Shop Dashboard
    elseif ($sess_role == 'retail') header("Location: dashboard_retail.php"); // Retail goes to Retail Dashboard
    elseif ($sess_role == 'accounts') header("Location: acc.php"); 
    exit();
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($conn->real_escape_string($_POST['username']));
    $password = $_POST['password'];

    $sql = "SELECT id, password, role, full_name, permissions FROM users WHERE username = '$username'";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $db_role = strtolower($row['role']);
        $is_valid_password = false;
        
        // Secure Password Check
        if (password_verify($password, $row['password'])) {
            $is_valid_password = true;
        } 
        // Plain-Text Fallback (Auto-heal to secure hash)
        elseif ($password === $row['password']) {
            $is_valid_password = true;
            $new_hash = password_hash($password, PASSWORD_DEFAULT);
            $conn->query("UPDATE users SET password = '$new_hash' WHERE id = " . $row['id']);
        }

        if ($is_valid_password) {
            $_SESSION['user_id'] = $row['id'];
            $_SESSION['role'] = $db_role;
            $_SESSION['full_name'] = $row['full_name'];

            // ==========================================
            // 🔥 DYNAMIC PERMISSION ENGINE (25 Keys) 🔥
            // ==========================================
            $default_perms = [
                'dash_admin' => ($db_role == 'admin'),
                'dash_asm' => ($db_role == 'asm' || $db_role == 'supervisor'),
                'dash_retail' => ($db_role == 'retail' || $db_role == 'shop'),
                'menu_invoice' => ($db_role == 'admin'),
                'menu_all_inv' => ($db_role == 'admin'),
                'menu_return' => ($db_role == 'admin'),
                'menu_products' => ($db_role == 'admin'),
                'menu_stock_in' => ($db_role == 'admin'),
                'menu_perf' => ($db_role == 'admin'),
                'menu_att' => ($db_role == 'admin' || $db_role == 'asm' || $db_role == 'supervisor'),
                'menu_acc' => ($db_role == 'admin' || $db_role == 'accounts'),
                'menu_shops' => ($db_role == 'admin' || $db_role == 'asm' || $db_role == 'supervisor'),
                'menu_users' => ($db_role == 'admin'),
                'menu_reports' => ($db_role == 'admin'),
                'tab_pos' => ($db_role == 'retail' || $db_role == 'shop'),
                'tab_history' => ($db_role == 'retail' || $db_role == 'shop'),
                'tab_stock' => ($db_role == 'retail' || $db_role == 'shop'),
                'tab_accounts' => ($db_role == 'retail' || $db_role == 'shop'),
                'tab_end_stock' => ($db_role == 'retail' || $db_role == 'shop'),
                'act_login_shop' => ($db_role == 'admin' || $db_role == 'asm' || $db_role == 'supervisor'),
                'act_login_user' => ($db_role == 'admin'),
                'act_edit_inv' => ($db_role == 'admin'),
                'act_del_inv' => ($db_role == 'admin'),
                'act_perf_gen_inv' => ($db_role == 'admin'),
                'view_perf_withdraw' => ($db_role == 'admin')
            ];
            
            // Read custom permissions assigned by Admin from Database
            $saved_perms = !empty($row['permissions']) ? json_decode($row['permissions'], true) : [];
            
            // Merge custom permissions over defaults
            $_SESSION['perms'] = array_merge($default_perms, (array)$saved_perms);
            
            session_write_close(); 

            // 🔥 FIX: Strict Routing After Login
            if ($db_role == 'admin') header("Location: dashboard_admin.php");
            elseif ($db_role == 'asm' || $db_role == 'supervisor') header("Location: dashboard_asm.php");
            elseif ($db_role == 'shop') header("Location: dashboard_shop.php"); // Modern Trade to Shop Dash
            elseif ($db_role == 'retail') header("Location: dashboard_retail.php"); // Retail to Retail Dash
            elseif ($db_role == 'accounts') header("Location: acc.php"); 
            else $error = "Unknown role assigned.";
            exit();
        } else {
            $error = "Invalid password.";
        }
    } else {
        $error = "User not found. Please check your Username/ID.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Keyboard Pro</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>body { background-color: #f8fafc; font-family: 'Inter', sans-serif; }</style>
</head>
<body class="flex items-center justify-center min-h-screen selection:bg-blue-200">
    <div class="w-full max-w-md bg-white rounded-[2rem] shadow-xl p-8 m-4 border border-slate-100">
        <div class="text-center mb-8">
            <div class="w-20 h-20 bg-gradient-to-br from-blue-600 to-blue-800 text-white rounded-2xl flex items-center justify-center text-4xl mx-auto mb-5 shadow-lg shadow-blue-500/40">
                <i class="fa-solid fa-cube"></i>
            </div>
            <h2 class="text-2xl font-black text-slate-800 tracking-tight">Welcome Back</h2>
            <p class="text-sm text-slate-500 mt-1">Please login to your account</p>
        </div>

        <?php if ($error): ?>
            <div class="bg-red-50 text-red-600 border border-red-100 p-4 rounded-xl text-sm font-bold mb-6 text-center shadow-sm animate-pulse">
                <i class="fa-solid fa-triangle-exclamation mr-1"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="">
            <div class="mb-5">
                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1">Username / ID</label>
                <div class="relative">
                    <i class="fa-solid fa-user absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input type="text" name="username" required autocomplete="off" class="w-full pl-12 pr-4 py-4 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white font-bold text-slate-700 transition-all placeholder:font-normal" placeholder="Enter your user ID">
                </div>
            </div>
            <div class="mb-8">
                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1">Password</label>
                <div class="relative">
                    <i class="fa-solid fa-lock absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                    <input type="password" name="password" required class="w-full pl-12 pr-4 py-4 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:ring-2 focus:ring-blue-500 focus:bg-white font-bold text-slate-700 transition-all placeholder:font-normal" placeholder="••••••••">
                </div>
            </div>
            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-black text-lg py-4 rounded-2xl shadow-xl shadow-blue-500/30 active:scale-95 transition-all flex items-center justify-center gap-2 hover:-translate-y-1">
                Secure Login <i class="fa-solid fa-arrow-right"></i>
            </button>
        </form>
        
        <div class="mt-8 text-center text-xs text-slate-400 font-medium">
            <p>&copy; <?php echo date('Y'); ?> Shadow Inventory System</p>
        </div>
    </div>
</body>
</html>