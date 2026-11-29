<?php
include __DIR__ . "/partials/_view.php";
// rich text editors below; knowledgerepo.admin.js posts them to saveblock as content and faq_items[i][answer]
Validator::allowMarkup('content', 'faq_items[][answer]');
$badgeLabels = ['html' => 'Rich Text', 'file' => 'File', 'faq' => 'FAQ', 'link' => 'Link', 'video' => 'Video'];
$blockIcons = ['html' => 'type', 'file' => 'file-text', 'faq' => 'circle-help', 'link' => 'link', 'video' => 'video'];
$attachments = $attachments ?? [];
$existingFile = $block['content_type'] === 'file' ? ($attachments[0] ?? null) : null;
$existingVideo = $block['content_type'] === 'video' ? ($attachments[0] ?? null) : null;
$videoSource = $block['source_type'] ?? 'external';
if ($videoSource === '') {
    $videoSource = 'external';
}
$plainDescription = mb_substr(trim(strip_tags((string)($block['description'] ?? ''))), 0, 100);
$plainContent = mb_substr(trim(strip_tags((string)($block['content'] ?? ''))), 0, 90);
if ($block['content_type'] === 'faq') {
    $count = (int)($block['faq_count'] ?? 0);
    $summary = $count === 0 ? 'No questions added' : $count . ' ' . ($count === 1 ? 'question' : 'questions');
} elseif ($block['content_type'] === 'file') {
    $summary = $existingFile ? $existingFile['original_filename'] . ' • ' . $existingFile['formatted_size'] : 'No file selected';
} elseif ($block['content_type'] === 'video') {
    $summary = $plainDescription !== '' ? $plainDescription : ($videoSource === 'upload' ? ($existingVideo ? $existingVideo['original_filename'] . ' • ' . $existingVideo['formatted_size'] : 'No video selected') : (!empty($block['content']) ? 'YouTube / Vimeo • ' . mb_substr($block['content'], 0, 70) : 'No video URL'));
} elseif ($block['content_type'] === 'link') {
    $summary = $plainDescription !== '' ? $plainDescription : (string)$block['content'];
} else {
    $summary = $badgeLabels[$block['content_type']] . ($plainContent !== '' ? ' · ' . $plainContent : '');
}
?>
<div class="kr-block collapsed-block" id="kr_block_<?= (int)$block['id'] ?>" data-id="<?= (int)$block['id'] ?>"
     data-type="<?= $krEscape($block['content_type']) ?>">
    <div class="kr-block-header"><span class="kr-block-drag" draggable="true" title="Drag to reorder"><i
                    data-lucide="grip-vertical"></i></span><span
                class="kr-block-type-icon kr-block-badge--<?= $krEscape($block['content_type']) ?>"><i
                    data-lucide="<?= $krEscape($blockIcons[$block['content_type']] ?? 'file') ?>"></i></span><span
                class="kr-block-summary"><strong><?= $krEscape($block['title'] ?: $badgeLabels[$block['content_type']]) ?></strong><small><?= $krEscape($summary) ?></small></span>
        <div class="kr-block-actions">
            <button type="button" class="kr-btn-icon" data-action="move-up" title="Move up"
                    aria-label="Move content up"><i data-lucide="arrow-up"></i></button>
            <button type="button" class="kr-btn-icon" data-action="move-down" title="Move down"
                    aria-label="Move content down"><i data-lucide="arrow-down"></i></button>
            <button type="button" class="kr-btn-icon" data-action="toggle-block" title="Edit content"
                    aria-label="Edit content"><i data-lucide="pencil"></i></button>
            <button type="button" class="kr-btn-icon kr-del" data-action="delete-block" title="Delete content"
                    aria-label="Delete content"><i data-lucide="trash-2"></i></button>
        </div>
    </div>
    <div class="kr-block-body">
        <div class="form-group mb-3"><label
                    class="form-label fw-bold"><?= in_array($block['content_type'], ['faq', 'video'], true) ? 'Block Title *' : 'Block Title' ?></label><input
                    type="text" class="form-control kr-block-title-input" name="kr_title_<?= (int)$block['id'] ?>"
                    value="<?= $krEscape($block['title']) ?>" maxlength="255" placeholder="Enter a descriptive title"/>
        </div>
        <?php if ($block['content_type'] === 'html') :
            ?><textarea name="kr_content_<?= (int)$block['id'] ?>"
                                                                  class="tinymce_simple" rows="8"
                                                                  style="width:100%"><?= $krEscape($block['content']) ?></textarea>
        <?php elseif ($block['content_type'] === 'faq') : ?>
            <div class="form-group mb-3"><label class="form-label fw-bold">Description</label><textarea
                    class="form-control kr-faq-description" name="kr_content_<?= (int)$block['id'] ?>" rows="3"
                    placeholder="Optional FAQ group description"><?= $krEscape($block['content']) ?></textarea></div>
            <div class="kr-faq-editor">
                <div class="kr-faq-editor-heading"><strong>FAQ Items</strong><small>Create and manage frequently asked
                        questions and answers.</small></div>
                <div class="kr-faq-items"><?php $faqItems = $block['faq_items'] ?? [];
                if (!$faqItems) {
                    $faqItems = [['id' => 0, 'question' => '', 'answer' => '']];
                }
                foreach ($faqItems as $index => $faq) : ?>
                        <div class="kr-faq-item<?= $index === 0 ? ' is-open' : '' ?>"
                             data-faq-id="<?= (int)$faq['id'] ?>" draggable="true"><input type="hidden"
                                                                                          class="kr-faq-id"
                                                                                          name="faq_items[<?= $index ?>][id]"
                                                                                          value="<?= $faq['id'] ? (int)$faq['id'] : '' ?>"/><input
                                type="hidden" class="kr-faq-sort-order" name="faq_items[<?= $index ?>][sort_order]"
                                value="<?= $index + 1 ?>"/>
                        <div class="kr-faq-item-header"><span class="kr-faq-item-drag" title="Drag to reorder"><i
                                        data-lucide="grip-vertical"></i></span><span
                                    class="kr-faq-item-number"><?= $index + 1 ?></span><strong
                                    class="kr-faq-item-summary"><?= $krEscape($faq['question'] ?: 'New FAQ item') ?></strong>
                            <button type="button" class="kr-btn-icon" data-faq-action="up" title="Move up"><i
                                        data-lucide="arrow-up"></i></button>
                            <button type="button" class="kr-btn-icon" data-faq-action="down" title="Move down"><i
                                        data-lucide="arrow-down"></i></button>
                            <button type="button" class="kr-btn-icon" data-faq-action="toggle"
                                    title="Expand or collapse"><i
                                        data-lucide="<?= $index === 0 ? 'chevron-up' : 'chevron-down' ?>"></i>
                            </button>
                            <button type="button" class="kr-btn-icon" data-faq-action="duplicate" title="Duplicate"><i
                                        data-lucide="copy"></i></button>
                            <button type="button" class="kr-btn-icon kr-del" data-faq-action="delete" title="Delete"><i
                                        data-lucide="trash-2"></i></button>
                        </div>
                        <div class="kr-faq-item-body"><label class="form-label fw-bold">Question *</label><input
                                    type="text" class="form-control kr-faq-question"
                                    name="faq_items[<?= $index ?>][question]" value="<?= $krEscape($faq['question']) ?>"
                                    maxlength="1000"/><label class="form-label fw-bold mt-3">Answer *</label><textarea
                                    id="faq-answer-<?= (int)$block['id'] ?>-<?= $index ?>"
                                    name="faq_items[<?= $index ?>][answer]" class="tinymce_simple kr-faq-answer"
                                    rows="7" style="width:100%"><?= $krEscape($faq['answer']) ?></textarea></div>
                        </div>
                <?php endforeach; ?></div>
                <div class="kr-faq-editor-actions">
                    <button type="button" class="forma-button forma-button-v1 kr-add-faq-item"><i
                                data-lucide="plus"></i> Add FAQ Item
                    </button>
                    <button type="button" class="forma-button forma-button-v1 kr-faq-bulk-import"
                            data-bs-toggle="modal" data-bs-target="#krFaqImportModal"><i data-lucide="upload"></i>
                        Bulk Import
                    </button>
                    <button type="button" class="forma-button forma-button-v1 kr-faq-delete-all"><i
                                data-lucide="trash-2"></i> Delete All
                    </button>
                </div>
            </div>
        <?php elseif ($block['content_type'] === 'link') : ?>
            <div class="form-group mb-3"><label class="form-label fw-bold"
                                                for="kr_link_description_<?= (int)$block['id'] ?>">Description <span
                        class="text-muted fw-normal">(optional)</span></label><textarea
                    id="kr_link_description_<?= (int)$block['id'] ?>" class="form-control kr-link-description"
                    name="kr_description_<?= (int)$block['id'] ?>" rows="3" maxlength="500"
                    placeholder="Briefly describe what users will find at this link."><?= $krEscape($block['description']) ?></textarea><small
                    class="kr-link-description-count"><?= mb_strlen((string)$block['description']) ?>/500</small></div>
            <div class="form-group mb-0 kr-link-url-group"><label class="form-label fw-bold"
                                                                  for="kr_link_url_<?= (int)$block['id'] ?>">URL
                    *</label>
                <div class="kr-link-url-row">
                    <div class="input-group"><span class="input-group-text"><i data-lucide="link"></i></span><input
                                id="kr_link_url_<?= (int)$block['id'] ?>" type="url" class="form-control kr-link-url"
                                name="kr_content_<?= (int)$block['id'] ?>" value="<?= $krEscape($block['content']) ?>"
                                placeholder="https://..." required/></div>
                    <button type="button" class="forma-button forma-button-v1 kr-open-link"
                            title="Open link in a new tab"
                            aria-label="Open link in a new tab"<?= empty($block['content']) ? ' disabled' : '' ?>><i
                                data-lucide="globe"></i> Open Link <i data-lucide="external-link"></i></button>
                </div>
                <small class="kr-link-validation" role="alert" aria-live="polite"></small></div>
        <?php elseif ($block['content_type'] === 'video') : ?>
            <div class="form-group mb-3"><label class="form-label fw-bold"
                                                for="kr_video_description_<?= (int)$block['id'] ?>">Description <span
                        class="text-muted fw-normal">(optional)</span></label><textarea
                    id="kr_video_description_<?= (int)$block['id'] ?>" class="form-control kr-video-description"
                    name="kr_description_<?= (int)$block['id'] ?>" rows="3" maxlength="500"
                    placeholder="Briefly describe this video."><?= $krEscape($block['description']) ?></textarea><small
                    class="kr-video-description-count"><?= mb_strlen((string)$block['description']) ?>/500</small></div>
            <fieldset class="kr-video-source-fieldset">
                <legend class="form-label fw-bold">Video Source *</legend>
                <div class="kr-video-source-options"><?php foreach (['external' => ['YouTube / Vimeo', 'External video URL'], 'upload' => ['Upload Video', 'MP4, WebM, MOV']] as $source => $labels) : ?>
                        <label class="kr-video-source-card<?= $videoSource === $source ? ' is-selected' : '' ?>"><input
                                type="radio" class="kr-video-source" name="kr_source_type_<?= (int)$block['id'] ?>"
                                value="<?= $source ?>"<?= $videoSource === $source ? ' checked' : '' ?> /><span><strong><?= $labels[0] ?></strong><small><?= $labels[1] ?></small></span>
                        </label>
                                                     <?php endforeach; ?></div>
            </fieldset>
            <div class="kr-video-external<?= $videoSource === 'external' ? '' : ' d-none' ?>"><label
                        class="form-label fw-bold" for="kr_video_url_<?= (int)$block['id'] ?>">Video URL *</label>
                <div class="kr-link-url-row">
                    <div class="input-group"><span class="input-group-text"><i data-lucide="video"></i></span><input
                                id="kr_video_url_<?= (int)$block['id'] ?>" type="url" class="form-control kr-video-url"
                                name="kr_content_<?= (int)$block['id'] ?>" value="<?= $krEscape($block['content']) ?>"
                                placeholder="https://youtube.com/watch?v=..."/></div>
                    <button type="button" class="forma-button forma-button-v1 kr-preview-video"><i
                                data-lucide="play"></i> Preview Video
                    </button>
                </div>
                <small class="kr-video-validation" role="alert" aria-live="polite"></small>
                <div class="kr-video-editor-preview d-none"></div>
            </div>
            <div class="kr-video-upload<?= $videoSource === 'upload' ? '' : ' d-none' ?>"><?php $file = $existingVideo;
                $fileKind = 'video';
                $accept = '.mp4,.webm,.mov,video/mp4,video/webm,video/quicktime';
                $browse = 'Browse Video';
                $select = 'Select a video to upload';
                $fileInputId = 'kr_video_file_' . (int)$block['id'];
                include __DIR__ . '/partials/_file_upload.php'; ?></div>
        <?php elseif ($block['content_type'] === 'file') : ?>
            <div class="form-group mb-3"><label class="form-label fw-bold">Description</label><textarea
                    class="form-control" name="kr_content_<?= (int)$block['id'] ?>" rows="3"
                    placeholder="Optional file description"><?= $krEscape($block['content']) ?></textarea>
            </div><?php $file = $existingFile;
            $fileKind = 'file';
            $accept = '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.zip,.jpg,.jpeg,.png,.gif,.txt,.csv';
            $browse = 'Browse File';
            $select = 'Select a file to upload';
            $fileInputId = 'kr_file_' . (int)$block['id'];
            include __DIR__ . '/partials/_file_upload.php'; ?><?php
        endif; ?>
        <div class="kr-block-save-row"><span class="kr-block-save-status" role="status" aria-live="polite"></span>
            <button type="button" class="forma-button kr-save-block"><i data-lucide="save"></i> Save Content</button>
        </div>
    </div>
</div>
