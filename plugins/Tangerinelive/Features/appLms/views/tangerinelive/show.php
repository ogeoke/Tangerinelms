<?php
$meetings = isset($meetings) && is_array($meetings) ? $meetings : [];
$summary = isset($summary) && is_array($summary) ? $summary : [];
$statusClasses = isset($statusClasses) && is_array($statusClasses) ? $statusClasses : [];
$currentUserRole = isset($currentUserRole) ? $currentUserRole : 'student';
$currentUserId = isset($currentUserId) ? (int)$currentUserId : 0;
$isSuperAdmin = isset($isSuperAdmin) ? (bool)$isSuperAdmin : false;
$filters = isset($filters) && is_array($filters) ? $filters : ['q' => '', 'provider' => '', 'status' => '', 'page' => 1, 'per_page' => 10];
$pagination = isset($pagination) && is_array($pagination) ? $pagination : ['total' => count($meetings), 'per_page' => (int)$filters['per_page'], 'current_page' => (int)$filters['page'], 'total_pages' => 1];

echo getContentHeader(
        'Video Conference',
        [],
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

<div class="row">

    <?php if ($currentUserRole !== 'student'): ?>

        <div class="col-xl-3 col-md-6">
            <div class="box">
                <div class="box-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted fs-5 mb-15">
                                Total Meetings
                            </div>

                            <h3 class="mb-0 fw-bold">
                                <?= number_format(isset($summary['totalMeetings']) ? (int)$summary['totalMeetings'] : 0) ?>
                            </h3>
                        </div>

                        <div class="stats-icon-box">
                            <i data-lucide="video"></i>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="box">
                <div class="box-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted fs-5 mb-15">
                                Live Sessions
                            </div>

                            <h3 class="mb-0 fw-bold">
                                <?= number_format(isset($summary['liveSessions']) ? (int)$summary['liveSessions'] : 0) ?>
                            </h3>
                        </div>

                        <div class="stats-icon-box">
                            <i data-lucide="circle" class="text-success"></i>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <div class="col-xl-3 col-md-6">
            <div class="box">
                <div class="box-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted fs-5 mb-15">
                                Upcoming
                            </div>

                            <h3 class="mb-0 fw-bold">
                                <?= number_format(isset($summary['upcoming']) ? (int)$summary['upcoming'] : 0) ?>
                            </h3>
                        </div>

                        <div class="stats-icon-box">
                            <i data-lucide="calendar"></i>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6">
            <div class="box">
                <div class="box-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="text-muted fs-5 mb-15">
                                Participants
                            </div>

                            <h3 class="mb-0 fw-bold">
                                <?= number_format(isset($summary['participants']) ? (int)$summary['participants'] : 0) ?>
                            </h3>
                        </div>

                        <div class="stats-icon-box">
                            <i data-lucide="users"></i>
                        </div>

                    </div>
                </div>
            </div>
        </div>

    <?php endif; ?>

</div>

<div class="box">
    <div class="box-body">

        <!-- Filters -->
        <form method="get" action="index.php">
            <input type="hidden" name="r" value="lms/tangerinelive/show">
            <div class="row mb-4">

                <div class="col-lg-4 mb-3">
                    <input
                            type="text"
                            name="q"
                            class="form-control"
                            placeholder="Search meetings..."
                            value="<?= isset($filters['q']) ? htmlspecialchars($filters['q']) : '' ?>"
                    >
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
                            <i data-lucide="sliders-horizontal"></i>
                            Filter
                        </button>
                    </div>

                </div>

            </div>
        </form>

        <!-- Table -->
        <div class="table-responsive">

            <table class="table table-hover align-middle">

                <thead class="table-light">
                <tr>

                    <th>#ID</th>
                    <th>Meeting</th>

                    <?php if ($currentUserRole !== 'student'): ?>

                        <th>Provider</th>
                        <th>Type</th>
                        <th>Access</th>

                    <?php endif; ?>

                    <th>Start Time</th>
                    <th>Duration</th>
                    <th>Status</th>

                    <?php if ($currentUserRole !== 'student'): ?>

                        <th>Attendance</th>

                    <?php endif; ?>

                    <th class="text-end">Actions</th>

                </tr>
                </thead>

                <tbody>

                <?php foreach ($meetings as $meeting): ?>
                    <tr>

                        <td>
                            <small class="text-muted">
                                #<?= $meeting['id'] ?>
                            </small>
                        </td>
                        <td>
                            <div class="fw-semibold">
                                <?= htmlspecialchars($meeting['title']) ?>
                            </div>
                        </td>

                        <?php if ($currentUserRole !== 'student'): ?>

                            <td><?= htmlspecialchars($meeting['provider']) ?></td>

                            <td><?= htmlspecialchars($meeting['type']) ?></td>

                            <td><?= htmlspecialchars($meeting['access']) ?></td>

                        <?php endif; ?>

                        <td class="text-nowrap">
                            <?= htmlspecialchars($meeting['start']) ?>
                        </td>

                        <td class="text-nowrap">
                            <?= isset($meeting['duration']) ? htmlspecialchars($meeting['duration']) : '-' ?>
                        </td>

                        <td>
                                <span class="badge bg-<?= isset($statusClasses[$meeting['status']]) ? $statusClasses[$meeting['status']] : 'secondary' ?>">
                                    <?= ucfirst(htmlspecialchars($meeting['status'])) ?>
                                </span>
                        </td>

                        <?php if ($currentUserRole !== 'student'): ?>

                            <td>
                                <?= number_format($meeting['attendees']) ?> Users
                            </td>

                        <?php endif; ?>

                        <td>
                            <div class="d-flex justify-content-end gap-2">

                                <button
                                        type="button"
                                        class="btn-sm forma-button forma-button-v1 btn-meeting-view"
                                        data-meeting='<?= htmlspecialchars(json_encode($meeting), ENT_QUOTES) ?>'
                                >
                                    View
                                </button>

                                <?php if ($meeting['status'] === 'Live'): ?>

                                    <a
                                            href="<?= !empty($meeting['join_url']) ? htmlspecialchars($meeting['join_url']) : '#' ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="btn-sm forma-button"
                                    >
                                        Join
                                    </a>

                                <?php endif; ?>

                                <?php if ($currentUserRole !== 'student'): ?>

                                    <a
                                            href="index.php?r=lms/tangerinelive/manage&id=<?= (int)$meeting['id'] ?>"
                                            class="btn-sm forma-button"
                                    >
                                        Manage
                                    </a>

                                <?php endif; ?>

                                <?php
                                // Check if user can delete: super admin or meeting creator, and status is scheduled or cancelled
                                $canDelete = false;
                                if ($isSuperAdmin || ($currentUserId > 0 && $currentUserId === (int)$meeting['creator_id'])) {
                                    $status = strtolower(trim((string)$meeting['status']));
                                    if (in_array($status, ['scheduled', 'cancelled'], true)) {
                                        $canDelete = true;
                                    }
                                }
                                ?>

                                <?php
                                // Check if user can edit: super admin or meeting creator, and status is scheduled
                                $canEdit = false;
                                if ($isSuperAdmin || ($currentUserId > 0 && $currentUserId === (int)$meeting['creator_id'])) {
                                    $status = strtolower(trim((string)$meeting['status']));
                                    if ($status === 'scheduled') {
                                        $canEdit = true;
                                    }
                                }
                                ?>

                                <?php if ($canEdit): ?>

                                    <a
                                            href="index.php?r=lms/tangerinelive/edit&id=<?= (int)$meeting['id'] ?>"
                                            class="btn-sm forma-button"
                                    >
                                        <i data-lucide="pencil"></i> Edit
                                    </a>

                                <?php endif; ?>

                                <?php if ($canDelete): ?>

                                    <a
                                            href="index.php?r=lms/tangerinelive/delete&id=<?= (int)$meeting['id'] ?>"
                                            class="btn-sm forma-button btn-danger"
                                            onclick="return confirm('Are you sure you want to delete this meeting?');"
                                    >
                                        <i data-lucide="trash-2"></i> Delete
                                    </a>

                                <?php endif; ?>

                            </div>
                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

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
                <span class="text-muted">Page <?= $currentPage ?> / <?= max(1, $totalPages) ?></span>
                <a href="index.php?<?= htmlspecialchars(http_build_query($nextParams)) ?>"
                   class="btn btn-light border <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">Next</a>
            </div>

        </div>

        <!-- Meeting details modal -->
        <div id="tangerine-meeting-modal" class="modal" tabindex="-1" role="dialog" style="display:none;">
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
                    html += '<p><strong>Status:</strong> ' + (meeting.status || '-') + '</p>';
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
            })();
        </script>

    </div>
</div>
