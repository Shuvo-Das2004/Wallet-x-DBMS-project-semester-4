<?php
require __DIR__.'/../config/config.php';
require __DIR__.'/../includes/functions.php';
require_login();
walletx_require_service('service_send_money', 'Send Money', '/user/dashboard.php');

$user = current_user($pdo);
$error = '';
$review = $_SESSION['send_money_review'] ?? null;
if (is_array($review) && (($review['user_id'] ?? null) !== (int)$user['id'] || ($review['expires'] ?? 0) < time())) {
    unset($_SESSION['send_money_review']);
    $review = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (isset($_POST['confirm']) && is_array($review)) {
        $q = $pdo->prepare("SELECT id,name,mobile FROM users WHERE mobile=? AND status='active'");
        $q->execute([$review['mobile']]);
        $receiver = $q->fetch();
        $amount = (float)$review['amount'];
        if (!$receiver || $receiver['id'] === $user['id']) {
            $error = 'The selected WalletX recipient is no longer available.';
        } else {
            try {
                $pdo->beginTransaction();
                debit_balance($pdo, $user['id'], $amount);
                $pdo->prepare('UPDATE users SET balance=balance+? WHERE id=?')->execute([$amount, $receiver['id']]);
                $q = $pdo->prepare('INSERT INTO transactions (tx_id,user_id,type,description,amount,direction,related_user_id,provider,reference) VALUES (?,?,?,?,?,?,?,?,?)');
                $q->execute([tx_code(), $user['id'], 'Send Money', 'Transfer to '.$receiver['name'], $amount, 'debit', $receiver['id'], $receiver['name'], $review['reference']]);
                $senderTx = (int)$pdo->lastInsertId();
                $q->execute([tx_code(), $receiver['id'], 'Money Received', 'Received from '.$user['name'], $amount, 'credit', $user['id'], $user['name'], $review['reference']]);
                create_notification($pdo, $user['id'], 'Money sent', money($amount).' sent to '.$receiver['name'].'.');
                create_notification($pdo, $receiver['id'], 'Money received', 'You received '.money($amount).' from '.$user['name'].'.');
                $pdo->commit();
                unset($_SESSION['send_money_review']);
                redirect('/user/transaction-details.php?id='.$senderTx);
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'We could not complete this transfer. Nothing was deducted.';
            }
        }
    } elseif (isset($_POST['cancel'])) {
        unset($_SESSION['send_money_review']);
        $review = null;
    } else {
        $mobile = trim($_POST['mobile'] ?? '');
        $amount = round((float)($_POST['amount'] ?? 0), 2);
        $reference = trim($_POST['reference'] ?? '');
        if (!preg_match('/^01[3-9][0-9]{8}$/', $mobile)) {
            $error = 'Enter a valid Bangladesh mobile number.';
        } elseif ($mobile === $user['mobile']) {
            $error = 'You cannot send money to your own account.';
        } elseif ($amount <= 0 || !is_finite($amount)) {
            $error = 'Enter an amount greater than zero.';
        } elseif (mb_strlen($reference) > 120) {
            $error = 'Reference must be 120 characters or fewer.';
        } else {
            $q = $pdo->prepare("SELECT id,name,mobile FROM users WHERE mobile=? AND status='active'");
            $q->execute([$mobile]);
            $receiver = $q->fetch();
            if (!$receiver) {
                $error = 'No active WalletX user found with this mobile number.';
            } elseif ($amount > (float)$user['balance']) {
                $error = 'Insufficient WalletX balance. Available: '.money($user['balance']).'.';
            } else {
                $review = ['user_id' => (int)$user['id'], 'mobile' => $mobile, 'name' => $receiver['name'], 'amount' => round($amount, 2), 'reference' => $reference, 'expires' => time() + 900];
                $_SESSION['send_money_review'] = $review;
            }
        }
    }
}

$title = 'Send Money';
layout_header($title, $user);
?>
<div class="dashboard-head">
    <div>
        <div class="eyebrow">WalletX to WalletX</div>
        <h1>Send Money</h1>
        <p>Send money securely to any WalletX user.</p>
    </div>
    <div class="muted">Available <strong><?=money($user['balance'])?></strong></div>
</div>
<section class="panel form-card">
    <div class="stepper" aria-label="Send money steps"><span class="active">1 Recipient</span><span class="<?=$review ? 'active' : ''?>">2 Review</span><span>3 Complete</span></div>
    <?php if ($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>
    <?php if ($review): ?>
        <div class="review-card">
            <div class="eyebrow">Final confirmation</div>
            <h2>Confirm Transfer</h2>
            <dl class="review-list">
                <dt>Receiver</dt><dd><?=e($review['mobile'])?></dd>
                <dt>Receiver name</dt><dd><?=e($review['name'])?></dd>
                <dt>Amount</dt><dd><?=money($review['amount'])?></dd>
                <dt>Transfer fee</dt><dd><?=money(0)?></dd>
                <dt>Total</dt><dd><strong><?=money($review['amount'])?></strong></dd>
                <?php if ($review['reference'] !== ''): ?><dt>Reference</dt><dd><?=e($review['reference'])?></dd><?php endif; ?>
            </dl>
            <form method="post" class="form-actions">
                <input type="hidden" name="csrf" value="<?=csrf_token()?>">
                <button class="btn btn-secondary" name="cancel" value="1" type="submit">Cancel</button>
                <button class="btn btn-primary" name="confirm" value="1" type="submit">Confirm &amp; Send</button>
            </form>
        </div>
    <?php else: ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=csrf_token()?>">
            <div class="field"><label for="receiver-mobile">Receiver mobile number</label><input id="receiver-mobile" name="mobile" inputmode="tel" pattern="01[3-9][0-9]{8}" maxlength="11" required placeholder="01800000000" value="<?=e($_POST['mobile'] ?? '')?>"><small>Try the demo receiver: 01800000000</small></div>
            <div class="field"><label for="send-amount">Amount</label><input id="send-amount" type="number" min="1" step="0.01" name="amount" required placeholder="500"></div>
            <div class="field"><label for="send-reference">Reference <span class="muted">(optional)</span></label><input id="send-reference" name="reference" maxlength="120" placeholder="Lunch split"></div>
            <div class="alert alert-success">Available balance: <?=money($user['balance'])?></div>
            <div class="form-actions"><a class="btn btn-secondary" href="<?=APP_URL?>/user/dashboard.php">Cancel</a><button class="btn btn-primary" type="submit">Review Transfer</button></div>
        </form>
    <?php endif; ?>
</section>
<?php layout_footer(); ?>
