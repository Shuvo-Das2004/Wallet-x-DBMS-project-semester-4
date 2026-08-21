USE walletx_db;

CREATE TABLE IF NOT EXISTS service_settings (
    service_key VARCHAR(80) PRIMARY KEY,
    status ENUM('enabled','disabled') NOT NULL DEFAULT 'enabled',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);