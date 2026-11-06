<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden');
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
$icon = static function (string $name, string $class = 'aiu-icon') use ($e): string {
    return '<i data-lucide="' . $e($name) . '" class="' . $e($class) . '" aria-hidden="true"></i>';
};
$money = static function ($amount) use ($currency): string {
    return \Plugin\KnowledgeAssistant\Core\Usage\CostEstimator::format($amount, $currency);
};
$site = $tenant === null ? 'Platform' : (string)$tenantName;
$pct = $summary['percent'];
$level = $pct === null ? 'none' : ($pct >= 100 ? 'over' : ($pct >= ($client ? 70 : 80) ? 'near' : 'ok'));
$sourceText = ['platform' => '', 'tenant' => $tr('set for this tenant by the platform'), 'default' => $tr('the default the platform set for every tenant'), 'own' => $tr('not set by the platform')];
$busiest = max(array_column($days, 'tokens') ?: [0]);
$embedded = !empty($embedded);   // drawn as a tab of the Settings page
$client = !empty($client);   // the page of a client (read only, with the top-ups)
$base = $client ? 'index.php?r=adm/knowledgeaccount/show' : ($embedded ? 'index.php?r=adm/setting/show&active_tab=ka_usage' : 'index.php?r=adm/knowledgeusage/usage');
$settingsTab = $tab === 'settings';
$platformTab = in_array($tab, ['settings', 'prices', 'payments'], true);   // the tabs that are not the figures
$tableWords = $e(json_encode(['search' => $tr('Search tenants'), 'previous' => $tr('Previous'), 'next' => $tr('Next'), 'showing' => $tr('Showing {from} to {to} of {total}'), 'none' => $tr('No tenant matches your search.'), 'perPage' => $tr('Per page')], JSON_UNESCAPED_UNICODE));
$crumbs = [['label' => $tr('Knowledge AI Assistant'), 'url' => 'index.php?r=adm/knowledgeassistant/show'], ['label' => $tr('AI usage and limits'), 'url' => '#']];
if (!$embedded) echo getContentHeader($client ? $tr('AI usage') . ($tenantName !== null && !\Plugin\KnowledgeAssistant\Core\Support\Tenant::currentId() ? ': ' . $e($site) : '') : ($tenant === null ? $tr('AI usage and limits') : $tr('AI usage and limits') . ': ' . $e($site)), $client ? [['label' => $tr('AI usage'), 'url' => '#']] : $crumbs, $client ? $tr('How much of your AI allowance you have used, and buy more tokens.') : $tr('Monitor AI activity and manage your allowances.'));

