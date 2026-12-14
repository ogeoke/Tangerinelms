<?php
/**
 * One-time display of the operator codes just created for a service account.
 * Codes exist only in this response: the database keeps a password_hash, the page is not cacheable (see the controller)
 * and nothing here writes them to storage, URLs, data attributes or logs.
 *
 * @var string $userid service account username (relative id)
 * @var array<int,array{name:string,email:string,code:string}> $codes
 */
$h = static function ($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};

echo getContentHeader(
        'Operator Verification Codes',
        [
                ['label' => 'Users'],
                ['label' => 'User Management'],
                ['label' => 'Service Account', 'url' => 'index.php?r=adm/serviceaccount/show'],
                ['label' => 'Operator Codes'],
        ],
        'Copy each operator code and securely share it with the respective operator. Each operator must use their personal code after the service account password.'
);

include __DIR__ . '/_styles.php';
?>
<style>
    /* Scoped to .sa-page; shared card/button/alert rules live in _styles.php. */
    .sa-page .sa-card__titles h4 b {
        color: var(--sa-green);
        font-weight: 700;
    }

    .sa-page .sa-warn-list {
        margin: 4px 0 0;
        padding-left: 18px;
    }

    .sa-page .sa-warn-list li {
        margin: 2px 0;
    }

    .sa-page .sa-alert strong {
        display: block;
        margin-bottom: 2px;
    }

    .sa-page .sa-table-wrap {
        overflow-x: auto;
        margin: 0 20px;
    }

    .sa-page table.sa-table {
        width: 100%;
        min-width: 640px;
        border-collapse: collapse;
    }

    .sa-page .sa-table thead th {
        background: var(--sa-green-soft);
        color: var(--sa-green);
        font-weight: 700;
        font-size: 13px;
        padding: 12px 14px;
        text-align: left;
        white-space: nowrap;
    }

    .sa-page .sa-table thead th:first-child {
        border-radius: 8px 0 0 8px;
    }

    .sa-page .sa-table thead th:last-child {
        border-radius: 0 8px 8px 0;
    }

    .sa-page .sa-table td {
        padding: 12px 14px;
        border-bottom: 1px solid var(--sa-line);
        vertical-align: middle;
    }

    .sa-page .sa-table tbody tr:last-child td {
        border-bottom: 0;
    }

    .sa-page .sa-code {
        display: inline-block;
        padding: 6px 12px;
        border: 1px solid #d5d9d3;
        border-radius: 8px;
        background: #f4f5f3;
        color: #1f2937;
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 15px;
        letter-spacing: 1.5px;
        user-select: all;
    }

    .sa-page .sa-copyall {
        display: flex;
        align-items: center;
        gap: 16px;
        flex-wrap: wrap;
        margin: 20px;
        padding: 16px 20px;
        border-radius: 10px;
        background: var(--sa-green-soft);
    }

    .sa-page .sa-copyall .sa-card__titles {
        flex: 1 1 260px;
    }

    .sa-page .sa-copyall h5 {
        margin: 0 0 2px;
        font-size: 16px;
        font-weight: 700;
        color: var(--sa-green);
    }

    .sa-page .sa-copyall p {
        margin: 0;
        color: #374151;
    }

    .sa-page .sa-copyall .sa-note {
        display: flex;
        align-items: center;
        gap: 6px;
        margin-top: 4px;
        font-size: 13px;
        color: var(--sa-muted);
    }

    .sa-page .sa-copyall .sa-note svg {
        width: 15px;
        height: 15px;
        flex: 0 0 auto;
    }

    .sa-page .sa-done {
        padding: 0 20px 20px;
    }

    .sa-page .sa-card__head {
        padding-bottom: 8px;
    }

    .sa-page .sa-card .sa-alert {
        margin: 8px 20px 16px;
    }

    @media (max-width: 991.98px) {
        /* keep the Copy action reachable while the table scrolls sideways */
        .sa-page .sa-table th:last-child, .sa-page .sa-table td:last-child {
            position: sticky;
            right: 0;
        }

        .sa-page .sa-table td:last-child {
            background: #fff;
            box-shadow: -6px 0 6px -6px rgba(16, 24, 40, .18);
        }

        .sa-page .sa-table th:last-child {
            background: var(--sa-green-soft);
        }
    }

    @media (max-width: 575.98px) {
        .sa-page .sa-card__head {
            padding: 14px;
        }

        .sa-page .sa-card .sa-alert {
            margin: 8px 14px 14px;
        }

        .sa-page .sa-table-wrap {
            margin: 0 8px;
        }

        .sa-page .sa-copyall {
            margin: 14px;
        }

        .sa-page .sa-copyall .sa-btn, .sa-page .sa-done .sa-btn {
            width: 100%;
        }

        .sa-page .sa-table .sa-btn--sm {
            min-height: 40px;
            padding: 6px 14px;
        }

        .sa-page .sa-done {
            padding: 0 14px 16px;
        }
    }
