<?php
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/functions.php';
require_login();
walletx_require_service('service_internet', 'Internet bill payment', '/user/bills.php');
$user = current_user($pdo);
$error = '';
$submissionToken = $_SESSION['internet_payment_token'] ?? bin2hex(random_bytes(32));
$_SESSION['internet_payment_token'] = $submissionToken;
$providers = $pdo->query('SELECT id, name FROM internet_providers ORDER BY name')->fetchAll();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $submittedToken = (string)($_POST['submission_token'] ?? '');
    if (!hash_equals($submissionToken, $submittedToken)) {
        $error = 'This internet payment request has already been submitted. Please try again.';
    } else {
        unset($_SESSION['internet_payment_token']);
    $providerId = (int)($_POST['provider_id'] ?? 0);
    $account = preg_replace('/\s+/', '', trim((string)($_POST['account_number'] ?? '')));
    $amount = round((float)($_POST['amount'] ?? 0), 2);
    $q = $pdo->prepare('SELECT id, name FROM internet_providers WHERE id = ? LIMIT 1');
    $q->execute([$providerId]);
    $provider = $q->fetch();
    if (!$provider || !preg_match('/^[A-Za-z0-9-]{5,50}$/', $account)) $error = 'Enter a valid provider and customer/account number.';
    elseif (!is_finite($amount) || $amount <= 0) $error = 'Enter a valid payment amount.';
    elseif ($amount > (float)$user['balance']) $error = 'Insufficient WalletX balance.';
    else try {
        $pdo->beginTransaction();
        debit_balance($pdo, $user['id'], $amount);
        $tx = $pdo->prepare('INSERT INTO transactions (tx_id,user_id,type,description,amount,direction,provider,reference,status) VALUES (?,?,?,?,?,?,?,?,?)');
        $tx->execute([tx_code(), $user['id'], 'Internet Bill', 'Internet payment for account ' . $account, $amount, 'debit', $provider['name'], $account, 'successful']);
        $transactionId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO internet_payments (transaction_id,user_id,account_id,amount) VALUES (?,?,NULL,?)')->execute([$transactionId, $user['id'], $amount]);
        create_notification($pdo, $user['id'], 'Internet bill paid', money($amount) . ' paid through the WalletX demo payment service.');
        $pdo->commit();
        redirect('/user/transaction-details.php?id=' . $transactionId);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = 'Payment could not be processed. Nothing was deducted.';
    }
    }
}
$submissionToken = $_SESSION['internet_payment_token'] ?? bin2hex(random_bytes(32));
$_SESSION['internet_payment_token'] = $submissionToken;
$title = 'Internet bill';
layout_header($title, $user);
?>
<div class="dashboard-head"><div><div class="eyebrow">WalletX Services</div><h1>Internet bill payment</h1><p>Use your ISP and account details. No separate customer registration is required.</p></div></div>
<section class="panel form-card"><div class="alert alert-success">Demo payment service. Provider and account format are validated locally; no external ISP API is contacted.</div><?php if ($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="submission_token" value="<?=e($submissionToken)?>"><div class="field"><label>Internet provider</label><select name="provider_id" required><option value="">Choose provider</option><?php foreach ($providers as $provider): ?><option value="<?=$provider['id']?>"><?=e($provider['name'])?></option><?php endforeach; ?></select></div><div class="field"><label>Customer/account number</label><input name="account_number" minlength="5" maxlength="50" required></div><div class="field"><label>Payment amount</label><input name="amount" type="number" min="1" step="0.01" required></div><div class="form-actions"><a class="btn btn-secondary" href="<?=APP_URL?>/user/bills.php">Back</a><button class="btn btn-primary">Pay internet bill</button></div></form></section>
<?php layout_footer(); ?>