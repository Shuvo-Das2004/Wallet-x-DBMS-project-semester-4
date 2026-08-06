<?php
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/functions.php';

if (!empty($_SESSION['admin_id'])) redirect('/admin/index.php');
if (!empty($_SESSION['user_id'])) redirect('/user/dashboard.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim((string)($_POST['identifier'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!$pdo) {
        $error = $db_error;
    } else {
        $account = walletx_authenticate($pdo, $email, $password);
        if ($account && $account['type'] === 'admin') {
            session_regenerate_id(true);
            unset($_SESSION['user_id'], $_SESSION['admin_id']);
            $_SESSION['admin_id'] = $account['id'];
            $_SESSION['role'] = $account['role'];
            $_SESSION['admin_level'] = $account['role'];
            $_SESSION['name'] = $account['name'];
            walletx_log_admin_action('Admin login', 'admin:' . $account['id']);
            redirect('/admin/index.php');
        }
        $error = 'Invalid admin credentials.';
    }
}

$title = 'Admin Portal';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-shell"><section class="auth-art"><div><a class="brand" href="<?=APP_URL?>"><span class="brand-mark">W<span>+</span></span><span style="color:#fff">WalletX</span></a><div style="margin-top:22vh"><div class="eyebrow" style="color:#9fe0d2">WalletX Administration</div><h1>Keep the wallet moving.</h1><p>Secure access to the WalletX operations workspace.</p></div></div></section><section class="auth-form"><div class="auth-card"><a class="brand" href="<?=APP_URL?>"><span class="brand-mark">W<span>+</span></span><span>WalletX</span></a><h2>Admin Portal</h2><p>Sign in with your administrator email.</p><?php if($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><div class="field"><label>Email</label><input type="email" name="identifier" required placeholder="Administrator email"></div><div class="field"><label>Password</label><input type="password" name="password" required></div><button class="btn btn-primary" type="submit">Enter WalletX Admin</button></form><div class="auth-bottom"><a href="<?=APP_URL?>/">Return to WalletX login</a></div></div></section></div><?php require __DIR__.'/../includes/footer.php'; ?>