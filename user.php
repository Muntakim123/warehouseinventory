<?php
session_start();
include 'db.php';

// 🔥 STRICT PERMISSION CHECK 🔥
$active_perms = $_SESSION['perms'] ?? [];
if (!isset($_SESSION['user_id']) || empty($active_perms['menu_users'])) {
    header("Location: login.php");
    exit();
}

$message = "";

// =================================================================
// 🚀 LOGIN AS ANY USER / SHOP (IMPERSONATION)
// =================================================================
if (isset($_GET['login_as_user'])) {
    // Strict Action Check
    if (empty($active_perms['act_login_user'])) {
        die("<h1>Access Denied!</h1><p>You do not have permission to login as other users.</p><a href='user.php' style='color:blue;'>Go Back</a>");
    }
    
    $target_id = intval($_GET['login_as_user']);
    $tgt_q = $conn->query("SELECT id, role, permissions FROM users WHERE id = $target_id");
    if ($tgt_q->num_rows == 0) die("User not found.");
    $tgt = $tgt_q->fetch_assoc();

    // Store Impersonator Info
    $_SESSION['impersonator'] = $_SESSION['user_id']; 
    $_SESSION['impersonator_role'] = $_SESSION['role'];
    $_SESSION['impersonator_perms'] = $_SESSION['perms']; 
    
    // Switch Identity
    $_SESSION['user_id'] = $target_id;
    $db_role = $tgt['role'];
    $_SESSION['role'] = $db_role;
    
    // Load target's permissions exactly as saved in DB (No auto-forcing)
    $saved_perms = !empty($tgt['permissions']) ? json_decode($tgt['permissions'], true) : [];
    $_SESSION['perms'] = $saved_perms;

    // 🔥 ADMIN OVERRIDE: Admin gets full access inside Shop Dashboard regardless of shop settings 🔥
    if ($_SESSION['impersonator_role'] === 'admin' && in_array($db_role, ['shop', 'retail'])) {
        $_SESSION['perms']['tab_pos'] = true;
        $_SESSION['perms']['tab_history'] = true;
        $_SESSION['perms']['tab_stock'] = true;
        $_SESSION['perms']['tab_accounts'] = true;
        $_SESSION['perms']['tab_end_stock'] = true;
        $_SESSION['perms']['dash_retail'] = true;
        $_SESSION['perms']['act_pos_sale'] = true;
        $_SESSION['perms']['act_end_stock'] = true;
    }

    // Redirect based on exact role (Routing Fix Applied)
    if ($db_role == 'asm' || $db_role == 'supervisor') header("Location: dashboard_asm.php");
    elseif ($db_role == 'accounts') header("Location: acc.php");
    elseif ($db_role == 'shop') header("Location: dashboard_shop.php");
    elseif ($db_role == 'retail') header("Location: dashboard_retail.php");
    else header("Location: dashboard_admin.php");
    exit();
}