// the chart: a round top for the axis, and about six dates under it
$top = 100;
if ($busiest > 100) {
    $magnitude = 10 ** (strlen((string)$busiest) - 1);
    $top = (int)(ceil($busiest / $magnitude) * $magnitude);
    foreach ([1, 2, 5, 10] as $step) {
        if ($busiest <= $step * $magnitude) {
            $top = $step * $magnitude;
            break;
        }
    }
}
$ticks = [$top, (int)($top * 3 / 4), (int)($top / 2), (int)($top / 4), 0];
$shortDate = static function (string $date): string {
    return date('j M', strtotime($date));
};
$labelAt = array_unique(array_map('intval', array_map(static function ($i) use ($days) { return round($i * (count($days) - 1) / 6); }, range(0, 6))));
$monthSelect = static function () use ($months, $monthKey, $e, $tenant, $icon, $embedded, $client): string {
    $out = '<form method="get" action="index.php" class="aiu-month">' . ($client ? '<input type="hidden" name="r" value="adm/knowledgeaccount/show">' : ($embedded ? '<input type="hidden" name="r" value="adm/setting/show"><input type="hidden" name="active_tab" value="ka_usage">' : '<input type="hidden" name="r" value="adm/knowledgeusage/usage">'));
    if ($tenant !== null) {
        $out .= '<input type="hidden" name="tenant" value="' . (int)$tenant . '">';
    }
    $out .= $icon('calendar') . '<select name="month" aria-label="' . $e(\Plugin\KnowledgeAssistant\Core\Support\Text::t('Month', [], 'knowledgeassistant')) . '" onchange="this.form.submit()">';
    foreach ($months as $key => $label) {
        $out .= '<option value="' . $e($key) . '"' . ($key === $monthKey ? ' selected' : '') . '>' . $e($label) . '</option>';
    }

    return $out . '</select><noscript><button type="submit" class="forma-button forma-button--border">' . $e(\Plugin\KnowledgeAssistant\Core\Support\Text::t('Show', [], 'knowledgeassistant')) . '</button></noscript></form>';
};
?>
<link rel="stylesheet" href="<?= $e(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/KnowledgeAssistant/assets/knowledgeusage.css?v=<?= (int)@filemtime(__DIR__ . '/../../../../assets/knowledgeusage.css') ?>">
<div class="std_block aiu-page">
    <div class="aiu-top">
        <?php if ($client) { ?>
            <span></span>
        <?php } elseif ($tenant === null) { ?>
            <nav class="aiu-tabs" aria-label="<?= $ta('AI usage and limits') ?>">
                <a href="<?= $e($base) ?>" class="<?= $platformTab ? '' : 'is-active' ?>"><?= $tr('Usage') ?></a>
                <a href="<?= $e($base) ?>&amp;tab=settings" class="<?= $settingsTab ? 'is-active' : '' ?>"><?= $tr('Settings') ?></a>
                <a href="<?= $e($base) ?>&amp;tab=prices" class="<?= $tab === 'prices' ? 'is-active' : '' ?>"><?= $tr('Token prices') ?></a>
                <a href="<?= $e($base) ?>&amp;tab=payments" class="<?= $tab === 'payments' ? 'is-active' : '' ?>"><?= $tr('Payments') ?><?php if ($pending > 0) { ?> <span class="aiu-count"><?= (int)$pending ?></span><?php } ?></a>
            </nav>
        <?php } else { ?>
            <a class="aiu-back" href="<?= $e($base) ?>"><?= $icon('arrow-left') ?> <?= $tr('Back to the platform') ?></a>
        <?php } ?>
        <div class="aiu-top-right">
            <?php if (!$platformTab) { echo $monthSelect(); } ?>
            <?php if (!$client) { ?><span class="aiu-badge"><?= $icon('crown') ?> <?= $tr('Super administrator') ?></span><?php } ?>
        </div>
    </div>
    <?php if (!$platformTab) { ?><p class="aiu-note aiu-note--right"><?= $icon('info', 'aiu-icon aiu-icon--sm') ?> <?= $tr('Usage counts tokens only. Prompts and answers are not stored here.') ?></p><?php } ?>

    <?php if ($message !== '') { ?><div class="aiu-alert <?= $failed ? 'over' : 'ok' ?>" role="status"><?= $e($message) ?></div><?php } ?>

