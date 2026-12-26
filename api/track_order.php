<?php
// api/track_order.php - Public Order & Koombiyo Tracking Lookup for TS Shop
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config.php';

$q = trim($_GET['q'] ?? $_GET['code'] ?? $_GET['phone'] ?? '');
if ($q === '') {
    echo json_encode(['success' => false, 'error' => 'Please enter your Order ID (e.g. TS-1001) or Mobile Number.']);
    exit;
}

$cleanPhone = preg_replace('/\D/', '', $q);
$phoneSearch = strlen($cleanPhone) >= 7 ? '%' . substr($cleanPhone, -7) : '';

if ($phoneSearch !== '') {
    $stmt = $pdo->prepare("SELECT order_code, customer_name, product_name, variant_details, quantity, total_amount, payment_method, order_status, courier_name, tracking_number, city_district, created_at FROM orders WHERE UPPER(order_code) = UPPER(?) OR customer_phone1 LIKE ? ORDER BY id DESC LIMIT 5");
    $stmt->execute([$q, $phoneSearch]);
} else {
    $stmt = $pdo->prepare("SELECT order_code, customer_name, product_name, variant_details, quantity, total_amount, payment_method, order_status, courier_name, tracking_number, city_district, created_at FROM orders WHERE UPPER(order_code) = UPPER(?) OR UPPER(tracking_number) = UPPER(?) ORDER BY id DESC LIMIT 5");
    $stmt->execute([$q, $q]);
}

$orders = $stmt->fetchAll();

if (empty($orders)) {
    echo json_encode(['success' => false, 'error' => 'No matching order found. Please check your Order ID or Mobile Number.']);
    exit;
}

echo json_encode([
    'success' => true,
    'orders' => $orders
]);
