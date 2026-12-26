<?php
// api/koombiyo.php - Koombiyo Courier Direct Dispatch & Waybill Sync
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config.php';

if (empty($_SESSION['ts_admin_logged_in'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$orderId = (int)($input['order_id'] ?? 0);
$trackingNumber = trim($input['tracking_number'] ?? '');

if (!$orderId) {
    echo json_encode(['success' => false, 'error' => 'Missing order_id']);
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
$stmt->execute([$orderId]);
$order = $stmt->fetch();

if (!$order) {
    echo json_encode(['success' => false, 'error' => 'Order not found']);
    exit;
}

$koombiyoKey = trim(getSetting($pdo, 'koombiyo_api_key'));
$koombiyoUrl = trim(getSetting($pdo, 'koombiyo_api_url', 'https://application.koombiyodelivery.lk/api/Addorders/users'));

// If manual tracking number provided, save it & mark DISPATCHED
if ($trackingNumber !== '') {
    $upd = $pdo->prepare("UPDATE orders SET tracking_number = ?, order_status = 'DISPATCHED', courier_name = 'Koombiyo' WHERE id = ?");
    $upd->execute([$trackingNumber, $orderId]);

    $waMsg = "🚚 *TS SHOP — ORDER DISPATCHED*\n\n"
           . "Dear *{$order['customer_name']}*,\n"
           . "Your order *#{$order['order_code']}* has been handed over to *Koombiyo Delivery*!\n\n"
           . "🔎 *Tracking Waybill:* `{$trackingNumber}`\n"
           . "💵 *COD Amount:* Rs. " . number_format((float)$order['total_amount'], 2) . "\n\n"
           . "Our rider will contact you before delivery. Thank you! 👑";
    $waSent = sendWhatsAppMessage($pdo, $order['customer_phone1'], $waMsg);

    echo json_encode(['success' => true, 'tracking_number' => $trackingNumber, 'whatsapp_sent' => $waSent]);
    exit;
}

if (!$koombiyoKey) {
    echo json_encode([
        'success' => false,
        'error' => 'Koombiyo API Key not configured in Settings. You can still export the Koombiyo CSV or enter a waybill manually.'
    ]);
    exit;
}

$payload = [
    'apikey' => $koombiyoKey,
    'orderWaybillid' => $order['tracking_number'],
    'orderNo' => $order['order_code'],
    'receiverName' => $order['customer_name'],
    'receiverStreet' => $order['delivery_address'],
    'receiverDistrict' => $order['city_district'] ?: 'Colombo',
    'receiverCity' => $order['city_district'] ?: 'Colombo',
    'receiverPhone' => $order['customer_phone1'],
    'description' => $order['product_name'] . ' (' . ($order['variant_details'] ?: 'Standard') . ')',
    'spclNote' => 'TS Shop COD Order',
    'getCod' => $order['payment_method'] === 'COD' ? (string)$order['total_amount'] : '0'
];

$ch = curl_init($koombiyoUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($payload));
curl_setopt($ch, CURLOPT_TIMEOUT, 15);
$res = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$decoded = json_decode($res ?: '{}', true);
if ($httpCode >= 200 && $httpCode < 300 && !empty($decoded['waybillid'])) {
    $wb = $decoded['waybillid'];
    $upd = $pdo->prepare("UPDATE orders SET tracking_number = ?, order_status = 'DISPATCHED', courier_name = 'Koombiyo' WHERE id = ?");
    $upd->execute([$wb, $orderId]);
    echo json_encode(['success' => true, 'tracking_number' => $wb, 'api_response' => $decoded]);
} else {
    echo json_encode([
        'success' => false,
        'error' => $decoded['message'] ?? "Koombiyo API returned HTTP {$httpCode}",
        'api_response' => $decoded
    ]);
}