</style>

<div class="sa-page">
    <section class="sa-card" aria-labelledby="sa-codes-title">
        <div class="sa-card__head">
            <span class="sa-card__icon"><i data-lucide="key-round" aria-hidden="true"></i></span>
            <div class="sa-card__titles">
                <h4 id="sa-codes-title">Service account: <b><?php echo $h($userid); ?></b></h4>
                <p><?php echo count($codes); ?> operator code<?php echo count($codes) === 1 ? '' : 's'; ?> generated
                    just now</p>
            </div>
        </div>

        <div class="sa-alert sa-alert--warn" role="note">
            <i data-lucide="triangle-alert" aria-hidden="true"></i>
            <div>
                <strong>Important Security Notice</strong>
                <ul class="sa-warn-list">
                    <li>These operator verification codes are displayed only once.</li>
                    <li>Only secure hashes are stored in the system, so the original codes cannot be retrieved later.
                    </li>
                    <?php $failed = array_column(array_filter($codes, static fn ($c) => empty($c['emailed'])), 'email'); ?>
                    <?php if (count($failed) < count($codes)): ?>
                        <li>Each operator is emailed their own code<?php echo $failed ? ', except those listed below' : ''; ?>.</li>
                    <?php endif; ?>
                    <?php if ($failed): ?>
                        <li><strong>The code could not be emailed to <?php echo $h(implode(', ', $failed)); ?>.</strong>
                            Copy it now and give it to the operator securely.</li>
                    <?php endif; ?>
                    <li>Do not share these codes through insecure communication channels.</li>
                </ul>
            </div>
        </div>

        <div class="sa-table-wrap">
            <table class="sa-table" id="sa-codes-table">
                <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Operator</th>
                    <th scope="col">Email Address</th>
                    <th scope="col">Verification Code</th>
                    <th scope="col">Action</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach (array_values($codes) as $i => $c): ?>
                    <tr>
                        <td><?php echo $i + 1; ?></td>
                        <td data-sa-name><?php echo $h($c['name']); ?></td>
                        <td data-sa-email><?php echo $h($c['email']); ?></td>
                        <td><code class="sa-code" data-sa-code><?php echo $h($c['code']); ?></code></td>
                        <td>
                            <button type="button" class="sa-btn sa-btn--outline sa-btn--sm" data-sa-copy
                                    aria-label="Copy the code for <?php echo $h($c['name']); ?>">
                                <i data-lucide="copy" aria-hidden="true"></i><span>Copy</span>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="sa-copyall">
            <span class="sa-card__icon"><i data-lucide="file-text" aria-hidden="true"></i></span>
            <div class="sa-card__titles">
                <h5>Copy All Codes</h5>
                <p>Copy all operator codes to your clipboard in a structured format.</p>
                <div class="sa-note"><i data-lucide="info" aria-hidden="true"></i>The copied content contains sensitive
                    credentials. Keep it secure.
                </div>
            </div>
            <button type="button" class="sa-btn sa-btn--outline" id="sa-copy-all"><i data-lucide="copy"
                                                                                     aria-hidden="true"></i><span>Copy All Codes</span>
            </button>
        </div>

        <div class="sa-done">
            <a href="index.php?r=adm/serviceaccount/show" class="sa-btn sa-btn--primary" id="sa-done"><i
                        data-lucide="arrow-left" aria-hidden="true"></i><span>Done</span></a>
        </div>
        <div class="visually-hidden" role="status" aria-live="polite" id="sa-copy-status"></div>
    </section>
