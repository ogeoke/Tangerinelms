<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
// The client's buy section: the bundles on sale, how to pay, and the client's own requests. Included by usage.php (its helpers $tr, $e, $n, $icon and the data are in scope).
$preview = !empty($preview);
$priceText = static function (array $row) use ($e): string {
    return $e(number_format((float)$row['price'], 2, '.', ',') . ' ' . $row['currency']);
};
$statusText = ['pending' => $tr('Waiting for payment'), 'paid' => $tr('Paid'), 'rejected' => $tr('Turned down'), 'cancelled' => $tr('Cancelled')];
$methodText = ['paystack' => $tr('Online (Paystack)'), 'transfer' => $tr('Bank transfer or purchase order')];
$defaultMethod = $paystack ? 'paystack' : 'transfer';
?>
<section class="aiu-card" id="aiu-buy">
    <div class="aiu-card-head"><h2><?= $tr('Buy more tokens') ?></h2></div>
    <p class="aiu-sub aiu-lead"><?= $tr('Bought tokens are used only after the monthly allowance, and they stay until they are used.') ?></p>
    <?php if (!$tiers) { ?>
        <div class="aiu-empty"><span class="aiu-empty-icon"><?= $icon('shopping-cart', 'aiu-icon aiu-icon--lg') ?></span><strong><?= $tr('No bundles are on sale yet') ?></strong><span class="aiu-sub"><?= $tr('Ask the platform administrator to set the prices of the token bundles.') ?></span></div>
    <?php } elseif ($preview) { ?>
        <div class="aiu-bundles">
            <?php foreach ($tiers as $t) { ?>
                <div class="aiu-bundle"><strong><?= $e($t['name']) ?></strong><span class="aiu-bundle-tokens"><?= $n($t['tokens']) ?> <?= $tr('tokens') ?></span><span class="aiu-bundle-price"><?= $priceText($t) ?></span></div>
            <?php } ?>
        </div>
        <p class="aiu-info"><?= $icon('eye', 'aiu-icon aiu-icon--sm') ?> <span><?= $tr('You are looking at the page of this client. Only the client can buy tokens.') ?></span></p>
    <?php } else { ?>
        <form method="post" action="index.php?r=adm/knowledgeaccount/buy" class="aiu-form aiu-buyform" id="aiu-buyform">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <fieldset class="aiu-fieldset"><legend class="aiu-label-strong"><?= $tr('Choose a bundle') ?></legend>
                <div class="aiu-bundles">
                    <?php foreach ($tiers as $i => $t) { ?>
                        <label class="aiu-bundle"><input type="radio" name="tier" value="<?= (int)$t['id'] ?>"<?= $i === 0 ? ' checked' : '' ?>>
                            <strong><?= $e($t['name']) ?></strong><span class="aiu-bundle-tokens"><?= $n($t['tokens']) ?> <?= $tr('tokens') ?></span><span class="aiu-bundle-price"><?= $priceText($t) ?></span></label>
                    <?php } ?>
                </div>
            </fieldset>
            <fieldset class="aiu-fieldset"><legend class="aiu-label-strong"><?= $tr('How will you pay?') ?></legend>
                <div class="aiu-methods">
                    <?php if ($paystack) { ?><label class="aiu-method"><input type="radio" name="method" value="paystack"<?= $defaultMethod === 'paystack' ? ' checked' : '' ?>> <span><strong><?= $tr('Pay online with Paystack') ?></strong><small><?= $tr('Card, bank or transfer through Paystack. The tokens are added as soon as the payment is confirmed.') ?></small></span></label><?php } ?>
                    <label class="aiu-method"><input type="radio" name="method" value="transfer"<?= $defaultMethod === 'transfer' ? ' checked' : '' ?>> <span><strong><?= $tr('Bank transfer or purchase order') ?></strong><small><?= $tr('Send your request. The tokens are added when we confirm the payment.') ?></small></span></label>
                </div>
            </fieldset>
            <div class="aiu-transfer" id="aiu-transfer">
                <?php if (trim($transferDetails) !== '') { ?><div class="aiu-details"><strong><?= $tr('Where to pay') ?></strong><pre><?= $e($transferDetails) ?></pre></div><?php } ?>
                <div class="aiu-two">
                    <label class="aiu-field"><span class="aiu-label-strong"><?= $tr('Purchase order number (if you have one)') ?></span><input type="text" name="po" maxlength="80"></label>
                    <label class="aiu-field"><span class="aiu-label-strong"><?= $tr('Note for us (optional)') ?></span><input type="text" name="note" maxlength="500"></label>
                </div>
            </div>
            <div class="aiu-footer"><button type="submit" class="forma-button"><?= $tr('Continue') ?></button><span class="aiu-sub"><?= $tr('The price is the one shown on the bundle.') ?></span></div>
            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?>
        </form>
    <?php } ?>
