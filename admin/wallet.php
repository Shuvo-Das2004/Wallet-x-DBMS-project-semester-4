<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();
$title = 'Wallet Balance';
$error = '';
$selectedUserId = (int)($_GET['user_id'] ?? 0);
$creditToken = $_SESSION['admin_credit_token'] ?? bin2hex(random_bytes(32));
$_SESSION['admin_credit_token'] = $creditToken;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $selectedUserId = (int)($_POST['user_id'] ?? 0);
    $amount = round((float)($_POST['amount'] ?? 0), 2);
    $submittedToken = (string)($_POST['credit_token'] ?? '');
    if (!hash_equals($creditToken, $submittedToken)) {
        $error = 'This credit request has already been used. Please submit it again.';
    } else {
        unset($_SESSION['admin_credit_token']);
        if ($selectedUserId < 1 || !is_finite($amount) || $amount <= 0) {
            $error = 'Choose an active user and enter a positive amount.';
        } else try {
            $pdo->beginTransaction();
            $q = $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id = ? AND status = 'active'");
            $q->execute([$amount, $selectedUserId]);
            if ($q->rowCount() !== 1) throw new RuntimeException('User account is unavailable.');
            $transactionCode = tx_code();
            $tx = $pdo->prepare('INSERT INTO transactions (tx_id,user_id,type,description,amount,direction,provider,reference,status) VALUES (?,?,?,?,?,?,?,?,?)');
            $tx->execute([$transactionCode, $selectedUserId, 'Admin Credit', 'Wallet balance credit by administrator', $amount, 'credit', 'WalletX Admin', $transactionCode, 'successful']);
                create_notification($pdo, $selectedUserId, 'Wallet balance credited', money($amount) . ' was credited to your WalletX balance.');
            $pdo->commit();
            try {
                walletx_log_admin_action('Credited wallet balance', 'user:' . $selectedUserId, money($amount) . ' credited');
            } catch (Throwable $loggingException) {
                // Do not report a committed credit as failed if optional audit logging is unavailable.
            }
            flash('success', 'Wallet balance credited successfully.');
            redirect('/admin/wallet.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Balance credit failed. Nothing was changed.';
        }
    }
}
$users = $pdo->query("SELECT id,name,mobile,email,balance FROM users WHERE status = 'active' ORDER BY name")->fetchAll();
if (!isset($_SESSION['admin_credit_token'])) {
    $_SESSION['admin_credit_token'] = bin2hex(random_bytes(32));
}
$creditToken = $_SESSION['admin_credit_token'];
$selectedBalance = null;
foreach ($users as $userRow) {
    if ((int)$userRow['id'] === $selectedUserId) $selectedBalance = (float)$userRow['balance'];
}
layout_header($title, null);
?>
<nav class="admin-breadcrumb" aria-label="Breadcrumb">
    <a href="<?=APP_URL?>/admin/index.php">Admin Dashboard</a>
    <span>/</span>
    <span>Financial</span>
    <span>/</span>
    <strong>Wallet / Balance</strong>
</nav>
<div class="dashboard-head"><div><div class="eyebrow">Financial · Wallet / Balance</div><h1>Controlled cash deposit</h1><p>Every admin balance adjustment creates a visible ledger transaction and audit entry.</p></div></div>
<?php if ($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?><section class="panel form-card"><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="credit_token" value="<?=e($creditToken)?>"><div class="field"><label for="credit-user">User</label><select id="credit-user" name="user_id" data-user-balance-select required><option value="">Choose active user</option><?php foreach ($users as $userRow): ?><option value="<?=$userRow['id']?>" data-balance="<?=e($userRow['balance'])?>" <?=$selectedUserId === (int)$userRow['id'] ? 'selected' : ''?>><?=e($userRow['name'])?> · <?=e($userRow['mobile'] ?: $userRow['email'])?></option><?php endforeach; ?></select><small>Current Balance: <strong data-user-balance><?= $selectedBalance === null ? 'Select a user' : money($selectedBalance) ?></strong></small></div><div class="field"><label for="credit-amount">Amount to credit</label><input id="credit-amount" type="number" name="amount" min="0.01" step="0.01" required></div><div class="form-actions"><button class="btn btn-primary" type="submit">Confirm Credit</button></div></form></section>
<?php layout_footer(); ?>