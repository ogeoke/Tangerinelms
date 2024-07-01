<div id="marketplace">
  <div class="marketplace-nav">
    <a href="index.php?r=alms/marketplace/<?php echo !is_null($parentName) ? "showSubCategories&path=" . $parentPath : "show" ?>" class="forma-button forma-button-v1" data-hover-effect="none" style="border-radius: 20px;">&#x21fd; <?php echo (!is_null($parentName) ? $parentName : $categoryName) ?></a>
  </div>

  <?php echo getTitleArea($categoryName); ?>

  <div class="marketplace-content">

    <!-- APP TABLE -->
    <script type="text/javascript">
      CourseListManagement.init({
        filterText: "<?php echo $filter_text ?? ''; ?>",
        langs: {
          _AREYOUSURE: "<?php echo Lang::t('_AREYOUSURE', 'standard'); ?>",
          _CONFIRM: "<?php echo Lang::t('_CONFIRM', 'admin_directory'); ?>",
          _LINK_NOT_CONFIRMED: "<?php echo Lang::t('_LINK_NOT_CONFIRMED', 'admin_directory'); ?>",
          _LINK_CONFIRMED: "<?php echo Lang::t('_LINK_CONFIRMED', 'admin_directory'); ?>",
          _DEL: "><?php echo Lang::t('_DEL', 'standard'); ?>",
          _DETAILS: "<?php echo Lang::t('_DETAILS', 'standard'); ?>",
          _EMPTY_SELECTION: "<?php echo Lang::t('_EMPTY_SELECTION', 'admin_directory'); ?>",
          _USERS: "<?php echo Lang::t('_USERS', 'standard'); ?>"
        },
        link: 'alms/marketplace',
        parentName: "<?php echo $categoryName ?>",
        parentPath: "<?php echo $categoryPath ?>",
        topParentName: "<?php echo (strlen($parentName) > 0 ? $parentName : $categoryName) ?>",
        topParentPath: "<?php echo (strlen($parentPath) > 0 ? $parentPath : $categoryPath) ?>",
      });
    </script>

    <div class="std_block">
      <div class="quick_search_form">
        <div>
          <div class="simple_search_box" id="marketplace_courselist_simple_filter_options">
            <?php
            echo Form::getInputTextfield('search_t', 'filter_text', 'filter_text', $filter_text ?? '', '', 255, 'placeholder="Search for a course"');
            echo Form::getButton('filter_set', 'filter_set', Lang::t('_SEARCH', 'standard'), 'search_b');
            echo Form::getButton('filter_reset', 'filter_reset', Lang::t('_RESET', 'standard'), 'reset_b');
            ?>
          </div>
        </div>
      </div>

      <?php
      $params = [
        'id' => 'marketplace_courselist',
        'ajaxUrl' => 'index.php?r=alms/marketplace/getCourseList&path=' . $courseListPath,
        'rowsPerPage' => FormaLms\lib\Get::sett('visuItem', 25),
        'startIndex' => 0,
        'results' => FormaLms\lib\Get::sett('visuItem', 25),
        'sort' => 'courseid',
        'dir' => 'desc',
        'columns' => [
          ['key' => 'courseid', 'label' => 'Course ID', 'sortable' => false, 'formatter' => 'CourseListManagement.labelFormatter'],
          ['key' => 'title', 'label' => 'Course Title', 'sortable' => false, 'formatter' => 'CourseListManagement.linkFormatter'],
          ['key' => 'enrolment_duration', 'label' => 'Licensed Duration', 'sortable' => false, 'formatter' => 'CourseListManagement.labelFormatter'],
          ['key' => 'training_time', 'label' => 'Training Time', 'sortable' => false, 'formatter' => 'CourseListManagement.labelFormatter'],
        ],
        'fields' => ['courseid', 'courseid', 'title', 'enrolment_duration', 'training_time'],
        'generateRequest' => 'CourseListManagement.requestBuilder',
        'rel_actions' => [],
        'stdSelection' => false,
        'selectAllAdditionalFilter' => 'CourseListManagement.selectAllAdditionalFilter()',
        'events' => [
          'initEvent' => 'CourseListManagement.initEvent',
          'beforeRenderEvent' => 'CourseListManagement.beforeRenderEvent',
          'postRenderEvent' => 'CourseListManagement.postRenderEvent',
        ],
      ];

      $this->widget('table', $params);
      ?>
    </div>
  </div>
