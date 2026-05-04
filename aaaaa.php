<?php
include 'db.php';

$sql = "ALTER TABLE users ADD COLUMN permissions TEXT NULL AFTER role";

if ($conn->query($sql) === TRUE) {
    echo "<h2 style='color:green;'>Success! Dynamic Permissions System Activated.</h2>";
    echo "<a href='login.php'>Go to Login</a>";
} else {
    if(strpos($conn->error, "Duplicate column") !== false) {
        echo "<h2 style='color:orange;'>System is already updated!</h2>";
    } else {
        echo "Error: " . $conn->error;
    }
}
?>