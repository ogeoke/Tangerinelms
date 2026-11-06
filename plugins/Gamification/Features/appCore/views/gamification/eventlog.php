<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');
include __DIR__ . '/partials/_page-open.php';

// Diagnostic log of observed LMS events and their Gamification evaluation
// (including events that produced no reward - the reward ledger itself is
// Activity / Transactions). Search, filters, sorting, paging, CSV export
// and the read-only Event Details dialog are client-side
// (initEventLog in gamification-admin.js) over each row's data-gmf-event
// JSON from EventLogPresenter (the tenant's real event log, most recent
// EventLogPresenter::LIMIT entries). No statistics cards.
$categories = array_values(array_unique(array_column($events, 'category')));
$categoryOrder = ['Course', 'Test / Quiz', 'Login', 'Certificate', 'Enrollment', 'Other'];
usort($categories, static fn($a, $b) => array_search($a, $categoryOrder, true) <=> array_search($b, $categoryOrder, true));
$results = [];
foreach ($events as $e) {
    $results[$e['result']['status']] = $e['result']['label'];
}
$resultOrder = ['granted', 'duplicate', 'skipped', 'no_reward', 'no_matching_rule', 'failed', 'rejected'];
uksort($results, static fn($a, $b) => array_search($a, $resultOrder, true) <=> array_search($b, $resultOrder, true));
$perPage = (int)$eventsPerPage;
$count = count($events);
$resultChip = static fn(array $r): string => '<span class="gmf-chip gmf-chip--dot ' . ($r['status'] === 'granted' ? 'gmf-chip--status-granted' : (in_array($r['status'], ['skipped', 'duplicate'], true) ? 'gmf-chip--status-skipped' : 'gmf-chip--status-disabled')) . '">' . gmf_e($r['label']) . '</span>';
?>
<section class="gmf-card gmf-manage-card gmf-ledger gmf-eventlog" aria-labelledby="gmf-eventlog-title">
    <div class="gmf-card__header gmf-manage-card__header">
        <div>
            <h3 id="gmf-eventlog-title">Event Log</h3>
            <p>Raw LMS events captured by the Gamification plugin for diagnostics and rule evaluation.</p>
        </div>
        <div class="gmf-ledger__actions">
            <button type="button" class="gmf-btn gmf-btn--outline" data-gmf-eventlog-export><i data-lucide="download" aria-hidden="true"></i> Export</button>
            <div class="gmf-row-menu-wrap">
                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--icon" data-gmf-eventlog-more aria-haspopup="true" aria-expanded="false" aria-label="More event log actions"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More event log actions">
                    <li role="none"><button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-eventlog-menu="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i> <span>Clear filters</span></button></li>
                    <li role="none"><a class="dropdown-item w-p100" role="menuitem" href="index.php?r=adm/gamification/activity"><i data-lucide="receipt-text" aria-hidden="true"></i> <span>Open reward ledger</span></a></li>
                </ul>
            </div>
        </div>
    </div>

    <?php
    // Event outbox of this tenant: events not yet processed by the rule engine (OutboxRepository::health).
    $waiting = (int)($queue['pending'] ?? 0) + (int)($queue['processing'] ?? 0);
    $queueNote = '';
    if ($waiting > 0 || (int)($queue['failed'] ?? 0) > 0) {
        $oldest = isset($queue['oldest_pending_at']) ? max(0, intdiv(time() - (int)strtotime($queue['oldest_pending_at'] . ' UTC'), 60)) : null;
        $queueNote = ' <strong>Delivery queue:</strong> ' . number_format($waiting) . ' event' . ($waiting === 1 ? '' : 's') . ' waiting for the event worker'
            . ($oldest !== null ? ' (oldest ' . number_format($oldest) . ' min)' : '')
            . ((int)$queue['failed'] > 0 ? ', ' . number_format((int)$queue['failed']) . ' failed (see tools/process-events.php status / retry-failed)' : '') . '.';
    }
    ?>
    <div class="gmf-eventlog__banner">
        <?php gmf_callout('info', '', '<strong>Diagnostic view</strong> &mdash; LMS events (sign-in, enrolment, course, learning object and test completion, certificates, competencies) as the rule engine evaluated them; the ' . number_format((int)$eventsLimit) . ' most recent are shown, and repeated deliveries of an occurrence already rewarded are grouped into one row.' . $queueNote, ['html' => true]); ?>
    </div>

    <div class="gmf-toolbar">
        <div class="gmf-toolbar__row">
            <label class="gmf-search-field">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" id="gmf-eventlog-search" placeholder="Search events, learners or rules&hellip;" aria-label="Search events, learners or rules" autocomplete="off">
            </label>
            <select id="gmf-eventlog-type" class="gmf-manage-card__filter" aria-label="Filter by event type">
                <option value="">All event types</option>
                <?php foreach ($categories as $category): ?><option value="<?= gmf_e($category) ?>"><?= gmf_e($category) ?></option><?php endforeach; ?>
            </select>
            <select id="gmf-eventlog-result" class="gmf-manage-card__filter" aria-label="Filter by result">
                <option value="">All results</option>
                <?php foreach ($results as $status => $label): ?><option value="<?= gmf_e($status) ?>"><?= gmf_e($label) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="gmf-toolbar__row gmf-toolbar__row--fit">
            <div class="gmf-date-range" role="group" aria-label="Date range">
                <i data-lucide="calendar" aria-hidden="true"></i>
                <input type="date" id="gmf-eventlog-from" aria-label="Start date">
                <span aria-hidden="true">&ndash;</span>
                <input type="date" id="gmf-eventlog-to" aria-label="End date">
            </div>
            <select id="gmf-eventlog-sort" class="gmf-manage-card__filter gmf-toolbar__sort" aria-label="Sort events">
                <option value="newest">Sort by: Newest</option>
                <option value="oldest">Sort by: Oldest</option>
            </select>
        </div>
    </div>

    <div class="gmf-table-wrap" data-gmf-eventlog-wrap>
        <table class="gmf-table gmf-eventlog-table" data-gmf-eventlog-table data-per-page="<?= $perPage ?>">
            <thead>
            <tr>
                <th scope="col">Event</th><th scope="col">Learner</th><th scope="col">Context</th><th scope="col">Rules evaluated</th>
                <th scope="col">Result</th><th scope="col">When</th><th scope="col" class="gmf-table__actions-col">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($events as $i => $e): $r = $e['result']; ?>
                <tr data-gmf-event-row data-gmf-event="<?= gmf_e(json_encode($e)) ?>"<?= $i >= $perPage ? ' hidden' : '' ?>>
                    <td data-label="Event"><code class="gmf-event-pill"><?= gmf_e($e['event']) ?></code></td>
                    <td data-label="Learner">
                        <span class="gmf-learner-cell">
                            <span class="gmf-avatar" aria-hidden="true"><?= gmf_e($e['initials']) ?></span>
                            <span class="gmf-cell-stack"><strong><?= gmf_e($e['learner']) ?></strong><span><?= gmf_e($e['department']) ?></span></span>
                        </span>
                    </td>
                    <td data-label="Context" class="gmf-eventlog-table__context">
                        <?php foreach (array_slice($e['context'], 0, 2) as $j => [$label, $value]): ?>
                            <span<?= $j ? ' class="gmf-muted-ink"' : '' ?>><?= $label === 'Login' ? gmf_e($value) : gmf_e($label . ': ' . $value) ?></span>
                        <?php endforeach; ?>
                    </td>
                    <td data-label="Rules evaluated" class="gmf-eventlog-table__rules">
                        <?php if ($e['rules']): ?><?= gmf_e(implode(', ', array_column($e['rules'], 'name'))) ?><?php else: ?><span class="gmf-muted-ink">No matching rule</span><?php endif; ?>
                    </td>
                    <td data-label="Result" class="gmf-eventlog-table__result">
                        <span class="gmf-eventlog-result">
                            <?= $resultChip($r) ?>
                            <?php if ($r['rewards']): ?><?= gmf_reward_pill($r['rewards'][0]) ?><?php endif; ?>
                        </span>
                        <?php if (count($r['rewards']) > 1): ?><small><?= gmf_e(implode(', ', array_slice($r['rewards'], 1))) ?></small><?php elseif ($r['note'] !== ''): ?><small><?= gmf_e($r['note']) ?></small><?php endif; ?>
                    </td>
                    <td data-label="When" class="gmf-ledger-table__date"><?= gmf_e($e['at']) ?></td>
                    <td data-label="Actions" class="gmf-table__actions-col">
                        <div class="gmf-table-actions">
                            <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm" data-gmf-event-inspect aria-label="Inspect event <?= gmf_e($e['reference']) ?>">Inspect</button>
                            <div class="gmf-row-menu-wrap">
                                <button type="button" class="gmf-btn gmf-btn--ghost gmf-btn--sm gmf-btn--icon" data-gmf-row-menu-trigger aria-haspopup="true" aria-expanded="false" aria-label="More actions for event <?= gmf_e($e['reference']) ?>"><i data-lucide="ellipsis-vertical" aria-hidden="true"></i></button>
                                <ul class="dropdown-menu gmf-row-menu" role="menu" aria-label="More actions">
                                    <li role="none"><button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-event-filter-type><i data-lucide="list-filter" aria-hidden="true"></i> <span>Show only this event type</span></button></li>
                                    <li role="none"><button type="button" class="dropdown-item w-p100" role="menuitem" data-gmf-event-copy><i data-lucide="copy" aria-hidden="true"></i> <span>Copy event ID</span></button></li>
                                </ul>
                            </div>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div data-gmf-eventlog-empty hidden>
        <?php gmf_empty_state('radio-tower', 'No events found', 'No observed events match the current search and filters.', '<button type="button" class="gmf-btn gmf-btn--outline gmf-btn--sm" data-gmf-eventlog-reset>Clear filters</button>'); ?>
    </div>
    <div class="gmf-table-footer">
        <span class="gmf-table-footer__count" data-gmf-eventlog-count aria-live="polite">Showing 1&ndash;<?= min($perPage, $count) ?> of <?= number_format($count) ?> events</span>
        <nav class="gmf-pagination gmf-pagination--compact" aria-label="Events pagination" data-gmf-eventlog-pager></nav>
    </div>
