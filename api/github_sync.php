<?php
// api/github_sync.php - Push Catalog Snapshot & Uploaded Photos to GitHub (Triggers Railway Auto-Deploy)
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config.php';

$isAdmin = !empty($_SESSION['ts_admin_logged_in']);
$apiKey = $_SERVER['HTTP_X_API_KEY'] ?? ($_GET['api_key'] ?? '');
$validKey = getSetting($pdo, 'extension_api_key');

if (!$isAdmin && (!$apiKey || $apiKey !== $validKey)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$snapshotPath = exportCatalogSnapshot($pdo);
$catSnapshotPath = exportCategoriesSnapshot($pdo);

$catalogResult = syncFileToGitHub(
    $pdo,
    'data/products_catalog.json',
    $snapshotPath,
    'TS Shop Admin: Sync product catalog (' . date('Y-m-d H:i:s') . ')'
);
$catResult = syncFileToGitHub(
    $pdo,
    'data/categories_catalog.json',
    $catSnapshotPath,
    'TS Shop Admin: Sync categories (' . date('Y-m-d H:i:s') . ')'
);

$syncedFiles = [];
if ($catalogResult['success']) {
    $syncedFiles[] = 'data/products_catalog.json';
}
if ($catResult['success']) {
    $syncedFiles[] = 'data/categories_catalog.json';
}

// Optionally sync local uploaded images if ?sync_images=1
$imageErrors = [];
if (!empty($_GET['sync_images']) || !empty($_POST['sync_images'])) {
    $imgDir = __DIR__ . '/../uploads/products';
    if (is_dir($imgDir)) {
        $files = glob($imgDir . '/*.{jpg,jpeg,png,webp,gif}', GLOB_BRACE);
        foreach ($files as $file) {
            $base = basename($file);
            $res = syncFileToGitHub($pdo, 'uploads/products/' . $base, $file, 'TS Shop Admin: Sync product photo ' . $base);
            if ($res['success']) {
                $syncedFiles[] = 'uploads/products/' . $base;
            } else {
                $imageErrors[] = $base . ': ' . ($res['error'] ?? 'failed');
            }
        }
    }
}

echo json_encode([
    'success' => $catalogResult['success'],
    'message' => $catalogResult['success']
        ? 'Synced to GitHub! Railway will automatically redeploy with latest products & photos.'
        : ($catalogResult['error'] ?? 'GitHub sync failed'),
    'synced_files' => $syncedFiles,
    'image_errors' => $imageErrors,
    'commit' => $catalogResult['commit'] ?? null
]);
