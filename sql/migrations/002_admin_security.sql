USE walletx_db;

ALTER TABLE users ADD COLUMN role ENUM('user') NOT NULL DEFAULT 'user' AFTER password_hash;
ALTER TABLE users MODIFY COLUMN mobile VARCHAR(20) NULL;

ALTER TABLE admins
    ADD COLUMN mobile VARCHAR(20) NULL AFTER email,
    ADD COLUMN status ENUM('active','blocked') NOT NULL DEFAULT 'active' AFTER password_hash,
    ADD COLUMN role ENUM('admin','main_admin') NOT NULL DEFAULT 'admin' AFTER status,
    ADD COLUMN is_system TINYINT(1) NOT NULL DEFAULT 0 AFTER role,
    ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at;

CREATE TABLE IF NOT EXISTS admin_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NULL,
    action VARCHAR(120) NOT NULL,
    target VARCHAR(160) NOT NULL,
    details VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL,
    INDEX idx_admin_logs_date (created_at)
);