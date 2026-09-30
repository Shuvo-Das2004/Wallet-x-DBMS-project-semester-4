<?php
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/functions.php';
require_login();
walletx_require_service('service_add_money', 'Add Money', '/user/dashboard.php');
$user = current_user($pdo);
$error = '';
$receipt = null;
$startingBalance = (float)$user['balance'];
$detectCardType = static function (string $number): ?array {
    if (preg_match('/^4/', $number)) return ['name' => 'Visa'];
    if (preg_match('/^(5[1-5]|2(22[1-9]|2[3-9][0-9]|[3-6][0-9]{2}|7([01][0-9]|20)))/', $number)) return ['name' => 'Mastercard'];
    if (preg_match('/^3[47]/', $number)) return ['name' => 'American Express'];
    return null;
};
$submissionToken = $_SESSION['add_money_token'] ?? bin2hex(random_bytes(32));
$_SESSION['add_money_token'] = $submissionToken;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $amount = round((float)($_POST['amount'] ?? 0), 2);
    $submittedToken = (string)($_POST['submission_token'] ?? '');
    if (!hash_equals($submissionToken, $submittedToken)) {
        $error = 'This deposit request has already been submitted. Please try again.';
    } else {
        unset($_SESSION['add_money_token']);
        $cardNumberInput = trim((string)($_POST['card_number'] ?? ''));
        $validCardNumber = preg_match('/^[0-9 ]+$/', $cardNumberInput) === 1;
        $cardNumber = preg_replace('/ +/', '', $cardNumberInput);
        $validCardNumber = $validCardNumber && strlen($cardNumber) === 16;
        $cardholder = trim((string)($_POST['cardholder'] ?? ''));
        $expiry = trim((string)($_POST['expiry'] ?? ''));
        $cvv = trim((string)($_POST['cvv'] ?? ''));
        $confirmed = (string)($_POST['confirm_payment'] ?? '') === '1';
        $cardType = $detectCardType($cardNumber);
        $validExpiry = preg_match('/^\d{2}\/\d{2}$/', $expiry) === 1;
        if (!$confirmed || !$validCardNumber || $cardholder === '' || !$validExpiry || !preg_match('/^\d{3,4}$/', $cvv)) {
            $error = 'Enter card details in the requested formats to continue.';
        } elseif (!is_finite($amount) || $amount < 1 || $amount > 50000 || floor($amount) !== $amount) {
            $error = 'Enter a whole-number amount between ৳1 and ৳50,000.';
        } else try {
            $pdo->beginTransaction();


            $balanceQuery = $pdo->prepare("SELECT balance FROM users WHERE id = ? AND status = 'active' FOR UPDATE");
            $balanceQuery->execute([$user['id']]);
             $lockedBalance = $balanceQuery->fetchColumn();
            if ($lockedBalance === false) throw new RuntimeException('User account is unavailable.');
            $startingBalance = (float)$lockedBalance;


            $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?')->execute([$amount, $user['id']]);
            $txCode = 'WLT-DEMO-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $cardLabel = ($cardType['name'] ?? 'Card') . ' •••• ' . substr($cardNumber, -4);

            $q = $pdo->prepare('INSERT INTO transactions (tx_id,user_id,type,description,amount,direction,provider,reference,status) VALUES (?,?,?,?,?,?,?,?,?)');
            $q->execute([$txCode, $user['id'], 'Add Money', 'Demo card wallet top-up', $amount, 'credit', $cardLabel, (string)$startingBalance, 'successful']);
            $tx = (int)$pdo->lastInsertId();

            $pdo->prepare('INSERT INTO wallet_deposits (transaction_id,user_id,method,amount) VALUES (?,?,?,?)')->execute([$tx, $user['id'], 'Demo Card', $amount]);
            create_notification($pdo, $user['id'], 'Wallet topped up', money($amount) . ' added using Demo Card.');
            $pdo->commit();
            redirect('/user/add-money.php?receipt=' . $tx);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Demo payment failed. Nothing was changed.';
        }
    }
}
$submissionToken = $_SESSION['add_money_token'] ?? bin2hex(random_bytes(32));
$_SESSION['add_money_token'] = $submissionToken;
$user = current_user($pdo);
$startingBalance = (float)$user['balance'];
if (isset($_GET['receipt'])) {
    
    $receiptQuery = $pdo->prepare("SELECT * FROM transactions WHERE id = ? AND user_id = ? AND type = 'Add Money' AND provider LIKE ?");
    $receiptQuery->execute([(int)$_GET['receipt'], $user['id'], '% •••• %']);
    $receipt = $receiptQuery->fetch() ?: null;
    if ($receipt) $startingBalance = is_numeric($receipt['reference']) ? (float)$receipt['reference'] : (float)$user['balance'] - (float)$receipt['amount'];
}
$recentQuery = $pdo->prepare("SELECT t.amount, t.created_at, t.status, t.provider FROM transactions t JOIN wallet_deposits d ON d.transaction_id = t.id WHERE t.user_id = ? AND d.method = 'Demo Card' ORDER BY t.created_at DESC LIMIT 2");
$recentQuery->execute([$user['id']]);
$recentDeposits = $recentQuery->fetchAll();
$title = 'Add money';
layout_header($title, $user);
?>
<div class="dashboard-head add-money-heading"><div><div class="eyebrow">Academic simulation</div><h1>Add money</h1><p>Top up your wallet using a demo card.<br>No real payment is processed.</p></div><span class="simulation-label">Academic Simulation · Demo Card Only</span></div>
<div class="alert alert-success add-money-warning">Academic simulation. Demo card details are used only for this local WalletX demonstration.</div>
<?php if ($receipt): ?>
<section class="panel add-money-success" aria-live="polite">
    <div class="success-check">✓</div><div class="eyebrow">Demo card payment completed</div><h2>Money Added Successfully</h2>
    <p><strong><?=money($receipt['amount'])?></strong> has been added to your WalletX balance.</p>
    <dl class="success-receipt">
        <dt>Previous Balance</dt><dd><?=money($startingBalance)?></dd>
        <dt>Amount Added</dt><dd><?=money($receipt['amount'])?></dd>
        <dt>New Balance</dt><dd><?=money($startingBalance + (float)$receipt['amount'])?></dd>
        <dt>Payment Method</dt><dd><?=e($receipt['provider'])?></dd>
        <dt>Transaction ID</dt><dd><?=e($receipt['tx_id'])?></dd>
        <dt>Status</dt><dd class="credit">Completed</dd>
    </dl>
    <div class="form-actions"><a class="btn btn-secondary" href="<?=APP_URL?>/user/transaction-details.php?id=<?=(int)$receipt['id']?>">View Transaction</a><a class="btn btn-primary" href="<?=APP_URL?>/user/dashboard.php">Done</a></div>
