<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
// The super administrator's list of the top-ups clients asked for: confirm a transfer, turn a request down, or ask Paystack about an online payment.
$from = $embedded ? '<input type="hidden" name="from" value="settings">' : '';
$statusText = ['pending' => $tr('Waiting for payment'), 'paid' => $tr('Paid'), 'rejected' => $tr('Turned down'), 'cancelled' => $tr('Cancelled')];
$methodText = ['paystack' => $tr('Online (Paystack)'), 'transfer' => $tr('Bank transfer or purchase order')];
$pages = max(1, (int)ceil($topupTotal / 10));
$link = $base . '&amp;tab=payments' . ($topupStatus !== '' ? '&amp;status=' . $e($topupStatus) : '') . ($topupSearch !== '' ? '&amp;q=' . rawurlencode($topupSearch) : '');
?>
<section class="aiu-card">
    <div class="aiu-card-head"><h2><?= $tr('Payments') ?></h2><span class="aiu-sub"><?= $tr('{n} requests', ['{n}' => $n($topupTotal)]) ?></span></div>
    <form method="get" action="index.php" class="aiu-filter">
        <?php if ($embedded) { ?><input type="hidden" name="r" value="adm/setting/show"><input type="hidden" name="active_tab" value="ka_usage"><?php } else { ?><input type="hidden" name="r" value="adm/knowledgeusage/usage"><?php } ?>
        <input type="hidden" name="tab" value="payments">
        <select name="status" aria-label="<?= $ta('Status') ?>" onchange="this.form.submit()">
            <option value=""><?= $tr('Every status') ?></option>
            <?php foreach ($statusText as $key => $label) { ?><option value="<?= $e($key) ?>"<?= $topupStatus === $key ? ' selected' : '' ?>><?= $e($label) ?></option><?php } ?>
        </select>
        <input type="search" name="q" value="<?= $e($topupSearch) ?>" maxlength="60" placeholder="<?= $ta('Search a reference, bundle or order number') ?>">
        <button type="submit" class="forma-button forma-button--border"><?= $tr('Search') ?></button>
    </form>
    <?php if (!$topups) { ?>
        <div class="aiu-empty"><span class="aiu-empty-icon"><?= $icon('receipt', 'aiu-icon aiu-icon--lg') ?></span><strong><?= $tr('No payments to show') ?></strong><span class="aiu-sub"><?= $tr('Requests from clients appear here.') ?></span></div>
    <?php } else { ?>
        <div class="aiu-scroll"><table class="aiu-table">
            <thead><tr><th><?= $tr('Date') ?></th><th><?= $tr('Client') ?></th><th><?= $tr('Bundle') ?></th><th class="num"><?= $tr('Price') ?></th><th><?= $tr('How') ?></th><th><?= $tr('Status') ?></th><th></th></tr></thead>
            <tbody>
            <?php foreach ($topups as $t) { ?>
                <tr>
                    <td><?= $e(substr($t['requested_at'], 0, 10)) ?></td>
                    <td><?= $e($tenantNames[$t['tenant']] ?? '') ?></td>
                    <td><?= $e($t['name']) ?> <small class="aiu-sub">(<?= $n($t['tokens']) ?>)</small><br><small class="aiu-sub"><?= $e($t['reference']) ?><?= $t['po'] !== '' ? ' &middot; ' . $e($tr('Order')) . ' ' . $e($t['po']) : '' ?></small><?= $t['note'] !== '' ? '<br><small class="aiu-sub">' . $e($t['note']) . '</small>' : '' ?></td>
                    <td class="num"><?= $e(number_format((float)$t['price'], 2, '.', ',') . ' ' . $t['currency']) ?></td>
                    <td><?= $e($methodText[$t['method']] ?? $t['method']) ?></td>
                    <td><span class="aiu-status aiu-status--<?= $e($t['status']) ?>"><?= $e($statusText[$t['status']] ?? $t['status']) ?></span><?= $t['provider_ref'] !== '' ? '<br><small class="aiu-sub">' . $e($t['provider_ref']) . '</small>' : '' ?></td>
                    <td class="aiu-actions">
                        <?php if ($t['status'] === 'pending') { ?>
                            <?php if ($t['method'] === 'paystack') { ?>
                                <form method="post" action="index.php?r=adm/knowledgeusage/checkpaystack"><input type="hidden" name="token" value="<?= $e($token) ?>"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><?= $from ?><button type="submit" class="forma-button forma-button--border"><?= $tr('Check Paystack') ?></button><?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
                            <?php } ?>
                            <form method="post" action="index.php?r=adm/knowledgeusage/markpaid" class="aiu-inline" onsubmit="return confirm('<?= $e($tr('Mark as paid and add the tokens to the client?')) ?>')"><input type="hidden" name="token" value="<?= $e($token) ?>"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><?= $from ?><input type="text" name="provider_ref" maxlength="100" placeholder="<?= $ta('Bank reference') ?>" aria-label="<?= $ta('Bank reference') ?>"><button type="submit" class="forma-button"><?= $tr('Mark as paid') ?></button><?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
                            <form method="post" action="index.php?r=adm/knowledgeusage/rejecttopup" class="aiu-inline" onsubmit="return confirm('<?= $e($tr('Turn this request down?')) ?>')"><input type="hidden" name="token" value="<?= $e($token) ?>"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><?= $from ?><input type="text" name="note" maxlength="500" placeholder="<?= $ta('Reason (optional)') ?>" aria-label="<?= $ta('Reason (optional)') ?>"><button type="submit" class="forma-button forma-button--border"><?= $tr('Turn down') ?></button><?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
                        <?php } ?>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
        </table></div>
        <?php if ($pages > 1) { ?>
            <nav class="aiu-pager" aria-label="<?= $ta('Pages') ?>">
                <a class="forma-button forma-button--border<?= $topupPage <= 0 ? ' is-disabled' : '' ?>" href="<?= $topupPage <= 0 ? '#' : $link . '&amp;page=' . ($topupPage - 1) ?>"><?= $tr('Previous') ?></a>
                <span class="aiu-sub"><?= $tr('Page {p} of {n}', ['{p}' => $topupPage + 1, '{n}' => $pages]) ?></span>
                <a class="forma-button forma-button--border<?= $topupPage + 1 >= $pages ? ' is-disabled' : '' ?>" href="<?= $topupPage + 1 >= $pages ? '#' : $link . '&amp;page=' . ($topupPage + 1) ?>"><?= $tr('Next') ?></a>
            </nav>
        <?php } ?>
    <?php } ?>
</section>
