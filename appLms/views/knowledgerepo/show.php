<?php include __DIR__ . "/partials/_view.php";
echo getContentHeader('Knowledge Repository', [['label' => 'Knowledge Repository', 'url' => 'index.php?r=lms/knowledgerepo/show']], 'Find answers, guides, policies, SOPs and product information.', []); ?>
<div class="kr-user-page kr-user-home">
    <section class="kr-user-hero">
        <div class="kr-user-hero__copy"><span class="kr-user-eyebrow">Organizational knowledge</span>
            <h1>How can we help?</h1>
            <p>Search products, policies, procedures, frequently asked questions and practical guides.</p></div>
        <form method="get" action="index.php" class="kr-user-search" role="search"><input type="hidden" name="r"
                                                                                          value="lms/knowledgerepo/search"/><i
                    class="fas fa-search" aria-hidden="true"></i><label class="visually-hidden" for="kr_user_search">Search
                the knowledge repository</label><input id="kr_user_search" type="search" name="q"
                                                       placeholder="Search products, policies, SOPs, FAQs and guides..."/>
            <button type="submit" class="forma-button">Search</button>
        </form><?php if (!empty($popularTags)) : ?>
            <div class="kr-user-popular-tags">
            <span>Popular:</span><?php foreach (array_slice($popularTags, 0, 8) as $tag) :
                ?><a
                href="index.php?r=lms/knowledgerepo/tag&amp;id=<?= (int)$tag['id'] ?>"><?= $krEscape($tag['name']) ?></a><?php
                                 endforeach; ?>
            </div>
               <?php endif; ?></section>
    <?php if (!empty($topCategories)) : ?>
        <section class="kr-user-section">
        <div class="kr-user-section-heading">
            <div><span>Browse</span>
                <h2>Browse by Category</h2></div>
            <a class="kr-user-section-link" href="index.php?r=lms/knowledgerepo/categories">View all categories <i
                        class="fas fa-arrow-right"></i></a></div>
        <div class="kr-user-category-grid"><?php foreach (array_slice($topCategories, 0, 6) as $category) :
            $showDescription = false;
                include __DIR__ . '/category-card.php';
                                           endforeach; ?></div></section><?php
    endif; ?>
    <div class="kr-user-home-columns kr-user-featured-recent"><?php if (!empty($featured)) : ?>
            <section class="kr-user-section">
            <div class="kr-user-section-heading">
                <div><span>Recommended</span>
                    <h2>Featured Knowledge</h2></div>
            </div>
            <div class="kr-user-card-grid kr-featured-grid"><?php $items = array_slice($featured, 0, 4);
                include __DIR__ . '/item-cards.php'; ?></div></section><?php
                                                              endif; ?><?php if (!empty($recent)) : ?>
            <section class="kr-user-section kr-user-compact-section">
            <div class="kr-user-section-heading">
                <div><span>Latest</span>
                    <h2>Recently Updated</h2></div>
            </div>
            <div class="kr-user-compact-list"><?php foreach ($recent as $recentItem) :
                ?><a
                    href="<?= $krEscape($itemUrl . (int)$recentItem['id']) ?>"><span class="kr-user-list-icon"><i
                                class="fas fa-file-alt"></i></span><span><strong><?= $krEscape($recentItem['title']) ?></strong><small><?= $krEscape($types[$recentItem['type']] ?? $recentItem['type']) ?><?php if (!empty($recentItem['category_name'])) :
                                    ?> • <?= $krEscape($recentItem['category_name']) ?><?php
                                                                                 endif; ?><?php if (!empty($recentItem['updated_at'])) :
    ?> • <?= $krEscape($krDate($recentItem['updated_at'])) ?><?php
                                                                                 endif; ?></small></span><i
                            class="fas fa-chevron-right"></i></a>
                                              <?php endforeach; ?></div></section><?php
                                                              endif; ?>
    </div>
    <section class="kr-user-section kr-user-explore">
        <div class="kr-user-section-heading">
            <div><span>Discover</span>
                <h2>Explore Knowledge</h2>
                <p>Filter the repository or search across article content, FAQs, tags and resources.</p></div>
        </div>
        <form method="get" action="index.php" class="kr-user-filter-form kr-user-filter-form--explore"><input
                    type="hidden" name="r" value="lms/knowledgerepo/search"/>
            <div class="kr-user-filter-search"><label for="kr_explore_q">Search</label><input id="kr_explore_q"
                                                                                              class="form-control"
                                                                                              type="search" name="q"
                                                                                              placeholder="Enter a keyword..."/>
            </div>
            <div><label for="kr_explore_type">Type</label><select id="kr_explore_type" class="form-select" name="type">
                    <option value="">All types</option><?php foreach ($types as $key => $label) : ?>
                        <option value="<?= $krEscape($key) ?>"><?= $krEscape($label) ?></option><?php
                                                       endforeach; ?>
                </select></div>
            <div><label for="kr_explore_category">Category</label><select id="kr_explore_category" class="form-select"
                                                                          name="category">
                    <option value="">All categories</option><?php foreach ($categories as $category) : ?>
                        <option
                        value="<?= (int)$category['id'] ?>"><?= str_repeat('— ', (int)($category['depth'] ?? 0)) . $krEscape($category['name']) ?></option><?php
                                                            endforeach; ?>
                </select></div>
            <div><label for="kr_explore_tag">Tag</label><select id="kr_explore_tag" class="form-select" name="tag">
                    <option value="">All tags</option><?php foreach ($popularTags as $tag) : ?>
                        <option
                        value="<?= (int)$tag['id'] ?>"><?= $krEscape($tag['name']) ?></option><?php
                                                      endforeach; ?>
                </select></div>
            <div class="kr-action-group kr-user-filter-actions kr-user-filter-actions--inline">
                <button type="submit" class="forma-button"><i class="fas fa-search"></i> Search</button>
                <a href="index.php?r=lms/knowledgerepo/show" class="forma-button forma-button-v1">Reset</a></div>
        </form><?php if (!empty($explore)) : ?>
            <div class="kr-user-card-grid kr-user-explore-results"><?php $items = $explore;
            include __DIR__ . '/item-cards.php'; ?></div><?php
               endif; ?></section>
</div>
