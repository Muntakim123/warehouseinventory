<?php
$servername = "localhost";
$username = "shadowgl_skincare";
$password = "Shadow@123456"; // Your database password
$dbname = "shadowgl_skincare";

$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>