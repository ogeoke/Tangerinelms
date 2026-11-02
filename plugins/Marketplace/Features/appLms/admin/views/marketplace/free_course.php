<?php
echo getContentHeader('Content Marketplace: ' . (string) $course['title'], [
    ['label' => 'Content Marketplace', 'url' => 'index.php?r=alms/marketplace/free'],
    ['label' => 'Free courses', 'url' => 'index.php?r=alms/marketplace/free'],
    ['label' => (string) $course['title']],
]);
$tab = 'free';
$e = static function ($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$size = (int) ($course['package_size'] ?? 0);
$sizeText = $size >= 1048576 ? round($size / 1048576, 1) . ' MB' : max(1, (int) round($size / 1024)) . ' KB';
$live = $order !== null && $order['status'] === 'live';
?>
<div id="marketplace" class="mp">
    <?php include __DIR__ . '/_tabs.php'; ?>
    <p><a href="index.php?r=alms/marketplace/free">&lsaquo; All free courses</a></p>

    <div class="mp-two">
        <div class="mp-panel">
            <?php if (!empty($course['has_image'])) { ?>
                <img class="mp-hero-img" src="index.php?r=alms/marketplace/freeImage&amp;id=<?php echo (int) $course['id']; ?>" alt="">
            <?php } ?>
            <h2><?php echo $e($course['title']); ?></h2>
            <?php echo \Plugin\Marketplace\Client\CourseMaker::html((string) ($course['description'] !== '' ? $course['description'] : $course['summary'])); ?>
        </div>
        <aside class="mp-panel">
            <ul class="mp-facts">
                <li><span>Price</span><strong>Free</strong></li>
                <?php if ((float) $course['hours'] > 0) { ?><li><span>Hours of training</span><strong><?php echo $e(rtrim(rtrim(number_format((float) $course['hours'], 1), '0'), '.')); ?></strong></li><?php } ?>
                <?php if ($course['category'] !== '') { ?><li><span>Category</span><strong><?php echo $e($course['category']); ?></strong></li><?php } ?>
                <?php if ($course['language'] !== '') { ?><li><span>Language</span><strong><?php echo $e($course['language']); ?></strong></li><?php } ?>
                <li><span>Version</span><strong><?php echo (int) $course['version']; ?></strong></li>
                <li><span>Package</span><strong>SCORM, <?php echo $e($sizeText); ?></strong></li>
            </ul>
            <?php if ($course['terms'] !== '') { ?><div class="mp-terms"><strong>Terms of use.</strong> <?php echo $e($course['terms']); ?></div><?php } ?>

            <?php if ($order !== null) { ?>
                <p><span class="mp-badge is-ok"><?php echo $live ? 'In your course catalogue' : 'Already added'; ?></span></p>
                <div class="mp-actions"><a class="forma-button forma-button-v1" href="index.php?r=alms/marketplace/orders">See my requests</a></div>
            <?php } else { ?>
                <form method="post" action="index.php?r=alms/marketplace/freeAdd" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Adding the course...';">
                    <input type="hidden" name="authentic_request" value="<?php echo $e(Util::getSignature()); ?>">
                    <input type="hidden" name="id" value="<?php echo (int) $course['id']; ?>">
                    <button type="submit" class="forma-button">Add to my LMS</button>
                    <p class="mp-note">The course is added to your LMS now. <?php echo \Plugin\Marketplace\Support\Settings::autoPublish() ? 'It appears in your course catalogue at once.' : 'It stays closed to learners until you open it.'; ?></p>
                </form>
            <?php } ?>
        </aside>
    </div>
</div>
