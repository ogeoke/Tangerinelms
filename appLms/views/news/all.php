<?php
if (use1GovBranding()) {
    // 1Gov news list: the same items (getAllNews: language, audience and "important first" ordering), as article
    // cards with a search box and an "Important" filter over the loaded items; no backend search exists.
    $e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8', false);
    $n = count($allNews ?? []);
    echo getContentHeader('News', [['label' => 'News']], 'Updates and announcements for everyone in your organisation.');
    echo '<input type="hidden" id="tenants_authentic_request" value="' . \Util::getSignature() . '" />';
    echo '<div class="std_block og-news">';
    if ($n === 0) {
        echo '<div class="og-empty"><span class="og-empty__icon"><i data-lucide="newspaper" aria-hidden="true"></i></span>'
            . '<p class="og-empty__title">No news yet</p><p class="og-empty__text">News published for you will appear here.</p>'
            . '<a class="btn btn-default" href="index.php?r=lms/dashboard/show">Back to Overview</a></div>';
    } else {
        $hasImportant = (bool) array_filter($allNews, static fn ($x) => (int) $x['important'] === 1);
        echo '<div class="og-panel og-news__toolbar">'
            . '<div class="og-input-icon og-news__search"><i data-lucide="search" aria-hidden="true"></i>'
            . '<input class="form-control" type="search" id="og_news_search" placeholder="Search news" aria-label="Search news by title or summary"></div>'
            . ($hasImportant ? '<label class="og-news__toggle"><input type="checkbox" id="og_news_important"> <span>Important only</span></label>' : '')
            . '<span class="og-news__count" id="og_news_count" aria-live="polite">' . $n . ' ' . ($n === 1 ? 'article' : 'articles') . '</span>'
            . '</div><ul class="og-news__list" id="og_news_list">';
        foreach ($allNews as $item) {
            $summary = trim(html_entity_decode(strip_tags((string) $item['shortDescriptions']), ENT_QUOTES, 'UTF-8'));
            $important = (int) $item['important'] === 1;
            echo '<li class="og-news__item' . ($important ? ' is-important' : '') . '" data-important="' . ($important ? 1 : 0) . '" data-text="' . $e(mb_strtolower(strip_tags((string) $item['title']) . ' ' . $summary)) . '">'
                . '<article><header class="og-news__head">'
                . '<h2 class="og-news__title"><a href="' . $e($item['url']) . '">' . $e(strip_tags((string) $item['title'])) . '</a></h2>'
                . ($important ? '<span class="og-badge og-badge--warning"><i data-lucide="circle-alert" aria-hidden="true"></i> Important</span>' : '')
                . '</header>'
                . ($item['date'] !== '' ? '<p class="og-news__date"><i data-lucide="calendar" aria-hidden="true"></i> <time>' . $e($item['date']) . '</time></p>' : '')
                . ($summary !== '' ? '<p class="og-news__summary">' . $e(mb_strimwidth($summary, 0, 280, '…')) . '</p>' : '')
                . '<a class="og-link og-news__more" href="' . $e($item['url']) . '">Read more <i data-lucide="arrow-right" aria-hidden="true"></i></a>'
                . '</article></li>';
        }
        echo '</ul><div class="og-empty" id="og_news_nomatch" hidden><p class="og-empty__title">No news matches your search</p><p class="og-empty__text">Try another word or clear the filter.</p></div>';
        echo '<script>(function () {
            var q = document.getElementById("og_news_search"), imp = document.getElementById("og_news_important"),
                items = document.querySelectorAll("#og_news_list .og-news__item"), count = document.getElementById("og_news_count"),
                none = document.getElementById("og_news_nomatch");
            function apply() {
                var t = q.value.trim().toLowerCase(), only = imp && imp.checked, shown = 0;
                items.forEach(function (li) {
                    var ok = (!t || li.dataset.text.indexOf(t) !== -1) && (!only || li.dataset.important === "1");
                    li.hidden = !ok; if (ok) { shown++; }
                });
                count.textContent = shown + (shown === 1 ? " article" : " articles");
                none.hidden = shown !== 0;
            }
            q.addEventListener("input", apply); if (imp) { imp.addEventListener("change", apply); }
        })();</script>';
    }
    echo '</div>';

    return;
}
?>
<div class="content-header">
    <input type="hidden" id="tenants_authentic_request" value="<?php echo \Util::getSignature(); ?>" />
</div>


<div class="row align-items-center g-2 mb-20">
    <div class="col">
        <?php echo getTitleArea(Lang::t('_NEWS', 'news')); ?>
    </div>
    <div class="col-auto">
        <a href="index.php?r=lms/dashboard/show" class="forma-button forma-button-v1 mb-20">
            <i data-lucide="circle-arrow-left"></i> Back
        </a>
    </div>
</div>

    <?php
        if (!empty($allNews)){
            foreach ($allNews as $newsData) {
                $newsTitle = Util::cut($newsData['title']);
                $importantIcon = ($newsData['important'] == 1) ? '<i data-lucide="circle-alert" style="color: red; margin-left: 5px" title="Important" alt="Important"></i>' : '';
                echo <<<HTML
                <div class="box">
                    <div class="box-body">
                        <h4><a href="{$newsData['url']}">{$newsData['title']}{$importantIcon}</a></h4>
                        <p>{$newsData['date']}</p>
                        <p>{$newsData['shortDescriptions']}</p>

                        <div class="flexbox align-items-center mt-3">
                            <a class="forma-button forma-button-v1" href="{$newsData['url']}">Read more</a>
                        </div>
                    </div>
                </div>
                HTML;
            }
        }else{
            echo <<<HTML
                <div class="box">
                    <div class="box-body">
                        <h3>No News Available</h1>
                    </div>
                </div>
                HTML;
        }

    ?>

