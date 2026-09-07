<?php include __DIR__ . "/partials/_view.php";
$cardTypeLabels = ['product' => 'Product', 'policy' => 'Policy', 'sop' => 'SOP', 'faq' => 'FAQ', 'general' => 'General'];
$cardTypeIcons = ['product' => 'fa-cubes', 'policy' => 'fa-file-alt', 'sop' => 'fa-clipboard-list', 'faq' => 'fa-question-circle', 'general' => 'fa-file']; ?>
<?php foreach (($items ?? []) as $cardItem) : ?>
    <article class="kr-knowledge-card<?= !empty($cardItem['is_featured']) ? ' is-featured' : '' ?>"><a
            class="kr-knowledge-card__main" href="<?= $krEscape(($itemUrl ?? '') . (int)$cardItem['id']) ?>"
            aria-label="View <?= $krEscape($cardItem['title'] ?? '') ?>"><span class="kr-knowledge-card__icon"><i
                    class="fas <?= $krEscape($cardTypeIcons[$cardItem['type']] ?? 'fa-file') ?>"></i></span><span
                class="kr-knowledge-card__body"><span
                    class="kr-knowledge-card__eyebrow"><?php if (!empty($cardItem['is_featured'])) :
                        ?><i
                        class="fas fa-star"></i> Featured •
                                                       <?php endif; ?><?= $krEscape($cardTypeLabels[$cardItem['type']] ?? ($cardItem['type'] ?? '')) ?><?php if (!empty($cardItem['category_name'])) :
                                                            ?> • <?= $krEscape($cardItem['category_name']) ?><?php
                                                       endif; ?></span><strong
                    class="kr-knowledge-card__title"><?= $krEscape($cardItem['title'] ?? '') ?></strong><?php if (!empty($cardItem['summary'])) : ?>
                <span class="kr-knowledge-card__summary"><?= $krEscape($cardItem['summary']) ?></span><?php
                                                     endif; ?></span></a><?php if (!empty($cardItem['updated_at'])) : ?>
        <div class="kr-knowledge-card__updated">
        Updated <?= $krEscape($krDate($cardItem['updated_at'])) ?></div><?php
                                                     endif; ?>
    <footer class="kr-knowledge-card__footer"><?php if (!empty($cardItem['tags'])) :
        ?><span
                class="kr-knowledge-card__tags"><?php foreach (array_slice($cardItem['tags'], 0, 4) as $cardTag) :
                    ?><a
            href="index.php?r=lms/knowledgerepo/tag&amp;id=<?= (int)$cardTag['id'] ?>"><?= $krEscape($cardTag['name'] ?? '') ?></a><?php
                                                endforeach; ?>
            </span>
                                              <?php else :
                                                    ?><span></span><?php
                                              endif; ?><a class="kr-knowledge-card__view"
                                                                href="<?= $krEscape(($itemUrl ?? '') . (int)$cardItem['id']) ?>">View
            <i class="fas fa-arrow-right"></i></a></footer></article>
<?php endforeach; ?>
