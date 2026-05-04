<?php
include 'db.php';

// Add columns for Soft Delete
$sql = "ALTER TABLE invoices 
        ADD COLUMN is_deleted TINYINT DEFAULT 0 AFTER final_amount,
        ADD COLUMN deleted_at DATETIME NULL AFTER is_deleted";

if ($conn->query($sql) === TRUE) {
    echo "<h2 style='color:green;'>Success! Trash System Ready.</h2>";
    echo "<p>Now you can delete and restore invoices.</p>";
    echo "<a href='all_invoices.php'>Go to All Invoices</a>";
} else {
    // If already exists
    if(strpos($conn->error, "Duplicate column") !== false) {
        echo "<h2 style='color:orange;'>System already updated!</h2>";
        echo "<a href='all_invoices.php'>Go to All Invoices</a>";
    } else {
        echo "Error: " . $conn->error;
    }
}
?>