// === HANDLE USER UPDATE & PERMISSIONS ===
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_user'])) {
    $id = $_POST['edit_id'];
    $full_name = trim($_POST['full_name']);
    $username = trim($_POST['username']);
    $role = $_POST['role'];
    $new_password = $_POST['new_password'];

    // 🔥 25 INDEPENDENT PERMISSION KEYS (Includes Performance Options) 🔥
    $all_keys = [
        'dash_admin', 'dash_asm', 'dash_retail',
        'menu_invoice', 'menu_all_inv', 'menu_return', 
        'menu_products', 'menu_stock_in', 
        'menu_perf', 'menu_att', 
        'menu_acc', 
        'menu_shops', 'menu_users', 'menu_reports', 
        'tab_pos', 'tab_history', 'tab_stock', 'tab_accounts', 'tab_end_stock',
        'act_login_shop', 'act_login_user', 'act_edit_inv', 'act_del_inv',
        'act_perf_gen_inv', 'view_perf_withdraw'
    ];
    
    $perms_array = [];
    foreach ($all_keys as $key) {
        $perms_array[$key] = isset($_POST['perms'][$key]) && ($_POST['perms'][$key] === 'true' || $_POST['perms'][$key] === '1' || $_POST['perms'][$key] === 'on');
    }
    $perms_json = json_encode($perms_array);

    // Check Duplicate Username
    $check_stmt = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
    $check_stmt->bind_param("si", $username, $id);
    $check_stmt->execute();
    
    if ($check_stmt->get_result()->num_rows > 0) {
        $message = "<div class='bg-red-100 text-red-700 px-4 py-3 rounded-xl mb-4 font-bold border border-red-200 shadow-sm'><i class='fa-solid fa-triangle-exclamation'></i> Error: Username already taken!</div>";
    } else {
        if (!empty($new_password)) {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET full_name=?, username=?, role=?, permissions=?, password=? WHERE id=?");
            $stmt->bind_param("sssssi", $full_name, $username, $role, $perms_json, $hashed_password, $id);
        } else {
            $stmt = $conn->prepare("UPDATE users SET full_name=?, username=?, role=?, permissions=? WHERE id=?");
            $stmt->bind_param("ssssi", $full_name, $username, $role, $perms_json, $id);
        }
        
        if($stmt->execute()) {
            $message = "<div class='bg-green-100 text-green-700 px-5 py-4 rounded-xl mb-6 font-bold flex items-center gap-3 border border-green-200 shadow-sm animate-fade-in-up'><div class='bg-green-200 text-green-800 p-2 rounded-full'><i class='fa-solid fa-circle-check'></i></div> Access profile successfully updated!</div>";
            
            // Auto-refresh own session if updating self
            if ($id == $_SESSION['user_id'] && !isset($_SESSION['impersonator'])) {
                $_SESSION['role'] = $role;
                $_SESSION['full_name'] = $full_name;
                $_SESSION['perms'] = $perms_array;
            }
        } else {
            $message = "<div class='bg-red-100 text-red-700 px-4 py-3 rounded-xl mb-4 font-bold border border-red-200 shadow-sm'>Error updating user.</div>";
        }
    }
}

// Fetch System Users
$sql_system = "SELECT * FROM users WHERE role NOT IN ('shop', 'retail') ORDER BY FIELD(role, 'admin', 'asm', 'supervisor', 'accounts'), id DESC";
$users_system = $conn->query($sql_system);

