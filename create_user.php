<?php
session_start();
include 'db.php';

// Access Check
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'asm'])) {
    header("Location: login.php");
    exit();
}

$current_role = $_SESSION['role'];
$current_user_id = $_SESSION['user_id'];
$message = "";

// 🔥 AUTO-HEAL: Update ENUM to include 'retail' role
$conn->query("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'asm', 'supervisor', 'shop', 'accounts', 'retail') NOT NULL");

// === Fetch ASMs and Supervisors for Dropdown ===
$parent_q = $conn->query("SELECT id, full_name, role FROM users WHERE role IN ('asm', 'supervisor')");
$asms = [];
$sups = [];
if($parent_q){
    while($a = $parent_q->fetch_assoc()) {
        if($a['role'] == 'asm') $asms[] = $a;
        else $sups[] = $a;
    }
}

// === HANDLE FORM SUBMISSION ===
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['create_user'])) {
    $role = $_POST['role'];
    $full_name = trim($_POST['full_name']);
    $username = trim($_POST['username']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    
    // Shop Specific Fields
    $shop_name = ($role == 'shop' || $role == 'retail') ? trim($_POST['shop_name']) : NULL;
    $address = ($role == 'shop' || $role == 'retail') ? trim($_POST['address']) : NULL;
    $margin = ($role == 'shop' || $role == 'retail') ? floatval($_POST['margin_percent']) : 0.00;
    
    // Parent ID
    $parent_id = NULL;
    if ($current_role == 'asm') {
        $parent_id = $current_user_id; // ASM is creating a shop under them
    } else {
        if (($role == 'shop' || $role == 'retail' || $role == 'supervisor') && !empty($_POST['parent_id'])) {
            $parent_id = $_POST['parent_id'];
        }
    }

    // Check if username exists
    $check_stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    $check_stmt->bind_param("s", $username);
    $check_stmt->execute();
    if ($check_stmt->get_result()->num_rows > 0) {
        $message = "<div class='bg-red-50 border border-red-200 text-red-600 px-4 py-3 rounded-xl mb-6 shadow-sm flex items-center gap-2'><i class='fa-solid fa-triangle-exclamation'></i> Username already exists! Try a different Login ID.</div>";
    } else {
        // Insert User
        $stmt = $conn->prepare("INSERT INTO users (username, password, role, full_name, shop_name, address, margin_percent, parent_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssssdi", $username, $password, $role, $full_name, $shop_name, $address, $margin, $parent_id);
        
        if ($stmt->execute()) {
            $role_text = strtoupper($role);
            $message = "<div class='bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-xl mb-6 shadow-sm flex items-center gap-2'><i class='fa-solid fa-circle-check'></i> $role_text Account created successfully!</div>";
        } else {
            $message = "<div class='bg-red-50 border border-red-200 text-red-600 px-4 py-3 rounded-xl mb-6 shadow-sm flex items-center gap-2'><i class='fa-solid fa-circle-exclamation'></i> Error creating account.</div>";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create New Account</title>
</head>
<body class="bg-slate-50 font-sans text-slate-800 antialiased">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-6 pt-24 md:pt-6 min-h-screen flex flex-col justify-center">
        
        <div class="max-w-5xl mx-auto w-full">
            <div class="mb-8">
                <h1 class="text-3xl font-black text-slate-800 tracking-tight">Create New Account</h1>
                <p class="text-slate-500 mt-1">Add Retail Shops, BP Accounts, Supervisors, or ASMs.</p>
            </div>

            <?php echo $message; ?>

            <!-- 🔥 Premium Two-Panel Form UI 🔥 -->
            <div class="flex flex-col lg:flex-row bg-white rounded-[2rem] shadow-xl overflow-hidden border border-slate-100 min-h-[600px]">
                
                <!-- Left Panel (Dark Banner) -->
                <div class="w-full lg:w-1/3 bg-slate-900 text-white p-10 flex flex-col justify-center relative overflow-hidden shrink-0">
                    <div class="absolute -left-10 -bottom-10 text-white/5 text-[200px] leading-none"><i class="fa-solid fa-user-plus"></i></div>
                    <div class="bg-blue-500 w-16 h-16 rounded-2xl flex items-center justify-center text-2xl mb-6 shadow-lg shadow-blue-500/50 relative z-10">
                        <i class="fa-solid fa-user-plus"></i>
                    </div>
                    <h2 class="text-3xl font-black mb-2 relative z-10 tracking-tight">Account Setup</h2>
                    <p class="text-slate-400 text-sm relative z-10 leading-relaxed">Fill in the credentials carefully. The Login ID must be unique. The UI will automatically adjust based on the selected role.</p>
                </div>
                
                <!-- Right Panel (Form) -->
                <div class="w-full lg:w-2/3 p-8 md:p-10">
                    <form method="post" action="">
                        <input type="hidden" name="create_user" value="1">
                        
                        <!-- Role Selection -->
                        <div class="mb-8">
                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1">Select Account Type</label>
                            <div class="relative">
                                <select name="role" id="role" onchange="toggleFields()" required class="w-full p-4 bg-white border-2 border-slate-200 rounded-2xl focus:outline-none focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10 font-bold text-slate-700 appearance-none transition-all cursor-pointer">
                                    <option value="" disabled selected>-- Select Role --</option>
                                    <?php if($current_role == 'admin'): ?>
                                        <option value="retail">Retail Shop (Direct Sale)</option>
                                        <option value="shop">Shop (BP Account)</option>
                                        <option value="supervisor">Supervisor</option>
                                        <option value="asm">ASM (Area Manager)</option>
                                        <option value="accounts">Accounts Manager</option>
                                    <?php elseif($current_role == 'asm'): ?>
                                        <option value="retail">Retail Shop (Direct Sale)</option>
                                        <option value="shop">Shop (BP Account)</option>
                                    <?php endif; ?>
                                </select>
                                <i class="fa-solid fa-chevron-down absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
                            </div>
                        </div>

                        <!-- Dynamic Section Header -->
                        <div class="relative flex items-center py-5 hidden" id="dynamic_divider">
                            <div class="flex-grow border-t border-slate-200"></div>
                            <span class="flex-shrink-0 mx-4 text-slate-400 text-[10px] font-bold uppercase tracking-widest bg-slate-50 px-3 py-1 rounded-full" id="section_title">Details</span>
                            <div class="flex-grow border-t border-slate-200"></div>
                        </div>

                        <!-- User & Login Info -->
                        <div id="user_details_section" class="space-y-5 hidden">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1" id="name_label">Full Name</label>
                                <input type="text" name="full_name" id="full_name" required class="w-full p-4 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all font-medium text-slate-700">
                            </div>
                            
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1">Login ID / Username</label>
                                    <input type="text" name="username" required autocomplete="off" class="w-full p-4 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all font-mono font-bold text-blue-700">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1">Password</label>
                                    <input type="text" name="password" required autocomplete="off" class="w-full p-4 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all font-mono font-bold text-slate-700">
                                </div>
                            </div>
                        </div>

                        <!-- Shop Info Section -->
                        <div id="shop_section" class="space-y-5 mt-6 pt-6 border-t border-slate-100 hidden">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1">Shop Name</label>
                                <input type="text" name="shop_name" id="shop_name" class="w-full p-4 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all font-bold text-slate-800">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1">Shop Address</label>
                                <textarea name="address" rows="2" class="w-full p-4 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all text-sm"></textarea>
                            </div>
                            
                            <!-- Hierarchy & Margin -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1">Margin / Discount (%)</label>
                                    <div class="relative">
                                        <i class="fa-solid fa-percent absolute left-4 top-1/2 -translate-y-1/2 text-slate-400"></i>
                                        <input type="number" step="0.01" name="margin_percent" value="0" class="w-full pl-10 pr-4 py-4 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all font-black text-blue-600">
                                    </div>
                                </div>
                                
                                <!-- Admin Only: Parent Assignment -->
                                <?php if($current_role == 'admin'): ?>
                                <div id="parent_section" class="hidden">
                                    <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-2 ml-1">Assign ASM / Supervisor</label>
                                    <div class="relative">
                                        <select name="parent_id" class="w-full p-4 bg-slate-50 border border-slate-200 rounded-2xl focus:outline-none focus:border-blue-500 focus:bg-white transition-all appearance-none text-sm font-medium text-slate-700">
                                            <option value="">-- Direct (Under Admin) --</option>
                                            <optgroup label="Area Managers (ASM)">
                                                <?php foreach($asms as $asm): ?>
                                                    <option value="<?php echo $asm['id']; ?>"><?php echo $asm['full_name']; ?></option>
                                                <?php endforeach; ?>
                                            </optgroup>
                                            <optgroup label="Supervisors">
                                                <?php foreach($sups as $sup): ?>
                                                    <option value="<?php echo $sup['id']; ?>"><?php echo $sup['full_name']; ?></option>
                                                <?php endforeach; ?>
                                            </optgroup>
                                        </select>
                                        <i class="fa-solid fa-chevron-down absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Submit Button -->
                        <div class="mt-8 hidden" id="submit_section">
                            <button type="submit" class="w-full py-4 bg-blue-600 hover:bg-blue-700 text-white font-black text-lg rounded-2xl shadow-xl shadow-blue-500/30 active:scale-95 transition-all flex items-center justify-center gap-2 hover:-translate-y-1">
                                <i class="fa-solid fa-user-plus"></i> Create Account
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    </main>

    <script>
        function toggleFields() {
            const role = document.getElementById('role').value;
            
            const divider = document.getElementById('dynamic_divider');
            const sectionTitle = document.getElementById('section_title');
            const userSection = document.getElementById('user_details_section');
            const shopSection = document.getElementById('shop_section');
            const parentSection = document.getElementById('parent_section');
            const submitSection = document.getElementById('submit_section');
            
            const nameLabel = document.getElementById('name_label');
            const nameInput = document.getElementById('full_name');
            const shopInput = document.getElementById('shop_name');
            
            // Show base sections
            divider.classList.remove('hidden');
            userSection.classList.remove('hidden');
            submitSection.classList.remove('hidden');
            
            // Reset
            shopSection.classList.add('hidden');
            if(parentSection) parentSection.classList.add('hidden');
            shopInput.required = false;

            if (role === 'retail') {
                sectionTitle.innerText = "RETAIL SHOP DETAILS";
                nameLabel.innerText = "Owner / Contact Person";
                nameInput.placeholder = "e.g. Rahim Uddin";
                shopSection.classList.remove('hidden');
                if(parentSection) parentSection.classList.remove('hidden');
                shopInput.required = true;
            } 
            else if (role === 'shop') {
                sectionTitle.innerText = "BP & SHOP DETAILS";
                nameLabel.innerText = "Brand Promoter (BP) Name";
                nameInput.placeholder = "e.g. John Doe";
                shopSection.classList.remove('hidden');
                if(parentSection) parentSection.classList.remove('hidden');
                shopInput.required = true;
            } 
            else if (role === 'supervisor') {
                sectionTitle.innerText = "SUPERVISOR DETAILS";
                nameLabel.innerText = "Supervisor Full Name";
                nameInput.placeholder = "e.g. Kazi Rahman";
                if(parentSection) parentSection.classList.remove('hidden');
            } 
            else if (role === 'asm') {
                sectionTitle.innerText = "AREA MANAGER DETAILS";
                nameLabel.innerText = "ASM Full Name";
                nameInput.placeholder = "e.g. Hasan Ali";
            } 
            else if (role === 'accounts') {
                sectionTitle.innerText = "ACCOUNTS MANAGER";
                nameLabel.innerText = "Manager Full Name";
                nameInput.placeholder = "e.g. Finance Officer";
            } 
            else {
                sectionTitle.innerText = "ADMIN DETAILS";
                nameLabel.innerText = "Admin Full Name";
                nameInput.placeholder = "e.g. System Admin";
            }
        }
    </script>
</body>
</html>