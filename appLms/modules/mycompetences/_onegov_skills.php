<?php
/*
 * 1Gov My Skills (included by mycompetences()): summary, search/filters, skill cards with a details dialog,
 * and the skills the learner's current courses will award. Data: OneGovLearner::skills().
 * Expects $og (the skills() result); returns nothing, prints the markup.
 */
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$day = static fn ($d) => $d ? date('d M Y', strtotime($d)) : '';
$skills = $og['skills'];
$stats = $og['stats'];
$typologyIcons = ['skill' => 'wrench', 'knowledge' => 'book-open', 'attitude' => 'heart-handshake'];
$operations = [
    'course_finish' => 'Completed course',
    'manual_assign' => 'Assigned by an administrator',
    'manual_addscore' => 'Score added by an administrator',
];
$categories = array_unique(array_filter(array_column($skills, 'category')));
natcasesort($categories);
$typologies = array_unique(array_column($skills, 'typology_label', 'typology'));
?>
<div class="og-skills">
<?php if (!$skills) { ?>
    <div class="og-empty og-skills__empty" role="status">
        <span class="og-empty__icon"><i data-lucide="badge-check" aria-hidden="true"></i></span>
        <p class="og-empty__title">No skills yet</p>
        <p class="og-empty__text">Skills are awarded when you complete courses that teach them. Finish a course to see its skills here.</p>
        <div class="og-skills__empty-actions">
            <a class="btn btn-primary" href="index.php?r=lms/mycourses/show"><i data-lucide="book-open" aria-hidden="true"></i> My Courses</a>
            <a class="btn btn-default" href="index.php?r=lms/catalog/show"><i data-lucide="library" aria-hidden="true"></i> Course Catalogue</a>
        </div>
    </div>
<?php } else { ?>
    <dl class="og-skills__stats">
        <div class="og-skills__stat"><span class="og-skills__stat-icon"><i data-lucide="badge-check" aria-hidden="true"></i></span><div><dt>Skills acquired</dt><dd><?= (int) $stats['total'] ?></dd></div></div>
        <div class="og-skills__stat"><span class="og-skills__stat-icon"><i data-lucide="layers" aria-hidden="true"></i></span><div><dt>Categories</dt><dd><?= (int) $stats['categories'] ?></dd></div></div>
        <div class="og-skills__stat"><span class="og-skills__stat-icon"><i data-lucide="sparkles" aria-hidden="true"></i></span><div><dt>Last 90 days</dt><dd><?= (int) $stats['recent'] ?></dd></div></div>
        <div class="og-skills__stat"><span class="og-skills__stat-icon"><i data-lucide="graduation-cap" aria-hidden="true"></i></span><div><dt>Courses that awarded skills</dt><dd><?= (int) $stats['courses'] ?></dd></div></div>
    </dl>

    <section class="og-panel og-skills__panel" aria-labelledby="og-skills-title">
        <header class="og-panel__head">
            <div>
                <h2 class="og-panel__title" id="og-skills-title">Your skills</h2>
                <p class="og-panel__sub" id="og-skills-count" aria-live="polite"><?= count($skills) ?> skills</p>
            </div>
        </header>
        <div class="og-skills__tools" role="search">
            <label class="og-skills__search">
                <span class="screenreader">Search skills</span>
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" class="form-control" id="og-skills-q" placeholder="Search skills" autocomplete="off">
            </label>
            <?php if (count($categories) > 1) { ?>
                <label class="og-skills__select"><span class="screenreader">Category</span>
                    <select class="form-select" id="og-skills-cat">
                        <option value="">All categories</option>
                        <?php foreach ($categories as $c) { ?><option value="<?= $e($c) ?>"><?= $e($c) ?></option><?php } ?>
                    </select>
                </label>
            <?php } ?>
            <?php if (count($typologies) > 1) { ?>
                <label class="og-skills__select"><span class="screenreader">Type</span>
                    <select class="form-select" id="og-skills-type">
                        <option value="">All types</option>
                        <?php foreach ($typologies as $key => $label) { ?><option value="<?= $e($key) ?>"><?= $e($label) ?></option><?php } ?>
                    </select>
                </label>
            <?php } ?>
            <label class="og-skills__select"><span class="screenreader">Sort by</span>
                <select class="form-select" id="og-skills-sort">
                    <option value="recent">Most recent</option>
                    <option value="name">Name (A–Z)</option>
                    <option value="score">Highest score</option>
                </select>
            </label>
        </div>

        <ul class="og-skills__grid" id="og-skills-grid">
            <?php foreach ($skills as $i => $sk) {
                $sources = array_values($sk['sources']);
                ?>
                <li class="og-skill" data-name="<?= $e(mb_strtolower($sk['name'] . ' ' . $sk['category'] . ' ' . $sk['description'])) ?>" data-cat="<?= $e($sk['category']) ?>" data-type="<?= $e($sk['typology']) ?>" data-date="<?= $e($sk['date']) ?>" data-score="<?= $sk['is_score'] ? (float) $sk['score'] : -1 ?>" data-order="<?= $i ?>" data-sort-name="<?= $e(mb_strtolower($sk['name'])) ?>">
                    <button type="button" class="og-skill__card" data-og-skill="<?= (int) $sk['id'] ?>" aria-haspopup="dialog">
                        <span class="og-skill__top">
                            <span class="og-skill__icon og-skill__icon--<?= $e($sk['typology']) ?>" aria-hidden="true"><i data-lucide="<?= $typologyIcons[$sk['typology']] ?? 'badge-check' ?>"></i></span>
                            <span class="og-skill__titles">
                                <span class="og-skill__name"><?= $e($sk['name']) ?></span>
                                <span class="og-skill__meta"><?= $e(implode(' · ', array_filter([$sk['category'], $sk['typology_label']]))) ?></span>
                            </span>
                            <?php if ($sk['is_score']) { ?>
                                <span class="og-skill__score" title="Score"><strong><?= $e(rtrim(rtrim(number_format($sk['score'], 1), '0'), '.')) ?></strong> pts</span>
                            <?php } else { ?>
                                <span class="og-skill__score og-skill__score--flag" title="Acquired"><i data-lucide="check" aria-hidden="true"></i><span class="screenreader">Acquired</span></span>
                            <?php } ?>
                        </span>
                        <?php if ($sk['description'] !== '') { ?><span class="og-skill__desc"><?= $e($sk['description']) ?></span><?php } ?>
                        <span class="og-skill__foot">
                            <?php if ($sk['date']) { ?><span><i data-lucide="calendar-check" aria-hidden="true"></i><?= $e($day($sk['date'])) ?></span><?php } ?>
                            <?php if ($sources) { ?><span class="og-skill__from" title="<?= $e(implode(', ', $sources)) ?>"><i data-lucide="graduation-cap" aria-hidden="true"></i><?= $e($sources[0]) ?><?= count($sources) > 1 ? ' +' . (count($sources) - 1) : '' ?></span><?php } ?>
                            <?php if ($sk['recent']) { ?><span class="og-badge og-badge--success">New</span><?php } ?>
                            <?php if ($sk['required']) { ?><span class="og-badge og-badge--info">Required for your role</span><?php } ?>
                        </span>
                    </button>
                    <template id="og-skill-<?= (int) $sk['id'] ?>">
                        <p class="og-skill-dialog__meta"><?= $e(implode(' · ', array_filter([$sk['category'], $sk['typology_label']]))) ?></p>
                        <?php if ($sk['description'] !== '') { ?><p class="og-skill-dialog__desc"><?= $e($sk['description']) ?></p><?php } ?>
                        <dl class="og-skill-dialog__facts">
                            <div><dt><?= $sk['is_score'] ? 'Score' : 'Status' ?></dt><dd><?= $sk['is_score'] ? $e(rtrim(rtrim(number_format($sk['score'], 1), '0'), '.')) . ' pts' : 'Acquired' ?></dd></div>
                            <?php if ($sk['date']) { ?><div><dt>Last awarded</dt><dd><?= $e($day($sk['date'])) ?></dd></div><?php } ?>
                            <?php if ($sk['required']) { ?><div><dt>Required for your role</dt><dd><?= $sk['required_score'] > 0 ? $e(rtrim(rtrim(number_format($sk['required_score'], 1), '0'), '.')) . ' pts' : 'Yes' ?></dd></div><?php } ?>
                        </dl>
                        <?php if ($sk['events']) { ?>
                            <h3 class="og-skill-dialog__h">How you earned it</h3>
                            <ol class="og-skill-dialog__events">
                                <?php foreach ($sk['events'] as $ev) { ?>
                                    <li>
                                        <span class="og-skill-dialog__event-what"><?= $e($operations[$ev['operation']] ?? ucfirst(str_replace('_', ' ', $ev['operation']))) ?><?php if ($ev['course'] !== '') { ?>: <a href="index.php?modname=course&amp;op=aula&amp;idCourse=<?= (int) $ev['id_course'] ?>"><?= $e($ev['course']) ?></a><?php } ?>
                                        </span>
                                        <span class="og-skill-dialog__event-when"><?= $e($day($ev['date'])) ?><?= $sk['is_score'] && $ev['score'] > 0 ? ' · +' . $e(rtrim(rtrim(number_format($ev['score'], 1), '0'), '.')) . ' pts' : '' ?></span>
                                    </li>
                                <?php } ?>
                            </ol>
                        <?php } ?>
                    </template>
                </li>
            <?php } ?>
        </ul>
        <div class="og-empty og-empty--plain og-skills__nomatch" id="og-skills-nomatch" hidden>
            <span class="og-empty__icon"><i data-lucide="search-x" aria-hidden="true"></i></span>
            <p class="og-empty__title">No skills match</p>
            <p class="og-empty__text">Try another name, category or type.</p>
            <button type="button" class="btn btn-default" id="og-skills-clear">Clear filters</button>
        </div>
    </section>
<?php } ?>

