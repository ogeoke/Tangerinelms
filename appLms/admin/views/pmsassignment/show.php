<?php

// E-learning > PMS Assignments. Expects $rows (one page), $total, $page, $pages, $per_page, $status, $search, $ministries (orgId => title), $show_ministry.
$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$date = function ($v) { return $v ? date('d M Y H:i', strtotime((string) $v)) : '-'; };
$pageUrl = function ($n) use ($status, $search) {
    return 'index.php?' . http_build_query(array_filter(['r' => 'alms/pmsassignment/show', 'status' => $status, 'search' => $search], 'strlen') + ['page' => $n]);
};
$statuses = ['' => Lang::t('_ALL', 'standard'), PmsAssignment::PENDING => 'Pending', PmsAssignment::ENROLLED => 'Enrolled'];

echo getContentHeader('PMS Assignments', [['label' => 'E-learning'], ['label' => 'PMS Assignments']],
    'Courses assigned to staff by their supervisors from Gov PMS. A pending learner is enrolled at their first 1Gov sign-in.');
?>
<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-body">
                <form method="get" action="index.php" class="row g-2 align-items-end mb-3">
                    <input type="hidden" name="r" value="alms/pmsassignment/show" />
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="pms_status"><?php echo $e(Lang::t('_STATUS', 'standard')); ?></label>
                        <select class="form-select" id="pms_status" name="status">
                            <?php foreach ($statuses as $value => $label): ?>
                                <option value="<?php echo $e($value); ?>"<?php echo $value === $status ? ' selected' : ''; ?>><?php echo $e($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-5">
                        <label class="form-label" for="pms_search"><?php echo $e(Lang::t('_SEARCH', 'standard')); ?></label>
                        <input type="search" class="form-control" id="pms_search" name="search" maxlength="100" value="<?php echo $e($search); ?>" placeholder="Learner, supervisor or course" />
                    </div>
                    <div class="col-12 col-md-auto">
                        <button type="submit" class="forma-button w-100"><?php echo $e(Lang::t('_FILTER', 'standard')); ?></button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Learner</th>
                                <th><?php echo $e(Lang::t('_COURSE', 'standard')); ?></th>
                                <?php if ($show_ministry): ?><th>Ministry</th><?php endif; ?>
                                <th>Assigned by</th>
                                <th>Assigned on</th>
                                <th>Source</th>
                                <th>Due date</th>
                                <th><?php echo $e(Lang::t('_STATUS', 'standard')); ?></th>
                                <th>Enrolled on</th>
                                <th>Email sent</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($rows)): ?>
                                <tr><td colspan="<?php echo $show_ministry ? 8 : 7; ?>" class="text-center text-muted">No Gov PMS course assignment found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($rows as $row): ?>
                                <?php $enrolled = $row['status'] === PmsAssignment::ENROLLED; ?>
                                <tr>
                                    <td><?php echo $e($row['learner_name'] ?: $row['learner_email']); ?><br /><small class="text-muted"><?php echo $e($row['learner_email']); ?></small></td>
                                    <td>
                                        <?php if ($enrolled): ?>
                                            <a href="index.php?r=alms/subscription/show&amp;id_course=<?php echo (int) $row['id_course']; ?>"><?php echo $e($row['name']); ?></a>
                                        <?php else: ?>
                                            <?php echo $e($row['name']); ?>
                                        <?php endif; ?>
                                        <br /><small class="text-muted"><?php echo $e($row['code']); ?></small>
                                    </td>
                                    <?php if ($show_ministry): ?><td><?php echo $e($ministries[$row['id_org']] ?? 'Unknown ministry (ID ' . (int) $row['id_org'] . ')'); ?></td><?php endif; ?>
                                    <td><?php echo $e($row['assigned_by_name'] ?: $row['assigned_by_email']); ?><br /><small class="text-muted"><?php echo $e($row['assigned_by_email']); ?></small></td>
                                    <td><?php echo $e($date($row['created_at'])); ?></td>
                                    <td><?php echo $e($row['source'] ?: '-'); ?><?php if ($row['competency']): ?><br /><small class="text-muted"><?php echo $e($row['competency']); ?></small><?php endif; ?></td>
                                    <td><?php echo $row['due_date'] ? $e(date('d M Y', strtotime((string) $row['due_date']))) : '-'; ?></td>
                                    <td><span class="badge bg-<?php echo $enrolled ? 'success' : 'warning'; ?>"><?php echo $enrolled ? 'Enrolled' : 'Pending'; ?></span></td>
                                    <td><?php echo $e($date($row['enrolled_at'])); ?></td>
                                    <td><?php echo (int) $row['email_sent'] ? $e(Lang::t('_YES', 'standard')) : $e(Lang::t('_NO', 'standard')); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total > 0): ?>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                        <div class="text-muted">Showing <?php echo ($page - 1) * $per_page + 1; ?> to <?php echo ($page - 1) * $per_page + count($rows); ?> of <?php echo (int) $total; ?> assignments</div>
                        <?php if ($pages > 1): $first = max(1, $page - 2); $last = min($pages, $page + 2); ?>
                            <nav aria-label="PMS Assignments pages">
                                <ul class="pagination mb-0">
                                    <li class="page-item<?php echo $page <= 1 ? ' disabled' : ''; ?>"><a class="page-link" href="<?php echo $e($pageUrl(max(1, $page - 1))); ?>">Previous</a></li>
                                    <?php if ($first > 1): ?>
                                        <li class="page-item"><a class="page-link" href="<?php echo $e($pageUrl(1)); ?>">1</a></li>
                                        <?php if ($first > 2): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                                    <?php endif; ?>
                                    <?php for ($n = $first; $n <= $last; $n++): ?>
                                        <li class="page-item<?php echo $n === $page ? ' active' : ''; ?>"><a class="page-link" href="<?php echo $e($pageUrl($n)); ?>"<?php echo $n === $page ? ' aria-current="page"' : ''; ?>><?php echo $n; ?></a></li>
                                    <?php endfor; ?>
                                    <?php if ($last < $pages): ?>
                                        <?php if ($last < $pages - 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                                        <li class="page-item"><a class="page-link" href="<?php echo $e($pageUrl($pages)); ?>"><?php echo $pages; ?></a></li>
                                    <?php endif; ?>
                                    <li class="page-item<?php echo $page >= $pages ? ' disabled' : ''; ?>"><a class="page-link" href="<?php echo $e($pageUrl(min($pages, $page + 1))); ?>">Next</a></li>
                                </ul>
                            </nav>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
