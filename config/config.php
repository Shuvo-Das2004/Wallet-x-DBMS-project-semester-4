<?php
defined('DB_HOST') || define('DB_HOST', '127.0.0.1');
defined('DB_NAME') || define('DB_NAME', 'walletx_db');
defined('DB_USER') || define('DB_USER', 'root');
defined('DB_PASS') || define('DB_PASS', '');
defined('APP_NAME') || define('APP_NAME', 'WalletX');
defined('APP_URL') || define('APP_URL', '/walletx');

date_default_timezone_set('Asia/Dhaka');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('walletx_session');
    session_cache_limiter('nocache');
    session_start();
}

try {
    $pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    $pdo = null;
    $db_error = 'Database connection unavailable. Import sql/walletx_db.sql and check XAMPP MySQL.';
}

if ($pdo instanceof PDO) {
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN role ENUM('user') NOT NULL DEFAULT 'user' AFTER password_hash");
    } catch (PDOException $e) {
        // User role already exists on upgraded installations.
    }
    try {
        $pdo->exec("ALTER TABLE bill_payments MODIFY COLUMN account_id BIGINT NULL");
    } catch (PDOException $e) {
        // Existing installations can apply sql/migrations/005_services_notices.sql.
    }
    try {
        $pdo->exec("ALTER TABLE internet_payments MODIFY COLUMN account_id BIGINT NULL");
    } catch (PDOException $e) {
        // Existing installations can apply sql/migrations/005_services_notices.sql.
    }
    try {
        $pdo->exec("ALTER TABLE users MODIFY COLUMN mobile VARCHAR(20) NULL");
    } catch (PDOException $e) {
        // Existing installations can apply sql/migrations/002_admin_security.sql instead.
    }
    try {
        $pdo->exec("ALTER TABLE admins ADD COLUMN mobile VARCHAR(20) NULL AFTER email, ADD COLUMN status ENUM('active','blocked') NOT NULL DEFAULT 'active' AFTER password_hash, ADD COLUMN role ENUM('admin','super_admin') NOT NULL DEFAULT 'admin' AFTER status, ADD COLUMN is_system TINYINT(1) NOT NULL DEFAULT 0 AFTER role, ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at");
    } catch (PDOException $e) {
        // Columns already exist on upgraded installations.
    }
    try {
        $pdo->exec("ALTER TABLE admins MODIFY COLUMN role ENUM('admin','main_admin') NOT NULL DEFAULT 'admin'");
        $pdo->exec("UPDATE admins SET role = 'main_admin' WHERE email = 'admin@walletx.com'");
    } catch (PDOException $e) {
        // Existing installations can apply sql/migrations/003_main_admin_role.sql instead.
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS admin_logs (id BIGINT AUTO_INCREMENT PRIMARY KEY, admin_id INT NULL, action VARCHAR(120) NOT NULL, target VARCHAR(160) NOT NULL, details VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL, INDEX idx_admin_logs_date (created_at))");
    } catch (PDOException $e) {
        // Logging remains available through the legacy file while setup is incomplete.
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS walletx_notices (id BIGINT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(160) NOT NULL, message TEXT NOT NULL, notice_type ENUM('general','maintenance','important','payment') NOT NULL DEFAULT 'general', status ENUM('active','inactive') NOT NULL DEFAULT 'active', expires_at DATETIME NULL, created_by INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL, INDEX idx_notice_status_date (status, expires_at, created_at))");
    } catch (PDOException $e) {
        // Notices can be added with sql/migrations/005_services_notices.sql.
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS service_settings (service_key VARCHAR(80) PRIMARY KEY, status ENUM('enabled','disabled') NOT NULL DEFAULT 'enabled', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
    } catch (PDOException $e) {
        // Service settings can be added with sql/migrations/006_service_settings.sql.
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS feature_settings (feature_key VARCHAR(80) PRIMARY KEY, status ENUM('enabled','disabled') NOT NULL DEFAULT 'enabled', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
    } catch (PDOException $e) {
        // Feature settings can be added with sql/migrations/007_feature_settings.sql.
    }
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS bank_transfers (id BIGINT AUTO_INCREMENT PRIMARY KEY, transaction_id BIGINT NOT NULL, user_id INT NOT NULL, bank_name VARCHAR(120) NOT NULL, account_number VARCHAR(40) NOT NULL, account_holder VARCHAR(120) NOT NULL, branch VARCHAR(120) NULL, amount DECIMAL(14,2) NOT NULL, fee DECIMAL(14,2) NOT NULL DEFAULT 0, total DECIMAL(14,2) NOT NULL, status ENUM('pending','processing','completed','failed') NOT NULL DEFAULT 'pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (transaction_id) REFERENCES transactions(id), FOREIGN KEY (user_id) REFERENCES users(id), INDEX idx_bank_transfer_user (user_id, created_at))");
    } catch (PDOException $e) {
        // Existing installations can apply sql/migrations/001_bank_transfers.sql.
    }
    try {
        $seedAdmins = [
            ['WalletX Administrator', 'admin@walletx.com', '01811111111', '$2y$10$cAQB/xezuPGpQjeDzVsTFuv0phIR7K91edVmIFGKy8hEXy0xj5Pkm', 'main_admin'],
            ['WalletX Administrator 2', 'admin2@walletx.com', '01822222222', '$2y$10$mWxUUZs6yfVsOcorUqJvLuOpamHSPq5Pwm2Maev2L.5lw15b5QidO', 'admin'],
            ['WalletX Administrator 3', 'admin3@walletx.com', '01833333333', '$2y$10$ideQLSUbJKAT3/2wsmKbCuE2pEGWAn1GjYJyvmZk.fEx1zbbg1W36', 'admin'],
        ];
        $seed = $pdo->prepare("INSERT INTO admins (name, email, mobile, password_hash, status, role, is_system) VALUES (?, ?, ?, ?, 'active', ?, ?)");
        foreach ($seedAdmins as [$name, $email, $mobile, $passwordHash, $role]) {
            $exists = $pdo->prepare('SELECT id FROM admins WHERE email = ? LIMIT 1');
            $exists->execute([$email]);
            if (!$exists->fetchColumn()) {
                $seed->execute([$name, $email, $mobile, $passwordHash, $role, $role === 'main_admin' ? 1 : 0]);
            }
            $roleUpdate = $pdo->prepare('UPDATE admins SET role = ?, is_system = ? WHERE email = ?');
            $roleUpdate->execute([$role, $role === 'main_admin' ? 1 : 0, $email]);
        }
    } catch (PDOException $e) {
        // The application can still start when an older schema needs its migration imported.
    }
}

if (!function_exists('walletx_controls_path')) {
    function walletx_controls_path(): string {
        return __DIR__ . '/walletx_controls.php';
    }
}

if (!function_exists('walletx_default_controls')) {
    function walletx_default_controls(): array {
        return [
            'maintenance_mode' => false,
            'app_name' => 'WalletX',
            'default_currency' => 'BDT',
            'service_send_money' => true,
            'service_bank_transfer' => true,
            'service_mobile_recharge' => true,
            'service_bill_payments' => true,
            'service_electricity' => true,
            'service_gas' => true,
            'service_water' => true,
            'service_internet' => true,
            'service_tv' => true,
            'service_education_fee' => true,
            'service_add_money' => true,
            'service_transport' => true,
            'feature_dashboard' => true,
            'feature_send_money' => true,
            'feature_recharge' => true,
            'feature_bills' => true,
            'feature_education' => true,
            'feature_transport' => true,
            'feature_ledger' => true,
            'system_notice' => 'WalletX is running normally.',
        ];
    }
}

if (!function_exists('walletx_load_controls')) {
    function walletx_load_controls(): array {
        $path = walletx_controls_path();
        $controls = walletx_default_controls();

        if (file_exists($path)) {
            $fileControls = @include $path;
            if (is_array($fileControls)) {
                $controls = array_merge($controls, $fileControls);
            }
        }

        global $pdo;
        if ($pdo instanceof PDO) {
            try {
                $serviceRows = $pdo->query('SELECT service_key, status FROM service_settings')->fetchAll();
                foreach ($serviceRows as $row) {
                    $controls[$row['service_key']] = $row['status'] === 'enabled';
                }

                $featureRows = $pdo->query('SELECT feature_key, status FROM feature_settings')->fetchAll();
                foreach ($featureRows as $row) {
                    $controls[$row['feature_key']] = $row['status'] === 'enabled';
                }
            } catch (PDOException $e) {
                // Fall back to the file-backed settings when the optional status tables are unavailable.
            }
        }

        foreach ($controls as $key => $value) {
            if (str_starts_with((string) $key, 'service_') || str_starts_with((string) $key, 'feature_')) {
                $controls[$key] = (bool) $value;
            }
        }

        return $controls;
    }
}

if (!function_exists('walletx_save_controls')) {
    function walletx_save_controls(array $controls): void {
        $path = walletx_controls_path();
        $payload = "<?php\nreturn " . var_export(array_merge(walletx_default_controls(), $controls), true) . ";\n";
        $directory = dirname($path);
        $temporaryPath = tempnam($directory, 'walletx_controls_');

        if ($temporaryPath === false || file_put_contents($temporaryPath, $payload, LOCK_EX) === false) {
            if ($temporaryPath !== false && file_exists($temporaryPath)) unlink($temporaryPath);
            throw new RuntimeException('WalletX service settings could not be saved. Check config folder permissions.');
        }

        if (file_exists($path)) {
            @unlink($path);
        }

        if (!@rename($temporaryPath, $path)) {
            if (file_exists($temporaryPath)) unlink($temporaryPath);
            throw new RuntimeException('WalletX service settings could not be updated on this system.');
        }

        global $pdo;
        if ($pdo instanceof PDO) {
            try {
                $query = $pdo->prepare('INSERT INTO service_settings (service_key, status) VALUES (?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)');
                foreach ($controls as $key => $value) {
                    if (str_starts_with($key, 'service_')) $query->execute([$key, $value ? 'enabled' : 'disabled']);
                }
            } catch (PDOException $e) {
                throw new RuntimeException('WalletX service settings could not be saved to the database.');
            }
        }
    }
}

if (!function_exists('walletx_setting')) {
    function walletx_setting(string $key, mixed $default = null): mixed {
        $controls = walletx_load_controls();
        global $pdo;
        if ($pdo instanceof PDO && str_starts_with($key, 'service_')) {
            try {
                $q = $pdo->prepare('SELECT status FROM service_settings WHERE service_key = ? LIMIT 1');
                $q->execute([$key]);
                $status = $q->fetchColumn();
                if ($status !== false) return $status === 'enabled';
            } catch (PDOException $e) {
                // Fall back to the controls file when the optional table is unavailable.
            }
        }
        if ($pdo instanceof PDO && str_starts_with($key, 'feature_')) {
            try {
                $q = $pdo->prepare('SELECT status FROM feature_settings WHERE feature_key = ? LIMIT 1');
                $q->execute([$key]);
                $status = $q->fetchColumn();
                if ($status !== false) return $status === 'enabled';
            } catch (PDOException $e) {
                // Fall back to the controls file when the optional table is unavailable.
            }
        }
        return array_key_exists($key, $controls) ? $controls[$key] : $default;
    }
}

if (!function_exists('walletx_service_controls')) {
    function walletx_service_controls(): array {
        $controls = walletx_load_controls();
        global $pdo;
        if ($pdo instanceof PDO) {
            try {
                $rows = $pdo->query('SELECT service_key, status FROM service_settings')->fetchAll();
                foreach ($rows as $row) $controls[$row['service_key']] = $row['status'] === 'enabled';
            } catch (PDOException $e) {
                // Use the controls file when the optional service table is unavailable.
            }
        }
        return $controls;
    }
}

if (!function_exists('walletx_feature_controls')) {
    function walletx_feature_controls(): array {
        $controls = walletx_load_controls();
        global $pdo;
        if ($pdo instanceof PDO) {
            try {
                $rows = $pdo->query('SELECT feature_key, status FROM feature_settings')->fetchAll();
                foreach ($rows as $row) $controls[$row['feature_key']] = $row['status'] === 'enabled';
            } catch (PDOException $e) {
                // Use the controls file when the optional feature table is unavailable.
            }
        }
        return $controls;
    }
}

if (!function_exists('walletx_set_feature_status')) {
    function walletx_set_feature_status(string $key, bool $enabled): void {
        if (!preg_match('/^feature_[a-z0-9_]+$/', $key)) throw new InvalidArgumentException('Invalid feature setting.');
        global $pdo;
        if (!$pdo instanceof PDO) throw new RuntimeException('Database connection unavailable.');

        $q = $pdo->prepare('INSERT INTO feature_settings (feature_key, status) VALUES (?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)');
        $q->execute([$key, $enabled ? 'enabled' : 'disabled']);

        $verify = $pdo->prepare('SELECT status FROM feature_settings WHERE feature_key = ? LIMIT 1');
        $verify->execute([$key]);
        $current = $verify->fetchColumn();
        if ($current !== ($enabled ? 'enabled' : 'disabled')) {
            throw new RuntimeException('Feature status was not updated in the database.');
        }

        $controls = walletx_load_controls();
        $controls[$key] = $enabled;
        walletx_save_controls($controls);
    }
}

if (!function_exists('walletx_set_service_status')) {
    function walletx_set_service_status(string $key, bool $enabled): void {
        if (!preg_match('/^service_[a-z0-9_]+$/', $key)) {
            throw new InvalidArgumentException('Invalid service setting.');
        }
        global $pdo;
        if (!$pdo instanceof PDO) {
            throw new RuntimeException('Database connection unavailable.');
        }

        $q = $pdo->prepare('INSERT INTO service_settings (service_key, status) VALUES (?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)');
        $q->execute([$key, $enabled ? 'enabled' : 'disabled']);

        $verify = $pdo->prepare('SELECT status FROM service_settings WHERE service_key = ? LIMIT 1');
        $verify->execute([$key]);
        $current = $verify->fetchColumn();
        if ($current !== ($enabled ? 'enabled' : 'disabled')) {
            throw new RuntimeException('Service status was not updated in the database.');
        }

        $controls = walletx_load_controls();
        $controls[$key] = $enabled;
        walletx_save_controls($controls);
    }
}

if (!function_exists('walletx_log_admin_action')) {
    function walletx_log_admin_action(string $action, string $target, string $details = ''): void {
        $adminName = 'system';
        if (!empty($_SESSION['admin_id']) && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
            $q = $GLOBALS['pdo']->prepare('SELECT name FROM admins WHERE id = ?');
            $q->execute([$_SESSION['admin_id']]);
            $admin = $q->fetch();
            if ($admin) {
                $adminName = $admin['name'];
            }
        }

        if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
            try {
                $q = $GLOBALS['pdo']->prepare('INSERT INTO admin_logs (admin_id, action, target, details) VALUES (?, ?, ?, ?)');
                $q->execute([!empty($_SESSION['admin_id']) ? (int)$_SESSION['admin_id'] : null, $action, $target, $details]);
            } catch (PDOException $e) {
                // Keep the legacy file fallback below for partially migrated databases.
            }
        }

        $entry = date('Y-m-d H:i:s') . ' | ' . $adminName . ' | ' . $action . ' | ' . $target . ' | ' . $details . PHP_EOL;
        $logPath = __DIR__ . '/audit.log';
        file_put_contents($logPath, $entry, FILE_APPEND | LOCK_EX);
    }
}

