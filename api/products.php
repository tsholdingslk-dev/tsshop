<?php
// api/products.php - Live Product Catalog, Categories & Storefront CMS API for TS Shop
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../config.php';

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$category = trim($_GET['category'] ?? '');
$search = trim($_GET['search'] ?? '');
$includeOut = isset($_GET['include_out_of_stock']) && $_GET['include_out_of_stock'] === '1';

if ($id > 0) {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    echo json_encode([
        'success' => (bool)$product,
        'product' => $product ?: null
    ]);
    exit;
}

$sql = "SELECT * FROM products WHERE 1=1";
$params = [];

if (!$includeOut) {
    $sql .= " AND in_stock = 1";
}
if ($category !== '' && strtolower($category) !== 'all') {
    $sql .= " AND LOWER(category) = LOWER(?)";
    $params[] = $category;
}
if ($search !== '') {
    $sql .= " AND (name LIKE ? OR category LIKE ? OR subcategory LIKE ? OR description LIKE ?)";
    $like = '%' . $search . '%';
    $params = array_merge($params, [$like, $like, $like, $like]);
}

$sql .= " ORDER BY is_top_rated DESC, id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

foreach ($products as &$p) {
    $p['id'] = (int)$p['id'];
    $p['price'] = (float)$p['price'];
    $p['original_price'] = $p['original_price'] !== null ? (float)$p['original_price'] : null;
    $p['rating'] = (float)($p['rating'] ?? 4.9);
    $p['reviews_count'] = (int)($p['reviews_count'] ?? 42);
    $p['is_flash'] = (bool)($p['is_flash'] ?? 0);
    $p['is_top_rated'] = (bool)($p['is_top_rated'] ?? 0);
    $p['in_stock'] = (bool)($p['in_stock'] ?? 1);
}

$categories = $pdo->query("SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();
foreach ($categories as &$c) {
    $c['id'] = (int)$c['id'];
    $c['sort_order'] = (int)$c['sort_order'];
    $c['is_active'] = (bool)$c['is_active'];
}

echo json_encode([
    'success' => true,
    'count' => count($products),
    'store' => [
        'name' => getSetting($pdo, 'store_name', 'TS Shop'),
        'tagline' => getSetting($pdo, 'store_tagline', 'Sri Lanka Luxury Fashion & Lifestyle'),
        'whatsapp_number' => getSetting($pdo, 'whatsapp_number', '94766968241'),
        'delivery_fee' => (float)getSetting($pdo, 'delivery_fee', '350'),
        'announcement_text' => getSetting($pdo, 'announcement_text'),
        'hero_badge' => getSetting($pdo, 'hero_badge'),
        'hero_title' => getSetting($pdo, 'hero_title'),
        'hero_subtitle' => getSetting($pdo, 'hero_subtitle'),
        'flash_sale_title' => getSetting($pdo, 'flash_sale_title'),
        'menu_items' => getSetting($pdo, 'menu_items')
    ],
    'categories' => $categories,
    'products' => $products
]);
