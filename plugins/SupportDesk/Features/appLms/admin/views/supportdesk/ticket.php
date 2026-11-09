<?php
    // Administrator Profile permissions (see SupportdeskAlmsController::can()).
    $canMod = checkPerm('manage_tickets', true, 'supportdesk', 'lms');
    $canDel = checkPerm('del', true, 'supportdesk', 'lms');
    $uploadDir =Tangerine365\lib\Get::abs_path('') . str_replace('\\', '/', _folder_files_ . '/' . _folder_files_app_ . '/tickets/' . $ticket['ticket_id'] . '/');
    $absUploadDir = str_replace('\\', '/', _files_app_ . '/tickets/' . $ticket['ticket_id']);

    if (!function_exists('sdFormatFileSize')) {
        function sdFormatFileSize($bytes)
        {
            if (!is_numeric($bytes) || $bytes <= 0) {
                return '—';
            }
            $units = ['B', 'KB', 'MB', 'GB'];
            $i = 0;
            $bytes = (float) $bytes;
            while ($bytes >= 1024 && $i < count($units) - 1) {
                $bytes /= 1024;
                $i++;
            }
            return round($bytes, 1) . ' ' . $units[$i];
        }
    }

    $priorityClass = 'p-' . strtolower($ticket['priority']);
    $statusClass = 's-' . strtolower(str_replace(' ', '-', $ticket['status']));
    $sla = SupportdeskHelper::slaStatus($ticket['due_date'] ?? null, $ticket['status']);

    $auditIcons = [
        'created' => ['bi-clipboard-check', 'green'],
        'viewed' => ['bi-eye', 'blue'],
        'status_changed' => ['bi-arrow-left-right', 'blue'],
        'priority_changed' => ['bi-flag', 'orange'],
        'category_changed' => ['bi-folder2', 'blue'],
        'due_date_changed' => ['bi-calendar-event', 'orange'],
        'reopened' => ['bi-arrow-counterclockwise', 'green'],
        'closed' => ['bi-x-circle', 'gray'],
        'resolved' => ['bi-check-circle', 'green'],
        'reply_added' => ['bi-chat-dots', 'blue'],
        'attachment_uploaded' => ['bi-paperclip', 'blue'],
        'deleted' => ['bi-trash', 'red'],
    ];
