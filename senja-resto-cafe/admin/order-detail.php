<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once dirname(__DIR__) . '/backend-php/db.php';
require_once dirname(__DIR__) . '/backend-php/mailer-service.php';

senja_admin_require_login();

$config = senja_get_config();
$pdo = senja_db_connect($config);
$currentUser = senja_admin_current_user();

$orderRef = trim((string)($_GET['ref'] ?? $_POST['order_ref'] ?? ''));
$order = $orderRef !== '' ? senja_order_find_by_ref($pdo, $orderRef) : null;

$flashSuccess = '';
$flashWarning = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if (!senja_admin_verify_csrf((string)($_POST['csrf_token'] ?? ''))) {
        $flashError = 'Token keamanan formulir tidak valid. Silakan muat ulang halaman dan coba kembali.';
    } elseif (!$order) {
        $flashError = 'Pesanan tidak ditemukan atau nomor referensi tidak valid.';
    } elseif ($action === 'confirm_shipping') {
        $rawFee = trim((string)($_POST['shipping_fee'] ?? ''));
        $newStatus = trim((string)($_POST['order_status'] ?? 'menunggu_pembayaran'));

        if ($rawFee === '' || !preg_match('/^\d+$/', $rawFee)) {
            $flashError = 'Nominal ongkos kirim harus berupa angka bulat yang valid dan tidak boleh negatif.';
        } else {
            $shippingFeeInt = (int)$rawFee;
            try {
                // Server menghitung ulang grand_total = items_subtotal + shipping_fee & membuka tahap pembayaran
                $order = senja_order_confirm_shipping($pdo, (string)$order['order_ref'], $shippingFeeInt, $newStatus, $currentUser);

                if (!empty($order['customer_email'])) {
                    $mailRes = senja_send_and_log_customer_email($pdo, $config, $order);
                    $order = senja_order_find_by_ref($pdo, (string)$order['order_ref']);

                    if (!empty($mailRes['success'])) {
                        $flashSuccess = 'Ongkos kirim sebesar ' . senja_format_rupiah($shippingFeeInt) . ' berhasil dikonfirmasi (Total Pembayaran: ' . senja_format_rupiah((int)$order['grand_total']) . ') dan email pemberitahuan + tautan pembayaran telah dikirim ke ' . $order['customer_email'] . '.';
                    } else {
                        $flashWarning = 'Ongkos kirim sebesar ' . senja_format_rupiah($shippingFeeInt) . ' berhasil disimpan di database (Total: ' . senja_format_rupiah((int)$order['grand_total']) . '), namun email ke pembeli gagal dikirim (' . ($mailRes['error'] ?: 'gangguan server email') . '). Halaman pelanggan tetap akan tersinkronisasi otomatis.';
                    }
                } else {
                    $flashSuccess = 'Ongkos kirim sebesar ' . senja_format_rupiah($shippingFeeInt) . ' berhasil dikonfirmasi (Total Pembayaran: ' . senja_format_rupiah((int)$order['grand_total']) . '). Pembeli tidak mencantumkan email — Anda dapat mengirimkan tautan halaman pesanan ke WhatsApp pembeli.';
                }
            } catch (Throwable $e) {
                $flashError = $e->getMessage();
            }
        }
    } elseif ($action === 'verify_payment') {
        $decision = trim((string)($_POST['decision'] ?? ''));
        $reason = trim((string)($_POST['rejection_reason'] ?? ''));

        if (empty($order['payment_proof_filename'])) {
            $flashError = 'Belum ada bukti transfer yang diunggah oleh pelanggan.';
        } else {
            try {
                $order = senja_order_verify_payment($pdo, (string)$order['order_ref'], $decision, $reason, $currentUser);
                $isApproved = ($decision === 'approve');

                if (!empty($order['customer_email'])) {
                    $mailRes = senja_send_and_log_customer_payment_status_email($pdo, $config, $order, $isApproved);
                    $order = senja_order_find_by_ref($pdo, (string)$order['order_ref']);

                    if (!empty($mailRes['success'])) {
                        $flashSuccess = $isApproved
                            ? 'Pembayaran berhasil disetujui & diverifikasi. Email konfirmasi pembayaran telah dikirim ke pembeli.'
                            : 'Bukti pembayaran ditolak dan status diperbarui. Email pemberitahuan telah dikirim agar pembeli dapat mengunggah ulang bukti transfer.';
                    } else {
                        $flashWarning = ($isApproved ? 'Pembayaran berhasil disetujui' : 'Bukti pembayaran ditolak') . ' dan tersimpan di database, namun email pemberitahuan ke pembeli gagal dikirim (' . ($mailRes['error'] ?: 'gangguan server email') . ').';
                    }
                } else {
                    $flashSuccess = $isApproved
                        ? 'Pembayaran berhasil disetujui & diverifikasi. Status halaman pelanggan telah diperbarui.'
                        : 'Bukti pembayaran ditolak. Pelanggan kini dapat mengunggah ulang bukti transfer melalui halaman pesanannya.';
                }
            } catch (Throwable $e) {
                $flashError = $e->getMessage();
            }
        }
    } elseif ($action === 'update_status') {
        $newStatus = trim((string)($_POST['order_status'] ?? ''));
        try {
            $order = senja_order_update_status($pdo, (string)$order['order_ref'], $newStatus);
            $flashSuccess = 'Status pesanan berhasil diperbarui.';
        } catch (Throwable $e) {
            $flashError = $e->getMessage();
        }
    } elseif ($action === 'resend_admin_email') {
        $mailRes = senja_send_and_log_admin_email($pdo, $config, $order);
        $order = senja_order_find_by_ref($pdo, (string)$order['order_ref']);
        if (!empty($mailRes['success'])) {
            $flashSuccess = 'Email notifikasi Admin berhasil dikirim ulang.';
        } else {
            $flashError = 'Gagal mengirim ulang email Admin: ' . ($mailRes['error'] ?: 'periksa konfigurasi SMTP & DNS SPF/DKIM.');
        }
    } elseif ($action === 'resend_customer_email') {
        if (empty($order['customer_email'])) {
            $flashError = 'Pembeli tidak mencantumkan alamat email.';
        } elseif ((string)$order['shipping_status'] === 'pending_confirmation') {
            $flashError = 'Konfirmasikan nominal ongkos kirim terlebih dahulu sebelum mengirim email total pembayaran ke pembeli.';
        } else {
            $mailRes = senja_send_and_log_customer_email($pdo, $config, $order);
            $order = senja_order_find_by_ref($pdo, (string)$order['order_ref']);
            if (!empty($mailRes['success'])) {
                $flashSuccess = 'Email konfirmasi ongkos kirim berhasil dikirim ulang ke ' . $order['customer_email'] . '.';
            } else {
                $flashError = 'Gagal mengirim ulang email ke pembeli: ' . ($mailRes['error'] ?: 'gangguan server email.');
            }
        }
    }
}

