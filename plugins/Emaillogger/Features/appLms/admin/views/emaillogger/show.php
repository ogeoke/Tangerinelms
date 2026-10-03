<?php
$e = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$t = static function ($key) {
    return Lang::t($key, 'emaillogger');
};
$activeFilters = array_filter($filters, 'strlen');
$query = ['r' => 'alms/emaillogger/show', 'sort' => $sort, 'direction' => $direction] + $activeFilters;
$url = static function (array $changes = []) use ($query) {
    return 'index.php?' . http_build_query(array_merge($query, $changes), '', '&');
};
$sortLink = static function ($column, $label) use ($sort, $direction, $url, $e) {
    $active = $sort === $column;
    $next = $active && $direction === 'desc' ? 'asc' : 'desc';
    $icon = !$active ? 'chevrons-up-down' : ($direction === 'asc' ? 'chevron-up' : 'chevron-down');

    return '<a class="el-sort' . ($active ? ' is-active' : '') . '" href="' . $e($url(['sort' => $column, 'direction' => $next, 'page' => 1])) . '"'
        . ($active ? ' aria-sort="' . ($direction === 'asc' ? 'ascending' : 'descending') . '"' : '') . '>'
        . $e($label) . ' <i data-lucide="' . $icon . '" aria-hidden="true"></i></a>';
};
$current = $pagination['current_page'];
$limit = $pagination['limit'];
$total = $pagination['total_records'];
$from = $total ? ($current - 1) * $limit + 1 : 0;
$to = min($current * $limit, $total);
// Delete/resend return to the same page, filters and sorting.
$stateFields = '';
foreach ($activeFilters + ['page' => $current, 'sort' => $sort, 'direction' => $direction] as $name => $value) {
    $stateFields .= '<input type="hidden" name="' . $e($name) . '" value="' . $e($value) . '">';
}
$i18n = [
    'copied' => $t('_EL_COPIED'),
    'copy' => $t('_EL_COPY'),
    'success' => $t('_EL_SUCCESS'),
    'failed' => $t('_EL_FAILED'),
    'loading' => $t('_EL_LOADING'),
    'loadFailed' => $t('_EL_LOAD_FAILED'),
];
?>
<?= getContentHeader(
    '<span class="el-title-icon" aria-hidden="true"><i data-lucide="mail"></i></span>' . $e($t('_EMAILLOGGER')),
    [['label' => $t('_EL_REPORTS')], ['label' => $t('_EMAILLOGGER'), 'url' => 'index.php?r=alms/emaillogger/show']],
    $t('_EL_SUBTITLE'),
    [[
        'label' => $t('_EL_REFRESH'),
        'url' => $e($url(['page' => $current])),
        'class' => 'el-btn',
        'icon' => '<i data-lucide="refresh-cw"></i>',
    ]]
); ?>

