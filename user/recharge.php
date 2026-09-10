<?php
require __DIR__.'/../config/config.php';
require __DIR__.'/../includes/functions.php';
require_login();
walletx_require_service('service_mobile_recharge', 'Mobile Recharge', '/user/dashboard.php');
$user = current_user($pdo);
$error = '';
$submissionToken = $_SESSION['recharge_token'] ?? bin2hex(random_bytes(32));
$_SESSION['recharge_token'] = $submissionToken;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $mobile = trim($_POST['mobile'] ?? '');
    $operator = trim($_POST['operator'] ?? '');
    $amount = round((float)($_POST['amount'] ?? 0), 2);
    $submittedToken = (string)($_POST['submission_token'] ?? '');
    if (!hash_equals($submissionToken, $submittedToken)) {
        $error = 'This recharge request has already been submitted. Please try again.';
    } else {
        unset($_SESSION['recharge_token']);
        if (!preg_match('/^01[3-9][0-9]{8}$/', $mobile) || !$operator || !is_finite($amount) || $amount <= 0) $error = 'Please complete all recharge fields.';
        elseif ($user['balance'] < $amount) $error = 'Insufficient balance. Available: '.money($user['balance']);
        else try {
            $pdo->beginTransaction();
            debit_balance($pdo, $user['id'], $amount);
            $q = $pdo->prepare('INSERT INTO transactions (tx_id,user_id,type,description,amount,direction,provider) VALUES (?,?,?,?,?,?,?)');
            $q->execute([tx_code(), $user['id'], 'Mobile Recharge', 'Recharge '.$mobile, $amount, 'debit', $operator]);
            $tx = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO mobile_recharges (transaction_id,user_id,mobile,operator,amount) VALUES (?,?,?,?,?)')->execute([$tx, $user['id'], $mobile, $operator, $amount]);
            create_notification($pdo, $user['id'], 'Recharge successful', money($amount).' recharge sent to '.$mobile.'.');
            $pdo->commit();
            redirect('/user/transaction-details.php?id='.$tx);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Recharge failed. Nothing was deducted.';
        }
    }
}
$submissionToken = $_SESSION['recharge_token'] ?? bin2hex(random_bytes(32));
$_SESSION['recharge_token'] = $submissionToken;
$title = 'Mobile Recharge';
layout_header($title, $user);
?><div class="dashboard-head"><div><div class="eyebrow">Stay connected</div><h1>Mobile Recharge</h1><p>Recharge any mobile number instantly.</p></div></div><section class="panel form-card"><div class="alert alert-success">Academic simulation. No real mobile operator API is connected.</div><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="submission_token" value="<?=e($submissionToken)?>"><?php if($error):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?><div class="field"><label>Mobile number</label><input name="mobile" required placeholder="01700000000"></div><div class="form-grid"><div class="field"><label>Operator</label><select name="operator" required><option value="">Choose operator</option><option>Grameenphone</option><option>Robi</option><option>Airtel</option><option>Banglalink</option><option>Teletalk</option></select></div><div class="field"><label>Recharge amount</label><input type="number" min="1" step="0.01" name="amount" required></div></div><div class="form-actions"><a class="btn btn-secondary" href="<?=APP_URL?>/user/dashboard.php">Cancel</a><button class="btn btn-primary" type="submit">Confirm Recharge</button></div></form></section><?php layout_footer(); ?>
