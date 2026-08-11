<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../includes/functions.php';
require_admin();

$title = 'Admin Overview';
$controls = walletx_service_controls();
$stats = [
    ['Total Users', (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()],
    ['Active Users', (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn()],
    ['Suspended Users', (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'blocked'")->fetchColumn()],
    ['Total Wallet Balance', (float) $pdo->query('SELECT COALESCE(SUM(balance),0) FROM users')->fetchColumn()],
    ["Today's Transactions", (int) $pdo->query('SELECT COUNT(*) FROM transactions WHERE DATE(created_at) = CURRENT_DATE()')->fetchColumn()],
    ["Today's Transaction Volume", (float) $pdo->query('SELECT COALESCE(SUM(amount),0) FROM transactions WHERE DATE(created_at) = CURRENT_DATE()')->fetchColumn()],
];
$latestTx = $pdo->query('SELECT t.*, u.name AS user_name FROM transactions t JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC LIMIT 5')->fetchAll();
$recentUsers = $pdo->query('SELECT * FROM users ORDER BY created_at DESC LIMIT 5')->fetchAll();
$adminName = 'Administrator';
$adminQuery = $pdo->prepare('SELECT name FROM admins WHERE id = ? LIMIT 1');
$adminQuery->execute([(int)$_SESSION['admin_id']]);
$adminName = (string)($adminQuery->fetchColumn() ?: $adminName);
$serviceStatus = [
    ['Send Money', walletx_setting('service_send_money', true)],
    ['WalletX to Bank', walletx_setting('service_bank_transfer', true)],
    ['Add Money', walletx_setting('service_add_money', true)],
    ['Mobile Recharge', walletx_setting('service_mobile_recharge', true)],
    ['Bill Payments', walletx_setting('service_bill_payments', true)],
    ['Education Fee', walletx_setting('service_education_fee', true)],
    ['Toll & Transport', walletx_setting('service_transport', true)],
];

layout_header($title, null);
?>
<nav class="admin-breadcrumb" aria-label="Breadcrumb">
    <a href="<?=APP_URL?>/admin/index.php">Admin Dashboard</a>
    <span>/</span>
    <strong>Overview</strong>
</nav>
<div class="dashboard-head">
    <div>
        <div class="eyebrow">WalletX Admin · Overview</div>
        <h1>Good evening, <?=e($adminName)?></h1>
        <p>System status is centralized here for the entire WalletX operation.</p>
    </div>
</div>

<div class="stat-grid">
    <?php foreach ($stats as $stat): ?>
        <div class="stat-card">
            <small><?=e($stat[0])?></small>
            <strong><?=str_contains($stat[0], 'Balance') || str_contains($stat[0], 'Volume') ? money($stat[1]) : number_format($stat[1])?></strong>
        </div>
    <?php endforeach; ?>
</div>

<section class="section">
    <div class="section-heading"><div><div class="eyebrow">Admin shortcuts</div><h2>Operational areas</h2><p class="muted">Open the main user, service, financial and system tools.</p></div></div>
    <div class="category-grid">
        <a class="panel control-card" href="<?=APP_URL?>/admin/services.php"><div class="control-icon">⚙</div><h3>Service Control</h3><p>Manage global availability for WalletX services.</p><strong><?=count(array_filter($controls, fn($value, $key) => str_starts_with($key, 'service_') && $value, ARRAY_FILTER_USE_BOTH))?> Enabled</strong><span class="link">Manage →</span></a>
        <a class="panel control-card" href="<?=APP_URL?>/admin/users.php"><div class="control-icon">♙</div><h3>User &amp; Account Control</h3><p>View users and activate or suspend accounts.</p><strong><?=number_format($stats[0][1])?> Users</strong><span class="link">Manage →</span></a>
        <a class="panel control-card" href="<?=APP_URL?>/admin/transactions.php"><div class="control-icon">▤</div><h3>Transactions</h3><p>Monitor status, amounts and transaction history.</p><strong><?=number_format($stats[4][1])?> Today</strong><span class="link">Manage →</span></a>
        <a class="panel control-card" href="<?=APP_URL?>/admin/settings.php"><div class="control-icon">⚒</div><h3>System Settings</h3><p>Manage platform-level notices and maintenance settings.</p><strong>WalletX Platform</strong><span class="link">Manage →</span></a>
    </div>
</section>

<section class="section">
    <div class="section-heading">
        <div><div class="eyebrow">System status</div><h2>Operational overview</h2></div>
    </div>
    <div class="category-grid">
        <?php foreach ($serviceStatus as $status): ?>
            <div class="panel">
                <div class="eyebrow">Service</div>
                <h3><?=e($status[0])?></h3>
                <div class="pill <?=$status[1] ? 'is-enabled' : 'is-disabled'?>"><?= $status[1] ? 'Enabled' : 'Disabled' ?></div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="section layout-grid">
    <div class="panel">
        <div class="section-heading">
            <div><div class="eyebrow">Recent activity</div><h2>Latest transactions</h2></div>
            <a class="link" href="<?=APP_URL?>/admin/transactions.php">View all</a>
        </div>
        <?php if (!$latestTx): ?>
            <div class="empty">No recent transaction activity.</div>
        <?php else: ?>
            <?php foreach ($latestTx as $tx): ?>
                <div class="activity-row">
                    <div class="activity-icon">↗</div>
                    <div class="activity-info">
                        <strong><?=e($tx['type'])?> · <?=e($tx['user_name'])?></strong>
                        <small><?=date('d M Y · h:i A', strtotime($tx['created_at']))?></small>
                    </div>
                    <div class="amount <?= $tx['direction'] === 'credit' ? 'credit' : 'debit' ?>"><?= $tx['direction'] === 'credit' ? '+' : '-' ?><?=money($tx['amount'])?></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="section-heading">
            <div><div class="eyebrow">User activity</div><h2>Recent users</h2></div>
            <a class="link" href="<?=APP_URL?>/admin/users.php">Manage</a>
        </div>
        <?php if (!$recentUsers): ?>
            <div class="empty">No user registrations yet.</div>
        <?php else: ?>
            <?php foreach ($recentUsers as $userRow): ?>
                <div class="activity-row">
                    <div class="activity-icon">◉</div>
                    <div class="activity-info">
                        <strong><?=e($userRow['name'])?></strong>
                        <small><?=e($userRow['mobile'])?> · <?=e($userRow['status'])?></small>
                    </div>
                    <div class="amount credit"><?=money($userRow['balance'])?></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<section class="section panel">
    <div class="section-heading">
        <div><div class="eyebrow">Control</div><h2>WalletX system notice</h2></div>
    </div>
    <div class="feature-banner">
        <p><?=e($controls['system_notice'] ?? 'WalletX is running normally.')?></p>
    </div>
</section>
<?php layout_footer(); ?>