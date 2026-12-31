<?php
/**
 * ============================================================================
 * Template Konfigurasi Email, Database & Admin (Rumahweb cPanel)
 * ============================================================================
 * 1. Salin file ini menjadi `config.local.php` di folder `backend-php/`.
 * 2. Isi password SMTP email dan hash password Admin di bawah ini.
 * 3. JANGAN pernah commit `config.local.php` ke Git publik.
 * 4. Folder `backend-php/` sudah diproteksi oleh `.htaccess`.
 *
 * Cara membuat `password_hash` untuk Login Admin (jalankan sekali di Terminal/PHP):
 *   php -r "echo password_hash('PasswordAdminKuatAnda', PASSWORD_DEFAULT);"
 * ============================================================================
 */

return [
    // URL utama website (digunakan untuk tombol "BUKA DETAIL PESANAN DI ADMIN" di email)
    'site_url'     => 'https://senja-resto.my.id',

    // Ubah menjadi true setelah akun email & password SMTP sudah diisi
    'email_active' => false,

    // Gunakan 'smtp' (DIREKOMENDASIKAN untuk Rumahweb agar autentikasi SPF/DKIM & CC optimal)
    'transport'    => 'smtp',

    // Email Admin utama (To) dan tembusan (CC)
    'admin_email'  => 'admin@senja-resto.my.id',
    'cc_email'     => 'admin@khania-studio.com',

    // Alamat pengirim (HARUS sama dengan akun email SMTP aktif di domain senja-resto.my.id)
    'mail_from'    => 'Senja Resto & Cafe <admin@senja-resto.my.id>',

    // Pengaturan SMTP cPanel Rumahweb (cek detail di cPanel -> Email Accounts -> Connect Devices)
    'smtp' => [
        'host'       => 'mail.senja-resto.my.id',
        'port'       => 465,         // 465 untuk 'ssl', atau 587 untuk 'tls'
        'encryption' => 'ssl',       // 'ssl' atau 'tls'
        'username'   => 'admin@senja-resto.my.id',
        'password'   => 'ISI_PASSWORD_EMAIL_CPANEL_DI_SINI',
        'timeout'    => 15
    ],

    // Konfigurasi Database Pesanan
    // Default 'sqlite' langsung aktif tanpa perlu buat database MySQL di cPanel.
    // Jika ingin memakai MySQL cPanel, ubah 'driver' => 'mysql', jalankan schema-mysql.sql, lalu isi kredensial MySQL.
    'db' => [
        'driver'         => 'sqlite',
        'sqlite_path'    => __DIR__ . '/storage/orders.sqlite',
        'mysql_host'     => 'localhost',
        'mysql_port'     => 3306,
        'mysql_database' => '',
        'mysql_username' => '',
        'mysql_password' => ''
    ],

    // Kredensial Login Dashboard Admin (/admin/)
    // WAJIB isi password_hash (bcrypt/argon2) sebelum menggunakan Dashboard Admin!
    'admin' => [
        'username'      => 'admin',
        'password_hash' => 'ISI_DENGAN_HASIL_PASSWORD_HASH_BCRYPT'
    ],

    // Informasi Rekening Pembayaran Manual (ditampilkan di halaman checkout & email pembeli)
    'payment' => [
        'bank_accounts' => [
            [
                'bank_name'      => 'Bank BCA',
                'account_number' => '1234567890',
                'account_holder' => 'Senja Resto & Café'
            ]
        ],
        'instructions'      => 'Silakan transfer sesuai nominal Total Pembayaran ke rekening resmi di atas, lalu unggah foto/screenshot bukti transfer pada halaman pesanan Anda.',
        'max_proof_size_mb' => 5
    ],

    // Koordinat, Aturan Delivery & Instruksi Pembayaran (untuk email konfirmasi pembeli)
    'restaurant_name'            => 'Senja Resto & Café',
    'restaurant_address'         => 'Jl. Wibawa Mukti II No.4, RT.001/RW.5, Jatiasih, Kec. Jatiasih, Kota Bekasi, Jawa Barat 17423',
    'restaurant_hours'           => 'Senin - Minggu: 08:00 - 23:00 WIB',
    'restaurant_whatsapp'        => '0852-8693-9234',
    'restaurant_lat'             => -6.29189,
    'restaurant_lng'             => 106.95743,
    'delivery_radius_km'         => 3.0,
    'delivery_fee_within_radius' => 30000,
    'payment_instructions'       => 'Pembayaran dapat dilakukan melalui transfer bank / QRIS sesuai konfirmasi resmi Admin Senja Resto & Café atau tunai saat pesanan diterima.'
];