if (!function_exists('walletx_maintenance_active')) {
    function walletx_maintenance_active(): bool {
        return (bool) walletx_setting('maintenance_mode', false);
    }
}

if (!function_exists('walletx_require_service')) {
    function walletx_require_service(string $key, string $label, string $redirect = '/user/dashboard.php'): void {
        if ($key !== 'service_bill_payments' && in_array($key, ['service_electricity', 'service_gas', 'service_water', 'service_internet', 'service_tv', 'service_education_fee', 'service_transport'], true) && !walletx_setting('service_bill_payments', true)) {
            flash('error', 'Bill Payments are temporarily unavailable. Please try again later.');
            redirect($redirect);
        }
        if (!walletx_setting($key, true)) {
            flash('error', $label . ' is temporarily unavailable. Please try again later.');
            redirect($redirect);
        }
    }
}

$walletx_controls = walletx_load_controls();
if ($pdo instanceof PDO) {
    try {
        $defaultControls = walletx_default_controls();
        $serviceSeed = $pdo->prepare('INSERT IGNORE INTO service_settings (service_key, status) VALUES (?, ?)');
        foreach ($defaultControls as $key => $value) {
            if (str_starts_with($key, 'service_')) $serviceSeed->execute([$key, $value ? 'enabled' : 'disabled']);
        }
    } catch (PDOException $e) {
        // The controls file remains the fallback until the service table is available.
    }
    try {
        $defaultControls = walletx_default_controls();
        $featureSeed = $pdo->prepare('INSERT IGNORE INTO feature_settings (feature_key, status) VALUES (?, ?)');
        foreach ($defaultControls as $key => $value) {
            if (str_starts_with($key, 'feature_')) $featureSeed->execute([$key, $value ? 'enabled' : 'disabled']);
        }
    } catch (PDOException $e) {
        // The controls file remains the fallback until the feature table is available.
    }
}
if (!empty($walletx_controls['app_name'])) {
    defined('APP_NAME') || define('APP_NAME', $walletx_controls['app_name']);
}

