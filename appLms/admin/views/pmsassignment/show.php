<?php

// E-learning > PMS Assignments. Expects $rows, $total, $status, $search, $ministries (orgId => title), $show_ministry.
$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$date = function ($v) { return $v ? date('d M Y H:i', strtotime((string) $v)) : '-'; };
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

                <?php if ($total > count($rows)): ?>
                    <div class="alert alert-info">Showing the newest <?php echo count($rows); ?> of <?php echo (int) $total; ?> assignments. Use the filters to narrow the list.</div>
                <?php endif; ?>

                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Learner</th>
                                <th><?php echo $e(Lang::t('_COURSE', 'standard')); ?></th>
                                <?php if ($show_ministry): ?><th>Ministry</th><?php endif; ?>
                                <th>Assigned by</th>
                                <th>Assigned on</th>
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
                                    <?php if ($show_ministry): ?><td><?php echo $e($ministries[$row['id_org']] ?? $row['id_org']); ?></td><?php endif; ?>
                                    <td><?php echo $e($row['assigned_by_name'] ?: $row['assigned_by_email']); ?><br /><small class="text-muted"><?php echo $e($row['assigned_by_email']); ?></small></td>
                                    <td><?php echo $e($date($row['created_at'])); ?></td>
                                    <td><span class="badge bg-<?php echo $enrolled ? 'success' : 'warning'; ?>"><?php echo $enrolled ? 'Enrolled' : 'Pending'; ?></span></td>
                                    <td><?php echo $e($date($row['enrolled_at'])); ?></td>
                                    <td><?php echo (int) $row['email_sent'] ? $e(Lang::t('_YES', 'standard')) : $e(Lang::t('_NO', 'standard')); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
