<?php
// admin/update_status.php - Update Order Status & Notify Customer on WhatsApp
header('Content-Type: application/json');
require_once __DIR__ . '/../config.php';

if (empty($_SESSION['ts_admin_logged_in'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$id = (int)($input['id'] ?? 0);
$status = strtoupper(trim($input['status'] ?? 'PENDING'));
$notify = !empty($input['notify']);

if (!$id) {
    echo json_encode(['success' => false, 'error' => 'Missing order id']);
    exit;
}

$stmt = $pdo->prepare("UPDATE orders SET order_status = ? WHERE id = ?");
$stmt->execute([$status, $id]);

$waSent = false;
if ($notify && in_array($status, ['CONFIRMED', 'DISPATCHED', 'DELIVERED', 'CANCELLED'], true)) {
    $oStmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $oStmt->execute([$id]);
    $ord = $oStmt->fetch();
    if ($ord) {
        $storeName = getSetting($pdo, 'store_name', 'TS Shop');
        $msg = "📦 *{$storeName} — Order Update*\n\n"
             . "Dear *{$ord['customer_name']}*,\n"
             . "Your order *#{$ord['order_code']}* ({$ord['product_name']}) status is now: *{$status}*.\n"
             . "🚚 Courier: {$ord['courier_name']} (`{$ord['tracking_number']}`)\n"
             . "Thank you for shopping with us! 👑";
        $waSent = sendWhatsAppMessage($pdo, $ord['customer_phone1'], $msg);
    }
}

echo json_encode(['success' => true, 'status' => $status, 'whatsapp_sent' => $waSent]);
