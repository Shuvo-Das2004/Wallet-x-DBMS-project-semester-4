<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_super_admin();

$title = 'Admin Management';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');
    $adminId = (int)($_POST['admin_id'] ?? 0);
    try {
        if ($action === 'update') {
            $name = trim((string)($_POST['name'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $mobile = trim((string)($_POST['mobile'] ?? ''));
            if ($adminId < 1 || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || ($mobile !== '' && !preg_match('/^01[3-9]\d{8}$/', $mobile))) {
                throw new InvalidArgumentException('Enter a valid administrator name, email and mobile number.');
            }
            $q = $pdo->prepare('SELECT id FROM admins WHERE (email = ? OR (mobile IS NOT NULL AND mobile = ?)) AND id <> ? LIMIT 1');
            $q->execute([$email, $mobile, $adminId]);
            if ($q->fetch()) throw new InvalidArgumentException('That administrator email or mobile number is already registered.');
            $pdo->prepare('UPDATE admins SET name = ?, email = ?, mobile = ? WHERE id = ?')->execute([$name, $email, $mobile !== '' ? $mobile : null, $adminId]);
            walletx_log_admin_action('Updated administrator', 'admin:' . $adminId, $email);
            flash('success', 'Administrator information updated successfully.');
        } elseif ($action === 'create') {
            $name = trim((string)($_POST['name'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $mobile = trim((string)($_POST['mobile'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $confirm = (string)($_POST['confirm_password'] ?? '');
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || ($mobile !== '' && !preg_match('/^01[3-9]\d{8}$/', $mobile)) || strlen($password) < 8 || $password !== $confirm) {
                throw new InvalidArgumentException('Enter valid administrator details and matching 8+ character passwords.');
            }
            $q = $pdo->prepare('SELECT id FROM admins WHERE email = ? OR (mobile IS NOT NULL AND mobile = ?) LIMIT 1');
            $q->execute([$email, $mobile]);
            if ($q->fetch()) throw new InvalidArgumentException('That administrator email or mobile number is already registered.');
            $q = $pdo->prepare('INSERT INTO admins (name, email, mobile, password_hash, status, role, is_system) VALUES (?, ?, ?, ?, \'active\', \'admin\', 0)');
            $q->execute([$name, $email, $mobile !== '' ? $mobile : null, password_hash($password, PASSWORD_DEFAULT)]);
            walletx_log_admin_action('Created administrator', 'admin:' . $pdo->lastInsertId(), $email);
            flash('success', 'Administrator account created successfully.');
        } elseif (in_array($action, ['activate', 'deactivate', 'remove', 'reset_password'], true) && $adminId > 0) {
            $q = $pdo->prepare('SELECT * FROM admins WHERE id = ? LIMIT 1');
            $q->execute([$adminId]);
            $target = $q->fetch();
            if (!$target) throw new InvalidArgumentException('Administrator account not found.');
            if ($action === 'deactivate') {
                if ($target['role'] === 'main_admin') throw new InvalidArgumentException('The main administrator cannot be deactivated.');
                $activeCount = (int)$pdo->query("SELECT COUNT(*) FROM admins WHERE status = 'active'")->fetchColumn();
                if ($activeCount <= 1) throw new InvalidArgumentException('You cannot deactivate the last active administrator.');
                $pdo->prepare("UPDATE admins SET status = 'blocked' WHERE id = ?")->execute([$adminId]);
                walletx_log_admin_action('Deactivated administrator', 'admin:' . $adminId);
                flash('success', 'Administrator account deactivated successfully.');
            } elseif ($action === 'activate') {
                $pdo->prepare("UPDATE admins SET status = 'active' WHERE id = ?")->execute([$adminId]);
                walletx_log_admin_action('Activated administrator', 'admin:' . $adminId);
                flash('success', 'Administrator account activated successfully.');
            } elseif ($action === 'remove') {
                if ((int)$target['is_system'] === 1) throw new InvalidArgumentException('System administrators are protected and cannot be removed.');
                $activeCount = (int)$pdo->query("SELECT COUNT(*) FROM admins WHERE status = 'active'")->fetchColumn();
                if ($target['status'] === 'active' && $activeCount <= 1) throw new InvalidArgumentException('You cannot remove the last active administrator.');
                $pdo->prepare('DELETE FROM admins WHERE id = ?')->execute([$adminId]);
                walletx_log_admin_action('Removed administrator', 'admin:' . $adminId);
                flash('success', 'Administrator account removed successfully.');
            } else {
                $password = (string)($_POST['new_password'] ?? '');
                if (strlen($password) < 8) throw new InvalidArgumentException('The new password must contain at least 8 characters.');
                $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $adminId]);
                walletx_log_admin_action('Reset administrator password', 'admin:' . $adminId);
                flash('success', 'Administrator password reset successfully.');
            }
        }
        redirect('/admin/admins.php');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (PDOException $e) {
        $error = 'Something went wrong. Please try again.';
    }
}

$admins = $pdo->query('SELECT id, name, email, mobile, status, role, is_system, created_at FROM admins ORDER BY created_at ASC')->fetchAll();
$editAdmin = null;
if (!empty($_GET['edit'])) {
    $editQuery = $pdo->prepare('SELECT id, name, email, mobile FROM admins WHERE id = ? LIMIT 1');
    $editQuery->execute([(int)$_GET['edit']]);
    $editAdmin = $editQuery->fetch() ?: null;
}
layout_header($title, null);
?>
<div class="dashboard-head"><div><div class="eyebrow">Administration</div><h1>Admin management</h1><p>Create and protect the people trusted to operate WalletX.</p></div></div>
<?php if ($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>
<?php if ($editAdmin): ?><section class="panel form-card"><div class="section-heading"><div><div class="eyebrow">Update account</div><h2>Edit administrator</h2></div></div><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="update"><input type="hidden" name="admin_id" value="<?=$editAdmin['id']?>"><div class="form-grid"><div class="field"><label>Full name</label><input name="name" required value="<?=e($editAdmin['name'])?>"></div><div class="field"><label>Email</label><input type="email" name="email" required value="<?=e($editAdmin['email'])?>"></div><div class="field"><label>Mobile number</label><input name="mobile" value="<?=e($editAdmin['mobile'] ?? '')?>"></div></div><button class="btn btn-primary" type="submit">Save administrator</button><a class="btn btn-secondary" href="<?=APP_URL?>/admin/admins.php">Cancel</a></form></section><?php endif; ?>
<section class="panel form-card"><div class="section-heading"><div><div class="eyebrow">New account</div><h2>Create new administrator</h2></div></div><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="create"><div class="form-grid"><div class="field"><label>Full name</label><input name="name" required></div><div class="field"><label>Email</label><input type="email" name="email" required></div><div class="field"><label>Mobile number</label><input name="mobile" placeholder="01700000000"></div><div class="field"><label>Password</label><input type="password" name="password" minlength="8" required></div><div class="field"><label>Confirm password</label><input type="password" name="confirm_password" minlength="8" required></div></div><button class="btn btn-primary" type="submit">Create administrator</button></form></section>
<section class="panel"><div class="section-heading"><div><div class="eyebrow">Directory</div><h2>WalletX administrators</h2></div></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Administrator</th><th>Email</th><th>Mobile</th><th>Role</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead><tbody><?php foreach ($admins as $admin): ?><tr><td><?=e($admin['name'])?><?=((int)$admin['is_system'] === 1) ? ' <span class="muted">System</span>' : ''?></td><td><?=e($admin['email'])?></td><td><?=e($admin['mobile'] ?: '—')?></td><td><?=e($admin['role'])?></td><td><span class="pill"><?=e($admin['status'])?></span></td><td><?=e(date('d M Y', strtotime($admin['created_at'])))?></td><td><a class="btn btn-secondary" href="<?=APP_URL?>/admin/admins.php?edit=<?=$admin['id']?>">Edit</a><form method="post" class="inline-actions"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="admin_id" value="<?=$admin['id']?>"><button class="btn btn-secondary" name="action" value="<?=$admin['status'] === 'active' ? 'deactivate' : 'activate'?>"><?=$admin['status'] === 'active' ? 'Deactivate' : 'Activate'?></button><?php if ((int)$admin['is_system'] === 0): ?><button class="btn btn-secondary" name="action" value="remove">Remove</button><?php endif; ?></form><form method="post" class="inline-actions"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="admin_id" value="<?=$admin['id']?>"><input name="new_password" type="password" minlength="8" placeholder="New password" required><button class="btn btn-secondary" name="action" value="reset_password">Reset</button></form></td></tr><?php endforeach; ?></tbody></table></div></section>
<?php layout_footer(); ?>