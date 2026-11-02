<?php
echo getContentHeader('Content Marketplace', [['label' => 'Content Marketplace'], ['label' => 'Client sites']]);
$tab = 'sites';
$e = static function ($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$sig = $e(Util::getSignature());
?>
<div id="marketplace" class="mp">
    <?php include __DIR__ . '/_tabs.php'; ?>

    <?php if (!empty($newKey)) { ?>
        <div class="mp-panel">
            <h3>Site key for <?php echo $e($newKey['name']); ?></h3>
            <p><strong>Copy it now.</strong> It is shown only once and cannot be read again. Give the client these values for its <code>config.php</code>:</p>
            <pre class="mp-key">$cfg['marketplace_free_endpoint'] = '<?php echo $e(rtrim(FormaLms\lib\Get::site_url(), '/')); ?>/api/marketplace';
$cfg['marketplace_free_siteID'] = '<?php echo (int) $newKey['id']; ?>';
$cfg['marketplace_free_siteKey'] = '<?php echo $e($newKey['key']); ?>';</pre>
        </div>
    <?php } ?>

    <form method="post" action="index.php?r=alms/marketplace/siteSave" class="mp-panel mp-form">
        <input type="hidden" name="authentic_request" value="<?php echo $sig; ?>">
        <label for="name">Register a client site <small>(the name of the client, for example "Bank A")</small></label>
        <input type="text" id="name" name="name" class="form-control" maxlength="150" required style="max-width:420px">
        <div class="mp-actions" style="margin-top:12px"><button type="submit" class="forma-button">Register and make a key</button></div>
    </form>

    <?php if (!$sites) { ?>
        <div class="mp-panel mp-empty"><h3>No client site yet</h3></div>
    <?php } else { ?>
        <div class="mp-panel mp-table-wrap">
            <table class="mp-table">
                <thead><tr><th>Site</th><th>ID</th><th>Status</th><th>Last seen</th><th>Downloads</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($sites as $s) { ?>
                    <tr>
                        <td><strong><?php echo $e($s['name']); ?></strong></td>
                        <td><?php echo (int) $s['id']; ?></td>
                        <td><span class="mp-badge <?php echo $s['status'] === 'active' ? 'is-ok' : 'is-bad'; ?>"><?php echo $s['status'] === 'active' ? 'Active' : 'Blocked'; ?></span></td>
                        <td><?php echo $s['last_seen_at'] ? $e(date('d M Y H:i', strtotime((string) $s['last_seen_at']))) : 'Never'; ?></td>
                        <td><?php echo (int) $s['downloads']; ?></td>
                        <td>
                            <form method="post" action="index.php?r=alms/marketplace/siteStatus" style="display:inline">
                                <input type="hidden" name="authentic_request" value="<?php echo $sig; ?>">
                                <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
                                <input type="hidden" name="status" value="<?php echo $s['status'] === 'active' ? 'blocked' : 'active'; ?>">
                                <button type="submit" class="forma-button forma-button-v1"><?php echo $s['status'] === 'active' ? 'Block' : 'Allow again'; ?></button>
                            </form>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>