<div class="el-page" data-signature="<?= $e(Util::getSignature()); ?>">
    <p class="el-updated"><?= $e($t('_EL_LAST_UPDATED')); ?>: <time><?= $e($lastUpdated); ?></time></p>

    <section class="el-stats" aria-label="<?= $e($t('_EL_STATISTICS')); ?>">
        <?php foreach ([
            ['send', 'total', $t('_EL_TOTAL_EMAILS'), $stats['total']],
            ['circle-check', 'success', $t('_EL_SUCCESSFUL'), $stats['success']],
            ['circle-x', 'failed', $t('_EL_FAILED'), $stats['failed']],
            ['users', 'recipients', $t('_EL_UNIQUE_RECIPIENTS'), $stats['recipients']],
        ] as [$icon, $modifier, $label, $value]): ?>
            <article class="el-stat el-stat--<?= $modifier; ?>">
                <span class="el-stat__icon" aria-hidden="true"><i data-lucide="<?= $icon; ?>"></i></span>
                <div><strong><?= number_format($value); ?></strong><span><?= $e($label); ?></span></div>
            </article>
        <?php endforeach; ?>
    </section>

    <div class="el-layout">
        <aside class="el-card el-filters">
            <h2><i data-lucide="filter" aria-hidden="true"></i> <?= $e($t('_EL_FILTER_EMAILS')); ?></h2>
            <form id="el-filter-form" method="get" action="index.php">
                <input type="hidden" name="r" value="alms/emaillogger/show">
                <input type="hidden" name="sort" value="<?= $e($sort); ?>">
                <input type="hidden" name="direction" value="<?= $e($direction); ?>">
                <?php foreach ([
                    ['recipient', 'mail', $t('_EL_RECIPIENT'), $t('_EL_FILTER_RECIPIENT')],
                    ['sender', 'mail', $t('_EL_SENDER'), $t('_EL_FILTER_SENDER')],
                    ['subject', 'file-text', $t('_EL_SUBJECT'), $t('_EL_FILTER_SUBJECT')],
                ] as [$name, $icon, $label, $placeholder]): ?>
                    <label class="el-field"><?= $e($label); ?>
                        <span class="el-input"><i data-lucide="<?= $icon; ?>" aria-hidden="true"></i>
                            <input type="text" name="<?= $name; ?>" value="<?= $e($filters[$name]); ?>" placeholder="<?= $e($placeholder); ?>"></span>
                    </label>
                <?php endforeach; ?>
                <label class="el-field"><?= $e($t('_EL_STATUS')); ?>
                    <select name="status" class="form-select">
                        <option value=""><?= $e($t('_EL_ALL_STATUS')); ?></option>
                        <option value="success" <?= $filters['status'] === 'success' ? 'selected' : ''; ?>><?= $e($t('_EL_SUCCESS')); ?></option>
                        <option value="failed" <?= $filters['status'] === 'failed' ? 'selected' : ''; ?>><?= $e($t('_EL_FAILED')); ?></option>
                    </select>
                </label>
                <label class="el-field"><?= $e($t('_EL_START_DATE')); ?>
                    <input type="date" name="start_date" value="<?= $e($filters['start_date']); ?>" class="form-control">
                </label>
                <label class="el-field"><?= $e($t('_EL_END_DATE')); ?>
                    <input type="date" name="end_date" value="<?= $e($filters['end_date']); ?>" class="form-control">
                </label>
                <div class="el-filter-actions">
                    <button type="submit" class="el-btn el-btn--primary"><i data-lucide="search" aria-hidden="true"></i> <?= $e($t('_EL_APPLY_FILTER')); ?></button>
                    <a href="index.php?r=alms/emaillogger/show" class="el-btn"><i data-lucide="rotate-ccw" aria-hidden="true"></i> <?= $e($t('_EL_CLEAR_FILTER')); ?></a>
                </div>
            </form>
        </aside>

        <section class="el-card el-results">
            <header class="el-results__head">
                <h2><i data-lucide="mail" aria-hidden="true"></i> <?= $e($t('_EL_EMAIL_LOGS')); ?> <span>(<?= number_format($total); ?>)</span></h2>
                <label class="el-input el-search"><i data-lucide="search" aria-hidden="true"></i>
                    <span class="sr-only"><?= $e($t('_EL_SEARCH_EMAILS')); ?></span>
                    <input type="search" name="search" form="el-filter-form" value="<?= $e($filters['search']); ?>" placeholder="<?= $e($t('_EL_SEARCH_EMAILS')); ?>">
                </label>
            </header>

            <?php if (!$records): ?>
                <div class="el-empty">
                    <i data-lucide="<?= $activeFilters ? 'search-x' : 'inbox'; ?>" aria-hidden="true"></i>
                    <p><?= $e($activeFilters ? $t('_EL_NO_MATCH') : $t('_EL_NO_LOGS')); ?></p>
                    <?php if ($activeFilters): ?><a class="el-btn" href="index.php?r=alms/emaillogger/show"><?= $e($t('_EL_CLEAR_FILTER')); ?></a><?php endif; ?>
                </div>
            <?php else: ?>
                <div class="el-table-wrap">
                    <table class="el-table">
                        <thead>
                        <tr>
                            <th>#</th>
                            <th><?= $sortLink('recipient', $t('_EL_RECIPIENT')); ?></th>
                            <th><?= $sortLink('sender', $t('_EL_SENDER')); ?></th>
                            <th><?= $sortLink('subject', $t('_EL_SUBJECT')); ?></th>
                            <th><?= $sortLink('sent_at', $t('_EL_SENT_AT')); ?></th>
                            <th><?= $sortLink('status', $t('_EL_STATUS')); ?></th>
                            <th><?= $e($t('_EL_ERROR_MESSAGE')); ?></th>
                            <th><?= $e($t('_EL_ACTIONS')); ?></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($records as $index => $log): $ok = $log['status'] === 'success'; ?>
                            <tr>
                                <td><?= number_format($from + $index); ?></td>
                                <td><span class="el-ellipsis" title="<?= $e($log['recipient']); ?>"><?= $e($log['recipient']); ?></span></td>
                                <td><span class="el-ellipsis" title="<?= $e($log['sender']); ?>"><?= $e($log['sender']); ?></span></td>
                                <td><span class="el-clamp" title="<?= $e($log['subject']); ?>"><?= $e($log['subject']); ?></span></td>
                                <td class="el-nowrap"><?php if (!empty($log['sent_at'])): ?>
                                        <time datetime="<?= $e($log['sent_at']); ?>"><?= $e(Format::date($log['sent_at'], 'date')); ?><br><small><?= $e(date('h:i:s A', strtotime($log['sent_at']))); ?></small></time>
                                    <?php endif; ?></td>
                                <td><span class="el-badge el-badge--<?= $ok ? 'success' : 'failed'; ?>"><?= $e($ok ? $t('_EL_SUCCESS') : $t('_EL_FAILED')); ?></span></td>
                                <td><?php if ($log['error_message'] !== ''): ?><span class="el-ellipsis el-error" title="<?= $e($log['error_message']); ?>"><?= $e($log['error_message']); ?></span><?php else: ?><span class="el-muted">—</span><?php endif; ?></td>
                                <td>
                                    <div class="el-actions">
                                        <button type="button" class="el-icon-btn" data-preview-id="<?= (int)$log['id']; ?>" title="<?= $e($t('_EL_VIEW_EMAIL')); ?>" aria-label="<?= $e($t('_EL_VIEW_EMAIL')); ?>"><i data-lucide="eye"></i></button>
                                        <?php if (!$ok && $canResend): ?>
                                            <form method="post" action="index.php?r=alms/emaillogger/resend">
                                                <?= Form::getAuthenticRequest('resend_' . (int)$log['id']); ?><?= $stateFields; ?>
                                                <input type="hidden" name="id" value="<?= (int)$log['id']; ?>">
                                                <button type="submit" class="el-icon-btn" title="<?= $e($t('_EL_RESEND_EMAIL')); ?>" aria-label="<?= $e($t('_EL_RESEND_EMAIL')); ?>"><i data-lucide="repeat-2"></i></button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if ($canDelete): ?>
                                            <button type="button" class="el-icon-btn el-icon-btn--danger" data-delete-id="<?= (int)$log['id']; ?>" title="<?= $e($t('_EL_DELETE_LOG')); ?>" aria-label="<?= $e($t('_EL_DELETE_LOG')); ?>"><i data-lucide="trash-2"></i></button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <footer class="el-results__foot">
                <p><?= $e(str_replace(['[from]', '[to]', '[total]'], [number_format($from), number_format($to), number_format($total)], $t('_EL_SHOWING'))); ?></p>
                <?php if ($pagination['total_pages'] > 1): $first = max(1, $current - 2); $last = min($pagination['total_pages'], $current + 2); ?>
                    <nav class="el-pagination" aria-label="<?= $e($t('_EL_EMAIL_LOGS')); ?>">
                        <?php if ($current > 1): ?><a href="<?= $e($url(['page' => $current - 1])); ?>"><?= $e($t('_EL_PREVIOUS')); ?></a><?php else: ?><span class="is-disabled"><?= $e($t('_EL_PREVIOUS')); ?></span><?php endif; ?>
                        <?php if ($first > 1): ?><a href="<?= $e($url(['page' => 1])); ?>">1</a><?php if ($first > 2): ?><span>…</span><?php endif; ?><?php endif; ?>
                        <?php for ($i = $first; $i <= $last; $i++): ?>
                            <?php if ($i === $current): ?><span class="is-active" aria-current="page"><?= $i; ?></span><?php else: ?><a href="<?= $e($url(['page' => $i])); ?>"><?= $i; ?></a><?php endif; ?>
                        <?php endfor; ?>
                        <?php if ($last < $pagination['total_pages']): ?><?php if ($last < $pagination['total_pages'] - 1): ?><span>…</span><?php endif; ?><a href="<?= $e($url(['page' => $pagination['total_pages']])); ?>"><?= $pagination['total_pages']; ?></a><?php endif; ?>
                        <?php if ($current < $pagination['total_pages']): ?><a href="<?= $e($url(['page' => $current + 1])); ?>"><?= $e($t('_EL_NEXT')); ?></a><?php else: ?><span class="is-disabled"><?= $e($t('_EL_NEXT')); ?></span><?php endif; ?>
                    </nav>
                <?php endif; ?>
            </footer>
        </section>
    </div>
