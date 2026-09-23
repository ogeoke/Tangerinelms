<?php

$isVideo = $fileKind === 'video'; ?>

<label class="form-label fw-bold">
    <?= $isVideo ? 'Video File *' : '' ?>
</label>
<div class="knr-file-upload<?= $isVideo ? ' knr-video-upload' : '' ?>" data-content-id="<?= (int)$block['id'] ?>"
     data-has-existing="<?= $file ? '1' : '0' ?>"<?= $isVideo ? ' data-max-size="' . (int)$videoMaxBytes . '"' : '' ?>>
    <input type="file" id="<?= $krEscape($fileInputId) ?>" name="file"
           class="<?= $isVideo ? 'knr-file-input' : 'kr-file-input knr-file-input' ?>"
           data-content-id="<?= (int)$block['id'] ?>" accept="<?= $krEscape($accept) ?>" hidden/><label
            class="knr-file-empty-state<?= $file ? ' d-none' : '' ?>" for="<?= $krEscape($fileInputId) ?>" role="button"
            tabindex="0"><span class="knr-file-upload-icon"><i
                    data-lucide="cloud-upload"></i></span><strong><?= $select ?></strong><span>Drag and drop a <?= $isVideo ? 'video' : 'file' ?> here, or</span><span
                class="forma-button forma-button-v1 knr-file-browse"><?= $browse ?></span><small><?= $isVideo ? 'MP4, WebM, MOV • Maximum ' . $krEscape($videoMaxLabel) : 'PDF, DOC, DOCX, XLS, XLSX, PPT, PPTX, TXT, ZIP, JPG, PNG, GIF, CSV<br />Maximum file size: 50 MB' ?></small></label>
    <div class="knr-file-selected-state<?= $file ? '' : ' d-none' ?>"><span class="knr-selected-file-icon"><i
                                data-lucide="<?= $krEscape($file ? ($isVideo ? 'file-video' : $file['icon']) : 'file') ?>"></i></span><span
                class="knr-selected-file-details"><strong
                    class="knr-selected-file-name"><?= $krEscape($file['original_filename'] ?? '') ?></strong><small
                    class="knr-selected-file-meta"><?= $krEscape($file ? ($file['extension'] . ' • ' . $file['formatted_size']) : '') ?></small></span><span
                class="knr-selected-file-actions"><a
                    class="forma-button forma-button-v1 knr-file-download<?= $file ? '' : ' d-none' ?>"
                    href="<?= $krEscape($file['download_url'] ?? '#') ?>"><i
                                data-lucide="<?= $isVideo ? 'play' : 'download' ?>"></i> <?= $isVideo ? 'Preview / Play' : 'Download' ?></a><button
                    type="button"
                    class="forma-button forma-button-v1 knr-file-replace">Replace <?= $isVideo ? 'Video' : 'File' ?></button><button
                    type="button" class="knr-file-remove d-none"
                    title="Remove selected <?= $isVideo ? 'video' : 'file' ?>"><i
                        data-lucide="x"></i></button></span></div>
    <div class="knr-file-error" role="alert" aria-live="polite"></div>
</div>
