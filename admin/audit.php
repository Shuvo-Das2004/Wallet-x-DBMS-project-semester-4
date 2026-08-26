<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../includes/functions.php';
require_admin();

$title = 'Audit Logs';
$logPath = __DIR__.'/../config/audit.log';
$entries = [];
try {
    $entries = $pdo->query('SELECT l.*, COALESCE(a.email, \'system\') AS admin_email FROM admin_logs l LEFT JOIN admins a ON a.id = l.admin_id ORDER BY l.created_at DESC LIMIT 200')->fetchAll();
} catch (PDOException $e) {
    // Fall back to entries written before the audit table was introduced.
    if (file_exists($logPath)) {
        foreach (array_reverse(file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) as $line) {
            $parts = array_pad(explode(' | ', $line, 5), 5, '');
            $entries[] = ['created_at' => $parts[0], 'admin_email' => $parts[1], 'action' => $parts[2], 'target' => $parts[3], 'details' => $parts[4]];
        }
    }
}

layout_header($title, null);
?>
<nav class="admin-breadcrumb" aria-label="Breadcrumb">
    <a href="<?=APP_URL?>/admin/index.php">Admin Dashboard</a>
    <span>/</span>
    <span>System</span>
    <span>/</span>
    <strong>Audit Logs</strong>
</nav>
<div class="dashboard-head">
    <div>
        <div class="eyebrow">System · Audit Logs</div>
        <h1>System activity history</h1>
        <p>Track important admin actions, configuration changes and service updates.</p>
    </div>
</div>

<section class="panel">
    <?php if (!$entries): ?>
        <div class="empty">No admin actions have been logged yet.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>Admin</th>
                        <th>Action</th>
                        <th>Target</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($entries as $entry): ?>
                        <tr>
                            <td><?=e($entry['created_at'])?></td>
                            <td><?=e($entry['admin_email'])?></td>
                            <td><?=e($entry['action'])?></td>
                            <td><?=e($entry['target'])?></td>
                            <td><?=e($entry['details'])?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php layout_footer(); ?>