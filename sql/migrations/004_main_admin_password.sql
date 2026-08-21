USE walletx_db;

UPDATE admins
SET name = 'WalletX Administrator',
    status = 'active',
    role = 'main_admin',
    is_system = 1,
    password_hash = '$2y$10$cAQB/xezuPGpQjeDzVsTFuv0phIR7K91edVmIFGKy8hEXy0xj5Pkm'
WHERE email = 'admin@walletx.com';