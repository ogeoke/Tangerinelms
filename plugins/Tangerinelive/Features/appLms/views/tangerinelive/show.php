<?php
$meetings = isset($meetings) && is_array($meetings) ? $meetings : [];
$summary = isset($summary) && is_array($summary) ? $summary : [];
$statusClasses = isset($statusClasses) && is_array($statusClasses) ? $statusClasses : [];
$currentUserRole = isset($currentUserRole) ? $currentUserRole : 'student';
$currentUserId = isset($currentUserId) ? (int)$currentUserId : 0;
$isSuperAdmin = isset($isSuperAdmin) ? (bool)$isSuperAdmin : false;
$filters = isset($filters) && is_array($filters) ? $filters : ['q' => '', 'provider' => '', 'status' => '', 'page' => 1, 'per_page' => 10];
$pagination = isset($pagination) && is_array($pagination) ? $pagination : ['total' => count($meetings), 'per_page' => (int)$filters['per_page'], 'current_page' => (int)$filters['page'], 'total_pages' => 1];
$hasActiveFilters = trim((string)($filters['q'] ?? '')) !== '' || trim((string)($filters['provider'] ?? '')) !== '' || trim((string)($filters['status'] ?? '')) !== '';
$statusLabels = ['scheduled' => 'Upcoming', 'live' => 'Live', 'ended' => 'Ended', 'cancelled' => 'Cancelled'];

// Provider key -> icon URL, for the Quick View modal (which only has the meeting's
// provider_key in its JSON payload, not a pre-resolved icon URL per row).
$quickViewProviderIcons = [];
if (isset($model)) {
    foreach (['jitsimeet', 'zoom', 'msteams'] as $providerKey) {
        $quickViewProviderIcons[$providerKey] = $model->getProviderIconUrl($providerKey);
    }
}

echo getContentHeader(
        'Video Conference',
        [
                ['label' => 'Video Conference'],
        ],
        'Manage live classes, webinars, and virtual sessions.',
        $currentUserRole !== 'student'
                ? [
                [
                        'label' => 'Create Meeting',
                        'url' => 'index.php?r=lms/tangerinelive/create',
                        'class' => 'btn-sm forma-button',
                        'icon' => '<i data-lucide="plus"></i>',
                ],
        ]
                : []
);
?>

<div class="row g-3">

    <?php if ($currentUserRole !== 'student'):
        $statCards = [
            [
                'label' => 'Total Meetings',
                'value' => isset($summary['totalMeetings']) ? (int)$summary['totalMeetings'] : 0,
                'hint' => 'All scheduled meetings',
                'icon' => 'video',
                'variant' => 'blue',
            ],
            [
                'label' => 'Live Sessions',
                'value' => isset($summary['liveSessions']) ? (int)$summary['liveSessions'] : 0,
                'hint' => 'Currently live now',
                'icon' => 'radio',
                'variant' => 'green',
            ],
            [
                'label' => 'Upcoming',
                'value' => isset($summary['upcoming']) ? (int)$summary['upcoming'] : 0,
                'hint' => 'Scheduled meetings',
                'icon' => 'calendar',
                'variant' => 'blue',
            ],
            [
                'label' => 'Participants',
                'value' => isset($summary['participants']) ? (int)$summary['participants'] : 0,
                'hint' => 'Total participants',
                'icon' => 'users',
                'variant' => 'purple',
            ],
        ];
        ?>

        <?php foreach ($statCards as $card): ?>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="box mb-0 tl-stat-card">
                    <div class="box-body">
                        <div class="d-flex align-items-center gap-3">
                            <div class="stats-icon-box tl-stat-icon--<?= $card['variant'] ?>">
                                <i data-lucide="<?= htmlspecialchars($card['icon']) ?>"></i>
                            </div>
                            <div class="flex-grow-1 tl-min-w-0">
                                <div class="text-muted small mb-0"><?= htmlspecialchars($card['label']) ?></div>
                                <div class="tl-stat-value"><?= number_format($card['value']) ?></div>
                                <div class="text-muted small text-truncate"><?= htmlspecialchars($card['hint']) ?></div>
                            </div>
                            <i data-lucide="chevron-right" class="text-muted flex-shrink-0"></i>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

    <?php endif; ?>

</div>