<?php if ($og['upcoming']) { ?>
    <section class="og-panel og-skills__upcoming" aria-labelledby="og-skills-next">
        <header class="og-panel__head">
            <div>
                <h2 class="og-panel__title" id="og-skills-next">Skills you are working towards</h2>
                <p class="og-panel__sub">Awarded when you complete these courses.</p>
            </div>
        </header>
        <ul class="og-skills__next">
            <?php foreach ($og['upcoming'] as $up) { ?>
                <li>
                    <span class="og-skills__next-icon" aria-hidden="true"><i data-lucide="target"></i></span>
                    <span class="og-skills__next-body">
                        <span class="og-skills__next-name"><?= $e($up['name']) ?><?php if ($up['category'] !== '') { ?> <span class="og-skills__next-cat"><?= $e($up['category']) ?></span><?php } ?></span>
                        <span class="og-skills__next-courses"><?php foreach ($up['course_ids'] as $k => $cid) { if (!isset($up['courses'][$k])) { continue; } ?><?= $k ? ', ' : '' ?><a href="index.php?modname=course&amp;op=aula&amp;idCourse=<?= (int) $cid ?>"><?= $e($up['courses'][$k]) ?></a><?php } ?></span>
                    </span>
                </li>
            <?php } ?>
        </ul>
    </section>
<?php } ?>
</div>

