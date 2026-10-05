<?php
// Shared by import_csv_step_1 (form) and import_csv_step_2 (results).
$e = static function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$_subs_url = '&id_course=' . (int) $id_course . ($id_edition ? '&id_edition=' . (int) $id_edition : '') . ($id_date ? '&id_date=' . (int) $id_date : '');
$import_url = 'index.php?r=' . $this->link . '/import_csv&id_course=' . (int) $id_course . '&id_edition=' . (int) $id_edition . '&id_date=' . (int) $id_date;

$crumbs = [['label' => Lang::t('_COURSE', 'course'), 'url' => 'index.php?r=' . $this->link_course . '/show']];
if ($id_date) {
    $crumbs[] = ['label' => Lang::t('_CLASSROOM', 'course'), 'url' => 'index.php?r=' . $this->link_classroom . '/classroom&id_course=' . (int) $id_course];
} elseif ($id_edition) {
    $crumbs[] = ['label' => Lang::t('_EDITIONS', 'course'), 'url' => 'index.php?r=' . $this->link_edition . '/show&id_course=' . (int) $id_course];
}
$crumbs[] = ['label' => Lang::t('_SUBSCRIBE', 'subscribe'), 'url' => 'index.php?r=' . $this->link . '/show' . $_subs_url];
$crumbs[] = ['label' => $course_name, 'url' => 'index.php?r=' . $this->link . '/show' . $_subs_url];

$course_card = static function () use ($e, $course_details) {
    $active_status = in_array($course_details['status_key'], [CST_AVAILABLE, CST_EFFECTIVE], true); ?>
      <section class="csi-card" aria-labelledby="csi-course">
        <h2 class="csi-side-title csi-side-title--info" id="csi-course"><span class="csi-side-icon"><i data-lucide="book-open" aria-hidden="true"></i></span>Course Details</h2>
        <div class="csi-course">
          <?php if ($course_details['image']) { ?>
            <img class="csi-course-img" src="<?= $e($course_details['image']); ?>" alt="">
          <?php } ?>
          <div>
            <p class="csi-course-name"><?= $e($course_details['name']); ?></p>
            <?php if ($course_details['code'] !== '') { ?>
              <p class="csi-muted">Course Code: <?= $e($course_details['code']); ?></p>
            <?php } ?>
          </div>
        </div>
        <dl class="csi-dl">
          <?php if ($course_details['category'] !== '') { ?>
            <dt><i data-lucide="folder" aria-hidden="true"></i> Category</dt><dd><?= $e($course_details['category']); ?></dd>
          <?php } ?>
          <?php if ($course_details['type'] !== '') { ?>
            <dt><i data-lucide="monitor" aria-hidden="true"></i> Type</dt><dd><?= $e($course_details['type']); ?></dd>
          <?php } ?>
          <?php if ($course_details['status'] !== '') { ?>
            <dt><i data-lucide="activity" aria-hidden="true"></i> Status</dt>
            <dd><span class="csi-badge<?= $active_status ? ' csi-badge--ok' : ''; ?>"><?= $e($course_details['status']); ?></span></dd>
          <?php } ?>
        </dl>
      </section>
<?php
};
