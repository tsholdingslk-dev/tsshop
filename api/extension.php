<?php
// api/extension.php - Browser Extension SaaS REST API (Connects Chrome Extension to TS Shop on Railway)
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../config.php';

$providedKey = $_SERVER['HTTP_X_API_KEY'] ?? ($_GET['api_key'] ?? '');
if (!$providedKey && !empty($_SERVER['HTTP_AUTHORIZATION'])) {
    if (preg_match('/Bearer\s+(.+)/i', $_SERVER['HTTP_AUTHORIZATION'], $m)) {
        $providedKey = trim($m[1]);
    }
}

$expectedKey = getSetting($pdo, 'extension_api_key', 'ts-shop-saas-key-2026');
if (!$providedKey || $providedKey !== $expectedKey) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Invalid or missing X-API-Key']);
    exit;
}

$action = $_GET['action'] ?? ($_POST['action'] ?? 'products');
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseUrl = $scheme . '://' . $host . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');

if ($action === 'stats') {
    $totalOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
    $pendingOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE order_status = 'PENDING'")->fetchColumn();
    $totalRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders")->fetchColumn();
    $totalProducts = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE in_stock = 1")->fetchColumn();
    $totalCustomers = (int)$pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();

    echo json_encode([
        'success' => true,
        'store_name' => getSetting($pdo, 'store_name', 'TS Shop'),
        'stats' => [
            'total_revenue' => $totalRevenue,
            'total_orders' => $totalOrders,
            'pending_orders' => $pendingOrders,
            'active_products' => $totalProducts,
            'total_customers' => $totalCustomers
        ]
    ]);
    exit;
}

if ($action === 'orders') {
    $limit = min(50, max(1, (int)($_GET['limit'] ?? 20)));
    $q = trim($_GET['q'] ?? '');
    if ($q !== '') {
        $stmt = $pdo->prepare("SELECT * FROM orders WHERE order_code LIKE ? OR customer_name LIKE ? OR customer_phone1 LIKE ? ORDER BY id DESC LIMIT {$limit}");
        $like = '%' . $q . '%';
        $stmt->execute([$like, $like, $like]);
    } else {
        $stmt = $pdo->query("SELECT * FROM orders ORDER BY id DESC LIMIT {$limit}");
    }
    echo json_encode(['success' => true, 'orders' => $stmt->fetchAll()]);
    exit;
}

if ($action === 'quick_order' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $customerName = trim($input['name'] ?? '');
    $phone1 = trim($input['phone1'] ?? '');
    $address = trim($input['address'] ?? '');
    $city = trim($input['city'] ?? 'Colombo');
    $productName = trim($input['product_name'] ?? 'TS Shop Collection');
    $variant = trim($input['variant'] ?? 'Standard');
    $quantity = max(1, (int)($input['quantity'] ?? 1));
    $subtotal = (float)($input['subtotal'] ?? 0);
    $deliveryFee = (float)getSetting($pdo, 'delivery_fee', '350');
    $total = $subtotal + $deliveryFee;

    if (!$customerName || !$phone1 || !$address) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'name, phone1, and address are required']);
        exit;
    }

    $orderCode = 'TS-' . rand(1020, 9999);
    $tracking = 'KB' . rand(1000000, 9999999) . 'LK';

    $stmt = $pdo->prepare("
        INSERT INTO orders (
            order_code, customer_name, customer_phone1, delivery_address, city_district,
            product_name, variant_details, quantity, subtotal, delivery_fee, total_amount,
            payment_method, order_status, courier_name, tracking_number, source
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'COD', 'PENDING', 'Koombiyo', ?, 'EXTENSION')
    ");
    $stmt->execute([$orderCode, $customerName, $phone1, $address, $city, $productName, $variant, $quantity, $subtotal, $deliveryFee, $total, $tracking]);

    $waMsg = "✨ *TS SHOP — ORDER CONFIRMED* ✨\n\n"
           . "Dear *{$customerName}*,\n"
           . "Thank you for ordering via TS Shop!\n\n"
           . "📋 *Order ID:* #{$orderCode}\n"
           . "📦 *Product:* {$productName} ({$variant})\n"
           . "💵 *COD Total:* Rs. " . number_format($total, 2) . "\n"
           . "🚚 *Courier:* Koombiyo (`{$tracking}`)\n"
           . "📍 *Address:* {$address}, {$city}\n\n"
           . "Expected delivery in 2-3 working days. Thank you! 👑";
    $waSent = sendWhatsAppMessage($pdo, $phone1, $waMsg);

    echo json_encode([
        'success' => true,
        'order_code' => $orderCode,
        'tracking_number' => $tracking,
        'total_amount' => $total,
        'whatsapp_dispatched' => $waSent
    ]);
    exit;
}

// Default: action === 'products'
$q = trim($_GET['q'] ?? '');
$cat = trim($_GET['category'] ?? '');
$sql = "SELECT * FROM products WHERE in_stock = 1";
$params = [];

if ($cat !== '') {
    $sql .= " AND LOWER(category) = LOWER(?)";
    $params[] = $cat;
}
if ($q !== '') {
    $sql .= " AND (name LIKE ? OR category LIKE ? OR subcategory LIKE ? OR description LIKE ?)";
    $like = '%' . $q . '%';
    $params = array_merge($params, [$like, $like, $like, $like]);
}
$sql .= " ORDER BY id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

foreach ($products as &$p) {
    $img = $p['image_url'] ?? '';
    if ($img && strpos($img, 'http') !== 0) {
        $img = $baseUrl . '/' . ltrim($img, '/');
    }
    $p['full_image_url'] = $img;
    $p['store_link'] = $baseUrl . '/?product=' . $p['id'];
    $p['whatsapp_reply_template'] = "✨ *{$p['name']}*\n"
        . "💰 Price: Rs. " . number_format((float)$p['price'], 0) . " (Cash on Delivery Available 🚚)\n"
        . "📏 Sizes: " . ($p['sizes'] ?: 'Standard') . "\n"
        . "🎨 Colors: " . ($p['colors'] ?: 'As shown') . "\n"
        . "🛒 Order Here: " . $p['store_link'];
}

echo json_encode([
    'success' => true,
    'store_name' => getSetting($pdo, 'store_name', 'TS Shop'),
    'count' => count($products),
    'products' => $products
]);
