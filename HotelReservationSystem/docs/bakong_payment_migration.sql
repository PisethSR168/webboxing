-- Select your hotel database before importing this file.
-- This migration is safe to run more than once on MySQL 8 / MariaDB.

CREATE TABLE IF NOT EXISTS payments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT NOT NULL,
    transaction_id VARCHAR(80) NOT NULL,
    amount DECIMAL(12,2) NOT NULL,
    currency VARCHAR(3) NOT NULL DEFAULT 'USD',
    provider VARCHAR(20) NOT NULL DEFAULT 'bakong',
    qr_code TEXT NULL,
    qr_md5 CHAR(32) NULL,
    deeplink TEXT NULL,
    provider_transaction_id VARCHAR(150) NULL,
    status ENUM('pending','paid','failed','cancelled') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payments_transaction_id (transaction_id),
    KEY idx_payments_reservation (reservation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS add_column_if_missing;
DELIMITER $$
CREATE PROCEDURE add_column_if_missing(
    IN table_name_value VARCHAR(64),
    IN column_name_value VARCHAR(64),
    IN column_definition_value TEXT
)
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = table_name_value
          AND COLUMN_NAME = column_name_value
    ) THEN
        SET @alter_sql = CONCAT('ALTER TABLE `', table_name_value, '` ADD COLUMN `', column_name_value, '` ', column_definition_value);
        PREPARE stmt FROM @alter_sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$
DELIMITER ;

CALL add_column_if_missing('payments', 'qr_code', 'TEXT NULL');
CALL add_column_if_missing('payments', 'qr_md5', 'CHAR(32) NULL AFTER `qr_code`');
CALL add_column_if_missing('payments', 'deeplink', 'TEXT NULL');
CALL add_column_if_missing('payments', 'provider_transaction_id', 'VARCHAR(150) NULL');
CALL add_column_if_missing('payments', 'paid_at', 'DATETIME NULL');
CALL add_column_if_missing('reservations', 'payment_status', "ENUM('unpaid','pending','paid','failed','cancelled') NOT NULL DEFAULT 'unpaid'");

DROP PROCEDURE add_column_if_missing;

