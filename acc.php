<?php
session_start();
// Include the DB connection from the parent directory
include '../db.php';
mysqli_report(MYSQLI_REPORT_OFF);

// Ensure timezone is correct
$conn->query("SET time_zone = '+06:00'");
date_default_timezone_set('Asia/Dhaka');

// Access Check: Only Admin or Accounts role can access
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'accounts'])) {
    header("Location: ../login.php");
    exit();
}

$user_role = $_SESSION['role'];
$message = "";

// ==========================================
// 🚀 HANDLE FORM SUBMISSIONS
// ==========================================
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // 1. Add Bank/Cash Account
    if (isset($_POST['add_bank'])) {
        $acc_name = trim($_POST['account_name']);
        $acc_type = $_POST['account_type'];
        $initial_balance = (float)$_POST['initial_balance'];
        
        $stmt = $conn->prepare("INSERT INTO acc_banks (account_name, account_type, balance) VALUES (?, ?, ?)");
        $stmt->bind_param("ssd", $acc_name, $acc_type, $initial_balance);
        if ($stmt->execute()) {
            $message = "<div class='bg-green-100 text-green-700 p-3 rounded-lg mb-4 font-bold'>Account Created Successfully!</div>";
        }
    }
    
    // 2. Add Transaction (Income / Expense)
    if (isset($_POST['add_transaction'])) {
        $bank_id = (int)$_POST['bank_id'];
        $type = $_POST['type']; // income or expense
        $amount = (float)$_POST['amount'];
        $category = $_POST['category'];
        $note = $_POST['note'];
        
        $conn->begin_transaction();
        try {
            // Update Bank Balance
            if ($type == 'income') {
                $conn->query("UPDATE acc_banks SET balance = balance + $amount WHERE id = $bank_id");
            } else {
                // Check sufficient balance
                $bal = $conn->query("SELECT balance FROM acc_banks WHERE id = $bank_id")->fetch_assoc()['balance'];
                if ($amount > $bal) throw new Exception("Insufficient balance in selected account!");
                $conn->query("UPDATE acc_banks SET balance = balance - $amount WHERE id = $bank_id");
            }
            
            // Log Transaction
            $stmt = $conn->prepare("INSERT INTO acc_transactions (bank_id, type, amount, category, note) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("isdss", $bank_id, $type, $amount, $category, $note);
            $stmt->execute();
            
            $conn->commit();
            $message = "<div class='bg-green-100 text-green-700 p-3 rounded-lg mb-4 font-bold'>Transaction Successful!</div>";
        } catch(Exception $e) {
            $conn->rollback();
            $message = "<div class='bg-red-100 text-red-700 p-3 rounded-lg mb-4 font-bold'>Error: ".$e->getMessage()."</div>";
        }
    }

    // 3. Add Employee
    if (isset($_POST['add_employee'])) {
        $name = $_POST['emp_name'];
        $designation = $_POST['designation'];
        $phone = $_POST['phone'];
        $salary = (float)$_POST['basic_salary'];
        $join_date = $_POST['join_date'];
        
        $stmt = $conn->prepare("INSERT INTO acc_employees (name, designation, phone, basic_salary, join_date) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("sssds", $name, $designation, $phone, $salary, $join_date);
        if ($stmt->execute()) {
            $message = "<div class='bg-green-100 text-green-700 p-3 rounded-lg mb-4 font-bold'>Employee Added!</div>";
        }
    }

    // 4. Pay Salary
    if (isset($_POST['pay_salary'])) {
        $emp_id = (int)$_POST['emp_id'];
        $bank_id = (int)$_POST['bank_id'];
        $month = $_POST['salary_month']; // e.g. 2026-04
        $amount = (float)$_POST['amount'];
        
        $conn->begin_transaction();
        try {
            $bal = $conn->query("SELECT balance FROM acc_banks WHERE id = $bank_id")->fetch_assoc()['balance'];
            if ($amount > $bal) throw new Exception("Insufficient balance in account to pay salary!");
            
            $conn->query("UPDATE acc_banks SET balance = balance - $amount WHERE id = $bank_id");
            
            $stmt = $conn->prepare("INSERT INTO acc_salary (emp_id, bank_id, salary_month, amount) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("iisd", $emp_id, $bank_id, $month, $amount);
            $stmt->execute();
            
            // Also log to general transactions
            $note = "Salary for $month";
            $conn->query("INSERT INTO acc_transactions (bank_id, type, amount, category, note) VALUES ($bank_id, 'expense', $amount, 'Salary Payment', '$note')");
            
            $conn->commit();
            $message = "<div class='bg-green-100 text-green-700 p-3 rounded-lg mb-4 font-bold'>Salary Paid Successfully!</div>";
        } catch(Exception $e) {
            $conn->rollback();
            $message = "<div class='bg-red-100 text-red-700 p-3 rounded-lg mb-4 font-bold'>Error: ".$e->getMessage()."</div>";
        }
    }
}

// ==========================================
// 📊 FETCH DASHBOARD STATISTICS
// ==========================================
// 1. Total TP Sales (Ever)
$tp_sale_q = $conn->query("SELECT SUM(quantity * sale_price) as total_mrp, SUM(s.quantity * p.buy_price) as total_tp FROM shop_sales s JOIN products p ON s.product_id = p.id");
$tp_sale_data = $tp_sale_q->fetch_assoc();
$total_tp_sales = $tp_sale_data['total_tp'] ?? 0;

// 2. Dues/Money Left in Shops (TP Balance of all shops)
$dues_q = $conn->query("SELECT SUM(tp_balance) as total_dues FROM users WHERE role = 'shop'");
$total_shop_dues = $dues_q->fetch_assoc()['total_dues'] ?? 0;

// 3. Total Withdrawals from Shops (Money collected from field)
$with_q = $conn->query("SELECT SUM(amount) as total_withdraw FROM shop_transactions WHERE type = 'withdraw'");
$total_withdrawn = $with_q->fetch_assoc()['total_withdraw'] ?? 0;

// 4. Current Bank & Cash Balance
$bank_q = $conn->query("SELECT SUM(balance) as total_bank FROM acc_banks");
$total_bank_balance = $bank_q->fetch_assoc()['total_bank'] ?? 0;

// Lists for Forms and Tables
$banks = [];
$bq = $conn->query("SELECT * FROM acc_banks ORDER BY account_type DESC, id ASC");
while($b = $bq->fetch_assoc()) $banks[] = $b;

$employees = [];
$eq = $conn->query("SELECT * FROM acc_employees WHERE status='active' ORDER BY name ASC");
while($e = $eq->fetch_assoc()) $employees[] = $e;

$shop_withdrawals = $conn->query("SELECT st.*, u.shop_name FROM shop_transactions st JOIN users u ON st.shop_id = u.id WHERE st.type='withdraw' ORDER BY st.transaction_date DESC LIMIT 50");
$acc_trans = $conn->query("SELECT t.*, b.account_name FROM acc_transactions t JOIN acc_banks b ON t.bank_id = b.id ORDER BY t.trans_date DESC LIMIT 50");
$salaries = $conn->query("SELECT s.*, e.name, b.account_name FROM acc_salary s JOIN acc_employees e ON s.emp_id = e.id JOIN acc_banks b ON s.bank_id = b.id ORDER BY s.paid_date DESC LIMIT 50");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Finance & Accounts Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;700;900&display=swap');
        body { font-family: 'Poppins', sans-serif; background: #f8fafc; }
        .scrollbar-hide::-webkit-scrollbar { display: none; }
        [x-cloak] { display: none !important; }
    </style>
</head>
<body x-data="{ tab: 'overview', showModal: null }">

    <!-- Standalone Header for Accounts -->
    <header class="bg-slate-900 text-white p-4 shadow-lg sticky top-0 z-50 flex justify-between items-center">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 bg-emerald-500 rounded-lg flex items-center justify-center text-xl font-bold">
                <i class="fa-solid fa-vault"></i>
            </div>
            <div>
                <h1 class="text-xl font-black leading-tight tracking-wide">SHADOW FINANCE</h1>
                <p class="text-[10px] text-emerald-300 font-bold uppercase tracking-widest">Accounts Management</p>
            </div>
        </div>
        <div class="flex gap-3">
            <?php if($user_role == 'admin'): ?>
                <a href="../dashboard_admin.php" class="bg-white/10 hover:bg-white/20 text-white px-4 py-2 rounded-lg text-sm font-bold transition-colors">
                    <i class="fa-solid fa-arrow-left mr-1"></i> Back to Admin
                </a>
            <?php else: ?>
                <a href="../logout.php" class="bg-red-500 hover:bg-red-600 text-white px-4 py-2 rounded-lg text-sm font-bold transition-colors">
                    <i class="fa-solid fa-right-from-bracket mr-1"></i> Logout
                </a>
            <?php endif; ?>
        </div>
    </header>

    <main class="p-4 md:p-8 max-w-7xl mx-auto min-h-screen">
        
        <?php echo $message; ?>

        <!-- === TABS === -->
        <div class="flex w-full mb-6 bg-white p-1 rounded-xl shadow-sm border border-slate-200 overflow-x-auto scrollbar-hide gap-1">
            <button @click="tab = 'overview'" :class="tab === 'overview' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 py-3 px-4 rounded-lg font-bold text-xs md:text-sm transition-all whitespace-nowrap">
                <i class="fa-solid fa-chart-line mr-1"></i> Financial Overview
            </button>
            <button @click="tab = 'banks'" :class="tab === 'banks' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 py-3 px-4 rounded-lg font-bold text-xs md:text-sm transition-all whitespace-nowrap">
                <i class="fa-solid fa-building-columns mr-1"></i> Banks & Cash
            </button>
            <button @click="tab = 'hr'" :class="tab === 'hr' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-500 hover:bg-slate-50'" class="flex-1 py-3 px-4 rounded-lg font-bold text-xs md:text-sm transition-all whitespace-nowrap">
                <i class="fa-solid fa-users-gear mr-1"></i> HR & Payroll
            </button>
        </div>

        <!-- ========================================================== -->
        <!-- TAB 1: OVERVIEW -->
        <!-- ========================================================== -->
        <div x-cloak x-show="tab === 'overview'" class="space-y-6">
            
            <!-- Core Metric Cards -->
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                
                <div class="bg-white p-5 rounded-2xl border-l-4 border-blue-500 shadow-sm">
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">Total TP Sales (Platform)</p>
                    <h3 class="text-2xl font-black text-slate-800">৳ <?php echo number_format($total_tp_sales); ?></h3>
                    <p class="text-[10px] text-blue-500 mt-2 font-medium">Lifetime value generated</p>
                </div>
                
                <div class="bg-white p-5 rounded-2xl border-l-4 border-orange-500 shadow-sm">
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">Money Pending in Shops</p>
                    <h3 class="text-2xl font-black text-orange-600">৳ <?php echo number_format($total_shop_dues); ?></h3>
                    <p class="text-[10px] text-orange-500 mt-2 font-medium">To be collected from field</p>
                </div>

                <div class="bg-white p-5 rounded-2xl border-l-4 border-purple-500 shadow-sm">
                    <p class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-1">Total Collections (Withdraws)</p>
                    <h3 class="text-2xl font-black text-purple-600">৳ <?php echo number_format($total_withdrawn); ?></h3>
                    <p class="text-[10px] text-purple-500 mt-2 font-medium">Collected from shop balances</p>
                </div>

                <div class="bg-gradient-to-br from-emerald-500 to-teal-600 p-5 rounded-2xl shadow-lg text-white">
                    <p class="text-xs font-bold text-emerald-100 uppercase tracking-wider mb-1">Total Liquid Assets</p>
                    <h3 class="text-3xl font-black text-white">৳ <?php echo number_format($total_bank_balance); ?></h3>
                    <p class="text-[10px] text-emerald-200 mt-2 font-medium">Sum of all Bank & Cash accounts</p>
                </div>
            </div>

            <!-- Shop Collections Table -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 bg-slate-50 border-b border-slate-100 flex justify-between items-center">
                    <h3 class="font-bold text-slate-700"><i class="fa-solid fa-money-bill-trend-up text-blue-500 mr-2"></i> Recent Field Collections (From Shops)</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-100 text-[10px] font-bold uppercase text-slate-500 tracking-wider">
                            <tr><th class="p-4">Date</th><th class="p-4">Shop Name</th><th class="p-4">Note</th><th class="p-4 text-right">Amount Collected</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php if($shop_withdrawals->num_rows == 0): echo "<tr><td colspan='4' class='p-6 text-center text-slate-400'>No collections yet.</td></tr>"; else: while($row = $shop_withdrawals->fetch_assoc()): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="p-4 text-slate-500 text-xs"><?php echo date('d M Y, h:i A', strtotime($row['transaction_date'])); ?></td>
                                <td class="p-4 font-bold text-slate-800"><?php echo $row['shop_name']; ?></td>
                                <td class="p-4 text-xs text-slate-400 font-mono"><?php echo $row['note']; ?></td>
                                <td class="p-4 text-right font-black text-blue-600">৳ <?php echo number_format($row['amount']); ?></td>
                            </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ========================================================== -->
        <!-- TAB 2: BANKS & CASH -->
        <!-- ========================================================== -->
        <div x-cloak x-show="tab === 'banks'" class="space-y-6">
            
            <div class="flex justify-end gap-3 mb-4">
                <button @click="showModal = 'addBank'" class="bg-slate-800 text-white px-4 py-2 rounded-lg font-bold text-sm shadow hover:bg-slate-900 transition-colors">
                    <i class="fa-solid fa-plus mr-1"></i> Add Account
                </button>
                <button @click="showModal = 'addTrans'" class="bg-emerald-600 text-white px-4 py-2 rounded-lg font-bold text-sm shadow hover:bg-emerald-700 transition-colors">
                    <i class="fa-solid fa-money-bill-transfer mr-1"></i> Entry Income/Expense
                </button>
            </div>

            <!-- Accounts Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4">
                <?php foreach($banks as $bank): 
                    $icon = $bank['account_type'] == 'cash' ? 'fa-wallet text-green-500' : ($bank['account_type'] == 'mobile_banking' ? 'fa-mobile-screen-button text-purple-500' : 'fa-building-columns text-blue-500');
                ?>
                <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200">
                    <div class="flex justify-between items-start mb-4">
                        <i class="fa-solid <?php echo $icon; ?> text-3xl"></i>
                        <span class="bg-slate-100 text-slate-500 px-2 py-1 rounded text-[10px] font-bold uppercase"><?php echo $bank['account_type']; ?></span>
                    </div>
                    <h3 class="font-bold text-slate-800 text-lg leading-tight mb-1"><?php echo $bank['account_name']; ?></h3>
                    <p class="text-3xl font-black text-slate-800 mt-3">৳ <?php echo number_format($bank['balance'], 2); ?></p>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Transaction Ledger -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 bg-slate-50 border-b border-slate-100">
                    <h3 class="font-bold text-slate-700"><i class="fa-solid fa-book text-emerald-500 mr-2"></i> Account Ledger</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-100 text-[10px] font-bold uppercase text-slate-500 tracking-wider">
                            <tr><th class="p-4">Date</th><th class="p-4">Account</th><th class="p-4">Category / Note</th><th class="p-4 text-right">Income</th><th class="p-4 text-right">Expense</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php if($acc_trans->num_rows == 0): echo "<tr><td colspan='5' class='p-6 text-center text-slate-400'>No transactions found.</td></tr>"; else: while($row = $acc_trans->fetch_assoc()): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="p-4 text-slate-500 text-xs"><?php echo date('d M Y, h:i A', strtotime($row['trans_date'])); ?></td>
                                <td class="p-4 font-bold text-slate-700"><?php echo $row['account_name']; ?></td>
                                <td class="p-4">
                                    <div class="font-bold text-slate-600 text-xs"><?php echo $row['category']; ?></div>
                                    <div class="text-[10px] text-slate-400 font-mono"><?php echo $row['note']; ?></div>
                                </td>
                                <td class="p-4 text-right font-black text-emerald-500"><?php echo $row['type'] == 'income' ? '+ ৳' . number_format($row['amount']) : '-'; ?></td>
                                <td class="p-4 text-right font-black text-red-500"><?php echo $row['type'] == 'expense' ? '- ৳' . number_format($row['amount']) : '-'; ?></td>
                            </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ========================================================== -->
        <!-- TAB 3: HR & PAYROLL -->
        <!-- ========================================================== -->
        <div x-cloak x-show="tab === 'hr'" class="space-y-6">
            
            <div class="flex justify-end gap-3 mb-4">
                <button @click="showModal = 'addEmp'" class="bg-slate-800 text-white px-4 py-2 rounded-lg font-bold text-sm shadow hover:bg-slate-900 transition-colors">
                    <i class="fa-solid fa-user-plus mr-1"></i> Add Employee
                </button>
                <button @click="showModal = 'paySalary'" class="bg-purple-600 text-white px-4 py-2 rounded-lg font-bold text-sm shadow hover:bg-purple-700 transition-colors">
                    <i class="fa-solid fa-hand-holding-dollar mr-1"></i> Pay Salary
                </button>
            </div>

            <!-- Employee List -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                <div class="p-4 bg-slate-50 border-b border-slate-100">
                    <h3 class="font-bold text-slate-700"><i class="fa-solid fa-users text-blue-500 mr-2"></i> Active Employees</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-slate-100 text-[10px] font-bold uppercase text-slate-500 tracking-wider">
                            <tr><th class="p-4">Employee Name</th><th class="p-4">Designation & Phone</th><th class="p-4 text-center">Join Date</th><th class="p-4 text-right">Basic Salary</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php if(empty($employees)): echo "<tr><td colspan='4' class='p-6 text-center text-slate-400'>No employees found.</td></tr>"; else: foreach($employees as $emp): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="p-4 font-bold text-slate-800 text-base"><?php echo $emp['name']; ?></td>
                                <td class="p-4">
                                    <div class="font-bold text-slate-600 text-xs uppercase"><?php echo $emp['designation']; ?></div>
                                    <div class="text-xs text-slate-400 font-mono"><i class="fa-solid fa-phone mr-1"></i> <?php echo $emp['phone']; ?></div>
                                </td>
                                <td class="p-4 text-center text-slate-500 text-xs"><?php echo date('d M Y', strtotime($emp['join_date'])); ?></td>
                                <td class="p-4 text-right font-black text-slate-800">৳ <?php echo number_format($emp['basic_salary']); ?></td>
                            </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Salary History -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden mt-6">
                <div class="p-4 bg-purple-50 border-b border-purple-100">
                    <h3 class="font-bold text-purple-800"><i class="fa-solid fa-money-check text-purple-500 mr-2"></i> Recent Salary Disbursements</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm whitespace-nowrap">
                        <thead class="bg-white text-[10px] font-bold uppercase text-slate-400 tracking-wider border-b border-slate-100">
                            <tr><th class="p-4">Date Paid</th><th class="p-4">Employee</th><th class="p-4">Salary Month</th><th class="p-4">Paid From</th><th class="p-4 text-right">Amount Paid</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            <?php if($salaries->num_rows == 0): echo "<tr><td colspan='5' class='p-6 text-center text-slate-400'>No salary records.</td></tr>"; else: while($row = $salaries->fetch_assoc()): ?>
                            <tr class="hover:bg-slate-50">
                                <td class="p-4 text-slate-500 text-xs"><?php echo date('d M Y', strtotime($row['paid_date'])); ?></td>
                                <td class="p-4 font-bold text-slate-800"><?php echo $row['name']; ?></td>
                                <td class="p-4 text-center"><span class="bg-purple-100 text-purple-700 px-2 py-1 rounded text-xs font-bold"><?php echo date('F Y', strtotime($row['salary_month']."-01")); ?></span></td>
                                <td class="p-4 text-slate-500 text-xs font-bold"><?php echo $row['account_name']; ?></td>
                                <td class="p-4 text-right font-black text-red-500">৳ <?php echo number_format($row['amount']); ?></td>
                            </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- ========================================================== -->
        <!-- MODALS -->
        <!-- ========================================================== -->

        <!-- Add Bank Modal -->
        <div x-show="showModal === 'addBank'" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4">
            <div @click.away="showModal = null" class="bg-white rounded-2xl w-full max-w-sm shadow-2xl overflow-hidden">
                <div class="p-4 bg-slate-800 text-white flex justify-between items-center">
                    <h3 class="font-bold">Add Account</h3>
                    <button @click="showModal = null"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form method="post" class="p-5 space-y-4">
                    <input type="hidden" name="add_bank" value="1">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Account Name</label>
                        <input type="text" name="account_name" required class="w-full p-3 border rounded-xl focus:border-emerald-500 outline-none" placeholder="e.g. City Bank 1024..">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Type</label>
                        <select name="account_type" class="w-full p-3 border rounded-xl focus:border-emerald-500 outline-none">
                            <option value="bank">Bank Account</option>
                            <option value="cash">Cash Drawer</option>
                            <option value="mobile_banking">Mobile Banking (Bkash/Nagad)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Opening Balance</label>
                        <input type="number" name="initial_balance" step="0.01" value="0" class="w-full p-3 border rounded-xl font-bold text-lg text-emerald-600 outline-none">
                    </div>
                    <button type="submit" class="w-full py-3 bg-emerald-600 text-white font-bold rounded-xl hover:bg-emerald-700">Save Account</button>
                </form>
            </div>
        </div>

        <!-- Add Transaction Modal -->
        <div x-show="showModal === 'addTrans'" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4">
            <div @click.away="showModal = null" class="bg-white rounded-2xl w-full max-w-sm shadow-2xl overflow-hidden">
                <div class="p-4 bg-emerald-600 text-white flex justify-between items-center">
                    <h3 class="font-bold">Income / Expense Entry</h3>
                    <button @click="showModal = null"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form method="post" class="p-5 space-y-4">
                    <input type="hidden" name="add_transaction" value="1">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Select Account</label>
                        <select name="bank_id" required class="w-full p-3 border rounded-xl focus:border-emerald-500 outline-none">
                            <?php foreach($banks as $b): ?>
                                <option value="<?php echo $b['id']; ?>"><?php echo $b['account_name']; ?> (Bal: ৳<?php echo $b['balance']; ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="flex items-center gap-2 p-3 border rounded-xl cursor-pointer bg-slate-50 hover:bg-emerald-50 border-emerald-200">
                            <input type="radio" name="type" value="income" required class="w-4 h-4 text-emerald-600">
                            <span class="font-bold text-emerald-700 text-sm">Income In (+)</span>
                        </label>
                        <label class="flex items-center gap-2 p-3 border rounded-xl cursor-pointer bg-slate-50 hover:bg-red-50 border-red-200">
                            <input type="radio" name="type" value="expense" required class="w-4 h-4 text-red-600">
                            <span class="font-bold text-red-700 text-sm">Expense Out (-)</span>
                        </label>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Amount ৳</label>
                        <input type="number" name="amount" step="0.01" required class="w-full p-4 border rounded-xl font-black text-2xl text-center outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Category / Reason</label>
                        <input type="text" name="category" required class="w-full p-3 border rounded-xl outline-none" placeholder="e.g. Office Rent, Add Money">
                    </div>
                    <div>
                        <input type="text" name="note" class="w-full p-3 border rounded-xl text-sm outline-none" placeholder="Optional short note...">
                    </div>
                    <button type="submit" class="w-full py-3 bg-slate-800 text-white font-bold rounded-xl hover:bg-slate-900">Confirm Entry</button>
                </form>
            </div>
        </div>

        <!-- Add Employee Modal -->
        <div x-show="showModal === 'addEmp'" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4">
            <div @click.away="showModal = null" class="bg-white rounded-2xl w-full max-w-sm shadow-2xl overflow-hidden">
                <div class="p-4 bg-slate-800 text-white flex justify-between items-center">
                    <h3 class="font-bold">Add Employee</h3>
                    <button @click="showModal = null"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form method="post" class="p-5 space-y-4">
                    <input type="hidden" name="add_employee" value="1">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Name</label>
                        <input type="text" name="emp_name" required class="w-full p-3 border rounded-xl outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Designation</label>
                        <input type="text" name="designation" required class="w-full p-3 border rounded-xl outline-none" placeholder="e.g. Delivery Man, Staff">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Phone</label>
                        <input type="text" name="phone" class="w-full p-3 border rounded-xl outline-none font-mono text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Basic Salary</label>
                        <input type="number" name="basic_salary" step="0.01" required class="w-full p-3 border rounded-xl font-bold text-lg outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Join Date</label>
                        <input type="date" name="join_date" value="<?php echo date('Y-m-d'); ?>" required class="w-full p-3 border rounded-xl outline-none text-sm">
                    </div>
                    <button type="submit" class="w-full py-3 bg-blue-600 text-white font-bold rounded-xl hover:bg-blue-700">Save Employee</button>
                </form>
            </div>
        </div>

        <!-- Pay Salary Modal -->
        <div x-show="showModal === 'paySalary'" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4">
            <div @click.away="showModal = null" class="bg-white rounded-2xl w-full max-w-sm shadow-2xl overflow-hidden">
                <div class="p-4 bg-purple-600 text-white flex justify-between items-center">
                    <h3 class="font-bold">Disburse Salary</h3>
                    <button @click="showModal = null"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <form method="post" class="p-5 space-y-4">
                    <input type="hidden" name="pay_salary" value="1">
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Select Employee</label>
                        <select name="emp_id" required class="w-full p-3 border rounded-xl focus:border-purple-500 outline-none">
                            <option value="">-- Choose Employee --</option>
                            <?php foreach($employees as $e): ?>
                                <option value="<?php echo $e['id']; ?>"><?php echo $e['name']; ?> (Salary: ৳<?php echo $e['basic_salary']; ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Pay From Account</label>
                        <select name="bank_id" required class="w-full p-3 border rounded-xl focus:border-purple-500 outline-none">
                            <?php foreach($banks as $b): ?>
                                <option value="<?php echo $b['id']; ?>"><?php echo $b['account_name']; ?> (Bal: ৳<?php echo $b['balance']; ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Salary Month</label>
                            <input type="month" name="salary_month" value="<?php echo date('Y-m'); ?>" required class="w-full p-3 border rounded-xl outline-none text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Amount ৳</label>
                            <input type="number" name="amount" step="0.01" required class="w-full p-3 border rounded-xl font-bold text-lg text-red-600 outline-none">
                        </div>
                    </div>
                    <button type="submit" class="w-full py-3 bg-slate-800 text-white font-bold rounded-xl hover:bg-slate-900 mt-2">Confirm Payment</button>
                </form>
            </div>
        </div>

    </main>
</body>
</html>