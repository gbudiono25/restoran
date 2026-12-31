<?php
/**
 * ============================================================================
 * Senja Resto & Café - Order Email Service (Admin & Buyer Workflow Emails)
 * ============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/smtp-mailer.php';
require_once __DIR__ . '/db.php';

if (!function_exists('senja_dispatch_email')) {
    function senja_dispatch_email(array $config, array $messagePayload): array {
        $mailFrom = trim((string)($config['mail_from'] ?? ''));
        $toEmail = trim((string)($messagePayload['to'] ?? ''));
        $transport = strtolower(trim((string)($config['transport'] ?? 'smtp')));

        if (empty($config['email_active']) || $mailFrom === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return [
                'success'    => false,
                'configured' => false,
                'status'     => 'not_configured',
                'error'      => 'Layanan email server belum diaktifkan di backend-php/config.local.php.'
            ];
        }

        $messagePayload['from'] = $mailFrom;

        if ($transport === 'smtp') {
            if (empty($config['smtp']['username']) || empty($config['smtp']['password'])) {
                return [
                    'success'    => false,
                    'configured' => false,
                    'status'     => 'not_configured',
                    'error'      => 'Kredensial SMTP belum diisi pada backend-php/config.local.php.'
                ];
            }

            $res = senja_send_smtp_mail($config['smtp'], $messagePayload);
            return [
                'success'    => !empty($res['success']),
                'configured' => true,
                'status'     => !empty($res['success']) ? 'sent' : 'failed',
                'error'      => (string)($res['error'] ?? '')
            ];
        }

        $mime = senja_build_mime_payload($messagePayload);
        $mailHeaders = array_filter($mime['headers'], static function (string $h): bool {
            return stripos($h, 'To:') !== 0 && stripos($h, 'Subject:') !== 0;
        });

        $fromAddr = senja_extract_email_address($mailFrom);
        $extraParams = filter_var($fromAddr, FILTER_VALIDATE_EMAIL) ? ('-f' . $fromAddr) : '';
        $ok = $extraParams !== ''
            ? @mail($toEmail, senja_encode_header_utf8((string)$messagePayload['subject']), $mime['body'], implode("\r\n", $mailHeaders), $extraParams)
            : @mail($toEmail, senja_encode_header_utf8((string)$messagePayload['subject']), $mime['body'], implode("\r\n", $mailHeaders));

        return [
            'success'    => (bool)$ok,
            'configured' => true,
            'status'     => $ok ? 'sent' : 'failed',
            'error'      => $ok ? '' : 'Fungsi mail() server gagal mengirim email.'
        ];
    }
}

if (!function_exists('senja_build_customer_order_url')) {
    function senja_build_customer_order_url(array $config, array $order): string {
        $siteUrl = rtrim((string)($config['site_url'] ?? 'https://senja-resto.my.id'), '/');
        $url = $siteUrl . '/checkout.html?ref=' . rawurlencode((string)$order['order_ref']);
        if (!empty($order['access_token'])) {
            $url .= '&token=' . rawurlencode((string)$order['access_token']);
        }
        return $url;
    }
}

if (!function_exists('senja_build_bank_accounts_blocks')) {
    function senja_build_bank_accounts_blocks(array $config): array {
        $accounts = $config['payment']['bank_accounts'] ?? [];
        if (!is_array($accounts) || count($accounts) === 0) {
            return ['text' => '-', 'html' => ''];
        }
        $textLines = [];
        $htmlItems = [];
        foreach ($accounts as $acc) {
            $bank = (string)($acc['bank_name'] ?? '');
            $num = (string)($acc['account_number'] ?? '');
            $holder = (string)($acc['account_holder'] ?? '');
            $textLines[] = "- {$bank}: {$num} a.n. {$holder}";
            $htmlItems[] = '<li style="margin:4px 0;"><strong>' . senja_escape_html($bank) . '</strong>: <code>' . senja_escape_html($num) . '</code> a.n. ' . senja_escape_html($holder) . '</li>';
        }
        return [
            'text' => implode("\n", $textLines),
            'html' => '<ul style="margin:6px 0 0;padding-left:18px;">' . implode('', $htmlItems) . '</ul>'
        ];
    }
}

if (!function_exists('senja_build_admin_order_email')) {
    function senja_build_admin_order_email(array $config, array $order): array {
        $typeLabels = senja_order_type_labels();
        $shippingLabels = senja_shipping_status_labels();

        $orderRef = (string)$order['order_ref'];
        $timestamp = date('d M Y, H:i', strtotime((string)$order['created_at'])) . ' WIB';
        $orderType = (string)$order['order_type'];
        $orderTypeLabel = $typeLabels[$orderType] ?? $orderType;
        $itemsSubtotal = (int)$order['items_subtotal'];
        $shippingStatus = (string)$order['shipping_status'];
        $shippingFee = $order['shipping_fee'] !== null ? (int)$order['shipping_fee'] : null;
        $grandTotal = (int)$order['grand_total'];
        $distanceKm = $order['distance_km'] !== null ? (float)$order['distance_km'] : null;

        $shippingLabel = ($shippingStatus === 'pending_confirmation')
            ? 'Menunggu Konfirmasi Ongkos Kirim'
            : ($shippingFee !== null ? senja_format_rupiah($shippingFee) : 'Rp 0');

        $siteUrl = rtrim((string)($config['site_url'] ?? 'https://senja-resto.my.id'), '/');
        $adminDetailUrl = $siteUrl . '/admin/order-detail.php?ref=' . rawurlencode($orderRef);

        $itemTextLines = [];
        $itemHtmlRows = [];
        foreach (($order['items'] ?? []) as $idx => $item) {
            $num = $idx + 1;
            $qty = (int)$item['qty'];
            $unitPrice = (int)$item['unit_price'];
            $subtotal = (int)$item['subtotal'];
            $itemTextLines[] = "{$num}. {$item['product_name']} ({$qty} x " . senja_format_rupiah($unitPrice) . ") = " . senja_format_rupiah($subtotal);
            $itemHtmlRows[] = '<tr>'
                . '<td style="padding:8px;border:1px solid #e2e8f0;">' . $num . '</td>'
                . '<td style="padding:8px;border:1px solid #e2e8f0;">' . senja_escape_html((string)$item['product_name']) . '</td>'
                . '<td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">' . $qty . '</td>'
                . '<td style="padding:8px;border:1px solid #e2e8f0;text-align:right;">' . senja_escape_html(senja_format_rupiah($unitPrice)) . '</td>'
                . '<td style="padding:8px;border:1px solid #e2e8f0;text-align:right;"><strong>' . senja_escape_html(senja_format_rupiah($subtotal)) . '</strong></td>'
                . '</tr>';
        }

        $mapsUrl = ($order['delivery_lat'] !== null && $order['delivery_lng'] !== null)
            ? 'https://www.google.com/maps?q=' . rawurlencode($order['delivery_lat'] . ',' . $order['delivery_lng'])
            : '';

        $textLines = [
            'PESANAN ONLINE BARU - SENJA RESTO & CAFE',
            'No. Referensi  : ' . $orderRef,
            'Tanggal & Waktu: ' . $timestamp,
            '========================================',
            'DATA PELANGGAN',
            'Nama Pelanggan : ' . $order['customer_name'],
            'Nomor WhatsApp : ' . $order['customer_whatsapp'],
            'Email Pelanggan: ' . ($order['customer_email'] ?: '-'),
            'Jenis Pesanan  : ' . $orderTypeLabel
        ];

        if ($orderType === 'delivery') {
            $textLines[] = 'Alamat Tujuan  : ' . ($order['delivery_address'] ?: '-');
            $textLines[] = 'Estimasi Jarak : ' . senja_format_km($distanceKm);
            if ($mapsUrl !== '') {
                $textLines[] = 'Titik Peta     : ' . $mapsUrl;
            }
        }

        $textLines[] = 'Catatan        : ' . ($order['notes'] ?: '-');
        $textLines[] = '========================================';
        $textLines[] = 'RINCIAN PRODUK:';
        $textLines[] = implode("\n", $itemTextLines);
        $textLines[] = '========================================';
        $textLines[] = 'Total Harga Produk : ' . senja_format_rupiah($itemsSubtotal);
        $textLines[] = 'Status Ongkir      : ' . ($shippingLabels[$shippingStatus] ?? $shippingStatus);
        $textLines[] = 'Ongkos Kirim       : ' . $shippingLabel;

        if ($shippingStatus === 'pending_confirmation') {
            $textLines[] = 'Total Pesanan      : ' . senja_format_rupiah($itemsSubtotal) . ' (Belum termasuk ongkos kirim)';
            $textLines[] = 'TINDAKAN ADMIN     : Mohon buka Dashboard Admin untuk menetapkan ongkos kirim.';
        } else {
            $textLines[] = 'Total Pesanan      : ' . senja_format_rupiah($grandTotal);
        }

        $textLines[] = '';
        $textLines[] = 'BUKA DETAIL PESANAN DI ADMIN:';
        $textLines[] = $adminDetailUrl;

        $deliveryHtmlBlock = '';
        if ($orderType === 'delivery') {
            $mapsLinkHtml = $mapsUrl !== ''
                ? '<p style="margin:6px 0;"><strong>Titik Koordinat Peta:</strong> <a href="' . senja_escape_html($mapsUrl) . '" target="_blank">' . senja_escape_html($order['delivery_lat'] . ', ' . $order['delivery_lng']) . ' (Buka Google Maps)</a></p>'
                : '';
            $deliveryHtmlBlock = '<p style="margin:6px 0;"><strong>Alamat Pengiriman:</strong><br>' . nl2br(senja_escape_html((string)$order['delivery_address'])) . '</p>'
                . '<p style="margin:6px 0;"><strong>Estimasi Jarak dari Restoran:</strong> ' . senja_escape_html(senja_format_km($distanceKm)) . '</p>'
                . $mapsLinkHtml;
        }

        $totalRowLabel = ($shippingStatus === 'pending_confirmation')
            ? 'Total Harga Produk (Belum Termasuk Ongkos Kirim)'
            : 'Total Pesanan';

        $shippingBadgeStyle = ($shippingStatus === 'pending_confirmation')
            ? 'color:#b45309;font-weight:bold;'
            : 'color:#166534;font-weight:bold;';

        $actionNoticeHtml = ($shippingStatus === 'pending_confirmation')
            ? '<div style="margin:18px 0;padding:14px 16px;border-radius:8px;background:#fffbeb;border:1px solid #f59e0b;color:#92400e;font-size:14px;"><strong>Perlu Tindakan Admin:</strong> Pesanan ini membutuhkan konfirmasi ongkos kirim. Klik tombol di bawah untuk membuka detail pesanan dan memasukkan nominal ongkos kirim.</div>'
            : '';

        $htmlBody = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:660px;margin:0 auto;color:#0f172a;line-height:1.5;">'
            . '<div style="background:#113921;color:#ffffff;padding:20px 24px;border-radius:10px 10px 0 0;">'
            . '<h2 style="margin:0;font-size:20px;">Pesanan Online Baru - Senja Resto &amp; Café</h2>'
            . '<p style="margin:6px 0 0;color:#bbf7d0;font-size:13px;">No. Referensi: <strong>' . senja_escape_html($orderRef) . '</strong> | ' . senja_escape_html($timestamp) . '</p>'
            . '</div>'
            . '<div style="padding:24px;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 10px 10px;background:#ffffff;">'
            . $actionNoticeHtml
            . '<h3 style="margin:0 0 10px;color:#113921;font-size:16px;">Data Pelanggan</h3>'
            . '<p style="margin:6px 0;"><strong>Nama Pelanggan:</strong> ' . senja_escape_html((string)$order['customer_name']) . '</p>'
            . '<p style="margin:6px 0;"><strong>Nomor WhatsApp:</strong> ' . senja_escape_html((string)$order['customer_whatsapp']) . '</p>'
            . '<p style="margin:6px 0;"><strong>Email Pelanggan:</strong> ' . senja_escape_html((string)($order['customer_email'] ?: '-')) . '</p>'
            . '<p style="margin:6px 0;"><strong>Jenis Pesanan:</strong> ' . senja_escape_html($orderTypeLabel) . '</p>'
            . $deliveryHtmlBlock
            . '<p style="margin:6px 0;"><strong>Catatan Pelanggan:</strong> ' . nl2br(senja_escape_html((string)($order['notes'] ?: '-'))) . '</p>'
            . '<h3 style="margin:22px 0 10px;color:#113921;font-size:16px;">Rincian Pesanan</h3>'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px;">'
            . '<thead><tr style="background:#edfbe2;color:#113921;">'
            . '<th style="padding:8px;border:1px solid #e2e8f0;text-align:left;">No</th>'
            . '<th style="padding:8px;border:1px solid #e2e8f0;text-align:left;">Produk</th>'
            . '<th style="padding:8px;border:1px solid #e2e8f0;text-align:center;">Qty</th>'
            . '<th style="padding:8px;border:1px solid #e2e8f0;text-align:right;">Harga Satuan</th>'
            . '<th style="padding:8px;border:1px solid #e2e8f0;text-align:right;">Subtotal</th>'
            . '</tr></thead>'
            . '<tbody>' . implode('', $itemHtmlRows) . '</tbody>'
            . '<tfoot>'
            . '<tr><td colspan="4" style="padding:9px;border:1px solid #e2e8f0;text-align:right;"><strong>Total Harga Produk</strong></td>'
            . '<td style="padding:9px;border:1px solid #e2e8f0;text-align:right;"><strong>' . senja_escape_html(senja_format_rupiah($itemsSubtotal)) . '</strong></td></tr>'
            . '<tr><td colspan="4" style="padding:9px;border:1px solid #e2e8f0;text-align:right;"><strong>Ongkos Kirim</strong></td>'
            . '<td style="padding:9px;border:1px solid #e2e8f0;text-align:right;' . $shippingBadgeStyle . '">' . senja_escape_html($shippingLabel) . '</td></tr>'
            . '<tr style="background:#f8fafc;"><td colspan="4" style="padding:11px;border:1px solid #e2e8f0;text-align:right;"><strong>' . senja_escape_html($totalRowLabel) . '</strong></td>'
            . '<td style="padding:11px;border:1px solid #e2e8f0;text-align:right;color:#113921;font-size:16px;"><strong>' . senja_escape_html(senja_format_rupiah($grandTotal)) . '</strong></td></tr>'
            . '</tfoot></table>'
            . '<div style="margin:24px 0;text-align:center;">'
            . '<a href="' . senja_escape_html($adminDetailUrl) . '" style="display:inline-block;background:#379237;color:#ffffff;text-decoration:none;font-weight:bold;padding:13px 26px;border-radius:8px;font-size:14px;">BUKA DETAIL PESANAN DI ADMIN</a>'
            . '<p style="margin:8px 0 0;font-size:12px;color:#64748b;">Login Admin diperlukan untuk membuka halaman detail dan mengonfirmasi ongkos kirim.</p>'
            . '</div>'
            . '<p style="margin-top:16px;font-size:12px;color:#64748b;">Alamat Restoran: ' . senja_escape_html((string)$config['restaurant_address']) . '</p>'
            . '</div></div>';

        $subjectTotalPart = ($shippingStatus === 'pending_confirmation')
            ? senja_format_rupiah($itemsSubtotal) . ' + Konfirmasi Ongkir'
            : senja_format_rupiah($grandTotal);

        return [
            'to'      => (string)($config['admin_email'] ?? 'admin@senja-resto.my.id'),
            'cc'      => (string)($config['cc_email'] ?? 'admin@khania-studio.com'),
            'subject' => '[Pesanan Baru ' . $orderRef . '] ' . $order['customer_name'] . ' (' . $orderTypeLabel . ') - ' . $subjectTotalPart,
            'text'    => implode("\n", $textLines),
            'html'    => $htmlBody
        ];
    }
}

if (!function_exists('senja_build_customer_shipping_email')) {
    function senja_build_customer_shipping_email(array $config, array $order): array {
        $orderRef = (string)$order['order_ref'];
        $customerName = (string)$order['customer_name'];
        $customerEmail = (string)$order['customer_email'];
        $itemsSubtotal = (int)$order['items_subtotal'];
        $shippingFee = (int)($order['shipping_fee'] ?? 0);
        $grandTotal = $itemsSubtotal + $shippingFee;
        $paymentInfo = (string)($config['payment']['instructions'] ?? $config['payment_instructions'] ?? '');
        $restoName = (string)($config['restaurant_name'] ?? 'Senja Resto & Café');
        $restoAddress = (string)($config['restaurant_address'] ?? '');
        $restoHours = (string)($config['restaurant_hours'] ?? '');
        $restoWa = (string)($config['restaurant_whatsapp'] ?? '');
        $adminEmail = (string)($config['admin_email'] ?? 'admin@senja-resto.my.id');
        $customerOrderUrl = senja_build_customer_order_url($config, $order);
        $bankBlocks = senja_build_bank_accounts_blocks($config);

        $itemTextLines = [];
        $itemHtmlRows = [];
        foreach (($order['items'] ?? []) as $idx => $item) {
            $num = $idx + 1;
            $qty = (int)$item['qty'];
            $unitPrice = (int)$item['unit_price'];
            $subtotal = (int)$item['subtotal'];
            $itemTextLines[] = "{$num}. {$item['product_name']} ({$qty} x " . senja_format_rupiah($unitPrice) . ") = " . senja_format_rupiah($subtotal);
            $itemHtmlRows[] = '<tr>'
                . '<td style="padding:8px;border:1px solid #e2e8f0;">' . $num . '</td>'
                . '<td style="padding:8px;border:1px solid #e2e8f0;">' . senja_escape_html((string)$item['product_name']) . '</td>'
                . '<td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">' . $qty . '</td>'
                . '<td style="padding:8px;border:1px solid #e2e8f0;text-align:right;">' . senja_escape_html(senja_format_rupiah($unitPrice)) . '</td>'
                . '<td style="padding:8px;border:1px solid #e2e8f0;text-align:right;"><strong>' . senja_escape_html(senja_format_rupiah($subtotal)) . '</strong></td>'
                . '</tr>';
        }

        $textLines = [
            'Halo ' . $customerName . ',',
            '',
            'Ongkos kirim untuk pesanan Anda di ' . $restoName . ' telah dikonfirmasi oleh Admin.',
            '',
            'RINGKASAN PEMBAYARAN',
            'Nomor Referensi Pesanan     : ' . $orderRef,
            'Total Harga Produk          : ' . senja_format_rupiah($itemsSubtotal),
            'Ongkos Kirim (Terkonfirmasi): ' . senja_format_rupiah($shippingFee),
            'Total Pembayaran Akhir      : ' . senja_format_rupiah($grandTotal),
            '',
            'RINCIAN PRODUK:',
            implode("\n", $itemTextLines),
            '',
            'Alamat Pengiriman: ' . ($order['delivery_address'] ?: '-'),
            '',
            'REKENING PEMBAYARAN RESMI:',
            $bankBlocks['text'],
            '',
            'INSTRUKSI PEMBAYARAN:',
            $paymentInfo,
            '',
            'LANJUTKAN PEMBAYARAN & UNGGAH BUKTI TRANSFER:',
            $customerOrderUrl,
            '',
            'KONTAK RESTORAN:',
            $restoName,
            'Alamat : ' . $restoAddress,
            'Jam Operasional : ' . $restoHours,
            'WhatsApp : ' . $restoWa,
            'Email : ' . $adminEmail
        ];

        $htmlBody = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:640px;margin:0 auto;color:#0f172a;line-height:1.55;">'
            . '<div style="background:#113921;color:#ffffff;padding:20px 24px;border-radius:10px 10px 0 0;">'
            . '<h2 style="margin:0;font-size:20px;">Konfirmasi Ongkos Kirim &amp; Total Pembayaran</h2>'
            . '<p style="margin:6px 0 0;color:#bbf7d0;font-size:13px;">' . senja_escape_html($restoName) . ' | Ref: <strong>' . senja_escape_html($orderRef) . '</strong></p>'
            . '</div>'
            . '<div style="padding:24px;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 10px 10px;background:#ffffff;">'
            . '<p>Halo <strong>' . senja_escape_html($customerName) . '</strong>,</p>'
            . '<p>Ongkos kirim untuk pesanan Anda dengan nomor referensi <strong>' . senja_escape_html($orderRef) . '</strong> telah <strong>dikonfirmasi</strong> oleh Admin. Berikut total pembayaran akhir Anda:</p>'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px;margin:16px 0;">'
            . '<thead><tr style="background:#edfbe2;color:#113921;">'
            . '<th style="padding:8px;border:1px solid #e2e8f0;text-align:left;">No</th>'
            . '<th style="padding:8px;border:1px solid #e2e8f0;text-align:left;">Produk</th>'
            . '<th style="padding:8px;border:1px solid #e2e8f0;text-align:center;">Qty</th>'
            . '<th style="padding:8px;border:1px solid #e2e8f0;text-align:right;">Harga Satuan</th>'
            . '<th style="padding:8px;border:1px solid #e2e8f0;text-align:right;">Subtotal</th>'
            . '</tr></thead>'
            . '<tbody>' . implode('', $itemHtmlRows) . '</tbody>'
            . '<tfoot>'
            . '<tr><td colspan="4" style="padding:9px;border:1px solid #e2e8f0;text-align:right;"><strong>Total Harga Produk</strong></td>'
            . '<td style="padding:9px;border:1px solid #e2e8f0;text-align:right;">' . senja_escape_html(senja_format_rupiah($itemsSubtotal)) . '</td></tr>'
            . '<tr><td colspan="4" style="padding:9px;border:1px solid #e2e8f0;text-align:right;"><strong>Ongkos Kirim (Terkonfirmasi)</strong></td>'
            . '<td style="padding:9px;border:1px solid #e2e8f0;text-align:right;color:#166534;"><strong>' . senja_escape_html(senja_format_rupiah($shippingFee)) . '</strong></td></tr>'
            . '<tr style="background:#f0fdf4;"><td colspan="4" style="padding:11px;border:1px solid #e2e8f0;text-align:right;"><strong>Total Pembayaran Akhir</strong></td>'
            . '<td style="padding:11px;border:1px solid #e2e8f0;text-align:right;color:#113921;font-size:17px;"><strong>' . senja_escape_html(senja_format_rupiah($grandTotal)) . '</strong></td></tr>'
            . '</tfoot></table>'
            . ($order['delivery_address'] ? '<p style="margin:10px 0;"><strong>Alamat Pengiriman:</strong><br>' . nl2br(senja_escape_html((string)$order['delivery_address'])) . '</p>' : '')
            . '<div style="margin:18px 0;padding:14px 16px;border-radius:8px;background:#f8fafc;border-left:4px solid #379237;">'
            . '<strong style="color:#113921;">Rekening Pembayaran Resmi:</strong>'
            . $bankBlocks['html']
            . '<p style="margin:10px 0 0;font-size:13.5px;color:#334155;">' . senja_escape_html($paymentInfo) . '</p>'
            . '</div>'
            . '<div style="margin:24px 0;text-align:center;">'
            . '<a href="' . senja_escape_html($customerOrderUrl) . '" style="display:inline-block;background:#379237;color:#ffffff;text-decoration:none;font-weight:bold;padding:13px 26px;border-radius:8px;font-size:14px;">LANJUTKAN PEMBAYARAN &amp; UNGGAH BUKTI TRANSFER</a>'
            . '</div>'
            . '<div style="margin-top:20px;padding-top:14px;border-top:1px solid #e2e8f0;font-size:13px;color:#475569;">'
            . '<strong>Kontak ' . senja_escape_html($restoName) . '</strong><br>'
            . 'Alamat: ' . senja_escape_html($restoAddress) . '<br>'
            . 'Jam Operasional: ' . senja_escape_html($restoHours) . '<br>'
            . 'WhatsApp: ' . senja_escape_html($restoWa) . ' | Email: ' . senja_escape_html($adminEmail)
            . '</div></div></div>';

        return [
            'to'      => $customerEmail,
            'cc'      => '',
            'subject' => '[Konfirmasi Ongkos Kirim ' . $orderRef . '] Total Pembayaran ' . senja_format_rupiah($grandTotal) . ' - ' . $restoName,
            'text'    => implode("\n", $textLines),
            'html'    => $htmlBody
        ];
    }
}

if (!function_exists('senja_build_admin_payment_proof_email')) {
    function senja_build_admin_payment_proof_email(array $config, array $order): array {
        $orderRef = (string)$order['order_ref'];
        $siteUrl = rtrim((string)($config['site_url'] ?? 'https://senja-resto.my.id'), '/');
        $adminDetailUrl = $siteUrl . '/admin/order-detail.php?ref=' . rawurlencode($orderRef);
        $grandTotal = (int)$order['grand_total'];

        $textLines = [
            'BUKTI PEMBAYARAN DIUNGGAH - SENJA RESTO & CAFE',
            'No. Referensi    : ' . $orderRef,
            'Nama Pembeli     : ' . $order['customer_name'],
            'Nomor WhatsApp   : ' . $order['customer_whatsapp'],
            'Total Pembayaran : ' . senja_format_rupiah($grandTotal),
            'Status Pembayaran: Menunggu Verifikasi Pembayaran',
            '',
            'VERIFIKASI BUKTI PEMBAYARAN DI ADMIN:',
            $adminDetailUrl
        ];

        $htmlBody = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:640px;margin:0 auto;color:#0f172a;line-height:1.55;">'
            . '<div style="background:#113921;color:#ffffff;padding:20px 24px;border-radius:10px 10px 0 0;">'
            . '<h2 style="margin:0;font-size:20px;">Bukti Transfer Baru Menunggu Verifikasi</h2>'
            . '<p style="margin:6px 0 0;color:#bbf7d0;font-size:13px;">Ref: <strong>' . senja_escape_html($orderRef) . '</strong></p>'
            . '</div>'
            . '<div style="padding:24px;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 10px 10px;background:#ffffff;">'
            . '<p>Pelanggan <strong>' . senja_escape_html((string)$order['customer_name']) . '</strong> (' . senja_escape_html((string)$order['customer_whatsapp']) . ') telah mengunggah bukti transfer untuk pesanan <strong>' . senja_escape_html($orderRef) . '</strong>.</p>'
            . '<p><strong>Total Pembayaran:</strong> ' . senja_escape_html(senja_format_rupiah($grandTotal)) . '<br>'
            . '<strong>Status Saat Ini:</strong> Menunggu Verifikasi Pembayaran</p>'
            . '<div style="margin:24px 0;text-align:center;">'
            . '<a href="' . senja_escape_html($adminDetailUrl) . '" style="display:inline-block;background:#379237;color:#ffffff;text-decoration:none;font-weight:bold;padding:13px 26px;border-radius:8px;font-size:14px;">VERIFIKASI PEMBAYARAN DI ADMIN</a>'
            . '</div></div></div>';

        return [
            'to'      => (string)($config['admin_email'] ?? 'admin@senja-resto.my.id'),
            'cc'      => (string)($config['cc_email'] ?? 'admin@khania-studio.com'),
            'subject' => '[Verifikasi Pembayaran ' . $orderRef . '] Bukti Transfer dari ' . $order['customer_name'] . ' (' . senja_format_rupiah($grandTotal) . ')',
            'text'    => implode("\n", $textLines),
            'html'    => $htmlBody
        ];
    }
}

if (!function_exists('senja_build_customer_payment_status_email')) {
    function senja_build_customer_payment_status_email(array $config, array $order, bool $isApproved): array {
        $orderRef = (string)$order['order_ref'];
        $customerName = (string)$order['customer_name'];
        $customerEmail = (string)$order['customer_email'];
        $grandTotal = (int)$order['grand_total'];
        $restoName = (string)($config['restaurant_name'] ?? 'Senja Resto & Café');
        $customerOrderUrl = senja_build_customer_order_url($config, $order);
        $rejectionReason = (string)($order['payment_rejection_reason'] ?? '');

        if ($isApproved) {
            $heading = 'Pembayaran Anda Telah Diverifikasi';
            $subject = '[Pembayaran Terverifikasi ' . $orderRef . '] Pesanan Anda Diproses - ' . $restoName;
            $bodySummary = 'Pembayaran sebesar ' . senja_format_rupiah($grandTotal) . ' untuk pesanan ' . $orderRef . ' telah diverifikasi dan disetujui oleh Admin. Pesanan Anda segera kami proses.';
            $ctaLabel = 'LIHAT STATUS PESANAN ANDA';
            $bannerBg = '#dcfce7';
            $bannerColor = '#166534';
        } else {
            $heading = 'Bukti Pembayaran Perlu Diunggah Ulang';
            $subject = '[Perlu Konfirmasi Ulang ' . $orderRef . '] Bukti Pembayaran Ditolak - ' . $restoName;
            $bodySummary = 'Bukti pembayaran untuk pesanan ' . $orderRef . ' belum dapat diverifikasi oleh Admin. Alasan: ' . $rejectionReason . '. Silakan unggah ulang bukti transfer yang sesuai melalui halaman pesanan Anda.';
            $ctaLabel = 'UNGGAH ULANG BUKTI TRANSFER';
            $bannerBg = '#fef2f2';
            $bannerColor = '#b91c1c';
        }

        $textLines = [
            'Halo ' . $customerName . ',',
            '',
            $bodySummary,
            '',
            'Nomor Referensi : ' . $orderRef,
            'Total Pembayaran: ' . senja_format_rupiah($grandTotal),
            'Status Pembayaran: ' . ($isApproved ? 'Pembayaran Terverifikasi' : 'Bukti Pembayaran Ditolak'),
            '',
            'Lihat halaman pesanan Anda:',
            $customerOrderUrl,
            '',
            'Terima kasih,',
            $restoName
        ];

        $htmlBody = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:640px;margin:0 auto;color:#0f172a;line-height:1.55;">'
            . '<div style="background:#113921;color:#ffffff;padding:20px 24px;border-radius:10px 10px 0 0;">'
            . '<h2 style="margin:0;font-size:20px;">' . senja_escape_html($heading) . '</h2>'
            . '<p style="margin:6px 0 0;color:#bbf7d0;font-size:13px;">' . senja_escape_html($restoName) . ' | Ref: <strong>' . senja_escape_html($orderRef) . '</strong></p>'
            . '</div>'
            . '<div style="padding:24px;border:1px solid #e2e8f0;border-top:none;border-radius:0 0 10px 10px;background:#ffffff;">'
            . '<p>Halo <strong>' . senja_escape_html($customerName) . '</strong>,</p>'
            . '<div style="padding:14px 16px;border-radius:8px;background:' . $bannerBg . ';color:' . $bannerColor . ';margin:14px 0;font-size:14px;">'
            . senja_escape_html($bodySummary)
            . '</div>'
            . '<p><strong>Nomor Referensi:</strong> ' . senja_escape_html($orderRef) . '<br>'
            . '<strong>Total Pembayaran:</strong> ' . senja_escape_html(senja_format_rupiah($grandTotal)) . '<br>'
            . '<strong>Status Pembayaran:</strong> ' . ($isApproved ? 'Pembayaran Terverifikasi' : 'Bukti Pembayaran Ditolak') . '</p>'
            . '<div style="margin:24px 0;text-align:center;">'
            . '<a href="' . senja_escape_html($customerOrderUrl) . '" style="display:inline-block;background:#379237;color:#ffffff;text-decoration:none;font-weight:bold;padding:13px 26px;border-radius:8px;font-size:14px;">' . senja_escape_html($ctaLabel) . '</a>'
            . '</div></div></div>';

        return [
            'to'      => $customerEmail,
            'cc'      => '',
            'subject' => $subject,
            'text'    => implode("\n", $textLines),
            'html'    => $htmlBody
        ];
    }
}

if (!function_exists('senja_send_and_log_admin_email')) {
    function senja_send_and_log_admin_email(PDO $pdo, array $config, array $order): array {
        $payload = senja_build_admin_order_email($config, $order);
        $result = senja_dispatch_email($config, $payload);

        senja_order_record_email_result(
            $pdo,
            (int)$order['id'],
            (string)$order['order_ref'],
            'admin',
            (string)$payload['to'],
            (string)$payload['cc'],
            (string)$result['status'],
            (string)$result['error'],
            $config
        );

        return $result;
    }
}

if (!function_exists('senja_send_and_log_admin_payment_proof_email')) {
    function senja_send_and_log_admin_payment_proof_email(PDO $pdo, array $config, array $order): array {
        $payload = senja_build_admin_payment_proof_email($config, $order);
        $result = senja_dispatch_email($config, $payload);

        senja_order_record_email_result(
            $pdo,
            (int)$order['id'],
            (string)$order['order_ref'],
            'admin',
            (string)$payload['to'],
            (string)$payload['cc'],
            (string)$result['status'],
            (string)$result['error'],
            $config
        );

        return $result;
    }
}

if (!function_exists('senja_send_and_log_customer_email')) {
    function senja_send_and_log_customer_email(PDO $pdo, array $config, array $order): array {
        $customerEmail = trim((string)($order['customer_email'] ?? ''));
        if ($customerEmail === '' || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
            return [
                'success'    => false,
                'configured' => true,
                'status'     => 'not_applicable',
                'error'      => 'Pembeli tidak mencantumkan alamat email.'
            ];
        }

        $payload = senja_build_customer_shipping_email($config, $order);
        $result = senja_dispatch_email($config, $payload);

        senja_order_record_email_result(
            $pdo,
            (int)$order['id'],
            (string)$order['order_ref'],
            'customer',
            $customerEmail,
            '',
            (string)$result['status'],
            (string)$result['error'],
            $config
        );

        return $result;
    }
}

if (!function_exists('senja_send_and_log_customer_payment_status_email')) {
    function senja_send_and_log_customer_payment_status_email(PDO $pdo, array $config, array $order, bool $isApproved): array {
        $customerEmail = trim((string)($order['customer_email'] ?? ''));
        if ($customerEmail === '' || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
            return [
                'success'    => false,
                'configured' => true,
                'status'     => 'not_applicable',
                'error'      => 'Pembeli tidak mencantumkan alamat email.'
            ];
        }

        $payload = senja_build_customer_payment_status_email($config, $order, $isApproved);
        $result = senja_dispatch_email($config, $payload);

        senja_order_record_email_result(
            $pdo,
            (int)$order['id'],
            (string)$order['order_ref'],
            'customer',
            $customerEmail,
            '',
            (string)$result['status'],
            (string)$result['error'],
            $config
        );

        return $result;
    }
}
