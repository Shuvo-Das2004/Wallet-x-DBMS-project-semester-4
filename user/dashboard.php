<?php
require __DIR__.'/../config/config.php';
require __DIR__.'/../includes/functions.php';
require_login();

$user = current_user($pdo);
$title = 'Dashboard';
$noticeQuery = $pdo->query("SELECT title, message, notice_type FROM walletx_notices WHERE status = 'active' AND (expires_at IS NULL OR expires_at >= NOW()) ORDER BY created_at DESC LIMIT 3");
$walletxNotices = $noticeQuery->fetchAll();
$q = $pdo->prepare('SELECT * FROM transactions WHERE user_id=? ORDER BY created_at DESC LIMIT 5');
$q->execute([$user['id']]);
$transactions = $q->fetchAll();
$summaryQuery = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN type='Add Money' THEN amount ELSE 0 END),0) total_added, COALESCE(SUM(CASE WHEN type='Send Money' THEN amount ELSE 0 END),0) total_sent, COALESCE(SUM(CASE WHEN type='Cashback' THEN amount ELSE 0 END),0) total_cashback FROM transactions WHERE user_id=?");
$summaryQuery->execute([$user['id']]);
$summary = $summaryQuery->fetch();
$monthQuery = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN direction='credit' AND type<>'Cashback' THEN amount ELSE 0 END),0) money_in, COALESCE(SUM(CASE WHEN direction='debit' THEN amount ELSE 0 END),0) money_out, COALESCE(SUM(CASE WHEN type='Cashback' THEN amount ELSE 0 END),0) cashback FROM transactions WHERE user_id=? AND created_at >= DATE_FORMAT(CURRENT_DATE, '%Y-%m-01')");
$monthQuery->execute([$user['id']]);
$month = $monthQuery->fetch();
$tierQuery = $pdo->prepare('SELECT name, cashback_rate, min_balance FROM wallet_tiers ORDER BY min_balance');
$tierQuery->execute();
$tiers = $tierQuery->fetchAll();
$nextTier = null;
$currentMin = 0;
foreach ($tiers as $tier) {
    if ($tier['name'] === $user['tier_name']) $currentMin = (float)$tier['min_balance'];
    if ($nextTier === null && (float)$tier['min_balance'] > (float)$user['balance']) $nextTier = $tier;
}
$progress = $nextTier ? min(100, max(0, (($user['balance'] - $currentMin) / ((float)$nextTier['min_balance'] - $currentMin)) * 100)) : 100;

layout_header($title, $user);
?>
<?php if ($walletxNotices): ?><section class="section"><div class="section-heading"><div><div class="eyebrow">WalletX Notice</div><h2>Latest updates</h2></div></div><?php foreach ($walletxNotices as $notice): ?><div class="alert alert-success"><strong><?=e($notice['title'])?></strong><br><?=e($notice['message'])?></div><?php endforeach; ?></section><?php endif; ?>
<section class="dashboard-hero">
    <div>
        <div class="eyebrow"><?=date('l, d M Y')?></div>
        <h1>Good to see you, <?=e(explode(' ', $user['name'])[0])?>.</h1>
        <p>Your WalletX overview, ready when you are.</p>
    </div>
</section>

<section class="summary-strip" aria-label="Wallet summary">
    <div class="summary-heading"><div class="eyebrow">At a glance</div><strong>Wallet summary</strong></div>
    <div class="summary-item"><span class="summary-icon in">↓</span><div><small>Total money added</small><strong data-count="<?=e($summary['total_added'])?>"><?=money($summary['total_added'])?></strong></div></div>
    <div class="summary-item"><span class="summary-icon out">↑</span><div><small>Total money sent</small><strong data-count="<?=e($summary['total_sent'])?>"><?=money($summary['total_sent'])?></strong></div></div>
    <div class="summary-item"><span class="summary-icon reward">✦</span><div><small>Total cashback earned</small><strong data-count="<?=e($summary['total_cashback'])?>"><?=money($summary['total_cashback'])?></strong></div></div>
</section>

<section class="wallet-overview">
    <div class="balance-card wallet-card">
        <div class="wallet-card-glow"></div>
        <div class="balance-top"><span class="balance-label">Available wallet balance</span><span class="wallet-chip">WALLETX</span></div>
        <div class="balance-value" data-amount="<?=money($user['balance'])?>"><?=money($user['balance'])?></div>
        <div class="wallet-card-bottom"><span><?=e($user['tier_name'])?> member · <?=e($user['cashback_rate'])?>% cashback</span><button class="ghost-btn" type="button" data-toggle-balance>Show / hide</button></div>
    </div>
    <div class="wallet-stat-panel">
        <div class="stat-kicker">Your rewards</div>
        <div class="reward-heading"><strong><?=e($user['tier_name'])?></strong><span><?=e($user['cashback_rate'])?>% back</span></div>
        <p><?= $nextTier ? 'Keep building your balance to unlock '.$nextTier['name'].'.' : 'You have reached the highest WalletX tier.' ?></p>
        <div class="progress-track"><span style="--progress: <?=$progress?>%"></span></div>
        <div class="progress-meta"><small><?=money($user['balance'])?></small><small><?= $nextTier ? money($nextTier['min_balance']).' to '.$nextTier['name'] : 'Top tier unlocked' ?></small></div>
        <small class="muted">Your current WalletX rewards tier</small>
    </div>