<div class="box mt-4">
    <div class="box-body">

        <!-- Filters -->
        <form method="get" action="index.php">
            <input type="hidden" name="r" value="lms/tangerinelive/show">
            <div class="row mb-4">

                <div class="col-lg-4 mb-3">
                    <div class="tl-search-field">
                        <i data-lucide="search" class="tl-search-icon"></i>
                        <input
                                type="text"
                                name="q"
                                class="form-control"
                                placeholder="Search meetings..."
                                value="<?= isset($filters['q']) ? htmlspecialchars($filters['q']) : '' ?>"
                        >
                    </div>
                </div>

                <div class="col-lg-8">

                    <div class="d-flex flex-wrap gap-2 justify-content-lg-end">

                        <?php if ($currentUserRole !== 'student'): ?>

                            <select class="form-select w-auto" name="provider">
                                <option value="">All Providers</option>
                                <?php
                                foreach ($providers as $val => $label) {
                                    $sel = (isset($filters['provider']) && $filters['provider'] === (string)$val) ? 'selected' : '';
                                    echo '<option value="' . htmlspecialchars($val) . '" ' . $sel . '>' . htmlspecialchars($label) . '</option>';
                                }
                                ?>
                            </select>

                        <?php endif; ?>

                        <select class="form-select w-auto" name="status">
                            <option value="">All Status</option>
                            <?php
                            $statusOptions = ['scheduled' => 'Scheduled', 'live' => 'Live', 'ended' => 'Ended', 'cancelled' => 'Cancelled'];
                            foreach ($statusOptions as $sVal => $sLabel) {
                                $sel = (isset($filters['status']) && strtolower($filters['status']) === $sVal) ? 'selected' : '';
                                echo '<option value="' . htmlspecialchars($sVal) . '" ' . $sel . '>' . htmlspecialchars($sLabel) . '</option>';
                            }
                            ?>
                        </select>

                        <select class="form-select w-auto" name="per_page">
                            <?php
                            $perPageOptions = [10, 25, 50, 100];
                            foreach ($perPageOptions as $opt) {
                                $sel = (isset($filters['per_page']) && (int)$filters['per_page'] === $opt) ? 'selected' : '';
                                echo '<option value="' . $opt . '" ' . $sel . '>' . $opt . ' / page</option>';
                            }
                            ?>
                        </select>

                        <button class="btn-sm forma-button" type="submit">
                            <i data-lucide="filter"></i>
                            Filter
                        </button>
                    </div>

                </div>

            </div>
        </form>

        <?php if (empty($meetings)): ?>

            <!-- Empty state -->
            <div class="text-center py-5">
                <div class="stats-icon-box mx-auto mb-3" style="width:64px;height:64px;">
                    <i data-lucide="<?= $hasActiveFilters ? 'search-x' : 'video-off' ?>" style="width:28px;height:28px;"></i>
                </div>
                <?php if ($hasActiveFilters): ?>
                    <h5 class="mb-1">No meetings found</h5>
                    <p class="text-muted mb-3">No meetings match your current search or filters.</p>
                    <a href="index.php?r=lms/tangerinelive/show" class="forma-button forma-button-v1">
                        Clear Filters
                    </a>
                <?php else: ?>
                    <h5 class="mb-1">No meetings yet</h5>
                    <p class="text-muted mb-3">You don't have any video conference meetings yet.</p>
                    <?php if ($currentUserRole !== 'student'): ?>
                        <a href="index.php?r=lms/tangerinelive/create" class="forma-button">
                            <i data-lucide="plus"></i> Create Your First Meeting
                        </a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

        <?php else: ?>

        <!-- Table (desktop / tablet) -->
        <div class="table-responsive d-none d-md-block">

            <table class="table table-hover align-middle">

                <thead class="table-light">
                <tr>

                    <th>Meeting</th>

                    <?php if ($currentUserRole !== 'student'): ?>

                        <th>Provider</th>
                        <th>Type</th>
                        <th>Access</th>

                    <?php endif; ?>

                    <th>Schedule</th>
                    <th>Duration</th>
                    <th>Status</th>

                    <?php if ($currentUserRole !== 'student'): ?>

                        <th>Attendance</th>

                    <?php endif; ?>

                    <th class="text-end">Actions</th>

                </tr>
                </thead>

                <tbody>

                <?php foreach ($meetings as $meeting):
                    $statusKey = strtolower(trim((string)$meeting['status']));
                    $statusLabel = $statusLabels[$statusKey] ?? ucfirst($statusKey);
                    $providerIconUrl = isset($model) ? $model->getProviderIconUrl($meeting['provider_key'] ?? '') : '';
                    $meetingIconVariant = $statusClasses[$statusKey] ?? 'secondary';
                    $meetingDescription = trim((string)($meeting['description'] ?? ''));
                    ?>
                    <tr>

                        <td>
                            <div class="d-flex align-items-start gap-2">
                                <div class="stats-icon-box stats-icon-box--sm tl-stat-icon--<?= $meetingIconVariant ?>">
                                    <i data-lucide="video"></i>
                                </div>
                                <div class="tl-min-w-0">
                                    <div class="fw-semibold"><?= htmlspecialchars($meeting['title']) ?></div>
                                    <?php if ($meetingDescription !== ''): ?>
                                        <div class="text-muted small tl-meeting-desc"><?= htmlspecialchars($meetingDescription) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>

                        <?php if ($currentUserRole !== 'student'): ?>

                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <?php if ($providerIconUrl !== ''): ?>
                                        <span class="tl-provider-badge tl-provider-badge--<?= htmlspecialchars($meeting['provider_key'] ?? '') ?>">
                                            <img src="<?= htmlspecialchars($providerIconUrl) ?>" alt="" width="22" height="22">
                                        </span>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($meeting['provider']) ?>
                                </div>
                            </td>

                            <td><?= htmlspecialchars($meeting['type']) ?></td>

                            <td><?= htmlspecialchars($meeting['access']) ?></td>

                        <?php endif; ?>

                        <td class="text-nowrap">
                            <i data-lucide="calendar" class="text-muted me-1"></i><?= htmlspecialchars($meeting['start']) ?>
                        </td>

                        <td class="text-nowrap">
                            <?= isset($meeting['duration']) ? htmlspecialchars($meeting['duration']) : '-' ?>
                        </td>

                        <td>
                                <span class="tl-status-badge tl-status-badge--<?= isset($statusClasses[$statusKey]) ? $statusClasses[$statusKey] : 'secondary' ?>">
                                    <span class="tl-status-dot"></span><?= htmlspecialchars($statusLabel) ?>
                                </span>
                        </td>

                        <?php if ($currentUserRole !== 'student'): ?>

                            <td>
                                <?= number_format($meeting['attendees']) ?> Users
                            </td>

                        <?php endif; ?>

                        <td>
                            <?php
                            $isLive = $statusKey === 'live';
                            $isOwnerOrAdmin = $isSuperAdmin || ($currentUserId > 0 && $currentUserId === (int)$meeting['creator_id']);
                            $canManageRow = $isOwnerOrAdmin && $currentUserRole !== 'student';

                            $canDelete = $isOwnerOrAdmin && in_array($statusKey, ['scheduled', 'cancelled'], true);
                            $canEdit = $isOwnerOrAdmin && $statusKey === 'scheduled';
                            $canDuplicate = $isOwnerOrAdmin;
                            $canCancel = $isOwnerOrAdmin && in_array($statusKey, ['scheduled', 'live'], true);

                            $hasOverflow = $canEdit || $canDuplicate || $canCancel || $canDelete;
                            $meetingTitleAttr = htmlspecialchars($meeting['title'], ENT_QUOTES);
                            ?>
                            <div class="d-flex justify-content-end align-items-center gap-1">

                                <?php if ($isLive): ?>
                                    <a
                                            href="<?= !empty($meeting['join_url']) ? htmlspecialchars($meeting['join_url']) : '#' ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="tl-action-icon tl-action-icon--primary"
                                            title="Join meeting"
                                            aria-label="Join meeting"
                                    >
                                        <i data-lucide="play"></i>
                                    </a>
                                <?php endif; ?>

                                <button
                                        type="button"
                                        class="tl-action-icon btn-meeting-view"
                                        data-meeting='<?= htmlspecialchars(json_encode(array_merge($meeting, ['status_label' => $statusLabel])), ENT_QUOTES) ?>'
                                        title="View meeting"
                                        aria-label="View meeting"
                                >
                                    <i data-lucide="eye"></i>
                                </button>

                                <?php if ($canManageRow): ?>
                                    <a
                                            href="index.php?r=lms/tangerinelive/manage&id=<?= (int)$meeting['id'] ?>"
                                            class="tl-action-icon"
                                            title="Manage meeting"
                                            aria-label="Manage meeting"
                                    >
                                        <i data-lucide="settings"></i>
                                    </a>
                                <?php endif; ?>

                                <?php if ($hasOverflow): ?>
                                    <div class="tl-more-actions">
                                        <button
                                                type="button"
                                                class="tl-action-icon js-more-toggle"
                                                aria-expanded="false"
                                                aria-haspopup="menu"
                                                title="More meeting actions"
                                                aria-label="More meeting actions"
                                        >
                                            <i data-lucide="ellipsis-vertical"></i>
                                        </button>
                                        <ul class="tl-more-actions-source" hidden>
                                            <?php if ($canEdit): ?>
                                                <li>
                                                    <a class="tl-menu-item" href="index.php?r=lms/tangerinelive/edit&id=<?= (int)$meeting['id'] ?>">
                                                        <i data-lucide="pencil" class="tl-menu-icon"></i>Edit Meeting
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                            <?php if ($canDuplicate): ?>
                                                <li>
                                                    <a class="tl-menu-item" href="index.php?r=lms/tangerinelive/create&duplicate_from=<?= (int)$meeting['id'] ?>">
                                                        <i data-lucide="copy" class="tl-menu-icon"></i>Duplicate
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                            <?php if ($canCancel): ?>
                                                <li>
                                                    <button
                                                            type="button"
                                                            class="tl-menu-item js-confirm-action"
                                                            data-url="index.php?r=lms/tangerinelive/cancel&id=<?= (int)$meeting['id'] ?>"
                                                            data-title="Cancel meeting?"
                                                            data-body="Are you sure you want to cancel &ldquo;<?= $meetingTitleAttr ?>&rdquo;? Participants will no longer be able to join this meeting."
                                                            data-confirm-label="Cancel Meeting"
                                                            data-keep-label="Keep Meeting"
                                                            data-variant="danger"
                                                    >
                                                        <i data-lucide="ban" class="tl-menu-icon"></i>Cancel Meeting
                                                    </button>
                                                </li>
                                            <?php endif; ?>
                                            <?php if ($canDelete): ?>
                                                <li>
                                                    <button
                                                            type="button"
                                                            class="tl-menu-item tl-menu-item--danger js-confirm-action"
                                                            data-url="index.php?r=lms/tangerinelive/delete&id=<?= (int)$meeting['id'] ?>"
                                                            data-title="Delete meeting?"
                                                            data-body="Are you sure you want to delete &ldquo;<?= $meetingTitleAttr ?>&rdquo;? This action cannot be undone."
                                                            data-confirm-label="Delete Meeting"
                                                            data-keep-label="Cancel"
                                                            data-variant="danger"
                                                    >
                                                        <i data-lucide="trash-2" class="tl-menu-icon"></i>Delete Meeting
                                                    </button>
                                                </li>
                                            <?php endif; ?>
                                        </ul>
                                    </div>
                                <?php endif; ?>

                            </div>
                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        </div>

        <!-- Cards (mobile) -->
        <div class="d-md-none tl-meeting-cards">

            <?php foreach ($meetings as $meeting):
                $statusKey = strtolower(trim((string)$meeting['status']));
                $statusLabel = $statusLabels[$statusKey] ?? ucfirst($statusKey);
                $providerIconUrl = isset($model) ? $model->getProviderIconUrl($meeting['provider_key'] ?? '') : '';
                $meetingTitleAttr = htmlspecialchars($meeting['title'], ENT_QUOTES);

                $isOwnerOrAdmin = $isSuperAdmin || ($currentUserId > 0 && $currentUserId === (int)$meeting['creator_id']);
                $canManageRow = $isOwnerOrAdmin && $currentUserRole !== 'student';
                $canDelete = $isOwnerOrAdmin && in_array($statusKey, ['scheduled', 'cancelled'], true);
                $canEdit = $isOwnerOrAdmin && $statusKey === 'scheduled';
                $canDuplicate = $isOwnerOrAdmin;
                $canCancel = $isOwnerOrAdmin && in_array($statusKey, ['scheduled', 'live'], true);
                $hasOverflow = $canEdit || $canDuplicate || $canCancel || $canDelete;
                ?>

                <div class="tl-meeting-card">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <span class="tl-status-badge tl-status-badge--<?= isset($statusClasses[$statusKey]) ? $statusClasses[$statusKey] : 'secondary' ?>">
                            <span class="tl-status-dot"></span><?= htmlspecialchars($statusLabel) ?>
                        </span>
                    </div>

                    <div class="fw-semibold mb-1"><?= htmlspecialchars($meeting['title']) ?></div>
                    <?php $meetingDescription = trim((string)($meeting['description'] ?? '')); ?>
                    <?php if ($meetingDescription !== ''): ?>
                        <div class="text-muted small mb-2 tl-meeting-desc"><?= htmlspecialchars($meetingDescription) ?></div>
                    <?php endif; ?>

                    <?php if ($currentUserRole !== 'student'): ?>
                        <div class="d-flex align-items-center gap-1 text-muted small mb-2">
                            <?php if ($providerIconUrl !== ''): ?>
                                <span class="tl-provider-badge tl-provider-badge--<?= htmlspecialchars($meeting['provider_key'] ?? '') ?>">
                                    <img src="<?= htmlspecialchars($providerIconUrl) ?>" alt="" width="12" height="12">
                                </span>
                            <?php endif; ?>
                            <?= htmlspecialchars($meeting['provider']) ?>
                            <span class="mx-1">&middot;</span>
                            <?= htmlspecialchars($meeting['type']) ?>
                        </div>
                    <?php endif; ?>

                    <div class="text-muted small mb-1">
                        <i data-lucide="calendar" class="me-1"></i><?= htmlspecialchars($meeting['start']) ?>
                    </div>
                    <div class="text-muted small mb-1">
                        <i data-lucide="clock" class="me-1"></i><?= htmlspecialchars($meeting['duration'] ?? '-') ?>
                    </div>
                    <?php if ($currentUserRole !== 'student'): ?>
                        <div class="text-muted small mb-3">
                            <i data-lucide="users" class="me-1"></i><?= number_format($meeting['attendees']) ?> Users
                        </div>
                    <?php endif; ?>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <?php if ($statusKey === 'live'): ?>
                            <a href="<?= !empty($meeting['join_url']) ? htmlspecialchars($meeting['join_url']) : '#' ?>"
                               target="_blank" rel="noopener noreferrer" class="forma-button btn-sm">
                                <i data-lucide="play"></i> Join
                            </a>
                        <?php endif; ?>

                        <button type="button"
                           class="forma-button forma-button-v1 btn-sm btn-meeting-view"
                           data-meeting='<?= htmlspecialchars(json_encode(array_merge($meeting, ['status_label' => $statusLabel])), ENT_QUOTES) ?>'>
                            <i data-lucide="eye"></i> View
                        </button>

                        <?php if ($canManageRow): ?>
                            <a href="index.php?r=lms/tangerinelive/manage&id=<?= (int)$meeting['id'] ?>" class="forma-button btn-sm">
                                <i data-lucide="settings"></i> Manage
                            </a>
                        <?php endif; ?>

                        <?php if ($hasOverflow): ?>
                            <div class="tl-more-actions">
                                <button
                                        type="button"
                                        class="tl-action-icon js-more-toggle"
                                        aria-expanded="false"
                                        aria-haspopup="menu"
                                        title="More meeting actions"
                                        aria-label="More meeting actions"
                                >
                                    <i data-lucide="ellipsis-vertical"></i>
                                </button>
                                <ul class="tl-more-actions-source" hidden>
                                    <?php if ($canEdit): ?>
                                        <li>
                                            <a class="tl-menu-item" href="index.php?r=lms/tangerinelive/edit&id=<?= (int)$meeting['id'] ?>">
                                                <i data-lucide="pencil" class="tl-menu-icon"></i>Edit Meeting
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                    <?php if ($canDuplicate): ?>
                                        <li>
                                            <a class="tl-menu-item" href="index.php?r=lms/tangerinelive/create&duplicate_from=<?= (int)$meeting['id'] ?>">
                                                <i data-lucide="copy" class="tl-menu-icon"></i>Duplicate
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                    <?php if ($canCancel): ?>
                                        <li>
                                            <button
                                                    type="button"
                                                    class="tl-menu-item js-confirm-action"
                                                    data-url="index.php?r=lms/tangerinelive/cancel&id=<?= (int)$meeting['id'] ?>"
                                                    data-title="Cancel meeting?"
                                                    data-body="Are you sure you want to cancel &ldquo;<?= $meetingTitleAttr ?>&rdquo;? Participants will no longer be able to join this meeting."
                                                    data-confirm-label="Cancel Meeting"
                                                    data-keep-label="Keep Meeting"
                                                    data-variant="danger"
                                            >
                                                <i data-lucide="ban" class="tl-menu-icon"></i>Cancel Meeting
                                            </button>
                                        </li>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <li>
                                            <button
                                                    type="button"
                                                    class="tl-menu-item tl-menu-item--danger js-confirm-action"
                                                    data-url="index.php?r=lms/tangerinelive/delete&id=<?= (int)$meeting['id'] ?>"
                                                    data-title="Delete meeting?"
                                                    data-body="Are you sure you want to delete &ldquo;<?= $meetingTitleAttr ?>&rdquo;? This action cannot be undone."
                                                    data-confirm-label="Delete Meeting"
                                                    data-keep-label="Cancel"
                                                    data-variant="danger"
                                            >
                                                <i data-lucide="trash-2" class="tl-menu-icon"></i>Delete Meeting
                                            </button>
                                        </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            <?php endforeach; ?>

        </div>

        <!-- Pagination -->
        <?php
        $paginationLinks = isset($paginationLinks) && is_array($paginationLinks) ? $paginationLinks : [
            'previousUrl' => '', 'nextUrl' => '', 'items' => [], 'currentPage' => 1, 'totalPages' => 1,
        ];
        ?>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mt-4">

            <div class="text-muted mb-2 mb-md-0">
                Showing <?= isset($pagination['total']) ? (int)$pagination['total'] : count($meetings) ?> meetings
            </div>

            <nav class="tl-pagination" aria-label="Meeting pages">

                <?php if ($paginationLinks['previousUrl'] !== ''): ?>
                    <a class="tl-pagination__item" href="<?= htmlspecialchars($paginationLinks['previousUrl']) ?>"
                       aria-label="Previous page"><i data-lucide="chevron-left" aria-hidden="true"></i></a>
                <?php else: ?>
                    <span class="tl-pagination__item tl-pagination__item--disabled" aria-label="Previous page"
                          aria-disabled="true"><i data-lucide="chevron-left" aria-hidden="true"></i></span>
                <?php endif; ?>

                <?php foreach ($paginationLinks['items'] as $item): ?>
                    <?php if (!empty($item['ellipsis'])): ?>
                        <span class="tl-pagination__ellipsis" aria-hidden="true">&hellip;</span>
                    <?php elseif (!empty($item['active'])): ?>
                        <span class="tl-pagination__item tl-pagination__item--active"
                              aria-current="page"><?= (int)$item['page'] ?></span>
                    <?php else: ?>
                        <a class="tl-pagination__item" href="<?= htmlspecialchars($item['url']) ?>"
                           aria-label="Page <?= (int)$item['page'] ?>"><?= (int)$item['page'] ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if ($paginationLinks['nextUrl'] !== ''): ?>
                    <a class="tl-pagination__item" href="<?= htmlspecialchars($paginationLinks['nextUrl']) ?>"
                       aria-label="Next page"><i data-lucide="chevron-right" aria-hidden="true"></i></a>
                <?php else: ?>
                    <span class="tl-pagination__item tl-pagination__item--disabled" aria-label="Next page"
                          aria-disabled="true"><i data-lucide="chevron-right" aria-hidden="true"></i></span>
                <?php endif; ?>

            </nav>

        </div>

        <?php endif; ?>

        <!-- Shared confirmation modal (Cancel Meeting / Delete Meeting) -->
        <div id="tangerine-confirm-modal" class="modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle" style="display:none;">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="confirmModalTitle"></h5>
                        <button type="button" class="btn-close" aria-label="Close" id="confirmModalClose"></button>
                    </div>
                    <div class="modal-body" id="confirmModalBody"></div>
                    <div class="modal-footer">
                        <button type="button" class="forma-button forma-button-v1" id="confirmModalKeep">Keep</button>
                        <a href="#" id="confirmModalConfirm" class="forma-button btn-danger">Confirm</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Meeting Quick View modal -->
        <div id="tangerine-meeting-modal" class="modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="meetingModalTitle" style="display:none;">
            <div class="modal-dialog modal-dialog-centered tl-quickview-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header tl-quickview-header">
                        <div class="tl-quickview-identity">
                            <span class="tl-provider-badge tl-provider-badge--lg tl-quickview-provider-badge" id="meetingModalProviderBadge"></span>
                            <div class="tl-min-w-0">
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <h5 class="tl-quickview-title" id="meetingModalTitle"></h5>
                                    <span class="tl-status-badge" id="meetingModalStatusBadge">
                                        <span class="tl-status-dot"></span><span id="meetingModalStatusLabel"></span>
                                    </span>
                                </div>
                                <div class="text-muted small tl-meeting-desc" id="meetingModalSubtitle"></div>
                            </div>
                        </div>
                        <button type="button" class="btn-close flex-shrink-0" aria-label="Close" id="meetingModalClose"></button>
                    </div>
                    <div class="modal-body tl-quickview-body" id="meetingModalBody">

                        <div class="tl-quickview-grid">
                            <div class="tl-quickview-item">
                                <div class="stats-icon-box stats-icon-box--sm tl-stat-icon--blue"><i data-lucide="video"></i></div>
                                <div class="tl-min-w-0">
                                    <div class="text-muted small">Provider</div>
                                    <div class="tl-quickview-value" id="qvProvider">-</div>
                                </div>
                            </div>
                            <div class="tl-quickview-item">
                                <div class="stats-icon-box stats-icon-box--sm tl-stat-icon--blue"><i data-lucide="calendar-days"></i></div>
                                <div class="tl-min-w-0">
                                    <div class="text-muted small">Start Time</div>
                                    <div class="tl-quickview-value" id="qvStart">-</div>
                                </div>
                            </div>
                            <div class="tl-quickview-item">
                                <div class="stats-icon-box stats-icon-box--sm tl-stat-icon--blue"><i data-lucide="layers"></i></div>
                                <div class="tl-min-w-0">
                                    <div class="text-muted small">Meeting Type</div>
                                    <div class="tl-quickview-value" id="qvType">-</div>
                                </div>
                            </div>
                            <div class="tl-quickview-item">
                                <div class="stats-icon-box stats-icon-box--sm tl-stat-icon--blue"><i data-lucide="clock-3"></i></div>
                                <div class="tl-min-w-0">
                                    <div class="text-muted small">Duration</div>
                                    <div class="tl-quickview-value" id="qvDuration">-</div>
                                </div>
                            </div>
                            <div class="tl-quickview-item">
                                <div class="stats-icon-box stats-icon-box--sm tl-stat-icon--blue"><i data-lucide="shield-check"></i></div>
                                <div class="tl-min-w-0">
                                    <div class="text-muted small">Access Mode</div>
                                    <div class="tl-quickview-value" id="qvAccess">-</div>
                                </div>
                            </div>
                            <div class="tl-quickview-item">
                                <div class="stats-icon-box stats-icon-box--sm tl-stat-icon--blue"><i data-lucide="users"></i></div>
                                <div class="tl-min-w-0">
                                    <div class="text-muted small">Attendance</div>
                                    <div class="tl-quickview-value" id="qvAttendance">-</div>
                                </div>
                            </div>
                        </div>

                        <div id="meetingModalDescriptionWrap" class="tl-quickview-description" style="display:none;">
                            <hr>
                            <div class="d-flex align-items-start gap-2">
                                <i data-lucide="file-text" class="text-muted mt-1"></i>
                                <div class="tl-min-w-0">
                                    <div class="fw-semibold">Description</div>
                                    <div class="text-muted small" id="qvDescription"></div>
                                </div>
                            </div>
                        </div>

                        <div id="meetingModalStateBox" class="tl-quickview-state tl-quickview-state--secondary d-flex align-items-start gap-2 mt-3 mb-0" role="status">
                            <span class="mt-1 flex-shrink-0" id="meetingModalStateIcon"></span>
                            <div>
                                <div class="fw-semibold tl-quickview-state-title" id="meetingModalStateTitle"></div>
                                <div class="tl-quickview-state-body" id="meetingModalStateBody"></div>
                            </div>
                        </div>

                    </div>
                    <div class="modal-footer">
                        <button type="button" class="forma-button forma-button-v1" id="meetingModalClose2">Close</button>
                        <a href="#" rel="noopener noreferrer" id="meetingModalJoin" class="forma-button" style="display:none;">
                            <i data-lucide="play" class="me-2"></i>Join Meeting
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <script>
            // Quick View modal: renders the same status/duration/date data already computed
            // server-side for the table row (the meeting JSON on each "View" button's
            // data-meeting attribute — see the status_label merge above), it does not
            // recompute meeting state on its own. Provider icon URLs are resolved once
            // server-side via TangerineliveLms::getProviderIconUrl() (the same helper the
            // table/manage/join pages use) rather than duplicating that mapping in JS.
            var TL_PROVIDER_ICON_URLS = <?= json_encode($quickViewProviderIcons) ?>;

            (function () {
                var buttons = document.querySelectorAll('.btn-meeting-view');
                var modal = document.getElementById('tangerine-meeting-modal');
                var titleEl = document.getElementById('meetingModalTitle');
                var subtitleEl = document.getElementById('meetingModalSubtitle');
                var providerBadge = document.getElementById('meetingModalProviderBadge');
                var statusBadge = document.getElementById('meetingModalStatusBadge');
                var statusLabelEl = document.getElementById('meetingModalStatusLabel');
                var descriptionWrap = document.getElementById('meetingModalDescriptionWrap');
                var descriptionEl = document.getElementById('qvDescription');
                var stateBox = document.getElementById('meetingModalStateBox');
                var stateIcon = document.getElementById('meetingModalStateIcon');
                var stateTitle = document.getElementById('meetingModalStateTitle');
                var stateBody = document.getElementById('meetingModalStateBody');
                var joinBtn = document.getElementById('meetingModalJoin');
                var closeBtns = [document.getElementById('meetingModalClose'), document.getElementById('meetingModalClose2')];
                var lastTrigger = null;

                var fields = {
                    provider: document.getElementById('qvProvider'),
                    start: document.getElementById('qvStart'),
                    type: document.getElementById('qvType'),
                    duration: document.getElementById('qvDuration'),
                    access: document.getElementById('qvAccess'),
                    attendance: document.getElementById('qvAttendance')
                };

                // Same badge classes/colors as the status badges in the meeting table
                // (.tl-status-badge--{warning,success,secondary,danger}).
                var STATUS_BADGE_CLASS = {
                    scheduled: 'tl-status-badge--warning',
                    live: 'tl-status-badge--success',
                    ended: 'tl-status-badge--secondary',
                    cancelled: 'tl-status-badge--danger'
                };

                // Contextual state panel per status. Uses the plugin's own soft-tint
                // `.tl-quickview-state--{warning,info,secondary,danger}` classes instead of
                // Bootstrap's `alert-*` classes: this app's theme applies `!important` color
                // overrides to `.theme-primary .alert-info/.alert-success/.alert-danger`
                // (templates/standard/static/style_override.css) that render considerably
                // more saturated than the subtle callout wanted here, and `!important` can't
                // be toned down by a normal override once that rule applies.
                function statePreset(meeting) {
                    var status = String(meeting.status || '').toLowerCase();
                    if (status === 'live') {
                        return {
                            tint: 'info',
                            icon: 'info',
                            title: 'This meeting is currently live.',
                            body: 'Click the button below to join the meeting.'
                        };
                    }
                    if (status === 'scheduled') {
                        return {
                            tint: 'warning',
                            icon: 'clock',
                            title: 'This meeting has not started yet.',
                            body: meeting.start ? ('Scheduled for ' + meeting.start + '.') : 'It has not started yet.'
                        };
                    }
                    if (status === 'cancelled') {
                        return {
                            tint: 'danger',
                            icon: 'circle-x',
                            title: 'This meeting has been cancelled.',
                            body: ''
                        };
                    }
                    // ended (or any other/unknown status): neutral, matches join.php's own fallback.
                    return {
                        tint: 'secondary',
                        icon: 'circle-check',
                        title: 'This meeting has ended.',
                        body: 'The meeting is no longer available to join.'
                    };
                }

                function renderProviderBadge(providerKey) {
                    var iconUrl = providerKey ? TL_PROVIDER_ICON_URLS[providerKey] : '';
                    providerBadge.className = 'tl-provider-badge tl-provider-badge--lg tl-quickview-provider-badge'
                        + (providerKey ? ' tl-provider-badge--' + providerKey : '');
                    if (iconUrl) {
                        providerBadge.innerHTML = '<img src="' + iconUrl + '" alt="" width="24" height="24">';
                    } else {
                        providerBadge.innerHTML = '<i data-lucide="video"></i>';
                    }
                }

                function openModal(meeting, trigger) {
                    lastTrigger = trigger || null;

                    titleEl.textContent = meeting.title || 'Meeting';
                    subtitleEl.textContent = meeting.description || '';
                    subtitleEl.style.display = meeting.description ? '' : 'none';

                    renderProviderBadge(meeting.provider_key || '');

                    var statusKey = String(meeting.status || '').toLowerCase();
                    statusBadge.className = 'tl-status-badge ' + (STATUS_BADGE_CLASS[statusKey] || 'tl-status-badge--secondary');
                    statusLabelEl.textContent = meeting.status_label || meeting.status || '-';

                    fields.provider.textContent = meeting.provider || '-';
                    fields.start.textContent = meeting.start || '-';
                    fields.type.textContent = meeting.type || '-';
                    fields.duration.textContent = meeting.duration || '-';
                    fields.access.textContent = meeting.access || '-';
                    fields.attendance.textContent = (meeting.attendees || 0) + ' Users';

                    if (meeting.description) {
                        descriptionEl.textContent = meeting.description;
                        descriptionWrap.style.display = '';
                    } else {
                        descriptionWrap.style.display = 'none';
                    }

                    var preset = statePreset(meeting);
                    stateBox.className = 'tl-quickview-state tl-quickview-state--' + preset.tint + ' d-flex align-items-start gap-2 mt-3 mb-0';
                    // The state icon has to be rebuilt as a fresh <i data-lucide> each time
                    // (not just have its data-lucide attribute mutated): by the time this runs,
                    // the page's initial lucide.createIcons() pass has already replaced any
                    // static <i data-lucide> in the DOM with a fixed <svg>, so mutating the
                    // attribute on that svg wouldn't change its rendered shape.
                    stateIcon.innerHTML = '<i data-lucide="' + preset.icon + '"></i>';
                    stateTitle.textContent = preset.title;
                    stateBody.textContent = preset.body;

                    // Only show Join when the meeting has a join_url AND is currently live —
                    // same rule as the table row's Join button and the More-actions state, so
                    // Quick View never offers an action the rest of the page wouldn't. The link
                    // itself still goes through the existing Join Meeting/Lobby route
                    // (generateMeetingJoinUrl()), not a direct provider URL — authorization,
                    // access-mode and password handling all still happen there, unchanged.
                    if (meeting.join_url && statusKey === 'live') {
                        joinBtn.style.display = '';
                        joinBtn.href = meeting.join_url;
                    } else {
                        joinBtn.style.display = 'none';
                        joinBtn.href = '#';
                    }

                    modal.style.display = 'block';
                    if (window.lucide && window.lucide.createIcons) window.lucide.createIcons({root: modal});

                    var closeBtn = document.getElementById('meetingModalClose');
                    if (closeBtn) closeBtn.focus();
                }

                function closeModal() {
                    modal.style.display = 'none';
                    if (lastTrigger && typeof lastTrigger.focus === 'function') lastTrigger.focus();
                    lastTrigger = null;
                }

                buttons.forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var data = btn.getAttribute('data-meeting');
                        try {
                            var meeting = JSON.parse(data);
                            openModal(meeting, btn);
                        } catch (e) {
                            console.error(e);
                        }
                    });
                });

                closeBtns.forEach(function (cb) {
                    if (cb) cb.addEventListener('click', closeModal);
                });

                // Close on backdrop click or Escape, for both this modal and the confirm modal below.
                var allModals = [modal, document.getElementById('tangerine-confirm-modal')];
                allModals.forEach(function (m) {
                    if (!m) return;
                    m.addEventListener('click', function (e) {
                        if (e.target === m) {
                            if (m === modal) { closeModal(); } else { m.style.display = 'none'; }
                        }
                    });
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key !== 'Escape') return;
                    if (modal.style.display !== 'none') { closeModal(); return; }
                    allModals.forEach(function (m) {
                        if (m && m.style.display !== 'none') m.style.display = 'none';
                    });
                });
            })();

            // Row "More meeting actions" menu.
            //
            // Modeled directly on the KnowledgeRepository plugin's proven pattern
            // (assets/knowledgerepo.admin.js: closeFloatingActionMenu/positionFloatingActionMenu),
            // which solves the exact same problem this page had: a Bootstrap `.dropdown-menu`
            // positioned absolute inside a `.table-responsive` (overflow-x:auto) ancestor still
            // contributes to that ancestor's scrollable width once it overflows the ancestor's
            // edge, so the table visibly widened/scrolled whenever the menu opened.
            //
            // Each row keeps a hidden <ul class="tl-more-actions-source"> template (never shown
            // itself). On open, a FRESH <ul> is built from that template's innerHTML and appended
            // straight to <body> — never to the table — then `position: fixed` and placed from
            // the trigger's getBoundingClientRect(). On close it's removed from the DOM entirely
            // (not hidden), so there's nothing left inside the table to affect its layout, ever.
            (function () {
                var VIEWPORT_PADDING = 8;
                var GAP = 6;
                var activeMenu = null;
                var activeTrigger = null;

                function closeFloatingActionMenu() {
                    if (activeMenu) {
                        activeMenu.remove();
                        activeMenu = null;
                    }
                    if (activeTrigger) {
                        activeTrigger.setAttribute('aria-expanded', 'false');
                        activeTrigger = null;
                    }
                }

                function positionFloatingActionMenu(trigger, menu) {
                    var rect = trigger.getBoundingClientRect();
                    var menuWidth = menu.offsetWidth;
                    var menuHeight = menu.offsetHeight;
                    var viewportW = document.documentElement.clientWidth;
                    var viewportH = document.documentElement.clientHeight;

                    // Right-align to the trigger's right edge; clamp inside the viewport.
                    var left = rect.right - menuWidth;
                    left = Math.max(VIEWPORT_PADDING, Math.min(left, viewportW - menuWidth - VIEWPORT_PADDING));

                    // Prefer opening below the trigger; flip above if there isn't room either way.
                    var top = rect.bottom + GAP;
                    var spaceBelow = viewportH - rect.bottom;
                    var spaceAbove = rect.top;
                    if (spaceBelow < menuHeight + GAP && spaceAbove >= menuHeight + GAP) {
                        top = rect.top - menuHeight - GAP;
                    }
                    top = Math.max(VIEWPORT_PADDING, Math.min(top, viewportH - menuHeight - VIEWPORT_PADDING));

                    menu.style.setProperty('left', Math.round(left) + 'px', 'important');
                    menu.style.setProperty('top', Math.round(top) + 'px', 'important');
                    menu.style.visibility = 'visible';
                }

                document.addEventListener('click', function (e) {
                    var toggle = e.target.closest('.js-more-toggle');
                    if (!toggle) {
                        if (activeMenu && !activeMenu.contains(e.target)) closeFloatingActionMenu();
                        return;
                    }

                    e.preventDefault();
                    e.stopPropagation();

                    var source = toggle.parentElement ? toggle.parentElement.querySelector('.tl-more-actions-source') : null;
                    if (!source) return;

                    if (activeTrigger === toggle) {
                        closeFloatingActionMenu();
                        return;
                    }

                    closeFloatingActionMenu();

                    var menu = document.createElement('ul');
                    menu.className = 'tl-floating-menu';
                    menu.setAttribute('role', 'menu');
                    menu.innerHTML = source.innerHTML;
                    menu.style.visibility = 'hidden';
                    document.body.appendChild(menu);

                    activeMenu = menu;
                    activeTrigger = toggle;
                    toggle.setAttribute('aria-expanded', 'true');
                    positionFloatingActionMenu(toggle, menu);

                    var firstItem = menu.querySelector('.tl-menu-item');
                    if (firstItem) firstItem.focus();
                });

                document.addEventListener('keydown', function (e) {
                    if (e.key !== 'Escape' || !activeMenu) return;
                    var trigger = activeTrigger;
                    closeFloatingActionMenu();
                    if (trigger) trigger.focus();
                });

                // A click on a menu item closes the menu after the click has had a chance to act
                // (navigate, or hand off to the confirm-modal handler below).
                document.addEventListener('click', function (e) {
                    if (activeMenu && activeMenu.contains(e.target) && e.target.closest('.tl-menu-item')) {
                        setTimeout(closeFloatingActionMenu, 0);
                    }
                });

                // Any scroll (page or an inner scrollable container, e.g. the table's own
                // horizontal scroll) invalidates the menu's fixed position — close it rather
                // than let it float in the wrong place. Capture phase catches scroll events
                // from inner containers too, since scroll doesn't bubble.
                window.addEventListener('scroll', closeFloatingActionMenu, true);
                window.addEventListener('resize', closeFloatingActionMenu);
            })();

            // Shared confirmation modal for destructive/state-changing row actions (Cancel, Delete).
            // Uses event delegation (not per-node addEventListener) because the actual buttons the
            // user clicks are clones created fresh inside the floating menu above, not the original
            // hidden-template nodes a one-time querySelectorAll() would have bound to.
            (function () {
                var confirmModal = document.getElementById('tangerine-confirm-modal');
                var titleEl = document.getElementById('confirmModalTitle');
                var bodyEl = document.getElementById('confirmModalBody');
                var confirmBtn = document.getElementById('confirmModalConfirm');
                var keepBtn = document.getElementById('confirmModalKeep');
                var closeBtn = document.getElementById('confirmModalClose');

                function closeConfirmModal() {
                    confirmModal.style.display = 'none';
                }

                document.addEventListener('click', function (e) {
                    var btn = e.target.closest('.js-confirm-action');
                    if (!btn) return;

                    titleEl.textContent = btn.getAttribute('data-title') || 'Are you sure?';
                    bodyEl.innerHTML = btn.getAttribute('data-body') || '';
                    confirmBtn.textContent = btn.getAttribute('data-confirm-label') || 'Confirm';
                    keepBtn.textContent = btn.getAttribute('data-keep-label') || 'Cancel';
                    confirmBtn.href = btn.getAttribute('data-url') || '#';
                    confirmBtn.className = 'forma-button ' + (btn.getAttribute('data-variant') === 'danger' ? 'btn-danger' : '');
                    confirmModal.style.display = 'block';
                });

                if (keepBtn) keepBtn.addEventListener('click', closeConfirmModal);
                if (closeBtn) closeBtn.addEventListener('click', closeConfirmModal);
            })();
        </script>

    </div>
</div>
