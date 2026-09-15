<?php
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/functions.php';
require_login();

$category = trim((string)($_GET['category'] ?? $_POST['category'] ?? 'Electricity'));
$isTv = in_array(strtolower($category), ['tv / cable', 'tv', 'cable'], true);
if ($isTv) $category = 'TV / Cable';
walletx_require_bill_service($category);

$user = current_user($pdo);
$error = '';
$stage = 'details';
$providerName = '';
$account = '';
$amount = 0.0;
$tvProviders = ['Akash', 'Cable TV', 'Dish TV', 'Local Cable'];
$submissionToken = '';
if (!$isTv) {
    $submissionToken = $_SESSION['bill_payment_token'] ?? bin2hex(random_bytes(32));
    $_SESSION['bill_payment_token'] = $submissionToken;
}

if ($isTv) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $stage = (string)($_POST['step'] ?? 'details');
        $providerName = trim((string)($_POST['provider'] ?? ''));
        $account = preg_replace('/\s+/', '', trim((string)($_POST['account_number'] ?? '')));

        if (!in_array($providerName, $tvProviders, true) || !preg_match('/^(?:TV[0-9]{5}|[0-9]{10})$/i', $account)) {
            $stage = 'details';
            $error = 'Choose a demo TV provider and enter a valid customer ID or 10-digit smart card number.';
        } else {
            $providerBases = ['Akash' => 1200, 'Cable TV' => 750, 'Dish TV' => 1000, 'Local Cable' => 650];
            $variation = hexdec(substr(hash('sha256', $providerName . '|' . strtoupper($account)), 0, 2)) % 5;
            $amount = $providerBases[$providerName] + ($variation * 50);
            $stage = 'review';

            if (($_POST['step'] ?? '') === 'pay') {
                $review = $_SESSION['tv_bill_review'] ?? null;
                if (!is_array($review) || ($review['user_id'] ?? null) !== (int)$user['id'] || ($review['provider'] ?? '') !== $providerName || ($review['account'] ?? '') !== strtoupper($account) || ($review['expires'] ?? 0) < time()) {
                    unset($_SESSION['tv_bill_review']);
                    $stage = 'details';
                    $error = 'Review your TV bill before confirming payment.';
                } else {
                try {
                    $pdo->beginTransaction();
                    debit_balance($pdo, (int)$user['id'], $amount);

                    $reference = 'TV-' . strtoupper($account);
                    $description = 'TV bill payment for customer ' . strtoupper($account);
                    $transaction = $pdo->prepare('INSERT INTO transactions (tx_id, user_id, type, description, amount, direction, provider, reference, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $transaction->execute([tx_code(), $user['id'], 'TV Bill', $description, $amount, 'debit', $providerName, $reference, 'successful']);
                    $transactionId = (int)$pdo->lastInsertId();
                    $payment = $pdo->prepare('INSERT INTO bill_payments (transaction_id, user_id, account_id, amount) VALUES (?, ?, NULL, ?)');
                    $payment->execute([$transactionId, $user['id'], $amount]);
                    create_notification($pdo, (int)$user['id'], 'TV bill paid', money($amount) . ' paid to ' . $providerName . '.');
                    $pdo->commit();
                    unset($_SESSION['tv_bill_review']);
                    redirect('/user/transaction-details.php?id=' . $transactionId);
                } catch (RuntimeException $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    if ($exception->getMessage() === 'Insufficient balance.') {
                        $balanceQuery = $pdo->prepare('SELECT balance FROM users WHERE id = ?');
                        $balanceQuery->execute([$user['id']]);
                        $error = 'Insufficient Balance. Available: ' . money($balanceQuery->fetchColumn());
                    } else {
                        $error = 'Payment could not be processed. Nothing was deducted.';
                    }
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $error = 'Payment could not be processed. Nothing was deducted.';
                }
                }
            } else {
                $_SESSION['tv_bill_review'] = [
                    'user_id' => (int)$user['id'],
                    'provider' => $providerName,
                    'account' => strtoupper($account),
                    'expires' => time() + 900,
                ];
            }
        }
    }
} else {
    $categoryQuery = $pdo->prepare('SELECT id FROM bill_categories WHERE name = ? LIMIT 1');
    $categoryQuery->execute([$category]);
    $categoryId = $categoryQuery->fetchColumn();
    $providerQuery = $pdo->prepare('SELECT id, name FROM bill_providers WHERE category_id = ? ORDER BY name');
    $providerQuery->execute([(int)$categoryId]);
    $providers = $providerQuery->fetchAll();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $submittedToken = (string)($_POST['submission_token'] ?? '');
        if (!hash_equals($submissionToken, $submittedToken)) {
            $error = 'This bill payment request has already been submitted. Please try again.';
        } else {
            unset($_SESSION['bill_payment_token']);
        $providerId = (int)($_POST['provider_id'] ?? 0);
        $account = preg_replace('/\s+/', '', trim((string)($_POST['account_number'] ?? '')));
        $amount = round((float)($_POST['amount'] ?? 0), 2);
        $providerQuery = $pdo->prepare('SELECT id, name FROM bill_providers WHERE id = ? AND category_id = ? LIMIT 1');
        $providerQuery->execute([$providerId, (int)$categoryId]);
        $provider = $providerQuery->fetch();
        if (!$provider || !preg_match('/^[A-Za-z0-9-]{5,50}$/', $account)) $error = 'Enter a valid provider and customer/account number.';
        elseif (!is_finite($amount) || $amount <= 0) $error = 'Enter a valid payment amount.';
        elseif ($amount > (float)$user['balance']) $error = 'Insufficient WalletX balance.';
        else try {
            $pdo->beginTransaction();
            debit_balance($pdo, $user['id'], $amount);
            $txCode = tx_code();
            $description = $category . ' payment for account ' . $account;
            $transaction = $pdo->prepare('INSERT INTO transactions (tx_id, user_id, type, description, amount, direction, provider, reference, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $transaction->execute([$txCode, $user['id'], $category . ' Bill', $description, $amount, 'debit', $provider['name'], $account, 'successful']);
            $transactionId = (int)$pdo->lastInsertId();
            $payment = $pdo->prepare('INSERT INTO bill_payments (transaction_id, user_id, account_id, amount) VALUES (?, ?, NULL, ?)');
            $payment->execute([$transactionId, $user['id'], $amount]);
            create_notification($pdo, $user['id'], $category . ' bill paid', money($amount) . ' paid through the WalletX demo payment service.');
            $pdo->commit();
            redirect('/user/transaction-details.php?id=' . $transactionId);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Payment could not be processed. Nothing was deducted.';
        }
        }
    }
}