</section>

<?php if ($pay) { ?>
    <div id="aiu-pay" hidden data-key="<?= $e($pay['key']) ?>" data-email="<?= $e($pay['email']) ?>" data-amount="<?= (int)$pay['amount'] ?>" data-currency="<?= $e($pay['currency']) ?>" data-ref="<?= $e($pay['reference']) ?>" data-done="<?= $e($pay['done']) ?>" data-back="<?= $e($base) ?>"></div>
    <script src="https://js.paystack.co/v2/inline.js"></script>
<?php } ?>

<section class="aiu-card" id="aiu-mytopups">
    <div class="aiu-card-head"><h2><?= $tr('Your top-ups') ?></h2></div>
    <?php if (!$topups) { ?>
        <div class="aiu-empty"><span class="aiu-empty-icon"><?= $icon('receipt', 'aiu-icon aiu-icon--lg') ?></span><strong><?= $tr('No top-ups yet') ?></strong><span class="aiu-sub"><?= $tr('Your requests and payments will appear here.') ?></span></div>
    <?php } else { ?>
        <div class="aiu-scroll"><table class="aiu-table">
            <thead><tr><th><?= $tr('Date') ?></th><th><?= $tr('Bundle') ?></th><th class="num"><?= $tr('Tokens') ?></th><th class="num"><?= $tr('Price') ?></th><th><?= $tr('How') ?></th><th><?= $tr('Status') ?></th><?php if (!$preview) { ?><th></th><?php } ?></tr></thead>
            <tbody>
            <?php foreach ($topups as $t) { ?>
                <tr>
                    <td><?= $e(substr($t['requested_at'], 0, 10)) ?></td><td><?= $e($t['name']) ?><br><small class="aiu-sub"><?= $e($t['reference']) ?></small></td>
                    <td class="num"><?= $n($t['tokens']) ?></td><td class="num"><?= $priceText($t) ?></td><td><?= $e($methodText[$t['method']] ?? $t['method']) ?></td>
                    <td><span class="aiu-status aiu-status--<?= $e($t['status']) ?>"><?= $e($statusText[$t['status']] ?? $t['status']) ?></span></td>
                    <?php if (!$preview) { ?>
                    <td class="aiu-actions">
                        <?php if ($t['status'] === 'pending') { ?>
                            <?php if ($t['method'] === 'paystack' && $paystack) { ?><a class="forma-button forma-button--border" href="<?= $e($base) ?>&amp;pay=<?= $e($t['reference']) ?>"><?= $tr('Pay now') ?></a>
                                <form method="post" action="index.php?r=adm/knowledgeaccount/check"><input type="hidden" name="token" value="<?= $e($token) ?>"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button type="submit" class="forma-button forma-button--border"><?= $tr('Check payment') ?></button><?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form><?php } ?>
                            <form method="post" action="index.php?r=adm/knowledgeaccount/cancel"><input type="hidden" name="token" value="<?= $e($token) ?>"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button type="submit" class="forma-button forma-button--border"><?= $tr('Cancel') ?></button><?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
                        <?php } ?>
                    </td>
                    <?php } ?>
                </tr>
            <?php } ?>
            </tbody>
        </table></div>
    <?php } ?>
</section>
<script src="<?= $e(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/KnowledgeAssistant/assets/knowledgeaccount.js?v=<?= (int)@filemtime(__DIR__ . '/../../../../assets/knowledgeaccount.js') ?>" defer></script>
