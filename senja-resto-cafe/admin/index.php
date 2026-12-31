<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once dirname(__DIR__) . '/backend-php/db.php';

senja_admin_require_login();

$config = senja_get_config();
$pdo = senja_db_connect($config);

$filter = (string)($_GET['filter'] ?? 'all');
$allowedFilters = ['all', 'pending_shipping', 'waiting_payment_verification', 'confirmed_shipping', 'email_failed'];
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

$search = trim((string)($_GET['q'] ?? ''));
$counts = senja_order_dashboard_counts($pdo);
$orders = senja_order_list($pdo, $filter, $search);

$orderTypeLabels = senja_order_type_labels();
$orderStatusLabels = senja_order_status_labels();
$paymentStatusLabels = senja_payment_status_labels();
$currentUser = senja_admin_current_user();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard Pesanan Admin - Senja Resto &amp; Café</title>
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
        <span class="admin-user-pill"><i class="fas fa-user-shield"></i> <?php echo senja_escape_html($currentUser); ?></span>
        <a href="../index.html" class="btn btn-outline-light btn-sm" target="_blank"><i class="fas fa-external-link-alt"></i> Website</a>
        <a href="logout.php" class="btn btn-danger-soft btn-sm"><i class="fas fa-sign-out-alt"></i> Keluar</a>
      </div>
    </div>
  </header>

  <main class="admin-main">
    <div class="admin-container">
      <div class="page-title-bar">
        <div>
          <h1>Daftar Pesanan Online</h1>
          <p>Pantau pesanan masuk, konfirmasi ongkos kirim (&gt; 3 km), verifikasi bukti transfer pelanggan, dan cek status email.</p>
        </div>
      </div>

      <!-- KPI Cards -->
      <section class="kpi-grid kpi-grid-5">
        <a href="index.php?filter=all" class="kpi-card <?php echo $filter === 'all' ? 'active' : ''; ?>">
          <span class="kpi-label">Total Pesanan</span>
          <strong class="kpi-value"><?php echo $counts['total']; ?></strong>
        </a>
        <a href="index.php?filter=pending_shipping" class="kpi-card kpi-warning <?php echo $filter === 'pending_shipping' ? 'active' : ''; ?>">
          <span class="kpi-label">Konfirmasi Ongkir</span>
          <strong class="kpi-value"><?php echo $counts['pending_shipping']; ?></strong>
        </a>
        <a href="index.php?filter=waiting_payment_verification" class="kpi-card kpi-info <?php echo $filter === 'waiting_payment_verification' ? 'active' : ''; ?>">
          <span class="kpi-label">Verifikasi Pembayaran</span>
          <strong class="kpi-value"><?php echo $counts['waiting_payment_verification']; ?></strong>
        </a>
        <a href="index.php?filter=confirmed_shipping" class="kpi-card kpi-success <?php echo $filter === 'confirmed_shipping' ? 'active' : ''; ?>">
          <span class="kpi-label">Ongkir Terkonfirmasi</span>
          <strong class="kpi-value"><?php echo $counts['confirmed_shipping']; ?></strong>
        </a>
        <a href="index.php?filter=email_failed" class="kpi-card kpi-danger <?php echo $filter === 'email_failed' ? 'active' : ''; ?>">
          <span class="kpi-label">Email Perlu Cek</span>
          <strong class="kpi-value"><?php echo $counts['email_failed']; ?></strong>
        </a>
      </section>

      <!-- Filter & Search Bar -->
      <section class="toolbar-card">
        <div class="filter-tabs">
          <a href="index.php?filter=all" class="filter-tab <?php echo $filter === 'all' ? 'active' : ''; ?>">Semua</a>
          <a href="index.php?filter=pending_shipping" class="filter-tab <?php echo $filter === 'pending_shipping' ? 'active' : ''; ?>">
            Perlu Konfirmasi Ongkir
            <?php if ($counts['pending_shipping'] > 0): ?>
              <span class="tab-count"><?php echo $counts['pending_shipping']; ?></span>
            <?php endif; ?>
          </a>
          <a href="index.php?filter=waiting_payment_verification" class="filter-tab <?php echo $filter === 'waiting_payment_verification' ? 'active' : ''; ?>">
            Verifikasi Pembayaran
            <?php if ($counts['waiting_payment_verification'] > 0): ?>
              <span class="tab-count tab-count-info"><?php echo $counts['waiting_payment_verification']; ?></span>
            <?php endif; ?>
          </a>
          <a href="index.php?filter=confirmed_shipping" class="filter-tab <?php echo $filter === 'confirmed_shipping' ? 'active' : ''; ?>">Ongkir Terkonfirmasi</a>
          <a href="index.php?filter=email_failed" class="filter-tab <?php echo $filter === 'email_failed' ? 'active' : ''; ?>">Email Gagal</a>
        </div>

        <form method="GET" action="index.php" class="search-form">
          <input type="hidden" name="filter" value="<?php echo senja_escape_html($filter); ?>">
          <input type="text" name="q" value="<?php echo senja_escape_html($search); ?>" placeholder="Cari No. Ref, nama, atau WhatsApp..." class="form-control">
          <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i> Cari</button>
        </form>
      </section>

      <!-- Orders Table -->
      <section class="table-card">
        <?php if (count($orders) === 0): ?>
          <div class="empty-table">
            <i class="fas fa-inbox"></i>
            <h3>Belum Ada Pesanan pada Filter Ini</h3>
            <p>Pesanan baru yang dikirim dari halaman Checkout akan otomatis tercatat di sini.</p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="orders-table">
              <thead>
                <tr>
                  <th>No. Referensi &amp; Waktu</th>
                  <th>Pembeli</th>
                  <th>Jenis &amp; Jarak</th>
                  <th>Ongkos Kirim</th>
                  <th>Total Pembayaran</th>
                  <th>Pembayaran</th>
                  <th>Status Pesanan</th>
                  <th>Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($orders as $order): ?>
                  <?php
                    $shipStatus = (string)$order['shipping_status'];
                    $shipFee = $order['shipping_fee'] !== null ? (int)$order['shipping_fee'] : null;
                    $payStatus = (string)($order['payment_status'] ?? ($shipStatus === 'pending_confirmation' ? 'waiting_shipping_confirmation' : 'unpaid'));
                  ?>
                  <tr>
                    <td>
                      <strong class="ref-code"><?php echo senja_escape_html((string)$order['order_ref']); ?></strong>
                      <div class="cell-sub"><?php echo senja_escape_html(date('d M Y, H:i', strtotime((string)$order['created_at']))); ?> WIB</div>
                    </td>
                    <td>
                      <strong><?php echo senja_escape_html((string)$order['customer_name']); ?></strong>
                      <div class="cell-sub"><i class="fab fa-whatsapp"></i> <?php echo senja_escape_html((string)$order['customer_whatsapp']); ?></div>
                      <?php if (!empty($order['customer_email'])): ?>
                        <div class="cell-sub"><i class="fas fa-envelope"></i> <?php echo senja_escape_html((string)$order['customer_email']); ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span><?php echo senja_escape_html($orderTypeLabels[$order['order_type']] ?? (string)$order['order_type']); ?></span>
                      <?php if ($order['order_type'] === 'delivery'): ?>
                        <div class="cell-sub">Jarak: <?php echo senja_escape_html(senja_format_km($order['distance_km'] !== null ? (float)$order['distance_km'] : null)); ?></div>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if ($shipStatus === 'pending_confirmation'): ?>
                        <span class="badge badge-warning">Menunggu Konfirmasi</span>
                      <?php elseif ($shipStatus === 'confirmed'): ?>
                        <strong><?php echo senja_escape_html(senja_format_rupiah((int)$shipFee)); ?></strong>
                        <div class="cell-sub text-success">Terkonfirmasi</div>
                      <?php elseif ($shipStatus === 'fixed'): ?>
                        <strong><?php echo senja_escape_html(senja_format_rupiah((int)$shipFee)); ?></strong>
                        <div class="cell-sub">Tarif Tetap &le; 3 km</div>
                      <?php else: ?>
                        <span>Rp 0</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <strong><?php echo senja_escape_html(senja_format_rupiah((int)$order['grand_total'])); ?></strong>
                      <div class="cell-sub">Produk: <?php echo senja_escape_html(senja_format_rupiah((int)$order['items_subtotal'])); ?></div>
                    </td>
                    <td>
                      <span class="badge badge-pay-<?php echo senja_escape_html($payStatus); ?>">
                        <?php echo senja_escape_html($paymentStatusLabels[$payStatus] ?? $payStatus); ?>
                      </span>
                    </td>
                    <td>
                      <span class="badge badge-status-<?php echo senja_escape_html((string)$order['order_status']); ?>">
                        <?php echo senja_escape_html($orderStatusLabels[$order['order_status']] ?? (string)$order['order_status']); ?>
                      </span>
                    </td>
                    <td>
                      <a href="order-detail.php?ref=<?php echo rawurlencode((string)$order['order_ref']); ?>" class="btn btn-primary btn-sm">
                        <?php if ($shipStatus === 'pending_confirmation'): ?>
                          <i class="fas fa-truck"></i> Konfirmasi Ongkir
                        <?php elseif ($payStatus === 'waiting_verification'): ?>
                          <i class="fas fa-file-invoice-dollar"></i> Verifikasi Bayar
                        <?php else: ?>
                          <i class="fas fa-eye"></i> Detail
                        <?php endif; ?>
                      </a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </main>
</body>
</html>
