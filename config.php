<?php
// config.php - TS SHOP SaaS E-Commerce Database, GitHub Sync & Core Engine
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Ensure Core Directories Exist
$assetDir = __DIR__ . '/assets';
$dataDir = __DIR__ . '/data';
$uploadProductsDir = __DIR__ . '/uploads/products';
$uploadSlipsDir = __DIR__ . '/uploads/slips';

foreach ([$assetDir, $dataDir, $uploadProductsDir, $uploadSlipsDir] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
}

// 2. Database Connection (Railway MySQL -> Local XAMPP MySQL -> SQLite Fallback)
$pdo = null;
$dbType = 'sqlite';

$mysqlUrl = getenv('MYSQL_URL') ?: getenv('DATABASE_URL') ?: '';
$dbHost = getenv('MYSQLHOST') ?: '127.0.0.1';
$dbPort = getenv('MYSQLPORT') ?: '3306';
$dbName = getenv('MYSQLDATABASE') ?: 'ts_shop_db';
$dbUser = getenv('MYSQLUSER') ?: 'root';
$dbPass = getenv('MYSQLPASSWORD') !== false ? getenv('MYSQLPASSWORD') : '';

if ($mysqlUrl && strpos($mysqlUrl, 'mysql://') === 0) {
    $parts = parse_url($mysqlUrl);
    if ($parts) {
        $dbHost = $parts['host'] ?? $dbHost;
        $dbPort = (string)($parts['port'] ?? $dbPort);
        $dbUser = $parts['user'] ?? $dbUser;
        $dbPass = $parts['pass'] ?? $dbPass;
        $dbName = ltrim($parts['path'] ?? ('/' . $dbName), '/');
    }
}

