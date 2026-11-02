<?php
echo getContentHeader('Content Marketplace', [['label' => 'Content Marketplace'], ['label' => 'Free courses']]);
$tab = 'free';
$e = static function ($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$pages = (int) ceil($total / max(1, $perPage));
$pageUrl = static function (int $n) use ($q, $category): string {
    return 'index.php?r=alms/marketplace/free&page=' . $n . '&q=' . urlencode($q) . '&category=' . urlencode($category);
};
?>
<div id="marketplace" class="mp">
    <?php include __DIR__ . '/_tabs.php'; ?>

    <?php if (!$configured) { ?>
        <div class="mp-panel mp-empty">
            <h3>The free course library is not set up on this site yet</h3>
            <p>Ask your Tangerine365 contact for the library address and your site key, and add them to <code>config.php</code>
                (<code>marketplace_free_endpoint</code>, <code>marketplace_free_siteID</code>, <code>marketplace_free_siteKey</code>).</p>
        </div>
    <?php } else { ?>
        <p class="mp-note">Courses that cost nothing. One click adds a course to your LMS, ready for your learners.</p>
        <form method="get" action="index.php" class="mp-search">
            <input type="hidden" name="r" value="alms/marketplace/free">
            <?php if ($category !== '') { ?><input type="hidden" name="category" value="<?php echo $e($category); ?>"><?php } ?>
            <input type="search" name="q" class="form-control" value="<?php echo $e($q); ?>" placeholder="Search free courses..." aria-label="Search free courses">
            <button type="submit" class="forma-button">Search</button>
        </form>
        <?php if ($categories) { ?>
            <div class="mp-chips" aria-label="Categories">
                <a class="mp-chip <?php echo $category === '' ? 'is-active' : ''; ?>" href="index.php?r=alms/marketplace/free&amp;q=<?php echo urlencode($q); ?>">All</a>
                <?php foreach ($categories as $c) { ?>
                    <a class="mp-chip <?php echo $category === $c ? 'is-active' : ''; ?>" href="index.php?r=alms/marketplace/free&amp;category=<?php echo urlencode($c); ?>&amp;q=<?php echo urlencode($q); ?>"><?php echo $e($c); ?></a>
                <?php } ?>
            </div>
        <?php } ?>

        <?php if ($error !== null) { ?>
            <div class="mp-panel mp-empty"><h3>The library cannot be shown now</h3><p><?php echo $e($error); ?></p></div>
        <?php } elseif (!$courses) { ?>
            <div class="mp-panel mp-empty"><h3>No free course found</h3><p>Try another word, or look at all categories.</p></div>
        <?php } else { ?>
            <div class="mp-grid">
                <?php foreach ($courses as $c) {
                    $state = $added[(int) $c['id']] ?? null; ?>
                    <article class="mp-card">
                        <div class="mp-card__img">
                            <?php if (!empty($c['has_image'])) { ?>
                                <img src="index.php?r=alms/marketplace/freeImage&amp;id=<?php echo (int) $c['id']; ?>" alt="" loading="lazy">
                            <?php } else { ?>
                                <i data-lucide="graduation-cap" style="width:42px;height:42px"></i>
                            <?php } ?>
                        </div>
                        <div class="mp-card__body">
                            <h3 class="mp-card__title"><?php echo $e($c['title']); ?></h3>
                            <p class="mp-card__text"><?php echo $e($c['summary']); ?></p>
                            <div class="mp-card__meta">
                                <?php if ((float) $c['hours'] > 0) { ?><span class="mp-badge"><?php echo $e(rtrim(rtrim(number_format((float) $c['hours'], 1), '0'), '.')); ?> h</span><?php } ?>
                                <?php if ($c['category'] !== '') { ?><span class="mp-badge"><?php echo $e($c['category']); ?></span><?php } ?>
                                <span class="mp-badge is-ok">Free</span>
                                <?php if ($state !== null) { ?><span class="mp-badge is-warn"><?php echo $state === 'live' ? 'In your catalogue' : 'Added'; ?></span><?php } ?>
                            </div>
                            <a class="forma-button" href="index.php?r=alms/marketplace/freeCourse&amp;id=<?php echo (int) $c['id']; ?>">View course</a>
                        </div>
                    </article>
                <?php } ?>
            </div>
            <?php if ($pages > 1) { ?>
                <nav class="mp-paging" aria-label="Pages">
                    <?php if ($page > 1) { ?><a href="<?php echo $pageUrl($page - 1); ?>">&lsaquo; Previous</a><?php } ?>
                    <span>Page <?php echo (int) $page; ?> of <?php echo $pages; ?> (<?php echo (int) $total; ?> courses)</span>
                    <?php if ($page < $pages) { ?><a href="<?php echo $pageUrl($page + 1); ?>">Next &rsaquo;</a><?php } ?>
                </nav>
            <?php } ?>
        <?php } ?>
    <?php } ?>
</div>
