<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$config = senja_get_config();
$isConfigured = senja_admin_is_configured($config);
$nextUrl = senja_admin_sanitize_next_url((string)($_GET['next'] ?? $_POST['next'] ?? 'index.php'));

if (senja_admin_is_logged_in()) {
    header('Location: ' . $nextUrl);
    exit;
}

$errorMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isConfigured) {
        $errorMsg = 'Password Admin belum dikonfigurasi pada backend-php/config.local.php.';
    } elseif (!senja_admin_verify_csrf((string)($_POST['csrf_token'] ?? ''))) {
        $errorMsg = 'Sesi formulir tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $username = (string)($_POST['username'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        if (senja_admin_attempt_login($config, $username, $password)) {
            header('Location: ' . $nextUrl);
            exit;
        }
        $errorMsg = 'Username atau password Admin tidak sesuai.';
    }
}

$csrfToken = senja_admin_csrf_token();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login Admin - Senja Resto &amp; Café</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700&family=Raleway:wght@600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="admin.css">
</head>
<body class="admin-login-body">
  <div class="login-card">
    <div class="login-brand">
      <img src="../assets/images/senja-resto-logo.jpg" alt="Senja Resto & Café">
      <h1>Dashboard Admin</h1>
      <p>Senja Resto &amp; Café — Manajemen Pesanan &amp; Ongkos Kirim</p>
    </div>

    <?php if (!$isConfigured): ?>
      <div class="alert alert-warning">
        <i class="fas fa-exclamation-triangle"></i>
        <div>
          <strong>Konfigurasi Admin Belum Aktif</strong><br>
          Setel <code>admin.password_hash</code> (hasil <code>password_hash()</code>) di file <code>backend-php/config.local.php</code> pada server Rumahweb Anda sebelum login.
        </div>
      </div>
    <?php endif; ?>

    <?php if ($errorMsg !== ''): ?>
      <div class="alert alert-danger">
        <i class="fas fa-times-circle"></i>
        <span><?php echo senja_escape_html($errorMsg); ?></span>
      </div>
    <?php endif; ?>

    <form method="POST" action="login.php">
      <input type="hidden" name="csrf_token" value="<?php echo senja_escape_html($csrfToken); ?>">
      <input type="hidden" name="next" value="<?php echo senja_escape_html($nextUrl); ?>">

      <div class="form-group">
        <label for="username">Username Admin</label>
        <input type="text" id="username" name="username" class="form-control" autocomplete="username" required <?php echo !$isConfigured ? 'disabled' : ''; ?>>
      </div>

      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" class="form-control" autocomplete="current-password" required <?php echo !$isConfigured ? 'disabled' : ''; ?>>
      </div>

      <button type="submit" class="btn btn-primary btn-block" <?php echo !$isConfigured ? 'disabled' : ''; ?>>
        <i class="fas fa-sign-in-alt"></i> Masuk ke Dashboard Admin
      </button>
    </form>

    <div class="login-footer">
      <a href="../index.html"><i class="fas fa-arrow-left"></i> Kembali ke Website Utama</a>
    </div>
  </div>
</body>
</html>
