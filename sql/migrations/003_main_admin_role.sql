USE walletx_db;

ALTER TABLE admins MODIFY COLUMN role ENUM('admin','main_admin') NOT NULL DEFAULT 'admin';
UPDATE admins SET role = 'main_admin', is_system = 1 WHERE email = 'admin@walletx.com';
UPDATE admins SET role = 'admin', is_system = 0 WHERE email IN ('admin2@walletx.com', 'admin3@walletx.com');