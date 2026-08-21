USE walletx_db;

CREATE TABLE IF NOT EXISTS bank_transfers (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    transaction_id BIGINT NOT NULL,
    user_id INT NOT NULL,
    bank_name VARCHAR(120) NOT NULL,
    account_number VARCHAR(40) NOT NULL,
    account_holder VARCHAR(120) NOT NULL,
    branch VARCHAR(120) NULL,
    amount DECIMAL(14,2) NOT NULL,
    fee DECIMAL(14,2) NOT NULL DEFAULT 0,
    total DECIMAL(14,2) NOT NULL,
    status ENUM('pending','processing','completed','failed') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (transaction_id) REFERENCES transactions(id),
    FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_bank_transfer_user (user_id, created_at)
);
