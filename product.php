<?php
session_start();
include 'db.php';

// 🔥 STRICT PERMISSION CHECK 🔥
$active_perms = $_SESSION['perms'] ?? [];
if (!isset($_SESSION['user_id']) || empty($active_perms['menu_products'])) {
    header("Location: login.php");
    exit();
}

$message = "";

// Image Upload Directory check
$upload_dir = 'uploads/products/';
if (!file_exists($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// === HANDLE ADD / MERGE PRODUCT ===
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_product'])) {
    $group_name = trim($_POST['group_name']);
    $item_no = trim($_POST['item_no']);
    $name = trim($_POST['name']);
    $stock = (int)$_POST['stock'];
    
    $raw_buy = $_POST['buy_price'];
    $raw_sell = $_POST['sell_price'];
    
    // Process Image Upload
    $image_name = 'default.png';
    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] == 0) {
        $ext = pathinfo($_FILES['product_image']['name'], PATHINFO_EXTENSION);
        $image_name = time() . '_' . uniqid() . '.' . $ext;
        move_uploaded_file($_FILES['product_image']['tmp_name'], $upload_dir . $image_name);
    }
    
    // Check if Product Exists
    $check_stmt = $conn->prepare("SELECT id, stock_quantity, buy_price, sell_price, image FROM products WHERE name = ? AND group_name = ?");
    $check_stmt->bind_param("ss", $name, $group_name);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows > 0) {
        // MERGE LOGIC (Update existing product)
        $existing = $check_result->fetch_assoc();
        $id = $existing['id'];
        $new_stock = $existing['stock_quantity'] + $stock;
        
        $final_buy = ($raw_buy !== '') ? (float)$raw_buy : $existing['buy_price'];
        $final_sell = ($raw_sell !== '') ? (float)$raw_sell : $existing['sell_price'];
        
        // If a new image was uploaded, use it, otherwise keep the existing one
        $final_image = ($image_name != 'default.png') ? $image_name : ($existing['image'] ?? 'default.png');

        $update = $conn->prepare("UPDATE products SET stock_quantity = ?, buy_price = ?, sell_price = ?, item_no = ?, image = ? WHERE id = ?");
        $update->bind_param("iddssi", $new_stock, $final_buy, $final_sell, $item_no, $final_image, $id);
        
        if ($update->execute()) {
            $message = "<div class='bg-blue-100 border-l-4 border-blue-500 text-blue-700 p-4 mb-4 shadow rounded relative'>
                        <i class='fa-solid fa-code-merge'></i> Product Merged! New Stock: <b>$new_stock</b>
                        </div>";
        }
    } else {
        // INSERT LOGIC (New product)
        $final_buy = ($raw_buy !== '') ? (float)$raw_buy : 0.00;
        $final_sell = ($raw_sell !== '') ? (float)$raw_sell : 0.00;

        $insert = $conn->prepare("INSERT INTO products (group_name, item_no, name, image, stock_quantity, buy_price, sell_price) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $insert->bind_param("ssssidd", $group_name, $item_no, $name, $image_name, $stock, $final_buy, $final_sell);
        
        if ($insert->execute()) {
            $message = "<div class='bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-4 shadow rounded relative'>
                        <i class='fa-solid fa-check-circle'></i> New Product Added Successfully!
                        </div>";
        }
    }
}