<?php if (!$platformTab) { ?>
    <?php if ($summary['blocked']) { ?>
        <div class="aiu-alert over" role="alert"><strong><?= $tr('The monthly allowance has been used.') ?></strong> <?= $tr('AI features are paused for this site until {date}.', ['{date}' => $e($summary['resetsOn'])]) ?><?php if ($client) { ?> <a href="#aiu-buy"><?= $tr('Buy more tokens') ?></a><?php } ?></div>
    <?php } elseif ($level === 'near') { ?>
        <div class="aiu-alert near" role="alert"><strong><?= $tr('Nearly at the monthly allowance') ?></strong> <?= $tr('({pct}% used). AI features pause when it is used up, until {date}.', ['{pct}' => (int)$pct, '{date}' => $e($summary['resetsOn'])]) ?><?php if ($client) { ?> <a href="#aiu-buy"><?= $tr('Buy more tokens') ?></a><?php } ?></div>
    <?php } ?>

    <section class="aiu-card aiu-stats aiu-<?= $e($level) ?>">
        <div class="aiu-stat">
            <div class="aiu-label"><?= $tr('Used this month') ?></div>
            <div class="aiu-big"><?= $n($summary['used']) ?> <span class="aiu-unit"><?= $tr('tokens') ?></span></div>
            <?php if ($summary['cost'] !== null) { ?><div class="aiu-sub" title="<?= $ta('An estimate from the prices you set; the invoice of the AI company decides.') ?>"><?= $e($money($summary['cost'])) ?></div><?php } ?>
            <?php if ($pct !== null) { ?><div class="aiu-bar" role="img" aria-label="<?= $e($tr('{p1} percent of the monthly allowance used', ['{p1}' => (int)$pct])) ?>"><span style="width:<?= min(100, (int)$pct) ?>%"></span></div><?php } ?>
        </div>
        <div class="aiu-stat">
            <div class="aiu-label"><?= $tenant === null ? $tr('Platform allowance') : $tr('Allowance') ?></div>
            <div class="aiu-big"><?= $summary['limit'] > 0 ? $n($summary['limit']) : $tr('Unlimited') ?></div>
            <div class="aiu-sub">
                <?php if ($pct !== null) { ?>
                    <?= $tr('{pct}% of {limit} tokens', ['{pct}' => (int)$pct, '{limit}' => $n($summary['limit'])]) ?><?= $tenant !== null && $sourceText[$summary['source']] !== '' ? ' &middot; ' . $e($sourceText[$summary['source']]) : '' ?>
                <?php } elseif ($tenant === null) { ?>
                    <?= $tr('No monthly limit set.') ?>
                <?php } elseif ($summary['source'] === 'own') { ?>
                    <?= $tr('Not set by the platform: what the tenant wrote in its own Knowledge Assistant settings applies.') ?>
                <?php } else { ?>
                    <?= $tr('No monthly limit ({source}).', ['{source}' => $e($sourceText[$summary['source']])]) ?>
                <?php } ?>
            </div>
        </div>
        <div class="aiu-stat">
            <div class="aiu-label"><?= $tr('Next reset') ?></div>
            <div class="aiu-big"><?= $e(date('j M Y', strtotime($summary['resetsOn']))) ?></div>
            <div class="aiu-sub"><?= $tr('Last month: {previous} tokens.', ['{previous}' => $n($summary['previous'])]) ?></div>
        </div>
        <?php if ($client || $credit > 0) { ?>
        <div class="aiu-stat">
            <div class="aiu-label"><?= $tr('Bought tokens left') ?></div>
            <div class="aiu-big"><?= $n($credit) ?> <span class="aiu-unit"><?= $tr('tokens') ?></span></div>
            <div class="aiu-sub"><?= $tr('Used after the monthly allowance, and kept until used. Bought so far: {n}.', ['{n}' => $n($bought)]) ?></div>
        </div>
        <?php } ?>
    </section>

    <div class="aiu-row">
        <section class="aiu-card aiu-chart-card">
            <div class="aiu-card-head"><h2><?= $tr('Last {n} days', ['{n}' => count($days)]) ?></h2><span class="aiu-sub"><?= $e($shortDate($days[0]['date'])) ?> - <?= $e(date('j M Y', strtotime(end($days)['date']))) ?></span></div>
            <div class="aiu-chart" role="img" aria-label="<?= $e($tr('Tokens used each day, the last {p1} days', ['{p1}' => count($days)])) ?>">
                <div class="aiu-axis"><?php foreach ($ticks as $tick) { ?><span><?= $n($tick) ?></span><?php } ?></div>
                <div class="aiu-plot">
                    <div class="aiu-grid"><?php foreach ($ticks as $tick) { ?><i></i><?php } ?></div>
                    <div class="aiu-bars">
                        <?php foreach ($days as $d) { ?>
                            <div class="<?= $d['tokens'] === 0 ? 'zero' : '' ?>" style="height:<?= $d['tokens'] === 0 ? 0 : max(2, (int)round($d['tokens'] * 100 / $top)) ?>%" title="<?= $e($d['date']) ?>: <?= $n($d['tokens']) ?> <?= $ta('tokens') ?>"></div>
                        <?php } ?>
                    </div>
                    <?php if ($busiest === 0) { ?>
                        <div class="aiu-empty aiu-empty--chart"><span class="aiu-empty-icon"><?= $icon('chart-column', 'aiu-icon aiu-icon--lg') ?></span><strong><?= $tr('No AI activity yet') ?></strong><span class="aiu-sub"><?= $tr('Token usage will appear here when AI features are used.') ?></span></div>
                    <?php } ?>
                    <div class="aiu-dates"><?php foreach ($labelAt as $i) { ?><span><?= $e($shortDate($days[$i]['date'])) ?></span><?php } ?></div>
                </div>
            </div>
            <div class="aiu-sub aiu-busiest"><?= $tr('Busiest day: {tokens} tokens', ['{tokens}' => $n($busiest)]) ?></div>
        </section>

        <section class="aiu-card">
            <div class="aiu-card-head"><h2><?= $tr('Usage by feature') ?></h2></div>
            <?php if (!$features) { ?>
                <div class="aiu-empty"><span class="aiu-empty-icon"><?= $icon('file-text', 'aiu-icon aiu-icon--lg') ?></span><strong><?= $tr('No feature usage this month') ?></strong><span class="aiu-sub"><?= $tr('A breakdown appears after your first AI request.') ?></span></div>
            <?php } else { ?>
                <table class="aiu-table">
                    <thead><tr><th><?= $tr('Feature') ?></th><th class="num"><?= $tr('Tokens') ?></th><th class="num"><?= $tr('Calls') ?></th><th class="num"><?= $tr('Share') ?></th><?php if ($summary['cost'] !== null) { ?><th class="num"><?= $tr('Estimate') ?></th><?php } ?></tr></thead>
                    <tbody>
                        <?php foreach ($features as $f) { ?>
                            <tr><td><?= $e($f['feature']) ?></td><td class="num"><?= $n($f['tokens']) ?></td><td class="num"><?= $n($f['calls']) ?></td><td class="num"><?= (int)$f['share'] ?>%</td><?php if ($summary['cost'] !== null) { ?><td class="num"><?= $e($money($f['cost'])) ?></td><?php } ?></tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
        </section>
    </div>

    <?php if ($client) { include __DIR__ . '/_topup.php'; } ?>

    <?php if ($tenant === null) { ?>
        <section class="aiu-card">
            <div class="aiu-card-head"><h2><?= $tr('Tenant allowances') ?></h2><a class="forma-button forma-button--border" href="<?= $e($base) ?>&amp;tab=settings#aiu-allowances"><?= $tr('Manage allowances') ?></a></div>
            <?php if (!$tenants) { ?>
                <div class="aiu-empty"><span class="aiu-empty-icon"><?= $icon('users', 'aiu-icon aiu-icon--lg') ?></span><strong><?= $tr('No tenants yet') ?></strong><span class="aiu-sub"><?= $tr('Each tenant has its own usage count and allowance.') ?></span></div>
            <?php } else { ?>
                <table class="aiu-table" data-aiu-table="10" data-aiu-words="<?= $tableWords ?>">
                    <thead><tr><th data-sort="text"><?= $tr('Tenant') ?></th><th class="num" data-sort="num"><?= $tr('Tokens this month') ?></th><th class="num" data-sort="num"><?= $tr('Calls') ?></th><th class="num" data-sort="num"><?= $tr('Used') ?></th><?php if ($summary['cost'] !== null) { ?><th class="num" data-sort="num"><?= $tr('Estimate') ?></th><?php } ?><th data-sort="text"><?= $tr('Allowance') ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($tenants as $t) { ?>
                            <tr>
                                <td><a href="<?= $e($base) ?>&amp;tenant=<?= (int)$t['id'] ?>"><?= $e($t['name']) ?></a></td>
                                <td class="num"><?= $n($t['tokens']) ?></td><td class="num"><?= $n($t['calls']) ?></td>
                                <td class="num"><?= $t['percent'] === null ? '&ndash;' : (int)$t['percent'] . '%' ?></td>
                                <?php if ($summary['cost'] !== null) { ?><td class="num"><?= $e($money($t['cost'])) ?></td><?php } ?>
                                <td><?= $t['limit'] > 0 ? $n($t['limit']) . ' ' . $e($tr('tokens')) : $e($tr('Unlimited')) ?><?= $t['source'] === 'default' ? ' <span class="aiu-sub">(' . $e($tr('default')) . ')</span>' : '' ?><?= $t['source'] === 'own' ? ' <span class="aiu-sub">(' . $e($tr('its own setting')) . ')</span>' : '' ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
            <div class="aiu-strip">
                <div><span class="aiu-label"><?= $tr('Default tenant allowance') ?></span><span class="aiu-strip-value"><?= $tenantDefault === null ? $tr('Not set') : ((int)$tenantDefault > 0 ? $n($tenantDefault) . ' ' . $tr('tokens') : $tr('Unlimited')) ?></span></div>
                <span class="aiu-strip-text"><?= $tenantDefault === null ? $tr('Tenants use their own settings until a default is set.') : $tr('Tenants without an allowance of their own get this one.') ?></span>
                <a class="forma-button forma-button--border aiu-strip-action" href="<?= $e($base) ?>&amp;tab=settings#aiu-allowances"><?= $tr('Set the default') ?></a>
            </div>
        </section>

        <section class="aiu-card">
            <div class="aiu-card-head"><h2><?= $tr('Manage AI settings') ?></h2></div>
            <div class="aiu-links">
                <a href="<?= $e($base) ?>&amp;tab=settings#aiu-allowances"><?= $icon('database') ?><span><strong><?= $tr('Allowances') ?></strong><small><?= $tr('Platform and tenant token limits') ?></small></span><?= $icon('chevron-right', 'aiu-icon aiu-icon--sm aiu-chevron') ?></a>
                <a href="<?= $e($base) ?>&amp;tab=settings#aiu-prices"><?= $icon('tag') ?><span><strong><?= $tr('Prices') ?></strong><small><?= $tr('Text, pictures, embeddings and currency') ?></small></span><?= $icon('chevron-right', 'aiu-icon aiu-icon--sm aiu-chevron') ?></a>
                <a href="<?= $e($base) ?>&amp;tab=settings#aiu-alerts"><?= $icon('bell') ?><span><strong><?= $tr('Alerts') ?></strong><small><?= $tr('Email notifications at 80% and 100%') ?></small></span><?= $icon('chevron-right', 'aiu-icon aiu-icon--sm aiu-chevron') ?></a>
                <a href="<?= $e($base) ?>&amp;tab=settings#aiu-retention"><?= $icon('file-text') ?><span><strong><?= $tr('Question retention') ?></strong><small><?= $tr('How long unanswered questions are kept') ?></small><em class="aiu-pill"><?= (int)$keepDays > 0 ? $tr('Currently on ({n} days)', ['{n}' => (int)$keepDays]) : $tr('Currently off (0 days)') ?></em></span><?= $icon('chevron-right', 'aiu-icon aiu-icon--sm aiu-chevron') ?></a>
            </div>
        </section>
    <?php } ?>

<?php } elseif ($tab === 'prices') { include __DIR__ . '/_prices.php'; } elseif ($tab === 'payments') { include __DIR__ . '/_payments.php'; } else { ?>
    <form method="post" action="index.php?r=adm/knowledgeusage/savesettings" class="aiu-form">
        <input type="hidden" name="token" value="<?= $e($token) ?>">
        <?php if ($embedded) { ?><input type="hidden" name="from" value="settings"><?php } ?>
        <div class="aiu-row">
            <section class="aiu-card" id="aiu-allowances">
                <div class="aiu-card-head"><h2><?= $tr('Token allowances') ?></h2></div>
                <label class="aiu-field" for="aiu-limit"><span class="aiu-label-strong"><?= $tr('Platform monthly limit') ?></span>
                    <span class="aiu-addon"><input type="text" inputmode="numeric" name="limit" id="aiu-limit" value="<?= (int)$platformLimit ?>" maxlength="10"><span class="aiu-addon-text"><?= $tr('tokens') ?></span></span>
                    <small><?= $tr('0 means unlimited. AI pauses when the monthly limit is reached and resumes next month.') ?></small>
                </label>
                <label class="aiu-field" for="aiu-default"><span class="aiu-label-strong"><?= $tr('Default tenant monthly limit') ?></span>
                    <span class="aiu-addon"><input type="text" inputmode="numeric" name="default_limit" id="aiu-default" value="<?= $tenantDefault === null ? '' : (int)$tenantDefault ?>" maxlength="13" placeholder="<?= $ta('Not set') ?>"><span class="aiu-addon-text"><?= $tr('tokens') ?></span></span>
                    <small><?= $tr('Blank: use each tenant\'s own setting. 0: unlimited.') ?></small>
                </label>
                <p class="aiu-info"><?= $icon('info', 'aiu-icon aiu-icon--sm') ?> <span><?= $tr('Each tenant has a separate allowance. One tenant reaching its limit does not stop another. A platform-set tenant limit overrides what that tenant wrote in its own Knowledge Assistant settings.') ?> <?= $streaming ? $tr('Answers are shown as they are written.') : $tr('Answers are shown when they are complete.') ?></span></p>
                <?php if (!$tenants) { ?>
                    <div class="aiu-empty"><span class="aiu-empty-icon"><?= $icon('users', 'aiu-icon aiu-icon--lg') ?></span><strong><?= $tr('No tenants yet') ?></strong><span class="aiu-sub"><?= $tr('Individual tenant allowances will appear here.') ?></span></div>
                <?php } else { ?>
                    <table class="aiu-table aiu-table--limits" data-aiu-table="10" data-aiu-words="<?= $tableWords ?>">
                        <thead><tr><th data-sort="text"><?= $tr('Tenant') ?></th><th data-sort="text"><?= $tr('Allowance now') ?></th><th><?= $tr('Monthly limit set by the platform') ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($tenants as $t) { ?>
                            <tr>
                                <td><label for="aiu-tenant-<?= (int)$t['id'] ?>"><?= $e($t['name']) ?></label></td>
                                <td><?= $t['limit'] > 0 ? $n($t['limit']) . ' ' . $e($tr('tokens')) : $e($tr('Unlimited')) ?><?= $t['source'] === 'default' ? ' <span class="aiu-sub">(' . $e($tr('default')) . ')</span>' : '' ?><?= $t['source'] === 'own' ? ' <span class="aiu-sub">(' . $e($tr('its own setting')) . ')</span>' : '' ?></td>
                                <td><span class="aiu-addon"><input type="text" inputmode="numeric" name="tenant_limit[<?= (int)$t['id'] ?>]" id="aiu-tenant-<?= (int)$t['id'] ?>" value="<?= $t['source'] === 'tenant' ? (int)$t['limit'] : '' ?>" maxlength="13" placeholder="<?= $ta('Default') ?>"><span class="aiu-addon-text"><?= $tr('tokens') ?></span></span></td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                    <small><?= $tr('Empty: this tenant follows the default.') ?></small>
                <?php } ?>
            </section>

            <section class="aiu-card" id="aiu-prices">
                <div class="aiu-card-head"><h2><?= $tr('Prices and alerts') ?></h2></div>
                <fieldset class="aiu-fieldset"><legend class="aiu-label-strong"><?= $tr('Estimated price per million tokens') ?></legend>
                    <div class="aiu-three">
                        <label><span class="aiu-label"><?= $tr('Text') ?></span><input type="text" name="price_chat" value="<?= $e($prices['chat']) ?>" maxlength="11"></label>
                        <label><span class="aiu-label"><?= $tr('Pictures') ?></span><input type="text" name="price_image" value="<?= $e($prices['image']) ?>" maxlength="11"></label>
                        <label><span class="aiu-label"><?= $tr('Embeddings') ?></span><input type="text" name="price_embedding" value="<?= $e($prices['embedding']) ?>" maxlength="11"></label>
                    </div>
                </fieldset>
                <label class="aiu-field aiu-field--short"><span class="aiu-label-strong"><?= $tr('Currency symbol') ?></span>
                    <input type="text" name="currency" value="<?= $e($currency) ?>" maxlength="4">
                    <small><?= $tr('Leave a price blank to hide its estimate. Estimates are a guide; your provider\'s invoice is final.') ?></small>
                </label>
                <hr>
                <label class="aiu-field" id="aiu-alerts" for="aiu-alert"><span class="aiu-label-strong"><?= $tr('Alert email addresses') ?></span>
                    <input type="text" name="alert_email" id="aiu-alert" value="<?= $e($alertEmails) ?>" maxlength="250" placeholder="<?= $ta('name@company.com') ?>">
                    <small><?= $tr('Up to 5 addresses, separated by commas. Alerts are sent at 80% and 100% of an allowance.') ?></small>
                    <small><?= $tr('Leave blank to disable emails. Events are still recorded in the audit log.') ?></small>
                </label>
            </section>
        </div>

        <section class="aiu-card aiu-retention" id="aiu-retention">
            <div class="aiu-retention-main">
                <div class="aiu-card-head"><h2><?= $tr('Unanswered learner questions') ?></h2></div>
                <label class="aiu-field" for="aiu-keep"><span class="aiu-label-strong"><?= $tr('Keep questions for') ?></span>
                    <span class="aiu-keep-row">
                        <span class="aiu-addon"><input type="text" inputmode="numeric" name="days" id="aiu-keep" value="<?= (int)$keepDays ?>" maxlength="3"><span class="aiu-addon-text"><?= $tr('days') ?></span></span>
                        <em class="aiu-pill <?= (int)$keepDays > 0 ? 'is-on' : '' ?>"><?= (int)$keepDays > 0 ? $tr('Retention on') : $tr('Retention off') ?></em>
                    </span>
                    <small><?= $tr('0 means do not keep questions. Saving 0 also deletes previously retained questions.') ?></small>
                </label>
            </div>
            <div class="aiu-retention-side">
                <p><?= $tr('Keep unanswered Course Assistant questions so course authors can improve their content.') ?></p>
                <p><?= $tr('Only the question is retained, with identifying details removed. Access is limited to administrators of that course.') ?></p>
            </div>
        </section>

        <div class="aiu-footer">
            <button type="submit" class="forma-button"><?= $tr('Save changes') ?></button>
            <a class="forma-button forma-button--border" href="<?= $e($base) ?>"><?= $tr('Cancel') ?></a>
            <span class="aiu-sub"><?= $tr('Changes apply when you save.') ?></span>
        </div>
    <?= \Plugin\KnowledgeAssistant\Core\Support\Signature::field() ?></form>
<?php } ?>
<script src="<?= $e(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/KnowledgeAssistant/assets/knowledgeusage.js?v=<?= (int)@filemtime(__DIR__ . '/../../../../assets/knowledgeusage.js') ?>" defer></script>
</div>