$csrfToken = senja_admin_csrf_token();
$orderTypeLabels = senja_order_type_labels();
$orderStatusLabels = senja_order_status_labels();
$shippingStatusLabels = senja_shipping_status_labels();
$paymentStatusLabels = senja_payment_status_labels();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Detail Pesanan <?php echo senja_escape_html($orderRef); ?> - Admin Senja Resto &amp; Café</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700&family=Raleway:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="admin.css">
</head>
<body>
  <header class="admin-header">
    <div class="admin-container admin-header-inner">
      <a href="index.php" class="admin-brand">
        <img src="../assets/images/senja-resto-logo.jpg" alt="Senja Resto & Café">
        <div>
          <strong>Senja Resto &amp; Café</strong>
          <span>Admin Pesanan</span>
        </div>
      </a>
      <div class="admin-header-right">
        <a href="index.php" class="btn btn-outline-light btn-sm"><i class="fas fa-list"></i> Daftar Pesanan</a>
        <a href="logout.php" class="btn btn-danger-soft btn-sm"><i class="fas fa-sign-out-alt"></i> Keluar</a>
      </div>
    </div>
  </header>

  <main class="admin-main">
    <div class="admin-container">
      <div class="breadcrumb-bar">
        <a href="index.php"><i class="fas fa-arrow-left"></i> Kembali ke Daftar Pesanan</a>
      </div>

      <?php if ($flashSuccess !== ''): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> <span><?php echo senja_escape_html($flashSuccess); ?></span></div>
      <?php endif; ?>
      <?php if ($flashWarning !== ''): ?>
        <div class="alert alert-warning"><i class="fas fa-exclamation-triangle"></i> <span><?php echo senja_escape_html($flashWarning); ?></span></div>
      <?php endif; ?>
      <?php if ($flashError !== ''): ?>
        <div class="alert alert-danger"><i class="fas fa-times-circle"></i> <span><?php echo senja_escape_html($flashError); ?></span></div>
      <?php endif; ?>

      <?php if (!$order): ?>
        <div class="detail-card empty-table">
          <i class="fas fa-search"></i>
          <h2>Pesanan Tidak Ditemukan</h2>
          <p>Nomor referensi pesanan <strong><?php echo senja_escape_html($orderRef ?: '(kosong)'); ?></strong> tidak tercatat di database.</p>
          <a href="index.php" class="btn btn-primary">Kembali ke Daftar Pesanan</a>
        </div>
      <?php else: ?>
        <?php
          $shipStatus = (string)$order['shipping_status'];
          $shipFee = $order['shipping_fee'] !== null ? (int)$order['shipping_fee'] : null;
          $itemsSubtotal = (int)$order['items_subtotal'];
          $grandTotal = ($shipFee !== null) ? ($itemsSubtotal + $shipFee) : $itemsSubtotal;
          $distanceKm = $order['distance_km'] !== null ? (float)$order['distance_km'] : null;
          $payStatus = (string)($order['payment_status'] ?? ($shipStatus === 'pending_confirmation' ? 'waiting_shipping_confirmation' : 'unpaid'));
          $mapsUrl = ($order['delivery_lat'] !== null && $order['delivery_lng'] !== null)
              ? 'https://www.google.com/maps?q=' . rawurlencode($order['delivery_lat'] . ',' . $order['delivery_lng'])
              : '';
          $isDelivery = ($order['order_type'] === 'delivery');
          $needsShippingConfirm = ($shipStatus === 'pending_confirmation');
          $hasProof = !empty($order['payment_proof_filename']);
          $isProofImage = $hasProof && strpos((string)($order['payment_proof_mime'] ?? ''), 'image/') === 0;
          $proofUrl = 'payment-proof.php?ref=' . rawurlencode((string)$order['order_ref']);
          $customerOrderUrl = senja_build_customer_order_url($config, $order);
        ?>

        <div class="detail-header-card">
          <div>
            <span class="detail-ref-label">Nomor Referensi Pesanan</span>
            <h1><?php echo senja_escape_html((string)$order['order_ref']); ?></h1>
            <p class="detail-time"><i class="far fa-clock"></i> <?php echo senja_escape_html(date('d M Y, H:i', strtotime((string)$order['created_at']))); ?> WIB</p>
          </div>
          <div class="detail-badges">
            <span class="badge badge-status-<?php echo senja_escape_html((string)$order['order_status']); ?>">
              <?php echo senja_escape_html($orderStatusLabels[$order['order_status']] ?? (string)$order['order_status']); ?>
            </span>
            <span class="badge <?php echo $needsShippingConfirm ? 'badge-warning' : 'badge-success'; ?>">
              Ongkir: <?php echo senja_escape_html($shippingStatusLabels[$shipStatus] ?? $shipStatus); ?>
            </span>
            <span class="badge badge-pay-<?php echo senja_escape_html($payStatus); ?>">
              Bayar: <?php echo senja_escape_html($paymentStatusLabels[$payStatus] ?? $payStatus); ?>
            </span>
          </div>
        </div>

        <div class="detail-grid">
          <!-- Left Column -->
          <div class="detail-left">
            <section class="detail-card">
              <h2><i class="fas fa-user"></i> Data Pembeli &amp; Pengiriman</h2>
              <dl class="info-list">
                <div>
                  <dt>Nama Pembeli</dt>
                  <dd><strong><?php echo senja_escape_html((string)$order['customer_name']); ?></strong></dd>
                </div>
                <div>
                  <dt>Nomor WhatsApp</dt>
                  <dd><?php echo senja_escape_html((string)$order['customer_whatsapp']); ?></dd>
                </div>
                <div>
                  <dt>Email Pembeli</dt>
                  <dd><?php echo !empty($order['customer_email']) ? senja_escape_html((string)$order['customer_email']) : '<span class="muted">Tidak dicantumkan</span>'; ?></dd>
                </div>
                <div>
                  <dt>Jenis Pesanan</dt>
                  <dd><?php echo senja_escape_html($orderTypeLabels[$order['order_type']] ?? (string)$order['order_type']); ?></dd>
                </div>
                <?php if ($isDelivery): ?>
                  <div>
                    <dt>Alamat Pengiriman</dt>
                    <dd><?php echo nl2br(senja_escape_html((string)($order['delivery_address'] ?: '-'))); ?></dd>
                  </div>
                  <div>
                    <dt>Jarak Restoran ke Pembeli</dt>
                    <dd>
                      <strong><?php echo senja_escape_html(senja_format_km($distanceKm)); ?></strong>
                      <?php if ($mapsUrl !== ''): ?>
                        &nbsp;<a href="<?php echo senja_escape_html($mapsUrl); ?>" target="_blank" rel="noopener noreferrer" class="inline-link"><i class="fas fa-map-marker-alt"></i> Google Maps</a>
                      <?php endif; ?>
                    </dd>
                  </div>
                <?php endif; ?>
                <div>
                  <dt>Catatan Tambahan</dt>
                  <dd><?php echo nl2br(senja_escape_html((string)($order['notes'] ?: '-'))); ?></dd>
                </div>
                <div>
                  <dt>Tautan Halaman Pesanan Pelanggan</dt>
                  <dd>
                    <a href="<?php echo senja_escape_html($customerOrderUrl); ?>" target="_blank" rel="noopener noreferrer" class="inline-link"><i class="fas fa-external-link-alt"></i> Buka Halaman Pelanggan</a>
                  </dd>
                </div>
              </dl>
            </section>

            <section class="detail-card">
              <h2><i class="fas fa-utensils"></i> Rincian Produk &amp; Total Pembayaran</h2>
              <div class="table-responsive">
                <table class="items-table">
                  <thead>
                    <tr>
                      <th>Produk</th>
                      <th class="text-center">Qty</th>
                      <th class="text-right">Harga Satuan</th>
                      <th class="text-right">Subtotal</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach (($order['items'] ?? []) as $item): ?>
                      <tr>
                        <td><strong><?php echo senja_escape_html((string)$item['product_name']); ?></strong></td>
                        <td class="text-center"><?php echo (int)$item['qty']; ?></td>
                        <td class="text-right"><?php echo senja_escape_html(senja_format_rupiah((int)$item['unit_price'])); ?></td>
                        <td class="text-right"><strong><?php echo senja_escape_html(senja_format_rupiah((int)$item['subtotal'])); ?></strong></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                  <tfoot>
                    <tr>
                      <td colspan="3" class="text-right"><strong>Total Harga Produk</strong></td>
                      <td class="text-right"><strong><?php echo senja_escape_html(senja_format_rupiah($itemsSubtotal)); ?></strong></td>
                    </tr>
                    <tr>
                      <td colspan="3" class="text-right"><strong>Ongkos Kirim</strong></td>
                      <td class="text-right">
                        <?php if ($needsShippingConfirm): ?>
                          <span class="text-warning"><strong>Menunggu Konfirmasi</strong></span>
                        <?php else: ?>
                          <strong><?php echo senja_escape_html(senja_format_rupiah((int)($shipFee ?? 0))); ?></strong>
                        <?php endif; ?>
                      </td>
                    </tr>
                    <tr class="total-row">
                      <td colspan="3" class="text-right">
                        <strong><?php echo $needsShippingConfirm ? 'Total Sementara (Belum Termasuk Ongkir)' : 'Total Pembayaran Akhir'; ?></strong>
                      </td>
                      <td class="text-right"><strong><?php echo senja_escape_html(senja_format_rupiah($grandTotal)); ?></strong></td>
                    </tr>
                  </tfoot>
                </table>
              </div>
            </section>

            <!-- Email Delivery Status & Logs -->
            <section class="detail-card">
              <h2><i class="fas fa-envelope-open-text"></i> Status &amp; Log Pengiriman Email</h2>
              <div class="email-status-grid">
                <div class="email-status-box">
                  <span>Email Notifikasi Admin</span>
                  <strong class="pill-<?php echo senja_escape_html((string)$order['admin_email_status']); ?>">
                    <?php echo senja_escape_html((string)$order['admin_email_status']); ?>
                  </strong>
                  <?php if (!empty($order['admin_email_error'])): ?>
                    <small class="error-note"><?php echo senja_escape_html((string)$order['admin_email_error']); ?></small>
                  <?php endif; ?>
                  <form method="POST" action="order-detail.php?ref=<?php echo rawurlencode((string)$order['order_ref']); ?>" style="margin-top:10px;">
                    <input type="hidden" name="csrf_token" value="<?php echo senja_escape_html($csrfToken); ?>">
                    <input type="hidden" name="order_ref" value="<?php echo senja_escape_html((string)$order['order_ref']); ?>">
                    <input type="hidden" name="action" value="resend_admin_email">
                    <button type="submit" class="btn btn-outline-dark btn-sm"><i class="fas fa-redo"></i> Kirim Ulang Email Admin</button>
                  </form>
                </div>

                <div class="email-status-box">
                  <span>Email Pemberitahuan Pembeli</span>
                  <strong class="pill-<?php echo senja_escape_html((string)$order['customer_email_status']); ?>">
                    <?php echo senja_escape_html((string)$order['customer_email_status']); ?>
                  </strong>
                  <?php if (!empty($order['customer_email_error'])): ?>
                    <small class="error-note"><?php echo senja_escape_html((string)$order['customer_email_error']); ?></small>
                  <?php endif; ?>
                  <?php if (!empty($order['customer_email']) && !$needsShippingConfirm): ?>
                    <form method="POST" action="order-detail.php?ref=<?php echo rawurlencode((string)$order['order_ref']); ?>" style="margin-top:10px;">
                      <input type="hidden" name="csrf_token" value="<?php echo senja_escape_html($csrfToken); ?>">
                      <input type="hidden" name="order_ref" value="<?php echo senja_escape_html((string)$order['order_ref']); ?>">
                      <input type="hidden" name="action" value="resend_customer_email">
                      <button type="submit" class="btn btn-outline-dark btn-sm"><i class="fas fa-paper-plane"></i> Kirim Ulang Email Pembeli</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>

              <?php if (!empty($order['email_logs'])): ?>
                <div class="log-list">
                  <h4>Riwayat Pengiriman Email Terakhir</h4>
                  <?php foreach ($order['email_logs'] as $log): ?>
                    <div class="log-item">
                      <span class="log-time"><?php echo senja_escape_html((string)$log['created_at']); ?></span>
                      <span class="mini-pill pill-<?php echo senja_escape_html((string)$log['status']); ?>"><?php echo senja_escape_html((string)$log['recipient_type'] . ': ' . (string)$log['status']); ?></span>
                      <span class="log-to"><?php echo senja_escape_html((string)$log['recipient_email']); ?></span>
                      <?php if (!empty($log['error_message'])): ?>
                        <span class="log-err"><?php echo senja_escape_html((string)$log['error_message']); ?></span>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </section>
          </div>

          <!-- Right Column: Shipping Confirmation + Payment Verification + Order Status -->
          <aside class="detail-right">
            <!-- 1. Shipping Confirmation Form -->
            <?php if ($isDelivery): ?>
              <section class="detail-card action-card <?php echo $needsShippingConfirm ? 'highlight-warning' : ''; ?>">
                <h2><i class="fas fa-truck"></i> Konfirmasi Ongkos Kirim</h2>
                <?php if ($needsShippingConfirm): ?>
                  <p class="action-hint">Masukkan nominal ongkos kirim. Setelah disimpan, halaman pelanggan otomatis menampilkan total pembayaran final dan membuka tahap unggah bukti transfer.</p>
                <?php else: ?>
                  <p class="action-hint">
                    Status ongkir: <strong><?php echo senja_escape_html($shippingStatusLabels[$shipStatus] ?? $shipStatus); ?></strong>.
                    <?php if (!empty($order['shipping_confirmed_at'])): ?>
                      <br>Dikonfirmasi: <?php echo senja_escape_html((string)$order['shipping_confirmed_at']); ?> (<?php echo senja_escape_html((string)$order['shipping_confirmed_by']); ?>).
                    <?php endif; ?>
                  </p>
                <?php endif; ?>

                <form method="POST" action="order-detail.php?ref=<?php echo rawurlencode((string)$order['order_ref']); ?>" id="shipping-confirm-form">
                  <input type="hidden" name="csrf_token" value="<?php echo senja_escape_html($csrfToken); ?>">
                  <input type="hidden" name="order_ref" value="<?php echo senja_escape_html((string)$order['order_ref']); ?>">
                  <input type="hidden" name="action" value="confirm_shipping">

                  <div class="form-group">
                    <label for="shipping-fee-input">Nominal Ongkos Kirim (Rp) *</label>
                    <input
                      type="number"
                      id="shipping-fee-input"
                      name="shipping_fee"
                      class="form-control"
                      min="0"
                      step="1000"
                      value="<?php echo $shipFee !== null ? (int)$shipFee : ''; ?>"
                      placeholder="Contoh: 45000"
                      required
                    >
                    <small class="help-text">Angka bulat tanpa titik/koma (contoh: 45000 untuk Rp 45.000).</small>
                  </div>

                  <div class="auto-total-box" data-items-subtotal="<?php echo $itemsSubtotal; ?>">
                    <div class="calc-row">
                      <span>Total Harga Produk</span>
                      <strong><?php echo senja_escape_html(senja_format_rupiah($itemsSubtotal)); ?></strong>
                    </div>
                    <div class="calc-row">
                      <span>Ongkos Kirim</span>
                      <strong id="preview-shipping-fee"><?php echo $shipFee !== null ? senja_escape_html(senja_format_rupiah($shipFee)) : 'Rp 0'; ?></strong>
                    </div>
                    <div class="calc-divider"></div>
                    <div class="calc-row calc-total">
                      <span>Total Pembayaran</span>
                      <strong id="preview-grand-total"><?php echo senja_escape_html(senja_format_rupiah($itemsSubtotal + (int)($shipFee ?? 0))); ?></strong>
                    </div>
                  </div>

                  <div class="form-group">
                    <label for="confirm-order-status">Status Pesanan Setelah Konfirmasi</label>
                    <select id="confirm-order-status" name="order_status" class="form-control">
                      <?php foreach ($orderStatusLabels as $stKey => $stLabel): ?>
                        <?php
                          if ($stKey === 'menunggu_konfirmasi' && $order['order_status'] !== 'menunggu_konfirmasi') continue;
                          $selectedDefault = ($needsShippingConfirm && $stKey === 'menunggu_pembayaran')
                              || (!$needsShippingConfirm && $order['order_status'] === $stKey);
                        ?>
                        <option value="<?php echo senja_escape_html($stKey); ?>" <?php echo $selectedDefault ? 'selected' : ''; ?>>
                          <?php echo senja_escape_html($stLabel); ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>

                  <button type="submit" class="btn btn-primary btn-block">
                    <i class="fas fa-check-circle"></i> Simpan Konfirmasi Ongkos Kirim
                  </button>
                </form>
              </section>
            <?php endif; ?>

            <!-- 2. Payment Verification Panel -->
            <section class="detail-card action-card <?php echo $payStatus === 'waiting_verification' ? 'highlight-info' : ''; ?>">
              <h2><i class="fas fa-file-invoice-dollar"></i> Verifikasi Pembayaran</h2>
              <p class="action-hint">
                Status Pembayaran:
                <span class="badge badge-pay-<?php echo senja_escape_html($payStatus); ?>">
                  <?php echo senja_escape_html($paymentStatusLabels[$payStatus] ?? $payStatus); ?>
                </span>
              </p>

              <?php if (!$hasProof): ?>
                <div class="proof-empty-box">
                  <i class="fas fa-receipt"></i>
                  <p>Pelanggan belum mengunggah bukti transfer untuk pesanan ini.</p>
                </div>
              <?php else: ?>
                <div class="proof-preview-card">
                  <div class="proof-meta">
                    <span>Diunggah: <strong><?php echo senja_escape_html((string)$order['payment_proof_uploaded_at']); ?></strong></span>
                    <?php if (!empty($order['payment_verified_at'])): ?>
                      <span>Diverifikasi: <strong><?php echo senja_escape_html((string)$order['payment_verified_at']); ?></strong> (<?php echo senja_escape_html((string)$order['payment_verified_by']); ?>)</span>
                    <?php endif; ?>
                  </div>

                  <?php if ($isProofImage): ?>
                    <a href="<?php echo senja_escape_html($proofUrl); ?>" target="_blank" rel="noopener noreferrer" class="proof-thumb-link">
                      <img src="<?php echo senja_escape_html($proofUrl); ?>" alt="Bukti Transfer <?php echo senja_escape_html((string)$order['order_ref']); ?>" class="proof-thumb-img">
                    </a>
                  <?php else: ?>
                    <div class="proof-pdf-box">
                      <i class="fas fa-file-pdf"></i>
                      <span>Dokumen Bukti Transfer (PDF)</span>
                    </div>
                  <?php endif; ?>

                  <div class="proof-actions-row">
                    <a href="<?php echo senja_escape_html($proofUrl); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-dark btn-sm">
                      <i class="fas fa-external-link-alt"></i> Lihat Penuh
                    </a>
                    <a href="<?php echo senja_escape_html($proofUrl); ?>&amp;download=1" class="btn btn-outline-dark btn-sm">
                      <i class="fas fa-download"></i> Unduh Bukti
                    </a>
                  </div>
                </div>

                <?php if (!empty($order['payment_rejection_reason'])): ?>
                  <div class="alert alert-danger" style="margin-top:12px;">
                    <i class="fas fa-info-circle"></i>
                    <span>Alasan penolakan terakhir: <?php echo senja_escape_html((string)$order['payment_rejection_reason']); ?></span>
                  </div>
                <?php endif; ?>

                <?php if ($payStatus !== 'verified'): ?>
                  <form method="POST" action="order-detail.php?ref=<?php echo rawurlencode((string)$order['order_ref']); ?>" class="verify-approve-form">
                    <input type="hidden" name="csrf_token" value="<?php echo senja_escape_html($csrfToken); ?>">
                    <input type="hidden" name="order_ref" value="<?php echo senja_escape_html((string)$order['order_ref']); ?>">
                    <input type="hidden" name="action" value="verify_payment">
                    <input type="hidden" name="decision" value="approve">
                    <button type="submit" class="btn btn-primary btn-block">
                      <i class="fas fa-check-double"></i> Setujui Pembayaran
                    </button>
                  </form>

                  <form method="POST" action="order-detail.php?ref=<?php echo rawurlencode((string)$order['order_ref']); ?>" class="verify-reject-form">
                    <input type="hidden" name="csrf_token" value="<?php echo senja_escape_html($csrfToken); ?>">
                    <input type="hidden" name="order_ref" value="<?php echo senja_escape_html((string)$order['order_ref']); ?>">
                    <input type="hidden" name="action" value="verify_payment">
                    <input type="hidden" name="decision" value="reject">
                    <div class="form-group" style="margin-top:12px;margin-bottom:8px;">
                      <label for="rejection-reason">Alasan Penolakan (jika menolak bukti)</label>
                      <input type="text" id="rejection-reason" name="rejection_reason" class="form-control" placeholder="Misal: Nominal transfer tidak sesuai atau gambar buram" required>
                    </div>
                    <button type="submit" class="btn btn-danger btn-block">
                      <i class="fas fa-times-circle"></i> Tolak Bukti Pembayaran
                    </button>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
            </section>

            <!-- 3. General Order Status Form -->
            <section class="detail-card action-card">
              <h2><i class="fas fa-tasks"></i> Ubah Status Pesanan</h2>
              <form method="POST" action="order-detail.php?ref=<?php echo rawurlencode((string)$order['order_ref']); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo senja_escape_html($csrfToken); ?>">
                <input type="hidden" name="order_ref" value="<?php echo senja_escape_html((string)$order['order_ref']); ?>">
                <input type="hidden" name="action" value="update_status">

                <div class="form-group">
                  <label for="order-status-select">Status Transaksi</label>
                  <select id="order-status-select" name="order_status" class="form-control">
                    <?php foreach ($orderStatusLabels as $stKey => $stLabel): ?>
                      <?php if ($stKey === 'menunggu_konfirmasi' && $order['order_status'] !== 'menunggu_konfirmasi') continue; ?>
                      <option value="<?php echo senja_escape_html($stKey); ?>" <?php echo $order['order_status'] === $stKey ? 'selected' : ''; ?>>
                        <?php echo senja_escape_html($stLabel); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <button type="submit" class="btn btn-outline-dark btn-block">
                  <i class="fas fa-save"></i> Perbarui Status Pesanan
                </button>
              </form>
            </section>
          </aside>
        </div>
      <?php endif; ?>
    </div>
  </main>

  <script>
    (function () {
      var input = document.getElementById('shipping-fee-input');
      var box = document.querySelector('.auto-total-box');
      var previewFee = document.getElementById('preview-shipping-fee');
      var previewTotal = document.getElementById('preview-grand-total');
      if (!input || !box) return;

      var itemsSubtotal = parseInt(box.getAttribute('data-items-subtotal') || '0', 10) || 0;

      function formatRp(num) {
        return 'Rp ' + Math.max(0, Math.round(num)).toLocaleString('id-ID');
      }

      function updatePreview() {
        var val = parseInt(input.value, 10);
        if (isNaN(val) || val < 0) val = 0;
        if (previewFee) previewFee.textContent = formatRp(val);
        if (previewTotal) previewTotal.textContent = formatRp(itemsSubtotal + val);
      }

      input.addEventListener('input', updatePreview);
      updatePreview();
    })();
  </script>
</body>
</html>
