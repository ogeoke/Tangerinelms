<?php

/*
 * FORMA - The E-Learning Suite
 *
 * Copyright (c) 2013-2023 (Forma)
 * https://www.formalms.org
 * License https://www.gnu.org/licenses/old-licenses/gpl-2.0.txt
 */

// The filter bar. Expects $route (e.g. alms/analytics/engagement), $filter, $departments and optionally
// $periods (the period select), $course_options (the course select).
$esc = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$id = 'analytics_' . preg_replace('/[^a-z]/', '', $route);
?>
<form method="get" action="index.php" class="row g-2 align-items-end mb-3">
    <input type="hidden" name="r" value="<?php echo $esc($route); ?>" />
    <?php if (!empty($periods)): ?>
        <div class="col-12 col-md-3">
            <label class="form-label" for="<?php echo $id; ?>_days"><?php echo $esc(Lang::t('_ANALYTICS_PERIOD', 'report', [], false, 'Period')); ?></label>
            <select class="form-select" id="<?php echo $id; ?>_days" name="days">
                <?php foreach ($periods as $days => $label): ?>
                    <option value="<?php echo (int) $days; ?>"<?php echo $days == $filter['days'] ? ' selected' : ''; ?>><?php echo $esc($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <div class="col-12 col-md-3">
        <label class="form-label" for="<?php echo $id; ?>_org"><?php echo $esc(Lang::t('_COMPLIANCE_DEPARTMENT', 'report', [], false, 'Department')); ?></label>
        <select class="form-select" id="<?php echo $id; ?>_org" name="idOrg">
            <option value="0"><?php echo $esc(Lang::t('_ALL', 'standard')); ?></option>
            <?php foreach ($departments as $idOrg => $name): ?>
                <option value="<?php echo (int) $idOrg; ?>"<?php echo $idOrg == $filter['idOrg'] ? ' selected' : ''; ?>><?php echo $esc($name); ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php if (!empty($course_options)): ?>
        <div class="col-12 col-md-3">
            <label class="form-label" for="<?php echo $id; ?>_course"><?php echo $esc(Lang::t('_COURSE', 'standard')); ?></label>
            <select class="form-select" id="<?php echo $id; ?>_course" name="idCourse">
                <option value="0"><?php echo $esc(Lang::t('_ALL', 'standard')); ?></option>
                <?php foreach ($course_options as $idCourse => $name): ?>
                    <option value="<?php echo (int) $idCourse; ?>"<?php echo $idCourse == $filter['idCourse'] ? ' selected' : ''; ?>><?php echo $esc($name); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php endif; ?>
    <div class="col-12 col-md-auto">
        <button type="submit" class="forma-button w-100"><?php echo $esc(Lang::t('_FILTER', 'standard')); ?></button>
    </div>
</form>
