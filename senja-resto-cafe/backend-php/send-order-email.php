<?php
/**
 * ============================================================================
 * Senja Resto & Café - Handler PHP Terpisah untuk Tembusan Email Admin
 * ============================================================================
 * PENTING:
 * - File PHP ini TIDAK berjalan di Vercel static/Node deployment standar.
 * - Gunakan file ini apabila website di-hosting pada server yang mendukung PHP
 *   (misal: cPanel, Shared Hosting, VPS Apache/Nginx + PHP-FPM).
 * - Setelah dipasang di hosting PHP, ubah `SENJA_CONFIG.email.endpoint` pada
 *   `js/config.js` menjadi: 'backend-php/send-order-email.php'
 * - Jangan simpan password SMTP langsung di source code frontend.
 * ============================================================================
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Allow: POST, OPTIONS');
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method tidak diizinkan. Gunakan POST.'
    ]);
    exit;
}

// Muat konfigurasi dari Environment Variable atau file config.local.php (jangan di-commit)
$config = [
    'email_active' => filter_var(getenv('SENJA_EMAIL_ACTIVE') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'admin_email'  => getenv('SENJA_ADMIN_EMAIL') ?: 'admin@khania-studio.com',
    'mail_from'    => getenv('SENJA_MAIL_FROM') ?: ''
];

$localConfigFile = __DIR__ . '/config.local.php';
if (is_file($localConfigFile)) {
    $loaded = require $localConfigFile;
    if (is_array($loaded)) {
        $config = array_merge($config, $loaded);
    }
}

$catalog = [
    'sirloin-steak-aus-200g'   => ['name' => 'Sirloin Steak (AUS) 200G', 'price' => 125000],
    'tenderloin-aus-tournedos' => ['name' => 'Tenderloin (AUS) / Tournedos', 'price' => 115000],
    'lasagna-panggang'         => ['name' => 'Lasagna Panggang', 'price' => 28000],
    'beef-teriyaki-set'        => ['name' => 'Beef Teriyaki Set', 'price' => 65000],
    'oxtail-fried-rice'        => ['name' => 'Oxtail Fried Rice', 'price' => 65000],
    'rib-fried-rice'           => ['name' => 'Rib Fried Rice', 'price' => 65000],
    'mille-crepes-vanilla'     => ['name' => 'Mille Crepes Vanilla', 'price' => 25000],
    'pizza-senja'              => ['name' => 'Pizza Senja', 'price' => 47000],
    'kopi-susu-senja'          => ['name' => 'Kopi Susu Senja', 'price' => 26000]
];

$orderTypeLabels = [
    'dine_in'  => 'Makan di Tempat (Dine-In)',
    'takeaway' => 'Ambil Sendiri (Takeaway)',
    'delivery' => 'Delivery (Antar ke Alamat)'
];

function formatRupiah(int $amount): string {
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

function cleanSingleLine($val, int $maxLen = 200): string {
    $str = preg_replace('/[\r\n]+/', ' ', (string)$val);
    return mb_substr(trim((string)$str), 0, $maxLen);
}

$rawBody = file_get_contents('php://input');
$data = json_decode($rawBody ?: '', true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Format JSON pesanan tidak valid.'
    ]);
    exit;
}

$customer = is_array($data['customer'] ?? null) ? $data['customer'] : [];
$name = cleanSingleLine($customer['name'] ?? '', 120);
$whatsapp = cleanSingleLine($customer['whatsapp'] ?? '', 30);
$phoneDigits = preg_replace('/[^0-9]/', '', $whatsapp);
$orderType = (string)($customer['orderType'] ?? '');
$address = mb_substr(trim((string)($customer['address'] ?? '')), 0, 500);
$notes = mb_substr(trim((string)($customer['notes'] ?? '')), 0, 500);
$orderRef = cleanSingleLine($data['orderRef'] ?? 'SNJ-ORDER', 40);
$timestamp = cleanSingleLine($data['timestamp'] ?? date('Y-m-d H:i:s'), 60);

if (mb_strlen($name) < 2) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nama pelanggan wajib diisi.']);
    exit;
}

if (strlen((string)$phoneDigits) < 9 || strlen((string)$phoneDigits) > 15) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nomor WhatsApp pelanggan tidak valid.']);
    exit;
}

if (!isset($orderTypeLabels[$orderType])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Jenis pesanan tidak valid.']);
    exit;
}

if ($orderType === 'delivery' && mb_strlen($address) < 5) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Alamat pengiriman wajib diisi untuk Delivery.']);
    exit;
}

$itemsInput = $data['items'] ?? null;
if (!is_array($itemsInput) || count($itemsInput) === 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Keranjang tidak boleh kosong.']);
    exit;
}

$verifiedItems = [];
$totalAmount = 0;

foreach ($itemsInput as $rawItem) {
    $id = is_array($rawItem) && isset($rawItem['id']) ? (string)$rawItem['id'] : '';
    if (!isset($catalog[$id])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Produk tidak dikenali.']);
        exit;
    }

    $qty = filter_var($rawItem['qty'] ?? 0, FILTER_VALIDATE_INT);
    if ($qty === false || $qty < 1 || $qty > 99) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Jumlah produk harus antara 1 hingga 99.']);
        exit;
    }

    $unitPrice = (int)$catalog[$id]['price'];
    $subtotal = $unitPrice * $qty;
    $totalAmount += $subtotal;

    $verifiedItems[] = [
        'name'      => $catalog[$id]['name'],
        'qty'       => $qty,
        'unitPrice' => $unitPrice,
        'subtotal'  => $subtotal
    ];
}

// Jangan pernah mengklaim email terkirim jika konfigurasi PHP mail belum diaktifkan
if (empty($config['email_active']) || empty($config['mail_from']) || !filter_var($config['admin_email'], FILTER_VALIDATE_EMAIL)) {
    http_response_code(503);
    echo json_encode([
        'success'    => false,
        'configured' => false,
        'message'    => 'Handler email PHP belum diaktifkan. Salin config.example.php menjadi config.local.php dan aktifkan konfigurasi email.'
    ]);
    exit;
}

$itemLines = [];
foreach ($verifiedItems as $idx => $item) {
    $num = $idx + 1;
    $itemLines[] = "{$num}. {$item['name']} ({$item['qty']} x " . formatRupiah($item['unitPrice']) . ") = " . formatRupiah($item['subtotal']);
}

$bodyLines = [
    'PESANAN ONLINE BARU - SENJA RESTO & CAFE',
    'No. Referensi: ' . $orderRef,
    'Waktu: ' . $timestamp,
    '--------------------------------',
    'Nama Pelanggan: ' . $name,
    'Nomor WhatsApp: ' . $whatsapp,
    'Jenis Pesanan: ' . $orderTypeLabels[$orderType]
];

if ($orderType === 'delivery') {
    $bodyLines[] = 'Alamat Pengiriman: ' . $address;
}

$bodyLines[] = 'Catatan: ' . ($notes !== '' ? $notes : '-');
$bodyLines[] = '--------------------------------';
$bodyLines[] = 'DAFTAR PRODUK:';
$bodyLines[] = implode("\n", $itemLines);
$bodyLines[] = '--------------------------------';
$bodyLines[] = 'TOTAL PESANAN: ' . formatRupiah($totalAmount);

$subject = '[Pesanan Baru ' . $orderRef . '] ' . $name . ' - ' . formatRupiah($totalAmount);
$mailBody = implode("\n", $bodyLines);

// Cegah header injection
$safeFrom = cleanSingleLine($config['mail_from'], 150);
$headers = implode("\r\n", [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: ' . $safeFrom,
    'Reply-To: ' . $safeFrom
]);

$sent = @mail($config['admin_email'], $subject, $mailBody, $headers);

if ($sent) {
    http_response_code(200);
    echo json_encode([
        'success'    => true,
        'configured' => true,
        'message'    => 'Tembusan pesanan berhasil dikirim ke email Admin.'
    ]);
    exit;
}

http_response_code(502);
echo json_encode([
    'success'    => false,
    'configured' => true,
    'message'    => 'Server PHP gagal mengirim email. Disarankan menggunakan SMTP/PHPMailer pada hosting Anda.'
]);
