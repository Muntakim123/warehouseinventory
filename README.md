📦 Shadow POS - Next-Gen Retail & Distribution EcosystemShadow POS is a robust, dynamic, and mobile-optimized Point of Sale (POS) and Distribution Management System built with PHP and MySQL. It integrates real-time inventory synchronization, multi-tier discount mathematics, and strict GPS-based field force attendance into a single, cohesive ecosystem.✨ Core FeaturesGranular Role Management: 27-point permission matrix covering Admin, Area Sales Manager (ASM), Supervisor, and BP/Retail Shops.Smart POS Checkout: Lightning-fast cart logic with automated calculation of Base Margin (%) and Retail Commission (%).Live Field Tracking: 80-meter strict GPS geofencing for daily attendance, eliminating proxy check-ins.Multi-ASM Hierarchy: Assign up to 5 Supervisors/ASMs to a single shop with FIND_IN_SET query architecture.Real-Time Inventory Sync: Automated stock deductions on sale and auto-restorations upon invoice deletion.Thermal Receipt Printing: Built-in, web-native Bluetooth/USB thermal receipt generation.PWA Ready: Touch-optimized interface utilizing Tailwind CSS and Alpine.js for an app-like experience.🛠️ Tech StackBackend: PHP (Core/Procedural)Database: MySQL (Relational Schema, 3NF, ACID-compliant transactions)Frontend: HTML5, CSS3 (Tailwind CSS), JavaScript (Alpine.js)Icons: FontAwesome 6🚀 Installation & Database Setup GuideFollow these steps carefully to deploy the application on your local server (XAMPP/WAMP) or live cPanel hosting.Step 1: Upload Project FilesCopy the entire project folder to your local server directory (e.g., htdocs for XAMPP or www for WAMP) or upload it to your live server's public_html directory.Step 2: Database Setup (phpMyAdmin)Open your browser and go to phpMyAdmin (usually http://localhost/phpmyadmin or via your cPanel).Click on "New" to create a new database. Name it something like shadow_pos_db and click Create.Click on your newly created database from the left sidebar.Go to the "Import" tab at the top.Click "Choose File" and select the provided .sql file (e.g., database.sql) from your project folder.Scroll down and click "Import" (or "Go"). Wait for the success message.Step 3: Configure Database ConnectionOpen the project folder in your code editor.Locate and open the db.php file.Update the database credentials to match your local or live server settings:<?php
// db.php
$servername = "localhost";
$username   = "root";         // Change this to your live DB username
$password   = "";             // Change this to your live DB password
$dbname     = "shadow_pos_db"; // The database name you created in Step 2

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
Step 4: Access the SystemOnce configured, you can access the project via your browser:Localhost: http://localhost/your-project-folder/login.phpLive Server: https://yourdomain.com/login.php🔐 Default Login Credentials(Make sure to change these after your first login for security purposes)Admin DashboardUsername: adminPassword: 123456📂 Project Structure Overview/
├── db.php                     # Database configuration file
├── login.php                  # Authentication gateway
├── dashboard_admin.php        # Master control panel for Admins
├── dashboard_shop.php         # POS and Stock interface for Retailers/BPs
├── dashboard_asm.php          # Field monitoring for ASMs
├── shops.php                  # Multi-ASM shop directory
├── invoice.php                # Billing logic & thermal rendering
├── fetch_live_attendance.php  # AJAX API for real-time tracking
└── /uploads/                  # Directory for product images & selfies
👨‍💻 Developer NotesThis system strictly wraps all financial and inventory queries within $conn->begin_transaction() blocks. If you are modifying the POS logic, ensure you maintain the commit() and rollback() structures to prevent data corruption.