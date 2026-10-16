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
$busiest = max(array_column($days, 'tokens') ?: [0]);
$most = max(1, $busiest);
?>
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
    <?php if ($tenant !== null) { ?><p><a href="index.php?r=adm/aicore/usage">&laquo; Back to the platform</a></p><?php } ?>
    <?php if ($message !== '') { ?><div class="aiu-alert <?= $failed ? 'over' : 'ok' ?>" role="status"><?= $e($message) ?></div><?php } ?>

    <?php if ($summary['blocked']) { ?>
        <div class="aiu-alert over" role="alert"><strong>The monthly allowance has been used.</strong> AI features are paused for this site until <?= $e($summary['resetsOn']) ?>.</div>
    <?php } elseif ($level === 'near') { ?>
        <div class="aiu-alert near" role="alert"><strong>Nearly at the monthly allowance</strong> (<?= (int)$pct ?>% used). AI features pause when it is used up, until <?= $e($summary['resetsOn']) ?>.</div>
    <?php } ?>

    <div class="aiu-card aiu-<?= $e($level) ?>">
        <div class="aiu-muted">Used this month</div>
        <div class="aiu-big"><?= $n($summary['used']) ?> <span class="aiu-muted">tokens</span></div>
        <?php if ($pct !== null) { ?>
            <div class="aiu-bar" role="img" aria-label="<?= (int)$pct ?> percent of the monthly allowance used"><span style="width:<?= min(100, (int)$pct) ?>%"></span></div>
            <div><?= (int)$pct ?>% of <?= $n($summary['limit']) ?> tokens</div>
        <?php } elseif ($tenant === null) { ?>
            <div class="aiu-muted">No monthly limit is set.</div>
        <?php } else { ?>
            <div class="aiu-muted">A tenant's allowance is set in that tenant's own AI Core settings, so it is not shown here.</div>
        <?php } ?>
        <div class="aiu-muted">Last month: <?= $n($summary['previous']) ?> tokens &middot; the count starts again on <?= $e($summary['resetsOn']) ?> (<?= (int)$summary['daysLeft'] ?> day<?= (int)$summary['daysLeft'] === 1 ? '' : 's' ?> left)</div>
    </div>

    <h2>By feature</h2>
    <?php if (!$features) { ?>
        <p class="aiu-muted">The AI features have not used any tokens this month.</p>
    <?php } else { ?>
        <table>
            <tr><th>Feature</th><th class="num">Tokens</th><th class="num">Calls</th><th class="num">Share</th></tr>
            <?php foreach ($features as $f) { ?>
                <tr><td><?= $e($f['feature']) ?></td><td class="num"><?= $n($f['tokens']) ?></td><td class="num"><?= $n($f['calls']) ?></td><td class="num"><?= (int)$f['share'] ?>%</td></tr>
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
        <h2>By tenant</h2>
        <?php if (!$tenants) { ?>
            <p class="aiu-muted">No tenant has used the AI this month.</p>
        <?php } else { ?>
            <table>
                <tr><th>Tenant</th><th class="num">Tokens</th><th class="num">Calls</th></tr>
                <?php foreach ($tenants as $t) { ?>
                    <tr><td><a href="index.php?r=adm/aicore/usage&amp;tenant=<?= (int)$t['id'] ?>"><?= $e($t['name']) ?></a></td><td class="num"><?= $n($t['tokens']) ?></td><td class="num"><?= $n($t['calls']) ?></td></tr>
                <?php } ?>
            </table>
        <?php } ?>

        <h2>Monthly allowance</h2>
        <form method="post" action="index.php?r=adm/aicore/savelimit" class="aiu-card">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <label for="aiu-limit"><strong>Tokens the platform may use each month</strong> (0 means no limit)</label><br>
            <input type="text" inputmode="numeric" name="limit" id="aiu-limit" value="<?= (int)$platformLimit ?>" maxlength="10" style="width:160px">
            <button type="submit" class="btn btn-primary">Save</button>
            <p class="aiu-muted" style="margin:8px 0 0">When the platform has used its allowance, its AI features stop until the first of next month. Each tenant has its own allowance, set in that tenant's AI Core settings. Streaming of answers is <?= $streaming ? 'on' : 'off' ?> (AI Core setting <code>aicore_streaming</code>).</p>
        </form>

        <h2>Unanswered learner questions</h2>
        <form method="post" action="index.php?r=adm/aicore/savekeep" class="aiu-card">
            <input type="hidden" name="token" value="<?= $e($token) ?>">
            <label for="aiu-keep"><strong>Keep the questions the Course Assistant could not answer, for this many days</strong> (0 means they are not kept)</label><br>
            <input type="text" inputmode="numeric" name="days" id="aiu-keep" value="<?= (int)$keepDays ?>" maxlength="3" style="width:100px">
            <button type="submit" class="btn btn-primary">Save</button>
            <p class="aiu-muted" style="margin:8px 0 0">When a learner asks the Course Assistant something the course does not cover, the question can be kept so the course's author can write an FAQ answer from it. Only the question is kept, <strong>without the name of who asked</strong>, with e-mail addresses, telephone numbers, web addresses and long numbers taken out; it is deleted after this many days. Only administrators who can use that course can see it. At 0 nothing is kept, and what was kept is deleted when you save.</p>
        </form>
    <?php } ?>
</div>
