<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
$tr = static function (string $s, array $v = []): string {
    return \Plugin\KnowledgeAssistant\Core\Support\Text::t($s, $v, 'knowledgeassistant');
};
$ta = static function (string $s) use ($tr): string {
    return htmlspecialchars($tr($s), ENT_QUOTES, 'UTF-8');
};
$e = static function ($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$n = static function ($v): string {
    return number_format((int)$v, 0, '.', ',');
};
$site = $tenant === null ? 'Platform' : (string)$tenantName;
$pct = $summary['percent'];
$level = $pct === null ? 'none' : ($pct >= 100 ? 'over' : ($pct >= 80 ? 'near' : 'ok'));
$money = static function ($amount) use ($currency): string {
    return \Plugin\KnowledgeAssistant\Core\Usage\CostEstimator::format($amount, $currency);
};
$sourceText = ['platform' => '', 'tenant' => 'set for this tenant by the platform', 'default' => 'the default the platform set for every tenant', 'own' => 'not set by the platform'];
$busiest = max(array_column($days, 'tokens') ?: [0]);
$most = max(1, $busiest);
?>
<?php echo getContentHeader('AI usage and limits' . ($tenant === null ? '' : ': ' . $e($site)), [['label' => 'Knowledge AI Assistant', 'url' => 'index.php?r=adm/knowledgeassistant/show'], ['label' => 'Usage and limits', 'url' => '#']], 'What the AI features used this month, and the limits that apply.'); ?>
<?php $active = 'usage'; include __DIR__ . '/../knowledgeassistant/_tabs.php'; ?>
<div class="aiu ka-usage">
    <p class="aiu-muted"><?= $tr('Tokens only: what was asked and answered is never kept. Only the platform\'s super administrator can see this page. Figures are for') ?> <?= $e($month) ?>.</p>
    <?php if ($tenant !== null) { ?><p><a href="index.php?r=adm/knowledgeusage/usage"><?= $tr('&laquo; Back to the platform') ?></a></p><?php } ?>
    <?php if ($message !== '') { ?><div class="aiu-alert <?= $failed ? 'over' : 'ok' ?>" role="status"><?= $e($message) ?></div><?php } ?>

    <?php if ($summary['blocked']) { ?>
        <div class="aiu-alert over" role="alert"><strong><?= $tr('The monthly allowance has been used.') ?></strong> <?= $tr('AI features are paused for this site until {date}.', ['{date}' => $e($summary['resetsOn'])]) ?></div>
    <?php } elseif ($level === 'near') { ?>
        <div class="aiu-alert near" role="alert"><strong><?= $tr('Nearly at the monthly allowance') ?></strong> <?= $tr('({pct}% used). AI features pause when it is used up, until {date}.', ['{pct}' => (int)$pct, '{date}' => $e($summary['resetsOn'])]) ?></div>
    <?php } ?>

    <div class="aiu-card aiu-<?= $e($level) ?>">
        <div class="aiu-muted"><?= $tr('Used this month') ?></div>
        <div class="aiu-big"><?= $n($summary['used']) ?> <span class="aiu-muted"><?= $tr('tokens') ?></span><?php if ($summary['cost'] !== null) { ?> <span class="aiu-muted" title="<?= $ta('An estimate from the prices you set; the invoice of the AI company decides') ?>"><?= $e($money($summary['cost'])) ?></span><?php } ?></div>
        <?php if ($pct !== null) { ?>
            <div class="aiu-bar" role="img" aria-label="<?= $e($tr('{p1} percent of the monthly allowance used', ['{p1}' => (int)$pct])) ?>"><span style="width:<?= min(100, (int)$pct) ?>%"></span></div>
            <div><?= $tr('{pct}% of {limit} tokens', ['{pct}' => (int)$pct, '{limit}' => $n($summary['limit'])]) ?></div>
        <?php } elseif ($tenant === null) { ?>
            <div class="aiu-muted"><?= $tr('No monthly limit is set.') ?></div>
        <?php } elseif ($summary['source'] === 'own') { ?>
            <div class="aiu-muted"><?= $tr('The platform has not set an allowance for this tenant, and no default for the tenants. What the tenant wrote in its own Knowledge Assistant settings applies. Set one below to take that over.') ?></div>
        <?php } else { ?>
            <div class="aiu-muted"><?= $tr('No monthly limit ({source}).', ['{source}' => $e($sourceText[$summary['source']])]) ?></div>
        <?php } ?>
        <?php if ($pct !== null && $tenant !== null) { ?><div class="aiu-muted"><?= $tr('Allowance {source}.', ['{source}' => $e($sourceText[$summary['source']])]) ?></div><?php } ?>
        <div class="aiu-muted"><?= $tr('Last month: {previous} tokens &middot; the count starts again on {date} ({days} left).', ['{previous}' => $n($summary['previous']), '{date}' => $e($summary['resetsOn']), '{days}' => (int)$summary['daysLeft'] === 1 ? $tr('1 day') : $tr('{n} days', ['{n}' => (int)$summary['daysLeft']])]) ?></div>
    </div>

    <h2><?= $tr('By feature') ?></h2>
    <?php if (!$features) { ?>
        <p class="aiu-muted"><?= $tr('The AI features have not used any tokens this month.') ?></p>
    <?php } else { ?>
        <table>
            <tr><th><?= $tr('Feature') ?></th><th class="num"><?= $tr('Tokens') ?></th><th class="num"><?= $tr('Calls') ?></th><th class="num"><?= $tr('Share') ?></th><?php if ($summary['cost'] !== null) { ?><th class="num"><?= $tr('Estimate') ?></th><?php } ?></tr>
            <?php foreach ($features as $f) { ?>
                <tr><td><?= $e($f['feature']) ?></td><td class="num"><?= $n($f['tokens']) ?></td><td class="num"><?= $n($f['calls']) ?></td><td class="num"><?= (int)$f['share'] ?>%</td><?php if ($summary['cost'] !== null) { ?><td class="num"><?= $e($money($f['cost'])) ?></td><?php } ?></tr>
            <?php } ?>
        </table>
    <?php } ?>

    <h2><?= $tr('Last {n} days', ['{n}' => count($days)]) ?></h2>
    <div class="aiu-days" role="img" aria-label="<?= $e($tr('Tokens used each day, the last {p1} days', ['{p1}' => count($days)])) ?>">
        <?php foreach ($days as $d) { ?>
            <div class="<?= $d['tokens'] === 0 ? 'zero' : '' ?>" style="height:<?= $d['tokens'] === 0 ? 2 : max(3, (int)round($d['tokens'] * 100 / $most)) ?>%" title="<?= $e($d['date']) ?>: <?= $n($d['tokens']) ?> <?= $ta('tokens') ?>"></div>
        <?php } ?>
    </div>
    <div class="aiu-muted"><?= $tr('{from} to {to} &middot; busiest day: {tokens} tokens', ['{from}' => $e($days[0]['date']), '{to}' => $e(end($days)['date']), '{tokens}' => $n($busiest)]) ?></div>

    <?php if ($tenant === null) { ?>
        <h2><?= $tr('Tenants and their allowance') ?></h2>
        <p class="aiu-muted"><?= $tr('Each tenant has its own count and its own allowance. Only you set it: a tenant cannot raise its own. An empty box means the tenant follows the default below.') ?></p>
        <?php if (!$tenants) { ?>
            <p class="aiu-muted"><?= $tr('There are no tenants.') ?></p>
        <?php } else { ?>
            <table>
                <tr><th><?= $tr('Tenant') ?></th><th class="num"><?= $tr('Tokens this month') ?></th><th class="num"><?= $tr('Calls') ?></th><th class="num"><?= $tr('Used') ?></th><?php if ($summary['cost'] !== null) { ?><th class="num"><?= $tr('Estimate') ?></th><?php } ?><th><?= $tr('Allowance (tokens, 0 = no limit)') ?></th></tr>
                <?php foreach ($tenants as $t) { ?>
                    <tr>
                        <td><a href="index.php?r=adm/knowledgeusage/usage&amp;tenant=<?= (int)$t['id'] ?>"><?= $e($t['name']) ?></a></td>
                        <td class="num"><?= $n($t['tokens']) ?></td><td class="num"><?= $n($t['calls']) ?></td>
                        <td class="num"><?= $t['percent'] === null ? '&ndash;' : (int)$t['percent'] . '%' ?></td>
                        <?php if ($summary['cost'] !== null) { ?><td class="num"><?= $e($money($t['cost'])) ?></td><?php } ?>
                        <td>
                            <form method="post" action="index.php?r=adm/knowledgeusage/savetenantlimit" style="margin:0">
                                <input type="hidden" name="token" value="<?= $e($token) ?>"><input type="hidden" name="tenant" value="<?= (int)$t['id'] ?>">
                                <input type="text" inputmode="numeric" name="limit" value="<?= $t['source'] === 'tenant' ? (int)$t['limit'] : '' ?>" placeholder="<?= $t['source'] === 'default' ? $n($t['limit']) . ' (default)' : ($t['source'] === 'own' ? 'its own setting' : '') ?>" maxlength="13" style="width:150px" aria-label="<?= $e($tr('Allowance of {name}', ['{name}' => $t['name']])) ?>">
                                <button type="submit" class="forma-button forma-button--border thin"><?= $tr('Save') ?></button>
                            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
                        </td>
                    </tr>
                <?php } ?>
            </table>
        <?php } ?>
        <form method="post" action="index.php?r=adm/knowledgeusage/savedefaulttenantlimit" class="aiu-card">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <label for="aiu-default"><strong><?= $tr('Default allowance of every tenant that has none of its own') ?></strong> <?= $tr('(tokens a month; 0 means no limit; empty means none is set, so each tenant\'s own setting applies)') ?></label><br>
            <input type="text" inputmode="numeric" name="limit" id="aiu-default" value="<?= $tenantDefault === null ? '' : (int)$tenantDefault ?>" maxlength="13" style="width:160px">
            <button type="submit" class="forma-button"><?= $tr('Save') ?></button>
            <p class="aiu-muted" style="margin:8px 0 0"><?= $tr('Once you set a default or an allowance for a tenant, what that tenant writes in its own Knowledge Assistant settings stops counting. Every tenant is counted on its own: one tenant using its allowance does not stop another.') ?></p>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

        <h2><?= $tr('Monthly allowance') ?></h2>
        <form method="post" action="index.php?r=adm/knowledgeusage/savelimit" class="aiu-card">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <label for="aiu-limit"><strong><?= $tr('Tokens the platform may use each month') ?></strong> <?= $tr('(0 means no limit)') ?></label><br>
            <input type="text" inputmode="numeric" name="limit" id="aiu-limit" value="<?= (int)$platformLimit ?>" maxlength="10" style="width:160px">
            <button type="submit" class="forma-button"><?= $tr('Save') ?></button>
            <p class="aiu-muted" style="margin:8px 0 0"><?= $tr('When the platform has used its allowance, its AI features stop until the first of next month. Tenants have their own allowances, above. Streaming of answers is {state} (setting {setting}).', ['{state}' => $streaming ? $tr('on') : $tr('off'), '{setting}' => '<code>knowledgeassistant_streaming</code>']) ?></p>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

        <h2><?= $tr('Prices and alerts') ?></h2>
        <form method="post" action="index.php?r=adm/knowledgeusage/savecost" class="aiu-card">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <p><strong><?= $tr('What a million tokens cost you') ?></strong> <?= $tr('(to show an estimate in money; leave a price empty to show none)') ?></p>
            <label><?= $tr('Text') ?> <input type="text" name="price_chat" value="<?= $e($prices['chat']) ?>" maxlength="11" style="width:90px"></label>
            <label style="margin-left:12px"><?= $tr('Pictures') ?> <input type="text" name="price_image" value="<?= $e($prices['image']) ?>" maxlength="11" style="width:90px"></label>
            <label style="margin-left:12px"><?= $tr('Embeddings') ?> <input type="text" name="price_embedding" value="<?= $e($prices['embedding']) ?>" maxlength="11" style="width:90px"></label>
            <label style="margin-left:12px"><?= $tr('Symbol') ?> <input type="text" name="currency" value="<?= $e($currency) ?>" maxlength="4" style="width:50px"></label>
            <p style="margin-top:12px"><label for="aiu-alert"><strong><?= $tr('Tell these e-mail addresses when a site reaches 80% and 100% of its allowance') ?></strong> <?= $tr('(up to 5, separated by commas; empty means nobody is e-mailed, the audit log still has the event)') ?></label><br>
                <input type="text" name="alert_email" id="aiu-alert" value="<?= $e($alertEmails) ?>" maxlength="250" style="width:100%;max-width:520px"></p>
            <button type="submit" class="forma-button"><?= $tr('Save') ?></button>
            <p class="aiu-muted" style="margin:8px 0 0"><?= $tr('Look the prices up on your AI provider\'s price list (for example, text is priced per million tokens, pictures differently). The estimate is only a guide: the provider\'s invoice decides. It is shown next to the tokens above.') ?></p>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

        <h2><?= $tr('Unanswered learner questions') ?></h2>
        <form method="post" action="index.php?r=adm/knowledgeusage/savekeep" class="aiu-card">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <label for="aiu-keep"><strong><?= $tr('Keep the questions the course help could not answer, for this many days') ?></strong> <?= $tr('(0 means they are not kept)') ?></label><br>
            <input type="text" inputmode="numeric" name="days" id="aiu-keep" value="<?= (int)$keepDays ?>" maxlength="3" style="width:100px">
            <button type="submit" class="forma-button"><?= $tr('Save') ?></button>
            <p class="aiu-muted" style="margin:8px 0 0"><?= $tr('When a learner asks the course help something the course does not cover, the question can be kept so the course\'s author can write an FAQ answer from it. Only the question is kept,') ?> <strong><?= $tr('without the name of who asked') ?></strong><?= $tr(', with e-mail addresses, telephone numbers, web addresses and long numbers taken out; it is deleted after this many days. Only administrators who can use that course can see it. At 0 nothing is kept, and what was kept is deleted when you save.') ?></p>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
    <?php } ?>
</div>
