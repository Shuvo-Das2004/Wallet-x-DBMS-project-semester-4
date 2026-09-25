<?php
if (!function_exists('e')) {
    function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
}
function money($value): string { return '৳'.number_format((float)$value, 2); }
function redirect(string $path): never { $target = APP_URL . $path; if (strpos($target, '://') === false) { header('Location: ' . $target); } else { header('Location: ' . $path); } exit; }
function flash(string $type, string $message): void { $_SESSION['flash'] = ['type'=>$type,'message'=>$message]; }
function get_flash(): ?array { $flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $flash; }
function csrf_token(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function verify_csrf(): void { if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) { http_response_code(419); exit('Invalid request token.'); } }
function walletx_authenticate(PDO $pdo, string $identifier, string $password): ?array {
    if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
        $adminQuery = $pdo->prepare("SELECT id, name, password_hash, status, role FROM admins WHERE email = ? LIMIT 1");
        $adminQuery->execute([$identifier]);
        $admin = $adminQuery->fetch();
        if ($admin && $admin['status'] === 'active' && password_verify($password, $admin['password_hash'])) {
            return ['type' => 'admin', 'id' => (int)$admin['id'], 'name' => $admin['name'], 'role' => $admin['role']];
        }
    }

    $query = filter_var($identifier, FILTER_VALIDATE_EMAIL)
        ? $pdo->prepare('SELECT id, name, password_hash, status FROM users WHERE email = ? LIMIT 1')
        : $pdo->prepare('SELECT id, name, password_hash, status FROM users WHERE mobile = ? LIMIT 1');
    $query->execute([$identifier]);
    $user = $query->fetch();
    if ($user && $user['status'] === 'active' && password_verify($password, $user['password_hash'])) {
        return ['type' => 'user', 'id' => (int)$user['id'], 'name' => $user['name'], 'role' => 'user'];
    }

    return null;
}
function require_login(): void {
    if (!empty($_SESSION['admin_id']) || in_array($_SESSION['role'] ?? '', ['admin', 'main_admin'], true)) redirect('/admin/index.php');
    if (empty($_SESSION['user_id'])) redirect('/authorization/login.php');
    global $pdo;
    if ($pdo instanceof PDO) {
        $q = $pdo->prepare('SELECT status FROM users WHERE id = ? LIMIT 1');
        $q->execute([(int)$_SESSION['user_id']]);
        if ($q->fetchColumn() !== 'active') {
            $_SESSION = [];
            flash('error', 'Your WalletX account is currently suspended.');
            redirect('/authorization/login.php');
        }
    }
}
function require_admin(): void {
    global $pdo;
    if (empty($_SESSION['admin_id']) || !in_array($_SESSION['role'] ?? '', ['admin', 'main_admin'], true) || !$pdo instanceof PDO) redirect('/authorization/login.php');
    $q = $pdo->prepare("SELECT id FROM admins WHERE id = ? AND status = 'active' LIMIT 1");
    $q->execute([(int)$_SESSION['admin_id']]);
    if (!$q->fetchColumn()) {
        unset($_SESSION['admin_id']);
        flash('error', 'Your administrator account is inactive.');
        redirect('/authorization/login.php');
    }
}
function require_super_admin(): void {
    require_admin();
    if (($_SESSION['admin_level'] ?? '') !== 'main_admin') {
        http_response_code(403);
        exit('Access Denied');
    }
    global $pdo;
    $q = $pdo->prepare("SELECT id FROM admins WHERE id = ? AND role = 'main_admin' AND status = 'active' LIMIT 1");
    $q->execute([(int)$_SESSION['admin_id']]);
    if (!$q->fetchColumn()) {
        http_response_code(403);
        exit('Access Denied');
    }
}
function walletx_admin_nav_active(string $path, ?string $status = null): bool {
    $rawUri = $_SERVER['REQUEST_URI'] ?? '/';
    $requestPath = parse_url($rawUri, PHP_URL_PATH) ?: '/';
    $basePath = rtrim((string) APP_URL, '/');
    if ($basePath !== '' && str_starts_with($requestPath, $basePath)) {
        $requestPath = substr($requestPath, strlen($basePath));
    }
    $requestPath = $requestPath === '' ? '/' : $requestPath;
    if ($requestPath !== $path) {
        return false;
    }
    if ($status === null) {
        $currentStatus = (string)($_GET['status'] ?? 'all');
        return $currentStatus === 'all' || $currentStatus === '';
    }
    $currentStatus = (string)($_GET['status'] ?? 'all');
    return $currentStatus === $status;
}
function current_user(PDO $pdo): ?array { static $user; if ($user !== null) return $user; if (empty($_SESSION['user_id'])) return null; $q=$pdo->prepare('SELECT u.*, t.name tier_name, t.cashback_rate FROM users u JOIN wallet_tiers t ON t.id=u.tier_id WHERE u.id=?'); $q->execute([$_SESSION['user_id']]); return $user=$q->fetch() ?: null; }
function tx_code(): string { return 'WX'.date('ymdHis').strtoupper(bin2hex(random_bytes(3))); }
function create_notification(PDO $pdo,int $userId,string $title,string $message): void { $q=$pdo->prepare('INSERT INTO notifications (user_id,title,message) VALUES (?,?,?)'); $q->execute([$userId,$title,$message]); }
function debit_balance(PDO $pdo, int $userId, float $amount): void { if (!is_finite($amount) || $amount <= 0) throw new InvalidArgumentException('Enter a valid amount.'); $q=$pdo->prepare('UPDATE users SET balance=balance-? WHERE id=? AND balance>=?'); $q->execute([$amount,$userId,$amount]); if ($q->rowCount() !== 1) throw new RuntimeException('Insufficient balance.'); }
function apply_cashback(PDO $pdo, int $userId, int $transactionId, float $amount, string $description): void { $q=$pdo->prepare('SELECT t.cashback_rate FROM users u JOIN wallet_tiers t ON t.id=u.tier_id WHERE u.id=? FOR UPDATE'); $q->execute([$userId]); $tier=$q->fetch(); if (!$tier) throw new RuntimeException('Wallet user not found.'); $cashback=round($amount*((float)$tier['cashback_rate']/100),2); if ($cashback <= 0) return; $pdo->prepare('UPDATE users SET balance=balance+? WHERE id=?')->execute([$cashback,$userId]); $pdo->prepare('INSERT INTO cashback (transaction_id,user_id,amount) VALUES (?,?,?)')->execute([$transactionId,$userId,$cashback]); $pdo->prepare('INSERT INTO transactions (tx_id,user_id,type,description,amount,direction,reference) VALUES (?,?,?,?,?,?,?)')->execute([tx_code(),$userId,'Cashback',$description,$cashback,'credit',(string)$transactionId]); create_notification($pdo,$userId,'Cashback received',money($cashback).' cashback was added to your wallet.'); }
function layout_header(string $title, ?array $user = null): void { global $pdo; $user = $user ?? null; $flash = get_flash(); include __DIR__.'/header.php'; }
function layout_footer(): void { include __DIR__.'/footer.php'; }

if (!function_exists('walletx_is_admin_route')) {
    function walletx_is_admin_route(): bool {
        return isset($_SERVER['REQUEST_URI']) && stripos($_SERVER['REQUEST_URI'], '/admin/') !== false;
    }
}

function walletx_service_for_bill(string $category): string {
    return match (strtolower($category)) {
        'electricity' => 'service_electricity',
        'gas' => 'service_gas',
        'water' => 'service_water',
        'internet' => 'service_internet',
        'tv / cable', 'tv', 'cable' => 'service_tv',
        default => 'service_bill_payments',
    };
}

function walletx_require_bill_service(string $category, string $redirect = '/user/bills.php'): void {
    walletx_require_service('service_bill_payments', 'Bill Payments', $redirect);
    walletx_require_service(walletx_service_for_bill($category), $category . ' bill payment', $redirect);
}

