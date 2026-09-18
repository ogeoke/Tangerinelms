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
                        <i data-lucide="search"></i>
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
                    $meetingIconVariant = ['live' => 'green', 'scheduled' => 'blue', 'ended' => 'purple', 'cancelled' => 'red'][$statusKey] ?? 'blue';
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
                                            <img src="<?= htmlspecialchars($providerIconUrl) ?>" alt="" width="14" height="14">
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
                                <span class="badge bg-<?= isset($statusClasses[$statusKey]) ? $statusClasses[$statusKey] : 'secondary' ?> tl-status-badge">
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
                                    <div class="dropdown">
                                        <button
                                                type="button"
                                                class="tl-action-icon"
                                                data-toggle="dropdown"
                                                data-bs-toggle="dropdown"
                                                aria-expanded="false"
                                                aria-haspopup="true"
                                                title="More meeting actions"
                                                aria-label="More meeting actions"
                                        >
                                            <i data-lucide="ellipsis-vertical"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <?php if ($canEdit): ?>
                                                <li>
                                                    <a class="dropdown-item" href="index.php?r=lms/tangerinelive/edit&id=<?= (int)$meeting['id'] ?>">
                                                        <i data-lucide="pencil" class="me-2"></i>Edit Meeting
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                            <?php if ($canDuplicate): ?>
                                                <li>
                                                    <a class="dropdown-item" href="index.php?r=lms/tangerinelive/create&duplicate_from=<?= (int)$meeting['id'] ?>">
                                                        <i data-lucide="copy" class="me-2"></i>Duplicate
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                            <?php if ($canCancel): ?>
                                                <li>
                                                    <button
                                                            type="button"
                                                            class="dropdown-item js-confirm-action"
                                                            data-url="index.php?r=lms/tangerinelive/cancel&id=<?= (int)$meeting['id'] ?>"
                                                            data-title="Cancel meeting?"
                                                            data-body="Are you sure you want to cancel &ldquo;<?= $meetingTitleAttr ?>&rdquo;? Participants will no longer be able to join this meeting."
                                                            data-confirm-label="Cancel Meeting"
                                                            data-keep-label="Keep Meeting"
                                                            data-variant="danger"
                                                    >
                                                        <i data-lucide="ban" class="me-2"></i>Cancel Meeting
                                                    </button>
                                                </li>
                                            <?php endif; ?>
                                            <?php if ($canDelete): ?>
                                                <li>
                                                    <button
                                                            type="button"
                                                            class="dropdown-item text-danger js-confirm-action"
                                                            data-url="index.php?r=lms/tangerinelive/delete&id=<?= (int)$meeting['id'] ?>"
                                                            data-title="Delete meeting?"
                                                            data-body="Are you sure you want to delete &ldquo;<?= $meetingTitleAttr ?>&rdquo;? This action cannot be undone."
                                                            data-confirm-label="Delete Meeting"
                                                            data-keep-label="Cancel"
                                                            data-variant="danger"
                                                    >
                                                        <i data-lucide="trash-2" class="me-2"></i>Delete Meeting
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
                        <span class="badge bg-<?= isset($statusClasses[$statusKey]) ? $statusClasses[$statusKey] : 'secondary' ?> tl-status-badge">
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
                            <div class="dropdown">
                                <button
                                        type="button"
                                        class="tl-action-icon"
                                        data-toggle="dropdown"
                                        data-bs-toggle="dropdown"
                                        aria-expanded="false"
                                        aria-haspopup="true"
                                        title="More meeting actions"
                                        aria-label="More meeting actions"
                                >
                                    <i data-lucide="ellipsis-vertical"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <?php if ($canEdit): ?>
                                        <li>
                                            <a class="dropdown-item" href="index.php?r=lms/tangerinelive/edit&id=<?= (int)$meeting['id'] ?>">
                                                <i data-lucide="pencil" class="me-2"></i>Edit Meeting
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                    <?php if ($canDuplicate): ?>
                                        <li>
                                            <a class="dropdown-item" href="index.php?r=lms/tangerinelive/create&duplicate_from=<?= (int)$meeting['id'] ?>">
                                                <i data-lucide="copy" class="me-2"></i>Duplicate
                                            </a>
                                        </li>
                                    <?php endif; ?>
                                    <?php if ($canCancel): ?>
                                        <li>
                                            <button
                                                    type="button"
                                                    class="dropdown-item js-confirm-action"
                                                    data-url="index.php?r=lms/tangerinelive/cancel&id=<?= (int)$meeting['id'] ?>"
                                                    data-title="Cancel meeting?"
                                                    data-body="Are you sure you want to cancel &ldquo;<?= $meetingTitleAttr ?>&rdquo;? Participants will no longer be able to join this meeting."
                                                    data-confirm-label="Cancel Meeting"
                                                    data-keep-label="Keep Meeting"
                                                    data-variant="danger"
                                            >
                                                <i data-lucide="ban" class="me-2"></i>Cancel Meeting
                                            </button>
                                        </li>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <li>
                                            <button
                                                    type="button"
                                                    class="dropdown-item text-danger js-confirm-action"
                                                    data-url="index.php?r=lms/tangerinelive/delete&id=<?= (int)$meeting['id'] ?>"
                                                    data-title="Delete meeting?"
                                                    data-body="Are you sure you want to delete &ldquo;<?= $meetingTitleAttr ?>&rdquo;? This action cannot be undone."
                                                    data-confirm-label="Delete Meeting"
                                                    data-keep-label="Cancel"
                                                    data-variant="danger"
                                            >
                                                <i data-lucide="trash-2" class="me-2"></i>Delete Meeting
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
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mt-4">

            <div class="text-muted mb-2 mb-md-0">
                Showing <?= isset($pagination['total']) ? (int)$pagination['total'] : count($meetings) ?> meetings
            </div>

            <div class="d-flex gap-2 align-items-center">
                <?php
                $currentPage = isset($pagination['current_page']) ? (int)$pagination['current_page'] : 1;
                $totalPages = isset($pagination['total_pages']) ? (int)$pagination['total_pages'] : 1;
                $perPage = isset($pagination['per_page']) ? (int)$pagination['per_page'] : (isset($filters['per_page']) ? (int)$filters['per_page'] : 10);

                // Build base query string preserving filters
                $baseParams = [];
                if (isset($filters['q']) && $filters['q'] !== '') $baseParams['q'] = $filters['q'];
                if (isset($filters['provider']) && $filters['provider'] !== '') $baseParams['provider'] = $filters['provider'];
                if (isset($filters['status']) && $filters['status'] !== '') $baseParams['status'] = $filters['status'];
                if (isset($filters['per_page'])) $baseParams['per_page'] = $filters['per_page'];

                $prevPage = max(1, $currentPage - 1);
                $nextPage = min($totalPages, $currentPage + 1);

                $prevParams = array_merge($baseParams, ['r' => 'lms/tangerinelive/show', 'page' => $prevPage]);
                $nextParams = array_merge($baseParams, ['r' => 'lms/tangerinelive/show', 'page' => $nextPage]);
                ?>

                <a href="index.php?<?= htmlspecialchars(http_build_query($prevParams)) ?>"
                   class="btn btn-light border <?= $currentPage <= 1 ? 'disabled' : '' ?>">Previous</a>

                <?php
                $totalPagesSafe = max(1, $totalPages);
                $windowStart = max(1, $currentPage - 2);
                $windowEnd = min($totalPagesSafe, $currentPage + 2);
                if ($windowEnd - $windowStart < 4) {
                    $windowStart = max(1, $windowEnd - 4);
                    $windowEnd = min($totalPagesSafe, $windowStart + 4);
                }
                ?>

                <?php if ($windowStart > 1): ?>
                    <a href="index.php?<?= htmlspecialchars(http_build_query(array_merge($baseParams, ['r' => 'lms/tangerinelive/show', 'page' => 1]))) ?>"
                       class="btn btn-light border">1</a>
                    <?php if ($windowStart > 2): ?><span class="text-muted px-1">&hellip;</span><?php endif; ?>
                <?php endif; ?>

                <?php for ($p = $windowStart; $p <= $windowEnd; $p++): ?>
                    <?php if ($p === $currentPage): ?>
                        <span class="btn forma-button" aria-current="page"><?= $p ?></span>
                    <?php else: ?>
                        <a href="index.php?<?= htmlspecialchars(http_build_query(array_merge($baseParams, ['r' => 'lms/tangerinelive/show', 'page' => $p]))) ?>"
                           class="btn btn-light border"><?= $p ?></a>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if ($windowEnd < $totalPagesSafe): ?>
                    <?php if ($windowEnd < $totalPagesSafe - 1): ?><span class="text-muted px-1">&hellip;</span><?php endif; ?>
                    <a href="index.php?<?= htmlspecialchars(http_build_query(array_merge($baseParams, ['r' => 'lms/tangerinelive/show', 'page' => $totalPagesSafe]))) ?>"
                       class="btn btn-light border"><?= $totalPagesSafe ?></a>
                <?php endif; ?>

                <a href="index.php?<?= htmlspecialchars(http_build_query($nextParams)) ?>"
                   class="btn btn-light border <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">Next</a>
            </div>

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

        <!-- Meeting details modal -->
        <div id="tangerine-meeting-modal" class="modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="meetingModalTitle" style="display:none;">
            <div class="modal-dialog modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="meetingModalTitle"></h5>
                        <button type="button" class="btn-close" aria-label="Close" id="meetingModalClose"></button>
                    </div>
                    <div class="modal-body" id="meetingModalBody">
                        <!-- Filled by JS -->
                    </div>
                    <div class="modal-footer">
                        <a href="#" rel="noopener noreferrer" id="meetingModalJoin"
                           class="forma-button" style="display:none;">Join</a>
                        <button type="button" class="forma-button forma-button-v1" id="meetingModalClose2">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <script>
            (function () {
                var buttons = document.querySelectorAll('.btn-meeting-view');
                var modal = document.getElementById('tangerine-meeting-modal');
                var titleEl = document.getElementById('meetingModalTitle');
                var bodyEl = document.getElementById('meetingModalBody');
                var joinBtn = document.getElementById('meetingModalJoin');
                var closeBtns = [document.getElementById('meetingModalClose'), document.getElementById('meetingModalClose2')];

                function openModal(meeting) {
                    titleEl.textContent = meeting.title || 'Meeting';
                    var html = '<p><strong>Provider:</strong> ' + (meeting.provider || '-') + '</p>';
                    html += '<p><strong>Type:</strong> ' + (meeting.type || '-') + '</p>';
                    html += '<p><strong>Access:</strong> ' + (meeting.access || '-') + '</p>';
                    html += '<p><strong>Start:</strong> ' + (meeting.start || '-') + '</p>';
                    html += '<p><strong>Status:</strong> ' + (meeting.status_label || meeting.status || '-') + '</p>';
                    html += '<p><strong>Attendees:</strong> ' + (meeting.attendees || 0) + '</p>';
                    bodyEl.innerHTML = html;
                    if (window.lucide && window.lucide.createIcons) window.lucide.createIcons({root: bodyEl});
                    // Only show Join when meeting has a join_url AND status is Live
                    if (meeting.join_url && meeting.status && String(meeting.status).toLowerCase() === 'live') {
                        joinBtn.style.display = '';
                        joinBtn.href = meeting.join_url;
                    } else {
                        joinBtn.style.display = 'none';
                        joinBtn.href = '#';
                    }
                    modal.style.display = 'block';
                }

                function closeModal() {
                    modal.style.display = 'none';
                }

                buttons.forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var data = btn.getAttribute('data-meeting');
                        try {
                            var meeting = JSON.parse(data);
                            openModal(meeting);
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
                        if (e.target === m) m.style.display = 'none';
                    });
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key !== 'Escape') return;
                    allModals.forEach(function (m) {
                        if (m && m.style.display !== 'none') m.style.display = 'none';
                    });
                });
            })();

            // Shared confirmation modal for destructive/state-changing row actions (Cancel, Delete).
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

                document.querySelectorAll('.js-confirm-action').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        titleEl.textContent = btn.getAttribute('data-title') || 'Are you sure?';
                        bodyEl.innerHTML = btn.getAttribute('data-body') || '';
                        confirmBtn.textContent = btn.getAttribute('data-confirm-label') || 'Confirm';
                        keepBtn.textContent = btn.getAttribute('data-keep-label') || 'Cancel';
                        confirmBtn.href = btn.getAttribute('data-url') || '#';
                        confirmBtn.className = 'forma-button ' + (btn.getAttribute('data-variant') === 'danger' ? 'btn-danger' : '');
                        confirmModal.style.display = 'block';
                    });
                });

                if (keepBtn) keepBtn.addEventListener('click', closeConfirmModal);
                if (closeBtn) closeBtn.addEventListener('click', closeConfirmModal);
            })();
        </script>

    </div>
</div>
