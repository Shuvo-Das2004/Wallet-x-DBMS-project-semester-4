<?php
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/functions.php';

if (!empty($_SESSION['user_id'])) redirect('/user/dashboard.php');
if (!empty($_SESSION['admin_id'])) redirect('/admin/index.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string)($_POST['name'] ?? ''));
    $mobile = trim((string)($_POST['mobile'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $hasMobile = $mobile !== '';
    $hasEmail = $email !== '';

    if ($name === '' || (!$hasMobile && !$hasEmail) || ($hasMobile && !preg_match('/^01[3-9]\d{8}$/', $mobile)) || ($hasEmail && !filter_var($email, FILTER_VALIDATE_EMAIL)) || strlen($password) < 6) {
        $error = 'Enter a name, a valid Bangladesh mobile or email, and a password of at least 6 characters.';
    } else {
        try {
            $checks = [];
            $params = [];
            if ($hasEmail) { $checks[] = 'email = ?'; $params[] = $email; }
            if ($hasMobile) { $checks[] = 'mobile = ?'; $params[] = $mobile; }
            $q = $pdo->prepare('SELECT email, mobile FROM users WHERE ' . implode(' OR ', $checks) . ' LIMIT 1');
            $q->execute($params);
            $existing = $q->fetch();
            if ($existing) {
                $error = $hasEmail && $existing['email'] === $email ? 'This email is already registered.' : 'This mobile number is already registered.';
            } else {
                $q = $pdo->prepare("INSERT INTO users (name, mobile, email, password_hash, role) VALUES (?, ?, ?, ?, 'user')");
                $q->execute([$name, $mobile !== '' ? $mobile : null, $hasEmail ? $email : null, password_hash($password, PASSWORD_DEFAULT)]);
                flash('success', 'Account created. You can now sign in.');
                redirect('/authorization/login.php');
            }
        } catch (PDOException $e) {
            $error = 'Unable to create your account. Please try again.';
        }
    }
}

$title = 'Create account';
require __DIR__ . '/../includes/header.php';
?>
<div class="auth-shell"><section class="auth-art"><div><a class="brand" href="<?=APP_URL?>"><span class="brand-mark">W<span>+</span></span><span style="color:#fff">WalletX</span></a><div style="margin-top:22vh"><div class="eyebrow" style="color:#9fe0d2">Built for real workflows</div><h1>Start with a wallet that makes sense.</h1><p>Send, recharge and pay bills through one simple academic simulation.</p></div></div></section><section class="auth-form"><div class="auth-card"><a class="brand" href="<?=APP_URL?>"><span class="brand-mark">W<span>+</span></span><span>WalletX</span></a><h2>Create your account</h2><p>Use an email or Bangladesh mobile number to register.</p><?php if($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><div class="field"><label>Full name</label><input name="name" required value="<?=e($_POST['name']??'')?>"></div><div class="form-grid"><div class="field"><label>Mobile number <span class="muted">(optional)</span></label><input name="mobile" placeholder="01700000000" value="<?=e($_POST['mobile']??'')?>"></div><div class="field"><label>Email <span class="muted">(optional)</span></label><input type="email" name="email" placeholder="you@example.com" value="<?=e($_POST['email']??'')?>"></div></div><div class="field"><label>Password</label><input type="password" name="password" required minlength="6"></div><button class="btn btn-primary" type="submit">Create WalletX account</button></form><div class="auth-bottom">Already registered? <a href="<?=APP_URL?>/authorization/login.php">Sign in</a></div></div></section></div><?php require __DIR__.'/../includes/footer.php'; ?>