</section>

<?php
// Read-only Event Details (initEventLog fills every section from the row).
// Not static: X, Close, Escape and the backdrop all close it.
gmf_modal_open('gmf-modal-event', 'Event Details', ' ', '', 'gmf-modal--transaction gmf-modal--event');
?>
<section class="gmf-event-section" aria-labelledby="gmf-event-sec-event">
    <h4 id="gmf-event-sec-event">Event</h4>
    <dl class="gmf-transaction-facts" data-gmf-event-facts></dl>
</section>
<section class="gmf-event-section" aria-labelledby="gmf-event-sec-learner">
    <h4 id="gmf-event-sec-learner">Learner</h4>
    <div class="gmf-transaction-learner">
        <span class="gmf-avatar gmf-avatar--lg" data-gmf-event-initials aria-hidden="true"></span>
        <div><strong data-gmf-event-learner></strong><span data-gmf-event-department></span></div>
    </div>
</section>
<section class="gmf-event-section" aria-labelledby="gmf-event-sec-context">
    <h4 id="gmf-event-sec-context">Context</h4>
    <dl class="gmf-transaction-facts" data-gmf-event-context></dl>
</section>
<section class="gmf-event-section" aria-labelledby="gmf-event-sec-rules">
    <h4 id="gmf-event-sec-rules">Rule evaluation</h4>
    <div data-gmf-event-rules></div>
</section>
<section class="gmf-event-section" aria-labelledby="gmf-event-sec-outcome">
    <h4 id="gmf-event-sec-outcome">Outcome</h4>
    <div class="gmf-event-outcome" data-gmf-event-outcome></div>
</section>
<details class="gmf-event-raw">
    <summary><i data-lucide="code-xml" aria-hidden="true"></i> Raw Event Data <i class="gmf-event-raw__chevron" data-lucide="chevron-down" aria-hidden="true"></i></summary>
    <pre class="gmf-event-raw__code" tabindex="0" aria-label="Raw event data (JSON)"><code data-gmf-event-raw></code></pre>
</details>
<?php gmf_modal_close('<button type="button" class="gmf-btn gmf-btn--ghost" data-gmf-close-modal>Close</button>'); ?>
<?php include __DIR__ . '/partials/_page-close.php'; ?>
