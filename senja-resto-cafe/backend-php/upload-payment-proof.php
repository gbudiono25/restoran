<?php
/**
 * ============================================================================
 * Senja Resto & Café - Upload Bukti Transfer Pelanggan (Token-Protected)
 * POST multipart/form-data: order_ref, access_token, payment_proof
 * ============================================================================
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method tidak diizinkan. Gunakan POST.']);
    exit;
}

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer-service.php';

$config = senja_get_config();
$orderRef = trim((string)($_POST['order_ref'] ?? ''));
$token = trim((string)($_POST['access_token'] ?? ''));

if ($orderRef === '' || strlen($token) < 16) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Referensi atau token pesanan tidak valid.']);
    exit;
}

try {
    $pdo = senja_db_connect($config);
    $order = senja_order_find_by_ref_and_token($pdo, $orderRef, $token);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal mengakses database pesanan.']);
    exit;
}

if (!$order) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Pesanan tidak ditemukan atau token akses tidak cocok.']);
    exit;
}

if ((string)$order['shipping_status'] === 'pending_confirmation') {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'Ongkos kirim belum dikonfirmasi oleh Admin. Mohon tunggu hingga total pembayaran final tersedia.']);
    exit;
}

if ((string)($order['payment_status'] ?? '') === 'verified') {
    http_response_code(409);
    echo json_encode(['success' => false, 'message' => 'Pembayaran untuk pesanan ini sudah terverifikasi.']);
    exit;
}

if (empty($_FILES['payment_proof']) || !is_array($_FILES['payment_proof'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Silakan pilih file bukti transfer terlebih dahulu.']);
    exit;
}

$file = $_FILES['payment_proof'];
$uploadErr = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
if ($uploadErr !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Gagal mengunggah file bukti transfer. Pastikan ukuran file sesuai batas maksimal.']);
    exit;
}

$maxMb = (int)($config['payment']['max_proof_size_mb'] ?? 5);
$maxBytes = $maxMb * 1024 * 1024;
$fileSize = (int)($file['size'] ?? 0);
if ($fileSize <= 0 || $fileSize > $maxBytes) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Ukuran file bukti transfer maksimal ' . $maxMb . ' MB.']);
    exit;
}

$tmpPath = (string)($file['tmp_name'] ?? '');
if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'File unggahan tidak valid.']);
    exit;
}

// Validasi MIME type aktual (bukan sekadar ekstensi file)
$allowedMimes = [
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'image/webp'      => 'webp',
    'application/pdf' => 'pdf'
];

$detectedMime = '';
if (function_exists('finfo_open')) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo) {
        $detectedMime = (string)finfo_file($finfo, $tmpPath);
        finfo_close($finfo);
    }
}
if ($detectedMime === '' && function_exists('mime_content_type')) {
    $detectedMime = (string)mime_content_type($tmpPath);
}

if (!isset($allowedMimes[$detectedMime])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Format file tidak didukung. Gunakan JPG, PNG, WEBP, atau PDF.']);
    exit;
}

$ext = $allowedMimes[$detectedMime];
$safeRefPart = preg_replace('/[^a-zA-Z0-9_-]/', '', $orderRef);
$newFilename = $safeRefPart . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
$proofsDir = senja_ensure_proofs_dir();
$destPath = $proofsDir . '/' . $newFilename;

if (!@move_uploaded_file($tmpPath, $destPath)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server gagal menyimpan file bukti transfer. Periksa izin tulis folder storage/proofs.']);
    exit;
}

try {
    $updatedOrder = senja_order_record_payment_proof($pdo, $orderRef, $newFilename, $detectedMime);
} catch (Throwable $e) {
    @unlink($destPath);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal mencatat bukti transfer di database.']);
    exit;
}

// Kirim notifikasi email ke Admin bahwa bukti pembayaran sudah diunggah
$mailRes = senja_send_and_log_admin_payment_proof_email($pdo, $config, $updatedOrder);
$updatedOrder = senja_order_find_by_ref($pdo, $orderRef);

echo json_encode([
    'success'   => true,
    'emailSent' => !empty($mailRes['success']),
    'message'   => !empty($mailRes['success'])
        ? 'Bukti pembayaran berhasil dikirim dan notifikasi telah diteruskan ke Admin untuk verifikasi.'
        : 'Bukti pembayaran berhasil tersimpan di sistem dan sedang menunggu verifikasi Admin.',
    'order'     => senja_build_public_order_payload($updatedOrder, $config)
]);
