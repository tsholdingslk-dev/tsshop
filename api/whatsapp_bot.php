<?php
// api/whatsapp_bot.php - TS Shop Business WhatsApp Interactive Sales & Catalog Bot Webhook
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-API-Key');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../config.php';

if (getSetting($pdo, 'whatsapp_bot_enabled', '1') !== '1') {
    echo json_encode(['success' => false, 'reply' => '', 'reason' => 'Bot disabled']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?? $_POST ?? $_GET;
$phone = trim($input['phone'] ?? $input['from'] ?? $input['sender'] ?? '');
$rawMsg = trim($input['message'] ?? $input['body'] ?? $input['text'] ?? '');
$autoSend = !empty($input['auto_send']);

if ($rawMsg === '') {
    echo json_encode(['success' => false, 'error' => 'Empty message']);
    exit;
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseUrl = $scheme . '://' . $host . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
$storeName = getSetting($pdo, 'store_name', 'TS Shop');
$deliveryFee = (float)getSetting($pdo, 'delivery_fee', '350');

$msgLower = mb_strtolower($rawMsg);
$reply = '';

// 1. Order Tracking Lookup (e.g., "TS-1001" or "track TS-1001")
if (preg_match('/\b(TS-\d{3,6})\b/i', $rawMsg, $m)) {
    $code = strtoupper($m[1]);
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE UPPER(order_code) = ? LIMIT 1");
    $stmt->execute([$code]);
    $ord = $stmt->fetch();
    if ($ord) {
        $reply = "📦 *{$storeName} — Order Status*\n\n"
               . "📋 *Order:* #{$ord['order_code']}\n"
               . "🛍️ *Item:* {$ord['product_name']}\n"
               . "📌 *Status:* *{$ord['order_status']}*\n"
               . "🚚 *Courier:* {$ord['courier_name']} (`{$ord['tracking_number']}`)\n"
               . "💵 *Total:* Rs. " . number_format((float)$ord['total_amount'], 2);
    } else {
        $reply = "Sorry, we could not find order *#{$code}*. Please check your Order ID or reply *CATALOG* to browse products.";
    }
}
// 2. Greeting / Catalog Menu
elseif (preg_match('/^(hi|hello|hey|salam|assalam|vanakkam|menu|catalog|start|products|items|shop)\b/i', $msgLower)) {
    $greeting = getSetting($pdo, 'whatsapp_bot_greeting');
    $featured = $pdo->query("SELECT id, name, category, price, sizes FROM products WHERE in_stock = 1 ORDER BY is_flash DESC, id DESC LIMIT 6")->fetchAll();

    $reply = $greeting . "\n\n🔥 *Featured {$storeName} Products (COD Available):*\n";
    foreach ($featured as $i => $p) {
        $num = $i + 1;
        $reply .= "\n{$num}. *{$p['name']}*\n"
                . "   💰 Rs. " . number_format((float)$p['price'], 0)
                . " | 📏 " . ($p['sizes'] ?: 'Standard') . "\n";
    }
    $reply .= "\n🚚 Islandwide COD Delivery: Rs. " . number_format($deliveryFee, 0)
            . "\n🛒 *Browse & Order Online:* {$baseUrl}\n"
            . "\n💡 _Reply with any product keyword (e.g. Abaya, Shoes, Perfume, Shirt) to see details!_";
}
// 3. Product Search by Keyword / Category
else {
    $keywords = array_filter(preg_split('/\s+/', preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $msgLower)), fn($w) => strlen($w) >= 2);
    $found = [];

    if (!empty($keywords)) {
        $clauses = [];
        $params = [];
        foreach (array_slice($keywords, 0, 4) as $kw) {
            $clauses[] = "(LOWER(name) LIKE ? OR LOWER(category) LIKE ? OR LOWER(subcategory) LIKE ? OR LOWER(description) LIKE ?)";
            $like = '%' . $kw . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $sql = "SELECT * FROM products WHERE in_stock = 1 AND (" . implode(' OR ', $clauses) . ") ORDER BY id DESC LIMIT 5";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $found = $stmt->fetchAll();
    }

    if (!empty($found)) {
        $reply = "✨ *{$storeName} — Matching Products:*\n";
        foreach ($found as $p) {
            $reply .= "\n🛍️ *{$p['name']}*\n"
                    . "💰 *Price:* Rs. " . number_format((float)$p['price'], 0) . " (COD Available)\n"
                    . "📏 *Sizes:* " . ($p['sizes'] ?: 'Standard') . "\n"
                    . "🎨 *Colors:* " . ($p['colors'] ?: 'As shown') . "\n"
                    . "🔗 *Order Now:* {$baseUrl}/?product={$p['id']}\n";
        }
        $reply .= "\nTo order via WhatsApp, reply with:\n*Name, Mobile, Delivery Address, City & Size* ✅";
    } else {
        $reply = "Thank you for contacting *{$storeName}*! 👑\n"
               . "Type *CATALOG* to view our latest Fashion, Shoes & Perfumes, or visit:\n{$baseUrl}";
    }
}

$dispatched = false;
if ($autoSend && $phone !== '' && $reply !== '') {
    $dispatched = sendWhatsAppMessage($pdo, $phone, $reply);
}

echo json_encode([
    'success' => true,
    'reply' => $reply,
    'dispatched' => $dispatched
]);
