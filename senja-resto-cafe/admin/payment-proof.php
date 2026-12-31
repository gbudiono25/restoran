<?php
/**
 * ============================================================================
 * Senja Resto & Café - Authenticated Admin Payment Proof Viewer / Downloader
 * GET admin/payment-proof.php?ref=SNJ-...[&download=1]
 * ============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once dirname(__DIR__) . '/backend-php/db.php';

senja_admin_require_login();

$orderRef = trim((string)($_GET['ref'] ?? ''));
if ($orderRef === '') {
    http_response_code(400);
    exit('Referensi pesanan tidak valid.');
}

$config = senja_get_config();
$pdo = senja_db_connect($config);
$order = senja_order_find_by_ref($pdo, $orderRef);

if (!$order || empty($order['payment_proof_filename'])) {
    http_response_code(404);
    exit('Bukti transfer tidak ditemukan.');
}

$safeFilename = basename((string)$order['payment_proof_filename']);
$filePath = dirname(__DIR__) . '/backend-php/storage/proofs/' . $safeFilename;

if (!is_file($filePath) || !is_readable($filePath)) {
    http_response_code(404);
    exit('File bukti transfer tidak tersedia di server.');
}

$allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
$mime = (string)($order['payment_proof_mime'] ?? 'application/octet-stream');
if (!in_array($mime, $allowedMimes, true)) {
    $mime = 'application/octet-stream';
}

$isDownload = !empty($_GET['download']);
$disposition = $isDownload ? 'attachment' : 'inline';

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($filePath));
header('Content-Disposition: ' . $disposition . '; filename="' . $safeFilename . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');

readfile($filePath);
exit;
