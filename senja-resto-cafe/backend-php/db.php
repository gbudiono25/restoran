<?php
/**
 * ============================================================================
 * Senja Resto & Café - Relational Order Database Layer (PDO SQLite & MySQL)
 * ============================================================================
 * Mendukung migrasi aman (ALTER TABLE otomatis) untuk database existing
 * tanpa menghapus pesanan yang sudah tersimpan.
 * ============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

if (!function_exists('senja_db_connect')) {
    function senja_db_connect(array $config): PDO {
        static $pdo = null;
        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $dbCfg = $config['db'] ?? [];
        $driver = strtolower((string)($dbCfg['driver'] ?? 'sqlite'));

        if ($driver === 'mysql') {
            $host = (string)($dbCfg['mysql_host'] ?? 'localhost');
            $port = (int)($dbCfg['mysql_port'] ?? 3306);
            $dbname = (string)($dbCfg['mysql_database'] ?? '');
            $user = (string)($dbCfg['mysql_username'] ?? '');
            $pass = (string)($dbCfg['mysql_password'] ?? '');

            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $dbname);
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false
            ]);
        } else {
            senja_ensure_storage_dir();
            $sqlitePath = (string)($dbCfg['sqlite_path'] ?? (__DIR__ . '/storage/orders.sqlite'));
            $pdo = new PDO('sqlite:' . $sqlitePath, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            ]);
            $pdo->exec('PRAGMA foreign_keys = ON;');
            $pdo->exec('PRAGMA journal_mode = WAL;');
        }

        senja_db_init_schema($pdo, $driver);
        return $pdo;
    }
}

if (!function_exists('senja_db_ensure_columns')) {
    function senja_db_ensure_columns(PDO $pdo, string $driver): void {
        $existingCols = [];

        if ($driver === 'mysql') {
            $rows = $pdo->query("SHOW COLUMNS FROM orders")->fetchAll();
            foreach ($rows as $row) {
                $existingCols[strtolower((string)$row['Field'])] = true;
            }
            $newColumns = [
                'access_token'              => 'VARCHAR(64) NULL',
                'payment_status'            => "VARCHAR(35) NOT NULL DEFAULT 'unpaid'",
                'payment_proof_filename'    => 'VARCHAR(255) NULL',
                'payment_proof_mime'        => 'VARCHAR(80) NULL',
                'payment_proof_uploaded_at' => 'DATETIME NULL',
                'payment_verified_at'       => 'DATETIME NULL',
                'payment_verified_by'       => 'VARCHAR(60) NULL',
                'payment_rejection_reason'  => 'TEXT NULL'
            ];
        } else {
            $rows = $pdo->query("PRAGMA table_info(orders)")->fetchAll();
            foreach ($rows as $row) {
                $existingCols[strtolower((string)$row['name'])] = true;
            }
            $newColumns = [
                'access_token'              => 'TEXT',
                'payment_status'            => "TEXT NOT NULL DEFAULT 'unpaid'",
                'payment_proof_filename'    => 'TEXT',
                'payment_proof_mime'        => 'TEXT',
                'payment_proof_uploaded_at' => 'TEXT',
                'payment_verified_at'       => 'TEXT',
                'payment_verified_by'       => 'TEXT',
                'payment_rejection_reason'  => 'TEXT'
            ];
        }

        foreach ($newColumns as $colName => $colDef) {
            if (empty($existingCols[$colName])) {
                $pdo->exec("ALTER TABLE orders ADD COLUMN {$colName} {$colDef}");
            }
        }

        // Backfill access_token & payment_status untuk pesanan lama yang sudah ada sebelum migrasi
        $missingTokenRows = $pdo->query("SELECT id, shipping_status, payment_status FROM orders WHERE access_token IS NULL OR access_token = ''")->fetchAll();
        if (count($missingTokenRows) > 0) {
            $stmtBackfill = $pdo->prepare("UPDATE orders SET access_token = :tok, payment_status = :pstat WHERE id = :id");
            foreach ($missingTokenRows as $r) {
                $pStat = (string)($r['payment_status'] ?? '');
                if ($pStat === '' || ($pStat === 'unpaid' && $r['shipping_status'] === 'pending_confirmation')) {
                    $pStat = ($r['shipping_status'] === 'pending_confirmation') ? 'waiting_shipping_confirmation' : 'unpaid';
                }
                $stmtBackfill->execute([
                    ':tok'   => bin2hex(random_bytes(16)),
                    ':pstat' => $pStat,
                    ':id'    => (int)$r['id']
                ]);
            }
        }
    }
}

if (!function_exists('senja_db_init_schema')) {
    function senja_db_init_schema(PDO $pdo, string $driver = 'sqlite'): void {
        if ($driver === 'mysql') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS orders (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    order_ref VARCHAR(40) NOT NULL UNIQUE,
                    access_token VARCHAR(64) NULL,
                    idempotency_key VARCHAR(80) NULL UNIQUE,
                    created_at DATETIME NOT NULL,
                    updated_at DATETIME NOT NULL,
                    customer_name VARCHAR(120) NOT NULL,
                    customer_whatsapp VARCHAR(30) NOT NULL,
                    customer_email VARCHAR(160) NULL,
                    order_type VARCHAR(20) NOT NULL,
                    delivery_address TEXT NULL,
                    delivery_lat DOUBLE NULL,
                    delivery_lng DOUBLE NULL,
                    distance_km DOUBLE NULL,
                    notes TEXT NULL,
                    items_subtotal INT NOT NULL,
                    shipping_status VARCHAR(30) NOT NULL,
                    shipping_fee INT NULL,
                    grand_total INT NOT NULL,
                    order_status VARCHAR(40) NOT NULL,
                    payment_status VARCHAR(35) NOT NULL DEFAULT 'unpaid',
                    payment_proof_filename VARCHAR(255) NULL,
                    payment_proof_mime VARCHAR(80) NULL,
                    payment_proof_uploaded_at DATETIME NULL,
                    payment_verified_at DATETIME NULL,
                    payment_verified_by VARCHAR(60) NULL,
                    payment_rejection_reason TEXT NULL,
                    admin_email_status VARCHAR(25) NOT NULL DEFAULT 'pending',
                    admin_email_error TEXT NULL,
                    customer_email_status VARCHAR(25) NOT NULL DEFAULT 'not_applicable',
                    customer_email_error TEXT NULL,
                    shipping_confirmed_at DATETIME NULL,
                    shipping_confirmed_by VARCHAR(60) NULL,
                    INDEX idx_orders_shipping_status (shipping_status),
                    INDEX idx_orders_payment_status (payment_status),
                    INDEX idx_orders_created_at (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS order_items (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    order_id INT UNSIGNED NOT NULL,
                    product_id VARCHAR(80) NOT NULL,
                    product_name VARCHAR(160) NOT NULL,
                    qty INT NOT NULL,
                    unit_price INT NOT NULL,
                    subtotal INT NOT NULL,
                    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS order_email_logs (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    order_id INT UNSIGNED NOT NULL,
                    recipient_type VARCHAR(20) NOT NULL,
                    recipient_email VARCHAR(160) NOT NULL,
                    cc_email VARCHAR(160) NULL,
                    status VARCHAR(25) NOT NULL,
                    error_message TEXT NULL,
                    created_at DATETIME NOT NULL,
                    CONSTRAINT fk_order_email_logs_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            senja_db_ensure_columns($pdo, $driver);
            return;
        }

        // SQLite schema
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_ref TEXT NOT NULL UNIQUE,
                access_token TEXT,
                idempotency_key TEXT UNIQUE,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                customer_name TEXT NOT NULL,
                customer_whatsapp TEXT NOT NULL,
                customer_email TEXT,
                order_type TEXT NOT NULL,
                delivery_address TEXT,
                delivery_lat REAL,
                delivery_lng REAL,
                distance_km REAL,
                notes TEXT,
                items_subtotal INTEGER NOT NULL,
                shipping_status TEXT NOT NULL,
                shipping_fee INTEGER,
                grand_total INTEGER NOT NULL,
                order_status TEXT NOT NULL,
                payment_status TEXT NOT NULL DEFAULT 'unpaid',
                payment_proof_filename TEXT,
                payment_proof_mime TEXT,
                payment_proof_uploaded_at TEXT,
                payment_verified_at TEXT,
                payment_verified_by TEXT,
                payment_rejection_reason TEXT,
                admin_email_status TEXT NOT NULL DEFAULT 'pending',
                admin_email_error TEXT,
                customer_email_status TEXT NOT NULL DEFAULT 'not_applicable',
                customer_email_error TEXT,
                shipping_confirmed_at TEXT,
                shipping_confirmed_by TEXT
            );
        ");

        senja_db_ensure_columns($pdo, $driver);

        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_orders_shipping_status ON orders(shipping_status);");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_orders_payment_status ON orders(payment_status);");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_orders_created_at ON orders(created_at);");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS order_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                product_id TEXT NOT NULL,
                product_name TEXT NOT NULL,
                qty INTEGER NOT NULL,
                unit_price INTEGER NOT NULL,
                subtotal INTEGER NOT NULL,
                FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
            );
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS order_email_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                recipient_type TEXT NOT NULL,
                recipient_email TEXT NOT NULL,
                cc_email TEXT,
                status TEXT NOT NULL,
                error_message TEXT,
                created_at TEXT NOT NULL,
                FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
            );
        ");
    }
}

if (!function_exists('senja_order_hydrate')) {
    function senja_order_hydrate(PDO $pdo, array $order): array {
        $stmtItems = $pdo->prepare('SELECT * FROM order_items WHERE order_id = :oid ORDER BY id ASC');
        $stmtItems->execute([':oid' => (int)$order['id']]);
        $order['items'] = $stmtItems->fetchAll();

        $stmtLogs = $pdo->prepare('SELECT * FROM order_email_logs WHERE order_id = :oid ORDER BY id DESC LIMIT 20');
        $stmtLogs->execute([':oid' => (int)$order['id']]);
        $order['email_logs'] = $stmtLogs->fetchAll();

        return $order;
    }
}

if (!function_exists('senja_order_find_by_ref')) {
    function senja_order_find_by_ref(PDO $pdo, string $orderRef): ?array {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE order_ref = :ref LIMIT 1');
        $stmt->execute([':ref' => trim($orderRef)]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        return senja_order_hydrate($pdo, $row);
    }
}

if (!function_exists('senja_order_find_by_ref_and_token')) {
    function senja_order_find_by_ref_and_token(PDO $pdo, string $orderRef, string $token): ?array {
        $cleanRef = trim($orderRef);
        $cleanToken = trim($token);
        if ($cleanRef === '' || strlen($cleanToken) < 16) {
            return null;
        }
        $order = senja_order_find_by_ref($pdo, $cleanRef);
        if (!$order || empty($order['access_token'])) {
            return null;
        }
        if (!hash_equals((string)$order['access_token'], $cleanToken)) {
            return null;
        }
        return $order;
    }
}

if (!function_exists('senja_order_find_by_idempotency')) {
    function senja_order_find_by_idempotency(PDO $pdo, string $idempotencyKey): ?array {
        $cleanKey = trim($idempotencyKey);
        if ($cleanKey === '') {
            return null;
        }
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE idempotency_key = :key LIMIT 1');
        $stmt->execute([':key' => $cleanKey]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        return senja_order_hydrate($pdo, $row);
    }
}

if (!function_exists('senja_order_create')) {
    function senja_order_create(PDO $pdo, array $orderData, array $items): array {
        $now = date('Y-m-d H:i:s');
        $accessToken = bin2hex(random_bytes(16));
        $initialPaymentStatus = ($orderData['shipping_status'] === 'pending_confirmation')
            ? 'waiting_shipping_confirmation'
            : 'unpaid';

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare("
                INSERT INTO orders (
                    order_ref, access_token, idempotency_key, created_at, updated_at,
                    customer_name, customer_whatsapp, customer_email,
                    order_type, delivery_address, delivery_lat, delivery_lng, distance_km,
                    notes, items_subtotal, shipping_status, shipping_fee, grand_total,
                    order_status, payment_status, admin_email_status, customer_email_status
                ) VALUES (
                    :order_ref, :access_token, :idempotency_key, :created_at, :updated_at,
                    :customer_name, :customer_whatsapp, :customer_email,
                    :order_type, :delivery_address, :delivery_lat, :delivery_lng, :distance_km,
                    :notes, :items_subtotal, :shipping_status, :shipping_fee, :grand_total,
                    :order_status, :payment_status, 'pending', :customer_email_status
                )
            ");

            $stmt->execute([
                ':order_ref'             => $orderData['order_ref'],
                ':access_token'          => $accessToken,
                ':idempotency_key'       => $orderData['idempotency_key'] !== '' ? $orderData['idempotency_key'] : null,
                ':created_at'            => $now,
                ':updated_at'            => $now,
                ':customer_name'         => $orderData['customer_name'],
                ':customer_whatsapp'     => $orderData['customer_whatsapp'],
                ':customer_email'        => $orderData['customer_email'] !== '' ? $orderData['customer_email'] : null,
                ':order_type'            => $orderData['order_type'],
                ':delivery_address'      => $orderData['delivery_address'] !== '' ? $orderData['delivery_address'] : null,
                ':delivery_lat'          => $orderData['delivery_lat'],
                ':delivery_lng'          => $orderData['delivery_lng'],
                ':distance_km'           => $orderData['distance_km'],
                ':notes'                 => $orderData['notes'] !== '' ? $orderData['notes'] : null,
                ':items_subtotal'        => (int)$orderData['items_subtotal'],
                ':shipping_status'       => $orderData['shipping_status'],
                ':shipping_fee'          => $orderData['shipping_fee'],
                ':grand_total'           => (int)$orderData['grand_total'],
                ':order_status'          => $orderData['order_status'],
                ':payment_status'        => $initialPaymentStatus,
                ':customer_email_status' => $orderData['customer_email'] !== '' ? 'pending' : 'not_applicable'
            ]);

            $orderId = (int)$pdo->lastInsertId();

            $stmtItem = $pdo->prepare("
                INSERT INTO order_items (order_id, product_id, product_name, qty, unit_price, subtotal)
                VALUES (:order_id, :product_id, :product_name, :qty, :unit_price, :subtotal)
            ");

            foreach ($items as $item) {
                $stmtItem->execute([
                    ':order_id'     => $orderId,
                    ':product_id'   => $item['id'],
                    ':product_name' => $item['name'],
                    ':qty'          => (int)$item['qty'],
                    ':unit_price'   => (int)$item['unitPrice'],
                    ':subtotal'     => (int)$item['subtotal']
                ]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return senja_order_find_by_ref($pdo, $orderData['order_ref']);
    }
}

if (!function_exists('senja_order_record_email_result')) {
    function senja_order_record_email_result(
        PDO $pdo,
        int $orderId,
        string $orderRef,
        string $recipientType,
        string $toEmail,
        string $ccEmail,
        string $status,
        string $errorMsg,
        array $config = []
    ): void {
        $now = date('Y-m-d H:i:s');
        $safeError = $errorMsg !== '' ? senja_sanitize_error_for_log($errorMsg, $config) : null;

        $stmtLog = $pdo->prepare("
            INSERT INTO order_email_logs (order_id, recipient_type, recipient_email, cc_email, status, error_message, created_at)
            VALUES (:order_id, :recipient_type, :recipient_email, :cc_email, :status, :error_message, :created_at)
        ");
        $stmtLog->execute([
            ':order_id'        => $orderId,
            ':recipient_type'  => $recipientType,
            ':recipient_email' => $toEmail,
            ':cc_email'        => $ccEmail !== '' ? $ccEmail : null,
            ':status'          => $status,
            ':error_message'   => $safeError,
            ':created_at'      => $now
        ]);

        if ($recipientType === 'admin') {
            $stmtUpd = $pdo->prepare("
                UPDATE orders
                SET admin_email_status = :status, admin_email_error = :err, updated_at = :now
                WHERE id = :id
            ");
        } else {
            $stmtUpd = $pdo->prepare("
                UPDATE orders
                SET customer_email_status = :status, customer_email_error = :err, updated_at = :now
                WHERE id = :id
            ");
        }

        $stmtUpd->execute([
            ':status' => $status,
            ':err'    => $safeError,
            ':now'    => $now,
            ':id'     => $orderId
        ]);

        senja_log_email_event($orderRef, $recipientType, $status, $safeError ?? 'OK', $config);
    }
}

if (!function_exists('senja_order_confirm_shipping')) {
    function senja_order_confirm_shipping(
        PDO $pdo,
        string $orderRef,
        int $shippingFee,
        string $newOrderStatus,
        string $adminUsername
    ): array {
        if ($shippingFee < 0) {
            throw new InvalidArgumentException('Ongkos kirim tidak boleh negatif.');
        }

        $allowedStatuses = array_keys(senja_order_status_labels());
        if (!in_array($newOrderStatus, $allowedStatuses, true)) {
            throw new InvalidArgumentException('Status pesanan tidak valid.');
        }

        $order = senja_order_find_by_ref($pdo, $orderRef);
        if (!$order) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }

        // Hitung ulang total pembayaran di server dari items_subtotal database
        $itemsSubtotal = (int)$order['items_subtotal'];
        $recalculatedGrandTotal = $itemsSubtotal + $shippingFee;
        $now = date('Y-m-d H:i:s');

        $currentPaymentStatus = (string)($order['payment_status'] ?? 'waiting_shipping_confirmation');
        $nextPaymentStatus = ($currentPaymentStatus === 'waiting_shipping_confirmation' || $currentPaymentStatus === '')
            ? 'unpaid'
            : $currentPaymentStatus;

        $stmt = $pdo->prepare("
            UPDATE orders
            SET shipping_fee = :shipping_fee,
                shipping_status = 'confirmed',
                grand_total = :grand_total,
                order_status = :order_status,
                payment_status = :payment_status,
                shipping_confirmed_at = :confirmed_at,
                shipping_confirmed_by = :confirmed_by,
                updated_at = :updated_at
            WHERE id = :id
        ");
        $stmt->execute([
            ':shipping_fee'   => $shippingFee,
            ':grand_total'    => $recalculatedGrandTotal,
            ':order_status'   => $newOrderStatus,
            ':payment_status' => $nextPaymentStatus,
            ':confirmed_at'   => $now,
            ':confirmed_by'   => senja_clean_single_line($adminUsername, 60),
            ':updated_at'     => $now,
            ':id'             => (int)$order['id']
        ]);

        return senja_order_find_by_ref($pdo, $orderRef);
    }
}

if (!function_exists('senja_order_record_payment_proof')) {
    function senja_order_record_payment_proof(PDO $pdo, string $orderRef, string $filename, string $mimeType): array {
        $order = senja_order_find_by_ref($pdo, $orderRef);
        if (!$order) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }

        $now = date('Y-m-d H:i:s');
        $stmt = $pdo->prepare("
            UPDATE orders
            SET payment_proof_filename = :fname,
                payment_proof_mime = :mime,
                payment_proof_uploaded_at = :uploaded_at,
                payment_status = 'waiting_verification',
                payment_rejection_reason = NULL,
                order_status = 'menunggu_verifikasi_pembayaran',
                updated_at = :updated_at
            WHERE id = :id
        ");
        $stmt->execute([
            ':fname'       => basename($filename),
            ':mime'        => senja_clean_single_line($mimeType, 80),
            ':uploaded_at' => $now,
            ':updated_at'  => $now,
            ':id'          => (int)$order['id']
        ]);

        return senja_order_find_by_ref($pdo, $orderRef);
    }
}

if (!function_exists('senja_order_verify_payment')) {
    function senja_order_verify_payment(
        PDO $pdo,
        string $orderRef,
        string $decision,
        string $rejectionReason,
        string $adminUsername
    ): array {
        $order = senja_order_find_by_ref($pdo, $orderRef);
        if (!$order) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }

        $now = date('Y-m-d H:i:s');

        if ($decision === 'approve') {
            $stmt = $pdo->prepare("
                UPDATE orders
                SET payment_status = 'verified',
                    order_status = 'dikonfirmasi',
                    payment_verified_at = :verified_at,
                    payment_verified_by = :verified_by,
                    payment_rejection_reason = NULL,
                    updated_at = :updated_at
                WHERE id = :id
            ");
            $stmt->execute([
                ':verified_at' => $now,
                ':verified_by' => senja_clean_single_line($adminUsername, 60),
                ':updated_at'  => $now,
                ':id'          => (int)$order['id']
            ]);
        } elseif ($decision === 'reject') {
            $cleanReason = mb_substr(trim($rejectionReason), 0, 500);
            if ($cleanReason === '') {
                throw new InvalidArgumentException('Alasan penolakan bukti pembayaran wajib diisi.');
            }
            $stmt = $pdo->prepare("
                UPDATE orders
                SET payment_status = 'rejected',
                    order_status = 'menunggu_pembayaran',
                    payment_verified_at = :verified_at,
                    payment_verified_by = :verified_by,
                    payment_rejection_reason = :reason,
                    updated_at = :updated_at
                WHERE id = :id
            ");
            $stmt->execute([
                ':verified_at' => $now,
                ':verified_by' => senja_clean_single_line($adminUsername, 60),
                ':reason'      => $cleanReason,
                ':updated_at'  => $now,
                ':id'          => (int)$order['id']
            ]);
        } else {
            throw new InvalidArgumentException('Keputusan verifikasi tidak valid.');
        }

        return senja_order_find_by_ref($pdo, $orderRef);
    }
}

if (!function_exists('senja_order_update_status')) {
    function senja_order_update_status(PDO $pdo, string $orderRef, string $newOrderStatus): array {
        $allowedStatuses = array_keys(senja_order_status_labels());
        if (!in_array($newOrderStatus, $allowedStatuses, true)) {
            throw new InvalidArgumentException('Status pesanan tidak valid.');
        }

        $order = senja_order_find_by_ref($pdo, $orderRef);
        if (!$order) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }

        $stmt = $pdo->prepare("UPDATE orders SET order_status = :status, updated_at = :now WHERE id = :id");
        $stmt->execute([
            ':status' => $newOrderStatus,
            ':now'    => date('Y-m-d H:i:s'),
            ':id'     => (int)$order['id']
        ]);

        return senja_order_find_by_ref($pdo, $orderRef);
    }
}

if (!function_exists('senja_order_list')) {
    function senja_order_list(PDO $pdo, string $filter = 'all', string $search = ''): array {
        $where = [];
        $params = [];

        if ($filter === 'pending_shipping') {
            $where[] = "shipping_status = 'pending_confirmation'";
        } elseif ($filter === 'waiting_payment_verification') {
            $where[] = "payment_status = 'waiting_verification'";
        } elseif ($filter === 'confirmed_shipping') {
            $where[] = "shipping_status IN ('confirmed', 'fixed')";
        } elseif ($filter === 'email_failed') {
            $where[] = "(admin_email_status IN ('failed', 'not_configured') OR customer_email_status = 'failed')";
        }

        $cleanSearch = trim($search);
        if ($cleanSearch !== '') {
            $where[] = "(order_ref LIKE :q OR customer_name LIKE :q OR customer_whatsapp LIKE :q)";
            $params[':q'] = '%' . $cleanSearch . '%';
        }

        $sql = 'SELECT * FROM orders';
        if (count($where) > 0) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT 200';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}

if (!function_exists('senja_order_dashboard_counts')) {
    function senja_order_dashboard_counts(PDO $pdo): array {
        $counts = [
            'total'                        => 0,
            'pending_shipping'             => 0,
            'waiting_payment_verification' => 0,
            'confirmed_shipping'           => 0,
            'email_failed'                 => 0
        ];

        $row = $pdo->query("
            SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN shipping_status = 'pending_confirmation' THEN 1 ELSE 0 END) AS pending_shipping,
                SUM(CASE WHEN payment_status = 'waiting_verification' THEN 1 ELSE 0 END) AS waiting_payment_verification,
                SUM(CASE WHEN shipping_status IN ('confirmed', 'fixed') THEN 1 ELSE 0 END) AS confirmed_shipping,
                SUM(CASE WHEN admin_email_status IN ('failed', 'not_configured') OR customer_email_status = 'failed' THEN 1 ELSE 0 END) AS email_failed
            FROM orders
        ")->fetch();

        if ($row) {
            $counts['total'] = (int)($row['total'] ?? 0);
            $counts['pending_shipping'] = (int)($row['pending_shipping'] ?? 0);
            $counts['waiting_payment_verification'] = (int)($row['waiting_payment_verification'] ?? 0);
            $counts['confirmed_shipping'] = (int)($row['confirmed_shipping'] ?? 0);
            $counts['email_failed'] = (int)($row['email_failed'] ?? 0);
        }

        return $counts;
    }
}