// === HANDLE UPDATE PRODUCT (EDIT) ===
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_product'])) {
    $id = $_POST['edit_id'];
    $group_name = $_POST['edit_group_name'];
    $item_no = $_POST['edit_item_no'];
    $name = $_POST['edit_name'];
    $stock = $_POST['edit_stock'];
    $buy_price = $_POST['edit_buy_price'];
    $sell_price = $_POST['edit_sell_price'];

    // Check if new image is uploaded during edit
    if (isset($_FILES['edit_product_image']) && $_FILES['edit_product_image']['error'] == 0) {
        $ext = pathinfo($_FILES['edit_product_image']['name'], PATHINFO_EXTENSION);
        $image_name = time() . '_edit_' . uniqid() . '.' . $ext;
        move_uploaded_file($_FILES['edit_product_image']['tmp_name'], $upload_dir . $image_name);
        
        // Update with image
        $stmt = $conn->prepare("UPDATE products SET group_name=?, item_no=?, name=?, image=?, stock_quantity=?, buy_price=?, sell_price=? WHERE id=?");
        $stmt->bind_param("ssssiddi", $group_name, $item_no, $name, $image_name, $stock, $buy_price, $sell_price, $id);
    } else {
        // Update without changing image
        $stmt = $conn->prepare("UPDATE products SET group_name=?, item_no=?, name=?, stock_quantity=?, buy_price=?, sell_price=? WHERE id=?");
        $stmt->bind_param("sssiddi", $group_name, $item_no, $name, $stock, $buy_price, $sell_price, $id);
    }

    if ($stmt->execute()) {
        $message = "<div class='bg-yellow-100 border-l-4 border-yellow-500 text-yellow-700 p-4 mb-4 shadow rounded relative'>Product Updated Successfully!</div>";
    } else {
        $message = "<div class='bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-4 shadow rounded relative'>Error updating product!</div>";
    }
}

// === DELETE PRODUCT ===
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $conn->query("DELETE FROM products WHERE id=$id");
    header("Location: product.php");
    exit();
}

// === FETCH DATA FOR UI & DATALISTS ===
$all_products_q = $conn->query("SELECT * FROM products ORDER BY name ASC");
$all_products_js = [];
while($r = $all_products_q->fetch_assoc()) {
    $all_products_js[] = [
        'name' => $r['name'],
        'group' => $r['group_name'],
        'code' => $r['item_no'],
        'tp' => $r['buy_price'],
        'mrp' => $r['sell_price']
    ];
}

function getDistData($conn, $col) {
    $arr = [];
    $q = $conn->query("SELECT DISTINCT $col FROM products WHERE $col IS NOT NULL AND $col != '' ORDER BY $col ASC");
    while($r = $q->fetch_assoc()) $arr[] = $r[$col];
    return $arr;
}
$groups = getDistData($conn, 'group_name');
$items = getDistData($conn, 'item_no');
$tps = getDistData($conn, 'buy_price');
$mrps = getDistData($conn, 'sell_price');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Management</title>
    <style>
        input::-webkit-calendar-picker-indicator { opacity: 1 !important; display: block !important; background-color: transparent; cursor: pointer; margin-left: -10px; }
    </style>
