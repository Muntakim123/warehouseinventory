<?php
include 'db.php';

// Create folder for uploading images
$upload_dir = 'uploads/products';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// Add 'image' column to products table
$sql = "ALTER TABLE products ADD COLUMN image VARCHAR(255) DEFAULT 'default.png' AFTER name";

if ($conn->query($sql) === TRUE) {
    echo "<h2 style='color:green;'>Success! 'image' column added.</h2>";
    echo "<p>Ekhon tumi Product er sathe Image upload korte parbe.</p>";
    echo "<a href='product.php'>Go to Product Page</a>";
} else {
    if(strpos($conn->error, "Duplicate column") !== false) {
        echo "<h2 style='color:orange;'>Column already exists. All good!</h2>";
        echo "<a href='product.php'>Go to Product Page</a>";
    } else {
        echo "Error updating database: " . $conn->error;
    }
}
?>