<?php
// admin/index.php - TS SHOP SaaS Merchant Admin, Photo Upload, GitHub Sync & Courier Center
require_once __DIR__ . '/../config.php';

// Handle Logout
if (isset($_GET['logout'])) {
    unset($_SESSION['ts_admin_logged_in']);
    header('Location: index.php');
    exit;
}

// Handle Login
$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'admin_login') {
    $pw = (string)($_POST['password'] ?? '');
    $expected = getSetting($pdo, 'admin_password', 'admin123');
    if ($pw !== '' && hash_equals($expected, $pw)) {
        $_SESSION['ts_admin_logged_in'] = true;
        header('Location: index.php');
        exit;
    }
    $loginError = 'Invalid admin password.';
}

if (empty($_SESSION['ts_admin_logged_in'])) {
    $storeName = htmlspecialchars(getSetting($pdo, 'store_name', 'TS Shop'));
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?= $storeName ?> — Admin Login</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800;900&display=swap" rel="stylesheet">
        <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
    </head>
    <body class="bg-[#0b0f19] text-slate-200 min-h-screen flex items-center justify-center p-4">
        <div class="bg-[#111726] border border-slate-800 rounded-3xl max-w-md w-full p-8 shadow-2xl space-y-6">
            <div class="text-center space-y-2">
                <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-400 text-2xl font-black">TS</div>
                <h1 class="text-xl font-black text-white"><?= $storeName ?> Merchant Admin</h1>
                <p class="text-xs text-slate-400">Sign in to manage products, photos, Koombiyo COD orders, WhatsApp Bot & GitHub Sync.</p>
            </div>
            <?php if ($loginError): ?>
                <div class="bg-red-500/10 border border-red-500/30 text-red-300 text-xs font-bold px-4 py-3 rounded-xl"><?= htmlspecialchars($loginError) ?></div>
            <?php endif; ?>
            <form method="POST" class="space-y-4">
                <input type="hidden" name="action" value="admin_login">
                <div>
                    <label class="block text-xs font-bold text-slate-300 mb-1.5">Admin Password</label>
                    <input type="password" name="password" required autofocus placeholder="Enter password (default: admin123)" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-4 py-3 text-sm text-white focus:border-amber-400 outline-none">
                </div>
                <button type="submit" class="w-full py-3 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-sm rounded-xl shadow-lg shadow-amber-500/20 transition cursor-pointer">
                    Sign In to Dashboard
                </button>
            </form>
            <div class="text-center">
                <a href="../" class="text-xs text-slate-400 hover:text-amber-400 transition">&larr; Back to Live Storefront</a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Helper: Handle Product Image Upload
function handleProductImageUpload(?array $file, string $fallbackUrl): array {
    if ($file && isset($file['error']) && $file['error'] === UPLOAD_ERR_OK && !empty($file['tmp_name'])) {
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            $safeName = 'prod_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            $destRel = 'uploads/products/' . $safeName;
            $destAbs = __DIR__ . '/../' . $destRel;
            if (move_uploaded_file($file['tmp_name'], $destAbs)) {
                return ['url' => $destRel, 'uploaded_abs' => $destAbs, 'uploaded_rel' => $destRel];
            }
        }
    }
    return ['url' => $fallbackUrl, 'uploaded_abs' => null, 'uploaded_rel' => null];
}

// Helper: Auto-sync to GitHub if enabled
function triggerAutoGitHubSync(PDO $pdo, ?string $uploadedAbs = null, ?string $uploadedRel = null): string {
    $snapshotPath = exportCatalogSnapshot($pdo);
    $catSnapPath = exportCategoriesSnapshot($pdo);
    if (getSetting($pdo, 'github_auto_sync', '1') !== '1') {
        return '';
    }
    if (!getSetting($pdo, 'github_repo') || !getSetting($pdo, 'github_token')) {
        return '';
    }
    if ($uploadedAbs && $uploadedRel) {
        syncFileToGitHub($pdo, $uploadedRel, $uploadedAbs, 'TS Shop Admin: Upload photo ' . basename($uploadedRel));
    }
    syncFileToGitHub($pdo, 'data/categories_catalog.json', $catSnapPath, 'TS Shop Admin: Update categories');
    $res = syncFileToGitHub($pdo, 'data/products_catalog.json', $snapshotPath, 'TS Shop Admin: Update product catalog');
    return $res['success'] ? '&synced=1' : '&sync_err=' . urlencode($res['error'] ?? 'failed');
}

$action = $_POST['action'] ?? '';

