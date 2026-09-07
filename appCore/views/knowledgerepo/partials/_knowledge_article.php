<?php
include __DIR__ . "/_view.php";
$typeIcons = $typeIcons ?? ['product' => 'fa-cubes', 'policy' => 'fa-file-alt', 'sop' => 'fa-clipboard-list', 'faq' => 'fa-question-circle', 'general' => 'fa-file'];
$typeLabels = $typeLabels ?? ['product' => 'Product', 'policy' => 'Policy', 'sop' => 'SOP', 'faq' => 'FAQ', 'general' => 'General'];
?>
<article class="kr-preview-article">
    <header class="kr-preview-article-header">
        <div class="kr-preview-title-row"><span class="kr-preview-type-icon"><i
                        class="fas <?= $krEscape($typeIcons[$item['type']] ?? 'fa-file') ?>"></i></span>
            <div class="kr-preview-title-copy">
                <div class="kr-preview-title-line"><h1><?= $krEscape($item['title'] ?? '') ?></h1><span
                            class="kr-preview-type-badge"><?= $krEscape(strtoupper($typeLabels[$item['type']] ?? ($item['type'] ?? ''))) ?></span>
                </div>
                <div class="kr-preview-meta">
                    <span>Published on <?= $krEscape(!empty($item['published_at']) ? $krDate($item['published_at']) : '—') ?></span><span
                            aria-hidden="true">•</span><span>Last updated on <?= $krEscape($krDate(!empty($item['updated_at']) ? $item['updated_at'] : ($item['created_at'] ?? null))) ?></span>
                </div>
            </div>
        </div>
        <?php if (!empty($item['tags'])) : ?>
            <div class="kr-preview-tags"><?php foreach ($item['tags'] as $tag) :
                ?><?php if (!empty($tagUrl)) :
    ?><a
                class="kr-preview-tag"
                href="<?= $krEscape($tagUrl . (int)$tag['id']) ?>"><?= $krEscape($tag['name']) ?></a><?php
                else :
                    ?><span
                    class="kr-preview-tag"><?= $krEscape($tag['name']) ?></span><?php
                endif; ?><?php
                                         endforeach; ?>
            </div>
        <?php endif; ?><?php if (!empty($item['summary'])) :
            ?><p
                class="kr-preview-lead"><?= $krEscape($item['summary']) ?></p><?php
        endif; ?></header>
    <div class="kr-preview-content"><?php foreach (($item['contents'] ?? []) as $blockIndex => $block) : ?>
            <section class="kr-preview-section kr-preview-section--<?= $krEscape($block['content_type']) ?>"><h2>
                <span><?= $blockIndex + 1 ?>.</span> <?= $krEscape($block['title'] ?: ucfirst($block['content_type'])) ?>
            </h2>
            <?php if ($block['content_type'] === 'html') : ?>
                <div class="kr-html kr-preview-richtext"><?= $block['content'] ?></div>
            <?php elseif ($block['content_type'] === 'file') :
                ?><?php if (!empty($block['description'])) :
    ?><p
                    class="kr-preview-description"><?= $krEscape($block['description']) ?></p><?php
                elseif (!empty($block['content'])) : ?>
                <div class="kr-preview-description kr-html"><?= $block['content'] ?></div><?php
                endif; ?><?php foreach (($attachmentsByContent[$block['id']] ?? []) as $attachment) : ?>
                <div class="kr-preview-file"><span class="kr-preview-resource-main"><span
                            class="kr-preview-file-icon kr-preview-file-icon--<?= $krEscape($attachment['icon_type']) ?>"><i
                                class="fas <?= $krEscape($attachment['icon']) ?>" aria-hidden="true"></i></span><span
                            class="kr-preview-file-copy"><strong><?= $krEscape($attachment['original_filename']) ?></strong><small><?= $krEscape($attachment['extension'] . ' • ' . $attachment['formatted_size']) ?></small></span></span><span
                        class="kr-preview-resource-actions"><a class="forma-button forma-button-v1"
                                                               href="<?= $krEscape($downloadUrl . (int)$attachment['id']) ?>"><i
                                class="fas fa-download"></i> Download</a></span></div>
                <?php endforeach; ?>
            <?php elseif ($block['content_type'] === 'faq') :
                ?><?php if (!empty($block['description'])) :
    ?><p
                    class="kr-preview-description"><?= $krEscape($block['description']) ?></p><?php
                elseif (!empty($block['content'])) : ?>
                <div class="kr-preview-description kr-html"><?= $block['content'] ?></div><?php
                endif; ?>
                <div class="kr-preview-faq"><?php foreach (($block['faq_items'] ?? []) as $faqIndex => $faq) : ?>
                    <div class="kr-preview-faq-item<?= $faqIndex === 0 ? ' is-open' : '' ?>">
                    <button type="button" class="kr-preview-faq-toggle"
                            aria-expanded="<?= $faqIndex === 0 ? 'true' : 'false' ?>">
                        <span><?= $krEscape($faq['question']) ?></span><i
                                class="fas <?= $faqIndex === 0 ? 'fa-chevron-up' : 'fa-chevron-down' ?>"></i></button>
                    <div class="kr-preview-faq-answer kr-html"<?= $faqIndex === 0 ? '' : ' hidden' ?>><?= $faq['answer'] ?></div>
                    </div>
                                            <?php endforeach; ?></div>
            <?php elseif ($block['content_type'] === 'link') :
                $host = preg_replace('#^https?://#i', '', (string)$block['content']);
                $host = explode('/', $host)[0]; ?>
                <div class="kr-preview-link"><span class="kr-preview-resource-main"><span
                            class="kr-preview-resource-icon"><i class="fas fa-link"></i></span><span
                            class="kr-preview-link-copy"><strong><?= $krEscape($block['title']) ?></strong><?php if (!empty($block['description'])) : ?>
                            <span><?= $krEscape($block['description']) ?></span><?php
                                                                 endif; ?><small><?= $krEscape($host) ?></small></span></span><span
                        class="kr-preview-resource-actions"><a href="<?= $krEscape($block['content']) ?>"
                                                               target="_blank" rel="noopener noreferrer"
                                                               class="forma-button forma-button-v1">Open Link <i
                                class="fas fa-external-link-alt"></i></a></span></div>
            <?php elseif ($block['content_type'] === 'video') :
                $videoFile = $block['source_type'] === 'upload' ? ($attachmentsByContent[$block['id']][0] ?? null) : null;
                $embedUrl = $embeds[$block['id']] ?? '';
                $isYoutube = $embedUrl !== '' && str_contains($embedUrl, 'youtube.com/embed/');
                $provider = $isYoutube ? 'YouTube' : ($embedUrl !== '' ? 'Vimeo' : 'Uploaded video'); ?><?php if (!empty($block['description'])) : ?>
                    <p class="kr-preview-description"><?= $krEscape($block['description']) ?></p><?php
                endif; ?><?php if ($videoFile || $embedUrl) : ?>
                    <div class="kr-preview-video-card"><span class="kr-preview-video-thumb"><?php if ($isYoutube) : ?>
                            <img
                            src="https://i.ytimg.com/vi/<?= $krEscape(substr($embedUrl, strrpos($embedUrl, '/embed/') + 7)) ?>/hqdefault.jpg"
                            alt="" loading="lazy" />
                                                                                            <?php else :
                                                                                                ?><i
                                class="fas fa-video"></i>
                                                                                            <?php endif; ?></span><span
                            class="kr-preview-video-copy"><strong><?= $krEscape($videoFile ? $videoFile['original_filename'] : $block['title']) ?></strong><small><?= $krEscape($videoFile ? ($videoFile['extension'] . ' • ' . $videoFile['formatted_size']) : $provider) ?></small></span>
                    <button type="button" class="forma-button forma-button-v1 js-kr-watch-video"
                            data-video-source="<?= $videoFile ? 'upload' : 'external' ?>"
                            data-video-url="<?= $krEscape($videoFile ? $downloadUrl . (int)$videoFile['id'] : $embedUrl) ?>"
                            data-video-mime="<?= $krEscape($videoFile ? $videoFile['mime_type'] : '') ?>"
                            data-video-title="<?= $krEscape($block['title']) ?>"><i class="fas fa-play"></i> Watch Video
                    </button></div>
                <?php endif; ?><?php
            endif; ?></section><?php
                                    endforeach; ?>
        <?php if (!empty($itemAttachments)) : ?>
            <section class="kr-preview-section"><h2><i class="fas fa-paperclip"></i> Attachments
            </h2><?php foreach ($itemAttachments as $attachment) : ?>
                <div class="kr-preview-file"><span class="kr-preview-resource-main"><span
                            class="kr-preview-file-icon kr-preview-file-icon--<?= $krEscape($attachment['icon_type']) ?>"><i
                                class="fas <?= $krEscape($attachment['icon']) ?>" aria-hidden="true"></i></span><span
                            class="kr-preview-file-copy"><strong><?= $krEscape($attachment['original_filename']) ?></strong><small><?= $krEscape($attachment['extension'] . ' • ' . $attachment['formatted_size']) ?></small></span></span><span
                        class="kr-preview-resource-actions"><a class="forma-button forma-button-v1"
                                                               href="<?= $krEscape($downloadUrl . (int)$attachment['id']) ?>"><i
                                class="fas fa-download"></i> Download</a></span></div>
                 <?php endforeach; ?>
            </section>
        <?php endif; ?></div>
    <?php if (!empty($isAdminPreview)) : ?>
        <div class="kr-preview-notice"><i class="fas fa-info-circle"></i><span>This is a preview of the published version. Some content may be restricted based on user permissions.</span>
        </div>
    <?php endif; ?></article>
