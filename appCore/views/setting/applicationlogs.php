<?php
$h = static fn ($v) => htmlspecialchars(is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_SLASHES), ENT_QUOTES);
echo getTitleArea('Application Logs');
?>
<div class="std_block app-card_shadow p-3">
    <form method="get" action="index.php" class="row g-2 align-items-end mb-3">
        <input type="hidden" name="r" value="adm/setting/applicationLogs">
        <div class="col-md-2">
            <label class="form-label mb-1">Log</label>
            <select name="type" class="form-select">
                <option value="errors"<?php echo $type === 'errors' ? ' selected' : ''; ?>>Errors &amp; diagnostics</option>
                <option value="requests"<?php echo $type === 'requests' ? ' selected' : ''; ?>>Requests</option>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1">Date</label>
            <input type="date" name="date" class="form-control" value="<?php echo $h($date); ?>">
        </div>
        <div class="col-md-5">
            <label class="form-label mb-1">Search (email, user id, URL, 404...)</label>
            <input type="text" name="q" class="form-control" value="<?php echo $h($filter); ?>">
        </div>
        <div class="col-md-1">
            <label class="form-label mb-1">Max</label>
            <input type="number" name="limit" class="form-control" min="1" max="1000" value="<?php echo (int) $limit; ?>">
        </div>
        <div class="col-md-2"><button class="forma-button btn-sm" type="submit">Show</button></div>
    </form>

    <p class="text-muted"><?php echo count($entries); ?> entries, newest first.</p>

    <?php foreach ($entries as $e) { ?>
        <details class="border rounded p-2 mb-2">
            <summary>
                <strong><?php echo $h($e['timestamp'] ?? ''); ?></strong>
                <span class="badge bg-secondary"><?php echo $h($e['type'] ?? ''); ?></span>
                <?php echo $h($e['message'] ?? (($e['method'] ?? '') . ' ' . ($e['uri'] ?? ''))); ?>
                <?php if (!empty($e['user_id'])) { echo ' &middot; ' . $h($e['user_id']); } ?>
            </summary>
            <pre class="mt-2 mb-0" style="white-space:pre-wrap;word-break:break-word"><?php echo $h(json_encode($e, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?></pre>
        </details>
    <?php } ?>
</div>
