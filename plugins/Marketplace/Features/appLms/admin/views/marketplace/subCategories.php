<div id="marketplace">
  <?php $tab = 'partner'; include __DIR__ . '/_tabs.php'; ?>
  <div class="marketplace-nav">
    <a href="index.php?r=alms/marketplace/show" class="forma-button forma-button-v1" data-hover-effect="none" style="border-radius: 20px;">&#x21fd; Marketplace</a>
  </div>

  <?php echo getTitleArea($item->Name); ?>

  <div class="marketplace-categories marketplace-content">
    <?php
    foreach ($item->SubCategories as $category) {
      $hasSubCategory = (is_array($category->SubCategories) && !empty($category->SubCategories)) ? true : false;
      $box = '<a href="index.php?r=alms/marketplace/showCourseList' . '&path=' . $category->Path[count($category->Path) - 1] . ' &parentName=' . $item->Name . ' &parentPath=' . $item->Path[0] . '">';
      $box .= '<div class="marketplace-category_box">';
      $box .= '<img src="' . $category->Image . '" alt="' . $category->Name . '"/>';
      $box .= "<p>$category->Name<p/>";
      $box .= '</div>';
      $box .= '</a>';
      echo $box;
    }
    ?>
  </div>
</div>