</head>
<body class="bg-slate-50 font-sans text-slate-800">

    <?php include 'sidebar.php'; ?>

    <main class="md:ml-72 p-6 pt-24 md:pt-6 min-h-screen">
        
        <div class="flex flex-col md:flex-row justify-between items-center mb-8 fade-in-up">
            <div>
                <h1 class="text-3xl font-bold text-slate-800">Inventory & Damage</h1>
                <p class="text-slate-500 mt-1">Valuation, Good Stock, Images & Damaged Items.</p>
            </div>
            <div class="mt-4 md:mt-0">
                <button onclick="openAddModal()" class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-3 rounded-xl font-bold shadow-lg shadow-blue-500/30 transition-all transform hover:-translate-y-1 flex items-center gap-2">
                    <i class="fa-solid fa-plus"></i> Add Product
                </button>
            </div>
        </div>

        <?php echo $message; ?>

        <!-- PRODUCT TABLE -->
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden fade-in-up">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-900 text-slate-100 text-xs uppercase tracking-wider font-bold">
                            <th class="p-4 border-b w-12 text-center"><i class="fa-solid fa-image"></i></th>
                            <th class="p-4 border-b w-1/4 min-w-[200px]">Group Summary</th>
                            <th class="p-4 border-b">Product Name</th>
                            <th class="p-4 border-b text-center text-green-400">Stock</th>
                            <th class="p-4 border-b text-center text-red-400">Damage</th>
                            <th class="p-4 border-b text-right">TP (Buy)</th>
                            <th class="p-4 border-b text-right">MRP (Sell)</th>
                            <th class="p-4 border-b text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php
                        $sql = "SELECT * FROM products ORDER BY item_no ASC, group_name ASC, name ASC";
                        $result = $conn->query($sql);
                        
                        $products = []; 
                        $group_totals = [];
                        
                        while($row = $result->fetch_assoc()){
                            $products[] = $row;
                            $g = $row['group_name'] ?: 'Un-Grouped';
                            if(!isset($group_totals[$g])) $group_totals[$g] = ['qty'=>0, 'tp'=>0, 'mrp'=>0];
                            $group_totals[$g]['qty'] += $row['stock_quantity'];
                            $group_totals[$g]['tp'] += ($row['stock_quantity'] * $row['buy_price']);
                            $group_totals[$g]['mrp'] += ($row['stock_quantity'] * $row['sell_price']);
                        }

                        $curr_grp = "";
                        if (empty($products)) {
                            echo "<tr><td colspan='8' class='p-10 text-center text-slate-400 italic'>No products found.</td></tr>";
                        } else {
                            foreach($products as $row):
                                $g = $row['group_name'] ?: 'Un-Grouped';
                                $show_grp = ($g != $curr_grp);
                                if($show_grp) { $curr_grp = $g; ?>
                                    <tr class="bg-slate-50 border-t-2 border-slate-200">
                                        <td class="p-4 align-top" colspan="2">
                                            <div class="font-bold text-blue-800 text-lg flex items-center gap-2">
                                                <i class="fa-solid fa-layer-group"></i> <?php echo $g; ?>
                                            </div>
                                            <div class="mt-2 space-y-1 flex flex-wrap gap-2">
                                                <div class="text-xs bg-white border px-2 py-1 rounded w-fit shadow-sm">Qty: <span class="font-bold text-blue-600"><?php echo $group_totals[$g]['qty']; ?></span></div>
                                                <div class="text-xs bg-white border px-2 py-1 rounded w-fit shadow-sm">Total TP: <span class="font-bold">৳<?php echo number_format($group_totals[$g]['tp']); ?></span></div>
                                                <div class="text-xs bg-white border px-2 py-1 rounded w-fit shadow-sm">Total MRP: <span class="font-bold text-green-600">৳<?php echo number_format($group_totals[$g]['mrp']); ?></span></div>
                                            </div>
                                        </td>
                                        <td colspan="6" class="p-0"></td>
                                    </tr>
                                <?php } ?>
                                
                                <tr class="hover:bg-blue-50 transition-colors">
                                    <td class="p-4">
                                        <?php $img = !empty($row['image']) ? $row['image'] : 'default.png'; ?>
                                        <img src="uploads/products/<?php echo htmlspecialchars($img); ?>" alt="Img" class="w-12 h-12 rounded-lg object-cover border border-slate-200 shadow-sm bg-white" onerror="this.src='https://via.placeholder.com/50?text=No+Img'">
                                    </td>
                                    <td class="p-4 text-xs font-mono text-slate-500 font-bold"><?php echo $row['item_no']; ?></td>
                                    <td class="p-4 font-bold text-slate-700"><?php echo $row['name']; ?></td>
                                    <td class="p-4 text-center">
                                        <span class="bg-green-100 text-green-700 px-3 py-1 rounded-full font-bold text-sm"><?php echo $row['stock_quantity']; ?></span>
                                    </td>
                                    <td class="p-4 text-center text-red-500 font-bold">
                                        <?php echo ($row['damaged_stock'] > 0) ? $row['damaged_stock'] : '-'; ?>
                                    </td>
                                    <td class="p-4 text-right text-slate-600">৳ <?php echo number_format($row['buy_price'], 2); ?></td>
                                    <td class="p-4 text-right font-bold text-slate-800">৳ <?php echo number_format($row['sell_price'], 2); ?></td>
                                    <td class="p-4 text-center flex justify-center gap-2">
                                        <button onclick="openEditModal(
                                            '<?php echo $row['id']; ?>', 
                                            '<?php echo addslashes($row['group_name'] ?? ''); ?>', 
                                            '<?php echo addslashes($row['item_no'] ?? ''); ?>', 
                                            '<?php echo addslashes($row['name'] ?? ''); ?>', 
                                            '<?php echo $row['stock_quantity']; ?>', 
                                            '<?php echo $row['buy_price']; ?>', 
                                            '<?php echo $row['sell_price']; ?>',
                                            '<?php echo addslashes($row['image'] ?? ''); ?>'
                                        )" class="bg-slate-100 hover:bg-blue-600 hover:text-white text-slate-500 px-3 py-2 rounded-lg text-xs font-bold transition-colors border border-slate-200 shadow-sm"><i class="fa-solid fa-pen"></i></button>
                                        
                                        <a href="product.php?delete=<?php echo $row['id']; ?>" onclick="return confirm('Delete this product permanently?')" class="bg-red-50 hover:bg-red-600 hover:text-white text-red-500 px-3 py-2 rounded-lg text-xs font-bold transition-colors border border-red-100 shadow-sm"><i class="fa-solid fa-trash"></i></a>
                                    </td>
                                </tr>
                            <?php endforeach; 
                        } ?>
                    </tbody>
                </table>
            </div>
        </div>

    </main>

    <!-- GLOBAL DATALISTS FOR DROPDOWNS -->
    <datalist id="list_group"><?php foreach($groups as $v) echo "<option value='$v'>"; ?></datalist>
    <datalist id="list_code"><?php foreach($items as $v) echo "<option value='$v'>"; ?></datalist>
    <datalist id="list_name"><?php foreach($all_products_js as $p) echo "<option value='".$p['name']."'>"; ?></datalist>
    <datalist id="list_tp"><?php foreach($tps as $v) echo "<option value='$v'>"; ?></datalist>
    <datalist id="list_mrp"><?php foreach($mrps as $v) echo "<option value='$v'>"; ?></datalist>

    <!-- === ADD PRODUCT MODAL === -->
    <div id="addModal" class="fixed inset-0 z-50 hidden" aria-hidden="true">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity" onclick="closeAddModal()"></div>
        <div class="flex items-center justify-center min-h-screen p-4 pointer-events-none">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl relative z-50 overflow-hidden transform transition-all pointer-events-auto">
                <div class="bg-slate-800 px-6 py-4 flex justify-between items-center text-white">
                    <h3 class="text-xl font-bold flex items-center gap-2"><i class="fa-solid fa-box-open"></i> Add Product</h3>
                    <button type="button" onclick="closeAddModal()" class="hover:text-red-400 focus:outline-none"><i class="fa-solid fa-xmark text-2xl"></i></button>
                </div>
                <!-- ADD form MUST have enctype="multipart/form-data" for file upload -->
                <form method="post" action="" enctype="multipart/form-data" class="p-8">
                    <div class="space-y-6">
                        
                        <!-- Product Name & Image -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Product Name</label>
                                <input list="list_name" id="add_name" name="name" required 
                                       class="w-full p-3 bg-slate-50 border border-slate-300 rounded-xl focus:outline-none focus:border-blue-500 placeholder-slate-400 font-bold text-lg" 
                                       placeholder="Type to Search or Add New" tabindex="1" oninput="autoFillProduct(this.value)">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Upload Image</label>
                                <div class="relative group cursor-pointer border-2 border-dashed border-slate-300 rounded-xl p-2 hover:border-blue-500 transition-colors bg-slate-50 text-center">
                                    <input type="file" name="product_image" accept="image/*" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" tabindex="2">
                                    <i class="fa-solid fa-cloud-arrow-up text-xl text-slate-400 group-hover:text-blue-500 mt-1"></i>
                                    <p class="text-[10px] text-slate-500 mt-1">Click or Drop</p>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Item Code (Group)</label>
                                <input list="list_code" id="add_item_no" name="item_no" class="w-full p-3 border border-slate-300 rounded-xl focus:outline-none focus:border-blue-500 font-mono text-blue-700" placeholder="e.g. LP-100" tabindex="3">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Group Name</label>
                                <input list="list_group" id="add_group_name" name="group_name" required class="w-full p-3 border border-slate-300 rounded-xl focus:outline-none focus:border-blue-500" placeholder="Select/Type Group" tabindex="4">
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-6">
                            <div>
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Warehouse Quantity</label>
                                <input type="number" name="stock" required class="w-full p-3 bg-slate-50 border border-slate-300 rounded-xl focus:outline-none focus:border-blue-500 text-center font-bold" placeholder="0" tabindex="5">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">TP (Buy)</label>
                                <input list="list_tp" id="add_tp" step="0.01" name="buy_price" class="w-full p-3 border border-slate-300 rounded-xl focus:outline-none focus:border-blue-500" placeholder="0.00" tabindex="6">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">MRP (Sell)</label>
                                <input list="list_mrp" id="add_mrp" step="0.01" name="sell_price" class="w-full p-3 border border-blue-300 rounded-xl focus:outline-none focus:border-blue-500 font-bold text-blue-700" placeholder="0.00" tabindex="7">
                            </div>
                        </div>
                    </div>
                    <div class="mt-8 flex gap-4">
                        <button type="button" onclick="closeAddModal()" class="flex-1 py-3.5 bg-slate-100 text-slate-600 font-bold rounded-xl hover:bg-slate-200" tabindex="9">Cancel</button>
                        <button type="submit" name="add_product" class="flex-1 py-3.5 bg-blue-600 text-white font-bold rounded-xl shadow-lg hover:bg-blue-700" tabindex="8">Save Product</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- === EDIT MODAL === -->
    <div id="editModal" class="fixed inset-0 z-50 hidden" aria-hidden="true">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity" onclick="closeEditModal()"></div>
        <div class="flex items-center justify-center min-h-screen p-4 pointer-events-none">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl relative z-50 overflow-hidden transform transition-all pointer-events-auto">
                <div class="bg-slate-800 px-6 py-4 flex justify-between items-center text-white">
                    <h3 class="text-xl font-bold"><i class="fa-solid fa-pen-to-square"></i> Edit Product</h3>
                    <button type="button" onclick="closeEditModal()"><i class="fa-solid fa-xmark text-2xl"></i></button>
                </div>
                <!-- EDIT form MUST have enctype="multipart/form-data" -->
                <form method="post" action="" enctype="multipart/form-data" class="p-8">
                    <input type="hidden" name="edit_id" id="edit_id">
                    
                    <div class="space-y-6">
                        
                        <!-- Name & Image Update -->
                        <div class="flex gap-6 items-start">
                            <div class="flex-1">
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2">Product Name</label>
                                <input list="list_name" type="text" name="edit_name" id="edit_name" required class="w-full p-3 border border-slate-200 rounded-xl focus:border-blue-500 outline-none font-bold text-lg text-slate-700">
                            </div>
                            
                            <!-- Image Preview & Upload -->
                            <div class="w-32 shrink-0">
                                <label class="block text-xs font-bold text-slate-500 uppercase mb-2 text-center">Current Image</label>
                                <div class="relative group overflow-hidden rounded-xl border border-slate-200 shadow-sm cursor-pointer bg-slate-50">
                                    <img id="edit_image_preview" src="" alt="Preview" class="w-full h-24 object-cover">
                                    <div class="absolute inset-0 bg-black/50 hidden group-hover:flex items-center justify-center flex-col text-white transition-all">
                                        <i class="fa-solid fa-upload mb-1"></i>
                                        <span class="text-[10px]">Change</span>
                                    </div>
                                    <!-- Hidden File Input covering the image -->
                                    <input type="file" name="edit_product_image" accept="image/*" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" onchange="previewEditImage(this)">
                                </div>
                            </div>
                        </div>
                        
                        <div class="grid grid-cols-2 gap-6">
                            <div><label class="block text-xs font-bold text-slate-500 uppercase mb-2">Item Code</label><input list="list_code" type="text" name="edit_item_no" id="edit_item_no" class="w-full p-3 border border-slate-200 rounded-xl focus:border-blue-500 outline-none font-mono"></div>
                            <div><label class="block text-xs font-bold text-slate-500 uppercase mb-2">Group</label><input list="list_group" type="text" name="edit_group_name" id="edit_group_name" required class="w-full p-3 border border-slate-200 rounded-xl focus:border-blue-500 outline-none"></div>
                        </div>
                        <div class="grid grid-cols-3 gap-6">
                            <div><label class="block text-xs font-bold text-slate-500 uppercase mb-2">Stock</label><input type="number" name="edit_stock" id="edit_stock" required class="w-full p-3 border border-slate-200 rounded-xl focus:border-blue-500 outline-none bg-slate-50 font-bold text-center"></div>
                            <div><label class="block text-xs font-bold text-slate-500 uppercase mb-2">TP</label><input list="list_tp" type="number" step="0.01" name="edit_buy_price" id="edit_buy_price" class="w-full p-3 border border-slate-200 rounded-xl focus:border-blue-500 outline-none"></div>
                            <div><label class="block text-xs font-bold text-slate-500 uppercase mb-2">MRP</label><input list="list_mrp" type="number" step="0.01" name="edit_sell_price" id="edit_sell_price" class="w-full p-3 border border-blue-300 rounded-xl focus:border-blue-500 outline-none font-bold text-blue-700"></div>
                        </div>
                    </div>
                    <div class="mt-8 flex gap-3">
                        <button type="button" onclick="closeEditModal()" class="w-1/3 py-3 bg-slate-100 text-slate-700 font-bold rounded-xl hover:bg-slate-200">Cancel</button>
                        <button type="submit" name="update_product" class="w-2/3 py-3 bg-yellow-500 text-white font-bold rounded-xl hover:bg-yellow-600 shadow-md transition-transform hover:-translate-y-1">Update Product</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- SCRIPTS -->
    <script>
        const allProducts = <?php echo json_encode($all_products_js); ?>;

        function openAddModal() {
            document.getElementById('addModal').classList.remove('hidden');
            setTimeout(() => { document.getElementById('add_name').focus(); }, 100);
        }
        function closeAddModal() { document.getElementById('addModal').classList.add('hidden'); }

        // Modified to accept Image parameter
        function openEditModal(id, group, item, name, stock, buy, sell, image) {
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_group_name').value = group;
            document.getElementById('edit_item_no').value = item;
            document.getElementById('edit_name').value = name;
            document.getElementById('edit_stock').value = stock;
            document.getElementById('edit_buy_price').value = buy;
            document.getElementById('edit_sell_price').value = sell;
            
            // Set Image Preview
            const imgPath = image && image.trim() !== '' ? 'uploads/products/' + image : 'uploads/products/default.png';
            document.getElementById('edit_image_preview').src = imgPath;

            document.getElementById('editModal').classList.remove('hidden');
        }
        function closeEditModal() { document.getElementById('editModal').classList.add('hidden'); }

        // Instant Image Preview on Select
        function previewEditImage(input) {
            if (input.files && input.files[0]) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('edit_image_preview').src = e.target.result;
                }
                reader.readAsDataURL(input.files[0]);
            }
        }

        // AUTO FILL LOGIC
        function autoFillProduct(val) {
            const found = allProducts.find(p => p.name.toLowerCase() === val.toLowerCase());
            if (found) {
                document.getElementById('add_group_name').value = found.group;
                document.getElementById('add_item_no').value = found.code;
                document.getElementById('add_tp').value = found.tp;
                document.getElementById('add_mrp').value = found.mrp;
            }
        }

        document.addEventListener('keydown', function(event) {
            if (event.key === "Escape") {
                closeAddModal();
                closeEditModal();
            }
        });
    </script>
</body>
</html>