<?php
session_start();
include 'db.php';
date_default_timezone_set('Asia/Dhaka');
$conn->query("SET time_zone = '+06:00'");

// Only Admin access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') { 
    die("<div class='p-4 text-center text-red-500'>Access Denied</div>"); 
}

$type = $_GET['type'] ?? 'bp';
$today = date('Y-m-d');

if ($type == 'bp') {
    // 🔥 FIX: 2 Groups (Absent = 0, Present = 1), inside each group sorted strictly by Shop Name A-Z
    $sql = "SELECT u.id, u.shop_name, u.full_name as bp_name, 
                   a.time_in, a.time_out, a.status 
            FROM users u 
            LEFT JOIN bp_attendance a ON u.id = a.shop_id AND a.date = '$today' 
            WHERE u.role = 'shop' 
            ORDER BY CASE WHEN a.time_in IS NULL THEN 0 ELSE 1 END ASC, u.shop_name ASC";
            
    $res = $conn->query($sql);
    
    if ($res && $res->num_rows > 0) {
        $current_group = -1; // To track group changes

        while($row = $res->fetch_assoc()) {
            $group = empty($row['time_in']) ? 0 : 1;
            
            // Render Group Headers dynamically
            if ($group !== $current_group) {
                if ($group === 0) {
                    echo "<div class='bg-red-100 text-red-700 p-2 md:p-3 text-center text-[10px] md:text-xs font-black uppercase tracking-widest sticky top-0 z-10 shadow-sm border-b border-red-200'><i class='fa-solid fa-triangle-exclamation mr-1'></i> Yet to Check-In (Absent)</div>";
                } else {
                    echo "<div class='bg-green-100 text-green-700 p-2 md:p-3 text-center text-[10px] md:text-xs font-black uppercase tracking-widest sticky top-0 z-10 shadow-sm border-b border-green-200 mt-2'><i class='fa-solid fa-check-circle mr-1'></i> Checked-In Today (Active)</div>";
                }
                $current_group = $group;
            }

            if (empty($row['time_in'])) {
                // Not checked in yet
                $time_in = '<span class="text-slate-300">-</span>';
                $time_out = '<span class="text-slate-300">-</span>';
                $badge = "<span class='text-red-500 bg-red-50 px-2 py-0.5 rounded text-[9px] font-bold uppercase border border-red-100 animate-pulse'>Not Logged In</span>";
                $icon_bg = "bg-slate-100 text-slate-400";
                $row_bg = "bg-white hover:bg-slate-50";
            } else {
                // Checked in
                $time_in = date('h:i A', strtotime($row['time_in']));
                $time_out = $row['time_out'] ? date('h:i A', strtotime($row['time_out'])) : '<span class="text-green-500 animate-pulse text-[10px] uppercase font-bold">Working</span>';
                
                $status = $row['status'];
                if ($status == 'present') $badge = "<span class='text-green-600 bg-green-50 px-2 py-0.5 rounded text-[9px] font-bold uppercase border border-green-100'>Verified</span>";
                elseif ($status == 'manual_request') $badge = "<span class='text-orange-500 bg-orange-50 px-2 py-0.5 rounded text-[9px] font-bold uppercase border border-orange-100'>Pending</span>";
                elseif ($status == 'approved') $badge = "<span class='text-blue-600 bg-blue-50 px-2 py-0.5 rounded text-[9px] font-bold uppercase border border-blue-100'>Approved</span>";
                else $badge = "<span class='text-red-500 bg-red-50 px-2 py-0.5 rounded text-[9px] font-bold uppercase border border-red-100'>Rejected</span>";
                
                $icon_bg = "bg-blue-50 text-blue-500";
                $row_bg = "bg-blue-50/10 hover:bg-blue-50/50";
            }

            echo "<div class='p-3.5 border-b border-slate-100 {$row_bg} flex justify-between items-center transition-colors group'>
                    <div class='flex items-center gap-3'>
                        <div class='w-8 h-8 rounded-full {$icon_bg} flex items-center justify-center shrink-0'><i class='fa-solid fa-user'></i></div>
                        <div>
                            <div class='font-bold text-slate-700 text-[11px] md:text-xs truncate w-32 md:w-48 leading-tight'>{$row['shop_name']}</div>
                            <div class='text-[9px] md:text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5'>{$row['bp_name']}</div>
                        </div>
                    </div>
                    <div class='text-center'>
                        <div class='text-[9px] md:text-[10px] font-mono text-slate-600 font-bold'>IN: {$time_in}</div>
                        <div class='text-[9px] md:text-[10px] font-mono text-slate-500'>OUT: {$time_out}</div>
                    </div>
                    <div class='text-right shrink-0'>
                        {$badge}
                    </div>
                  </div>";
        }
    } else {
        echo "<div class='p-8 text-center text-slate-400 flex flex-col items-center justify-center h-full'>
                <div class='bg-slate-50 w-12 h-12 rounded-full flex items-center justify-center mb-2'><i class='fa-solid fa-store-slash text-xl opacity-50'></i></div>
                <span class='text-xs font-medium'>No Modern Trade shops found in database.</span>
              </div>";
    }
} elseif ($type == 'asm') {
    // ASM visits are an event log, so they stay ordered by time
    $sql = "SELECT v.*, s.shop_name, a.full_name as asm_name, a.role
            FROM asm_visits v 
            JOIN users s ON v.shop_id = s.id 
            JOIN users a ON v.asm_id = a.id
            WHERE v.visit_date = '$today' 
            ORDER BY v.time_in DESC";
    $res = $conn->query($sql);
    
    if ($res && $res->num_rows > 0) {
        while($row = $res->fetch_assoc()) {
            $time_in = date('h:i A', strtotime($row['time_in']));
            $time_out = $row['time_out'] ? date('h:i A', strtotime($row['time_out'])) : '<span class="text-blue-500 animate-pulse text-[10px] uppercase font-bold">In Shop</span>';
            
            $icon = ($row['role'] == 'supervisor') ? 'fa-user-tie text-purple-500 bg-purple-50' : 'fa-route text-indigo-500 bg-indigo-50';

            echo "<div class='p-3.5 border-b border-slate-50 hover:bg-slate-50 flex justify-between items-center transition-colors group'>
                    <div class='flex items-center gap-3'>
                        <div class='w-8 h-8 rounded-full {$icon} flex items-center justify-center shrink-0'><i class='fa-solid'></i></div>
                        <div>
                            <div class='font-bold text-slate-700 text-[11px] md:text-xs truncate w-32 md:w-48 leading-tight'>{$row['asm_name']}</div>
                            <div class='text-[9px] md:text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-0.5'><i class='fa-solid fa-location-dot mr-1'></i> {$row['shop_name']}</div>
                        </div>
                    </div>
                    <div class='text-right'>
                        <div class='text-[9px] md:text-[10px] font-mono text-slate-600 font-bold'>IN: {$time_in}</div>
                        <div class='text-[9px] md:text-[10px] font-mono text-slate-500'>OUT: {$time_out}</div>
                    </div>
                  </div>";
        }
    } else {
        echo "<div class='p-8 text-center text-slate-400 flex flex-col items-center justify-center h-full'>
                <div class='bg-slate-50 w-12 h-12 rounded-full flex items-center justify-center mb-2'><i class='fa-solid fa-route text-xl opacity-50'></i></div>
                <span class='text-xs font-medium'>No ASM visits today yet.</span>
              </div>";
    }
}
?>