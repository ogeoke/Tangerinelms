<?php
$breadcrumbs = [
        ['label' => 'Support Desk', 'url' => 'index.php?r=alms/supportdesk/show'],
        ['label' => 'Settings']
];
echo getContentHeader('Support Desk', $breadcrumbs);
?>
<div class="supportdesk-dashboard supportdesk-settings">
    <?php
    $tabs = [
        'show' => ['url' => 'index.php?r=alms/supportdesk/show', 'label' => 'Tickets', 'icon' => 'ticket', 'perm' => 'view'],
        'createticket' => ['url' => 'index.php?r=alms/supportdesk/createticket', 'label' => 'Create New Ticket', 'icon' => 'circle-plus', 'perm' => 'add'],
        'categories' => ['url' => 'index.php?r=alms/supportdesk/categories', 'label' => 'Categories', 'icon' => 'layout-grid', 'perm' => 'manage_categories'],
        'settings' => ['url' => 'index.php?r=alms/supportdesk/settings', 'label' => 'Settings', 'icon' => 'settings', 'perm' => 'manage_settings'],
    ];
    ?>
    <nav class="supportdesk-actions" aria-label="Support Desk actions">
        <?php foreach ($tabs as $key => $tab): ?>
            <?php if (!checkPerm($tab['perm'], true, 'supportdesk', 'lms')) { continue; } ?>
            <a href="<?= $tab['url']; ?>" class="<?= $activeTab === $key ? 'is-active' : ''; ?>">
                <i data-lucide="<?= $tab['icon']; ?>" aria-hidden="true"></i><?= htmlspecialchars($tab['label']); ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <section class="supportdesk-ticket-list" aria-labelledby="support-emails-heading">
        <header class="supportdesk-ticket-list__header supportdesk-settings__header">
            <h2 id="support-emails-heading"><i data-lucide="mail" aria-hidden="true"></i> Manage Support Emails</h2>
            <button type="button" class="sd-btn sd-btn--primary sd-btn--sm" data-bs-toggle="modal"
                    data-bs-target="#supportEmailModal" data-id="" data-email=""
                    data-title="Add New Support Email"><i class="bi bi-plus-lg"></i> Add New Support Email
            </button>
        </header>
        <div class="supportdesk-table-wrap">
            <table class="table support-table support-categories-table" id="support-categories-table" width="100%">
                <thead>
                <tr>
                    <th>Email</th>
                    <th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php
                foreach ($supportEmails as $supportEmail) {
                    $email = htmlspecialchars($supportEmail['email'], ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr>
                        <td class="sd-rt-cell sd-rt-cell--subject">
                            <span class="sd-rt-subject"><?php echo $email; ?></span>
                        </td>
                        <td class="sd-rt-cell sd-rt-cell--actions">
                            <div class="sd-rt-actions">
                                <?php if ($supportEmail['email'] !== 'info@zercomsystems.com') { ?>
                                    <a href="#" class="sd-rt-action sd-rt-action--edit edit-category" data-bs-toggle="modal"
                                       data-bs-target="#supportEmailModal"
                                       data-id="<?php echo (int)$supportEmail['id']; ?>" data-email="<?php echo $email; ?>"
                                       data-title="Edit Support Email">
                                        <i data-lucide="pencil" title="Edit" aria-label="Edit"></i>
                                    </a>
                                    <?php echo Form::openForm('delete_email_form', 'index.php?r=alms/supportdesk/delemail', false, false, "multipart/form-data"); ?>
                                        <input type="hidden" name="email_id" value="<?php echo (int)$supportEmail['id']; ?>"/>
                                        <a href="javascript:void(0)" class="sd-rt-action sd-rt-action--delete delete-category" onclick="deleteEmail(this);">
                                            <i data-lucide="trash-2" title="Delete" aria-label="Delete"></i>
                                        </a>
                                    <?php echo Form::closeForm(); ?>
                                <?php } ?>
                            </div>
                        </td>
                    </tr>
                    <?php
                }
                ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="supportdesk-ticket-list supportdesk-settings-card" aria-labelledby="notifications-heading">
        <header class="supportdesk-ticket-list__header supportdesk-settings__header">
            <h2 id="notifications-heading"><i data-lucide="bell" aria-hidden="true"></i> Notification Recipients</h2>
        </header>
        <?php echo Form::openForm('notification_settings_form', 'index.php?r=alms/supportdesk/savesupportsettings', 'form-horizontal', false, 'multipart/form-data'); ?>
        <div class="supportdesk-settings__body">
            <div class="sd-cat-field">
                <label for="supportcc" class="sd-field-label">Additional CC Recipients</label>
                <input type="text" class="sd-control" name="supportcc" id="supportcc"
                       value="<?php echo htmlspecialchars($supportCC ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                       placeholder="support1@example.com, support2@example.com">
                <small class="sd-field__help">Comma-separated email addresses that receive copies of ticket
                    notifications, in addition to the Support Emails above.</small>
            </div>
        </div>
        <div class="sd-form-actions sd-form-actions--footer">
            <button type="submit" class="sd-btn sd-btn--primary"><i class="bi bi-save"></i> Save Settings</button>
        </div>
        <?php echo Form::closeForm(); ?>
    </section>

    <section class="supportdesk-ticket-list supportdesk-settings-card sd-ai-settings" aria-labelledby="suggestions-heading">
        <header class="supportdesk-ticket-list__header supportdesk-settings__header">
            <h2 id="suggestions-heading"><i data-lucide="lightbulb" aria-hidden="true"></i> Answer Suggestions</h2>
        </header>
        <?php echo Form::openForm('suggestion_settings_form', 'index.php?r=alms/supportdesk/savesuggestionsettings', 'form-horizontal', false, 'multipart/form-data'); ?>
        <div class="supportdesk-settings__body">
            <label class="sd-ai-row">
                <input type="checkbox" name="suggest_articles" value="1" <?php echo !empty($suggestArticles) ? 'checked' : ''; ?>>
                <span><strong>Suggest knowledge base articles on a ticket</strong>
                    <small>Agents who can reply see the articles of the knowledge base that match the ticket, found for the person who asked it. No AI is used.</small></span>
            </label>
            <label class="sd-ai-row">
                <input type="checkbox" name="ai_draft" value="1" <?php echo !empty($aiDraft) ? 'checked' : ''; ?>>
                <span><strong>Let agents ask AI for a draft reply</strong>
                    <small>AI writes a first draft from the matching articles only. The agent reads and edits it; nothing is sent by itself. The subject and the description of the ticket
                        (without e-mail addresses, phone numbers and web addresses) and the article passages are sent to the AI provider chosen in the AI settings, never a name.
                        It counts against the monthly AI allowance, and without AI the articles stay.
                        <?php echo empty($aiEngineReady) ? '<br><em>The AI engine is not active or not set up on this site, so no draft can be made yet.</em>' : ''; ?></small></span>
            </label>
            <div class="sd-cat-field">
                <label for="ai_draft_per_hour" class="sd-field-label">AI drafts per agent per hour</label>
                <input type="number" min="1" max="200" class="sd-control" name="ai_draft_per_hour" id="ai_draft_per_hour" value="<?php echo (int) ($aiDraftPerHour ?? 20); ?>">
            </div>
        </div>
        <div class="sd-form-actions sd-form-actions--footer">
            <button type="submit" class="sd-btn sd-btn--primary"><i class="bi bi-save"></i> Save Settings</button>
        </div>
        <?php echo Form::closeForm(); ?>
    </section>

    <!-- ==================== SUPPORT EMAIL MODAL ==================== -->
    <div class="modal fade" id="supportEmailModal" tabindex="-1" role="dialog"
         aria-labelledby="supportEmailModalTitle" aria-hidden="true" style="background: hsla(0, 0%, 90%, 0.584);">
        <div class="modal-dialog modal-dialog-centered modal-md p-5" role="document">
            <div class="modal-content">
                <div class="modal-header primary-bg secondary-text">
                    <h3 class="modal-title" id="supportEmailModalTitle">Add New Support Email</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <?php echo Form::openForm('create_support_email_form', 'index.php?r=alms/supportdesk/savesupportemail')
                        . Form::openElementSpace(); ?>
                <div class="modal-body">
                    <input type="hidden" name="email_id" id="iemail_id" value=""/>
                    <div class="sd-cat-field">
                        <label for="email" class="sd-field-label">Email <span class="required">*</span></label>
                        <input type="text" class="sd-control" name="email" id="iemail" value="" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" id="saveButton" class="sd-btn sd-btn--primary">Save changes</button>
                    <button type="button" class="sd-btn sd-btn--ghost" data-bs-dismiss="modal">Close</button>
                    <div id="loading_div" class="dialog_loading_msg hidden"><span style="float:left;">Processing please wait ...</span>
                    </div>
                </div>
                <?php echo Form::closeElementSpace() . Form::CloseForm(); ?>
            </div>
        </div>
    </div>
</div>