// 1. Add Product
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'add_product') {
    $name = trim($_POST['name'] ?? '');
    $category = trim($_POST['category'] ?? 'Fashion');
    $subcategory = trim($_POST['subcategory'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $origPrice = !empty($_POST['original_price']) ? (float)$_POST['original_price'] : ($price * 1.25);
    $sizes = trim($_POST['sizes'] ?? 'S, M, L, XL');
    $colors = trim($_POST['colors'] ?? '');
    $badge = trim($_POST['badge'] ?? 'New Arrival');
    $desc = trim($_POST['description'] ?? '');
    $rating = min(5.0, max(1.0, (float)($_POST['rating'] ?? 4.9)));
    $reviewsCount = max(0, (int)($_POST['reviews_count'] ?? 25));
    $isFlash = !empty($_POST['is_flash']) ? 1 : 0;
    $isTopRated = !empty($_POST['is_top_rated']) ? 1 : 0;

    $imgResult = handleProductImageUpload($_FILES['image_file'] ?? null, trim($_POST['image_url'] ?? 'https://images.unsplash.com/photo-1583391733956-3750e0ff4e8b?w=600'));

    if ($name && $price > 0) {
        $stmt = $pdo->prepare("INSERT INTO products (name, category, subcategory, price, original_price, sizes, colors, description, image_url, badge, rating, reviews_count, is_flash, is_top_rated, in_stock) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
        $stmt->execute([$name, $category, $subcategory, $price, $origPrice, $sizes, $colors, $desc, $imgResult['url'], $badge, $rating, $reviewsCount, $isFlash, $isTopRated]);
        $syncQ = triggerAutoGitHubSync($pdo, $imgResult['uploaded_abs'], $imgResult['uploaded_rel']);
        header("Location: index.php?tab=products&msg=product_added{$syncQ}");
        exit;
    }
}

// 2. Edit Product
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'edit_product') {
    $pid = (int)($_POST['product_id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $category = trim($_POST['category'] ?? 'Fashion');
    $subcategory = trim($_POST['subcategory'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $origPrice = !empty($_POST['original_price']) ? (float)$_POST['original_price'] : null;
    $sizes = trim($_POST['sizes'] ?? 'S, M, L, XL');
    $colors = trim($_POST['colors'] ?? '');
    $badge = trim($_POST['badge'] ?? 'New Arrival');
    $desc = trim($_POST['description'] ?? '');
    $rating = min(5.0, max(1.0, (float)($_POST['rating'] ?? 4.9)));
    $reviewsCount = max(0, (int)($_POST['reviews_count'] ?? 25));
    $inStock = !empty($_POST['in_stock']) ? 1 : 0;
    $isFlash = !empty($_POST['is_flash']) ? 1 : 0;
    $isTopRated = !empty($_POST['is_top_rated']) ? 1 : 0;

    $imgResult = handleProductImageUpload($_FILES['image_file'] ?? null, trim($_POST['image_url'] ?? ''));

    if ($pid > 0 && $name && $price > 0) {
        $stmt = $pdo->prepare("UPDATE products SET name=?, category=?, subcategory=?, price=?, original_price=?, sizes=?, colors=?, description=?, image_url=?, badge=?, rating=?, reviews_count=?, is_flash=?, is_top_rated=?, in_stock=? WHERE id=?");
        $stmt->execute([$name, $category, $subcategory, $price, $origPrice, $sizes, $colors, $desc, $imgResult['url'], $badge, $rating, $reviewsCount, $isFlash, $isTopRated, $inStock, $pid]);
        $syncQ = triggerAutoGitHubSync($pdo, $imgResult['uploaded_abs'], $imgResult['uploaded_rel']);
        header("Location: index.php?tab=products&msg=product_updated{$syncQ}");
        exit;
    }
}

// 3. Delete Product
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete_product') {
    $delId = (int)($_POST['product_id'] ?? 0);
    if ($delId > 0) {
        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
        $stmt->execute([$delId]);
        $syncQ = triggerAutoGitHubSync($pdo);
        header("Location: index.php?tab=products&msg=product_deleted{$syncQ}");
        exit;
    }
}

// 3b. Add / Edit / Delete Category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'add_category') {
    $cname = trim($_POST['cat_name'] ?? '');
    $sortOrder = (int)($_POST['sort_order'] ?? 0);
    $imgResult = handleProductImageUpload($_FILES['cat_image_file'] ?? null, trim($_POST['cat_image_url'] ?? 'https://images.unsplash.com/photo-1607082348824-0a96f2a4b9da?w=300'));
    if ($cname !== '') {
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $cname));
        $stmt = $pdo->prepare("INSERT INTO categories (name, slug, image_url, sort_order, is_active) VALUES (?, ?, ?, ?, 1)");
        $stmt->execute([$cname, $slug, $imgResult['url'], $sortOrder]);
        $syncQ = triggerAutoGitHubSync($pdo, $imgResult['uploaded_abs'], $imgResult['uploaded_rel']);
        header("Location: index.php?tab=categories&msg=category_saved{$syncQ}");
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'edit_category') {
    $cid = (int)($_POST['category_id'] ?? 0);
    $cname = trim($_POST['cat_name'] ?? '');
    $sortOrder = (int)($_POST['sort_order'] ?? 0);
    $isActive = !empty($_POST['is_active']) ? 1 : 0;
    $imgResult = handleProductImageUpload($_FILES['cat_image_file'] ?? null, trim($_POST['cat_image_url'] ?? ''));
    if ($cid > 0 && $cname !== '') {
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $cname));
        $stmt = $pdo->prepare("UPDATE categories SET name=?, slug=?, image_url=?, sort_order=?, is_active=? WHERE id=?");
        $stmt->execute([$cname, $slug, $imgResult['url'], $sortOrder, $isActive, $cid]);
        $syncQ = triggerAutoGitHubSync($pdo, $imgResult['uploaded_abs'], $imgResult['uploaded_rel']);
        header("Location: index.php?tab=categories&msg=category_saved{$syncQ}");
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete_category') {
    $cid = (int)($_POST['category_id'] ?? 0);
    if ($cid > 0) {
        $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
        $stmt->execute([$cid]);
        $syncQ = triggerAutoGitHubSync($pdo);
        header("Location: index.php?tab=categories&msg=category_deleted{$syncQ}");
        exit;
    }
}

// 3c. Save Home Page & Logo CMS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save_cms') {
    foreach (['announcement_text', 'hero_badge', 'hero_title', 'hero_subtitle', 'flash_sale_title', 'menu_items'] as $cf) {
        if (isset($_POST[$cf])) {
            setSetting($pdo, $cf, trim((string)$_POST[$cf]));
        }
    }
    $logoSync = '';
    if (!empty($_FILES['logo_file']['tmp_name']) && $_FILES['logo_file']['error'] === UPLOAD_ERR_OK) {
        $destLogo = __DIR__ . '/../assets/logo.png';
        if (move_uploaded_file($_FILES['logo_file']['tmp_name'], $destLogo)) {
            if (getSetting($pdo, 'github_auto_sync', '1') === '1' && getSetting($pdo, 'github_repo') && getSetting($pdo, 'github_token')) {
                syncFileToGitHub($pdo, 'assets/logo.png', $destLogo, 'TS Shop Admin: Update store logo');
                $logoSync = '&synced=1';
            }
        }
    }
    header("Location: index.php?tab=cms&msg=cms_saved{$logoSync}");
    exit;
}

// 4. Save SaaS Settings
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save_settings') {
    $fields = [
        'store_name', 'store_tagline', 'whatsapp_number', 'delivery_fee',
        'whatsapp_api_url', 'whatsapp_bot_greeting', 'github_repo', 'github_branch',
        'koombiyo_api_key', 'koombiyo_api_url', 'extension_api_key'
    ];
    foreach ($fields as $f) {
        if (isset($_POST[$f])) {
            setSetting($pdo, $f, trim((string)$_POST[$f]));
        }
    }
    setSetting($pdo, 'whatsapp_bot_enabled', !empty($_POST['whatsapp_bot_enabled']) ? '1' : '0');
    setSetting($pdo, 'github_auto_sync', !empty($_POST['github_auto_sync']) ? '1' : '0');

    if (!empty($_POST['github_token'])) {
        setSetting($pdo, 'github_token', trim((string)$_POST['github_token']));
    }
    if (!empty($_POST['gemini_api_key'])) {
        setSetting($pdo, 'gemini_api_key', trim((string)$_POST['gemini_api_key']));
    }
    if (!empty($_POST['new_admin_password'])) {
        setSetting($pdo, 'admin_password', trim((string)$_POST['new_admin_password']));
    }

    header("Location: index.php?tab=settings&msg=settings_saved");
    exit;
}