if (!$isTv) {
    $submissionToken = $_SESSION['bill_payment_token'] ?? bin2hex(random_bytes(32));
    $_SESSION['bill_payment_token'] = $submissionToken;
}

$title = $isTv ? 'TV Bill Payment' : $category . ' Bill Payment';
layout_header($title, $user);
?>
<div class="dashboard-head">
    <div>
        <div class="eyebrow">WalletX Services</div>
        <h1><?=e($category)?> bill</h1>
        <p><?= $isTv ? 'Review a demo TV subscription bill before confirming payment.' : 'Use your provider and account details. No separate customer registration is required.' ?></p>
    </div>
</div>
<section class="panel form-card">
    <div class="alert alert-success">Demo payment service. Provider and customer details are validated locally; no external provider API is contacted.</div>
    <?php if ($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>

    <?php if ($isTv && $stage === 'review'): ?>
        <h2>Review TV bill</h2>
        <p class="muted">Confirm the demo bill details before payment.</p>
        <dl class="review-list">
            <dt>Provider</dt><dd><?=e($providerName)?></dd>
            <dt>Customer ID / Smart Card</dt><dd><?=e(strtoupper($account))?></dd>
            <dt>Bill Amount</dt><dd><strong><?=money($amount)?></strong></dd>
        </dl>
        <p class="muted">Wallet balance: <?=money($user['balance'])?></p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=csrf_token()?>">
            <input type="hidden" name="category" value="TV / Cable">
            <input type="hidden" name="step" value="pay">
            <input type="hidden" name="provider" value="<?=e($providerName)?>">
            <input type="hidden" name="account_number" value="<?=e($account)?>">
            <div class="form-actions"><a class="btn btn-secondary" href="<?=APP_URL?>/user/bill-pay.php?category=TV%20%2F%20Cable">Edit details</a><button class="btn btn-primary" type="submit">Confirm &amp; Pay</button></div>
        </form>
    <?php elseif ($isTv): ?>
        <h2>TV customer details</h2>
        <p class="muted">Demo IDs include TV10001, TV20452, or a 10-digit smart card number.</p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=csrf_token()?>">
            <input type="hidden" name="category" value="TV / Cable">
            <input type="hidden" name="step" value="review">
            <div class="field">
                <label for="tv-provider">TV provider</label>
                <select id="tv-provider" name="provider" required>
                    <option value="">Choose a demo provider</option>
                    <?php foreach ($tvProviders as $providerOption): ?><option value="<?=e($providerOption)?>" <?= $providerName === $providerOption ? 'selected' : '' ?>><?=e($providerOption)?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label for="tv-customer">Customer ID / Smart Card Number</label>
                <input id="tv-customer" name="account_number" required maxlength="10" pattern="(?:TV[0-9]{5}|[0-9]{10})" value="<?=e($account)?>" placeholder="TV10001">
            </div>
            <div class="form-actions"><a class="btn btn-secondary" href="<?=APP_URL?>/user/bills.php">Cancel</a><button class="btn btn-primary" type="submit">Show demo bill</button></div>
        </form>
    <?php else: ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=csrf_token()?>">
            <input type="hidden" name="category" value="<?=e($category)?>">
            <input type="hidden" name="submission_token" value="<?=e($submissionToken)?>">
            <div class="field"><label>Provider</label><select name="provider_id" required><option value="">Choose provider</option><?php foreach ($providers as $provider): ?><option value="<?=$provider['id']?>"><?=e($provider['name'])?></option><?php endforeach; ?></select></div>
            <div class="field"><label>Customer/account number</label><input name="account_number" required minlength="5" maxlength="50" placeholder="Account or meter number"></div>
            <div class="field"><label>Amount</label><input type="number" name="amount" min="1" step="0.01" required></div>
            <div class="form-actions"><a class="btn btn-secondary" href="<?=APP_URL?>/user/bills.php">Cancel</a><button class="btn btn-primary" type="submit">Pay bill</button></div>
        </form>
    <?php endif; ?>
</section>
<?php layout_footer(); ?>