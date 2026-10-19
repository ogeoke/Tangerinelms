<?php
defined('IN_FORMA') or exit('Direct access is forbidden');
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
<?php $active = 'usage'; include __DIR__ . '/../knowledgeassistant/_tabs.php'; ?>
<style>
    .aiu { max-width: 960px; }
    .aiu h2 { margin: 24px 0 8px; font-size: 18px; }
    .aiu .aiu-card { border: 1px solid #d5dbe1; border-radius: 8px; padding: 14px 18px; margin: 12px 0; background: #fff; color: #1d2733; }
    .aiu .aiu-big { font-size: 28px; font-weight: 700; }
    .aiu .aiu-muted { color: #5b6773; font-size: 13px; }
    .aiu .aiu-bar { height: 12px; border-radius: 6px; background: #e8ecf0; overflow: hidden; margin: 8px 0; }
    .aiu .aiu-bar > span { display: block; height: 100%; background: #2f7d4f; }
    .aiu .aiu-near .aiu-bar > span { background: #c27c0e; }
    .aiu .aiu-over .aiu-bar > span { background: #b3261e; }
    .aiu table { border-collapse: collapse; width: 100%; background: #fff; color: #1d2733; }
    .aiu th, .aiu td { border-bottom: 1px solid #e3e8ed; padding: 7px 10px; text-align: left; }
    .aiu td.num, .aiu th.num { text-align: right; font-variant-numeric: tabular-nums; }
    .aiu .aiu-days { display: flex; align-items: flex-end; gap: 3px; height: 110px; padding: 6px 0; }
    .aiu .aiu-days > div { flex: 1; background: #3b6ea5; min-height: 2px; border-radius: 2px 2px 0 0; }
    .aiu .aiu-days > div.zero { background: #cfd6dd; }
    .aiu .aiu-alert { border-radius: 8px; padding: 10px 14px; margin: 12px 0; }
    .aiu .aiu-alert.over { background: #fbe9e7; border: 1px solid #e6b0aa; }
    .aiu .aiu-alert.near { background: #fff4e0; border: 1px solid #f0cf90; }
    .aiu .aiu-alert.ok { background: #e7f4ec; border: 1px solid #b6dcc3; }
</style>
<div class="aiu">
    <h1>AI usage and limits<?= $tenant === null ? '' : ': ' . $e($site) ?></h1>
    <p class="aiu-muted">Tokens only: what was asked and answered is never kept. Only the platform's super administrator can see this page. Figures are for <?= $e($month) ?>.</p>
    <?php if ($tenant !== null) { ?><p><a href="index.php?r=adm/knowledgeusage/usage">&laquo; Back to the platform</a></p><?php } ?>
    <?php if ($message !== '') { ?><div class="aiu-alert <?= $failed ? 'over' : 'ok' ?>" role="status"><?= $e($message) ?></div><?php } ?>

    <?php if ($summary['blocked']) { ?>
        <div class="aiu-alert over" role="alert"><strong>The monthly allowance has been used.</strong> AI features are paused for this site until <?= $e($summary['resetsOn']) ?>.</div>
    <?php } elseif ($level === 'near') { ?>
        <div class="aiu-alert near" role="alert"><strong>Nearly at the monthly allowance</strong> (<?= (int)$pct ?>% used). AI features pause when it is used up, until <?= $e($summary['resetsOn']) ?>.</div>
    <?php } ?>

    <div class="aiu-card aiu-<?= $e($level) ?>">
        <div class="aiu-muted">Used this month</div>
        <div class="aiu-big"><?= $n($summary['used']) ?> <span class="aiu-muted">tokens</span><?php if ($summary['cost'] !== null) { ?> <span class="aiu-muted" title="An estimate from the prices you set; the invoice of the AI company decides"><?= $e($money($summary['cost'])) ?></span><?php } ?></div>
        <?php if ($pct !== null) { ?>
            <div class="aiu-bar" role="img" aria-label="<?= (int)$pct ?> percent of the monthly allowance used"><span style="width:<?= min(100, (int)$pct) ?>%"></span></div>
            <div><?= (int)$pct ?>% of <?= $n($summary['limit']) ?> tokens</div>
        <?php } elseif ($tenant === null) { ?>
            <div class="aiu-muted">No monthly limit is set.</div>
        <?php } elseif ($summary['source'] === 'own') { ?>
            <div class="aiu-muted">The platform has not set an allowance for this tenant, and no default for the tenants. What the tenant wrote in its own AI Core settings applies. Set one below to take that over.</div>
        <?php } else { ?>
            <div class="aiu-muted">No monthly limit (<?= $e($sourceText[$summary['source']]) ?>).</div>
        <?php } ?>
        <?php if ($pct !== null && $tenant !== null) { ?><div class="aiu-muted">Allowance <?= $e($sourceText[$summary['source']]) ?>.</div><?php } ?>
        <div class="aiu-muted">Last month: <?= $n($summary['previous']) ?> tokens &middot; the count starts again on <?= $e($summary['resetsOn']) ?> (<?= (int)$summary['daysLeft'] ?> day<?= (int)$summary['daysLeft'] === 1 ? '' : 's' ?> left)</div>
    </div>

    <h2>By feature</h2>
    <?php if (!$features) { ?>
        <p class="aiu-muted">The AI features have not used any tokens this month.</p>
    <?php } else { ?>
        <table>
            <tr><th>Feature</th><th class="num">Tokens</th><th class="num">Calls</th><th class="num">Share</th><?php if ($summary['cost'] !== null) { ?><th class="num">Estimate</th><?php } ?></tr>
            <?php foreach ($features as $f) { ?>
                <tr><td><?= $e($f['feature']) ?></td><td class="num"><?= $n($f['tokens']) ?></td><td class="num"><?= $n($f['calls']) ?></td><td class="num"><?= (int)$f['share'] ?>%</td><?php if ($summary['cost'] !== null) { ?><td class="num"><?= $e($money($f['cost'])) ?></td><?php } ?></tr>
            <?php } ?>
        </table>
    <?php } ?>

    <h2>Last <?= count($days) ?> days</h2>
    <div class="aiu-days" role="img" aria-label="Tokens used each day, the last <?= count($days) ?> days">
        <?php foreach ($days as $d) { ?>
            <div class="<?= $d['tokens'] === 0 ? 'zero' : '' ?>" style="height:<?= $d['tokens'] === 0 ? 2 : max(3, (int)round($d['tokens'] * 100 / $most)) ?>%" title="<?= $e($d['date']) ?>: <?= $n($d['tokens']) ?> tokens"></div>
        <?php } ?>
    </div>
    <div class="aiu-muted"><?= $e($days[0]['date']) ?> to <?= $e(end($days)['date']) ?> &middot; busiest day: <?= $n($busiest) ?> tokens</div>

    <?php if ($tenant === null) { ?>
        <h2>Tenants and their allowance</h2>
        <p class="aiu-muted">Each tenant has its own count and its own allowance. Only you set it: a tenant cannot raise its own. An empty box means the tenant follows the default below.</p>
        <?php if (!$tenants) { ?>
            <p class="aiu-muted">There are no tenants.</p>
        <?php } else { ?>
            <table>
                <tr><th>Tenant</th><th class="num">Tokens this month</th><th class="num">Calls</th><th class="num">Used</th><?php if ($summary['cost'] !== null) { ?><th class="num">Estimate</th><?php } ?><th>Allowance (tokens, 0 = no limit)</th></tr>
                <?php foreach ($tenants as $t) { ?>
                    <tr>
                        <td><a href="index.php?r=adm/knowledgeusage/usage&amp;tenant=<?= (int)$t['id'] ?>"><?= $e($t['name']) ?></a></td>
                        <td class="num"><?= $n($t['tokens']) ?></td><td class="num"><?= $n($t['calls']) ?></td>
                        <td class="num"><?= $t['percent'] === null ? '&ndash;' : (int)$t['percent'] . '%' ?></td>
                        <?php if ($summary['cost'] !== null) { ?><td class="num"><?= $e($money($t['cost'])) ?></td><?php } ?>
                        <td>
                            <form method="post" action="index.php?r=adm/knowledgeusage/savetenantlimit" style="margin:0">
                                <input type="hidden" name="token" value="<?= $e($token) ?>"><input type="hidden" name="tenant" value="<?= (int)$t['id'] ?>">
                                <input type="text" inputmode="numeric" name="limit" value="<?= $t['source'] === 'tenant' ? (int)$t['limit'] : '' ?>" placeholder="<?= $t['source'] === 'default' ? $n($t['limit']) . ' (default)' : ($t['source'] === 'own' ? 'its own setting' : '') ?>" maxlength="13" style="width:150px" aria-label="Allowance of <?= $e($t['name']) ?>">
                                <button type="submit" class="btn btn-default btn-sm">Save</button>
                            <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
                        </td>
                    </tr>
                <?php } ?>
            </table>
        <?php } ?>
        <form method="post" action="index.php?r=adm/knowledgeusage/savedefaulttenantlimit" class="aiu-card">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <label for="aiu-default"><strong>Default allowance of every tenant that has none of its own</strong> (tokens a month; 0 means no limit; empty means none is set, so each tenant's own setting applies)</label><br>
            <input type="text" inputmode="numeric" name="limit" id="aiu-default" value="<?= $tenantDefault === null ? '' : (int)$tenantDefault ?>" maxlength="13" style="width:160px">
            <button type="submit" class="btn btn-primary">Save</button>
            <p class="aiu-muted" style="margin:8px 0 0">Once you set a default or an allowance for a tenant, what that tenant writes in its own AI Core settings stops counting. Every tenant is counted on its own: one tenant using its allowance does not stop another.</p>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

        <h2>Monthly allowance</h2>
        <form method="post" action="index.php?r=adm/knowledgeusage/savelimit" class="aiu-card">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <label for="aiu-limit"><strong>Tokens the platform may use each month</strong> (0 means no limit)</label><br>
            <input type="text" inputmode="numeric" name="limit" id="aiu-limit" value="<?= (int)$platformLimit ?>" maxlength="10" style="width:160px">
            <button type="submit" class="btn btn-primary">Save</button>
            <p class="aiu-muted" style="margin:8px 0 0">When the platform has used its allowance, its AI features stop until the first of next month. Tenants have their own allowances, above. Streaming of answers is <?= $streaming ? 'on' : 'off' ?> (AI Core setting <code>knowledgeassistant_streaming</code>).</p>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

        <h2>Prices and alerts</h2>
        <form method="post" action="index.php?r=adm/knowledgeusage/savecost" class="aiu-card">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <p><strong>What a million tokens cost you</strong> (to show an estimate in money; leave a price empty to show none)</p>
            <label>Text <input type="text" name="price_chat" value="<?= $e($prices['chat']) ?>" maxlength="11" style="width:90px"></label>
            <label style="margin-left:12px">Pictures <input type="text" name="price_image" value="<?= $e($prices['image']) ?>" maxlength="11" style="width:90px"></label>
            <label style="margin-left:12px">Embeddings <input type="text" name="price_embedding" value="<?= $e($prices['embedding']) ?>" maxlength="11" style="width:90px"></label>
            <label style="margin-left:12px">Symbol <input type="text" name="currency" value="<?= $e($currency) ?>" maxlength="4" style="width:50px"></label>
            <p style="margin-top:12px"><label for="aiu-alert"><strong>Tell these e-mail addresses when a site reaches 80% and 100% of its allowance</strong> (up to 5, separated by commas; empty means nobody is e-mailed, the audit log still has the event)</label><br>
                <input type="text" name="alert_email" id="aiu-alert" value="<?= $e($alertEmails) ?>" maxlength="250" style="width:100%;max-width:520px"></p>
            <button type="submit" class="btn btn-primary">Save</button>
            <p class="aiu-muted" style="margin:8px 0 0">Look the prices up on your AI provider's price list (for example, text is priced per million tokens, pictures differently). The estimate is only a guide: the provider's invoice decides. It is shown next to the tokens above.</p>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>

        <h2>Unanswered learner questions</h2>
        <form method="post" action="index.php?r=adm/knowledgeusage/savekeep" class="aiu-card">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <label for="aiu-keep"><strong>Keep the questions the Course Assistant could not answer, for this many days</strong> (0 means they are not kept)</label><br>
            <input type="text" inputmode="numeric" name="days" id="aiu-keep" value="<?= (int)$keepDays ?>" maxlength="3" style="width:100px">
            <button type="submit" class="btn btn-primary">Save</button>
            <p class="aiu-muted" style="margin:8px 0 0">When a learner asks the Course Assistant something the course does not cover, the question can be kept so the course's author can write an FAQ answer from it. Only the question is kept, <strong>without the name of who asked</strong>, with e-mail addresses, telephone numbers, web addresses and long numbers taken out; it is deleted after this many days. Only administrators who can use that course can see it. At 0 nothing is kept, and what was kept is deleted when you save.</p>
        <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
    <?php } ?>
</div>