</div>

<script>
    (function () {
        var $ = function (s, r) {
            return (r || document).querySelector(s);
        };
        var $$ = function (s, r) {
            return Array.prototype.slice.call((r || document).querySelectorAll(s));
        };
        var userid = <?php echo json_encode((string)$userid); ?>;
        var status = $('#sa-copy-status');

        // Clipboard API where available (secure contexts); otherwise a short-lived off-screen textarea.
        function write(text) {
            if (navigator.clipboard && window.isSecureContext) {
                return navigator.clipboard.writeText(text);
            }
            return new Promise(function (resolve, reject) {
                var ta = document.createElement('textarea');
                ta.value = text;
                ta.setAttribute('readonly', '');
                ta.style.cssText = 'position:fixed;left:-9999px;top:0;opacity:0';
                document.body.appendChild(ta);
                ta.select();
                var ok = false;
                try {
                    ok = document.execCommand('copy');
                } catch (e) {
                    ok = false;
                }
                document.body.removeChild(ta);
                ok ? resolve() : reject(new Error('copy failed'));
            });
        }

        function flash(btn, label) {
            var span = $('span', btn), old = span.textContent;
            span.textContent = label;
            btn.setAttribute('aria-live', 'polite');
            clearTimeout(btn._t);
            btn._t = setTimeout(function () {
                span.textContent = old;
            }, 1800);
        }

        function copy(text, btn, okLabel, announce) {
            write(text).then(function () {
                flash(btn, okLabel);
                status.textContent = announce; // never echo the code itself
            }).catch(function () {
                if (typeof LMSNotification !== 'undefined') {
                    LMSNotification.error('Could not copy to the clipboard. Select the code and copy it manually.');
                } else {
                    window.alert('Could not copy to the clipboard. Select the code and copy it manually.');
                }
            });
        }

        // Values are read from the table at click time: nothing is stored in data attributes, storage or URLs.
        $$('[data-sa-copy]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var row = btn.closest('tr');
                copy($('[data-sa-code]', row).textContent.trim(), btn, 'Copied', 'Code copied to the clipboard.');
            });
        });

        var all = $('#sa-copy-all');
        if (all) {
            all.addEventListener('click', function () {
                var blocks = $$('#sa-codes-table tbody tr').map(function (row) {
                    return 'Operator: ' + $('[data-sa-name]', row).textContent.trim() + '\n'
                        + 'Email: ' + $('[data-sa-email]', row).textContent.trim() + '\n'
                        + 'Code: ' + $('[data-sa-code]', row).textContent.trim();
                });
                copy('Service Account: ' + userid + '\n\n' + blocks.join('\n\n---\n\n') + '\n', all, 'Copied', 'All codes copied to the clipboard.');
            });
        }

        // The codes cannot be shown again, so confirm before leaving (reuses the shell's confirmation dialog).
        var done = $('#sa-done');
        done.addEventListener('click', function (e) {
            e.preventDefault();
            var go = function () {
                window.location.href = done.getAttribute('href');
            };
            var message = 'These verification codes will not be displayed again. Ensure you have securely copied and distributed them before continuing.';
            if (typeof window.confirmAction === 'function') {
                window.confirmAction({
                    isConfirmation: true,
                    title: 'Leave this page?',
                    message: message,
                    confirmText: 'Leave Page',
                    cancelText: 'Stay on Page',
                    onConfirm: go
                });
            } else if (window.confirm('Leave this page?\n\n' + message)) {
                go();
            }
        });

        // This page is the response to a POST and its codes cannot be shown again. Point the address bar at the list so a
    // refresh asks for the list instead of offering to re-submit the form.
    if (window.history && window.history.replaceState) { window.history.replaceState(null, '', 'index.php?r=adm/serviceaccount/show'); }

    if (window.lucide && window.lucide.createIcons) {
            window.lucide.createIcons({root: document.querySelector('.sa-page')});
        }
    })();
</script>
