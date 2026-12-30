<?php
/**
 * Salin file ini menjadi `config.local.php` di folder yang sama (`backend-php/`)
 * pada hosting PHP Anda. JANGAN commit `config.local.php` ke Git publik.
 */

return [
    // Ubah menjadi true setelah MAIL_FROM & layanan mail/SMTP di hosting siap
    'email_active' => false,

    // Email Admin penerima tembusan pesanan
    'admin_email'  => 'admin@khania-studio.com',

    // Alamat pengirim sesuai domain hosting Anda (misal: order@senjaresto.com)
    'mail_from'    => 'Senja Resto & Cafe <order@domain-anda.com>'
];
