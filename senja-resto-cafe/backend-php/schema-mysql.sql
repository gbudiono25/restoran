-- ============================================================================
-- Senja Resto & Café - Skema Database MySQL (Sinkron dengan SQLite)
-- ============================================================================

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
