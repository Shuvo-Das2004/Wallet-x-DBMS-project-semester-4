<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../includes/functions.php';
require_admin();

$title = 'Service Control';
$controls = walletx_service_controls();
$featureControls = walletx_feature_controls();
$flashMessage = get_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $serviceKey = $_POST['service_key'] ?? '';
    $featureKey = $_POST['feature_key'] ?? '';
    $enabled = isset($_POST['enabled']) ? (int) $_POST['enabled'] : 0;

    if ($featureKey && array_key_exists($featureKey, $featureControls) && in_array($enabled, [0, 1], true)) {
        $featureLabel = ucfirst(str_replace(['feature_', '_'], [' ', ' '], $featureKey));
        try {
            walletx_set_feature_status($featureKey, $enabled === 1);
            walletx_log_admin_action('Updated feature setting', $featureKey, 'Feature set to ' . ($enabled === 1 ? 'enabled' : 'disabled'));
            flash('success', $featureLabel . ' ' . ($enabled === 1 ? 'enabled' : 'disabled') . ' successfully.');
        } catch (RuntimeException $exception) {
            flash('error', 'Unable to update ' . $featureLabel . '. No changes were made.');
        }
        $featureControls = walletx_feature_controls();
        redirect('/admin/services.php');
    }

    if ($serviceKey && array_key_exists($serviceKey, $controls) && in_array($enabled, [0, 1], true)) {
        $serviceLabel = ucfirst(str_replace(['service_', '_'], [' ', ' '], $serviceKey));
        try {
            walletx_set_service_status($serviceKey, $enabled === 1);
            walletx_log_admin_action('Updated service setting', $serviceKey, 'Service set to ' . ($enabled === 1 ? 'enabled' : 'disabled'));
            flash('success', $serviceLabel . ' ' . ($enabled === 1 ? 'enabled' : 'disabled') . ' successfully.');
        } catch (RuntimeException $exception) {
            flash('error', 'Unable to update ' . $serviceLabel . '. No changes were made.');
        }
        $controls = walletx_service_controls();
        redirect('/admin/services.php');
    }

    flash('error', 'Invalid service setting request.');
    redirect('/admin/services.php');
}

$serviceMatrix = [
    ['service_send_money', 'Send Money', 'WalletX to WalletX transfers'],
    ['service_bank_transfer', 'WalletX to Bank', 'Transfers to supported demo banks'],
    ['service_mobile_recharge', 'Mobile Recharge', 'Recharge Bangladesh mobile numbers'],
    ['service_bill_payments', 'Bill Payments', 'Master switch for bill payments'],
    ['service_electricity', 'Electricity Bill', 'Electricity account payments'],
    ['service_gas', 'Gas Bill', 'Gas account payments'],
    ['service_water', 'Water Bill', 'Water account payments'],
    ['service_internet', 'Internet Bill', 'Internet account payments'],
    ['service_tv', 'TV / Cable Bill', 'TV and cable payments'],
    ['service_education_fee', 'Education Fee', 'University fee payments'],
    ['service_transport', 'Toll & Transport', 'Transport and toll payments'],
    ['service_add_money', 'Add Money', 'Wallet top-ups'],
];
$serviceLabels = array_column($serviceMatrix, 1, 0);

layout_header($title, null);
?>
<nav class="admin-breadcrumb" aria-label="Breadcrumb">
    <a href="<?=APP_URL?>/admin/index.php">Admin Dashboard</a>
    <span>/</span>
    <span>Services</span>
    <span>/</span>
    <strong>Service Control</strong>
</nav>
<div class="dashboard-head">
    <div>
        <div class="eyebrow">Services &nbsp;·&nbsp; Service Control</div>
        <h1>WalletX service availability</h1>
        <p>Manage which user-side services are active across the portal.</p>
    </div>
</div>

<section class="panel">
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Service</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($serviceMatrix as $service): ?>
                    <?php [$key, $label, $description] = $service; ?>
                    <tr>
                        <td><strong><?=e($label)?></strong><br><small class="muted"><?=e($description)?></small></td>
                        <td>
                            <span class="pill <?= !empty($controls[$key]) ? 'is-enabled' : 'is-disabled' ?>"><?= !empty($controls[$key]) ? 'Enabled' : 'Disabled' ?></span>
                        </td>
                        <td>
                            <form method="post" style="display:inline;">
                                <input type="hidden" name="csrf" value="<?=csrf_token()?>">
                                <input type="hidden" name="service_key" value="<?=e($key)?>">
                                <input type="hidden" name="enabled" value="<?= !empty($controls[$key]) ? 0 : 1 ?>">
                                <button class="btn <?= !empty($controls[$key]) ? 'btn-secondary' : 'btn-primary' ?>" type="submit" data-confirm="<?= !empty($controls[$key]) ? 'Disable ' . e($label) . '? Users will not be able to use this service while it is disabled.' : 'Enable ' . e($label) . '? This service will become available to users again.' ?>">
                                    <?= !empty($controls[$key]) ? 'Disable' : 'Enable' ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<section class="panel section" id="features">
    <div class="section-heading"><div><div class="eyebrow">Optional Features</div><h2>Feature Control</h2><p class="muted">Enable or disable optional WalletX interface and ledger features.</p></div></div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Feature</th><th>Status</th><th>Action</th></tr></thead><tbody>
    <?php foreach ([['feature_dashboard','Dashboard'],['feature_send_money','Send Money shortcut'],['feature_recharge','Recharge shortcut'],['feature_bills','Bills shortcut'],['feature_education','Education shortcut'],['feature_transport','Transport shortcut'],['feature_ledger','Wallet Ledger']] as [$key,$label]): ?><tr><td><strong><?=e($label)?></strong></td><td><span class="pill <?= !empty($featureControls[$key]) ? 'is-enabled' : 'is-disabled' ?>"><?= !empty($featureControls[$key]) ? 'Enabled' : 'Disabled' ?></span></td><td><form method="post"><input type="hidden" name="csrf" value="<?=csrf_token()?>"><input type="hidden" name="feature_key" value="<?=e($key)?>"><input type="hidden" name="enabled" value="<?= !empty($featureControls[$key]) ? 0 : 1 ?>"><button class="btn <?= !empty($featureControls[$key]) ? 'btn-secondary' : 'btn-primary' ?>" type="submit" data-confirm="<?= !empty($featureControls[$key]) ? 'Disable ' . e($label) . '? This feature will no longer be shown to users.' : 'Enable ' . e($label) . '? This feature will be available to users again.' ?>"><?= !empty($featureControls[$key]) ? 'Disable' : 'Enable' ?></button></form></td></tr><?php endforeach; ?></tbody></table></div>
</section>
<?php layout_footer(); ?>