</section>
<?php else: ?>
<form method="post" class="add-money-flow" id="demo-card-form">
    <input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="submission_token" value="<?=e($submissionToken)?>"><input type="hidden" name="confirm_payment" id="confirm-payment" value="0">
    <?php if ($error): ?><div class="alert alert-error add-money-error"><?=e($error)?></div><?php endif; ?>
    <section class="panel demo-card-panel">
        <div class="section-heading"><div><div class="eyebrow">One-time preview</div><h2>Demo Card</h2></div><span class="demo-only-tag">DEMO ONLY</span></div>
        <div class="demo-card" aria-label="Fictional WalletX academic simulation card">
            <div class="demo-card-top"><div class="demo-card-brand">WALLETX<small>ACADEMIC SIMULATION</small></div><span class="demo-watermark" data-card-preview-type>CARD</span><span class="demo-watermark">DEMO</span></div>
            <div class="demo-card-number" data-card-preview-number>•••• •••• •••• ••••</div>
            <div class="demo-card-bottom"><div><small>CARDHOLDER</small><strong data-card-preview-name>CARDHOLDER NAME</strong></div><div><small>EXPIRES</small><strong data-card-preview-expiry>MM/YY</strong></div><div><small>CVV</small><strong>•••</strong></div></div>
        </div>
        <div class="demo-card-caption">Fictional test details only. This is not a usable bank card.</div>
    </section>
    <div class="add-money-controls">
        <section class="panel card-details-panel">
            <div class="section-heading"><div><div class="eyebrow">Card details</div><h2>Demo card information</h2></div></div>
            <div class="field"><label for="card-number">Card Number</label><input id="card-number" name="card_number" type="text" inputmode="numeric" autocomplete="off" maxlength="19" required aria-describedby="card-type-help"><small id="card-type-help" data-card-type-help>Supported card type will be detected as you type.</small></div>
            <div class="field"><label for="cardholder">Cardholder Name</label><input id="cardholder" name="cardholder" type="text" autocomplete="off" required></div>
            <div class="form-grid add-card-meta"><div class="field"><label for="expiry">Expiry Date</label><input id="expiry" name="expiry" type="text" inputmode="numeric" autocomplete="off" maxlength="5" placeholder="MM/YY" required></div><div class="field"><label for="cvv">CVV</label><input id="cvv" name="cvv" type="password" inputmode="numeric" autocomplete="off" maxlength="4" required></div></div>
            <p class="demo-card-note" id="demo-card-note">Demo card details are used only for academic simulation.</p>
        </section>
        <section class="panel amount-panel">
            <div class="section-heading"><div><div class="eyebrow">Wallet top-up</div><h2>Amount</h2></div></div>
            <div class="field amount-field"><label for="add-amount">Amount to Add</label><div class="currency-input"><span>৳</span><input id="add-amount" name="amount" type="number" min="1" max="50000" step="1" value="1000" required></div></div>
            <div class="quick-amounts add-money-quick" aria-label="Quick amount"><button type="button" class="btn btn-secondary" data-add-amount="500">৳500</button><button type="button" class="btn btn-secondary is-selected" data-add-amount="1000">৳1,000</button><button type="button" class="btn btn-secondary" data-add-amount="2000">৳2,000</button><button type="button" class="btn btn-secondary" data-add-amount="5000">৳5,000</button></div>
            <div class="balance-preview"><div><span>Current Balance</span><strong><?=money($startingBalance)?></strong></div><div><span>Amount to Add</span><strong data-balance-add>৳1,000</strong></div><div><span>Processing Fee</span><strong>৳0</strong></div><div class="balance-preview-total"><span>New Balance</span><strong data-balance-new><?=money($startingBalance + 1000)?></strong></div></div>
            <button class="btn btn-primary add-money-submit" type="button" data-open-confirm disabled>Add ৳1,000 to Wallet</button>
            <p class="no-payment-note">Academic simulation only. No real payment will occur.</p>
        </section>
    </div>
    <dialog class="demo-confirm-dialog" id="demo-confirm-dialog" aria-labelledby="confirm-title">
        <div class="confirm-dialog-content"><div class="eyebrow">Academic simulation</div><h2 id="confirm-title">Confirm Demo Payment</h2><div class="confirm-list"><div><span>Payment Method</span><strong data-confirm-method>Card ···· ••••</strong></div><div><span>Amount</span><strong data-confirm-amount>৳1,000</strong></div><div><span>Processing Fee</span><strong>৳0</strong></div><div><span>New Balance</span><strong data-confirm-balance><?=money($startingBalance + 1000)?></strong></div></div><p>This is an academic simulation. No real payment will occur.</p><div class="form-actions"><button type="button" class="btn btn-secondary" data-close-confirm>Cancel</button><button type="submit" class="btn btn-primary" data-confirm-submit>Confirm Payment</button></div></div>
    </dialog>
</form>
<?php endif; ?>
<section class="panel recent-demo-deposits">
    <div class="section-heading"><div><div class="eyebrow">Your activity</div><h2>Recent Deposits</h2></div></div>
    <?php if ($recentDeposits): foreach ($recentDeposits as $deposit): $depositDate = strtotime($deposit['created_at']); $today = date('Y-m-d', $depositDate) === date('Y-m-d'); $yesterday = date('Y-m-d', $depositDate) === date('Y-m-d', strtotime('-1 day')); ?>
    <div class="activity-row"><div class="activity-icon">＋</div><div class="activity-info"><strong><?=e($deposit['provider'])?></strong><small><?=$today ? 'Today, ' . date('g:i A', $depositDate) : ($yesterday ? 'Yesterday' : date('M j, Y', $depositDate))?></small></div><div class="recent-deposit-meta"><strong class="amount credit">+<?=money($deposit['amount'])?></strong><small class="credit"><?=$deposit['status'] === 'successful' ? 'Completed' : e(ucfirst($deposit['status']))?></small></div></div>
    <?php endforeach; else: ?><p class="muted no-demo-deposits">No Demo Card deposits yet.</p><?php endif; ?>
</section>
<?php layout_footer(); ?>