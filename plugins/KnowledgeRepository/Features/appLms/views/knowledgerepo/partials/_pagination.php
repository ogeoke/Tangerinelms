<?php include __DIR__ . "/_view.php"; ?>
<footer class="knr-table-footer">
    <span>Showing <?= (int)($from ?? 0) ?> to <?= (int)($to ?? 0) ?> of <?= (int)($total ?? 0) ?> <?= $krEscape($itemLabel ?? '') ?></span>
    <nav class="knr-pagination" aria-label="<?= $krEscape(ucfirst((string)($itemLabel ?? ''))) ?> pages">
        <?php if (!empty($pagination['previousUrl'])) :
            ?><a class="knr-pagination__item"
                                                            href="<?= $krEscape($pagination['previousUrl']) ?>"
                                                            aria-label="Previous page"><i data-lucide="chevron-left"
                                                                                          aria-hidden="true"></i>
            </a>
        <?php else :
            ?><span class="knr-pagination__item knr-pagination__item--disabled"
                                    aria-label="Previous page" aria-disabled="true"><i data-lucide="chevron-left"
                                                                                       aria-hidden="true"></i></span>
        <?php endif; ?>
        <?php foreach (($pagination['items'] ?? []) as $paginationItem) :
            ?><?php if (isset($paginationItem['ellipsis'])) : ?>
            <span class="knr-pagination__ellipsis"
                  aria-hidden="true">&hellip;</span>
            <?php elseif (!empty($paginationItem['active'])) :
                ?><span
                class="knr-pagination__item knr-pagination__item--active"
                aria-current="page"><?= (int)$paginationItem['page'] ?></span><?php
            else :
                ?><a
            class="knr-pagination__item" href="<?= $krEscape($paginationItem['url'] ?? '') ?>"
            aria-label="Page <?= (int)$paginationItem['page'] ?>"><?= (int)$paginationItem['page'] ?></a><?php
            endif; ?><?php
        endforeach; ?>
        <?php if (!empty($pagination['nextUrl'])) :
            ?><a class="knr-pagination__item"
                                                        href="<?= $krEscape($pagination['nextUrl']) ?>"
                                                        aria-label="Next page"><i data-lucide="chevron-right"
                                                                                  aria-hidden="true"></i>
            </a>
        <?php else :
            ?><span class="knr-pagination__item knr-pagination__item--disabled" aria-label="Next page"
                                    aria-disabled="true"><i data-lucide="chevron-right"
                                                            aria-hidden="true"></i></span>
        <?php endif; ?>
    </nav>
</footer>
