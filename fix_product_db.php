<?php
include 'db.php';
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h3>Checking Database for Product Table...</h3>";

// 1. Add 'item_no' if missing
$check1 = $conn->query("SHOW COLUMNS FROM products LIKE 'item_no'");
if ($check1->num_rows == 0) {
    $conn->query("ALTER TABLE products ADD COLUMN item_no VARCHAR(50) AFTER id");
    echo "Added column: item_no<br>";
} else {
    echo "Column 'item_no' already exists.<br>";
}

// 2. Add 'group_name' if missing
$check2 = $conn->query("SHOW COLUMNS FROM products LIKE 'group_name'");
if ($check2->num_rows == 0) {
    $conn->query("ALTER TABLE products ADD COLUMN group_name VARCHAR(100) AFTER item_no");
    echo "Added column: group_name<br>";
} else {
    echo "Column 'group_name' already exists.<br>";
}

// 3. Add 'damaged_stock' if missing
$check3 = $conn->query("SHOW COLUMNS FROM products LIKE 'damaged_stock'");
if ($check3->num_rows == 0) {
    $conn->query("ALTER TABLE products ADD COLUMN damaged_stock INT DEFAULT 0 AFTER stock_quantity");
    echo "Added column: damaged_stock<br>";
} else {
    echo "Column 'damaged_stock' already exists.<br>";
}

echo "<h3 style='color:green'>Database Check Complete!</h3>";
echo "<a href='product.php'>Go to Product Page</a>";
?>