-- Midtrans Snap metadata. The migration ledger ensures this runs only once.
-- Keep this syntax compatible with MySQL 8.4 and MariaDB.
ALTER TABLE payments
    ADD COLUMN gateway VARCHAR(30) NOT NULL DEFAULT 'internal',
    ADD COLUMN gateway_order_id VARCHAR(50) NULL,
    ADD COLUMN gateway_token VARCHAR(100) NULL,
    ADD COLUMN gateway_redirect_url VARCHAR(500) NULL,
    ADD COLUMN gateway_transaction_id VARCHAR(100) NULL,
    ADD COLUMN gateway_status VARCHAR(40) NULL,
    ADD COLUMN paid_at DATETIME NULL,
    ADD UNIQUE KEY uq_payment_gateway_order (gateway_order_id);
