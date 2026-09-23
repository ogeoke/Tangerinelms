<?php
$e = static function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$date = !empty($logDetails['created_at']) ? Format::date($logDetails['created_at'], 'datetime', true) : '';
?>
<div class="audit-page audit-detail-page">
    <header class="audit-heading">
        <div><p class="audit-breadcrumb"><a
                        href="index.php?r=alms/lmslogger/show&amp;active_tab=<?= $e($logDetails['logtype'] . 'logs'); ?>">Audit
                    Logger</a> <span>›</span> Event #<?= (int)$logDetails['id']; ?></p>
            <h1>Log Details</h1></div>
    </header>
    <main class="audit-detail">
        <a class="audit-btn" href="javascript:history.back()"><i data-lucide="chevron-left"></i> Back to Logs</a>
        <section class="audit-detail__hero"><span class="audit-detail__mark"></span>
            <div><h2><?= $e($logDetails['action']); ?></h2>
                <p><?= $e($logDetails['event_type'] ?: ucfirst($logDetails['logtype']) . ' event'); ?></p>
                <time><i data-lucide="calendar"></i> <?= $e($date); ?></time>
            </div>
            <span class="audit-status audit-status--<?= $e($logDetails['severity']); ?>"><i></i><?= $e(ucfirst($logDetails['severity'])); ?></span>
        </section>
        <section class="audit-detail__cards">
            <article><i data-lucide="user-round"></i>
                <div><small>User</small><strong><?= $e($logDetails['userid']); ?></strong></div>
            </article>
            <article><i data-lucide="network"></i>
                <div><small>Source</small><strong><?= $e($logDetails['ip'] ?: 'Not recorded'); ?></strong><span>IP Address</span>
                </div>
                <button class="audit-copy" data-copy="<?= $e($logDetails['ip']); ?>" aria-label="Copy IP address"><i
                            data-lucide="copy"></i></button>
            </article>
            <article><i data-lucide="monitor"></i>
                <div>
                    <small>Client</small><strong><?= $e($logDetails['browser'] ?: 'Not recorded'); ?></strong><span><?= $e($logDetails['osplatform']); ?></span>
                </div>
            </article>
        </section>
        <section class="audit-detail__section"><h3>Event Details</h3>
            <dl>
                <div>
                    <dt>Action</dt>
                    <dd><?= $e($logDetails['action']); ?></dd>
                </div>
                <div>
                    <dt>Log Type</dt>
                    <dd><?= $e(ucfirst($logDetails['logtype'])); ?></dd>
                </div>
                <div>
                    <dt>Date &amp; Time</dt>
                    <dd><?= $e($date); ?></dd>
                </div>
                <div>
                    <dt>URL</dt>
                    <dd><?= $e($logDetails['url']); ?>
                        <button class="audit-copy" data-copy="<?= $e($logDetails['url']); ?>" aria-label="Copy URL"><i
                                    data-lucide="copy"></i> Copy
                        </button>
                    </dd>
                </div>
                <div>
                    <dt>Originating File</dt>
                    <dd><?= $e($logDetails['originatingfile']); ?>
                        <button class="audit-copy" data-copy="<?= $e($logDetails['originatingfile']); ?>"
                                aria-label="Copy originating file"><i data-lucide="copy"></i> Copy
                        </button>
                    </dd>
                </div>
            </dl>
        </section>
        <section class="audit-detail__section"><h3>Description</h3>
            <div class="audit-description"><?= nl2br($e(stripslashes((string)$logDetails['detail']))); ?></div>
        </section>
        <details class="audit-technical">
            <summary><span><i data-lucide="chevron-down"></i> Technical Information</span>
                <button type="button" class="audit-copy" data-copy-target="audit-debug"><i data-lucide="copy"></i> Copy
                </button>
            </summary>
            <pre id="audit-debug"><?= $e(str_replace('<br/>', "\n", stripslashes((string)$logDetails['debuginfo']))); ?></pre>
        </details>
        <div class="audit-detail__downloads"><a class="audit-btn audit-btn--primary"
                                                href="index.php?r=alms/lmslogger/downloadlog&amp;id=<?= (int)$logDetails['id']; ?>"><i
                        data-lucide="download"></i> Download Log as PDF</a><a class="audit-btn"
                                                                              href="index.php?r=alms/lmslogger/exportlogtext&amp;id=<?= (int)$logDetails['id']; ?>"><i
                        data-lucide="download"></i> Download Log as Text</a></div>
    </main>
</div>
