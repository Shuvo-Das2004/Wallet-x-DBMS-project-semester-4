<?php
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/functions.php';
require_login();
walletx_require_service('service_education_fee', 'Education Fee', '/user/dashboard.php');

$user = current_user($pdo);
$universities = [
    'premier' => 'Premier University',
    'cu' => 'University of Chittagong',
    'cuet' => 'Chittagong University of Engineering & Technology (CUET)',
    'east_delta' => 'East Delta University',
    'iiuc' => 'International Islamic University Chittagong (IIUC)',
    'north_south' => 'North South University',
    'brac' => 'BRAC University',
    'daffodil' => 'Daffodil International University',
];
$studentNames = ['Ayesha Rahman', 'Tanvir Ahmed', 'Nusrat Jahan', 'Samiul Hasan'];
$semesters = ['Spring 2026', 'Summer 2026', 'Fall 2026'];
$stage = 'select';
$universityKey = '';
$studentId = '';
$invoice = null;
$error = '';

$buildInvoice = static function (string $universityKey, string $studentId) use ($universities, $studentNames, $semesters): array {
    $hash = hash('sha256', $universityKey . '|' . strtoupper($studentId));
    $variation = hexdec(substr($hash, 0, 2)) % 4;
    $tuition = 25000 + ($variation * 1000);
    $semesterFee = 5000 + ($variation * 250);
    $otherFees = 2000 + ((hexdec(substr($hash, 2, 2)) % 3) * 250);

    return [
        'university' => $universities[$universityKey],
        'student_name' => $studentNames[hexdec(substr($hash, 4, 2)) % count($studentNames)],
        'semester' => $semesters[hexdec(substr($hash, 6, 2)) % count($semesters)],
        'tuition' => $tuition,
        'semester_fee' => $semesterFee,
        'other_fees' => $otherFees,
        'total' => $tuition + $semesterFee + $otherFees,
    ];
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $stage = (string)($_POST['step'] ?? 'select');
    $universityKey = trim((string)($_POST['university'] ?? ''));
    $studentId = trim((string)($_POST['student_id'] ?? ''));

    if (!array_key_exists($universityKey, $universities)) {
        $stage = 'select';
        $error = 'Choose a university from the list.';
    } elseif ($stage === 'select') {
        $stage = 'student';
    } elseif (in_array($stage, ['review', 'pay'], true)) {
        if (!preg_match('/^[A-Za-z0-9-]{4,20}$/', $studentId)) {
            $stage = 'student';
            $error = 'Enter a valid demo Student ID using 4 to 20 letters or numbers.';
        } else {
            $invoice = $buildInvoice($universityKey, $studentId);
            $stage = 'review';

            if (($_POST['step'] ?? '') === 'pay') {
                $review = $_SESSION['education_fee_review'] ?? null;
                if (!is_array($review) || ($review['user_id'] ?? null) !== (int)$user['id'] || ($review['university'] ?? '') !== $universityKey || ($review['student_id'] ?? '') !== strtoupper($studentId) || ($review['expires'] ?? 0) < time()) {
                    unset($_SESSION['education_fee_review']);
                    $stage = 'student';
                    $error = 'Review your tuition invoice before confirming payment.';
                } else {
                try {
                    $pdo->beginTransaction();
                    debit_balance($pdo, (int)$user['id'], (float)$invoice['total']);

                    $reference = 'EDU-' . strtoupper($studentId);
                    $description = 'Tuition fee for ' . $invoice['university'] . ' - ' . strtoupper($studentId) . ' - ' . $invoice['semester'];
                    $transaction = $pdo->prepare('INSERT INTO transactions (tx_id, user_id, type, description, amount, direction, provider, reference, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $transaction->execute([tx_code(), $user['id'], 'Education Fee', $description, $invoice['total'], 'debit', $invoice['university'], $reference, 'successful']);
                    $transactionId = (int)$pdo->lastInsertId();
                    create_notification($pdo, (int)$user['id'], 'Education fee paid', money($invoice['total']) . ' paid to ' . $invoice['university'] . '.');
                    $pdo->commit();
                    unset($_SESSION['education_fee_review']);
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
                $_SESSION['education_fee_review'] = [
                    'user_id' => (int)$user['id'],
                    'university' => $universityKey,
                    'student_id' => strtoupper($studentId),
                    'expires' => time() + 900,
                ];
            }
        }
    } else {
        $stage = 'select';
        $error = 'Invalid payment step. Please start again.';
    }
}

$title = 'Education Fee';
layout_header($title, $user);
?>
<div class="dashboard-head">
    <div>
        <div class="eyebrow">Campus payments</div>
        <h1>Education fee</h1>
        <p>Review and pay a demo tuition invoice through your WalletX balance.</p>
    </div>
</div>
<section class="panel form-card">
    <div class="alert alert-success">Demo university service. Student IDs and invoices are generated locally; no university systems are contacted.</div>
    <div class="stepper"><span class="<?= $stage === 'select' ? 'active' : '' ?>">1. University</span><span class="<?= $stage === 'student' ? 'active' : '' ?>">2. Student ID</span><span class="<?= $stage === 'review' ? 'active' : '' ?>">3. Review &amp; pay</span></div>
    <?php if ($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>

    <?php if ($stage === 'select'): ?>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=csrf_token()?>">
            <input type="hidden" name="step" value="select">
            <div class="field">
                <label for="university">University</label>
                <select id="university" name="university" required>
                    <option value="">Choose a university</option>
                    <?php foreach ($universities as $key => $name): ?>
                        <option value="<?=e($key)?>"><?=e($name)?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-actions"><a class="btn btn-secondary" href="<?=APP_URL?>/user/bills.php">Cancel</a><button class="btn btn-primary" type="submit">Continue</button></div>
        </form>
    <?php elseif ($stage === 'student'): ?>
        <div class="eyebrow"><?=e($universities[$universityKey])?></div>
        <h2>Student details</h2>
        <p class="muted">Use any demo ID, such as 20260001 or 20261234. No real university verification is performed.</p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=csrf_token()?>">
            <input type="hidden" name="step" value="review">
            <input type="hidden" name="university" value="<?=e($universityKey)?>">
            <div class="field">
                <label for="student-id">Student ID</label>
                <input id="student-id" name="student_id" required minlength="4" maxlength="20" pattern="[A-Za-z0-9-]{4,20}" value="<?=e($studentId)?>" placeholder="20260001">
            </div>
            <div class="form-actions"><a class="btn btn-secondary" href="<?=APP_URL?>/user/education.php">Change university</a><button class="btn btn-primary" type="submit">Show invoice</button></div>
        </form>
    <?php elseif ($invoice): ?>
        <h2>Review tuition payment</h2>
        <p class="muted">Check the demo invoice before confirming payment.</p>
        <dl class="review-list">
            <dt>University</dt><dd><?=e($invoice['university'])?></dd>
            <dt>Student ID</dt><dd><?=e(strtoupper($studentId))?></dd>
            <dt>Student Name</dt><dd><?=e($invoice['student_name'])?></dd>
            <dt>Semester</dt><dd><?=e($invoice['semester'])?></dd>
            <dt>Tuition Fee</dt><dd><?=money($invoice['tuition'])?></dd>
            <dt>Semester Fee</dt><dd><?=money($invoice['semester_fee'])?></dd>
            <dt>Lab/Library Fee</dt><dd><?=money($invoice['other_fees'])?></dd>
            <dt><strong>Total Amount</strong></dt><dd><strong><?=money($invoice['total'])?></strong></dd>
        </dl>
        <p class="muted">Wallet balance: <?=money($user['balance'])?></p>
        <form method="post">
            <input type="hidden" name="csrf" value="<?=csrf_token()?>">
            <input type="hidden" name="step" value="pay">
            <input type="hidden" name="university" value="<?=e($universityKey)?>">
            <input type="hidden" name="student_id" value="<?=e($studentId)?>">
            <div class="form-actions"><a class="btn btn-secondary" href="<?=APP_URL?>/user/education.php">Cancel</a><button class="btn btn-primary" type="submit">Pay Tuition Fee</button></div>
        </form>
    <?php endif; ?>
</section>
<?php layout_footer(); ?>