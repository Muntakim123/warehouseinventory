<?php
session_start();

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] == 'admin') {
        header("Location: dashboard_admin.php");
    } elseif ($_SESSION['role'] == 'asm') {
        header("Location: dashboard_asm.php");
    } elseif ($_SESSION['role'] == 'shop') {
        header("Location: dashboard_shop.php");
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome - Smart SHADOW INTERNATIONAL Apps</title>
    
    <!-- Google Fonts: Poppins -->
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #0f172a;
            overflow-x: hidden;
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .blob {
            position: absolute;
            filter: blur(80px);
            z-index: 0;
            opacity: 0.6;
            animation: floatBlob 10s infinite alternate ease-in-out;
        }
        .blob-1 { top: -10%; left: -10%; width: 400px; height: 400px; background: #3b82f6; }
        .blob-2 { bottom: -10%; right: -10%; width: 500px; height: 500px; background: #8b5cf6; }
        .blob-3 { top: 40%; left: 50%; width: 300px; height: 300px; background: #ec4899; transform: translate(-50%, -50%); }

        @keyframes floatBlob {
            0% { transform: translate(0, 0) scale(1); }
            50% { transform: translate(50px, 50px) scale(1.1); }
            100% { transform: translate(-30px, -20px) scale(0.9); }
        }

        .glass-card {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 24px;
            padding: 40px 30px;
            text-align: center;
            transition: all 0.4s ease;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 20px;
            position: relative;
            z-index: 10;
        }

        .glass-card:hover {
            transform: translateY(-15px) scale(1.02);
            background: rgba(255, 255, 255, 0.1);
        }

        .icon-circle {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 35px;
            color: white;
        }

        .card-admin .icon-circle { background: linear-gradient(135deg, #ef4444, #b91c1c); }
        .card-asm .icon-circle { background: linear-gradient(135deg, #8b5cf6, #6d28d9); }
        .card-bp .icon-circle { background: linear-gradient(135deg, #10b981, #047857); }

        .glass-card h2 { color: white; font-size: 24px; font-weight: 700; }
        .glass-card p { color: #cbd5e1; font-size: 14px; }
    </style>
</head>
<body>

<div class="blob blob-1"></div>
<div class="blob blob-2"></div>
<div class="blob blob-3"></div>

<div class="relative z-10 w-full max-w-6xl px-6 py-12 flex flex-col items-center">
    
    <div class="text-center mb-16">
        <div class="inline-flex items-center justify-center w-20 h-20 rounded-2xl bg-white/10 mb-6">
            <i class="fa-solid fa-boxes-stacked text-4xl text-blue-400"></i>
        </div>
        <h1 class="text-5xl font-extrabold text-white mb-4">
            <span class="text-blue-400">SHADOW</span>
        </h1>
        <p class="text-lg text-slate-300">
            Welcome - Smart SHADOW INTERNATIONAL Apps. Please select your role.
        </p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-8 w-full max-w-5xl">
        
        <a href="login.php" class="glass-card card-admin">
            <div class="icon-circle"><i class="fa-solid fa-user-shield"></i></div>
            <h2>I am Admin</h2>
            <p>Full system access</p>
        </a>

        <a href="login.php" class="glass-card card-asm">
            <div class="icon-circle"><i class="fa-solid fa-user-tie"></i></div>
            <h2>I am ASM</h2>
            <p>Manage area sales</p>
        </a>

        <a href="login.php" class="glass-card card-bp">
            <div class="icon-circle"><i class="fa-solid fa-store"></i></div>
            <h2>I am BP</h2>
            <p>Manage shop sales</p>
        </a>

    </div>

    <div class="mt-16 text-slate-500 text-sm">
        &copy; <?php echo date('Y'); ?> Secure System
    </div>

</div>

</body>
</html>