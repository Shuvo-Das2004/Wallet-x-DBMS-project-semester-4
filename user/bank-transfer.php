<?php
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/functions.php';
require_login();
walletx_require_service('service_bank_transfer', 'WalletX to Bank', '/user/dashboard.php');

$user = current_user($pdo);
$title = 'WalletX to Bank';
$error = '';
$fee = 0.00;
$banks = [
    'Dutch-Bangla Bank',
    'BRAC Bank',
    'City Bank',
    'Eastern Bank',
    'Prime Bank',
    'Bank Asia',
    'United Commercial Bank',
    'Standard Chartered Bangladesh',
    'Islami Bank Bangladesh',
    'Mutual Trust Bank',
];
$stage = 'bank';
$selectedBank = (string)($_SESSION['bank_transfer_bank'] ?? '');
if (!in_array($selectedBank, $banks, true)) {
    $selectedBank = $banks[0];
}
$accountHolderInput = 'Demo User';
$accountNumberInput = '1234567890123';
$amountInput = '';
$review = $_SESSION['bank_transfer_review'] ?? null;
$success = null;

if (is_array($review) && (($review['user_id'] ?? null) !== (int)$user['id'] || ($review['expires'] ?? 0) < time())) {
    unset($_SESSION['bank_transfer_review']);
    $review = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['success'])) {
    $pendingSuccess = $_SESSION['bank_transfer_success'] ?? null;
    if (is_array($pendingSuccess) && ($pendingSuccess['user_id'] ?? null) === (int)$user['id']) {
        $success = $pendingSuccess;
        unset($_SESSION['bank_transfer_success']);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $step = (string)($_POST['step'] ?? '');

    if (isset($_POST['cancel'])) {
        $cancelReview = $_SESSION['bank_transfer_review'] ?? null;
        unset($_SESSION['bank_transfer_review']);
        $review = null;
        $stage = 'details';
        $selectedBank = (string)($_SESSION['bank_transfer_bank'] ?? '');
        if (is_array($cancelReview)) {
            $accountHolderInput = (string)($cancelReview['account_holder'] ?? '');
            $accountNumberInput = (string)($cancelReview['account_number'] ?? '');
            $amountInput = (string)($cancelReview['amount'] ?? '');
            $selectedBank = (string)($cancelReview['bank_name'] ?? $selectedBank);
        }
    } elseif ($step === 'bank_back') {
        unset($_SESSION['bank_transfer_bank']);
        unset($_SESSION['bank_transfer_review']);
        $review = null;
        $stage = 'bank';
        $selectedBank = $banks[0];
    } elseif ($step === 'bank') {
        $selectedBank = trim((string)($_POST['bank_name'] ?? ''));
        if (!in_array($selectedBank, $banks, true)) {
            $error = 'Choose a bank from the list.';
            $stage = 'bank';
        } else {
            $_SESSION['bank_transfer_bank'] = $selectedBank;
            unset($_SESSION['bank_transfer_review']);
            $review = null;
            $stage = 'details';
        }
    } elseif ($step === 'review') {
        $selectedBank = trim((string)($_POST['bank_name'] ?? ''));
        $accountNumber = preg_replace('/\s+/', '', trim((string)($_POST['account_number'] ?? '')));
        $accountHolder = trim((string)($_POST['account_holder'] ?? ''));
        $amount = round((float)($_POST['amount'] ?? 0), 2);
        $accountHolderInput = $accountHolder;
        $accountNumberInput = $accountNumber;
        $amountInput = (string)($_POST['amount'] ?? '');

        if (!in_array($selectedBank, $banks, true)) {
            $error = 'Choose a supported bank.';
            $stage = 'bank';
        } elseif (!preg_match('/^[0-9]{8,20}$/', $accountNumber)) {
            $error = 'Enter an 8 to 20 digit bank account number.';
            $stage = 'details';
        } elseif ($accountHolder === '' || mb_strlen($accountHolder) > 120) {
            $error = 'Enter a valid account holder name.';
            $stage = 'details';
        } elseif (!is_finite($amount) || $amount <= 0) {
            $error = 'Enter a transfer amount greater than zero.';
            $stage = 'details';
        } else {
            $balanceQuery = $pdo->prepare("SELECT balance FROM users WHERE id = ? AND status = 'active' LIMIT 1");
            $balanceQuery->execute([$user['id']]);
            $currentBalance = $balanceQuery->fetchColumn();
            if ($currentBalance === false || $amount + $fee > (float)$currentBalance) {
                $error = 'Insufficient WalletX Balance. Available: ' . money($currentBalance === false ? 0 : $currentBalance);
                $stage = 'details';
            } else {
                $lastFour = substr($accountNumber, -4);
                $maskedAccount = '**** **** **** ' . $lastFour;
                $reference = 'WXB-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
                $review = [
                    'user_id' => (int)$user['id'],
                    'bank_name' => $selectedBank,
                    'account_number' => $accountNumber,
                    'masked_account' => $maskedAccount,
                    'account_holder' => $accountHolder,
                    'branch' => '',
                    'amount' => $amount,
                    'fee' => $fee,
                    'reference' => $reference,
                    'expires' => time() + 900,
                ];
                $_SESSION['bank_transfer_review'] = $review;
                $_SESSION['bank_transfer_bank'] = $selectedBank;
                $stage = 'review';
            }
        }
    } elseif ($step === 'confirm') {
        $review = $_SESSION['bank_transfer_review'] ?? null;
        if (!is_array($review) || ($review['user_id'] ?? null) !== (int)$user['id'] || ($review['expires'] ?? 0) < time() || !in_array($review['bank_name'] ?? '', $banks, true)) {
            unset($_SESSION['bank_transfer_review']);
            $review = null;
            $error = 'Your transfer review expired. Please enter the details again.';
            $stage = 'details';
        } else {
            unset($_SESSION['bank_transfer_review']);
            try {
                $pdo->beginTransaction();
                debit_balance($pdo, (int)$user['id'], (float)$review['amount'] + (float)$review['fee']);

                $description = 'Transfer to ' . $review['bank_name'] . ' account ending ' . substr($review['account_number'], -4);
                $transaction = $pdo->prepare('INSERT INTO transactions (tx_id, user_id, type, description, amount, direction, provider, reference, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $transaction->execute([$review['reference'], $user['id'], 'WalletX to Bank', $description, $review['amount'], 'debit', $review['bank_name'] . ' · ' . $review['masked_account'], $review['reference'], 'successful']);
                $transactionId = (int)$pdo->lastInsertId();
                $transfer = $pdo->prepare('INSERT INTO bank_transfers (transaction_id, user_id, bank_name, account_number, account_holder, branch, amount, fee, total, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $transfer->execute([$transactionId, $user['id'], $review['bank_name'], $review['account_number'], $review['account_holder'], null, $review['amount'], $review['fee'], $review['amount'] + $review['fee'], 'completed']);
                $balanceQuery = $pdo->prepare('SELECT balance FROM users WHERE id = ?');
                $balanceQuery->execute([$user['id']]);
                $newBalance = (float)$balanceQuery->fetchColumn();
                create_notification($pdo, (int)$user['id'], 'Bank transfer completed', money($review['amount']) . ' transferred to ' . $review['bank_name'] . ' (demo).');
                $pdo->commit();

                unset($_SESSION['bank_transfer_bank']);
                $_SESSION['bank_transfer_success'] = [
                    'user_id' => (int)$user['id'],
                    'bank_name' => $review['bank_name'],
                    'masked_account' => $review['masked_account'],
                    'amount' => $review['amount'],
                    'fee' => $review['fee'],
                    'reference' => $review['reference'],
                    'balance' => $newBalance,
                ];
                redirect('/user/bank-transfer.php?success=1');
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $_SESSION['bank_transfer_review'] = $review;
                $error = $exception instanceof RuntimeException && $exception->getMessage() === 'Insufficient balance.'
                    ? 'Insufficient WalletX Balance. No money was deducted.'
                    : 'Bank transfer could not be completed. Nothing was deducted.';
                $stage = 'review';
            }
        }
    } else {
        $error = 'Invalid transfer step. Please start again.';
        $stage = 'bank';
    }
}

if ($success) $stage = 'success';
elseif ($review && $stage === 'bank') $stage = 'review';

layout_header($title, $user);
?>
<div class="dashboard-head">
    <div>
        <div class="eyebrow">Simulated bank service</div>
        <h1>WalletX to Bank</h1>
        <p>Send funds to a demo bank destination. This simulation does not connect to real banks or financial networks.</p>
    </div>
</div>
<section class="panel form-card bank-transfer-card">
    <div class="stepper" aria-label="Bank transfer steps"><span class="<?=in_array($stage, ['bank', 'details', 'review', 'success'], true) ? 'active' : ''?>">Bank</span><span class="<?=in_array($stage, ['details', 'review', 'success'], true) ? 'active' : ''?>">Account</span><span class="<?=in_array($stage, ['review', 'success'], true) ? 'active' : ''?>">Review</span><span class="<?=$stage === 'success' ? 'active' : ''?>">Success</span></div>
    <div class="alert alert-success">Demo bank transfer. No real bank account verification or external API is used. Transfer fee: <?=money($fee)?>.</div>
    <?php if ($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>

    <?php if ($success): ?>
        <div class="receipt">
            <div class="check">✓</div>
            <h2>Transfer Successful</h2>
            <p class="muted"><?=money($success['amount'])?> sent to <?=e($success['bank_name'])?> · account ending <?=e(substr($success['masked_account'], -4))?></p>
            <dl>
                <dt>Transaction ID</dt><dd><?=e($success['reference'])?></dd>
                <dt>Status</dt><dd class="credit">Completed</dd>
                <dt>Transfer Amount</dt><dd><?=money($success['amount'])?></dd>
                <dt>Fee</dt><dd><?=money($success['fee'])?></dd>
                <dt>New WalletX Balance</dt><dd><?=money($success['balance'])?></dd>
            </dl>
            <a class="btn btn-primary" style="margin-top:24px" href="<?=APP_URL?>/user/history.php">View transaction history</a>
        </div>
    <?php elseif ($stage === 'review' && $review): ?>
        <div class="review-card">
            <div class="eyebrow">Step 3 · Review &amp; confirm</div>
            <h2>WalletX to Bank</h2>
            <dl class="review-list">
                <dt>Bank</dt><dd><?=e($review['bank_name'])?></dd>
                <dt>Account Holder</dt><dd><?=e($review['account_holder'])?></dd>
                <dt>Account Number</dt><dd><?=e($review['masked_account'])?></dd>
                <dt>Transfer Amount</dt><dd><?=money($review['amount'])?></dd>
                <dt>Fee</dt><dd><?=money($review['fee'])?></dd>
                <dt>Total Deduction</dt><dd><strong><?=money($review['amount'] + $review['fee'])?></strong></dd>
            </dl>
            <form method="post" class="form-actions">
                <input type="hidden" name="csrf" value="<?=csrf_token()?>">
                <input type="hidden" name="step" value="confirm">
                <button class="btn btn-secondary" name="cancel" value="1" type="submit">Back</button>
                <button class="btn btn-primary" type="submit">Confirm Transfer</button>
            </form>
        </div>
    <?php elseif ($stage === 'details'): ?>
        <div class="eyebrow">Step 2 · Account &amp; amount</div>
        <h2>Enter destination details</h2>
        <p class="muted">Available WalletX balance: <strong><?=money($user['balance'])?></strong></p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=csrf_token()?>">
            <input type="hidden" name="step" value="review">
            <input type="hidden" name="bank_name" value="<?=e($selectedBank)?>">
            <div class="field"><label for="account-holder">Account holder name</label><input id="account-holder" name="account_holder" maxlength="120" required placeholder="Shuvo Das" value="<?=e($accountHolderInput)?>"></div>
            <div class="field"><label for="account-number">Bank account number</label><input id="account-number" name="account_number" inputmode="numeric" pattern="[0-9]{8,20}" minlength="8" maxlength="20" required placeholder="1234567890123" value="<?=e($accountNumberInput)?>"></div>
            <div class="field">
                <label for="bank-amount">Transfer amount</label>
                <input id="bank-amount" name="amount" type="number" min="1" max="<?=e(max(0, (float)$user['balance'] - $fee))?>" step="0.01" required value="<?=e($amountInput)?>">
                <div class="quick-amounts" aria-label="Choose a quick amount">
                    <?php foreach ([500, 1000, 2000, 5000] as $quickAmount): ?><button class="btn btn-secondary" type="button" data-quick-amount="<?=$quickAmount?>"><?=money($quickAmount)?></button><?php endforeach; ?>
                    <span>or enter a custom amount</span>
                </div>
                <small>Available: <?=money($user['balance'])?> · Fee: <?=money($fee)?></small>
            </div>
            <div class="form-actions"><button class="btn btn-secondary" type="submit" form="bank-back">Back</button><button class="btn btn-primary" type="submit">Review Transfer</button></div>
        </form>
        <form id="bank-back" method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="step" value="bank_back"></form>
    <?php else: ?>
        <div class="eyebrow">Step 1 · Select bank</div>
        <h2>Choose a Bank</h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=csrf_token()?>">
            <input type="hidden" name="step" value="bank">
            <div class="field">
                <label for="bank-name">Destination bank</label>
                <select id="bank-name" name="bank_name" required>
                    <option value="">Choose a bank</option>
                    <?php foreach ($banks as $bank): ?><option value="<?=e($bank)?>" <?= $selectedBank === $bank ? 'selected' : '' ?>><?=e($bank)?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="form-actions"><a class="btn btn-secondary" href="<?=APP_URL?>/user/dashboard.php">Cancel</a><button class="btn btn-primary" type="submit">Continue</button></div>
        </form>
    <?php endif; ?>
</section>
<?php layout_footer(); ?>