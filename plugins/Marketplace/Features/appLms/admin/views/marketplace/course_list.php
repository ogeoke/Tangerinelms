<div id="marketplace">
  <?php $tab = 'partner'; include __DIR__ . '/_tabs.php'; ?>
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
          <div class="search-bx mx-5">
							<div class="input-group">
							  <input type="search" id="filter_text" name="filter_text" class="form-control" placeholder="Search for a course" aria-label="Search" aria-describedby="button-addon2" value="<?php echo $filter_text ?? ''; ?>">
							  <div class="input-group-append">
								<button class="btn" type="button" id="filter_set" name="filter_set"><i class="ti-search"></i></button>
							  </div>
							</div>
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
