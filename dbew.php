<?php
include 'db.php';

// 1. Update ENUM to include 'accounts' role
$sql_role = "ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'asm', 'supervisor', 'shop', 'accounts') NOT NULL";
$conn->query($sql_role);

// 2. Create Banks / Cash Table
$sql_banks = "CREATE TABLE IF NOT EXISTS acc_banks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_name VARCHAR(100) NOT NULL,
    account_type ENUM('bank', 'cash', 'mobile_banking') DEFAULT 'bank',
    balance DECIMAL(15,2) DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";
$conn->query($sql_banks);

// Insert default Cash account if not exists
$check_cash = $conn->query("SELECT id FROM acc_banks WHERE account_type = 'cash'");
if ($check_cash->num_rows == 0) {
    $conn->query("INSERT INTO acc_banks (account_name, account_type, balance) VALUES ('Main Cash Drawer', 'cash', 0)");
}

// 3. Create Account Transactions Table
$sql_trans = "CREATE TABLE IF NOT EXISTS acc_transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bank_id INT NOT NULL,
    type ENUM('income', 'expense') NOT NULL,
    amount DECIMAL(15,2) NOT NULL,
    category VARCHAR(100),
    note TEXT,
    trans_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (bank_id) REFERENCES acc_banks(id) ON DELETE CASCADE
)";
$conn->query($sql_trans);

// 4. Create Employees Table
$sql_emp = "CREATE TABLE IF NOT EXISTS acc_employees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    designation VARCHAR(100),
    phone VARCHAR(20),
    basic_salary DECIMAL(10,2) DEFAULT 0.00,
    join_date DATE,
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";
$conn->query($sql_emp);

// 5. Create Salary Payments Table
$sql_salary = "CREATE TABLE IF NOT EXISTS acc_salary (
    id INT AUTO_INCREMENT PRIMARY KEY,
    emp_id INT NOT NULL,
    bank_id INT NOT NULL,
    salary_month VARCHAR(20) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    paid_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (emp_id) REFERENCES acc_employees(id) ON DELETE CASCADE,
    FOREIGN KEY (bank_id) REFERENCES acc_banks(id)
)";
$conn->query($sql_salary);

echo "<h2 style='color:green;'>Success! Accounts Database Tables Created.</h2>";
echo "<p>Ekhon apni Accounts system use korte parben.</p>";
echo "<a href='login.php'>Go to Login</a>";
?>