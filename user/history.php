<?php
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/functions.php';
require_login();

$user = current_user($pdo);
$search = trim((string)($_GET['search'] ?? ''));
$type = trim((string)($_GET['type'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
$where = ['user_id = ?'];
$params = [(int)$user['id']];
$allowedTypes = [
    'Send Money', 'Money Received', 'WalletX to Bank', 'Bank Transfer', 'Admin Credit',
    'Admin Cash Deposit', 'Add Money', 'Mobile Recharge', 'Electricity Bill', 'Gas Bill',
    'Water Bill', 'Internet Bill', 'TV Bill', 'TV / Cable Bill', 'Education Fee',
    'Toll Payment', 'Parking Payment', 'Transport Payment', 'Cashback',
];

if ($search !== '') {
    $where[] = '(tx_id LIKE ? OR type LIKE ? OR description LIKE ? OR provider LIKE ? OR reference LIKE ?)';
    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term, $term, $term);
}
if (in_array($type, $allowedTypes, true)) {
    $where[] = 'type = ?';
    $params[] = $type;
}
if (in_array($status, ['successful', 'pending', 'failed'], true)) {
    $where[] = 'status = ?';
    $params[] = $status;
}

$query = $pdo->prepare('SELECT * FROM transactions WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at DESC');
$query->execute($params);
$transactions = $query->fetchAll();
$title = 'Wallet Ledger';
layout_header($title, $user);
?>
<div class="dashboard-head">
    <div><div class="eyebrow">Wallet activity</div><h1>Wallet Ledger</h1><p>Understand what happened, when it happened and where your money moved.</p></div>
</div>
<section class="panel">
    <form method="get" class="form-grid">
        <div class="field"><label for="ledger-search">Search ledger</label><input id="ledger-search" name="search" value="<?=e($search)?>" placeholder="Transaction ID, provider or reference"></div>
        <div class="field"><label for="ledger-type">Transaction type</label><select id="ledger-type" name="type"><option value="">All types</option><?php foreach ($allowedTypes as $option): ?><option value="<?=e($option)?>" <?=$type === $option ? 'selected' : ''?>><?=e($option)?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="ledger-status">Status</label><select id="ledger-status" name="status"><option value="">All statuses</option><option value="successful" <?=$status === 'successful' ? 'selected' : ''?>>Successful</option><option value="pending" <?=$status === 'pending' ? 'selected' : ''?>>Pending</option><option value="failed" <?=$status === 'failed' ? 'selected' : ''?>>Failed</option></select></div>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Apply filters</button><a class="btn btn-secondary" href="<?=APP_URL?>/user/history.php">Clear</a></div>
    </form>
</section>
<section class="panel table-wrap">
    <table class="data-table">
        <thead><tr><th>Activity</th><th>Provider / recipient</th><th>Amount</th><th>Date &amp; time</th><th>Status</th></tr></thead>
        <tbody>
            <?php foreach ($transactions as $transaction): ?>
                <?php $statusLabel = $transaction['type'] === 'WalletX to Bank' && $transaction['status'] === 'successful' ? 'Completed' : ucfirst($transaction['status']); ?>
                <tr>
                    <td><a href="<?=APP_URL?>/user/transaction-details.php?id=<?=$transaction['id']?>"><strong><?=e($transaction['type'])?></strong><br><small class="muted">ID: <?=e($transaction['tx_id'])?></small></a></td>
                    <td><?=e($transaction['provider'] ?: $transaction['description'])?><?php if ($transaction['type'] === 'WalletX to Bank'): ?><br><small class="muted"><?=e($transaction['description'])?></small><?php endif; ?></td>
                    <td class="<?=e($transaction['direction'])?>"><?=$transaction['direction'] === 'credit' ? '+' : '-'?><?=money($transaction['amount'])?></td>
                    <td><?=date('d M Y, h:i A', strtotime($transaction['created_at']))?></td>
                    <td><span class="pill"><?=e($statusLabel)?></span></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$transactions): ?><tr><td colspan="5"><div class="empty">No ledger activity found.</div></td></tr><?php endif; ?>
        </tbody>
    </table>
</section>
<?php layout_footer(); ?>