?>
<div class="sd-ticket-view">

    <?php
    $breadcrumbs = [
        ['label' => 'Support Desk', 'url' => 'index.php?r=alms/supportdesk/show'],
        ['label' => 'Ticket View']
    ];
    echo getContentHeader(
        'Support Desk',
        $breadcrumbs,
        'Ticket #' . $ticket['ticket_id'],
        [
            [
                'label' => 'Back to List',
                'url' => 'index.php?r=alms/supportdesk/show',
                'icon' => '<i class="bi bi-arrow-left"></i>',
                'class' => 'forma-button forma-button-v1 btn-sm',
            ],
        ]
    );
    ?>

    <!-- ==================== HERO CARD ==================== -->
    <div class="sd-card sd-tv-hero">
        <div class="sd-tv-hero__icon"><i class="bi bi-clipboard2-pulse"></i></div>
        <div class="sd-tv-hero__main">
            <h2 class="sd-tv-hero__subject"><?php echo $ticket['subject']; ?></h2>
            <div class="sd-tv-hero__badges">
                <span class="sd-badge sd-badge--priority sd-badge--<?php echo $priorityClass; ?>">
                    <i class="bi bi-flag"></i> <?php echo $ticket['priority']; ?>
                </span>
                <span class="sd-badge sd-badge--status sd-badge--<?php echo $statusClass; ?>">
                    <i class="bi bi-circle"></i> <?php echo $ticket['status']; ?>
                </span>
            </div>
        </div>
        <div class="sd-tv-hero__id">
            <span class="sd-tv-hero__id-label">Ticket ID</span>
            <span class="sd-tv-hero__id-value">#<?php echo $ticket['ticket_id']; ?></span>
        </div>
    </div>

    <!-- ==================== TABS ==================== -->
    <div class="sd-tabs" role="tablist">
        <button type="button" class="sd-tab is-active" data-tab-target="sd-tab-overview" role="tab"
                aria-selected="true">Overview</button>
        <button type="button" class="sd-tab" data-tab-target="sd-tab-conversations" role="tab"
                aria-selected="false">Conversations
            <?php if (!empty($ticket['responses'])): ?>
                <span class="sd-tab__count"><?php echo count($ticket['responses']); ?></span>
            <?php endif; ?>
        </button>
        <button type="button" class="sd-tab" data-tab-target="sd-tab-activity" role="tab"
                aria-selected="false">Activity Log
            <?php if (!empty($ticket['audit_logs'])): ?>
                <span class="sd-tab__count"><?php echo count($ticket['audit_logs']); ?></span>
            <?php endif; ?>
        </button>
    </div>

    <!-- ==================== OVERVIEW TAB ==================== -->
    <div class="sd-tabpanel is-active" id="sd-tab-overview">
        <div class="row g-4">
            <!-- ============ LEFT COLUMN ============ -->
            <div class="col-lg-4 col-md-5">
                <div class="sd-card sd-card--stack">
                    <div class="sd-card__header">
                        <div class="sd-card__header-icon"><i class="bi bi-info-circle"></i></div>
                        <h3 class="sd-card__title">Ticket Information</h3>
                    </div>
                    <div class="sd-card__body sd-info">

                        <div class="sd-info__row">
                            <span class="sd-info__icon"><i class="bi bi-person"></i></span>
                            <span class="sd-info__label">Created By</span>
                            <span class="sd-info__value"><?php echo ucwords($ticket['ticket_owner']); ?></span>
                        </div>

                        <div class="sd-info__row">
                            <span class="sd-info__icon"><i class="bi bi-people"></i></span>
                            <span class="sd-info__label">Requested By</span>
                            <span class="sd-info__value"><?php echo !empty($ticket['requested_by_name']) ? ucwords($ticket['requested_by_name']) : ucwords($ticket['ticket_owner']); ?></span>
                        </div>

                        <div class="sd-info__row">
                            <span class="sd-info__icon"><i class="bi bi-folder2"></i></span>
                            <span class="sd-info__label">Category</span>
                            <span class="sd-info__value">
                                <?php echo $ticket['category_name']; ?>
                                <?php if (isSpecialUser()) { ?>
                                    <button type="button" class="sd-icon-btn" data-bs-toggle="modal" data-bs-target="#changeCategoryModal" title="Change Category" aria-label="Change Category">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                <?php } ?>
                            </span>
                        </div>

                        <div class="sd-info__row">
                            <span class="sd-info__icon"><i class="bi bi-flag"></i></span>
                            <span class="sd-info__label">Priority</span>
                            <span class="sd-info__value">
                                <span class="sd-badge sd-badge--priority sd-badge--<?php echo $priorityClass; ?>"><?php echo $ticket['priority']; ?></span>
                                <?php if (isSpecialUser()) { ?>
                                    <button type="button" class="sd-icon-btn" data-bs-toggle="modal" data-bs-target="#changePriorityModal" title="Change Priority" aria-label="Change Priority">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                <?php } ?>
                            </span>
                        </div>

                        <div class="sd-info__row">
                            <span class="sd-info__icon"><i class="bi bi-check-circle"></i></span>
                            <span class="sd-info__label">Status</span>
                            <span class="sd-info__value">
                                <span class="sd-badge sd-badge--status sd-badge--<?php echo $statusClass; ?>"><?php echo $ticket['status']; ?></span>
                            </span>
                        </div>

                        <?php if (!empty($ticket['resolution_summary'])) { ?>
                            <div class="sd-info__row">
                                <span class="sd-info__icon"><i class="bi bi-clipboard2-check"></i></span>
                                <span class="sd-info__label">Resolution</span>
                                <span class="sd-info__value"><?php echo SupportdeskHelper::sanitizeRichText($ticket['resolution_summary']); ?></span>
                            </div>
                        <?php } ?>

                        <div class="sd-info__row">
                            <span class="sd-info__icon"><i class="bi bi-calendar3"></i></span>
                            <span class="sd-info__label">Opened Date</span>
                            <span class="sd-info__value"><?php echo date('d M, Y', strtotime($ticket['created_at'])); ?></span>
                        </div>

                        <div class="sd-info__row">
                            <span class="sd-info__icon"><i class="bi bi-calendar-event"></i></span>
                            <span class="sd-info__label">Reported On</span>
                            <span class="sd-info__value"><?php echo date('d M, Y', strtotime(!empty($ticket['reported_on']) ? $ticket['reported_on'] : $ticket['created_at'])); ?></span>
                        </div>

                        <?php if (!empty($ticket['due_date'])) { ?>
                            <div class="sd-info__row">
                                <span class="sd-info__icon"><i class="bi bi-calendar-event"></i></span>
                                <span class="sd-info__label">Due Date</span>
                                <span class="sd-info__value">
                                    <?php echo date('d M, Y h:i A', strtotime($ticket['due_date'])); ?>
                                    <?php if (!empty($sla['label'])) { ?>
                                        <span class="sd-sla <?php echo $sla['class']; ?>"><?php echo $sla['label']; ?></span>
                                    <?php } ?>
                                </span>
                            </div>
                        <?php } ?>

                        <div class="sd-info__row">
                            <span class="sd-info__icon"><i class="bi bi-chat-dots"></i></span>
                            <span class="sd-info__label">Last Reply</span>
                            <span class="sd-info__value"><?php echo !empty($ticket['last_reply']) ? date('d M, Y h:i A', strtotime($ticket['last_reply'])) : '-'; ?></span>
                        </div>

                        <div class="sd-info__row">
                            <span class="sd-info__icon"><i class="bi bi-person-check"></i></span>
                            <span class="sd-info__label">Last Updated By</span>
                            <span class="sd-info__value"><?php echo !empty($ticket['last_updated_by_name']) ? $ticket['last_updated_by_name'] : '-'; ?></span>
                        </div>

                        <div class="sd-info__row">
                            <span class="sd-info__icon"><i class="bi bi-arrow-clockwise"></i></span>
                            <span class="sd-info__label">Last Updated</span>
                            <span class="sd-info__value"><?php echo !empty($ticket['updated_at']) ? date('d M, Y h:i A', strtotime($ticket['updated_at'])) : '-'; ?></span>
                        </div>
                    </div>

                    <div class="sd-card__footer sd-actions">
                        <?php
                        if ($ticket['status'] == 'Closed') {
                            echo Form::openForm('reopen_ticket_form', 'index.php?r=alms/supportdesk/updateticket', false, false, "multipart/form-data", 'style="display: inline-block;"')
                                . '<input type="hidden" name="action" value="reopen_ticket"/>
                                <input type="hidden" name="ticket_id" value="' . $ticket['ticket_id'] . '"/>
                                <button type="submit" class="sd-btn sd-btn--primary sd-btn--block"
                                        onclick="return confirm(\'Are you sure you want to Re-open this ticket?\');"><i
                                        class="bi bi-arrow-counterclockwise me-2"></i>Re-open Ticket
                                </button>'
                                . Form::closeForm();
                        } else {
                            echo Form::openForm('close_ticket_form', 'index.php?r=alms/supportdesk/updateticket', false, false, "multipart/form-data", 'style="display: inline-block;"')
                                . '<input type="hidden" name="action" value="close_ticket"/>
                                <input type="hidden" name="ticket_id" value="' . $ticket['ticket_id'] . '"/>
                                <button type="submit" class="sd-btn sd-btn--primary sd-btn--block"
                                        onclick="return confirm(\'Are you sure you want to close this ticket?\');"><i
                                        class="bi bi-check-lg me-2"></i>Close Ticket
                                </button>'
                                . Form::closeForm();
                        }

                        $current_time = time();
                        $ticket_creation_time = strtotime($ticket['created_at']);
                        $time_difference = $current_time - $ticket_creation_time;

                        if ($canDel && empty($ticket['responses']) && $time_difference < 3600) {
                            echo Form::openForm('delete_ticket_form', 'index.php?r=alms/supportdesk/deleteticket', false, false, "multipart/form-data", 'style="display: inline-block;"')
                                . '<input type="hidden" name="ticket_id" value="' . $ticket['ticket_id'] . '"/>
                                <button type="submit" class="sd-btn sd-btn--danger sd-btn--block"
                                        onclick="return confirm(\'Are you sure you want to delete this ticket?\');"><i
                                        class="bi bi-trash me-2"></i>Delete Ticket
                                </button>'
                                . Form::closeForm();
                        }
                        ?>
                    </div>
                </div>
            </div>

            <!-- ============ RIGHT COLUMN ============ -->
            <div class="col-lg-8 col-md-7">
                <!-- Description -->
                <div class="sd-card sd-card--stack sd-description-card sd-card--action-header">
                    <div class="sd-card__header">
                        <div class="sd-card__head-left">
                            <div class="sd-card__header-icon"><i class="bi bi-file-text"></i></div>
                            <h3 class="sd-card__title">Description</h3>
                        </div>
                        <?php if ($ticket['status'] != 'Closed') { ?>
                            <button type="button" class="sd-btn sd-btn--primary sd-btn--sm sd-reply-open"
                                    data-bs-toggle="modal" data-bs-target="#replyTicketModal">
                                <i class="bi bi-reply me-1"></i> Reply Ticket
                            </button>
                        <?php } ?>
                    </div>
                    <div class="sd-card__body">
                        <div class="sd-description-scroll">
                            <div class="sd-description-scroll__content"><?php echo SupportdeskHelper::sanitizeRichText($ticket['description']); ?></div>
                        </div>
                        <span class="sd-description-scroll__hint"><i class="bi bi-arrow-down"></i> Scroll for more</span>
                    </div>
                </div>


                <!-- Suggested answers (agents who may reply): knowledge base articles, and an optional AI draft -->
                <?php if ($ticket['status'] != 'Closed' && checkPerm('reply', true, 'supportdesk', 'lms') && SupportdeskAssistant::articlesOn()) {
                    $sdTicketId = rawurlencode((string) $ticket['ticket_id']); ?>
                    <div class="sd-card sd-card--stack sd-suggest" id="sdSuggest"
                         data-url="ajax.adm_server.php?r=alms/supportdesk/suggest&amp;id=<?php echo $sdTicketId; ?>"
                         data-draft-url="ajax.adm_server.php?r=alms/supportdesk/draftreply"
                         data-ticket="<?php echo htmlspecialchars((string) $ticket['ticket_id'], ENT_QUOTES); ?>"
                         data-signature="<?php echo htmlspecialchars((string) Util::getSignature(), ENT_QUOTES); ?>">
                        <div class="sd-card__header">
                            <div class="sd-card__head-left">
                                <div class="sd-card__header-icon"><i class="bi bi-lightbulb"></i></div>
                                <h3 class="sd-card__title">Suggested answers</h3>
                            </div>
                            <button type="button" class="sd-btn sd-btn--outline sd-btn--sm" id="sdDraftBtn" hidden>
                                <i class="bi bi-stars me-1"></i> Draft a reply with AI
                            </button>
                        </div>
                        <div class="sd-card__body">
                            <p class="sd-suggest__note" id="sdSuggestNote">Looking in the knowledge base...</p>
                            <ul class="sd-suggest__list" id="sdSuggestList"></ul>
                        </div>
                    </div>
                <?php } ?>

                <!-- Attachments -->
                <?php if (!empty($ticket['attachments'])) { ?>
                    <div class="sd-card sd-card--stack">
                        <div class="sd-card__header">
                            <div class="sd-card__header-icon"><i class="bi bi-paperclip"></i></div>
                            <h3 class="sd-card__title">Attachments</h3>
                        </div>
                        <div class="sd-card__body">
                            <div class="sd-attach-list">
                                <?php foreach ($ticket['attachments'] as $indx => $attachment) {
                                    $file_parts = explode('.', $attachment);
                                    $f_ext = (count($file_parts) > 1) ? strtolower($file_parts[1]) : 'unknown';
                                    $isImage = in_array($f_ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                                    $displayName = $attachment;
                                    $dashPos = strpos($displayName, '-');
                                    if ($dashPos !== false) {
                                        $displayName = substr($displayName, $dashPos + 1);
                                    }
                                    $fileSize = @filesize($absUploadDir . '/' . $attachment);
                                    $sizeLabel = sdFormatFileSize($fileSize);
                                    $fileUrl = $uploadDir . $attachment;
                                    $iconClass = $isImage ? 'bi-file-earmark-image' : ($f_ext === 'pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark');
                                    ?>
                                    <div class="sd-attach">
                                        <div class="sd-attach__thumb">
                                            <?php if ($isImage) { ?>
                                                <img src="<?php echo $fileUrl; ?>" alt="<?php echo htmlspecialchars($displayName); ?>">
                                            <?php } else { ?>
                                                <i class="bi <?php echo $iconClass; ?>"></i>
                                            <?php } ?>
                                        </div>
                                        <div class="sd-attach__info">
                                            <span class="sd-attach__name" title="<?php echo htmlspecialchars($displayName); ?>"><?php echo htmlspecialchars($displayName); ?></span>
                                            <span class="sd-attach__meta"><?php echo strtoupper($f_ext); ?> &middot; <?php echo $sizeLabel; ?></span>
                                        </div>
                                        <a class="sd-attach__download" href="<?php echo $fileUrl; ?>" download="<?php echo $attachment; ?>" title="Download" aria-label="Download">
                                            <i class="bi bi-download"></i>
                                        </a>
                                    </div>
                                <?php } ?>
                            </div>
                        </div>
                    </div>
                <?php } ?>

                <!-- Closed banner OR Reply card -->
                <?php if ($ticket['status'] == 'Closed') { ?>
                    <?php echo Form::openForm('reopen_ticket_form2', 'index.php?r=alms/supportdesk/updateticket', false, false, "multipart/form-data") ?>
                    <input type="hidden" name="action" value="reopen_ticket"/>
                    <input type="hidden" name="ticket_id" value="<?php echo $ticket['ticket_id']; ?>"/>
                    <div class="sd-card sd-card--closed">
                        <div class="sd-card--closed__icon"><i class="bi bi-lock-fill"></i></div>
                        <div class="sd-card--closed__text">
                            <strong>This ticket is closed.</strong>
                            <span>Do you want to reopen it?</span>
                        </div>
                        <button type="submit" class="sd-btn sd-btn--primary"
                                onclick="return confirm('Are you sure you want to Re-open this ticket?');">
                            <i class="bi bi-arrow-counterclockwise me-2"></i>Re-Open
                        </button>
                    </div>
                    <?php echo Form::closeForm(); ?>
                <?php } ?>
            </div>
        </div>
    </div>

    <!-- ==================== CONVERSATIONS TAB ==================== -->
    <div class="sd-tabpanel" id="sd-tab-conversations">
        <div class="sd-card sd-card--stack sd-card--action-header">
            <div class="sd-card__header">
                <div class="sd-card__head-left">
                    <div class="sd-card__header-icon"><i class="bi bi-chat-left-text"></i></div>
                    <h3 class="sd-card__title">Conversations</h3>
                </div>
                <?php if ($ticket['status'] != 'Closed') { ?>
                    <button type="button" class="sd-btn sd-btn--primary sd-btn--sm sd-reply-open"
                            data-bs-toggle="modal" data-bs-target="#replyTicketModal">
                        <i class="bi bi-reply me-1"></i> Reply Ticket
                    </button>
                <?php } ?>
            </div>
            <div class="sd-card__body">
                <?php if (!empty($ticket['responses'])) { ?>
                    <div class="sd-timeline sd-timeline--conv">
                        <?php foreach ($ticket['responses'] as $response) {
                            $roleIsUser = ($response['user_type'] == 'User');
                            ?>
                            <div class="sd-timeline__item">
                                <span class="sd-timeline__dot"></span>
                                <div class="sd-msgcard">
                                    <div class="sd-msgcard__head">
                                        <img class="sd-avatar" src="<?php echo getUserProfilePicture($response['user_id']); ?>" alt="">
                                        <div class="sd-msgcard__meta">
                                            <span class="sd-msgcard__name"><?php echo $response['responder_name']; ?></span>
                                            <?php if (!empty($response['is_internal'])) { ?>
                                                <span class="sd-badge sd-badge--internal">
                                                    <i class="bi bi-incognito me-1"></i>Internal note
                                                </span>
                                            <?php } ?>
                                            <span class="sd-badge sd-badge--role sd-badge--<?php echo $roleIsUser ? 'requester' : 'agent'; ?>">
                                                <?php echo $roleIsUser ? 'Requester' : 'Agent'; ?>
                                            </span>
                                        </div>
                                        <span class="sd-msgcard__time"><?php echo date('d M Y, h:i A', strtotime($response['created_at'])); ?></span>
                                    </div>
                                    <div class="sd-msgcard__body"><?php echo SupportdeskHelper::sanitizeRichText($response['response']); ?></div>
                                    <?php if (!empty($response['attachments'])) { ?>
                                        <div class="sd-msgcard__files">
                                            <?php foreach ($response['attachments'] as $indx => $attachment) {
                                                $file_parts = explode('.', $attachment);
                                                $f_ext = (count($file_parts) > 1) ? $file_parts[1] : 'unknown';
                                                ?>
                                                <a href="<?php echo $uploadDir . $attachment; ?>" download="<?php echo $attachment; ?>"
                                                   class="sd-msgcard__file">
                                                    <i class="bi bi-paperclip"></i> File-<?php echo $indx + 1; ?>.<?php echo $f_ext; ?>
                                                </a>
                                            <?php } ?>
                                        </div>
                                    <?php } ?>
                                </div>
                            </div>
                        <?php } ?>
                    </div>
                    <div class="sd-milestone">
                        <div class="sd-milestone__icon"><i class="bi bi-clipboard2-check"></i></div>
                        <div class="sd-milestone__text">
                            <strong>Ticket Created</strong>
                            <span><?php echo date('d M Y, h:i A', strtotime($ticket['created_at'])); ?></span>
                        </div>
                    </div>
                <?php } else { ?>
                    <div class="sd-empty">
                        <i class="bi bi-chat-dots"></i>
                        <p>No conversations yet.</p>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>

    <!-- ==================== ACTIVITY LOG TAB ==================== -->
    <div class="sd-tabpanel" id="sd-tab-activity">
        <div class="sd-card sd-card--stack">
            <div class="sd-card__header">
                <div class="sd-card__header-icon"><i class="bi bi-activity"></i></div>
                <h3 class="sd-card__title">Activity Log</h3>
            </div>
            <div class="sd-card__body">
                <?php if (!empty($ticket['audit_logs'])) { ?>
                    <div class="sd-timeline sd-timeline--audit">
                        <?php
                        $lastDate = '';
                        foreach ($ticket['audit_logs'] as $log) {
                            $logDate = date('Y-m-d', strtotime($log['created_at']));
                            $showDateSeparator = ($logDate !== $lastDate);
                            $lastDate = $logDate;

                            $auditKey = !empty($log['action']) && isset($auditIcons[$log['action']]) ? $log['action'] : 'status_changed';
                            $auditIcon = $auditIcons[$auditKey][0];
                            $auditColor = $auditIcons[$auditKey][1];

                            $actorName = !empty($log['user_name']) ? $log['user_name'] : 'System';
                            $actorRole = !empty($log['user_role']) ? $log['user_role'] : 'User';
                            $oldVal = $log['old_value'];
                            $newVal = $log['new_value'];
                            $showChange = is_string($oldVal) && is_string($newVal) && $oldVal !== '' && $newVal !== '';
                            ?>
                            <?php if ($showDateSeparator) { ?>
                                <div class="sd-audit-separator">
                                    <span><?php echo date('d M Y', strtotime($log['created_at'])); ?></span>
                                </div>
                            <?php } ?>
                            <div class="sd-timeline__item sd-timeline__item--audit">
                                <div class="sd-msgcard sd-msgcard--audit">
                                    <div class="sd-msgcard__head sd-msgcard__head--audit">
                                        <span class="sd-audit-dot sd-audit-dot--<?php echo $auditColor; ?>"><i class="bi <?php echo $auditIcon; ?>"></i></span>
                                        <img class="sd-avatar sd-avatar--sm" src="<?php echo getUserProfilePicture($log['user_id']); ?>" alt="">
                                        <div class="sd-msgcard__meta">
                                            <span class="sd-msgcard__name"><?php echo htmlspecialchars($actorName); ?></span>
                                            <span class="sd-badge sd-badge--role sd-badge--<?php echo strtolower($actorRole); ?>"><?php echo htmlspecialchars($actorRole); ?></span>
                                        </div>
                                        <span class="sd-msgcard__time"><?php echo date('d M Y, h:i A', strtotime($log['created_at'])); ?></span>
                                    </div>
                                    <div class="sd-msgcard__body">
                                        <p class="sd-audit-action"><?php echo htmlspecialchars($log['description'] ?: $log['action']); ?></p>
                                        <?php if ($showChange) { ?>
                                            <div class="sd-audit-change">
                                                <span class="sd-audit-change__old"><?php echo htmlspecialchars($oldVal); ?></span>
                                                <i class="bi bi-arrow-right"></i>
                                                <span class="sd-audit-change__new"><?php echo htmlspecialchars($newVal); ?></span>
                                            </div>
                                        <?php } ?>
                                        <?php if (!empty($log['ip_address'])) { ?>
                                            <span class="sd-audit-ip">IP: <?php echo htmlspecialchars($log['ip_address']); ?></span>
                                        <?php } ?>
                                    </div>
                                </div>
                            </div>
                        <?php } ?>
                    </div>
                <?php } else { ?>
                    <div class="sd-empty">
                        <i class="bi bi-activity"></i>
                        <p>No activity recorded yet.</p>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>

    <!-- ==================== REPLY MODAL ==================== -->
    <div class="modal fade" id="replyTicketModal" tabindex="-1" role="dialog" aria-labelledby="replyTicketModalTitle" aria-hidden="true" style="background: hsla(0, 0%, 90%, 0.584);">
        <div class="modal-dialog modal-dialog-centered modal-lg p-5" role="document">
            <div class="modal-content">
                <div class="modal-header primary-bg secondary-text">
                    <h3 class="modal-title" id="replyTicketModalTitle">Reply Ticket</h3>
                    <button type="button" class="btn-close sd-modal-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <?php echo Form::openForm('reply_ticket_form', 'index.php?r=alms/supportdesk/replyticket&id=' . $ticket['ticket_id'], false, false, "multipart/form-data")
                    . Form::openElementSpace(); ?>
                    <div class="modal-body">
                        <input type="hidden" name="ticket_id" value="<?php echo $ticket['ticket_id']; ?>"/>
                        <div class="sd-reply-field">
                            <label for="description" class="sd-field-label">Response</label>
                            <?php echo Form::getInputTextarea('description', 'description', '', 'sd-deferred-editor', 7, 52); ?>
                        </div>
                        <div class="sd-reply-field">
                            <label for="status" class="sd-field-label">Status <span class="required">*</span></label>
                            <select class="sd-control sd-select" name="status" id="status" required>
                                <?php
                                $replyStatuses = isSpecialUser()
                                    ? ['In Progress', 'Waiting for Customer', 'Resolved', 'Closed']
                                    : ['In Progress', 'Resolved', 'Closed'];
                                foreach ($replyStatuses as $status) {
                                    $selected = ($ticket['status'] == $status ? 'selected' : '');
                                    echo "<option value=\"{$status}\" {$selected}>{$status}</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <?php if (isSpecialUser()) { ?>
                            <div class="sd-reply-field sd-resolution-field" id="resolutionSummaryField" style="display: none;">
                                <label for="resolution_summary" class="sd-field-label">Resolution Summary <span class="required">*</span></label>
                                <?php echo Form::getInputTextarea('resolution_summary', 'resolution_summary', '', 'sd-deferred-editor', 7, 52); ?>
                                <small class="sd-field__help">Required when marking the ticket as Resolved. This summary is visible to the requester.</small>
                            </div>
                            <div class="sd-reply-field sd-internal-field">
                                <label class="sd-checkbox">
                                    <input type="checkbox" name="is_internal" value="1" id="is_internal"/>
                                    <span>Internal note (visible to staff only, no email sent to requester)</span>
                                </label>
                            </div>
                        <?php } ?>
                        <div class="sd-reply-field">
                            <div id="file-upload-container" class="sd-attachments">
                                <div class="sd-dropzone" id="sd-dropzone" role="button" tabindex="0"
                                     aria-label="Upload attachments. Drag and drop files here or click to browse.">
                                    <input type="file" class="ticket-attachment" id="attachment"
                                           name="attachment[]" accept=".jpeg,.jpg,.png,.pdf" multiple/>
                                    <span class="sd-dropzone__icon"><i class="bi bi-cloud-upload"></i></span>
                                    <p class="sd-dropzone__title"><strong>Drag and drop files here or click to browse</strong></p>
                                    <p class="sd-dropzone__meta">Allowed: JPG, JPEG, PNG and PDF &nbsp;&middot;&nbsp; Maximum size: 5MB each</p>
                                </div>
                                <div id="sd-selected-files" class="sd-selected-files"></div>
                                <div class="sd-attach-actions">
                                    <span id="sd-file-counter" class="sd-file-counter">0 / 5 files</span>
                                    <button type="button" class="sd-btn sd-btn--outline sd-btn--sm" id="add-attachment-btn">
                                        <i class="bi bi-paperclip"></i> Add More Files
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="sd-btn sd-btn--primary">Reply Ticket</button>
                        <button type="button" class="sd-btn sd-btn--ghost" data-bs-dismiss="modal">Cancel</button>
                    </div>
                <?php echo Form::closeElementSpace() . Form::CloseForm(); ?>
            </div>
        </div>
    </div>

</div>

<?php if (isSpecialUser()) { ?>
<div class="modal fade" id="changeCategoryModal" tabindex="-1" role="dialog" aria-labelledby="changeCategoryModalTitle" aria-hidden="true" style="background: hsla(0, 0%, 90%, 0.584);">
    <div class="modal-dialog modal-dialog-centered modal-md p-5" role="document">
        <div class="modal-content">
            <div class="modal-header primary-bg secondary-text">
            <h3 class="modal-title text-center" id="changeCategoryModalTitle">Change Category</h3>
            </div>
            <?php echo Form::openForm('create_category_form', 'index.php?r=alms/supportdesk/updateticket')
                . Form::openElementSpace(); ?>
                <div class="modal-body">
                    <input type="hidden" name="action" value="change_category"/>
                    <input type="hidden" name="ticket_id" id="iticket_id" value="<?php echo $ticket['ticket_id']; ?>"/>
                    <div class="form-group">
                        <label for="category_id">Select Category</label>
                        <select class="form-select" name="category_id" id="category_id" required>
                            <option value="">Select Category</option>
                            <?php
                            if (!empty($categories)) {
                                foreach ($categories as $category) {
                                    $selected = $ticket['category_id'] == $category['id'] ? 'selected' : '';
                                    echo "<option value=\"{$category['id']}\" {$selected}>{$category['category_name']}</option>";
                                }
                            }
                            ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" id="saveButton" class="forma-button">Save changes</button>
                    <button type="button" class="forma-button__action forma-delete" data-bs-dismiss="modal">Close</button>
                </div>
            <?php  echo Form::closeElementSpace() . Form::CloseForm(); ?>
        </div>
    </div>
</div>

<div class="modal fade" id="changePriorityModal" tabindex="-1" role="dialog" aria-labelledby="changePriorityModalTitle" aria-hidden="true" style="background: hsla(0, 0%, 90%, 0.584);">
    <div class="modal-dialog modal-dialog-centered modal-md p-5" role="document">
        <div class="modal-content">
            <div class="modal-header primary-bg secondary-text">
            <h3 class="modal-title text-center" id="changePriorityModalTitle">Change Priority</h3>
            </div>
            <?php echo Form::openForm('create_category_form', 'index.php?r=alms/supportdesk/updateticket')
                . Form::openElementSpace(); ?>
                <div class="modal-body">
                    <input type="hidden" name="action" value="change_priority"/>
                    <input type="hidden" name="ticket_id" id="iticket_id" value="<?php echo $ticket['ticket_id']; ?>"/>
                    <div class="form-group">
                        <label for="priority">Select Priority</label>
                        <select class="form-select" name="priority" id="priority" required>
                            <option value="">Select Priority</option>
                            <?php
                                $priorities = ['Low', 'Medium', 'High', 'Urgent'];
                    foreach ($priorities as $priority) {
                        $selected = $ticket['priority'] == $priority ? 'selected' : '';
                        echo "<option value=\"{$priority}\" {$selected}>{$priority}</option>";
                    }
                            ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" id="saveButton" class="forma-button">Save changes</button>
                    <button type="button" class="forma-button__action forma-delete" data-bs-dismiss="modal">Close</button>
                </div>
            <?php  echo Form::closeElementSpace() . Form::CloseForm(); ?>
        </div>
    </div>
</div>
<?php } ?>