try {
    $dsn = "mysql:host={$dbHost};port={$dbPort};charset=utf8mb4";
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 3
    ]);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$dbName}`");
    $dbType = 'mysql';
} catch (PDOException $e) {
    $sqliteFile = $dataDir . '/database.sqlite';
    $pdo = new PDO("sqlite:" . $sqliteFile, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
    $dbType = 'sqlite';
}

// 3. Schema Initialization & Snapshot Restore
initTsShopDatabase($pdo, $dbType, $dataDir);

function initTsShopDatabase(PDO $pdo, string $dbType, string $dataDir): void {
    if ($dbType === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `products` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(191) NOT NULL,
                `category` VARCHAR(100) NOT NULL,
                `subcategory` VARCHAR(100) DEFAULT NULL,
                `price` DECIMAL(10,2) NOT NULL,
                `original_price` DECIMAL(10,2) DEFAULT NULL,
                `sizes` VARCHAR(191) DEFAULT 'S, M, L, XL',
                `colors` TEXT DEFAULT NULL,
                `description` TEXT,
                `image_url` VARCHAR(500) DEFAULT NULL,
                `badge` VARCHAR(50) DEFAULT 'Luxury Collection',
                `rating` DECIMAL(2,1) DEFAULT 4.9,
                `reviews_count` INT DEFAULT 42,
                `is_flash` TINYINT DEFAULT 0,
                `in_stock` TINYINT DEFAULT 1,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE IF NOT EXISTS `orders` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `order_code` VARCHAR(50) NOT NULL UNIQUE,
                `customer_name` VARCHAR(191) NOT NULL,
                `customer_phone1` VARCHAR(50) NOT NULL,
                `customer_phone2` VARCHAR(50) DEFAULT NULL,
                `delivery_address` TEXT NOT NULL,
                `city_district` VARCHAR(100) DEFAULT NULL,
                `product_name` VARCHAR(191) NOT NULL,
                `variant_details` VARCHAR(191) DEFAULT NULL,
                `quantity` INT DEFAULT 1,
                `subtotal` DECIMAL(10,2) NOT NULL,
                `delivery_fee` DECIMAL(10,2) DEFAULT 350.00,
                `total_amount` DECIMAL(10,2) NOT NULL,
                `payment_method` VARCHAR(50) DEFAULT 'COD',
                `bank_slip_url` VARCHAR(500) DEFAULT NULL,
                `order_status` VARCHAR(50) DEFAULT 'PENDING',
                `courier_name` VARCHAR(50) DEFAULT 'Koombiyo',
                `tracking_number` VARCHAR(100) DEFAULT NULL,
                `source` VARCHAR(50) DEFAULT 'WEB',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE IF NOT EXISTS `customers` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(191) NOT NULL,
                `phone1` VARCHAR(50) NOT NULL,
                `phone2` VARCHAR(50) DEFAULT NULL,
                `address` TEXT DEFAULT NULL,
                `city_district` VARCHAR(100) DEFAULT NULL,
                `customer_type` VARCHAR(50) DEFAULT 'CUSTOMER',
                `total_orders` INT DEFAULT 1,
                `total_spent` DECIMAL(10,2) DEFAULT 0.00,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE IF NOT EXISTS `settings` (
                `setting_key` VARCHAR(100) PRIMARY KEY,
                `setting_value` TEXT DEFAULT NULL,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

            CREATE TABLE IF NOT EXISTS `categories` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(120) NOT NULL,
                `slug` VARCHAR(120) NOT NULL,
                `image_url` VARCHAR(500) DEFAULT NULL,
                `sort_order` INT DEFAULT 0,
                `is_active` TINYINT DEFAULT 1,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        try { $pdo->exec("ALTER TABLE `products` ADD COLUMN `is_top_rated` TINYINT DEFAULT 0"); } catch (Exception $e) {}
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                category TEXT NOT NULL,
                subcategory TEXT,
                price REAL NOT NULL,
                original_price REAL,
                sizes TEXT DEFAULT 'S, M, L, XL',
                colors TEXT,
                description TEXT,
                image_url TEXT,
                badge TEXT DEFAULT 'Luxury Collection',
                rating REAL DEFAULT 4.9,
                reviews_count INTEGER DEFAULT 42,
                is_flash INTEGER DEFAULT 0,
                in_stock INTEGER DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_code TEXT NOT NULL UNIQUE,
                customer_name TEXT NOT NULL,
                customer_phone1 TEXT NOT NULL,
                customer_phone2 TEXT,
                delivery_address TEXT NOT NULL,
                city_district TEXT,
                product_name TEXT NOT NULL,
                variant_details TEXT,
                quantity INTEGER DEFAULT 1,
                subtotal REAL NOT NULL,
                delivery_fee REAL DEFAULT 350.00,
                total_amount REAL NOT NULL,
                payment_method TEXT DEFAULT 'COD',
                bank_slip_url TEXT,
                order_status TEXT DEFAULT 'PENDING',
                courier_name TEXT DEFAULT 'Koombiyo',
                tracking_number TEXT,
                source TEXT DEFAULT 'WEB',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS customers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                phone1 TEXT NOT NULL,
                phone2 TEXT,
                address TEXT,
                city_district TEXT,
                customer_type TEXT DEFAULT 'CUSTOMER',
                total_orders INTEGER DEFAULT 1,
                total_spent REAL DEFAULT 0.00,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS settings (
                setting_key TEXT PRIMARY KEY,
                setting_value TEXT,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL,
                image_url TEXT,
                sort_order INTEGER DEFAULT 0,
                is_active INTEGER DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
        ");
        try { $pdo->exec("ALTER TABLE products ADD COLUMN is_top_rated INTEGER DEFAULT 0"); } catch (Exception $e) {}
    }

    // Default Settings
    $defaults = [
        'store_name' => 'TS Shop',
        'store_tagline' => 'Sri Lanka Luxury Fashion, Footwear & Lifestyle Store',
        'whatsapp_number' => getenv('STORE_WHATSAPP') ?: '94789720226',
        'delivery_fee' => '350',
        'whatsapp_api_url' => getenv('WHATSAPP_API_URL') ?: 'https://web-production-b6781.up.railway.app/send-message',
        'whatsapp_bot_enabled' => '1',
        'whatsapp_bot_greeting' => "Welcome to *TS Shop*! 🛍️✨\nReply with a product name (e.g. *Abaya*, *Shoes*, *Perfume*, *Shirt*) or type *CATALOG* to browse our latest COD items!",
        'gemini_api_key' => getenv('GEMINI_API_KEY') ?: '',
        'gemini_model' => getenv('GEMINI_MODEL') ?: 'gemini-2.0-flash',
        'github_repo' => getenv('GITHUB_REPO') ?: '',
        'github_branch' => getenv('GITHUB_BRANCH') ?: 'main',
        'github_token' => getenv('GITHUB_TOKEN') ?: '',
        'github_auto_sync' => '1',
        'koombiyo_api_key' => getenv('KOOMBIYO_API_KEY') ?: '',
        'koombiyo_api_url' => getenv('KOOMBIYO_API_URL') ?: 'https://application.koombiyodelivery.lk/api/Addorders/users',
        'extension_api_key' => getenv('EXTENSION_API_KEY') ?: 'ts-shop-saas-key-2026',
        'admin_password' => getenv('ADMIN_PASSWORD') ?: 'admin123',
        'announcement_text' => 'TS SHOP • Islandwide Cash on Delivery (COD) via Koombiyo Express • 2–3 Days Fast Dispatch',
        'hero_badge' => 'MEGA MULTI-STORE PLATFORM 2026',
        'hero_title' => 'EVERYTHING YOU LOVE, DELIVERED TO YOUR DOORSTEP',
        'hero_subtitle' => 'Explore curated categories ranging from Luxury Fashion, Handcrafted Shoes, Perfumes & Daily Essentials with Islandwide COD.',
        'flash_sale_title' => 'FLASH DEALS & TOP RATED',
        'menu_items' => "All Products|#all\nFlash Deals|#flash\nFashion|#cat:Fashion\nShoes|#cat:Shoes\nPerfumes|#cat:Perfumes\nTrack Order|#track"
    ];

    foreach ($defaults as $k => $v) {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM settings WHERE setting_key = ?");
        $chk->execute([$k]);
        if ((int)$chk->fetchColumn() === 0) {
            $ins = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)");
            $ins->execute([$k, $v]);
        }
    }

    // Restore products from GitHub-synced JSON snapshot if DB is empty
    $prodCount = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
    $snapshotPath = $dataDir . '/products_catalog.json';

    if ($prodCount === 0 && file_exists($snapshotPath)) {
        $json = json_decode(file_get_contents($snapshotPath), true);
        if (is_array($json) && count($json) > 0) {
            $pStmt = $pdo->prepare("
                INSERT INTO products (name, category, subcategory, price, original_price, sizes, colors, description, image_url, badge, rating, reviews_count, is_flash, in_stock)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($json as $item) {
                $pStmt->execute([
                    $item['name'] ?? 'Product',
                    $item['category'] ?? 'Fashion',
                    $item['subcategory'] ?? '',
                    (float)($item['price'] ?? 0),
                    isset($item['original_price']) ? (float)$item['original_price'] : null,
                    $item['sizes'] ?? 'S, M, L, XL',
                    $item['colors'] ?? '',
                    $item['description'] ?? '',
                    $item['image_url'] ?? '',
                    $item['badge'] ?? 'New Arrival',
                    (float)($item['rating'] ?? 4.9),
                    (int)($item['reviews_count'] ?? 25),
                    (int)($item['is_flash'] ?? 0),
                    (int)($item['in_stock'] ?? 1)
                ]);
            }
            $prodCount = count($json);
        }
    }

    // Seed Starter Products if still empty
    if ($prodCount === 0) {
        $pStmt = $pdo->prepare("
            INSERT INTO products (name, category, subcategory, price, original_price, sizes, colors, description, image_url, badge, rating, reviews_count, is_flash, in_stock)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
        ");

        $starterProducts = [
            ['Royal Dubai Hand-Embroidered Velvet Abaya', 'Fashion', 'Abaya', 8500.00, 11500.00, 'S, M, L, XL, XXL', 'Midnight Black, Royal Emerald, Deep Navy, Burgundy', 'Crafted from premium Korean velvet with intricate metallic gold needlework and stone detailing. Includes matching chiffon Sheila.', 'https://images.unsplash.com/photo-1583391733956-3750e0ff4e8b?w=600', 'Bestseller', 5.0, 86, 1],
            ['Pure Georgette Designer Chudithar / Salwar Suit', 'Fashion', 'Chudithar', 6900.00, 8500.00, 'S, M, L, XL', 'Rose Gold, Peacock Blue, Lavender, Ruby Red', 'Heavy embroidery zari thread work on pure georgette kurti with santoon inner and sequence bordered dupatta.', 'https://images.unsplash.com/photo-1610030469983-98e550d6193c?w=600', 'Trending', 4.9, 54, 1],
            ['Italian Breathable Linen Casual & Office Shirt', 'Fashion', 'Shirts', 3800.00, 4900.00, 'M, L, XL, XXL', 'Crisp White, Pastel Sky, Jet Black, Olive Green', '100% pure organic European linen fabric with mandarin collar, tailored slim fit, and pearlized buttons.', 'https://images.unsplash.com/photo-1602810318383-e386cc2a3ccf?w=600', 'Hot Deal', 4.8, 67, 0],
            ['Elegance Floral Tiered Summer Maxi Dress', 'Fashion', 'Dresses', 4500.00, 5900.00, 'S, M, L, XL', 'Sage Floral, Midnight Rose, Sunshine Coral', 'Ultra-soft lightweight crepe fabric with adjustable waist tie and flowy tiered silhouette for parties and casual wear.', 'https://images.unsplash.com/photo-1572804013309-59a88b7e92f1?w=600', 'Popular', 4.9, 38, 0],
            ['Handcrafted Oxford Italian Formal Leather Shoes', 'Shoes', 'Formal', 7900.00, 10500.00, '40, 41, 42, 43, 44, 45', 'Classic Black, Walnut Tan, Cognac Brown', 'Genuine full-grain calfskin leather, Goodyear-welted construction, memory foam cushioned insole, and non-slip rubber tread.', 'https://images.unsplash.com/photo-1549298916-b41d501d3772?w=600', 'Luxury Choice', 5.0, 112, 0],
            ['TS Urban Streetwear Chunky High-Top Sneakers', 'Shoes', 'Sneakers', 6200.00, 7800.00, '40, 41, 42, 43, 44, 45', 'Triple White, Shadow Black/Gold, Ice Grey', 'Breathable mesh and vegan leather upper with responsive air-cushioned midsole and high-grip street sole.', 'https://images.unsplash.com/photo-1552346154-21d32810aba3?w=600', 'Streetwear Top', 4.9, 94, 1],
            ['Hand-Stitched Premium Leather Driving Loafers', 'Shoes', 'Loafers', 5400.00, 6800.00, '40, 41, 42, 43, 44', 'Coffee Brown, Navy Suede, Jet Black', 'Slip-on design with horse-bit gold buckle accent, breathable leather lining, and ultra-flexible pebble rubber driving sole.', 'https://images.unsplash.com/photo-1614252369475-531eba835eb1?w=600', 'Comfort Pick', 4.8, 49, 0],
            ['Imperial Royal Amber & Cambodian Oud (100ml EDP)', 'Perfumes', 'Oud', 6800.00, 8500.00, '100ml Eau De Parfum', 'Gold Metallic Bottle', 'Rich, deep intoxicating blend of aged Cambodian agarwood, golden amber, smoky frankincense, and Bulgarian taif rose. 24h longevity.', 'https://images.unsplash.com/photo-1592945403244-b3fbafd7f539?w=600', '24H Lasting', 5.0, 143, 1],
            ['French Velvet Vanilla & Rose Perfume Twin Gift Set', 'Perfumes', 'Combo', 8200.00, 10900.00, '2 x 80ml EDP Set', 'Velvet Presentation Box', 'Set includes 1x Velvet Vanilla Noir (Day) and 1x Midnight Rose Petals (Night). Comes in magnetic embossed luxury gift box.', 'https://images.unsplash.com/photo-1547887537-6158d64c35b3?w=600', 'Combo Deal', 4.9, 76, 0],
            ['24K Gold Luxury Skin Rejuvenation Bridal Glow Kit', 'Perfumes', 'Cosmetics', 9500.00, 12900.00, 'Full 4-Piece Bridal Kit', '24K Gold Serum + Day Cream + Night Elixir + Cleanser', 'Infused with 99.9% real gold flakes, hyaluronic acid, and collagen peptides to restore skin radiance and natural glass glow.', 'https://images.unsplash.com/photo-1598440947619-2c35fc9aa908?w=600', 'Bridal Glow', 5.0, 128, 0]
        ];

        foreach ($starterProducts as $sp) {
            $pStmt->execute($sp);
        }

        // Seed 1 Sample Order
        $oStmt = $pdo->prepare("
            INSERT INTO orders (
                order_code, customer_name, customer_phone1, customer_phone2,
                delivery_address, city_district, product_name, variant_details,
                quantity, subtotal, delivery_fee, total_amount, payment_method,
                order_status, courier_name, tracking_number, source
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $oStmt->execute([
            'TS-1001',
            'Fathima Zeenath',
            '0778901234',
            '0712345678',
            'No. 28/A, Marine Drive, Bambalapitiya',
            'Colombo 04',
            'Royal Dubai Hand-Embroidered Velvet Abaya',
            'Size: L | Color: Midnight Black',
            1,
            8500.00,
            350.00,
            8850.00,
            'COD',
            'CONFIRMED',
            'Koombiyo',
            'KB9283710LK',
            'WEB'
        ]);

        exportCatalogSnapshot($pdo);
    }

    // Restore or Seed Categories
    $catCount = (int)$pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
    $catSnapPath = $dataDir . '/categories_catalog.json';
    if ($catCount === 0 && file_exists($catSnapPath)) {
        $cJson = json_decode(file_get_contents($catSnapPath), true);
        if (is_array($cJson) && count($cJson) > 0) {
            $cStmt = $pdo->prepare("INSERT INTO categories (name, slug, image_url, sort_order, is_active) VALUES (?, ?, ?, ?, ?)");
            foreach ($cJson as $c) {
                $cStmt->execute([
                    $c['name'] ?? 'Category',
                    $c['slug'] ?? strtolower(preg_replace('/[^a-z0-9]+/i', '_', $c['name'] ?? 'cat')),
                    $c['image_url'] ?? '',
                    (int)($c['sort_order'] ?? 0),
                    (int)($c['is_active'] ?? 1)
                ]);
            }
            $catCount = count($cJson);
        }
    }
    if ($catCount === 0) {
        $defaultCats = [
            ['Fashion', 'fashion', 'https://images.unsplash.com/photo-1583391733956-3750e0ff4e8b?w=300', 1],
            ['Shoes', 'shoes', 'https://images.unsplash.com/photo-1549298916-b41d501d3772?w=300', 2],
            ['Perfumes', 'perfumes', 'https://images.unsplash.com/photo-1592945403244-b3fbafd7f539?w=300', 3],
            ['Electronics & Appliances', 'electronics', 'https://images.unsplash.com/photo-1498049794561-7780e7231661?w=300', 4],
            ['Mobile Accessories', 'mobile_accessories', 'https://images.unsplash.com/photo-1511707171634-5f897ff02aa9?w=300', 5],
            ['Health & Beauty', 'health_beauty', 'https://images.unsplash.com/photo-1598440947619-2c35fc9aa908?w=300', 6],
            ['Gifting', 'gifting', 'https://images.unsplash.com/photo-1549465220-1a8b9238cd48?w=300', 7],
            ['Daily Deals', 'daily_deals', 'https://images.unsplash.com/photo-1607082348824-0a96f2a4b9da?w=300', 8]
        ];
        $cStmt = $pdo->prepare("INSERT INTO categories (name, slug, image_url, sort_order, is_active) VALUES (?, ?, ?, ?, 1)");
        foreach ($defaultCats as $dc) {
            $cStmt->execute($dc);
        }
        exportCategoriesSnapshot($pdo);
    }
}

function getSetting(PDO $pdo, string $key, string $default = ''): string {
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return ($val !== false && $val !== null) ? (string)$val : $default;
    } catch (Exception $e) {
        return $default;
    }
}

function setSetting(PDO $pdo, string $key, string $value): void {
    $chk = $pdo->prepare("SELECT COUNT(*) FROM settings WHERE setting_key = ?");
    $chk->execute([$key]);
    if ((int)$chk->fetchColumn() > 0) {
        $stmt = $pdo->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");
        $stmt->execute([$value, $key]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)");
        $stmt->execute([$key, $value]);
    }
}

function exportCatalogSnapshot(PDO $pdo): string {
    $snapshotPath = __DIR__ . '/data/products_catalog.json';
    $products = $pdo->query("SELECT * FROM products ORDER BY id DESC")->fetchAll();
    file_put_contents($snapshotPath, json_encode($products, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    return $snapshotPath;
}

function exportCategoriesSnapshot(PDO $pdo): string {
    $snapshotPath = __DIR__ . '/data/categories_catalog.json';
    $cats = $pdo->query("SELECT * FROM categories ORDER BY sort_order ASC, id ASC")->fetchAll();
    file_put_contents($snapshotPath, json_encode($cats, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    return $snapshotPath;
}

function normalizeSriLankaPhone(string $phone): string {
    $clean = preg_replace('/[^\d]/', '', $phone);
    if (strpos($clean, '0') === 0) {
        return '94' . substr($clean, 1);
    }
    if (strlen($clean) === 9 && strpos($clean, '7') === 0) {
        return '94' . $clean;
    }
    return $clean;
}

function sendWhatsAppMessage(PDO $pdo, string $phone, string $message): bool {
    $cleanPhone = normalizeSriLankaPhone($phone);
    if (!$cleanPhone) return false;

    $configuredUrl = trim(getSetting($pdo, 'whatsapp_api_url', 'https://web-production-b6781.up.railway.app/send-message'));
    $endpoints = array_unique(array_filter([
        $configuredUrl,
        'https://web-production-b6781.up.railway.app/send-message',
        'http://127.0.0.1:3000/send-message'
    ]));

    foreach ($endpoints as $ep) {
        try {
            $ch = curl_init($ep);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
                'phone' => $cleanPhone,
                'message' => $message
            ]));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            $res = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode === 200 && $res) {
                $dec = json_decode($res, true);
                if ($dec && ($dec['success'] ?? false)) {
                    return true;
                }
            }
        } catch (Exception $e) {}
    }
    return false;
}

function syncFileToGitHub(PDO $pdo, string $repoPath, string $localFilePath, string $commitMessage): array {
    $repo = trim(getSetting($pdo, 'github_repo'));
    $branch = trim(getSetting($pdo, 'github_branch', 'main')) ?: 'main';
    $token = trim(getSetting($pdo, 'github_token'));

    if (!$repo || !$token) {
        return ['success' => false, 'error' => 'GitHub Repo or Token not configured'];
    }
    if (!file_exists($localFilePath)) {
        return ['success' => false, 'error' => 'Local file not found: ' . $localFilePath];
    }

    $repoPath = ltrim(str_replace('\\', '/', $repoPath), '/');
    $apiUrl = "https://api.github.com/repos/{$repo}/contents/{$repoPath}";
    $headers = [
        'Authorization: Bearer ' . $token,
        'User-Agent: TS-Shop-SaaS-Sync',
        'Accept: application/vnd.github+json',
        'Content-Type: application/json'
    ];

    // Check existing file SHA if updating
    $sha = null;
    $chGet = curl_init($apiUrl . '?ref=' . urlencode($branch));
    curl_setopt($chGet, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($chGet, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($chGet, CURLOPT_TIMEOUT, 10);
    $getRes = curl_exec($chGet);
    $getCode = curl_getinfo($chGet, CURLINFO_HTTP_CODE);
    curl_close($chGet);

    if ($getCode === 200 && $getRes) {
        $getJson = json_decode($getRes, true);
        if (isset($getJson['sha'])) {
            $sha = $getJson['sha'];
        }
    }

    $payload = [
        'message' => $commitMessage,
        'content' => base64_encode(file_get_contents($localFilePath)),
        'branch' => $branch
    ];
    if ($sha) {
        $payload['sha'] = $sha;
    }

    $chPut = curl_init($apiUrl);
    curl_setopt($chPut, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($chPut, CURLOPT_CUSTOMREQUEST, 'PUT');
    curl_setopt($chPut, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($chPut, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($chPut, CURLOPT_TIMEOUT, 15);
    $putRes = curl_exec($chPut);
    $putCode = curl_getinfo($chPut, CURLINFO_HTTP_CODE);
    curl_close($chPut);

    if ($putCode >= 200 && $putCode < 300) {
        $decoded = json_decode($putRes, true);
        return [
            'success' => true,
            'commit' => $decoded['commit']['sha'] ?? null,
            'path' => $repoPath
        ];
    }

    $errData = json_decode($putRes ?: '{}', true);
    return [
        'success' => false,
        'error' => $errData['message'] ?? "GitHub API HTTP {$putCode}"
    ];
}
