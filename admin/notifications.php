<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$title = 'WalletX Notices';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? 'create');
    try {
        if ($action === 'toggle') {
            $id = (int)($_POST['notice_id'] ?? 0);
            $q = $pdo->prepare("UPDATE walletx_notices SET status = IF(status = 'active', 'inactive', 'active') WHERE id = ?");
            $q->execute([$id]);
            walletx_log_admin_action('Toggled WalletX notice', 'notice:' . $id);
        } else {
            $noticeTitle = trim((string)($_POST['title'] ?? ''));
            $message = trim((string)($_POST['message'] ?? ''));
            $type = (string)($_POST['notice_type'] ?? 'general');
            $expires = trim((string)($_POST['expires_at'] ?? ''));
            if ($noticeTitle === '' || $message === '' || !in_array($type, ['general', 'maintenance', 'important', 'payment'], true)) throw new InvalidArgumentException('Title, message and notice type are required.');
            $q = $pdo->prepare('INSERT INTO walletx_notices (title, message, notice_type, status, expires_at, created_by) VALUES (?, ?, ?, \'active\', ?, ?)');
            $q->execute([$noticeTitle, $message, $type, $expires !== '' ? date('Y-m-d H:i:s', strtotime($expires)) : null, (int)$_SESSION['admin_id']]);
            walletx_log_admin_action('Created WalletX notice', 'notice:' . $pdo->lastInsertId(), $noticeTitle);
        }
        flash('success', 'WalletX notice updated successfully.');
        redirect('/admin/notifications.php');
    } catch (InvalidArgumentException $e) { $error = $e->getMessage(); }
}
$notices = $pdo->query('SELECT n.*, a.email AS admin_email FROM walletx_notices n LEFT JOIN admins a ON a.id=n.created_by ORDER BY n.created_at DESC LIMIT 50')->fetchAll();
layout_header($title, null);
?>
<div class="dashboard-head"><div><div class="eyebrow">WalletX Notices</div><h1>Notices and announcements</h1><p>Publish active maintenance, payment and general notices for users.</p></div></div>
<?php if ($error): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>
<section class="section layout-grid"><div class="panel form-card"><h2>Create notice</h2><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><div class="field"><label>Title</label><input name="title" required></div><div class="field"><label>Message</label><textarea name="message" rows="5" required></textarea></div><div class="field"><label>Type</label><select name="notice_type"><option value="general">General notice</option><option value="maintenance">Service maintenance</option><option value="important">Important announcement</option><option value="payment">Payment notice</option></select></div><div class="field"><label>Expires at <span class="muted">(optional)</span></label><input type="datetime-local" name="expires_at"></div><button class="btn btn-primary">Publish notice</button></form></div><div class="panel"><h2>Notice list</h2><?php if (!$notices): ?><div class="empty">No notices yet.</div><?php else: foreach ($notices as $notice): ?><div class="activity-row"><div class="activity-info"><strong><?=e($notice['title'])?></strong><small><?=e($notice['notice_type'])?> · <?=e($notice['status'])?> · <?=e($notice['message'])?></small></div><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="notice_id" value="<?=$notice['id']?>"><button class="btn btn-secondary"> <?= $notice['status'] === 'active' ? 'Deactivate' : 'Activate' ?> </button></form></div><?php endforeach; endif; ?></div></section>
<?php layout_footer(); ?>