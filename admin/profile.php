<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$q = $pdo->prepare('SELECT id, name, email, mobile, status, role, created_at, password_hash FROM admins WHERE id = ? LIMIT 1');
$q->execute([(int)$_SESSION['admin_id']]);
$admin = $q->fetch();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $current = (string)($_POST['current_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    if (!password_verify($current, $admin['password_hash']) || strlen($new) < 8) {
        $error = 'Enter your current password and a new password of at least 8 characters.';
    } else {
        $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $admin['id']]);
        walletx_log_admin_action('Changed administrator password', 'admin:' . $admin['id']);
        flash('success', 'Password changed successfully.');
        redirect('/admin/profile.php');
    }
}
layout_header('Admin Profile', null);
?>
<nav class="admin-breadcrumb" aria-label="Breadcrumb">
    <a href="<?=APP_URL?>/admin/index.php">Admin Dashboard</a>
    <span>/</span>
    <span>Administration</span>
    <span>/</span>
    <strong>Admin Profile</strong>
</nav>
<div class="dashboard-head"><div><div class="eyebrow">Administration · Admin Profile</div><h1><?=e($admin['name'])?></h1><p>Review your WalletX administrator account and security settings.</p></div></div>
<?php if ($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?><section class="layout-grid"><div class="panel"><h2>Account details</h2><p><strong>Email</strong><br><?=e($admin['email'])?></p><p><strong>Mobile</strong><br><?=e($admin['mobile'] ?: 'Not provided')?></p><p><strong>Role</strong><br><?=e($admin['role'])?></p><p><strong>Status</strong><br><?=e($admin['status'])?></p><p><strong>Created</strong><br><?=e(date('d M Y', strtotime($admin['created_at'])))?></p></div><div class="panel form-card"><h2>Change password</h2><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><div class="field"><label>Current password</label><input type="password" name="current_password" required></div><div class="field"><label>New password</label><input type="password" name="new_password" minlength="8" required></div><button class="btn btn-primary">Change password</button></form></div></section>
<?php layout_footer(); ?>