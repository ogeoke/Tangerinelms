<?php
include __DIR__ . "/_view.php";
$isEdit = $mode === 'edit';
$canSave = $isEdit ? !empty($permissions['mod']) : !empty($permissions['add']);
$headerActions[] =['label' => 'Cancel', 'url' => 'index.php?r=adm/knowledgerepo/show', 'class' => 'forma-button forma-button-v1', 'icon' => '<i data-lucide="chevron-left"></i>'];
if ($isEdit && !empty($permissions['view'])) {
    $headerActions[] = ['label' => 'Preview', 'url' => 'index.php?r=adm/knowledgerepo/view&id=' . (int)$item['id'], 'class' => 'forma-button forma-button-v1', 'icon' => '<i data-lucide="eye"></i>'];
}
if ($canSave) {
    $headerActions[] = ['label' => $isEdit ? 'Save Changes' : 'Save Draft', 'type' => 'button', 'class' => 'forma-button forma-button-v1 kr-save-btn', 'icon' => '<i data-lucide="save"></i>', 'attributes' => ['type' => 'button', 'data-status' => $isEdit ? $item['status'] : 'draft']];
}
if ($canSave && !empty($permissions['publish'])) {
    $headerActions[] = $isEdit && $item['status'] === 'published' ? ['label' => 'Archive', 'type' => 'button', 'class' => 'forma-button kr-save-btn', 'icon' => '<i data-lucide="archive"></i>', 'attributes' => ['type' => 'button', 'data-status' => 'archived']] : ['label' => 'Publish', 'type' => 'button', 'class' => 'forma-button kr-save-btn', 'icon' => '<i data-lucide="send"></i>', 'attributes' => ['type' => 'button', 'data-status' => 'published']];
}
$pageTitle = $isEdit ? 'Edit Knowledge' : 'Create Knowledge';
echo getContentHeader($pageTitle, [['label' => 'Knowledge Repository', 'url' => 'index.php?r=adm/knowledgerepo/show'], ['label' => $pageTitle, 'url' => $isEdit ? 'index.php?r=adm/knowledgerepo/edit&id=' . (int)$item['id'] : 'index.php?r=adm/knowledgerepo/create']], $isEdit ? 'Update the knowledge item and its content.' : 'Build and publish knowledge content for your organization.', $headerActions);
?>
<div class="row">
    <div class="col-12"><?php if (!empty($unansweredOrigin)) : ?>
            <div class="alert alert-info" role="status"><strong>Creating Knowledge for unanswered question:</strong>
                &ldquo;<?= $krEscape($unansweredOrigin['question']) ?>&rdquo;<br><small>This gap will remain Reviewing for a draft and will be marked Resolved after the Knowledge is published.</small>
            </div>
                        <?php endif; ?><?php if (!empty($errors)) : ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert"><i
                    data-lucide="circle-alert" class="me-2"></i><?= implode('<br />', array_map($krEscape, $errors)) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
                        <?php endif; ?>
        <?= Form::openForm('kr_edit_form', $formUrl, false, 'post', 'multipart/form-data') ?><?= Form::getHidden('id', 'id', (int)$item['id']) ?>
        <?php if (!empty($unansweredOrigin)) : ?><input type="hidden" name="unanswered_question_id" value="<?= (int)$unansweredOrigin['id'] ?>"/><?php endif; ?>
        <input type="hidden" name="authentic_request" value="<?= $krEscape($authenticRequest) ?>"/><input type="hidden"
                                                                                                          name="tags"
                                                                                                          id="kr_tags_hidden"
                                                                                                          value="<?= $krEscape($tagsString) ?>"/><input
                type="hidden" name="related" id="kr_related_hidden"
                value="<?= $krEscape(implode(',', $item['related_ids'] ?? [])) ?>"/><input type="hidden" name="status"
                                                                                           id="kr_status_hidden"
                                                                                           value="<?= $krEscape($item['status']) ?>"/>
        <div class="kr-editor-layout knr-knowledge-editor">
            <div class="box mb-4 kr-editor-card kr-editor-basic">
                <div class="kr-section-header"><h5><i data-lucide="info" class="me-2 text-primary"></i>Basic Information
                    </h5></div>
                <div id="krSectionBasic">
                    <div class="kr-section-body">
                        <div class="kr-basic-grid">
                            <div class="kr-basic-fields">
                                <div class="form-group"><label class="form-label fw-bold">Type *</label><select
                                            name="type" class="form-select"
                                            required><?php foreach ($typeOptions as $value => $label) : ?>
                                            <option value="<?= $krEscape($value) ?>"<?= $item['type'] === $value ? ' selected' : '' ?>><?= $krEscape($label) ?></option><?php
                                                     endforeach; ?>
                                    </select></div>
                                <div class="form-group"><label class="form-label fw-bold">Title *</label><input
                                            type="text" class="form-control" name="title"
                                            value="<?= $krEscape($item['title']) ?>" maxlength="255" required
                                            id="kr_title_input"/></div>
                                <div class="form-group"><label class="form-label fw-bold">Slug <small
                                                class="text-muted">(Auto-generated)</small></label><input type="text"
                                                                                                          class="form-control"
                                                                                                          name="slug"
                                                                                                          id="kr_slug_input"
                                                                                                          value="<?= $krEscape($item['slug']) ?>"
                                                                                                          maxlength="255"
                                                                                                          data-manual="<?= $item['slug'] ? '1' : '0' ?>"/><small
                                            class="kr-help-text">Auto-generated from title (editable).</small></div>
                            </div>
                            <div class="kr-basic-summary">
                                <div class="form-group mb-0"><label class="form-label fw-bold">Summary</label><textarea
                                            name="summary" class="form-control" rows="3"
                                            maxlength="500"><?= $krEscape($item['summary']) ?></textarea><small
                                            class="kr-help-text">Briefly describe what this knowledge item
                                        covers.</small></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="box mb-4 kr-editor-card kr-editor-org">
                <div class="kr-section-header"><h5><i data-lucide="folder-open" class="me-2 text-primary"></i>Organization
                        &amp; Publishing</h5></div>
                <div id="krSectionOrg">
                    <div class="kr-section-body">
                        <div class="row"><?php foreach ([['category_id', 'Category', $categoryOptions], ['status', 'Status', $statusOptions]] as $field) : ?>
                                <div class="col-12">
                                <div class="form-group"><label
                                            class="form-label fw-bold"><?= $field[1] ?></label><select <?= $field[0] === 'status' ? 'id="kr_status_select"' : 'name="category_id"' ?>
                                            class="form-select"><?php foreach ($field[2] as $value => $label) : ?>
                                            <option value="<?= $krEscape($value) ?>"<?= (string)$item[$field[0]] === (string)$value ? ' selected' : '' ?>><?= $krEscape($label) ?></option><?php
                                                                endforeach; ?>
                                    </select></div></div>
                                         <?php endforeach; ?>
                            <div class="col-12">
                                <div class="form-group">
                                    <div class="form-check mt-2"><input class="form-check-input" type="checkbox"
                                                                        name="featured" value="1"
                                                                        id="kr_featured"<?= !empty($item['is_featured']) ? ' checked' : '' ?> /><label
                                                class="form-check-label" for="kr_featured">Featured knowledge</label>
                                    </div>
                                </div>
                            </div><?php if (!empty($canManageGlobal)) : ?>
                            <div class="col-12">
                                <div class="form-group"><label class="form-label fw-bold" for="kr_is_global">Global Knowledge</label>
                                    <input type="hidden" name="is_global" value="0"/>
                                    <div class="form-check"><input class="form-check-input" type="checkbox"
                                                                   name="is_global" value="1"
                                                                   id="kr_is_global"<?= !empty($item['is_global']) ? ' checked' : '' ?> /><label
                                                class="form-check-label" for="kr_is_global">Make this knowledge available to all tenants</label>
                                    </div>
                                    <small class="kr-help-text mt-1 d-block">When enabled, this knowledge item will be accessible to all tenants. Only platform administrators can modify it.</small>
                                </div>
                            </div><?php endif; ?>
                            <div class="col-12">
                                <div class="form-group mb-0"><label class="form-label fw-bold">Expiry Date</label><input
                                            type="date" class="form-control" name="expiry_date"
                                            value="<?= $krEscape($item['expiry_date'] ?? '') ?>"/></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="box mb-4 kr-editor-card kr-editor-tags">
                <div class="kr-section-header"><h5><i data-lucide="tags" class="me-2 text-primary"></i>Tags</h5></div>
                <div id="krSectionTags">
                    <div class="kr-section-body">
                        <div class="knr-tags-control"><select id="kr_tag_input" class="form-select" multiple
                                                              data-allow-new="<?= !empty($permissions['manage_tags']) ? '1' : '0' ?>"
                                                              aria-label="Tags"><?php foreach ($availableTags as $tag) : ?>
                                    <option value="<?= $krEscape($tag['name']) ?>"<?= in_array($tag['id'], $item['tag_ids'] ?? [], true) ? ' selected' : '' ?>><?= $krEscape($tag['name']) ?></option><?php
                                                                                endforeach; ?>
                            </select></div>
                        <small class="kr-help-text mt-1 d-block"><?= !empty($permissions['manage_tags']) ? 'Start typing to select or add tags.' : 'Start typing to select existing tags.' ?></small>
                    </div>
                </div>
            </div>
            <div class="box mb-4 kr-editor-card kr-editor-related">
                <div class="kr-section-header"><h5><i data-lucide="link" class="me-2 text-primary"></i>Related Knowledge</h5>
                </div>
                <div id="krSectionRelated">
                    <div class="kr-section-body">
                        <div class="kr-related-wrap">
                            <div class="kr-related-search"><i data-lucide="search" class="knr-related-search__icon"
                                                              aria-hidden="true"></i><input type="text"
                                                                                            class="form-control"
                                                                                            id="kr_related_input"
                                                                                            placeholder="Search knowledge..."
                                                                                            autocomplete="off"/>
                                <div class="kr-related-results" id="kr_related_results"></div>
                            </div>
                            <div class="knr-related-selected" id="kr_related_selected"></div>
                            <button type="button" class="forma-button forma-button-v1 knr-related-add"
                                    id="kr_related_add"><i data-lucide="plus"></i> Add Related Knowledge
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="box mb-4 kr-editor-card kr-editor-content">
                <div class="kr-section-header kr-content-builder-heading">
                    <div><h5><i data-lucide="puzzle" class="me-2 text-primary"></i>Content Builder</h5>
                        <p>Add and arrange content blocks to build your knowledge item.</p>
                    </div><?php if ($isEdit && $canSave) : ?>
                        <div class="dropdown">
                        <button class="forma-button forma-button-v1 dropdown-toggle js-knr-add-content-toggle"
                                type="button" data-bs-toggle="dropdown" aria-expanded="false"><i
                                    data-lucide="plus"></i> Add Content
                        </button><?php include __DIR__ . '/_add_content_menu.php'; ?></div><?php
                          endif; ?></div>
                <div id="krSectionContent">
                    <div class="kr-section-body"><?php if ($isEdit) : ?>
                            <div class="kr-content-builder" id="kr_blocks"
                                 data-item-id="<?= (int)$item['id'] ?>"><?php foreach (($blocksHtml ?? []) as $html) {
                                        echo $html;
                                               } ?>
                            <div class="kr-empty-state kr-content-empty-state"
                                 id="kr_blocks_empty"<?= !empty($blocksHtml) ? ' hidden' : '' ?>><span
                                    class="kr-content-empty-state__icon" aria-hidden="true"><i
                                        data-lucide="layers-2"></i></span><h6>No content blocks added yet</h6>
                            <p>Build this knowledge item using rich text, files, FAQs, links or videos.</p>
                            <div class="dropdown">
                                <button type="button"
                                        class="forma-button forma-button-v1 kr-content-empty-state__cta js-knr-add-content-toggle"
                                        data-bs-toggle="dropdown" aria-expanded="false"><i data-lucide="plus"></i> Add
                                    Content
                                </button><?php include __DIR__ . '/_add_content_menu.php'; ?></div></div>
                            </div>
                            <div class="modal fade kr-faq-import-modal" id="krFaqImportModal" tabindex="-1"
                                 aria-labelledby="krFaqImportModalTitle" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <div class="modal-content">
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="krFaqImportModalTitle">Bulk Import FAQs</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"
                                                    aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="kr-faq-import-alert kr-faq-import-error alert alert-danger d-none"
                                                 role="alert"></div>
                                            <div class="kr-faq-import-alert kr-faq-import-success alert alert-success d-none"
                                                 role="status"></div>
                                            <div class="kr-faq-import-step" data-step="source">
                                                <p class="kr-help-text">Upload a .txt or .csv file, or paste text
                                                    below. A question is any line ending in a question mark
                                                    (numbering like "1." is optional); the following line(s) become
                                                    its answer. A .csv file needs two columns:
                                                    <code>question,answer</code>.</p>
                                                <p class="kr-faq-import-samples">Not sure of the format? Download a
                                                    sample:
                                                    <a href="<?= $krEscape(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/KnowledgeRepository/assets/samples/faq-import-sample.csv"
                                                       download><i data-lucide="download"></i> Sample .csv</a>
                                                    <a href="<?= $krEscape(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/KnowledgeRepository/assets/samples/faq-import-sample.txt"
                                                       download><i data-lucide="download"></i> Sample .txt</a>
                                                </p>
                                                <div class="form-group mb-3"><label class="form-label fw-bold">Upload
                                                        File</label><input type="file"
                                                                          class="form-control kr-faq-import-file"
                                                                          accept=".txt,.csv,text/plain,text/csv"/>
                                                </div>
                                                <div class="form-group mb-0"><label class="form-label fw-bold">Or
                                                        Paste Text</label><textarea
                                                            class="form-control kr-faq-import-text" rows="10"
                                                            placeholder="1. What is Tangerine365?&#10;Tangerine365 is a learning management system..."></textarea>
                                                </div>
                                            </div>
                                            <div class="kr-faq-import-step d-none" data-step="preview">
                                                <p class="kr-help-text"><strong
                                                            class="kr-faq-import-count">0</strong> question(s) selected
                                                    for import. Uncheck any you don't want to add.</p>
                                                <div class="kr-faq-import-preview-list"></div>
                                            </div>
                                            <div class="kr-faq-import-step d-none" data-step="result">
                                                <div class="kr-faq-import-result">
                                                    <span class="kr-faq-import-result-icon kr-faq-import-result-icon--success"><i
                                                                data-lucide="circle-check"></i></span>
                                                    <span class="kr-faq-import-result-icon kr-faq-import-result-icon--error d-none"><i
                                                                data-lucide="circle-alert"></i></span>
                                                    <p class="kr-faq-import-result-text"></p>
                                                </div>
                                            </div>
                                            <div class="kr-faq-import-loading d-none">
                                                <div class="spinner-border text-primary" role="status"></div>
                                                <p class="kr-faq-import-loading-text">Parsing your file…</p>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="forma-button forma-button-v1 kr-faq-import-cancel"
                                                    data-bs-dismiss="modal">Cancel
                                            </button>
                                            <button type="button" class="forma-button kr-faq-import-parse"><i
                                                        data-lucide="scan-search"></i> Preview
                                            </button>
                                            <button type="button"
                                                    class="forma-button kr-faq-import-confirm d-none"><i
                                                        data-lucide="download"></i> Import Selected
                                            </button>
                                            <button type="button"
                                                    class="forma-button kr-faq-import-done d-none"
                                                    data-bs-dismiss="modal">Done
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                                                 <?php else : ?>
                            <div class="kr-empty-state kr-content-empty-state kr-unsaved-content-state"><span
                                    class="kr-content-empty-state__icon" aria-hidden="true"><i
                                        data-lucide="layers-2"></i></span><h6>Save your basic information first</h6>
                            <p>Complete and save the knowledge item before adding content
                                blocks.</p><?php if ($canSave) : ?>
                                <button type="button"
                                        class="forma-button forma-button-v1 kr-content-empty-state__cta kr-save-btn"
                                        data-status="draft"><i data-lucide="save"></i> Save Draft
                                </button>
                                           <?php endif; ?></div><?php
                                                 endif; ?></div>
                </div>
            </div>
            <?php if ($isEdit) : ?>
                <div class="box mb-4 kr-editor-card kr-editor-attachments">
                <div class="kr-section-header"><h5><i data-lucide="paperclip" class="me-2 text-primary"></i>Attachments</h5>
                </div>
                <div id="krSectionAttachments">
                    <div class="kr-section-body"><p class="kr-help-text mb-3">Upload files as general item
                            attachments.</p>
                        <div id="kr_item_attachments"><?php foreach ($itemAttachments as $attachment) : ?>
                                <div class="kr-file-item" data-id="<?= (int)$attachment['id'] ?>">
                                <div class="kr-file-icon kr-file-icon--<?= $krEscape($attachment['icon_type']) ?>"><i
                                            data-lucide="<?= $krEscape($attachment['icon']) ?>" aria-hidden="true"></i>
                                </div>
                                <div class="kr-file-info">
                                    <div class="kr-file-name"><?= $krEscape($attachment['original_filename']) ?></div>
                                    <div class="kr-file-meta"><?= $krEscape($attachment['extension'] . ' • ' . $attachment['formatted_size']) ?></div>
                                </div>
                                <div class="kr-file-actions"><a
                                            href="<?= $krEscape($downloadUrl . (int)$attachment['id']) ?>"
                                            class="btn btn-sm btn-outline-secondary" title="Download"><i
                                                data-lucide="download"></i></a>
                                    <button type="button" class="btn btn-sm btn-outline-danger kr-del-attachment"
                                            data-id="<?= (int)$attachment['id'] ?>" title="Delete"><i
                                                data-lucide="x"></i></button>
                                </div></div>
                                                      <?php endforeach; ?></div>
                        <div class="kr-file-dropzone mt-2" id="kr_item_dropzone" data-content-id="0"><i
                                    data-lucide="cloud-upload"></i>
                            <p>Drag &amp; drop or <strong>Browse</strong></p><small>Allowed file types: PDF, DOC, DOCX,
                                XLS, XLSX, PPT, PPTX, ZIP, JPG, JPEG, PNG, GIF, TXT, CSV.</small></div>
                        <input type="file" class="kr-file-input d-none" id="kr_item_file_input" data-content-id="0"/>
                    </div>
                </div></div>
            <?php endif; ?></div><?= Form::closeForm() ?></div>
</div>
<?php $relatedItemsForJs = json_decode((string)$krRelatedItems, true) ?: []; ?>
<script>var krConfig = <?= $krJson(['ajaxUrl' => $ajaxUrl, 'authenticRequest' => $authenticRequest, 'itemId' => (int)$item['id'], 'lang' => $jsLang]) ?>;
    var krRelatedItems = <?= $krJson($relatedItemsForJs) ?>;</script>
<script src="<?= $krEscape(\Tangerine365\lib\Get::rel_path('base')) ?>/plugins/KnowledgeRepository/assets/knowledgerepo.admin.js?v=<?= (int)@filemtime(dirname(__DIR__, 5) . '/assets/knowledgerepo.admin.js') ?>"></script>
