<?php
if (use1GovBranding()) {
    // 1Gov news article: the same news (getNews checks the audience) and the same "latest news" list as below
    $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);
    $title = strip_tags((string) $news['title']);
    $currentId = (int) Tangerine365\lib\Get::req('newsid', DOTY_INT, 0);
    echo getContentHeader($title, [['label' => 'News', 'url' => 'index.php?r=lms/news/all'], ['label' => mb_strimwidth($title, 0, 60, '…')]],
        ($news['date'] ?? '') !== '' ? 'Published ' . $news['date'] : null,
        [['label' => 'All news', 'class' => 'btn btn-default', 'url' => 'index.php?r=lms/news/all', 'icon' => '<i data-lucide="newspaper" aria-hidden="true"></i>']]);
    echo '<input type="hidden" id="tenants_authentic_request" value="' . \Util::getSignature() . '" />';
    $more = '';
    foreach ($allnews as $item) {
        $isCurrent = (int) $item['idNews'] === $currentId;
        $more .= '<li class="og-news__side-item' . ($isCurrent ? ' is-current' : '') . '">'
            . '<a href="' . $e($item['url']) . '"' . ($isCurrent ? ' aria-current="page"' : '') . '>' . $e(strip_tags((string) $item['title'])) . '</a>'
            . '<span>' . $e($item['date']) . ((int) $item['important'] === 1 ? ' · Important' : '') . '</span></li>';
    }
    echo '<div class="std_block og-news og-news--article">'
        . '<article class="og-panel og-news__article">'
        . ((int) $news['important'] === 1 ? '<p class="og-news__flag"><span class="og-badge og-badge--warning"><i data-lucide="circle-alert" aria-hidden="true"></i> Important</span></p>' : '')
        . '<div class="og-news__body">' . $news['long_desc'] . '</div>'
        . '</article>'
        . ($more !== '' ? '<aside class="og-panel og-news__side" aria-labelledby="og-news-latest"><header class="og-panel__head"><div><h2 class="og-panel__title" id="og-news-latest">Latest news</h2></div>'
            . '<a class="og-link" href="index.php?r=lms/news/all">View all</a></header><ul class="og-news__side-list">' . $more . '</ul></aside>' : '')
        . '</div>';

    return;
}
?>
<div class="content-header">
    <input type="hidden" id="tenants_authentic_request" value="<?php echo \Util::getSignature(); ?>" />
</div>
<div class="row">
    <div class="col-xl-8 col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold"><?php echo $news['title']; ?></h3>
                        </h6>
                    </div>
                    <div class="col-auto">
                        <a href="index.php?r=lms/dashboard/show" class="forma-button">
                            <i data-lucide="circle-arrow-left"></i> Back
                        </a>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <?php echo $news['long_desc']; ?>
            </div>

        </div>

    </div>
    <div class="col-lg-4 col-12">
        <div class="box no-shadow">
            <div class="box-body">
                <div class="box no-shadow mb-0">
                    <div class="box-header no-border">
                        <h4 class="box-title">All News</h4>
                        <div class="box-controls pull-right d-md-flex d-none">
                            <a href="index.php?r=lms/news/all">View All</a>
                        </div>
                    </div>
                </div>
                <div>
                        <?php
                            foreach ($allnews as $newsData) {
                                $newsTitle = Util::cut($newsData['title']);
                                $importantIcon = ($newsData['important'] == 1) ? '<i data-lucide="circle-alert" style="color: red; margin-left: 5px" title="Important" alt="Important"></i>' : '';
                                echo <<<HTML
                                <div class="box mb-10">
                                    <div class="box-body py-2">
                                        <div class="d-flex align-items-center justify-content-between">
                                            <div class="d-flex align-items-center">
                                                <div class="d-flex flex-column fw-500">
                                                    <a href="{$newsData['url']}" class="text-dark hover-primary mb-1 fs-16">{$newsTitle} {$importantIcon}</a>
                                                    <small class="text-fade">{$newsData['date']}</small>
                                                </div>
                                            </div>
                                            <a href="{$newsData['url']}">
                                                <span class="icon-Arrow-right fs-24"><span class="path1"></span><span class="path2"></span></span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                HTML;
                            }
                        ?>
                </div>
            </div>
        </div>
    </div>
</div>
