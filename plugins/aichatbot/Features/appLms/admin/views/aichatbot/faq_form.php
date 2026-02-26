<div class="content-header">
    <div class="row align-items-center mb-3">
        <div class="col-md-6">
            <h2 class="mb-0 header-title">
                <i class="fa fa-question-circle"></i>
                <?php echo isset($faq) ? 'Edit FAQ' : 'Create FAQ'; ?>
            </h2>
        </div>
        <div class="col-md-6 text-right">
            <a href="index.php?r=alms/aichatbot/faqs"
               class="forma-button forma-button-v1">
                <i class="fa fa-arrow-left"></i>
                Back to FAQs
            </a>
        </div>
    </div>
</div>

<hr>

<div class="box">
    <div class="box-body">

        <?php echo Form::openForm('faq_create_form', 'index.php?r=alms/aichatbot/faqsavesubmit', false, false, "multipart/form-data") ?>

            <?php if (!empty($faq['id'])): ?>
                <input type="hidden" name="id"
                       value="<?php echo $faq['id']; ?>">
            <?php endif; ?>

            <div class="form-group mb-3">
                <label><strong>Question</strong></label>
                <textarea name="question"
                          class="form-control"
                          rows="3"
                          required><?php echo htmlspecialchars($faq['question'] ?? ''); ?></textarea>
            </div>

            <div class="form-group mb-3">
                <label><strong>Answer</strong></label>
                <textarea name="answer"
                          class="form-control"
                          rows="6"
                          required><?php echo htmlspecialchars($faq['answer'] ?? ''); ?></textarea>
            </div>

            <div class="form-group mb-4">
                <label><strong>Status</strong></label>
                <select name="status" class="form-control">
                    <option value="draft"
                        <?php echo (isset($faq['status']) && $faq['status'] === 'draft') ? 'selected' : ''; ?>>
                        Draft
                    </option>
                    <option value="published"
                        <?php echo (isset($faq['status']) && $faq['status'] === 'published') ? 'selected' : ''; ?>>
                        Published
                    </option>
                </select>
            </div>

            <div class="text-right">
                <a href="index.php?r=alms/aichatbot/faqs"
                   class="forma-button forma-button-v1">
                    Cancel
                </a>

                <button type="submit"
                        class="forma-button">
                    <i class="fa fa-save"></i>
                    Save FAQ
                </button>
            </div>

        <?php echo Form::closeForm(); ?>

    </div>
</div>