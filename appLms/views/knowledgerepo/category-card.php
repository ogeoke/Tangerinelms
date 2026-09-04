<?php
include __DIR__ . "/partials/_view.php";
$categoryName = strtolower((string)($category['name'] ?? ''));
$categoryIcon = 'fa-book';
if (str_contains($categoryName, 'human') || str_contains($categoryName, 'employee')) {
    $categoryIcon = 'fa-users';
} elseif (str_contains($categoryName, 'information') || str_contains($categoryName, 'technology') || str_contains($categoryName, 'application')) {
    $categoryIcon = 'fa-desktop';
} elseif (str_contains($categoryName, 'product') || str_contains($categoryName, 'service')) {
    $categoryIcon = 'fa-cube';
} elseif (str_contains($categoryName, 'operation')) {
    $categoryIcon = 'fa-cog';
} elseif (str_contains($categoryName, 'finance')) {
    $categoryIcon = 'fa-dollar-sign';
} elseif (str_contains($categoryName, 'compliance') || str_contains($categoryName, 'security')) {
    $categoryIcon = 'fa-shield-alt';
} elseif (str_contains($categoryName, 'health') || str_contains($categoryName, 'safety')) {
    $categoryIcon = 'fa-heartbeat';
} elseif (str_contains($categoryName, 'customer') || str_contains($categoryName, 'support')) {
    $categoryIcon = 'fa-headset';
}
?>
<a class="kr-user-category-card"
   href="index.php?r=lms/knowledgerepo/category&amp;id=<?= (int)($category['id'] ?? 0) ?>"><span
            class="kr-user-category-card__icon"><i class="fas <?= $krEscape($categoryIcon) ?>"></i></span><span
            class="kr-user-category-card__copy"><strong><?= $krEscape($category['name'] ?? '') ?></strong><?php if (!empty($showDescription) && !empty($category['description'])) : ?>
            <small><?= $krEscape($category['description']) ?></small><?php
                                                        endif; ?><span><?= (int)($category['count'] ?? 0) ?> knowledge <?= (int)($category['count'] ?? 0) === 1 ? 'item' : 'items' ?></span></span><i
            class="fas fa-arrow-right" aria-hidden="true"></i></a>
