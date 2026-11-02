<?php
echo getContentHeader('Content Marketplace', [['label' => 'Content Marketplace'], ['label' => 'My requests']]);
$tab = 'orders';
$e = static function ($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$sig = $e(Util::getSignature());
$steps = ['requested' => 1, 'approved' => 2, 'delivered' => 3, 'live' => 4];
$labels = ['Requested', 'Preparing', 'Delivered', 'In catalogue'];
$post = static function (string $action, int $id, string $label, string $class = 'forma-button forma-button-v1', string $extra = '') use ($sig): string {
    return '<form method="post" action="index.php?r=alms/marketplace/' . $action . '" style="display:inline" ' . $extra . '><input type="hidden" name="authentic_request" value="' . $sig . '"><input type="hidden" name="id" value="' . $id . '"><button type="submit" class="' . $class . '">' . $label . '</button></form>';
};
?>
<div id="marketplace" class="mp">
    <?php include __DIR__ . '/_tabs.php'; ?>
    <p class="mp-note">Every course you asked for: a free course of the library goes to your catalogue by itself; a partner course waits for its payment and package.</p>

    <?php if (!$orders) { ?>
        <div class="mp-panel mp-empty"><h3>Nothing requested yet</h3><p>Add a <a href="index.php?r=alms/marketplace/free">free course</a> or ask for a <a href="index.php?r=alms/marketplace/show">partner course</a>.</p></div>
    <?php } else { ?>
        <div class="mp-panel mp-table-wrap">
            <table class="mp-table">
                <thead><tr><th>Course</th><th>Type</th><th>Progress</th><th>Requested</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($orders as $o) {
                    $status = (string) $o['status'];
                    $now = $steps[$status] ?? 0; ?>
                    <tr>
                        <td><strong><?php echo $e($o['title']); ?></strong>
                            <?php if ($o['source'] === 'partner' && $o['num_users'] !== null) { ?><br><small class="mp-note"><?php echo (int) $o['num_users']; ?> users, total $<?php echo $e(number_format((float) $o['price'], 0)); ?></small><?php } ?>
                        </td>
                        <td><span class="mp-badge"><?php echo $o['source'] === 'free' ? 'Free course' : 'Partner course'; ?></span></td>
                        <td>
                            <?php if ($status === 'failed') { ?>
                                <span class="mp-badge is-bad">Could not be added</span>
                                <div class="mp-note"><?php echo $e($o['failure']); ?></div>
                            <?php } elseif ($status === 'cancelled') { ?>
                                <span class="mp-badge">Cancelled</span>
                            <?php } else { ?>
                                <div class="mp-steps" aria-label="<?php echo $e($labels[max(0, $now - 1)]); ?>">
                                    <?php for ($i = 1; $i <= 4; $i++) { ?><span class="mp-step <?php echo $i < $now || ($i === $now && $status === 'live') ? 'is-done' : ($i === $now ? 'is-now' : ''); ?>"></span><?php } ?>
                                </div>
                                <div class="mp-step-labels"><?php foreach ($labels as $l) { ?><span><?php echo $e($l); ?></span><?php } ?></div>
                                <?php if ($status === 'approved' && $o['source'] === 'partner') { ?><div class="mp-note">Waiting for the payment and the package.</div><?php } ?>
                                <?php if ($status === 'delivered') { ?><div class="mp-note">Closed to learners: open it in the Courses list.</div><?php } ?>
                            <?php } ?>
                        </td>
                        <td><?php echo $e(date('d M Y', strtotime((string) $o['requested_at']))); ?></td>
                        <td>
                            <div class="mp-actions">
                                <?php if ($o['local_course_id'] !== null && !in_array($status, ['cancelled'], true)) { ?>
                                    <a class="forma-button forma-button-v1" href="index.php?r=alms/course/modcourse&amp;id_course=<?php echo (int) $o['local_course_id']; ?>">Open the course</a>
                                <?php } ?>
                                <?php if ($status === 'failed' && $o['source'] === 'free') { echo $post('orderRetry', (int) $o['id'], 'Try again', 'forma-button', "onsubmit=\"this.querySelector('button').disabled=true\""); } ?>
                                <?php if (!in_array($status, ['live', 'cancelled'], true)) { echo $post('orderCancel', (int) $o['id'], 'Cancel', 'forma-button forma-button-v1'); } ?>
                            </div>
                            <?php if ($o['source'] === 'partner' && in_array($status, ['approved', 'failed'], true) && $o['local_course_id'] !== null) { ?>
                                <form method="post" enctype="multipart/form-data" action="index.php?r=alms/marketplace/orderPackage" class="mp-form" style="margin-top:8px">
                                    <input type="hidden" name="authentic_request" value="<?php echo $sig; ?>">
                                    <input type="hidden" name="id" value="<?php echo (int) $o['id']; ?>">
                                    <label for="pkg<?php echo (int) $o['id']; ?>">The package of this course (SCORM, .zip)</label>
                                    <input type="file" id="pkg<?php echo (int) $o['id']; ?>" name="package" accept=".zip" required>
                                    <button type="submit" class="forma-button">Add the package</button>
                                </form>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>