// Fetch Data
$orders = $pdo->query("SELECT * FROM orders ORDER BY id DESC")->fetchAll();
$products = $pdo->query("SELECT * FROM products ORDER BY id DESC")->fetchAll();
$categories = $pdo->query("SELECT * FROM categories ORDER BY sort_order ASC, id ASC")->fetchAll();
$customers = $pdo->query("SELECT * FROM customers ORDER BY id DESC")->fetchAll();

$totalRevenue = 0;
$pendingOrders = 0;
foreach ($orders as $o) {
    $totalRevenue += (float)$o['total_amount'];
    if ($o['order_status'] === 'PENDING') $pendingOrders++;
}

$activeTab = $_GET['tab'] ?? 'orders';
$storeName = getSetting($pdo, 'store_name', 'TS Shop');
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseUrl = $scheme . '://' . $host . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($storeName) ?> — SaaS Merchant Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
</head>
<body class="bg-[#0b0f19] text-slate-200 min-h-screen flex flex-col antialiased">

    <!-- Top Navigation -->
    <nav class="bg-[#111726] border-b border-slate-800 px-6 py-4 sticky top-0 z-40 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <img src="../assets/logo.png" alt="<?= htmlspecialchars($storeName) ?>" class="h-10 w-auto rounded-lg" onerror="this.style.display='none'">
            <div>
                <h1 class="text-white font-black text-sm tracking-tight"><?= htmlspecialchars(strtoupper($storeName)) ?> &bull; SaaS Merchant Admin</h1>
                <p class="text-[10px] text-amber-400 font-bold uppercase tracking-wider">Koombiyo COD &bull; WhatsApp Bot &bull; GitHub/Railway Sync</p>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <button onclick="syncToGitHub(this)" class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-500 text-white font-bold text-xs rounded-xl transition flex items-center gap-1.5 cursor-pointer">
                <i class="fa-brands fa-github"></i> Sync & Push to GitHub
            </button>
            <a href="../" target="_blank" class="px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-slate-200 font-bold text-xs rounded-xl border border-slate-700 transition flex items-center gap-1.5">
                <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i> View Store
            </a>
            <a href="?logout=1" class="px-3 py-1.5 bg-red-500/10 hover:bg-red-500/20 text-red-300 font-bold text-xs rounded-xl border border-red-500/20 transition">
                Logout
            </a>
        </div>
    </nav>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 flex-1 w-full space-y-6">

        <?php if (!empty($_GET['msg'])): ?>
            <div class="bg-emerald-500/10 border border-emerald-500/30 text-emerald-300 text-xs font-bold px-4 py-3 rounded-2xl flex items-center justify-between">
                <span>
                    <i class="fa-solid fa-circle-check mr-1.5"></i>
                    <?php
                    $msgs = [
                        'product_added' => 'Product saved and added to live storefront!',
                        'product_updated' => 'Product & photo updated successfully!',
                        'product_deleted' => 'Product removed from catalog.',
                        'category_saved' => 'Category saved and updated on storefront!',
                        'category_deleted' => 'Category deleted.',
                        'cms_saved' => 'Home Page CMS & Logo updated!',
                        'settings_saved' => 'SaaS & Integration settings saved!'
                    ];
                    echo $msgs[$_GET['msg']] ?? 'Action completed!';
                    if (!empty($_GET['synced'])) echo ' (Synced to GitHub -> Railway auto-deploying)';
                    if (!empty($_GET['sync_err'])) echo ' (GitHub Sync note: ' . htmlspecialchars($_GET['sync_err']) . ')';
                    ?>
                </span>
                <a href="index.php?tab=<?= htmlspecialchars($activeTab) ?>" class="text-emerald-400 hover:text-white">&times;</a>
            </div>
        <?php endif; ?>

        <!-- 4 KPI Metrics -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-[#111726] p-5 rounded-2xl border border-slate-800 shadow-md">
                <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total Sales (LKR)</div>
                <div class="text-2xl font-black text-amber-300 mt-1">Rs. <?= number_format($totalRevenue, 0) ?></div>
            </div>
            <div class="bg-[#111726] p-5 rounded-2xl border border-slate-800 shadow-md">
                <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total Orders</div>
                <div class="text-2xl font-black text-white mt-1"><?= count($orders) ?></div>
            </div>
            <div class="bg-[#111726] p-5 rounded-2xl border border-slate-800 shadow-md">
                <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Pending Dispatches</div>
                <div class="text-2xl font-black text-amber-500 mt-1"><?= $pendingOrders ?></div>
            </div>
            <div class="bg-[#111726] p-5 rounded-2xl border border-slate-800 shadow-md">
                <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Active Catalog Items</div>
                <div class="text-2xl font-black text-emerald-400 mt-1"><?= count($products) ?></div>
            </div>
        </div>

        <!-- Tabs -->
        <div class="flex flex-wrap gap-2 border-b border-slate-800 pb-3">
            <a href="?tab=orders" class="px-4 py-2 rounded-xl text-xs font-extrabold transition <?= $activeTab === 'orders' ? 'bg-amber-500 text-slate-950' : 'bg-slate-900 text-slate-300 hover:bg-slate-800' ?>">
                <i class="fa-solid fa-boxes-packing mr-1.5"></i> Orders & Koombiyo (<?= count($orders) ?>)
            </a>
            <a href="?tab=products" class="px-4 py-2 rounded-xl text-xs font-extrabold transition <?= $activeTab === 'products' ? 'bg-amber-500 text-slate-950' : 'bg-slate-900 text-slate-300 hover:bg-slate-800' ?>">
                <i class="fa-solid fa-shirt mr-1.5"></i> Products & Photos (<?= count($products) ?>)
            </a>
            <a href="?tab=categories" class="px-4 py-2 rounded-xl text-xs font-extrabold transition <?= $activeTab === 'categories' ? 'bg-amber-500 text-slate-950' : 'bg-slate-900 text-slate-300 hover:bg-slate-800' ?>">
                <i class="fa-solid fa-layer-group mr-1.5"></i> Categories (<?= count($categories) ?>)
            </a>
            <a href="?tab=cms" class="px-4 py-2 rounded-xl text-xs font-extrabold transition <?= $activeTab === 'cms' ? 'bg-amber-500 text-slate-950' : 'bg-slate-900 text-slate-300 hover:bg-slate-800' ?>">
                <i class="fa-solid fa-wand-magic-sparkles mr-1.5"></i> Home Page & Logo CMS
            </a>
            <a href="?tab=customers" class="px-4 py-2 rounded-xl text-xs font-extrabold transition <?= $activeTab === 'customers' ? 'bg-amber-500 text-slate-950' : 'bg-slate-900 text-slate-300 hover:bg-slate-800' ?>">
                <i class="fa-solid fa-users mr-1.5"></i> Customers CRM (<?= count($customers) ?>)
            </a>
            <a href="?tab=settings" class="px-4 py-2 rounded-xl text-xs font-extrabold transition <?= $activeTab === 'settings' ? 'bg-amber-500 text-slate-950' : 'bg-slate-900 text-slate-300 hover:bg-slate-800' ?>">
                <i class="fa-solid fa-sliders mr-1.5"></i> GitHub, Railway, WhatsApp & Extension API
            </a>
        </div>

        <?php if ($activeTab === 'orders'): ?>
        <!-- ORDERS SECTION -->
        <section class="bg-[#111726] rounded-3xl border border-slate-800 p-6 shadow-xl">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6">
                <div>
                    <h2 class="text-base font-black text-white">Customer Orders & Koombiyo Dispatch</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Export CSV for Koombiyo/Domex, push via Koombiyo API, or update status with auto-WhatsApp.</p>
                </div>
                <div class="flex gap-2">
                    <a href="../api/export_courier.php?courier=koombiyo" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-extrabold text-xs rounded-xl shadow-md transition flex items-center gap-1.5">
                        <i class="fa-solid fa-file-excel"></i> Export Koombiyo CSV
                    </a>
                    <a href="../api/export_courier.php?courier=domex" class="px-4 py-2 bg-blue-600 hover:bg-blue-500 text-white font-extrabold text-xs rounded-xl shadow-md transition flex items-center gap-1.5">
                        <i class="fa-solid fa-file-csv"></i> Export Domex CSV
                    </a>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-900 border-b border-slate-800 text-slate-400 uppercase font-black text-[10px] tracking-wider">
                        <tr>
                            <th class="py-3 px-4">Order / Source</th>
                            <th class="py-3 px-4">Customer</th>
                            <th class="py-3 px-4">Address</th>
                            <th class="py-3 px-4">Item & Variant</th>
                            <th class="py-3 px-4">COD Total</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80 font-medium">
                        <?php foreach ($orders as $ord): ?>
                            <tr class="hover:bg-slate-900/50 transition">
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="font-black text-amber-300 font-mono"><?= htmlspecialchars($ord['order_code']) ?></div>
                                    <div class="text-[10px] text-slate-500 font-mono"><?= htmlspecialchars($ord['tracking_number'] ?: 'Pending') ?></div>
                                    <span class="text-[9px] px-1.5 py-0.5 rounded bg-slate-800 text-slate-300 font-bold"><?= htmlspecialchars($ord['source'] ?? 'WEB') ?></span>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-bold text-white"><?= htmlspecialchars($ord['customer_name']) ?></div>
                                    <div class="text-emerald-400 font-mono text-[11px]"><?= htmlspecialchars($ord['customer_phone1']) ?></div>
                                </td>
                                <td class="py-3.5 px-4 max-w-xs">
                                    <div class="text-slate-300 truncate"><?= htmlspecialchars($ord['delivery_address']) ?></div>
                                    <span class="text-[10px] bg-slate-900 text-slate-400 px-1.5 py-0.5 rounded font-bold border border-slate-800"><?= htmlspecialchars($ord['city_district'] ?: 'Islandwide') ?></span>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-bold text-slate-200"><?= htmlspecialchars($ord['product_name']) ?></div>
                                    <div class="text-[11px] text-amber-400/80"><?= htmlspecialchars($ord['variant_details'] ?: 'Standard') ?> &times; <?= (int)$ord['quantity'] ?></div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="font-black text-amber-300">Rs. <?= number_format((float)$ord['total_amount'], 2) ?></div>
                                    <div class="text-[10px] text-slate-400"><?= htmlspecialchars($ord['payment_method']) ?></div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <select onchange="updateStatus(<?= (int)$ord['id'] ?>, this.value)" class="text-xs font-bold rounded-xl border border-slate-700 bg-slate-900 text-slate-200 px-2.5 py-1">
                                        <option value="PENDING" <?= $ord['order_status'] === 'PENDING' ? 'selected' : '' ?>>Pending</option>
                                        <option value="CONFIRMED" <?= $ord['order_status'] === 'CONFIRMED' ? 'selected' : '' ?>>Confirmed</option>
                                        <option value="DISPATCHED" <?= $ord['order_status'] === 'DISPATCHED' ? 'selected' : '' ?>>Dispatched</option>
                                        <option value="DELIVERED" <?= $ord['order_status'] === 'DELIVERED' ? 'selected' : '' ?>>Delivered</option>
                                        <option value="CANCELLED" <?= $ord['order_status'] === 'CANCELLED' ? 'selected' : '' ?>>Cancelled</option>
                                    </select>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap flex items-center gap-1.5">
                                    <button onclick="dispatchKoombiyo(<?= (int)$ord['id'] ?>, '<?= htmlspecialchars($ord['tracking_number'] ?? '') ?>')" class="px-2.5 py-1.5 bg-amber-500/20 hover:bg-amber-500/30 text-amber-300 border border-amber-500/30 rounded-lg font-bold text-[11px] cursor-pointer" title="Koombiyo Dispatch">
                                        <i class="fa-solid fa-truck-fast"></i>
                                    </button>
                                    <a href="https://wa.me/<?= preg_replace('/\D/', '', normalizeSriLankaPhone($ord['customer_phone1'])) ?>?text=<?= urlencode("Hello {$ord['customer_name']}! Regarding your order #{$ord['order_code']} at {$storeName}...") ?>" target="_blank" class="px-2.5 py-1.5 bg-emerald-600/20 hover:bg-emerald-600/30 text-emerald-300 border border-emerald-500/30 rounded-lg font-bold text-[11px]">
                                        <i class="fa-brands fa-whatsapp"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php elseif ($activeTab === 'products'): ?>
        <!-- PRODUCTS & PHOTOS SECTION -->
        <section class="bg-[#111726] rounded-3xl border border-slate-800 p-6 shadow-xl">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6">
                <div>
                    <h2 class="text-base font-black text-white">Catalog Inventory & Photo Manager</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Upload product photos, update prices/sizes, and auto-sync directly to GitHub & Railway.</p>
                </div>
                <button onclick="openAddModal()" class="px-4 py-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs rounded-xl shadow-lg shadow-amber-500/20 transition flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-plus"></i> Add Product & Photo
                </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                <?php foreach ($products as $p):
                    $imgSrc = $p['image_url'];
                    if ($imgSrc && strpos($imgSrc, 'http') !== 0) $imgSrc = '../' . ltrim($imgSrc, '/');
                ?>
                    <div class="bg-slate-900 rounded-2xl border border-slate-800 p-3.5 flex gap-3 items-start relative group">
                        <img src="<?= htmlspecialchars($imgSrc) ?>" class="w-18 h-20 w-16 rounded-xl object-cover bg-slate-800 border border-slate-700 flex-shrink-0" onerror="this.src='https://images.unsplash.com/photo-1583391733956-3750e0ff4e8b?w=600'">
                        <div class="min-w-0 flex-1 text-xs">
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-[9px] uppercase font-bold text-amber-400 bg-amber-950/60 px-1.5 py-0.5 rounded"><?= htmlspecialchars($p['category']) ?></span>
                                <div class="flex items-center gap-1">
                                    <button onclick='openEditModal(<?= json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-slate-400 hover:text-amber-400 text-[11px] p-1 cursor-pointer" title="Edit Product & Photo"><i class="fa-solid fa-pen-to-square"></i></button>
                                    <form method="POST" onsubmit="return confirm('Delete this product?');" class="inline">
                                        <input type="hidden" name="action" value="delete_product">
                                        <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                                        <button type="submit" class="text-slate-500 hover:text-red-400 text-[11px] p-1 cursor-pointer" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                </div>
                            </div>
                            <h4 class="font-bold text-white truncate mt-1"><?= htmlspecialchars($p['name']) ?></h4>
                            <div class="text-amber-300 font-black mt-0.5">Rs. <?= number_format((float)$p['price'], 2) ?></div>
                            <div class="text-[10px] text-slate-400 truncate"><?= htmlspecialchars($p['sizes'] ?: 'Free Size') ?></div>
                            <div class="mt-1">
                                <?= $p['in_stock'] ? '<span class="text-[9px] text-emerald-400 font-bold">In Stock</span>' : '<span class="text-[9px] text-red-400 font-bold">Out of Stock</span>' ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <?php elseif ($activeTab === 'categories'): ?>
        <!-- CATEGORIES MANAGER -->
        <section class="bg-[#111726] rounded-3xl border border-slate-800 p-6 shadow-xl">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6">
                <div>
                    <h2 class="text-base font-black text-white">Storefront Categories & Images</h2>
                    <p class="text-xs text-slate-400 mt-0.5">Add, rename, reorder, or update category images shown on the home page.</p>
                </div>
                <button onclick="openCategoryModal()" class="px-4 py-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs rounded-xl shadow-lg cursor-pointer">
                    <i class="fa-solid fa-plus mr-1"></i> Add Category
                </button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <?php foreach ($categories as $cat):
                    $cImg = $cat['image_url'];
                    if ($cImg && strpos($cImg, 'http') !== 0) $cImg = '../' . ltrim($cImg, '/');
                ?>
                <div class="bg-slate-900 rounded-2xl border border-slate-800 p-3.5 flex gap-3 items-center">
                    <img src="<?= htmlspecialchars($cImg) ?>" class="w-14 h-14 rounded-full object-cover border border-amber-500/40 bg-slate-800 flex-shrink-0">
                    <div class="min-w-0 flex-1 text-xs">
                        <div class="flex items-center justify-between">
                            <span class="text-[10px] text-slate-400 font-bold">#<?= (int)$cat['sort_order'] ?></span>
                            <div class="flex items-center gap-1">
                                <button onclick='openEditCategoryModal(<?= json_encode($cat, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="text-slate-400 hover:text-amber-400 p-1 cursor-pointer"><i class="fa-solid fa-pen"></i></button>
                                <form method="POST" onsubmit="return confirm('Delete category?');" class="inline">
                                    <input type="hidden" name="action" value="delete_category">
                                    <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">
                                    <button type="submit" class="text-slate-500 hover:text-red-400 p-1 cursor-pointer"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </div>
                        </div>
                        <div class="font-bold text-white truncate"><?= htmlspecialchars($cat['name']) ?></div>
                        <div class="text-[10px] <?= $cat['is_active'] ? 'text-emerald-400' : 'text-red-400' ?> font-bold">
                            <?= $cat['is_active'] ? 'Active' : 'Hidden' ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Category Modal -->
        <div id="category-modal" class="hidden fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
            <div class="bg-[#111726] border border-slate-800 rounded-3xl max-w-md w-full p-6 space-y-4 shadow-2xl">
                <div class="flex justify-between items-center pb-3 border-b border-slate-800">
                    <h3 id="cat-modal-title" class="text-base font-black text-white">Add Category</h3>
                    <button type="button" onclick="document.getElementById('category-modal').classList.add('hidden')" class="text-slate-400 hover:text-white text-lg cursor-pointer">&times;</button>
                </div>
                <form method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
                    <input type="hidden" name="action" id="cat-action" value="add_category">
                    <input type="hidden" name="category_id" id="cat-id" value="">
                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Category Name *</label>
                        <input type="text" name="cat_name" id="cat-name" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Sort Order</label>
                        <input type="number" name="sort_order" id="cat-order" value="0" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>
                    <div class="bg-slate-900/80 p-3 rounded-xl border border-slate-700 space-y-2">
                        <label class="block font-bold text-amber-300">Upload Category Image</label>
                        <input type="file" name="cat_image_file" accept="image/*" class="w-full text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-amber-500 file:text-slate-950 file:font-bold">
                        <label class="block font-bold text-slate-400">Or Image URL</label>
                        <input type="text" name="cat_image_url" id="cat-img-url" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>
                    <label class="flex items-center gap-2 font-bold text-slate-300">
                        <input type="checkbox" name="is_active" id="cat-active" value="1" checked> Active on Home Page
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" onclick="document.getElementById('category-modal').classList.add('hidden')" class="px-4 py-2 bg-slate-800 text-slate-300 font-bold rounded-xl">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-amber-500 text-slate-950 font-black rounded-xl cursor-pointer">Save Category</button>
                    </div>
                </form>
            </div>
        </div>

        <?php elseif ($activeTab === 'cms'): ?>
        <!-- HOME PAGE & LOGO CMS -->
        <section class="bg-[#111726] rounded-3xl border border-slate-800 p-6 shadow-xl">
            <h2 class="text-base font-black text-white mb-1">Home Page & Store Logo CMS</h2>
            <p class="text-xs text-slate-400 mb-5">Customize your home page hero text, announcement bar, flash sale heading, and store logo.</p>
            <form method="POST" enctype="multipart/form-data" class="space-y-4 text-xs">
                <input type="hidden" name="action" value="save_cms">
                <div class="bg-slate-900/60 p-4 rounded-2xl border border-slate-800 flex items-center gap-4">
                    <img src="../assets/logo.png" class="h-14 w-auto rounded-xl border border-slate-700 bg-slate-950 p-1">
                    <div class="flex-1">
                        <label class="block font-bold text-amber-300 mb-1">Upload New Store Logo (PNG/JPG)</label>
                        <input type="file" name="logo_file" accept="image/*" class="text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-amber-500 file:text-slate-950 file:font-bold">
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Top Announcement Bar Text</label>
                    <input type="text" name="announcement_text" value="<?= htmlspecialchars(getSetting($pdo, 'announcement_text')) ?>" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Hero Badge</label>
                        <input type="text" name="hero_badge" value="<?= htmlspecialchars(getSetting($pdo, 'hero_badge')) ?>" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Flash Sale / Top Rated Section Title</label>
                        <input type="text" name="flash_sale_title" value="<?= htmlspecialchars(getSetting($pdo, 'flash_sale_title')) ?>" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Hero Main Headline</label>
                    <input type="text" name="hero_title" value="<?= htmlspecialchars(getSetting($pdo, 'hero_title')) ?>" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                </div>
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Hero Subtitle</label>
                    <textarea name="hero_subtitle" rows="2" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white"><?= htmlspecialchars(getSetting($pdo, 'hero_subtitle')) ?></textarea>
                </div>
                <div>
                    <label class="block font-bold text-slate-300 mb-1">Top Navigation Menu Items (One per line: <code>Label|Target</code> — e.g. <code>Fashion|#cat:Fashion</code>, <code>Track Order|#track</code>, or a URL)</label>
                    <textarea name="menu_items" rows="4" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white font-mono"><?= htmlspecialchars(getSetting($pdo, 'menu_items')) ?></textarea>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="px-6 py-3 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-xl cursor-pointer">Save Home Page CMS</button>
                </div>
            </form>
        </section>

        <?php elseif ($activeTab === 'customers'): ?>
        <!-- CUSTOMERS CRM SECTION -->
        <section class="bg-[#111726] rounded-3xl border border-slate-800 p-6 shadow-xl">
            <h2 class="text-base font-black text-white mb-4">Customers CRM</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-900 border-b border-slate-800 text-slate-400 uppercase font-black text-[10px]">
                        <tr>
                            <th class="py-3 px-4">Name</th>
                            <th class="py-3 px-4">Phone</th>
                            <th class="py-3 px-4">City</th>
                            <th class="py-3 px-4">Type</th>
                            <th class="py-3 px-4">Orders</th>
                            <th class="py-3 px-4">Total Spent</th>
                            <th class="py-3 px-4">WhatsApp</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800/80">
                        <?php foreach ($customers as $c): ?>
                            <tr>
                                <td class="py-3 px-4 font-bold text-white"><?= htmlspecialchars($c['name']) ?></td>
                                <td class="py-3 px-4 font-mono text-emerald-400"><?= htmlspecialchars($c['phone1']) ?></td>
                                <td class="py-3 px-4 text-slate-300"><?= htmlspecialchars($c['city_district'] ?: '-') ?></td>
                                <td class="py-3 px-4"><span class="px-2 py-0.5 rounded bg-amber-500/20 text-amber-300 font-bold text-[10px]"><?= htmlspecialchars($c['customer_type']) ?></span></td>
                                <td class="py-3 px-4 font-bold"><?= (int)$c['total_orders'] ?></td>
                                <td class="py-3 px-4 font-black text-amber-300">Rs. <?= number_format((float)$c['total_spent'], 2) ?></td>
                                <td class="py-3 px-4">
                                    <a href="https://wa.me/<?= preg_replace('/\D/', '', normalizeSriLankaPhone($c['phone1'])) ?>" target="_blank" class="px-2.5 py-1 bg-emerald-600/20 text-emerald-300 rounded-lg font-bold text-[11px]"><i class="fa-brands fa-whatsapp"></i> Chat</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php elseif ($activeTab === 'settings'): ?>
        <!-- SAAS SETTINGS SECTION -->
        <section class="bg-[#111726] rounded-3xl border border-slate-800 p-6 shadow-xl">
            <h2 class="text-base font-black text-white mb-1">SaaS Platform, GitHub Sync, Railway & Bot Settings</h2>
            <p class="text-xs text-slate-400 mb-6">Configure automatic GitHub pushes (for Railway auto-deploy), Business WhatsApp Bot, Browser Extension API & Koombiyo.</p>

            <form method="POST" class="space-y-6 text-xs">
                <input type="hidden" name="action" value="save_settings">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-slate-900/60 p-4 rounded-2xl border border-slate-800">
                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Store Name</label>
                        <input type="text" name="store_name" value="<?= htmlspecialchars(getSetting($pdo, 'store_name')) ?>" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Store WhatsApp Number (94...)</label>
                        <input type="text" name="whatsapp_number" value="<?= htmlspecialchars(getSetting($pdo, 'whatsapp_number')) ?>" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Store Tagline</label>
                        <input type="text" name="store_tagline" value="<?= htmlspecialchars(getSetting($pdo, 'store_tagline')) ?>" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Islandwide COD Delivery Fee (Rs.)</label>
                        <input type="number" name="delivery_fee" value="<?= htmlspecialchars(getSetting($pdo, 'delivery_fee', '350')) ?>" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>
                </div>

                <!-- GitHub Auto-Sync -->
                <div class="bg-slate-900/60 p-4 rounded-2xl border border-indigo-500/30 space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="font-black text-indigo-300 text-sm"><i class="fa-brands fa-github mr-1.5"></i> GitHub Auto-Sync (Triggers Railway Deploy)</h3>
                        <label class="flex items-center gap-2 font-bold text-slate-300">
                            <input type="checkbox" name="github_auto_sync" value="1" <?= getSetting($pdo, 'github_auto_sync', '1') === '1' ? 'checked' : '' ?>> Auto-push on product/photo save
                        </label>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">GitHub Repo (owner/repo)</label>
                            <input type="text" name="github_repo" placeholder="username/ts-shop" value="<?= htmlspecialchars(getSetting($pdo, 'github_repo')) ?>" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">Branch</label>
                            <input type="text" name="github_branch" value="<?= htmlspecialchars(getSetting($pdo, 'github_branch', 'main')) ?>" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">GitHub Personal Access Token (leave blank to keep)</label>
                            <input type="password" name="github_token" placeholder="ghp_xxxxxxxxxxxx" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white">
                        </div>
                    </div>
                </div>

                <!-- WhatsApp Business Bot -->
                <div class="bg-slate-900/60 p-4 rounded-2xl border border-emerald-500/30 space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="font-black text-emerald-300 text-sm"><i class="fa-brands fa-whatsapp mr-1.5"></i> Business WhatsApp Bot & Railway Gateway</h3>
                        <label class="flex items-center gap-2 font-bold text-slate-300">
                            <input type="checkbox" name="whatsapp_bot_enabled" value="1" <?= getSetting($pdo, 'whatsapp_bot_enabled', '1') === '1' ? 'checked' : '' ?>> Bot Enabled
                        </label>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">Railway WhatsApp Gateway URL</label>
                            <input type="url" name="whatsapp_api_url" value="<?= htmlspecialchars(getSetting($pdo, 'whatsapp_api_url')) ?>" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">Your TS Shop Bot Webhook URL (Set in whatsapp-api-server)</label>
                            <input type="text" readonly value="<?= htmlspecialchars($baseUrl . '/api/whatsapp_bot.php') ?>" onclick="this.select()" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-emerald-300 font-mono">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Bot Auto-Reply Greeting</label>
                        <textarea name="whatsapp_bot_greeting" rows="2" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white"><?= htmlspecialchars(getSetting($pdo, 'whatsapp_bot_greeting')) ?></textarea>
                    </div>
                    <div>
                        <label class="block font-bold text-emerald-300 mb-1">Gemini AI API Key (for Smart Tamil/Tanglish/English Replies — leave blank to keep)</label>
                        <input type="password" name="gemini_api_key" placeholder="AQ.xxxxxxxx or AIzaxxxxxxxx" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white font-mono">
                    </div>
                </div>

                <!-- Browser Extension & Koombiyo -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-slate-900/60 p-4 rounded-2xl border border-slate-800">
                    <div>
                        <label class="block font-bold text-amber-300 mb-1">Browser Extension SaaS API Endpoint</label>
                        <input type="text" readonly value="<?= htmlspecialchars($baseUrl . '/api/extension.php') ?>" onclick="this.select()" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-amber-300 font-mono mb-2">
                        <label class="block font-bold text-slate-300 mb-1">Extension X-API-Key</label>
                        <input type="text" name="extension_api_key" value="<?= htmlspecialchars(getSetting($pdo, 'extension_api_key')) ?>" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Koombiyo API Key (Optional Direct Push)</label>
                        <input type="text" name="koombiyo_api_key" value="<?= htmlspecialchars(getSetting($pdo, 'koombiyo_api_key')) ?>" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white mb-2">
                        <label class="block font-bold text-slate-300 mb-1">Change Admin Password (Optional)</label>
                        <input type="password" name="new_admin_password" placeholder="Leave blank to keep current password" class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-6 py-3 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-xl shadow-lg cursor-pointer">
                        Save All SaaS Settings
                    </button>
                </div>
            </form>
        </section>
        <?php endif; ?>

        <!-- MODAL: ADD / EDIT PRODUCT WITH PHOTO UPLOAD -->
        <div id="product-modal" class="hidden fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4">
            <div class="bg-[#111726] border border-slate-800 rounded-3xl max-w-xl w-full p-6 space-y-4 max-h-[90vh] overflow-y-auto shadow-2xl">
                <div class="flex justify-between items-center pb-3 border-b border-slate-800">
                    <h3 id="modal-title" class="text-base font-black text-white">Add New Product</h3>
                    <button type="button" onclick="closeProductModal()" class="text-slate-400 hover:text-white text-lg cursor-pointer">&times;</button>
                </div>

                <form method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
                    <input type="hidden" name="action" id="form-action" value="add_product">
                    <input type="hidden" name="product_id" id="form-product-id" value="">

                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Product Title *</label>
                        <input type="text" name="name" id="f-name" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">Category *</label>
                            <select name="category" id="f-category" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                                <?php foreach ($categories as $cOpt): ?>
                                    <option value="<?= htmlspecialchars($cOpt['name']) ?>"><?= htmlspecialchars($cOpt['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">Subcategory</label>
                            <input type="text" name="subcategory" id="f-subcategory" placeholder="Abaya, Shirts, Sneakers..." class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">Selling Price (Rs.) *</label>
                            <input type="number" step="0.01" name="price" id="f-price" required class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">Original Price (Rs.)</label>
                            <input type="number" step="0.01" name="original_price" id="f-orig-price" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">Sizes</label>
                            <input type="text" name="sizes" id="f-sizes" value="S, M, L, XL" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">Badge</label>
                            <input type="text" name="badge" id="f-badge" value="New Arrival" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Colors (Comma separated)</label>
                        <input type="text" name="colors" id="f-colors" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>

                    <div class="bg-slate-900/80 p-3 rounded-xl border border-slate-700 space-y-2">
                        <label class="block font-bold text-amber-300">Upload Product Photo (Saved & Synced to GitHub)</label>
                        <input type="file" name="image_file" accept="image/*" class="w-full text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-amber-500 file:text-slate-950 file:font-bold">
                        <label class="block font-bold text-slate-400 mt-1">Or Image URL</label>
                        <input type="text" name="image_url" id="f-image-url" placeholder="https://... or uploads/products/..." class="w-full bg-slate-950 border border-slate-700 rounded-xl px-3 py-2 text-white">
                    </div>

                    <div>
                        <label class="block font-bold text-slate-300 mb-1">Description</label>
                        <textarea name="description" id="f-desc" rows="2" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white"></textarea>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">Rating (1.0 - 5.0)</label>
                            <input type="number" step="0.1" min="1" max="5" name="rating" id="f-rating" value="4.9" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-300 mb-1">Reviews Count</label>
                            <input type="number" min="0" name="reviews_count" id="f-reviews" value="42" class="w-full bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-white">
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-4">
                        <label class="flex items-center gap-1.5 font-bold text-slate-300">
                            <input type="checkbox" name="in_stock" id="f-in-stock" value="1" checked> In Stock
                        </label>
                        <label class="flex items-center gap-1.5 font-bold text-amber-300">
                            <input type="checkbox" name="is_flash" id="f-is-flash" value="1"> Flash Sale
                        </label>
                        <label class="flex items-center gap-1.5 font-bold text-emerald-300">
                            <input type="checkbox" name="is_top_rated" id="f-is-top-rated" value="1"> Top Rated
                        </label>
                    </div>

                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-800">
                        <button type="button" onclick="closeProductModal()" class="px-4 py-2 bg-slate-800 text-slate-300 font-bold rounded-xl cursor-pointer">Cancel</button>
                        <button type="submit" class="px-5 py-2 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-xl cursor-pointer">Save & Sync Product</button>
                    </div>
                </form>
            </div>
        </div>

    </main>

    <script>
        async function updateStatus(orderId, newStatus) {
            const notify = confirm('Notify customer on WhatsApp about status: ' + newStatus + '?');
            await fetch('update_status.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: orderId, status: newStatus, notify: notify })
            });
        }

        async function dispatchKoombiyo(orderId, currentTracking) {
            const wb = prompt('Enter Koombiyo Waybill / Tracking Number (or leave blank to push via Koombiyo API):', currentTracking);
            if (wb === null) return;
            const res = await fetch('../api/koombiyo.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ order_id: orderId, tracking_number: wb.trim() })
            });
            const data = await res.json();
            if (data.success) {
                alert('Dispatched via Koombiyo! Tracking: ' + data.tracking_number);
                location.reload();
            } else {
                alert('Koombiyo Note: ' + (data.error || 'Failed'));
            }
        }

        async function syncToGitHub(btn) {
            const orig = btn.innerHTML;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Syncing...';
            btn.disabled = true;
            try {
                const res = await fetch('../api/github_sync.php?sync_images=1', { method: 'POST' });
                const data = await res.json();
                alert(data.message || (data.success ? 'Synced!' : 'Failed'));
            } catch (e) {
                alert('Sync request failed: ' + e.message);
            } finally {
                btn.innerHTML = orig;
                btn.disabled = false;
            }
        }

        function openAddModal() {
            document.getElementById('modal-title').textContent = 'Add New Product & Photo';
            document.getElementById('form-action').value = 'add_product';
            document.getElementById('form-product-id').value = '';
            document.getElementById('f-name').value = '';
            document.getElementById('f-category').value = 'Fashion';
            document.getElementById('f-subcategory').value = '';
            document.getElementById('f-price').value = '';
            document.getElementById('f-orig-price').value = '';
            document.getElementById('f-sizes').value = 'S, M, L, XL';
            document.getElementById('f-badge').value = 'New Arrival';
            document.getElementById('f-colors').value = '';
            document.getElementById('f-image-url').value = '';
            document.getElementById('f-desc').value = '';
            document.getElementById('f-rating').value = '4.9';
            document.getElementById('f-reviews').value = '42';
            document.getElementById('f-in-stock').checked = true;
            document.getElementById('f-is-flash').checked = false;
            document.getElementById('f-is-top-rated').checked = false;
            document.getElementById('product-modal').classList.remove('hidden');
        }

        function openEditModal(p) {
            document.getElementById('modal-title').textContent = 'Edit Product & Photo';
            document.getElementById('form-action').value = 'edit_product';
            document.getElementById('form-product-id').value = p.id;
            document.getElementById('f-name').value = p.name || '';
            document.getElementById('f-category').value = p.category || 'Fashion';
            document.getElementById('f-subcategory').value = p.subcategory || '';
            document.getElementById('f-price').value = p.price || '';
            document.getElementById('f-orig-price').value = p.original_price || '';
            document.getElementById('f-sizes').value = p.sizes || '';
            document.getElementById('f-badge').value = p.badge || '';
            document.getElementById('f-colors').value = p.colors || '';
            document.getElementById('f-image-url').value = p.image_url || '';
            document.getElementById('f-desc').value = p.description || '';
            document.getElementById('f-rating').value = p.rating || '4.9';
            document.getElementById('f-reviews').value = p.reviews_count || '42';
            document.getElementById('f-in-stock').checked = !!Number(p.in_stock);
            document.getElementById('f-is-flash').checked = !!Number(p.is_flash);
            document.getElementById('f-is-top-rated').checked = !!Number(p.is_top_rated);
            document.getElementById('product-modal').classList.remove('hidden');
        }

        function openCategoryModal() {
            document.getElementById('cat-modal-title').textContent = 'Add Category';
            document.getElementById('cat-action').value = 'add_category';
            document.getElementById('cat-id').value = '';
            document.getElementById('cat-name').value = '';
            document.getElementById('cat-order').value = '0';
            document.getElementById('cat-img-url').value = '';
            document.getElementById('cat-active').checked = true;
            document.getElementById('category-modal').classList.remove('hidden');
        }

        function openEditCategoryModal(c) {
            document.getElementById('cat-modal-title').textContent = 'Edit Category';
            document.getElementById('cat-action').value = 'edit_category';
            document.getElementById('cat-id').value = c.id;
            document.getElementById('cat-name').value = c.name || '';
            document.getElementById('cat-order').value = c.sort_order || 0;
            document.getElementById('cat-img-url').value = c.image_url || '';
            document.getElementById('cat-active').checked = !!Number(c.is_active);
            document.getElementById('category-modal').classList.remove('hidden');
        }

        function closeProductModal() {
            document.getElementById('product-modal').classList.add('hidden');
        }
    </script>
</body>
</html>
