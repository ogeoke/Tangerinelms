<div id="marketplace">
  <?php $tab = 'partner'; include __DIR__ . '/_tabs.php'; ?>

  <?php echo getTitleArea("Content Marketplace"); ?>

  <div class="marketplace-categories marketplace-content">
    <?php
    foreach ($categories as $category) {
      $hasSubCategory = (is_array($category->SubCategories) && !empty($category->SubCategories)) ? true : false;
      $box = '<a href="index.php?r=alms/marketplace/' . ($hasSubCategory ? 'showSubCategories' : 'showCourseList') . '&path=' . $category->Path[0] . '">';
      $box .= '<div class="marketplace-category_box">';
      $box .= '<img width="80px" src="' . $category->Image . '" alt="' . $category->Name . '"/>';
      $box .= "<p>$category->Name<p/>";
      $box .= '</div>';
      $box .= '</a>';
      echo $box;
    }
    ?>
  </div>
</div>