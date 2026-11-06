<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
// The super administrator's token prices: the bundles clients can buy, and what clients see when they pay by transfer.
$from = $embedded ? '<input type="hidden" name="from" value="settings">' : '';
$edit = $editTier;
?>
<div class="aiu-row">
    <section class="aiu-card">
        <div class="aiu-card-head"><h2><?= $tr('Token bundles') ?></h2></div>
        <?php if (!$tiers) { ?>
            <div class="aiu-empty"><span class="aiu-empty-icon"><?= $icon('tag', 'aiu-icon aiu-icon--lg') ?></span><strong><?= $tr('No bundles yet') ?></strong><span class="aiu-sub"><?= $tr('Add a bundle: clients can buy it from their AI usage page.') ?></span></div>
        <?php } else { ?>
            <div class="aiu-scroll"><table class="aiu-table">
                <thead><tr><th><?= $tr('Name') ?></th><th class="num"><?= $tr('Tokens') ?></th><th class="num"><?= $tr('Price') ?></th><th><?= $tr('On sale') ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($tiers as $t) { ?>
                    <tr>
                        <td><?= $e($t['name']) ?></td><td class="num"><?= $n($t['tokens']) ?></td><td class="num"><?= $e(number_format((float)$t['price'], 2, '.', ',') . ' ' . $t['currency']) ?></td>
                        <td><span class="aiu-status aiu-status--<?= $t['active'] ? 'paid' : 'cancelled' ?>"><?= $t['active'] ? $tr('Yes') : $tr('No') ?></span></td>
                        <td class="aiu-actions">
                            <a class="forma-button forma-button--border" href="<?= $e($base) ?>&amp;tab=prices&amp;edit=<?= (int)$t['id'] ?>#aiu-tierform"><?= $tr('Edit') ?></a>
                            <form method="post" action="index.php?r=adm/knowledgeusage/deletetier" onsubmit="return confirm('<?= $e($tr('Delete this bundle?')) ?>')"><input type="hidden" name="token" value="<?= $e($token) ?>"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><?= $from ?><button type="submit" class="forma-button forma-button--border"><?= $tr('Delete') ?></button><?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table></div>
        <?php } ?>
    </section>

    <section class="aiu-card" id="aiu-tierform">
        <div class="aiu-card-head"><h2><?= $edit ? $tr('Change the bundle') : $tr('Add a bundle') ?></h2></div>
        <form method="post" action="index.php?r=adm/knowledgeusage/savetier" class="aiu-form">
            <input type="hidden" name="token" value="<?= $e($token) ?>"><input type="hidden" name="id" value="<?= $edit ? (int)$edit['id'] : 0 ?>"><?= $from ?>
            <label class="aiu-field"><span class="aiu-label-strong"><?= $tr('Name') ?></span><input type="text" name="name" maxlength="80" value="<?= $edit ? $e($edit['name']) : '' ?>" required></label>
            <div class="aiu-two">
                <label class="aiu-field"><span class="aiu-label-strong"><?= $tr('Tokens') ?></span><input type="text" inputmode="numeric" name="tokens" maxlength="12" value="<?= $edit ? (int)$edit['tokens'] : '' ?>" required><small><?= $tr('At least 1,000.') ?></small></label>
                <label class="aiu-field"><span class="aiu-label-strong"><?= $tr('Price') ?></span><input type="text" inputmode="decimal" name="price" maxlength="12" value="<?= $edit ? $e(number_format((float)$edit['price'], 2, '.', '')) : '' ?>" required></label>
            </div>
            <div class="aiu-two">
                <label class="aiu-field"><span class="aiu-label-strong"><?= $tr('Currency code') ?></span><input type="text" name="currency" maxlength="3" value="<?= $e($edit ? $edit['currency'] : $paystackCurrency) ?>" required><small><?= $tr('Three letters, such as NGN. Paystack payments use this currency.') ?></small></label>
                <label class="aiu-field"><span class="aiu-label-strong"><?= $tr('Order in the list') ?></span><input type="text" inputmode="numeric" name="sort" maxlength="4" value="<?= $edit ? (int)$edit['sort'] : '' ?>"></label>
            </div>
            <label class="aiu-check"><input type="checkbox" name="active" value="1"<?= !$edit || $edit['active'] ? ' checked' : '' ?>> <?= $tr('On sale') ?></label>
            <div class="aiu-footer"><button type="submit" class="forma-button"><?= $tr('Save the bundle') ?></button><?php if ($edit) { ?><a class="forma-button forma-button--border" href="<?= $e($base) ?>&amp;tab=prices"><?= $tr('Cancel') ?></a><?php } ?></div>
            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?>
        </form>
    </section>
</div>

<div class="aiu-row">
    <section class="aiu-card">
        <div class="aiu-card-head"><h2><?= $tr('Online payment') ?></h2></div>
        <p class="aiu-info"><?= $icon($paystack ? 'circle-check' : 'circle-alert', 'aiu-icon aiu-icon--sm') ?> <span><?= $paystack ? $tr('Paystack is on. Clients can pay online, and the payment is checked with Paystack before any tokens are added.') : $tr('Paystack is not switched on, so clients can only pay by transfer. Switch it on in the payment settings of the multitenancy area, with your Paystack keys.') ?></span></p>
    </section>
    <section class="aiu-card">
        <div class="aiu-card-head"><h2><?= $tr('Bank transfer details') ?></h2></div>
        <form method="post" action="index.php?r=adm/knowledgeusage/savetransfer" class="aiu-form">
            <input type="hidden" name="token" value="<?= $e($token) ?>"><?= $from ?>
            <label class="aiu-field"><span class="aiu-label-strong"><?= $tr('What clients see when they choose bank transfer') ?></span><textarea name="transfer_details" rows="5" maxlength="1000"><?= $e($transferDetails) ?></textarea><small><?= $tr('Bank, account name, account number and how to send the purchase order.') ?></small></label>
            <div class="aiu-footer"><button type="submit" class="forma-button"><?= $tr('Save the details') ?></button></div>
            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?>
        </form>
    </section>
</div>
