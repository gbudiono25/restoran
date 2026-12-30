<?php
/**
 * ============================================================================
 * Senja Resto & Café - Endpoint Pemesanan: Simpan Database + Kirim Email Admin
 * ============================================================================
 * Alur Transaksi:
 * 1. Validasi data pelanggan, keranjang, harga produk, & jarak delivery di server.
 * 2. Cek idempotency key / orderRef agar retry TIDAK pernah membuat pesanan ganda.
 * 3. Simpan pesanan & item ke database (SQLite default / MySQL via PDO).
 * 4. Kirim email notifikasi ke Admin (To: admin@senja-resto.my.id, CC: admin@khania-studio.com)
 *    lengkap dengan tombol "BUKA DETAIL PESANAN DI ADMIN".
 * 5. Jika email gagal, pesanan TETAP tersimpan di database, error dicatat ke log
 *    (tanpa kredensial), dan respons secara jujur melaporkan kegagalan email.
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

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer-service.php';

$config = senja_get_config();
$catalog = senja_get_catalog();
$orderTypeLabels = senja_order_type_labels();

$rawBody = file_get_contents('php://input');
$data = json_decode($rawBody ?: '', true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Format data pesanan tidak valid.'
    ]);
    exit;
}

$customer = is_array($data['customer'] ?? null) ? $data['customer'] : [];
$name = senja_clean_single_line($customer['name'] ?? '', 120);
$whatsapp = senja_clean_single_line($customer['whatsapp'] ?? '', 30);
$customerEmail = senja_clean_single_line($customer['email'] ?? '', 160);
$phoneDigits = preg_replace('/[^0-9]/', '', $whatsapp);
$orderType = (string)($customer['orderType'] ?? '');
$address = mb_substr(trim((string)($customer['address'] ?? '')), 0, 500);
$notes = mb_substr(trim((string)($customer['notes'] ?? '')), 0, 500);
$orderRef = senja_clean_single_line($data['orderRef'] ?? ('SNJ-' . date('Ymd-His')), 40);
$idempotencyKey = senja_clean_single_line($data['idempotencyKey'] ?? '', 80);

if (mb_strlen($name) < 2) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nama pelanggan wajib diisi minimal 2 karakter.']);
    exit;
}

if (strlen((string)$phoneDigits) < 9 || strlen((string)$phoneDigits) > 15) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Nomor WhatsApp pelanggan tidak valid (9–15 digit angka).']);
    exit;
}

if ($customerEmail !== '' && !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Format alamat email pelanggan tidak valid.']);
    exit;
}

if (!isset($orderTypeLabels[$orderType])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Jenis pesanan tidak valid.']);
    exit;
}

if ($orderType === 'delivery' && mb_strlen($address) < 5) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Alamat pengiriman wajib diisi lengkap untuk Delivery.']);
    exit;
}

$itemsInput = $data['items'] ?? null;
if (!is_array($itemsInput) || count($itemsInput) === 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Keranjang tidak boleh kosong.']);
    exit;
}

$verifiedItems = [];
$itemsSubtotal = 0;

foreach ($itemsInput as $rawItem) {
    $id = is_array($rawItem) && isset($rawItem['id']) ? (string)$rawItem['id'] : '';
    if (!isset($catalog[$id])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Terdapat produk yang tidak dikenali dalam pesanan.']);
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
    $itemsSubtotal += $subtotal;

    $verifiedItems[] = [
        'id'        => $id,
        'name'      => $catalog[$id]['name'],
        'qty'       => $qty,
        'unitPrice' => $unitPrice,
        'subtotal'  => $subtotal
    ];
}

// Verifikasi Jarak & Aturan Ongkos Kirim di Sisi Server
$deliveryRadiusKm = (float)$config['delivery_radius_km'];
$deliveryFeeWithin = (int)$config['delivery_fee_within_radius'];
$shippingStatus = 'not_applicable';
$shippingFee = 0;
$shippingLabel = 'Rp 0';
$shippingNote = '';
$verifiedDistanceKm = null;
$destLat = null;
$destLng = null;

if ($orderType === 'delivery') {
    $deliveryInput = is_array($data['delivery'] ?? null) ? $data['delivery'] : [];
    $rawLat = $deliveryInput['latitude'] ?? null;
    $rawLng = $deliveryInput['longitude'] ?? null;

    if (is_numeric($rawLat) && is_numeric($rawLng)) {
        $latFloat = (float)$rawLat;
        $lngFloat = (float)$rawLng;

        if ($latFloat >= -90.0 && $latFloat <= 90.0 && $lngFloat >= -180.0 && $lngFloat <= 180.0) {
            $destLat = $latFloat;
            $destLng = $lngFloat;
            $haversineKm = senja_haversine_km(
                (float)$config['restaurant_lat'],
                (float)$config['restaurant_lng'],
                $destLat,
                $destLng
            );

            $clientDist = $deliveryInput['distanceKm'] ?? null;
            if (is_numeric($clientDist) && (float)$clientDist >= ($haversineKm * 0.90) && (float)$clientDist <= ($haversineKm * 2.50 + 0.50)) {
                $verifiedDistanceKm = round((float)$clientDist, 2);
            } else {
                $verifiedDistanceKm = $haversineKm;
            }
        }
    }

    if ($verifiedDistanceKm !== null && $verifiedDistanceKm <= $deliveryRadiusKm) {
        $shippingStatus = 'fixed';
        $shippingFee = $deliveryFeeWithin;
        $shippingLabel = senja_format_rupiah($deliveryFeeWithin);
        $shippingNote = 'Jarak pengantaran ' . senja_format_km($verifiedDistanceKm) . ' (<= ' . $deliveryRadiusKm . ' km dari restoran).';
    } else {
        $shippingStatus = 'pending_confirmation';
        $shippingFee = null;
        $shippingLabel = 'Menunggu Konfirmasi Ongkos Kirim';
        $shippingNote = $verifiedDistanceKm !== null
            ? 'Jarak pengantaran ' . senja_format_km($verifiedDistanceKm) . ' (> ' . $deliveryRadiusKm . ' km dari restoran). Ongkos kirim akan dikonfirmasi Admin.'
            : 'Titik lokasi pengantaran belum terverifikasi di peta. Ongkos kirim akan dikonfirmasi Admin setelah alamat diverifikasi.';
    }
}

$grandTotal = ($shippingFee !== null) ? ($itemsSubtotal + $shippingFee) : $itemsSubtotal;
$initialOrderStatus = ($shippingStatus === 'pending_confirmation') ? 'menunggu_konfirmasi_ongkir' : 'menunggu_konfirmasi';

// Simpan ke database terlebih dahulu (dengan pencegahan duplikasi idempotency)
try {
    $pdo = senja_db_connect($config);

    $savedOrder = null;
    if ($idempotencyKey !== '') {
        $savedOrder = senja_order_find_by_idempotency($pdo, $idempotencyKey);
    }
    if (!$savedOrder) {
        $savedOrder = senja_order_find_by_ref($pdo, $orderRef);
    }

    $duplicatePrevented = false;
    if ($savedOrder) {
        $duplicatePrevented = true;
    } else {
        $savedOrder = senja_order_create($pdo, [
            'order_ref'         => $orderRef,
            'idempotency_key'   => $idempotencyKey,
            'customer_name'     => $name,
            'customer_whatsapp' => $whatsapp,
            'customer_email'    => $customerEmail,
            'order_type'        => $orderType,
            'delivery_address'  => $orderType === 'delivery' ? $address : '',
            'delivery_lat'      => $destLat,
            'delivery_lng'      => $destLng,
            'distance_km'       => $verifiedDistanceKm,
            'notes'             => $notes,
            'items_subtotal'    => $itemsSubtotal,
            'shipping_status'   => $shippingStatus,
            'shipping_fee'      => $shippingFee,
            'grand_total'       => $grandTotal,
            'order_status'      => $initialOrderStatus
        ], $verifiedItems);
    }
} catch (Throwable $dbErr) {
    senja_log_email_event($orderRef, 'system', 'db_error', 'Database error: ' . $dbErr->getMessage(), $config);
    http_response_code(500);
    echo json_encode([
        'success'    => false,
        'orderSaved' => false,
        'message'    => 'Sistem gagal menyimpan data pesanan sementara waktu. Silakan coba beberapa saat lagi.'
    ]);
    exit;
}

// Bangun data ringkasan pesanan dari record database tersimpan
$savedShippingStatus = (string)$savedOrder['shipping_status'];
$savedShippingFee = $savedOrder['shipping_fee'] !== null ? (int)$savedOrder['shipping_fee'] : null;
$savedShippingLabel = ($savedShippingStatus === 'pending_confirmation')
    ? 'Menunggu Konfirmasi Ongkos Kirim'
    : ($savedShippingFee !== null ? senja_format_rupiah($savedShippingFee) : 'Rp 0');

$orderSummaryPayload = [
    'orderRef'       => (string)$savedOrder['order_ref'],
    'timestamp'      => date('d M Y, H:i', strtotime((string)$savedOrder['created_at'])) . ' WIB',
    'itemsSubtotal'  => (int)$savedOrder['items_subtotal'],
    'shippingStatus' => $savedShippingStatus,
    'shippingFee'    => $savedShippingFee,
    'shippingLabel'  => $savedShippingLabel,
    'shippingNote'   => $shippingNote,
    'distanceKm'     => $savedOrder['distance_km'] !== null ? (float)$savedOrder['distance_km'] : null,
    'grandTotal'     => (int)$savedOrder['grand_total'],
    'orderStatus'    => (string)$savedOrder['order_status']
];

// Jika pesanan idempoten sebelumnya sudah sukses kirim email, jangan kirim ulang
if ($duplicatePrevented && ($savedOrder['admin_email_status'] ?? '') === 'sent') {
    http_response_code(200);
    echo json_encode([
        'success'            => true,
        'orderSaved'         => true,
        'emailSent'          => true,
        'duplicatePrevented' => true,
        'message'            => 'Pesanan Anda sudah tercatat dan berhasil dikirim melalui email ke Admin.',
        'order'              => $orderSummaryPayload
    ]);
    exit;
}

// Kirim notifikasi email ke Admin & catat hasilnya di database + log
$emailResult = senja_send_and_log_admin_email($pdo, $config, $savedOrder);

if (!empty($emailResult['success'])) {
    http_response_code(200);
    echo json_encode([
        'success'    => true,
        'orderSaved' => true,
        'emailSent'  => true,
        'message'    => 'Pesanan berhasil disimpan dan dikirim melalui email ke Admin Senja Resto & Café.',
        'order'      => $orderSummaryPayload
    ]);
    exit;
}

// Pesanan TETAP tersimpan di database, tetapi respons secara jujur melaporkan kegagalan email
$httpStatus = empty($emailResult['configured']) ? 503 : 502;
http_response_code($httpStatus);
echo json_encode([
    'success'    => false,
    'configured' => !empty($emailResult['configured']),
    'orderSaved' => true,
    'emailSent'  => false,
    'orderRef'   => (string)$savedOrder['order_ref'],
    'message'    => 'Pesanan Anda telah tercatat di sistem dengan nomor referensi ' . $savedOrder['order_ref'] . ', namun pengiriman notifikasi email ke Admin gagal diproses. Anda dapat menekan Kirim Pesanan lagi untuk mencoba ulang (tidak akan membuat pesanan ganda) atau hubungi Admin dengan menyebutkan nomor referensi tersebut.',
    'order'      => $orderSummaryPayload
]);
