<?php
/**
 * ============================================================================
 * Senja Resto & Café - Live Order Status Endpoint (Token-Protected)
 * GET backend-php/order-status.php?ref=SNJ-...&token=...
 * ============================================================================
 * Mengembalikan status pesanan, ongkos kirim, total pembayaran akhir,
 * informasi rekening, dan status verifikasi pembayaran terbaru dari database.
 * Header anti-cache dipaksa agar pelanggan selalu melihat data terbaru.
 * ============================================================================
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method tidak diizinkan.']);
    exit;
}

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/db.php';

$orderRef = trim((string)($_GET['ref'] ?? ''));
$token = trim((string)($_GET['token'] ?? ''));

if ($orderRef === '' || strlen($token) < 16) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Referensi atau token pesanan tidak valid.']);
    exit;
}

try {
    $config = senja_get_config();
    $pdo = senja_db_connect($config);
    $order = senja_order_find_by_ref_and_token($pdo, $orderRef, $token);

    if (!$order) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan atau tautan tidak valid.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'order'   => senja_build_public_order_payload($order, $config)
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal membaca status pesanan dari server.']);
}
