<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../includes/functions.php';
require_admin();

$title = 'System Settings';
$controls = walletx_load_controls();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $controls['maintenance_mode'] = !empty($_POST['maintenance_mode']);
    $controls['system_notice'] = trim((string)($_POST['system_notice'] ?? 'WalletX is running normally.')) ?: 'WalletX is running normally.';
    $controls['app_name'] = trim((string)($_POST['app_name'] ?? APP_NAME)) ?: APP_NAME;
    walletx_save_controls($controls);
    walletx_log_admin_action('Updated system settings', 'system', 'Maintenance mode: ' . ($controls['maintenance_mode'] ? 'on' : 'off'));
    flash('success', 'System settings were updated.');
    redirect('/admin/settings.php');
}

layout_header($title, null);
?>
<nav class="admin-breadcrumb" aria-label="Breadcrumb">
    <a href="<?=APP_URL?>/admin/index.php">Admin Dashboard</a>
    <span>/</span>
    <span>System</span>
    <span>/</span>
    <strong>System Settings</strong>
</nav>
<div class="dashboard-head">
    <div>
        <div class="eyebrow">System · System Settings</div>
        <h1>WalletX configuration</h1>
        <p>Maintain the central application control settings for the wallet system.</p>
    </div>
</div>

<section class="panel form-card">
    <form method="post">
        <input type="hidden" name="csrf" value="<?=csrf_token()?>">
        <div class="field">
            <label>Application name</label>
            <input type="text" name="app_name" value="<?=e($controls['app_name'] ?? APP_NAME)?>">
        </div>
        <div class="field">
            <label>System notice</label>
            <input type="text" name="system_notice" value="<?=e($controls['system_notice'] ?? 'WalletX is running normally.')?>">
        </div>
        <div class="field">
            <label><input type="checkbox" name="maintenance_mode" value="1" <?= !empty($controls['maintenance_mode']) ? 'checked' : '' ?>> Maintenance mode</label>
        </div>
        <div class="form-actions">
            <button class="btn btn-primary" type="submit">Save settings</button>
        </div>
    </form>
</section>
<?php layout_footer(); ?>