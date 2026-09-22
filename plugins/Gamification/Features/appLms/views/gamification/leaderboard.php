<?php
defined('IN_FORMA') or exit('Direct access is forbidden.');
$gmfTitle = 'Leaderboard'; $gmfSubtitle = 'See how you rank against other learners.';
include __DIR__ . '/partials/_page-open.php';
?>
<div style="display:flex;gap:20px;flex-wrap:wrap;margin-bottom:16px;">
    <nav class="gmf-subnav" data-gmf-tabs="lb-period">
        <button type="button" class="is-active" data-gmf-tab="all-time">All Time</button>
        <button type="button" data-gmf-tab="month">Month</button>
        <button type="button" data-gmf-tab="week">Week</button>
    </nav>
    <nav class="gmf-subnav" data-gmf-tabs="lb-scope">
        <button type="button" class="is-active" data-gmf-tab="global">Global</button>
        <button type="button" data-gmf-tab="department">Department</button>
        <button type="button" data-gmf-tab="course">Course</button>
    </nav>
</div>

<section class="gmf-card">
    <div id="gmf-lb-table"></div>
    <div id="gmf-lb-empty" hidden></div>
</section>

<script type="application/json" id="gmf-lb-data"><?= json_encode($leaderboard) ?></script>
<script>
(function () {
    var rows = JSON.parse(document.getElementById('gmf-lb-data').textContent);
    var youId = <?= (int)$learner['id'] ?>;
    var youDept = <?= json_encode($learner['department']) ?>;
    var periodMultiplier = { 'all-time': 1, month: 0.4, week: 0.15 };
    var container = document.getElementById('gmf-lb-table');
    var empty = document.getElementById('gmf-lb-empty');

    function currentPeriod() { var b = document.querySelector('[data-gmf-tabs="lb-period"] .is-active'); return b ? b.getAttribute('data-gmf-tab') : 'all-time'; }
    function currentScope() { var b = document.querySelector('[data-gmf-tabs="lb-scope"] .is-active'); return b ? b.getAttribute('data-gmf-tab') : 'global'; }

    function render() {
        var scope = currentScope();
        if (scope === 'course') {
            container.hidden = true;
            empty.hidden = false;
            empty.innerHTML = '<div class="gmf-empty"><i data-lucide="book-open" aria-hidden="true"></i><strong>Course leaderboards need a selected course</strong><p>Course-scoped standings will appear once real enrollment data is available.</p></div>';
            window.Gamification.refreshIcons();
            return;
        }
        container.hidden = false;
        empty.hidden = true;

        var mult = periodMultiplier[currentPeriod()];
        var scoped = rows.filter(function (r) { return scope !== 'department' || r.department === youDept; });
        var scaled = scoped.map(function (r) { return Object.assign({}, r, { xp: Math.round(r.xp * mult) }); });
        scaled.sort(function (a, b) { return b.xp - a.xp; });
        scaled.forEach(function (r, i) { r.rank = i + 1; });

        var top = scaled.slice(0, 8);
        var you = scaled.find(function (r) { return r.id === youId; });
        var youVisible = top.some(function (r) { return r.id === youId; });

        var html = '<div class="gmf-table-wrap"><table class="gmf-table"><thead><tr><th>Rank</th><th>Learner</th><th>Level</th><th>XP</th><th>Badges</th></tr></thead><tbody>';
        top.forEach(function (r) { html += row(r); });
        if (!youVisible && you) {
            html += '<tr><td colspan="5" style="text-align:center;color:var(--gmf-ink-soft);font-size:12px;padding:4px;">&hellip;</td></tr>' + row(you);
        }
        html += '</tbody></table></div>';
        container.innerHTML = html;
        window.Gamification.refreshIcons();
    }

    function row(r) {
        var isYou = r.id === youId;
        return '<tr class="' + (isYou ? 'is-you' : '') + '">' +
            '<td data-label="Rank"><span class="gmf-rank gmf-rank--' + r.rank + '">' + r.rank + '</span></td>' +
            '<td data-label="Learner"><span class="gmf-avatar">' + r.initials + '</span> ' + (isYou ? '<strong>You</strong>' : window.Gamification.escapeHtml(r.name)) + '</td>' +
            '<td data-label="Level">Lvl ' + r.level.number + '</td>' +
            '<td data-label="XP"><span class="gmf-xp-pill">' + r.xp.toLocaleString() + ' XP</span></td>' +
            '<td data-label="Badges">' + r.badges + '</td></tr>';
    }

    document.querySelectorAll('[data-gmf-tabs="lb-period"], [data-gmf-tabs="lb-scope"]').forEach(function (nav) {
        nav.addEventListener('click', function () { window.setTimeout(render, 0); });
    });
    render();
}());
</script>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
