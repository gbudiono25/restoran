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
            'transport'                  => getenv('SENJA_MAIL_TRANSPORT') ?: 'smtp', // 'smtp' atau 'mail'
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
                'driver'         => getenv('SENJA_DB_DRIVER') ?: 'sqlite', // 'sqlite' atau 'mysql'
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
            'restaurant_name'            => 'Senja Resto & Café',
            'restaurant_address'         => 'Jl. Wibawa Mukti II No.4, RT.001/RW.5, Jatiasih, Kec. Jatiasih, Kota Bekasi, Jawa Barat 17423',
            'restaurant_hours'           => 'Senin - Minggu: 08:00 - 23:00 WIB',
            'restaurant_whatsapp'        => '0852-8693-9234',
            'restaurant_lat'             => -6.29189,
            'restaurant_lng'             => 106.95743,
            'delivery_radius_km'         => 3.0,
            'delivery_fee_within_radius' => 30000,
            'payment_instructions'       => 'Silakan lakukan pembayaran melalui transfer bank / QRIS sesuai konfirmasi resmi Admin Senja Resto & Café, atau bayar langsung saat pesanan diterima (sesuai kesepakatan dengan Admin).'
        ];

        $localConfigFile = __DIR__ . '/config.local.php';
        if (is_file($localConfigFile)) {
            $loaded = require $localConfigFile;
            if (is_array($loaded)) {
                foreach (['smtp', 'db', 'admin'] as $nestedKey) {
                    if (isset($loaded[$nestedKey]) && is_array($loaded[$nestedKey])) {
                        $config[$nestedKey] = array_merge($config[$nestedKey], $loaded[$nestedKey]);
                        unset($loaded[$nestedKey]);
                    }
                }
                $config = array_merge($config, $loaded);
            }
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
            'menunggu_konfirmasi_ongkir' => 'Menunggu Konfirmasi Ongkos Kirim',
            'menunggu_konfirmasi'        => 'Menunggu Konfirmasi Admin',
            'dikonfirmasi'               => 'Dikonfirmasi',
            'diproses'                   => 'Sedang Diproses',
            'selesai'                    => 'Selesai',
            'dibatalkan'                 => 'Dibatalkan'
        ];
    }
}

if (!function_exists('senja_shipping_status_labels')) {
    function senja_shipping_status_labels(): array {
        return [
            'not_applicable'       => 'Tidak Diperlukan (Rp 0)',
            'fixed'                => 'Tarif Tetap (<= 3 km)',
            'pending_confirmation' => 'Menunggu Konfirmasi Ongkos Kirim',
            'confirmed'            => 'Terkonfirmasi'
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

if (!function_exists('senja_sanitize_error_for_log')) {
    function senja_sanitize_error_for_log(string $error, array $config = []): string {
        $cleaned = preg_replace('/[\r\n]+/', ' ', trim($error));
        $cleaned = (string)$cleaned;

        // Pastikan kredensial sensitif tidak pernah masuk ke file log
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
