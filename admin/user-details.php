<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();
$userId = (int)($_GET['id'] ?? 0);
$q = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
$q->execute([$userId]);
$account = $q->fetch();
if (!$account) { http_response_code(404); exit('User not found.'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $status = (string)($_POST['status'] ?? '');
    if (in_array($status, ['active', 'blocked'], true)) {
        $previousStatus = (string)$account['status'];
        $update = $pdo->prepare('UPDATE users SET status = ? WHERE id = ? AND status != ?');
        $update->execute([$status, $userId, $status]);
        if ($update->rowCount() !== 1) {
            flash('error', 'User status already matches the selected state. No update was needed.');
            redirect('/admin/user-details.php?id=' . $userId);
        }

        $verify = $pdo->prepare('SELECT status FROM users WHERE id = ? LIMIT 1');
        $verify->execute([$userId]);
        $currentStatus = (string)$verify->fetchColumn();
        if ($currentStatus !== $status) {
            flash('error', 'User status could not be verified after the update.');
            redirect('/admin/user-details.php?id=' . $userId);
        }

        walletx_log_admin_action('Updated user status', 'user:' . $userId, $previousStatus . ' -> ' . $status);
        flash('success', $status === 'blocked' ? 'User account suspended successfully.' : 'User account activated successfully.');
        redirect('/admin/user-details.php?id=' . $userId);
    }
}
$summary = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN type='Add Money' AND direction='credit' THEN amount ELSE 0 END),0) added, COALESCE(SUM(CASE WHEN type='Send Money' AND direction='debit' THEN amount ELSE 0 END),0) sent, COALESCE(SUM(CASE WHEN direction='credit' AND type='Money Received' THEN amount ELSE 0 END),0) received FROM transactions WHERE user_id = ?");
$summary->execute([$userId]);
$walletSummary = $summary->fetch();
$transactions = $pdo->prepare('SELECT * FROM transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 20');
$transactions->execute([$userId]);
$title = 'User Details';
layout_header($title, null);
?>
<nav class="admin-breadcrumb" aria-label="Breadcrumb">
    <a href="<?=APP_URL?>/admin/index.php">Admin Dashboard</a>
    <span>/</span>
    <a href="<?=APP_URL?>/admin/users.php">Users</a>
    <span>/</span>
    <strong>User Details</strong>
</nav>
<div class="dashboard-head"><div><div class="eyebrow">Users · User Details</div><h1><?=e($account['name'])?></h1><p>Review account status, wallet balance and recent activity.</p></div><div class="form-actions"><a class="btn btn-secondary" href="<?=APP_URL?>/admin/wallet.php?user_id=<?=$account['id']?>">Manage balance</a><a class="btn btn-secondary" href="<?=APP_URL?>/admin/users.php">Back to users</a></div></div>
<section class="layout-grid"><div class="panel"><h2>Account information</h2><p><strong>User ID</strong><br>#<?=e($account['id'])?></p><p><strong>Email</strong><br><?=e($account['email'] ?: 'Not provided')?></p><p><strong>Mobile</strong><br><?=e($account['mobile'] ?: 'Not provided')?></p><p><strong>Registered</strong><br><?=e($account['created_at'])?></p><p><strong>Status</strong><br><span class="pill"><?= $account['status'] === 'blocked' ? 'Suspended' : 'Active' ?></span></p></div><div class="panel"><h2>Wallet information</h2><p><strong>Current balance</strong><br><?=money($account['balance'])?></p><p><strong>Total money added</strong><br><?=money($walletSummary['added'])?></p><p><strong>Total money sent</strong><br><?=money($walletSummary['sent'])?></p><p><strong>Total money received</strong><br><?=money($walletSummary['received'])?></p><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="status" value="<?= $account['status'] === 'blocked' ? 'active' : 'blocked' ?>"><button class="btn <?= $account['status'] === 'blocked' ? 'btn-primary' : 'btn-secondary' ?>" type="submit"><?= $account['status'] === 'blocked' ? 'Activate Account' : 'Suspend Account' ?></button></form></div></section>
<section class="section panel"><div class="section-heading"><div><div class="eyebrow">Activity</div><h2>Recent transactions</h2></div></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Transaction</th><th>Type</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead><tbody><?php foreach ($transactions as $transaction): ?><tr><td><?=e($transaction['tx_id'])?></td><td><?=e($transaction['type'])?></td><td><?=money($transaction['amount'])?></td><td><?=e($transaction['status'])?></td><td><?=e($transaction['created_at'])?></td></tr><?php endforeach; if (!$transactions->rowCount()): ?><tr><td colspan="5"><div class="empty">No transactions found.</div></td></tr><?php endif; ?></tbody></table></div></section>
<?php layout_footer(); ?>