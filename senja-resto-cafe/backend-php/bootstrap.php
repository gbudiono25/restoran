<?php
/**
 * ============================================================================
 * Senja Resto & Café - Shared Backend Bootstrap & Utilities
 * ============================================================================
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

if (!function_exists('senja_get_config')) {
    function senja_get_config(): array {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $config = [
            'site_url'                   => getenv('SENJA_SITE_URL') ?: 'https://senja-resto.my.id',
            'email_active'               => filter_var(getenv('SENJA_EMAIL_ACTIVE') ?: 'false', FILTER_VALIDATE_BOOLEAN),
            'transport'                  => getenv('SENJA_MAIL_TRANSPORT') ?: 'smtp',
            'admin_email'                => getenv('SENJA_ADMIN_EMAIL') ?: 'admin@senja-resto.my.id',
            'cc_email'                   => getenv('SENJA_CC_EMAIL') ?: 'admin@khania-studio.com',
            'mail_from'                  => getenv('SENJA_MAIL_FROM') ?: '',
            'smtp' => [
                'host'              => getenv('SENJA_SMTP_HOST') ?: 'mail.senja-resto.my.id',
                'port'              => (int)(getenv('SENJA_SMTP_PORT') ?: 465),
                'encryption'        => getenv('SENJA_SMTP_ENCRYPTION') ?: 'ssl',
                'username'          => getenv('SENJA_SMTP_USERNAME') ?: '',
                'password'          => getenv('SENJA_SMTP_PASSWORD') ?: '',
                'timeout'           => 15,
                'verify_peer'       => true,
                'verify_peer_name'  => true,
                'allow_self_signed' => false
            ],
            'db' => [
                'driver'         => getenv('SENJA_DB_DRIVER') ?: 'sqlite',
                'sqlite_path'    => __DIR__ . '/storage/orders.sqlite',
                'mysql_host'     => getenv('SENJA_MYSQL_HOST') ?: 'localhost',
                'mysql_port'     => (int)(getenv('SENJA_MYSQL_PORT') ?: 3306),
                'mysql_database' => getenv('SENJA_MYSQL_DATABASE') ?: '',
                'mysql_username' => getenv('SENJA_MYSQL_USERNAME') ?: '',
                'mysql_password' => getenv('SENJA_MYSQL_PASSWORD') ?: ''
            ],
            'admin' => [
                'username'      => getenv('SENJA_ADMIN_USER') ?: 'admin',
                'password_hash' => getenv('SENJA_ADMIN_PASS_HASH') ?: ''
            ],
            // Informasi rekening transfer manual pemilik restoran (mudah diubah di config.local.php)
            'payment' => [
                'bank_accounts' => [
                    [
                        'bank_name'      => 'Bank BCA',
                        'account_number' => '1234567890',
                        'account_holder' => 'Senja Resto & Café (Demo Khania Studio)'
                    ]
                ],
                'instructions'      => 'Lakukan transfer sesuai nominal Total Pembayaran ke rekening resmi di atas, lalu unggah foto/screenshot bukti transfer pada halaman pesanan Anda agar Admin dapat memverifikasi pembayaran.',
                'max_proof_size_mb' => 5
            ],
            'restaurant_name'            => 'Senja Resto & Café',
            'restaurant_address'         => 'Jl. Wibawa Mukti II No.4, RT.001/RW.5, Jatiasih, Kec. Jatiasih, Kota Bekasi, Jawa Barat 17423',
            'restaurant_hours'           => 'Senin - Minggu: 08:00 - 23:00 WIB',
            'restaurant_whatsapp'        => '0852-8693-9234',
            'restaurant_lat'             => -6.29189,
            'restaurant_lng'             => 106.95743,
            'delivery_radius_km'         => 3.0,
            'delivery_fee_within_radius' => 30000,
            'payment_instructions'       => 'Lakukan transfer sesuai nominal Total Pembayaran ke rekening resmi Senja Resto & Café, lalu unggah bukti transfer melalui tautan halaman pesanan Anda.'
        ];

        $localConfigFile = __DIR__ . '/config.local.php';
        if (is_file($localConfigFile)) {
            $loaded = require $localConfigFile;
            if (is_array($loaded)) {
                foreach (['smtp', 'db', 'admin', 'payment'] as $nestedKey) {
                    if (isset($loaded[$nestedKey]) && is_array($loaded[$nestedKey])) {
                        $config[$nestedKey] = array_merge($config[$nestedKey], $loaded[$nestedKey]);
                        unset($loaded[$nestedKey]);
                    }
                }
                $config = array_merge($config, $loaded);
            }
        }

        // Sinkronkan teks instruksi pembayaran bila diset di level atas
        if (!empty($config['payment']['instructions'])) {
            $config['payment_instructions'] = (string)$config['payment']['instructions'];
        }

        $cached = $config;
        return $cached;
    }
}

if (!function_exists('senja_get_catalog')) {
    function senja_get_catalog(): array {
        return [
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
    }
}

if (!function_exists('senja_order_type_labels')) {
    function senja_order_type_labels(): array {
        return [
            'dine_in'  => 'Makan di Tempat (Dine-In)',
            'takeaway' => 'Ambil Sendiri (Takeaway)',
            'delivery' => 'Delivery (Antar ke Alamat)'
        ];
    }
}

if (!function_exists('senja_order_status_labels')) {
    function senja_order_status_labels(): array {
        return [
            'menunggu_konfirmasi_ongkir'     => 'Menunggu Konfirmasi Ongkos Kirim',
            'menunggu_pembayaran'            => 'Menunggu Pembayaran',
            'menunggu_verifikasi_pembayaran' => 'Menunggu Verifikasi Pembayaran',
            'dikonfirmasi'                   => 'Pembayaran Terverifikasi / Dikonfirmasi',
            'diproses'                       => 'Sedang Diproses',
            'selesai'                        => 'Selesai',
            'dibatalkan'                     => 'Dibatalkan',
            // Kompatibilitas mundur untuk pesanan lama di database
            'menunggu_konfirmasi'            => 'Menunggu Pembayaran / Konfirmasi'
        ];
    }
}

if (!function_exists('senja_shipping_status_labels')) {
    function senja_shipping_status_labels(): array {
        return [
            'not_applicable'       => 'Tidak Diperlukan (Rp 0)',
            'fixed'                => 'Terkonfirmasi (Tarif Tetap <= 3 km)',
            'pending_confirmation' => 'Menunggu Konfirmasi Ongkos Kirim',
            'confirmed'            => 'Terkonfirmasi'
        ];
    }
}

if (!function_exists('senja_payment_status_labels')) {
    function senja_payment_status_labels(): array {
        return [
            'waiting_shipping_confirmation' => 'Menunggu Konfirmasi Ongkos Kirim',
            'unpaid'                        => 'Menunggu Pembayaran',
            'waiting_verification'          => 'Menunggu Verifikasi Pembayaran',
            'verified'                      => 'Pembayaran Terverifikasi',
            'rejected'                      => 'Bukti Pembayaran Ditolak'
        ];
    }
}

if (!function_exists('senja_format_rupiah')) {
    function senja_format_rupiah(int $amount): string {
        return 'Rp ' . number_format($amount, 0, ',', '.');
    }
}

if (!function_exists('senja_format_km')) {
    function senja_format_km(?float $km): string {
        if ($km === null) {
            return 'Belum diverifikasi di peta';
        }
        return number_format($km, 2, ',', '.') . ' km';
    }
}

if (!function_exists('senja_clean_single_line')) {
    function senja_clean_single_line($val, int $maxLen = 200): string {
        $str = preg_replace('/[\r\n]+/', ' ', (string)$val);
        return mb_substr(trim((string)$str), 0, $maxLen);
    }
}

if (!function_exists('senja_escape_html')) {
    function senja_escape_html(string $value): string {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('senja_haversine_km')) {
    function senja_haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float {
        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return round($earthRadius * $c, 2);
    }
}

if (!function_exists('senja_ensure_storage_dir')) {
    function senja_ensure_storage_dir(): string {
        $storageDir = __DIR__ . '/storage';
        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0750, true);
        }
        $htaccessPath = $storageDir . '/.htaccess';
        if (!is_file($htaccessPath)) {
            $rules = "Options -Indexes\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n";
            @file_put_contents($htaccessPath, $rules);
        }
        return $storageDir;
    }
}

if (!function_exists('senja_ensure_proofs_dir')) {
    function senja_ensure_proofs_dir(): string {
        $storageDir = senja_ensure_storage_dir();
        $proofsDir = $storageDir . '/proofs';
        if (!is_dir($proofsDir)) {
            @mkdir($proofsDir, 0750, true);
        }
        $htaccessPath = $proofsDir . '/.htaccess';
        if (!is_file($htaccessPath)) {
            $rules = "Options -Indexes\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n";
            @file_put_contents($htaccessPath, $rules);
        }
        return $proofsDir;
    }
}

if (!function_exists('senja_sanitize_error_for_log')) {
    function senja_sanitize_error_for_log(string $error, array $config = []): string {
        $cleaned = preg_replace('/[\r\n]+/', ' ', trim($error));
        $cleaned = (string)$cleaned;

        $secrets = [
            (string)($config['smtp']['password'] ?? ''),
            (string)($config['db']['mysql_password'] ?? ''),
            (string)($config['admin']['password_hash'] ?? '')
        ];
        foreach ($secrets as $secret) {
            if ($secret !== '' && strlen($secret) >= 3) {
                $cleaned = str_replace($secret, '[REDACTED]', $cleaned);
            }
        }
        return mb_substr($cleaned, 0, 500);
    }
}

if (!function_exists('senja_log_email_event')) {
    function senja_log_email_event(string $orderRef, string $recipientType, string $status, string $message, array $config = []): void {
        $storageDir = senja_ensure_storage_dir();
        $logFile = $storageDir . '/email-events.log';
        $safeMsg = senja_sanitize_error_for_log($message, $config);
        $line = sprintf(
            "[%s] ref=%s type=%s status=%s detail=%s\n",
            date('Y-m-d H:i:s'),
            senja_clean_single_line($orderRef, 40),
            senja_clean_single_line($recipientType, 20),
            senja_clean_single_line($status, 20),
            $safeMsg
        );
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
    }
}

if (!function_exists('senja_build_public_order_payload')) {
    function senja_build_public_order_payload(array $order, array $config): array {
        $typeLabels = senja_order_type_labels();
        $orderStatusLabels = senja_order_status_labels();
        $shippingStatusLabels = senja_shipping_status_labels();
        $paymentStatusLabels = senja_payment_status_labels();

        $shippingStatus = (string)($order['shipping_status'] ?? 'not_applicable');
        $shippingFee = $order['shipping_fee'] !== null ? (int)$order['shipping_fee'] : null;
        $itemsSubtotal = (int)$order['items_subtotal'];
        $grandTotal = ($shippingFee !== null) ? ($itemsSubtotal + $shippingFee) : $itemsSubtotal;

        $paymentStatus = (string)($order['payment_status'] ?? '');
        if ($paymentStatus === '') {
            $paymentStatus = ($shippingStatus === 'pending_confirmation') ? 'waiting_shipping_confirmation' : 'unpaid';
        }

        $shippingLabel = ($shippingStatus === 'pending_confirmation')
            ? 'Menunggu Konfirmasi Ongkos Kirim'
            : ($shippingFee !== null ? senja_format_rupiah($shippingFee) : 'Rp 0');

        $shippingNote = '';
        if ($order['order_type'] === 'delivery') {
            $distStr = senja_format_km($order['distance_km'] !== null ? (float)$order['distance_km'] : null);
            if ($shippingStatus === 'pending_confirmation') {
                $shippingNote = 'Ongkos kirim akan dikonfirmasi oleh Admin setelah data pesanan diterima.';
            } elseif ($shippingStatus === 'confirmed') {
                $shippingNote = 'Ongkos kirim telah dikonfirmasi oleh Admin (' . $shippingLabel . ').';
            } elseif ($shippingStatus === 'fixed') {
                $shippingNote = 'Jarak pengantaran ' . $distStr . ' (<= ' . (float)($config['delivery_radius_km'] ?? 3) . ' km dari restoran).';
            }
        }

        $canUploadPaymentProof = ($shippingStatus !== 'pending_confirmation')
            && in_array($paymentStatus, ['unpaid', 'rejected'], true)
            && !in_array((string)$order['order_status'], ['dibatalkan', 'selesai'], true);

        $items = [];
        foreach (($order['items'] ?? []) as $it) {
            $items[] = [
                'id'        => (string)$it['product_id'],
                'name'      => (string)$it['product_name'],
                'qty'       => (int)$it['qty'],
                'unitPrice' => (int)$it['unit_price'],
                'subtotal'  => (int)$it['subtotal']
            ];
        }

        return [
            'orderRef'               => (string)$order['order_ref'],
            'accessToken'            => (string)($order['access_token'] ?? ''),
            'timestamp'              => date('d M Y, H:i', strtotime((string)$order['created_at'])) . ' WIB',
            'updatedAt'              => date('d M Y, H:i', strtotime((string)$order['updated_at'])) . ' WIB',
            'customer'               => [
                'name'           => (string)$order['customer_name'],
                'whatsapp'       => (string)$order['customer_whatsapp'],
                'email'          => (string)($order['customer_email'] ?? ''),
                'orderType'      => (string)$order['order_type'],
                'orderTypeLabel' => $typeLabels[$order['order_type']] ?? (string)$order['order_type'],
                'address'        => (string)($order['delivery_address'] ?? ''),
                'notes'          => (string)($order['notes'] ?? '')
            ],
            'items'                  => $items,
            'itemsSubtotal'          => $itemsSubtotal,
            'distanceKm'             => $order['distance_km'] !== null ? (float)$order['distance_km'] : null,
            'shippingStatus'         => $shippingStatus,
            'shippingStatusLabel'    => $shippingStatusLabels[$shippingStatus] ?? $shippingStatus,
            'shippingFee'            => $shippingFee,
            'shippingLabel'          => $shippingLabel,
            'shippingNote'           => $shippingNote,
            'shippingConfirmedAt'    => !empty($order['shipping_confirmed_at'])
                ? date('d M Y, H:i', strtotime((string)$order['shipping_confirmed_at'])) . ' WIB'
                : null,
            'grandTotal'             => $grandTotal,
            'orderStatus'            => (string)$order['order_status'],
            'orderStatusLabel'       => $orderStatusLabels[$order['order_status']] ?? (string)$order['order_status'],
            'paymentStatus'          => $paymentStatus,
            'paymentStatusLabel'     => $paymentStatusLabels[$paymentStatus] ?? $paymentStatus,
            'paymentProofUploaded'   => !empty($order['payment_proof_filename']),
            'paymentProofUploadedAt' => !empty($order['payment_proof_uploaded_at'])
                ? date('d M Y, H:i', strtotime((string)$order['payment_proof_uploaded_at'])) . ' WIB'
                : null,
            'paymentVerifiedAt'      => !empty($order['payment_verified_at'])
                ? date('d M Y, H:i', strtotime((string)$order['payment_verified_at'])) . ' WIB'
                : null,
            'paymentRejectionReason' => (string)($order['payment_rejection_reason'] ?? ''),
            'canUploadPaymentProof'  => $canUploadPaymentProof,
            'paymentInfo'            => [
                'bankAccounts'   => $config['payment']['bank_accounts'] ?? [],
                'instructions'   => (string)($config['payment']['instructions'] ?? $config['payment_instructions'] ?? ''),
                'maxProofSizeMb' => (int)($config['payment']['max_proof_size_mb'] ?? 5)
            ],
            'restaurantContact'      => [
                'name'     => (string)($config['restaurant_name'] ?? 'Senja Resto & Café'),
                'address'  => (string)($config['restaurant_address'] ?? ''),
                'hours'    => (string)($config['restaurant_hours'] ?? ''),
                'whatsapp' => (string)($config['restaurant_whatsapp'] ?? ''),
                'email'    => (string)($config['admin_email'] ?? 'admin@senja-resto.my.id')
            ]
        ];
    }
}
