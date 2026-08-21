USE walletx_db;

ALTER TABLE bill_payments MODIFY COLUMN account_id BIGINT NULL;
ALTER TABLE internet_payments MODIFY COLUMN account_id BIGINT NULL;

CREATE TABLE IF NOT EXISTS walletx_notices (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(160) NOT NULL,
    message TEXT NOT NULL,
    notice_type ENUM('general','maintenance','important','payment') NOT NULL DEFAULT 'general',
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    expires_at DATETIME NULL,
    created_by INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL,
    INDEX idx_notice_status_date (status, expires_at, created_at)
);