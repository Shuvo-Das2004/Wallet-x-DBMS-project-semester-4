<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../includes/functions.php';
require_admin();

$title = 'Transaction Management';
$filter = $_GET['filter'] ?? 'all';
$search = trim((string)($_GET['search'] ?? ''));

$where = [];
$params = [];
if ($filter === 'wallet') {
    $where[] = 't.type IN ("Send Money", "Money Received", "WalletX to Bank", "Admin Credit", "Add Money", "Cashback")';
}
if ($search !== '') {
    $where[] = '(u.name LIKE ? OR u.mobile LIKE ? OR t.tx_id LIKE ? OR t.type LIKE ?)';
    $term = '%' . $search . '%';
    $params = array_merge($params, [$term, $term, $term, $term]);
}
$sql = 'SELECT t.*, u.name AS user_name FROM transactions t JOIN users u ON u.id = t.user_id';
if ($where) { $sql .= ' WHERE ' . implode(' AND ', $where); }
$sql .= ' ORDER BY t.created_at DESC LIMIT 100';
$q = $pdo->prepare($sql);
$q->execute($params);
$transactions = $q->fetchAll();

layout_header($title, null);
?>
<nav class="admin-breadcrumb" aria-label="Breadcrumb">
    <a href="<?=APP_URL?>/admin/index.php">Admin Dashboard</a>
    <span>/</span>
    <span>Financial</span>
    <span>/</span>
    <strong>Transactions</strong>
</nav>
<div class="dashboard-head">
    <div>
        <div class="eyebrow">Financial · Transactions</div>
        <h1>WalletX transaction monitoring</h1>
        <p>Monitor transfers, wallet activity and all system payment flows.</p>
    </div>
</div>

<section class="panel">
    <form method="get" style="margin-bottom:18px;">
        <div class="form-grid">
            <div class="field">
                <label>Search</label>
                <input type="text" name="search" value="<?=e($search)?>" placeholder="Transaction ID, user, or type">
            </div>
            <div class="field">
                <label>Filter</label>
                <select name="filter">
                    <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All transactions</option>
                    <option value="wallet" <?= $filter === 'wallet' ? 'selected' : '' ?>>Wallet activity</option>
                </select>
            </div>
        </div>
        <div class="form-actions">
            <button class="btn btn-primary" type="submit">Apply filter</button>
        </div>
    </form>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Transaction ID</th>
                    <th>User</th>
                    <th>Type</th>
                    <th>Amount</th>
                    <th>Status</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$transactions): ?>
                    <tr><td colspan="6"><div class="empty">No transaction records found.</div></td></tr>
                <?php else: foreach ($transactions as $tx): ?>
                    <tr>
                        <td><?=e($tx['tx_id'])?></td>
                        <td><?=e($tx['user_name'])?></td>
                        <td><?=e($tx['type'])?></td>
                        <td><?=money($tx['amount'])?></td>
                        <td><span class="pill"><?=e($tx['status'])?></span></td>
                        <td><?=date('d M Y · h:i A', strtotime($tx['created_at']))?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</section>
<?php layout_footer(); ?>