<?php
$e = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$coursePage = Tangerine365\lib\Get::rel_path('lms') . '/index.php?modname=course&amp;op=aula&amp;idCourse=';
?>
<section class="card mb-3" aria-labelledby="ecms-recommended-title">
  <div class="card-body">
    <h2 class="h5 card-title" id="ecms-recommended-title"><?php echo Lang::t('_ECMS_RECOMMENDED_COURSES', 'course'); ?></h2>
    <ul class="list-unstyled mb-0">
      <?php foreach ($recommendations as $item) { ?>
        <li class="d-flex justify-content-between align-items-start gap-3 py-2">
          <div>
            <strong><?php echo $e($item['name']); ?></strong>
            <div class="text-muted small"><?php echo Lang::t('_ECMS_RECOMMENDED_BY', 'course'); ?>: <?php echo $e($item['recommended_by']); ?></div>
            <?php if ((string) $item['recommendation_reason'] !== '') { ?>
              <p class="mb-0 mt-1"><?php echo nl2br($e($item['recommendation_reason'])); ?></p>
            <?php } ?>
          </div>
          <a class="btn btn-primary btn-sm flex-shrink-0" href="<?php echo $coursePage . (int) $item['id_course']; ?>"><?php echo Lang::t('_ECMS_START_COURSE', 'course'); ?></a>
        </li>
      <?php } ?>
    </ul>
  </div>
</section>