</div>

<div class="modal fade el-modal" id="elPreviewModal" tabindex="-1" aria-labelledby="elPreviewTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header primary-bg secondary-text">
                <span class="el-modal__icon" aria-hidden="true"><i data-lucide="mail"></i></span>
                <div>
                    <h5 class="modal-title secondary-text" id="elPreviewTitle"><?= $e($t('_EL_EMAIL_PREVIEW')); ?></h5>
                    <p><?= $e($t('_EL_PREVIEW_SUBTITLE')); ?></p>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="<?= $e($t('_EL_CLOSE')); ?>"></button>
            </div>
            <div class="modal-body">
                <p class="el-preview-state" data-preview-state></p>
                <div data-preview-content hidden>
                    <div class="el-meta">
                        <dl class="el-card">
                            <?php foreach ([['recipient', 'user', '_EL_RECIPIENT'], ['sender', 'send', '_EL_SENDER'], ['subject', 'file-text', '_EL_SUBJECT']] as [$field, $icon, $label]): ?>
                                <div class="el-meta__row">
                                    <span class="el-meta__icon el-meta__icon--<?= $field; ?>" aria-hidden="true"><i data-lucide="<?= $icon; ?>"></i></span>
                                    <div><dt><?= $e($t($label)); ?></dt><dd data-field="<?= $field; ?>"></dd></div>
                                    <button type="button" class="el-copy" data-copy="<?= $field; ?>" title="<?= $e($t('_EL_COPY')); ?>" aria-label="<?= $e($t('_EL_COPY') . ' ' . $t($label)); ?>"><i data-lucide="copy"></i></button>
                                </div>
                            <?php endforeach; ?>
                        </dl>
                        <dl class="el-card">
                            <div class="el-meta__row">
                                <span class="el-meta__icon" aria-hidden="true"><i data-lucide="calendar"></i></span>
                                <div><dt><?= $e($t('_EL_SENT_AT')); ?></dt><dd data-field="sent_at"></dd></div>
                            </div>
                            <div class="el-meta__row">
                                <span class="el-meta__icon el-meta__icon--status" aria-hidden="true"><i data-lucide="circle-check"></i></span>
                                <div><dt><?= $e($t('_EL_STATUS')); ?></dt><dd><span class="el-badge" data-field="status"></span></dd></div>
                            </div>
                            <div class="el-meta__row">
                                <span class="el-meta__icon el-meta__icon--error" aria-hidden="true"><i data-lucide="triangle-alert"></i></span>
                                <div><dt><?= $e($t('_EL_ERROR_MESSAGE')); ?></dt><dd class="el-clamp" data-field="error_message"></dd></div>
                            </div>
                        </dl>
                    </div>

                    <nav class="el-tabs" role="tablist">
                        <button type="button" role="tab" data-tab="content" aria-selected="true"><i data-lucide="mail" aria-hidden="true"></i> <?= $e($t('_EL_EMAIL_CONTENT')); ?></button>
                        <button type="button" role="tab" data-tab="response" aria-selected="false"><i data-lucide="list" aria-hidden="true"></i> <?= $e($t('_EL_RESPONSE_LOG')); ?></button>
                        <button type="button" role="tab" data-tab="info" aria-selected="false"><i data-lucide="info" aria-hidden="true"></i> <?= $e($t('_EL_ADDITIONAL_INFO')); ?></button>
                    </nav>
                    <section class="el-panel" data-panel="content">
                        <h3 data-field="subject"></h3>
                        <p class="el-images-notice" data-images-notice hidden>
                            <i data-lucide="image-off" aria-hidden="true"></i> <?= $e($t('_EL_IMAGES_BLOCKED')); ?>
                            <button type="button" class="el-link" data-load-images><?= $e($t('_EL_LOAD_IMAGES')); ?></button>
                        </p>
                        <iframe class="el-frame" sandbox="allow-same-origin" referrerpolicy="no-referrer" title="<?= $e($t('_EL_EMAIL_CONTENT')); ?>" data-frame hidden></iframe>
                        <div class="el-text" data-text hidden></div>
                    </section>
                    <section class="el-panel" data-panel="response" hidden><pre class="el-pre" data-field="response"></pre></section>
                    <section class="el-panel" data-panel="info" hidden><dl class="el-info" data-field="info"></dl></section>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="el-btn el-btn--primary" data-bs-dismiss="modal"><?= $e($t('_EL_CLOSE')); ?></button>
            </div>
        </div>
    </div>
</div>

<?php if ($canDelete): ?>
    <div class="modal fade el-modal" id="elDeleteModal" tabindex="-1" aria-labelledby="elDeleteTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="post" action="index.php?r=alms/emaillogger/delete">
                <?= Form::getAuthenticRequest('delete_log'); ?><?= $stateFields; ?>
                <input type="hidden" name="id" value="" data-delete-input>
                <div class="modal-body el-confirm">
                    <span class="el-confirm__icon" aria-hidden="true"><i data-lucide="trash-2"></i></span>
                    <h5 id="elDeleteTitle"><?= $e($t('_EL_DELETE_TITLE')); ?></h5>
                    <p><?= $e($t('_EL_DELETE_TEXT')); ?></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="el-btn" data-bs-dismiss="modal"><?= $e($t('_EL_CANCEL')); ?></button>
                    <button type="submit" class="el-btn el-btn--danger"><?= $e($t('_EL_DELETE')); ?></button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<script type="application/json" id="el-i18n"><?= json_encode($i18n, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?></script>
