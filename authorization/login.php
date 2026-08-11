<?php
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/functions.php';

if (!empty($_SESSION['admin_id'])) redirect('/admin/index.php');
if (!empty($_SESSION['user_id'])) redirect('/user/dashboard.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $identifier = trim((string)($_POST['identifier'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (!$pdo) {
        $error = $db_error;
    } else {
        $account = walletx_authenticate($pdo, $identifier, $password);
        if ($account) {
            session_regenerate_id(true);
            unset($_SESSION['user_id'], $_SESSION['admin_id']);
            $_SESSION['role'] = $account['role'];
            $_SESSION['name'] = $account['name'];
            if ($account['type'] === 'admin') {
                $_SESSION['admin_id'] = $account['id'];
                $_SESSION['admin_level'] = $account['role'];
                walletx_log_admin_action('Admin login', 'admin:' . $account['id']);
                redirect('/admin/index.php');
            }
            $_SESSION['user_id'] = $account['id'];
            redirect('/user/dashboard.php');
        }
        $error = 'Invalid email/mobile number or password.';
    }
}

$title = 'Sign in';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-shell"><section class="auth-art"><div><a class="brand" href="<?=APP_URL?>"><span class="brand-mark">W<span>+</span></span><span style="color:#fff">WalletX</span></a><div style="margin-top:22vh"><div class="eyebrow" style="color:#9fe0d2">A calmer way to pay</div><h1>Your money,<br>in better hands.</h1><p>A focused academic wallet simulation for everyday payments, transfers and campus life.</p></div></div><small style="color:#86b8ad">WalletX / Payment management system</small></section><section class="auth-form"><div class="auth-card"><a class="brand" href="<?=APP_URL?>"><span class="brand-mark">W<span>+</span></span><span>WalletX</span></a><h2>Welcome back</h2><p>Sign in with your email or mobile number.</p><?php if($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><div class="field"><label>Email or mobile number</label><input name="identifier" required placeholder="Enter Your email or phone number" value="<?=e($_POST['identifier']??'')?>"></div><div class="field"><label>Password</label><input type="password" name="password" required placeholder="Enter password"></div><button class="btn btn-primary" type="submit">Sign in to WalletX</button></form><div class="auth-bottom">New to WalletX? <a href="<?=APP_URL?>/authorization/register.php">Create an account</a></div></div></section></div><?php require __DIR__.'/../includes/footer.php'; ?>