</section>

<section class="section action-section">
    <div class="section-heading"><div><div class="eyebrow">Financial overview</div><h2>What would you like to do?</h2></div></div>
    <div class="quick-grid action-grid">
        <a class="quick-card action-card action-send" href="<?=APP_URL?>/user/send-money.php"><span class="action-icon">↗</span><span class="action-copy"><strong>Send Money</strong><small>Send money securely to any WalletX user</small></span><span class="action-arrow">→</span></a>
        <a class="quick-card action-card action-add" href="<?=APP_URL?>/user/add-money.php"><span class="action-icon">＋</span><span class="action-copy"><strong>Add money</strong><small>Top up your wallet</small></span><span class="action-arrow">→</span></a>
        <a class="quick-card action-card action-bank" href="<?=APP_URL?>/user/bank-transfer.php"><span class="action-icon">▤</span><span class="action-copy"><strong>WalletX to Bank</strong><small>Transfer to a Bangladeshi bank account</small></span><span class="action-arrow">→</span></a>
        <a class="quick-card action-card action-bill" href="<?=APP_URL?>/user/bills.php"><span class="action-icon">▣</span><span class="action-copy"><strong>Pay Bill</strong><small>Pay utilities and education fees</small></span><span class="action-arrow">→</span></a>
    </div>
</section>

<section class="section">
    <div class="section-heading"><div><div class="eyebrow">Services</div><h2>Useful shortcuts</h2></div></div>
    <div class="category-grid">
        <a class="action-card" href="<?=APP_URL?>/user/recharge.php"><div class="quick-icon">Recharge</div><h3>Mobile Recharge</h3><p class="muted">Top up a mobile number</p></a>
        <a class="action-card" href="<?=APP_URL?>/user/bills.php"><div class="quick-icon">Bills</div><h3>Bill Payment</h3><p class="muted">Pay utilities and TV bills</p></a>
        <a class="action-card" href="<?=APP_URL?>/user/education.php"><div class="quick-icon">Education</div><h3>Education Fee</h3><p class="muted">Pay a university demo invoice</p></a>
    </div>
</section>

<section class="monthly-card">
    <div><div class="eyebrow">This month</div><h2>Monthly activity</h2><p class="muted">A simple view of your wallet movement.</p></div>
    <div class="monthly-metrics"><div><small>Money in</small><strong class="credit">+<?=money($month['money_in'])?></strong></div><div><small>Money out</small><strong class="debit">-<?=money($month['money_out'])?></strong></div><div><small>Cashback</small><strong class="credit">+<?=money($month['cashback'])?></strong></div></div>
</section>

<section class="section activity-panel">
    <div class="section-heading"><div><div class="eyebrow">Wallet ledger</div><h2>Wallet Ledger</h2></div><a class="link" href="<?=APP_URL?>/user/history.php">View all <span>→</span></a></div>
    <div class="transaction-list">
        <?php if (!$transactions): ?>
            <div class="empty-state"><span class="empty-state-icon">≡</span><strong>Your wallet is ready.</strong><p>Completed payments and transfers will appear here.</p><a class="btn btn-secondary" href="<?=APP_URL?>/user/bills.php">Make a payment</a></div>
        <?php else: foreach ($transactions as $tx): ?>
            <a class="transaction-row" href="<?=APP_URL?>/user/transaction-details.php?id=<?=$tx['id']?>">
                <span class="transaction-icon <?=$tx['direction']?>"><?=$tx['direction'] === 'credit' ? '↓' : '↑'?></span>
                <span class="transaction-main"><strong><?=e($tx['type'])?></strong><small><?=e($tx['description'])?></small></span>
                <span class="transaction-date"><strong><?=date('d M Y', strtotime($tx['created_at']))?></strong><small><?=date('h:i A', strtotime($tx['created_at']))?></small></span>
                <span class="transaction-amount <?=$tx['direction']?>"><?=$tx['direction'] === 'credit' ? '+' : '-'?><?=money($tx['amount'])?><small><?=e(ucfirst($tx['status']))?></small></span>
                <span class="row-arrow">→</span>
            </a>
        <?php endforeach; endif; ?>
    </div>
</section>
<?php layout_footer(); ?>