// Fetch Shop Users
$sql_shops = "SELECT * FROM users WHERE role IN ('shop', 'retail') ORDER BY shop_name ASC, id DESC";
$users_shops = $conn->query($sql_shops);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Access & Permissions</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <style>
        .animate-fade-in-up { animation: fadeInUp 0.4s ease-out forwards; }
        @keyframes fadeInUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .toggle-checkbox:checked { right: 0; border-color: #3b82f6; }
        .toggle-checkbox:checked + .toggle-label { background-color: #3b82f6; }
        .toggle-checkbox { right: 0; z-index: 1; border-color: #e2e8f0; transition: all 0.3s; }
        .toggle-label { background-color: #cbd5e1; transition: all 0.3s; }
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 10px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-4 md:p-8 pt-24 md:pt-8 min-h-screen" x-data="{ currentTab: 'system' }">
        
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4 animate-fade-in-up">
            <div>
                <h1 class="text-3xl font-black text-slate-800 tracking-tight">Access Control</h1>
                <p class="text-slate-500 mt-1 font-medium text-sm md:text-base">Manage permissions for System Users and Shop Accounts.</p>
            </div>
            <div class="w-full md:w-auto shrink-0 flex gap-3">
                <a href="create_user.php" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-4 rounded-2xl font-black shadow-lg shadow-blue-500/30 transition-all transform active:scale-95 hover:-translate-y-1 flex items-center justify-center gap-2 w-full md:w-auto text-sm md:text-base">
                    <i class="fa-solid fa-user-plus"></i> Add New User
                </a>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- 🔥 TABS 🔥 -->
        <div class="flex w-full mb-6 bg-white p-2 rounded-2xl shadow-sm border border-slate-200 overflow-x-auto gap-2 animate-fade-in-up scrollbar-hide" style="animation-delay: 0.1s;">
            <button @click="currentTab = 'system'" :class="currentTab === 'system' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 xl:flex-none px-6 py-3 rounded-xl font-bold text-xs md:text-sm transition-all whitespace-nowrap flex items-center justify-center gap-2">
                <i class="fa-solid fa-users-gear"></i> System Users
            </button>
            <button @click="currentTab = 'shops'" :class="currentTab === 'shops' ? 'bg-slate-800 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 xl:flex-none px-6 py-3 rounded-xl font-bold text-xs md:text-sm transition-all whitespace-nowrap flex items-center justify-center gap-2">
                <i class="fa-solid fa-store"></i> Shop Accounts
            </button>
        </div>

        <!-- ================================================== -->
        <!-- TAB 1: SYSTEM USERS -->
        <!-- ================================================== -->
        <div x-cloak x-show="currentTab === 'system'" class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden animate-fade-in-up" style="animation-delay: 0.2s;">
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 text-slate-500 text-[10px] uppercase tracking-widest font-bold border-b border-slate-100">
                        <tr>
                            <th class="p-5 border-b">User Identity</th>
                            <th class="p-5 border-b">Login ID</th>
                            <th class="p-5 border-b text-center">Role</th>
                            <th class="p-5 border-b text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php while($row = $users_system->fetch_assoc()): 
                            $perms_raw = htmlspecialchars($row['permissions'] ?? '{}', ENT_QUOTES);
                        ?>
                            <tr class="hover:bg-blue-50/40 transition-colors group">
                                <td class="p-5 align-middle">
                                    <div class="font-bold text-slate-800 text-sm"><?php echo $row['full_name']; ?></div>
                                </td>
                                <td class="p-5 align-middle">
                                    <span class="bg-slate-100 text-slate-600 font-mono px-3 py-1.5 rounded-lg text-xs font-bold border border-slate-200 shadow-sm"><i class="fa-solid fa-key mr-1"></i> <?php echo $row['username']; ?></span>
                                </td>
                                <td class="p-5 text-center align-middle">
                                    <span class="bg-blue-50 border border-blue-100 text-blue-600 px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest"><?php echo $row['role']; ?></span>
                                </td>
                                <td class="p-5 text-right align-middle">
                                    <div class="flex items-center justify-end gap-2">
                                        <!-- LOGIN AS (If Permitted) -->
                                        <?php if($row['id'] != $_SESSION['user_id'] && !empty($active_perms['act_login_user'])): ?>
                                        <a href="user.php?login_as_user=<?php echo $row['id']; ?>" class="bg-slate-800 hover:bg-slate-900 text-white px-4 py-2.5 rounded-xl text-xs font-bold shadow-sm active:scale-95 transition-all flex items-center gap-2"><i class="fa-solid fa-right-to-bracket"></i> Login As</a>
                                        <?php endif; ?>
                                        
                                        <!-- EDIT ACCESS -->
                                        <button onclick="openEditModal(
                                            '<?php echo $row['id']; ?>',
                                            '<?php echo addslashes($row['full_name']); ?>',
                                            '<?php echo addslashes($row['username']); ?>',
                                            '<?php echo $row['role']; ?>',
                                            '<?php echo $perms_raw; ?>'
                                        )" class="bg-white border-2 border-slate-200 text-blue-600 hover:border-blue-300 hover:text-blue-700 px-4 py-2.5 rounded-xl text-xs font-bold shadow-sm hover:bg-blue-50 active:scale-95 transition-all flex items-center gap-2"><i class="fa-solid fa-shield-halved"></i> Access</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ================================================== -->
        <!-- TAB 2: SHOP ACCOUNTS -->
        <!-- ================================================== -->
        <div x-cloak x-show="currentTab === 'shops'" class="bg-white rounded-3xl shadow-sm border border-slate-200 overflow-hidden animate-fade-in-up" style="animation-delay: 0.2s;">
            <div class="p-4 md:p-5 bg-orange-50 border-b border-orange-100 flex items-start md:items-center gap-3">
                <div class="bg-orange-100 p-2 rounded-full shrink-0"><i class="fa-solid fa-circle-info text-orange-500"></i></div>
                <p class="text-xs text-orange-800 font-medium">Use this tab to enable or disable specific features (like POS Sale or End Stock) for individual shops.</p>
            </div>
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead class="bg-slate-50 text-slate-500 text-[10px] uppercase tracking-widest font-bold border-b border-slate-100">
                        <tr>
                            <th class="p-5 border-b">Shop Details</th>
                            <th class="p-5 border-b">Login ID</th>
                            <th class="p-5 border-b text-center">Account Type</th>
                            <th class="p-5 border-b text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php while($row = $users_shops->fetch_assoc()): 
                            $perms_raw = htmlspecialchars($row['permissions'] ?? '{}', ENT_QUOTES);
                        ?>
                            <tr class="hover:bg-orange-50/30 transition-colors group">
                                <td class="p-5 align-middle">
                                    <div class="font-bold text-slate-800 text-sm leading-tight mb-1"><?php echo $row['shop_name']; ?></div>
                                    <div class="text-[10px] font-bold text-slate-400 uppercase tracking-widest"><i class="fa-solid fa-user text-slate-300 mr-1"></i> <?php echo $row['full_name']; ?></div>
                                </td>
                                <td class="p-5 align-middle">
                                    <span class="bg-slate-100 text-slate-600 font-mono px-3 py-1.5 rounded-lg text-xs font-bold border border-slate-200 shadow-sm"><i class="fa-solid fa-key mr-1"></i> <?php echo $row['username']; ?></span>
                                </td>
                                <td class="p-5 text-center align-middle">
                                    <?php if($row['role'] == 'retail'): ?>
                                        <span class="bg-purple-50 border border-purple-100 text-purple-600 px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest">Retail Shop</span>
                                    <?php else: ?>
                                        <span class="bg-blue-50 border border-blue-100 text-blue-600 px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest">Mod Trade (BP)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="p-5 text-right align-middle">
                                    <div class="flex items-center justify-end gap-2">
                                        <!-- LOGIN AS -->
                                        <?php if(!empty($active_perms['act_login_user'])): ?>
                                        <a href="user.php?login_as_user=<?php echo $row['id']; ?>" class="bg-slate-800 hover:bg-slate-900 text-white px-4 py-2.5 rounded-xl text-xs font-bold shadow-sm active:scale-95 transition-all flex items-center gap-2"><i class="fa-solid fa-right-to-bracket"></i> Login As</a>
                                        <?php endif; ?>
                                        
                                        <!-- EDIT ACCESS -->
                                        <button onclick="openEditModal(
                                            '<?php echo $row['id']; ?>',
                                            '<?php echo addslashes($row['full_name']); ?>',
                                            '<?php echo addslashes($row['username']); ?>',
                                            '<?php echo $row['role']; ?>',
                                            '<?php echo $perms_raw; ?>'
                                        )" class="bg-white border-2 border-slate-200 text-orange-600 hover:border-orange-300 hover:text-orange-700 px-4 py-2.5 rounded-xl text-xs font-bold shadow-sm hover:bg-orange-50 active:scale-95 transition-all flex items-center gap-2"><i class="fa-solid fa-shield-halved"></i> App Permissions</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- === EDIT USER & PERMISSION MODAL (ACCORDION UI) === -->
        <div id="editModal" class="fixed inset-0 z-[100] overflow-y-auto hidden bg-slate-900/80 backdrop-blur-sm" x-data="{ acc: 'sys' }">
            <div class="flex items-center justify-center min-h-screen p-4 md:p-6">
                <div class="bg-white rounded-[2rem] shadow-2xl w-full max-w-5xl relative overflow-hidden flex flex-col max-h-[90vh] animate-fade-in-up">
                    
                    <div class="bg-slate-900 px-6 py-5 flex justify-between items-center text-white shrink-0">
                        <h3 class="text-lg font-black flex items-center gap-3 tracking-wide"><i class="fa-solid fa-user-shield text-blue-400"></i> Manage Identity & Granular Access</h3>
                        <button type="button" onclick="closeEditModal()" class="w-8 h-8 flex items-center justify-center rounded-full hover:bg-white/10 transition-colors"><i class="fa-solid fa-xmark text-lg"></i></button>
                    </div>
                    
                    <form method="post" action="" class="flex flex-col overflow-hidden h-full">
                        <div class="p-6 md:p-8 overflow-y-auto custom-scrollbar flex-1 bg-slate-50 space-y-6">
                            <input type="hidden" name="edit_id" id="edit_id">
                            
                            <!-- Basic Info -->
                            <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
                                <h4 class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-4 border-b border-slate-100 pb-2"><i class="fa-solid fa-id-card mr-1 text-blue-500"></i> Login Credentials</h4>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-5">
                                    <div><label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Name (Person/BP)</label><input type="text" name="full_name" id="edit_full_name" required class="w-full p-4 border border-slate-200 rounded-2xl bg-slate-50 outline-none focus:border-blue-500 focus:bg-white transition-all font-bold text-slate-800 shadow-inner"></div>
                                    <div><label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Login ID</label><input type="text" name="username" id="edit_username" required class="w-full p-4 border border-slate-200 rounded-2xl font-mono outline-none focus:border-blue-500 font-bold text-blue-700 bg-slate-50 focus:bg-white transition-all shadow-inner"></div>
                                </div>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">Account Role</label>
                                        <div class="relative">
                                            <select name="role" id="edit_role" class="w-full p-4 border border-slate-200 rounded-2xl outline-none font-black text-slate-700 bg-slate-50 focus:border-blue-500 focus:bg-white transition-all appearance-none cursor-pointer shadow-inner">
                                                <optgroup label="System Roles">
                                                    <option value="admin">Admin</option>
                                                    <option value="asm">ASM</option>
                                                    <option value="supervisor">Supervisor</option>
                                                    <option value="accounts">Accounts Manager</option>
                                                </optgroup>
                                                <optgroup label="Shop Roles">
                                                    <option value="shop">Modern Trade (BP Shop)</option>
                                                    <option value="retail">Retail Shop</option>
                                                </optgroup>
                                            </select>
                                            <i class="fa-solid fa-chevron-down absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1.5 ml-1">New Password (Opt)</label>
                                        <input type="text" name="new_password" class="w-full p-4 border border-slate-200 rounded-2xl outline-none placeholder:text-sm font-mono bg-slate-50 focus:bg-white focus:border-blue-500 transition-all shadow-inner" placeholder="Leave blank to keep same">
                                    </div>
                                </div>
                            </div>
                            
                            <!-- 🔥 NEW ALPINE ACCORDION UI FOR GRANULAR PERMISSIONS 🔥 -->
                            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                                
                                <?php
                                function renderToggle($key, $label, $icon) {
                                    echo "
                                    <div class='flex items-center justify-between p-3 rounded-xl hover:bg-slate-50 transition-colors'>
                                        <span class='text-xs font-bold text-slate-700 flex items-center gap-2'><i class='fa-solid $icon text-slate-400 w-5 text-center'></i> $label</span>
                                        <div class='relative inline-block w-10 align-middle select-none transition duration-200 ease-in'>
                                            <input type='hidden' name='perms[$key]' value='0'>
                                            <input type='checkbox' name='perms[$key]' id='perm_$key' class='toggle-checkbox absolute block w-5 h-5 rounded-full bg-white border-4 appearance-none cursor-pointer'/>
                                            <label for='perm_$key' class='toggle-label block overflow-hidden h-5 rounded-full bg-gray-300 cursor-pointer'></label>
                                        </div>
                                    </div>";
                                }
                                ?>

                                <!-- ACCORDION 1: Sidebar & Admin Dashboards -->
                                <div class="border-b border-slate-100">
                                    <button type="button" @click="acc = (acc === 'sys' ? '' : 'sys')" class="w-full p-5 flex justify-between items-center bg-blue-50/30 hover:bg-blue-50 transition-colors">
                                        <div class="text-left">
                                            <h4 class="font-black text-blue-800 text-sm flex items-center gap-2"><i class="fa-solid fa-desktop text-blue-500"></i> System & Sidebar Menus</h4>
                                            <p class="text-[10px] text-blue-600/70 uppercase tracking-widest font-bold mt-1">Control visibility of left sidebar items</p>
                                        </div>
                                        <i class="fa-solid fa-chevron-down text-blue-500 transition-transform" :class="acc === 'sys' ? 'rotate-180' : ''"></i>
                                    </button>
                                    <div x-show="acc === 'sys'" x-collapse class="p-5 bg-white grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-2 border-t border-blue-100">
                                        <?php renderToggle('dash_admin', 'Admin Dashboard', 'fa-gauge-high'); ?>
                                        <?php renderToggle('dash_asm', 'ASM / Area Dashboard', 'fa-route'); ?>
                                        <?php renderToggle('menu_invoice', 'Create Wholesale Invoice', 'fa-file-invoice-dollar'); ?>
                                        <?php renderToggle('menu_all_inv', 'View All Invoices', 'fa-list-check'); ?>
                                        <?php renderToggle('menu_return', 'Process Returns', 'fa-rotate-left'); ?>
                                        <?php renderToggle('menu_products', 'Products & Inventory', 'fa-tags'); ?>
                                        <?php renderToggle('menu_stock_in', 'Warehouse Stock In', 'fa-truck-ramp-box'); ?>
                                        <?php renderToggle('menu_perf', 'Performance Reports', 'fa-ranking-star'); ?>
                                        <?php renderToggle('menu_att', 'Attendance & GPS Manage', 'fa-map-location-dot'); ?>
                                        <?php renderToggle('menu_acc', 'Accounts & Finance', 'fa-vault'); ?>
                                        <?php renderToggle('menu_shops', 'Shops Directory', 'fa-store'); ?>
                                        <?php renderToggle('menu_users', 'System Users Manage', 'fa-users'); ?>
                                        <?php renderToggle('menu_reports', 'LTQT Reports', 'fa-chart-pie'); ?>
                                    </div>
                                </div>

                                <!-- ACCORDION 2: Shop Specific Tabs (Retail POS) -->
                                <div class="border-b border-slate-100">
                                    <button type="button" @click="acc = (acc === 'shop' ? '' : 'shop')" class="w-full p-5 flex justify-between items-center bg-orange-50/30 hover:bg-orange-50 transition-colors">
                                        <div class="text-left">
                                            <h4 class="font-black text-orange-800 text-sm flex items-center gap-2"><i class="fa-solid fa-cash-register text-orange-500"></i> Shop/Retail App Tabs</h4>
                                            <p class="text-[10px] text-orange-600/70 uppercase tracking-widest font-bold mt-1">Features visible inside the Shop App</p>
                                        </div>
                                        <i class="fa-solid fa-chevron-down text-orange-500 transition-transform" :class="acc === 'shop' ? 'rotate-180' : ''"></i>
                                    </button>
                                    <div x-show="acc === 'shop'" x-collapse class="p-5 bg-white grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-2 border-t border-orange-100">
                                        <?php renderToggle('dash_retail', 'Allow Retail Dashboard Access', 'fa-door-open'); ?>
                                        <?php renderToggle('tab_pos', 'Show [POS] Tab', 'fa-calculator'); ?>
                                        <?php renderToggle('tab_history', 'Show [History] Tab', 'fa-clock-rotate-left'); ?>
                                        <?php renderToggle('tab_stock', 'Show [Inventory] Tab', 'fa-boxes-stacked'); ?>
                                        <?php renderToggle('tab_accounts', 'Show [Accounts] Tab', 'fa-wallet'); ?>
                                        <?php renderToggle('tab_end_stock', 'Show [End Stock] Tab', 'fa-clipboard-check'); ?>
                                    </div>
                                </div>

                                <!-- ACCORDION 3: Performance Board Features -->
                                <div class="border-b border-slate-100">
                                    <button type="button" @click="acc = (acc === 'perf' ? '' : 'perf')" class="w-full p-5 flex justify-between items-center bg-teal-50/30 hover:bg-teal-50 transition-colors">
                                        <div class="text-left">
                                            <h4 class="font-black text-teal-800 text-sm flex items-center gap-2"><i class="fa-solid fa-ranking-star text-teal-500"></i> Performance Board Features</h4>
                                            <p class="text-[10px] text-teal-600/70 uppercase tracking-widest font-bold mt-1">Control specific features inside Performance</p>
                                        </div>
                                        <i class="fa-solid fa-chevron-down text-teal-500 transition-transform" :class="acc === 'perf' ? 'rotate-180' : ''"></i>
                                    </button>
                                    <div x-show="acc === 'perf'" x-collapse class="p-5 bg-white grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-2 border-t border-teal-100">
                                        <?php renderToggle('act_perf_gen_inv', 'Generate Monthly Invoices', 'fa-file-invoice-dollar'); ?>
                                        <?php renderToggle('view_perf_withdraw', 'View Withdrawals History', 'fa-money-bill-transfer'); ?>
                                    </div>
                                </div>

                                <!-- ACCORDION 4: Special Actions -->
                                <div>
                                    <button type="button" @click="acc = (acc === 'act' ? '' : 'act')" class="w-full p-5 flex justify-between items-center bg-red-50/30 hover:bg-red-50 transition-colors">
                                        <div class="text-left">
                                            <h4 class="font-black text-red-800 text-sm flex items-center gap-2"><i class="fa-solid fa-shield-halved text-red-500"></i> Special Actions & Overrides</h4>
                                            <p class="text-[10px] text-red-600/70 uppercase tracking-widest font-bold mt-1">High-level dangerous permissions</p>
                                        </div>
                                        <i class="fa-solid fa-chevron-down text-red-500 transition-transform" :class="acc === 'act' ? 'rotate-180' : ''"></i>
                                    </button>
                                    <div x-show="acc === 'act'" x-collapse class="p-5 bg-white grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-2 border-t border-red-100">
                                        <?php renderToggle('act_login_shop', 'Impersonate Shop (Login As)', 'fa-right-to-bracket'); ?>
                                        <?php renderToggle('act_login_user', 'Impersonate Staff/Admin', 'fa-user-secret'); ?>
                                        <?php renderToggle('act_edit_inv', 'Edit Finalized Invoices', 'fa-pen'); ?>
                                        <?php renderToggle('act_del_inv', 'Trash/Delete Invoices', 'fa-trash'); ?>
                                    </div>
                                </div>

                            </div>
                            
                        </div>

                        <div class="p-6 border-t border-slate-200 flex flex-col sm:flex-row gap-4 bg-white shrink-0">
                            <button type="button" onclick="closeEditModal()" class="w-full sm:w-1/3 py-4 bg-slate-100 font-black text-sm rounded-2xl text-slate-600 hover:bg-slate-200 transition-colors active:scale-95">Cancel</button>
                            <button type="submit" name="update_user" class="w-full sm:w-2/3 py-4 bg-blue-600 text-white font-black text-lg rounded-2xl shadow-lg shadow-blue-500/30 active:scale-95 transition-transform hover:bg-blue-700 flex justify-center items-center gap-2"><i class="fa-solid fa-floppy-disk"></i> Save Access Profile</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>

    <script>
        function openEditModal(id, fullName, username, role, permsJson) {
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_full_name').value = fullName;
            document.getElementById('edit_username').value = username;
            document.getElementById('edit_role').value = role;
            
            // 1. Reset all toggles to false
            document.querySelectorAll('.toggle-checkbox').forEach(cb => cb.checked = false);
            
            // 2. Apply saved permissions directly
            if(permsJson && permsJson !== '{}' && permsJson !== '') {
                try {
                    const perms = JSON.parse(permsJson);
                    for (const [key, value] of Object.entries(perms)) {
                        const cb = document.getElementById('perm_' + key);
                        if(cb) cb.checked = value;
                    }
                } catch(e) { console.error("Invalid JSON Perms Data", e); }
            }
            
            document.getElementById('editModal').classList.remove('hidden');
        }
        function closeEditModal() { document.getElementById('editModal').classList.add('hidden'); }
    </script>
</body>
</html>