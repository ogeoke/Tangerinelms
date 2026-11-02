<?php
echo getContentHeader('Content Marketplace', [['label' => 'Content Marketplace'], ['label' => 'Free course library']]);
$tab = 'library';
$e = static function ($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$sig = $e(Util::getSignature());
$badge = ['draft' => '', 'published' => 'is-ok', 'withdrawn' => 'is-warn'];
?>
<div id="marketplace" class="mp">
    <?php include __DIR__ . '/_tabs.php'; ?>
    <p class="mp-note">The free courses that client sites can add to their LMS. Add a SCORM package with its description, check it, then publish it.</p>
    <p><a class="forma-button" href="index.php?r=alms/marketplace/libraryForm">Add a free course</a></p>

    <?php if (!$courses) { ?>
        <div class="mp-panel mp-empty"><h3>The library is empty</h3><p>Add the first free course.</p></div>
    <?php } else { ?>
        <div class="mp-panel mp-table-wrap">
            <table class="mp-table">
                <thead><tr><th>Course</th><th>Category</th><th>Version</th><th>Status</th><th>Taken</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($courses as $c) {
                    $n = $counts[(int) $c['id']] ?? ['downloads' => 0, 'sites' => 0]; ?>
                    <tr>
                        <td><strong><?php echo $e($c['title']); ?></strong><br><small class="mp-note"><?php echo $e($c['summary']); ?></small></td>
                        <td><?php echo $e($c['category']); ?></td>
                        <td><?php echo (int) $c['version']; ?></td>
                        <td><span class="mp-badge <?php echo $badge[$c['status']] ?? ''; ?>"><?php echo $e(ucfirst((string) $c['status'])); ?></span></td>
                        <td><?php echo (int) $n['downloads']; ?> downloads, <?php echo (int) $n['sites']; ?> sites</td>
                        <td>
                            <div class="mp-actions">
                                <a class="forma-button forma-button-v1" href="index.php?r=alms/marketplace/libraryForm&amp;id=<?php echo (int) $c['id']; ?>">Edit</a>
                                <?php foreach (($c['status'] === 'published' ? ['withdrawn' => 'Withdraw'] : ['published' => 'Publish']) as $to => $label) { ?>
                                    <form method="post" action="index.php?r=alms/marketplace/libraryStatus" style="display:inline">
                                        <input type="hidden" name="authentic_request" value="<?php echo $sig; ?>">
                                        <input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
                                        <input type="hidden" name="status" value="<?php echo $to; ?>">
                                        <button type="submit" class="forma-button"><?php echo $label; ?></button>
                                    </form>
                                <?php } ?>
                            </div>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</div>