<?php if ($skills) { ?>
<dialog class="og-skill-dialog" id="og-skill-dialog" aria-labelledby="og-skill-dialog-title">
    <div class="og-skill-dialog__head">
        <h2 class="og-skill-dialog__title" id="og-skill-dialog-title"></h2>
        <button type="button" class="og-skill-dialog__close" data-og-close aria-label="Close"><i data-lucide="x" aria-hidden="true"></i></button>
    </div>
    <div class="og-skill-dialog__body" id="og-skill-dialog-body"></div>
</dialog>
<script>
(function () {
    var grid = document.getElementById('og-skills-grid');
    if (!grid) { return; }
    var items = Array.prototype.slice.call(grid.children);
    var q = document.getElementById('og-skills-q');
    var cat = document.getElementById('og-skills-cat');
    var type = document.getElementById('og-skills-type');
    var sort = document.getElementById('og-skills-sort');
    var count = document.getElementById('og-skills-count');
    var none = document.getElementById('og-skills-nomatch');
    var total = items.length;

    function apply() {
        var text = (q.value || '').trim().toLowerCase();
        var shown = 0;
        items.forEach(function (li) {
            var ok = (!text || li.dataset.name.indexOf(text) !== -1)
                && (!cat || !cat.value || li.dataset.cat === cat.value)
                && (!type || !type.value || li.dataset.type === type.value);
            li.hidden = !ok;
            shown += ok ? 1 : 0;
        });
        var by = sort.value;
        items.slice().sort(function (a, b) {
            if (by === 'name') { return a.dataset.sortName.localeCompare(b.dataset.sortName); }
            if (by === 'score') { return (parseFloat(b.dataset.score) - parseFloat(a.dataset.score)) || (a.dataset.order - b.dataset.order); }
            return a.dataset.order - b.dataset.order; // server order: most recent first
        }).forEach(function (li) { grid.appendChild(li); });
        count.textContent = shown === total ? total + ' skills' : 'Showing ' + shown + ' of ' + total + ' skills';
        none.hidden = shown > 0;
    }
    [q, cat, type, sort].forEach(function (el) { if (el) { el.addEventListener(el === q ? 'input' : 'change', apply); } });
    document.getElementById('og-skills-clear').addEventListener('click', function () {
        q.value = ''; if (cat) { cat.value = ''; } if (type) { type.value = ''; }
        apply(); q.focus();
    });

    var dialog = document.getElementById('og-skill-dialog');
    var body = document.getElementById('og-skill-dialog-body');
    var title = document.getElementById('og-skill-dialog-title');
    grid.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-og-skill]');
        if (!btn) { return; }
        var tpl = document.getElementById('og-skill-' + btn.getAttribute('data-og-skill'));
        title.textContent = btn.querySelector('.og-skill__name').textContent;
        body.innerHTML = '';
        body.appendChild(tpl.content.cloneNode(true));
        if (window.renderLucideIcons) { window.renderLucideIcons(dialog); }
        dialog.showModal();
    });
    dialog.addEventListener('click', function (ev) {
        // close on the close button or a click on the backdrop
        if (ev.target.closest('[data-og-close]') || ev.target === dialog) { dialog.close(); }
    });
})();
</script>
<?php } ?>
