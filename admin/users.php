<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../includes/functions.php';
require_admin();

$title = 'User Management';
$search = trim((string)($_GET['search'] ?? ''));
$statusFilter = (string)($_GET['status'] ?? 'all');
$statusFilter = in_array($statusFilter, ['all', 'active', 'blocked'], true) ? $statusFilter : 'all';
$users = [];
$where = [];
$params = [];
if ($statusFilter !== 'all') { $where[] = 'u.status = ?'; $params[] = $statusFilter; }
if ($search !== '') {
    $where[] = '(u.name LIKE ? OR u.mobile LIKE ? OR u.email LIKE ? OR CAST(u.id AS CHAR) LIKE ?)';
    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term, $term);
}
$sql = "SELECT u.*, COUNT(t.id) AS total_transactions FROM users u LEFT JOIN transactions t ON t.user_id = u.id";
if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
$sql .= ' GROUP BY u.id ORDER BY u.created_at DESC';
$q = $pdo->prepare($sql);
$q->execute($params);
$users = $q->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $userId = (int)($_POST['user_id'] ?? 0);
    $status = trim((string)($_POST['status'] ?? ''));
    if ($userId > 0 && in_array($status, ['active', 'blocked'], true)) {
        $currentQuery = $pdo->prepare('SELECT status FROM users WHERE id = ? LIMIT 1');
        $currentQuery->execute([$userId]);
        $previousStatus = (string)$currentQuery->fetchColumn();

        $update = $pdo->prepare('UPDATE users SET status = ? WHERE id = ? AND status != ?');
        $update->execute([$status, $userId, $status]);
        if ($update->rowCount() !== 1) {
            flash('error', 'User status already matches the selected state. No update was needed.');
            redirect('/admin/users.php');
        }

        $verify = $pdo->prepare('SELECT status FROM users WHERE id = ? LIMIT 1');
        $verify->execute([$userId]);
        $currentStatus = (string)$verify->fetchColumn();
        if ($currentStatus !== $status) {
            flash('error', 'User status could not be verified after the update.');
            redirect('/admin/users.php');
        }

        walletx_log_admin_action('Updated user status', 'user:' . $userId, $previousStatus . ' -> ' . $status);
        flash('success', $status === 'blocked' ? 'User account suspended successfully.' : 'User account activated successfully.');
        redirect('/admin/users.php?status=' . urlencode($status));
    }
}

layout_header($title, null);
?>
<nav class="admin-breadcrumb" aria-label="Breadcrumb">
    <a href="<?=APP_URL?>/admin/index.php">Admin Dashboard</a>
    <span>/</span>
    <span>Users</span>
    <span>/</span>
    <strong><?= $statusFilter === 'active' ? 'Active Users' : ($statusFilter === 'blocked' ? 'Suspended Users' : 'All Users') ?></strong>
</nav>
<div class="dashboard-head">
    <div>
        <div class="eyebrow">Users &nbsp;·&nbsp; <?= $statusFilter === 'active' ? 'Active Users' : ($statusFilter === 'blocked' ? 'Suspended Users' : 'All Users') ?></div>
        <h1>WalletX user directory</h1>
        <p>Monitor wallet activity, search accounts and manage user access.</p>
    </div>
</div>

<section class="panel">
    <form method="get" style="margin-bottom: 18px;">
        <div class="field search">
            <label>Search user</label>
            <input type="text" name="search" value="<?=e($search)?>" placeholder="Search by name, mobile, email or ID">
        </div>
        <div class="form-actions"><button class="btn <?= $statusFilter === 'all' ? 'btn-primary' : 'btn-secondary' ?>" name="status" value="all">All</button><button class="btn <?= $statusFilter === 'active' ? 'btn-primary' : 'btn-secondary' ?>" name="status" value="active">Active</button><button class="btn <?= $statusFilter === 'blocked' ? 'btn-primary' : 'btn-secondary' ?>" name="status" value="blocked">Suspended</button></div>
    </form>

    <?php if (!$users): ?>
        <div class="empty">No users found with the current search.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Mobile</th>
                        <th>Email</th>
                        <th>Status</th>
                        <th>Balance</th>
                        <th>Transactions</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $userRow): ?>
                        <tr>
                            <td><a class="link" href="<?=APP_URL?>/admin/user-details.php?id=<?=$userRow['id']?>"><?=e($userRow['name'])?></a><br><small class="muted">ID #<?=e($userRow['id'])?></small></td>
                            <td><?=e($userRow['mobile'])?></td>
                            <td><?=e($userRow['email'])?></td>
                            <td><span class="pill <?= $userRow['status'] === 'blocked' ? 'is-disabled' : 'is-enabled' ?>"><?= $userRow['status'] === 'blocked' ? 'Suspended' : 'Active' ?></span></td>
                            <td><?=money($userRow['balance'])?></td>
                            <td><?=e($userRow['total_transactions'])?></td>
                            <td>
                                <div class="action-row">
                                    <a class="btn btn-secondary" href="<?=APP_URL?>/admin/user-details.php?id=<?=$userRow['id']?>">View</a>
                                    <form method="post" style="display:inline;">
                                        <input type="hidden" name="csrf" value="<?=csrf_token()?>">
                                        <input type="hidden" name="user_id" value="<?=$userRow['id']?>">
                                        <input type="hidden" name="status" value="<?= $userRow['status'] === 'active' ? 'blocked' : 'active' ?>">
                                        <button class="btn <?= $userRow['status'] === 'active' ? 'btn-secondary' : 'btn-primary' ?>" type="submit" data-confirm="<?= $userRow['status'] === 'active' ? 'Suspend this user? Suspended users will not be able to use WalletX services until they are activated again.' : 'Activate this user? The user will regain access to WalletX services immediately.' ?>"><?= $userRow['status'] === 'active' ? 'Suspend' : 'Activate' ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php layout_footer(); ?>