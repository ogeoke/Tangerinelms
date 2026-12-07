<?php
/** @var array $accounts flagged accounts, each with its operators */
/** @var array $errors */
/** @var array $old */
/** @var string $notice */
$h = static function ($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
};
$acl = \Tangerine365\lib\Tangerine365::getAclManager();
$rows = !empty($old['operators']) ? array_values($old['operators']) : [['name' => '', 'email' => '']];

echo getContentHeader(
        'Service Account',
        [['label' => 'Users'], ['label' => 'User Management'], ['label' => 'Service Account']],
        'Manage the shared vendor login and the people allowed to use it.'
);

/** One operator entry row of the "flag" form; the first row carries the add button, the others a remove button. */
$operatorRow = static function (string $name, string $email, bool $first) use ($h) {
    $slot = $first
            ? '<button type="button" class="sa-btn sa-btn--outline" data-sa-add-row><i data-lucide="plus" aria-hidden="true"></i><span>Add another operator</span></button>'
            : '<button type="button" class="sa-btn sa-btn--ghost-danger" data-sa-remove-row aria-label="Remove this operator"><i data-lucide="trash-2" aria-hidden="true"></i><span>Remove</span></button>';

    return '<div class="sa-op-row" data-sa-row>'
            . '<label class="sa-input"><i data-lucide="user" aria-hidden="true"></i><input type="text" name="op_name[]" maxlength="255" placeholder="Operator full name" aria-label="Operator full name" autocomplete="off" value="' . $h($name) . '"></label>'
            . '<label class="sa-input"><i data-lucide="mail" aria-hidden="true"></i><input type="email" name="op_email[]" maxlength="255" placeholder="Operator email address" aria-label="Operator email address" autocomplete="off" value="' . $h($email) . '"></label>'
            . '<div class="sa-op-slot">' . $slot . '</div></div>';
};
?>
<?php include __DIR__ . '/_styles.php'; ?>
<style>
    /* Scoped to .sa-page; the shared card/button/alert rules live in _styles.php. */
    .sa-page .sa-field > label, .sa-page .sa-label {
        display: block;
        margin: 0 0 6px;
        font-weight: 600;
        color: #111827;
    }

    .sa-page .sa-help {
        margin: 6px 0 0;
        font-size: 12px;
        color: var(--sa-muted);
    }

    .sa-page .sa-input {
        position: relative;
        display: block;
        margin: 0;
    }

    .sa-page .sa-input > svg, .sa-page .sa-input > i {
        position: absolute;
        left: 12px;
        top: 50%;
        width: 18px;
        height: 18px;
        transform: translateY(-50%);
        color: #9aa1a9;
        pointer-events: none;
    }

    .sa-page .sa-input input, .sa-page .sa-search input, .sa-page .sa-combo input {
        width: 100%;
        height: 42px;
        padding: 8px 12px 8px 40px;
        border: 1px solid #d5d9d3;
        border-radius: 8px;
        background: #fff;
        font-size: 14px;
        outline: none;
    }

    .sa-page .sa-combo input {
        padding-left: 12px;
    }

    /* 1Gov's form control rule (body.og-ui :is(... input[type="email"] ...):not(...), specificity 0,3,2) sets
       padding-left to 0.625rem, which put the icon over the placeholder. */
    .sa-page .sa-input input {
        padding-left: 40px !important;
    }

    .sa-page .sa-input input:focus, .sa-page .sa-search input:focus, .sa-page .sa-combo input:focus {
        border-color: var(--sa-green);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--sa-green) 15%, transparent);
    }

    .sa-page input[aria-invalid="true"] {
        border-color: #d92d20 !important;
    }

    .sa-page .sa-combo {
        position: relative;
    }

    .sa-page .sa-combo__list {
        position: absolute;
        z-index: 20;
        left: 0;
        right: 0;
        top: calc(100% + 4px);
        margin: 0;
        padding: 4px;
        list-style: none;
        background: #fff;
        border: 1px solid var(--sa-line);
        border-radius: 8px;
        box-shadow: 0 8px 24px rgba(16, 24, 40, .12);
        max-height: 260px;
        overflow: auto;
    }

    .sa-page .sa-combo__list li {
        padding: 8px 10px;
        border-radius: 6px;
        cursor: pointer;
        display: flex;
        justify-content: space-between;
        gap: 12px;
    }

    .sa-page .sa-combo__list li[aria-selected="true"], .sa-page .sa-combo__list li:hover {
        background: var(--sa-green-soft);
    }

    .sa-page .sa-combo__list li.sa-combo__state {
        cursor: default;
        color: var(--sa-muted);
    }

    .sa-page .sa-combo__list li.sa-combo__state:hover {
        background: transparent;
    }

    .sa-page .sa-combo__list small {
        color: var(--sa-muted);
    }

    .sa-page .sa-combo__ok {
        position: absolute;
        right: 12px;
        top: 50%;
        width: 18px;
        height: 18px;
        transform: translateY(-50%);
        color: var(--sa-green);
        display: none;
    }

    .sa-page .sa-combo.is-selected .sa-combo__ok {
        display: block;
    }

    .sa-page .sa-op-row {
        display: grid;
        grid-template-columns: 1fr 1fr 210px;
        gap: 12px;
        margin-bottom: 10px;
        align-items: center;
    }

    .sa-page .sa-op-slot .sa-btn {
        width: 100%;
    }

    .sa-page .sa-form-error {
        color: #b42318;
        font-size: 13px;
        margin: 4px 0 0;
        min-height: 0;
    }

    .sa-page .sa-search {
        position: relative;
        flex: 0 1 320px;
        min-width: 220px;
    }

    .sa-page .sa-search > svg {
        position: absolute;
        left: 12px;
        top: 50%;
        width: 18px;
        height: 18px;
        transform: translateY(-50%);
        color: #9aa1a9;
        pointer-events: none;
    }

    .sa-page .sa-table-wrap {
        overflow-x: auto;
        padding: 0 20px;
    }

    .sa-page table.sa-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 940px;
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

    .sa-page .sa-table tbody.sa-acct:last-of-type td {
        border-bottom: 0;
    }

    .sa-page .sa-badge {
        display: inline-block;
        white-space: nowrap;
        padding: 3px 10px;
        border-radius: 999px;
        background: var(--sa-green-soft);
        color: var(--sa-green);
        font-weight: 600;
        font-size: 13px;
    }

    .sa-page .sa-status {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .sa-page .sa-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #9aa1a9;
        flex: 0 0 auto;
    }

    .sa-page .sa-status--active .sa-dot {
        background: #1f9d3a;
    }

    .sa-page .sa-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: nowrap;
    }

    .sa-page .sa-status {
        white-space: nowrap;
    }

    .sa-page .sa-icon-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border: 0;
        border-radius: 8px;
        background: transparent;
        color: #4b5563;
        cursor: pointer;
    }

    .sa-page .sa-icon-btn:hover {
        background: var(--sa-green-soft);
        color: var(--sa-green);
    }

    .sa-page .sa-icon-btn svg {
        width: 18px;
        height: 18px;
        transition: transform .15s;
    }

    .sa-page .sa-icon-btn[aria-expanded="true"] svg {
        transform: rotate(180deg);
    }

    .sa-page .sa-detail > td {
        background: #fafbf9;
        padding: 0 14px 16px 14px;
    }

    .sa-page .sa-detail__inner {
        padding: 8px 12px 0;
    }

    .sa-page .sa-subtable {
        width: 100%;
        border-collapse: collapse;
    }

    .sa-page .sa-subtable th {
        font-size: 12px;
        font-weight: 700;
        color: #374151;
        text-align: left;
        padding: 8px 12px;
        border-bottom: 1px solid var(--sa-line);
    }

    .sa-page .sa-subtable td {
        padding: 8px 12px;
        border-bottom: 1px solid var(--sa-line);
        background: transparent;
    }

    .sa-page .sa-inline-add {
        display: none;
        margin-top: 12px;
        padding: 12px;
        border: 1px dashed color-mix(in srgb, var(--sa-green) 40%, #fff);
        border-radius: 8px;
        background: #fff;
    }

    .sa-page .sa-inline-add.is-open {
        display: block;
    }

    .sa-page .sa-inline-add__grid {
        display: grid;
        grid-template-columns: 1fr 1fr auto;
        gap: 10px;
        align-items: center;
    }

    .sa-page .sa-inline-add__btns {
        display: flex;
        gap: 8px;
    }

    .sa-page .sa-empty {
        text-align: center;
        padding: 40px 20px;
        color: var(--sa-muted);
    }

    .sa-page .sa-empty svg {
        width: 40px;
        height: 40px;
        color: var(--sa-green);
        margin-bottom: 8px;
    }

    .sa-page .sa-empty strong {
        display: block;
        color: #111827;
        font-size: 16px;
        margin-bottom: 2px;
    }

    .sa-page .sa-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 20px;
        flex-wrap: wrap;
        color: #374151;
    }

    .sa-page .sa-pager {
        display: flex;
        gap: 6px;
    }

    .sa-page .sa-pager button {
        min-width: 34px;
        height: 34px;
        border-radius: 8px;
        border: 1px solid var(--sa-line);
        background: #fff;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .sa-page .sa-pager button[aria-current="page"] {
        background: var(--sa-green);
        color: #fff;
        border-color: var(--sa-green);
    }

    .sa-page .sa-pager button:disabled {
        opacity: .45;
        cursor: not-allowed;
    }

    .sa-page .sa-pager svg {
        width: 16px;
        height: 16px;
    }

    @media (max-width: 991.98px) {
        .sa-page .sa-op-row {
            grid-template-columns: 1fr 1fr;
        }

        .sa-page .sa-op-slot {
            grid-column: 1 / -1;
        }
    }

    @media (max-width: 575.98px) {
        .sa-page .sa-op-row, .sa-page .sa-inline-add__grid {
            grid-template-columns: 1fr;
        }

        .sa-page .sa-card__body {
            padding: 0 14px 16px;
        }

        .sa-page .sa-card__head {
            padding: 14px;
        }

        .sa-page .sa-table-wrap {
            padding: 0 8px;
        }

        .sa-page .sa-btn--block-sm, .sa-page .sa-inline-add__btns .sa-btn {
            width: 100%;
        }

        .sa-page .sa-search {
            flex-basis: 100%;
        }
    }
    .sa-page .sa-flag {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        white-space: nowrap;
        font-size: 13px;
        font-weight: 600;
    }

    .sa-page .sa-flag svg {
        width: 15px;
        height: 15px;
    }

    .sa-page .sa-flag--on {
        color: var(--sa-green);
    }

    .sa-page .sa-flag--off {
        color: var(--sa-muted);
    }

    .sa-page .sa-acct.is-unflagged > tr:first-child td:not(:last-child) {
        color: var(--sa-muted);
    }

</style>

<div class="sa-page">
    <?php if ($errors): ?>
        <div class="sa-alert sa-alert--error" role="alert"><i data-lucide="circle-alert" aria-hidden="true"></i>
            <div><?php if (count($errors) === 1): echo $h($errors[0]); else: ?>
                    <ul><?php foreach ($errors as $e): ?>
                        <li><?php echo $h($e); ?></li><?php endforeach; ?></ul><?php endif; ?></div>
        </div>
    <?php endif; ?>
    <?php if ($notice): ?>
        <div class="sa-alert sa-alert--success" role="status"><i data-lucide="circle-check" aria-hidden="true"></i>
            <div><?php echo $h($notice); ?></div>
        </div>
    <?php endif; ?>

    <!-- Flag a service account -->
    <section class="sa-card" aria-labelledby="sa-flag-title">
        <div class="sa-card__head">
            <span class="sa-card__icon"><i data-lucide="shield-check" aria-hidden="true"></i></span>
            <div class="sa-card__titles">
                <h4 id="sa-flag-title">Flag a Service Account</h4>
                <p>A service account is the shared vendor login. After the password, each person must enter their own
                    operator code, and every audit entry records who it was.</p>
            </div>
            <button type="button" class="sa-btn sa-btn--soft sa-btn--sm" data-bs-toggle="modal"
                    data-bs-target="#saAboutModal"><i data-lucide="info" aria-hidden="true"></i><span>About Service Accounts</span>
            </button>
        </div>
        <div class="sa-card__body">
            <div class="sa-alert sa-alert--info" id="sa-info-alert" role="note">
                <i data-lucide="info" aria-hidden="true"></i>
                <div>Add at least one operator before saving. The account cannot be flagged without one, otherwise
                    nobody could sign in to it.
                </div>
                <button type="button" class="sa-alert__close" data-sa-dismiss="#sa-info-alert" aria-label="Dismiss"><i
                            data-lucide="x" aria-hidden="true" style="width:18px;height:18px"></i></button>
            </div>

            <?php echo Form::openForm('service_account_form', 'index.php?r=adm/serviceaccount/save', 'sa-form', false, '', 'novalidate'); ?>
            <div class="sa-field mb-3">
                <label for="sa_userid">Account username</label>
                <div class="sa-combo" id="sa-combo">
                    <input type="text" id="sa_userid" name="userid" role="combobox" aria-autocomplete="list"
                           aria-expanded="false" aria-controls="sa_userid_list" autocomplete="off" maxlength="255"
                           placeholder="Type at least 3 letters, then pick a super admin"
                           value="<?php echo $h($old['userid'] ?? ''); ?>" required>
                    <i data-lucide="check" class="sa-combo__ok" aria-hidden="true"></i>
                    <ul class="sa-combo__list" id="sa_userid_list" role="listbox" hidden></ul>
                </div>
                <p class="sa-help">Only super admin accounts can be selected.</p>
                <p class="sa-form-error" id="sa-userid-error" role="alert" hidden></p>
            </div>

            <span class="sa-label">Operators</span>
            <p class="sa-help" id="sa-existing-note" role="status" hidden></p>
            <div id="sa-op-rows"><?php foreach ($rows as $i => $r) {
                    echo $operatorRow((string)($r['name'] ?? ''), (string)($r['email'] ?? ''), $i === 0);
                } ?></div>
            <template id="sa-op-row-tpl"><?php echo $operatorRow('', '', false); ?></template>
            <p class="sa-form-error" id="sa-ops-error" role="alert" hidden></p>

            <div class="mt-3">
                <button type="submit" class="sa-btn sa-btn--primary sa-btn--block-sm" id="sa-save"><i data-lucide="save"
                                                                                                      aria-hidden="true"></i><span>Save service account</span>
                </button>
            </div>
            <?php echo Form::closeForm(); ?>
        </div>
    </section>

    <!-- Service accounts listing -->
    <section class="sa-card" aria-labelledby="sa-list-title">
        <div class="sa-card__head">
            <span class="sa-card__icon"><i data-lucide="users" aria-hidden="true"></i></span>
            <div class="sa-card__titles">
                <h4 id="sa-list-title">Service Accounts</h4>
                <p>View and manage all configured service accounts and their operators.</p>
            </div>
            <?php if ($accounts): ?>
                <div class="sa-search"><?php echo Form::getSearchBox(['input_id' => 'sa-search', 'placeholder' => 'Search service accounts...', 'label' => 'Search service accounts']); ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!$accounts): ?>
            <div class="sa-empty"><i data-lucide="shield-off" aria-hidden="true"></i><strong>No service accounts
                    yet</strong>Flag a super admin account above to create one.
            </div>
        <?php else: ?>
            <div class="sa-table-wrap">
                <table class="sa-table">
                    <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Account Username</th>
                        <th scope="col">Operators</th>
                        <th scope="col">Flag</th>
                        <th scope="col">Email</th>
                        <th scope="col">Status</th>
                        <th scope="col">Actions</th>
                    </tr>
                    </thead>
                    <?php $n = 0;
                    foreach ($accounts as $a): $n++;
                        $idst = (int)$a['idst'];
                        $username = $acl->relativeId($a['userid']);
                        $activeOps = count(array_filter($a['operators'], static function ($o) {
                            return !empty($o['active']);
                        }));
                        $accActive = !empty($a['valid']);
                        $needle = strtolower($username . ' ' . $a['email'] . ' ' . implode(' ', array_map(static function ($o) {
                                    return $o['name'] . ' ' . $o['email'];
                                }, $a['operators'])));
                        ?>
                        <tbody class="sa-acct <?php echo $a['flagged'] ? '' : 'is-unflagged'; ?>" data-search="<?php echo $h($needle . ($a['flagged'] ? ' flagged' : ' not flagged unflagged')); ?>">
                        <tr>
                            <td><?php echo $n; ?></td>
                            <td><strong><?php echo $h($username); ?></strong></td>
                            <td>
                                <span class="sa-badge"><?php echo $activeOps; ?> operator<?php echo $activeOps === 1 ? '' : 's'; ?></span>
                            </td>
                            <td>
                                <?php if ($a['flagged']): ?>
                                    <span class="sa-flag sa-flag--on"><i data-lucide="flag" aria-hidden="true"></i>Flagged</span>
                                <?php else: ?>
                                    <span class="sa-flag sa-flag--off"><i data-lucide="flag-off" aria-hidden="true"></i>Not flagged</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $a['email'] !== '' && $a['email'] !== null ? $h($a['email']) : '-'; ?></td>
                            <td><span class="sa-status <?php echo $accActive ? 'sa-status--active' : ''; ?>"><span
                                            class="sa-dot"
                                            aria-hidden="true"></span><?php echo $accActive ? 'Active' : 'Inactive'; ?></span>
                            </td>
                            <td>
                                <div class="sa-actions">
                                    <?php if ($a['flagged']): ?>
                                    <button type="button" class="sa-btn sa-btn--danger sa-btn--sm" data-sa-act="unflag"
                                            data-url="index.php?r=adm/serviceaccount/unflag"
                                            data-idst="<?php echo $idst; ?>"
                                            data-confirm="Remove the service account flag from <?php echo $h($username); ?>? Sign-in will no longer require an operator code or operator verification for this account. Its operators are kept and it stays in this list so you can restore the flag.">
                                        <i data-lucide="flag-off" aria-hidden="true"></i><span>Remove flag</span>
                                    </button>
                                    <?php else: ?>
                                    <button type="button" class="sa-btn sa-btn--outline sa-btn--sm" data-sa-act="restore"
                                            data-url="index.php?r=adm/serviceaccount/restore"
                                            data-idst="<?php echo $idst; ?>"
                                            <?php if (!$activeOps): ?>disabled title="Activate or add an operator first"<?php endif; ?>
                                            data-confirm="Restore the service account flag on <?php echo $h($username); ?>? Sign-in will require an operator code and operator verification again.">
                                        <i data-lucide="flag" aria-hidden="true"></i><span>Restore flag</span>
                                    </button>
                                    <?php endif; ?>
                                    <button type="button" class="sa-icon-btn"
                                            data-sa-toggle="sa-detail-<?php echo $idst; ?>" aria-expanded="false"
                                            aria-controls="sa-detail-<?php echo $idst; ?>"
                                            aria-label="Show operators for <?php echo $h($username); ?>"><i
                                                data-lucide="chevron-down" aria-hidden="true"></i></button>
                                </div>
                            </td>
                        </tr>
                        <tr class="sa-detail" id="sa-detail-<?php echo $idst; ?>" hidden>
                            <td colspan="7">
                                <div class="sa-detail__inner">
                                    <table class="sa-subtable">
                                        <thead>
                                        <tr>
                                            <th scope="col">Operator</th>
                                            <th scope="col">Email</th>
                                            <th scope="col">Status</th>
                                            <th scope="col">Action</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($a['operators'] as $o): $on = !empty($o['active']); ?>
                                            <tr>
                                                <td><?php echo $h($o['name']); ?></td>
                                                <td><?php echo $h($o['email']); ?></td>
                                                <td>
                                                    <span class="sa-status <?php echo $on ? 'sa-status--active' : ''; ?>"><span
                                                                class="sa-dot"
                                                                aria-hidden="true"></span><?php echo $on ? 'Active' : 'Inactive'; ?></span>
                                                </td>
                                                <td>
                                                    <div class="sa-actions">
                                                    <?php if ($on): ?>
                                                        <button type="button" class="sa-btn sa-btn--outline sa-btn--sm"
                                                                data-sa-act="deactivate"
                                                                data-url="index.php?r=adm/serviceaccount/deactivate"
                                                                data-op="<?php echo (int)$o['id_operator']; ?>"
                                                                data-confirm="Deactivate <?php echo $h($o['name']); ?>? They will no longer be able to sign in to this service account.">
                                                            <i data-lucide="user-x" aria-hidden="true"></i><span>Deactivate</span>
                                                        </button>
                                                    <?php else: ?>
                                                        <button type="button" class="sa-btn sa-btn--outline sa-btn--sm"
                                                                data-sa-act="activate"
                                                                data-url="index.php?r=adm/serviceaccount/activate"
                                                                data-op="<?php echo (int)$o['id_operator']; ?>"
                                                                data-confirm="Activate <?php echo $h($o['name']); ?>? They will be able to sign in to this service account again.">
                                                            <i data-lucide="user-check" aria-hidden="true"></i><span>Activate</span>
                                                        </button>
                                                    <?php endif; ?>
                                                        <button type="button" class="sa-btn sa-btn--outline sa-btn--sm"
                                                                data-sa-act="regenerate"
                                                                data-url="index.php?r=adm/serviceaccount/regenerate"
                                                                data-op="<?php echo (int)$o['id_operator']; ?>"
                                                                data-confirm="Regenerate the code for <?php echo $h($o['name']); ?>? Their current code stops working immediately. The new code is shown once, so copy it before leaving the next page.">
                                                            <i data-lucide="refresh-cw" aria-hidden="true"></i><span>Regenerate</span>
                                                        </button>
                                                        <button type="button" class="sa-btn sa-btn--danger sa-btn--sm"
                                                                data-sa-act="delete"
                                                                data-url="index.php?r=adm/serviceaccount/deleteoperator"
                                                                data-op="<?php echo (int)$o['id_operator']; ?>"
                                                                data-confirm="Delete <?php echo $h($o['name']); ?>? This permanently removes the operator, their code and their authenticator setup, and cannot be undone. Audit history keeps their name.">
                                                            <i data-lucide="trash-2" aria-hidden="true"></i><span>Delete</span>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                    <div class="mt-3">
                                        <button type="button" class="sa-btn sa-btn--soft sa-btn--sm"
                                                data-sa-open-add="sa-add-<?php echo $idst; ?>"><i
                                                    data-lucide="user-plus"
                                                    aria-hidden="true"></i><span>Add operator</span></button>
                                    </div>
                                    <div class="sa-inline-add" id="sa-add-<?php echo $idst; ?>">
                                        <?php echo Form::openForm('addop_' . $idst, 'index.php?r=adm/serviceaccount/addoperator', 'sa-form', false, '', 'novalidate'); ?>
                                        <input type="hidden" name="idst" value="<?php echo $idst; ?>">
                                        <div class="sa-inline-add__grid">
                                            <label class="sa-input"><i data-lucide="user" aria-hidden="true"></i><input
                                                        type="text" name="op_name[]" maxlength="255"
                                                        placeholder="Operator full name" aria-label="Operator full name"
                                                        autocomplete="off"></label>
                                            <label class="sa-input"><i data-lucide="mail" aria-hidden="true"></i><input
                                                        type="email" name="op_email[]" maxlength="255"
                                                        placeholder="Operator email address"
                                                        aria-label="Operator email address" autocomplete="off"></label>
                                            <div class="sa-inline-add__btns">
                                                <button type="submit" class="sa-btn sa-btn--primary sa-btn--sm"><i
                                                            data-lucide="save" aria-hidden="true"></i><span>Save</span>
                                                </button>
                                                <button type="button" class="sa-btn sa-btn--outline sa-btn--sm"
                                                        data-sa-close-add="sa-add-<?php echo $idst; ?>">
                                                    <span>Cancel</span></button>
                                            </div>
                                        </div>
                                        <p class="sa-form-error" role="alert" hidden></p>
                                        <?php echo Form::closeForm(); ?>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        </tbody>
                    <?php endforeach; ?>
                </table>
            </div>
            <div class="sa-empty" id="sa-no-results" hidden><i data-lucide="search-x" aria-hidden="true"></i><strong>No
                    matching service accounts</strong>Try a different name or email.
            </div>
            <div class="sa-foot">
                <span id="sa-count" aria-live="polite"></span>
                <div class="sa-pager" id="sa-pager"></div>
            </div>
        <?php endif; ?>
    </section>

    <!-- one shared form for confirm-then-post actions (carries the CSRF signature) -->
    <?php echo Form::openForm('sa_action_form', 'index.php?r=adm/serviceaccount/unflag', 'sa-form', false, '', 'hidden'); ?>
    <input type="hidden" name="idst" value="" id="sa-act-idst">
    <input type="hidden" name="id_operator" value="" id="sa-act-op">
    <?php echo Form::closeForm(); ?>

    <!-- About -->
    <div class="modal fade" id="saAboutModal" tabindex="-1" aria-labelledby="saAboutTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="saAboutTitle">About Service Accounts</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p><strong>What it is.</strong> A service account is the shared vendor login used to support this
                        installation.</p>
                    <p><strong>Operator verification.</strong> After the password, the person signing in must enter
                        their own operator code and then their personal second factor (an emailed code and/or their
                        authenticator app).</p>
                    <p><strong>Why operators matter.</strong> Because the login is shared, the operator identity is what
                        tells us who actually acted.</p>
                    <p class="mb-0"><strong>Audit.</strong> Every audit entry made in that session records the verified
                        operator. An account flagged without operators would lock everyone out, so at least one is
                        required.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="forma-button" data-bs-dismiss="modal">Got it</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        var $ = function (s, r) {
            return (r || document).querySelector(s);
        };
        var $$ = function (s, r) {
            return Array.prototype.slice.call((r || document).querySelectorAll(s));
        };
        var icons = function (root) {
            if (window.lucide && window.lucide.createIcons) {
                window.lucide.createIcons({root: root || document});
            }
        };
        var toast = function (m) {
            if (typeof LMSNotification !== 'undefined') {
                LMSNotification.error(m);
            }
        };
        var emailRe = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        var page = $('.sa-page');

        // dismiss
        $$('[data-sa-dismiss]').forEach(function (b) {
            b.addEventListener('click', function () {
                var t = $(b.getAttribute('data-sa-dismiss'));
                if (t) {
                    t.remove();
                }
            });
        });

        // ---- username combobox: only an account picked from the suggestions can be saved
        var input = $('#sa_userid'), list = $('#sa_userid_list'), combo = $('#sa-combo'), uErr = $('#sa-userid-error');
        var selected = input.value.trim() ? input.value.trim() : ''; // re-rendered after a server error: the server re-checks it
        var items = [], active = -1, timer, seq = 0;
        var activeOps = null; // active operators the picked account already has; null = unknown (then at least one is required)
        var note = $('#sa-existing-note');

        function showOps(n) {
            activeOps = n;
            if (n > 0) {
                note.textContent = 'This account already has ' + n + ' active operator' + (n === 1 ? '' : 's') + '. Adding more here is optional.';
                note.hidden = false;
            } else {
                note.hidden = true;
            }
        }

        function setSelected(v) {
            selected = v;
            combo.classList.toggle('is-selected', !!v);
        }

        setSelected(selected);
        if (selected) {
            fetch('ajax.adm_server.php?r=adm/serviceaccount/suggest&query=' + encodeURIComponent(selected), {credentials: 'same-origin'})
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    (d.users || []).forEach(function (u) {
                        if (u.userid === selected && input.value.trim() === selected) { showOps(u.operators | 0); }
                    });
                })
                .catch(function () {});
        }

        function open(html) {
            list.innerHTML = html;
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        function close() {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            active = -1;
        }

        function state(msg) {
            open('<li class="sa-combo__state" role="presentation">' + msg + '</li>');
        }

        function esc(s) {
            var d = document.createElement('div');
            d.textContent = s;
            return d.innerHTML;
        }

        function render() {
            if (!items.length) {
                state('No super admin accounts match &ldquo;' + esc(input.value.trim()) + '&rdquo;');
                return;
            }
            open(items.map(function (u, i) {
                return '<li role="option" id="sa-opt-' + i + '" data-i="' + i + '"><span>' + esc(u.userid) + '</span><small>' + esc(u.name) + '</small></li>';
            }).join(''));
        }

        function pick(i) {
            var u = items[i];
            if (!u) {
                return;
            }
            input.value = u.userid;
            setSelected(u.userid);
            showOps(u.operators | 0);
            uErr.hidden = true;
            input.removeAttribute('aria-invalid');
            close();
        }

        function mark() {
            $$('[role=option]', list).forEach(function (li, i) {
                li.setAttribute('aria-selected', i === active ? 'true' : 'false');
            });
            if (active >= 0) {
                input.setAttribute('aria-activedescendant', 'sa-opt-' + active);
            }
        }

        input.addEventListener('input', function () {
            setSelected('');
            showOps(null);
            clearTimeout(timer);
            var q = input.value.trim();
            if (q.length < 3) {
                close();
                return;
            }
            state('Searching&hellip;');
            var mine = ++seq;
            timer = setTimeout(function () {
                fetch('ajax.adm_server.php?r=adm/serviceaccount/suggest&query=' + encodeURIComponent(q), {credentials: 'same-origin'})
                    .then(function (r) {
                        return r.json();
                    })
                    .then(function (d) {
                        if (mine !== seq) {
                            return;
                        }
                        items = d.users || [];
                        var exact = items.filter(function (u) {
                            return u.userid === q;
                        });
                        render();
                        if (exact.length === 1 && items.length === 1) {
                            active = 0;
                            mark();
                        }
                    })
                    .catch(function () {
                        if (mine === seq) {
                            state('Could not load suggestions. Please try again.');
                        }
                    });
            }, 250);
        });
        input.addEventListener('keydown', function (e) {
            if (list.hidden || !items.length) {
                return;
            }
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                active = (active + 1) % items.length;
                mark();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                active = (active - 1 + items.length) % items.length;
                mark();
            } else if (e.key === 'Enter' && active >= 0) {
                e.preventDefault();
                pick(active);
            } else if (e.key === 'Escape') {
                close();
            }
        });
        list.addEventListener('mousedown', function (e) {
            var li = e.target.closest('[role=option]');
            if (li) {
                e.preventDefault();
                pick(+li.getAttribute('data-i'));
            }
        });
        document.addEventListener('click', function (e) {
            if (!combo.contains(e.target)) {
                close();
            }
        });

        // ---- operator rows
        var rows = $('#sa-op-rows'), tpl = $('#sa-op-row-tpl');
        $('[data-sa-add-row]').addEventListener('click', function () {
            rows.insertAdjacentHTML('beforeend', tpl.innerHTML);
            var last = rows.lastElementChild;
            icons(last);
            var f = $('input', last);
            if (f) {
                f.focus();
            }
        });
        rows.addEventListener('click', function (e) {
            var b = e.target.closest('[data-sa-remove-row]');
            if (b) {
                b.closest('[data-sa-row]').remove();
            }
        });

        function checkOperators(container, errEl, requireOne) {
            var seen = {}, complete = 0, msg = '';
            $$('[data-sa-row], .sa-inline-add__grid', container).forEach(function (row) {
                var n = $('[name="op_name[]"]', row), m = $('[name="op_email[]"]', row);
                n.removeAttribute('aria-invalid');
                m.removeAttribute('aria-invalid');
                var name = n.value.trim(), mail = m.value.trim();
                if (!name && !mail) {
                    return;
                }
                if (!name) {
                    n.setAttribute('aria-invalid', 'true');
                    msg = msg || 'Enter the operator’s full name.';
                    return;
                }
                if (!emailRe.test(mail)) {
                    m.setAttribute('aria-invalid', 'true');
                    msg = msg || 'Enter a valid operator email address.';
                    return;
                }
                if (seen[mail.toLowerCase()]) {
                    m.setAttribute('aria-invalid', 'true');
                    msg = msg || 'Each operator needs a different email address (' + mail + ').';
                    return;
                }
                seen[mail.toLowerCase()] = 1;
                complete++;
            });
            if (!msg && requireOne && !complete) {
                msg = 'Add at least one operator (name and email) before saving.';
            }
            if (msg) {
                errEl.textContent = msg;
                errEl.hidden = false;
                toast(msg);
                return false;
            }
            errEl.hidden = true;
            return true;
        }

        var flagForm = $('#service_account_form');
        flagForm.addEventListener('submit', function (e) {
            if (flagForm.dataset.busy) {
                e.preventDefault();
                return;
            }
            var ok = true;
            if (!selected || selected !== input.value.trim()) {
                uErr.textContent = 'Pick a super admin account from the suggestions.';
                uErr.hidden = false;
                input.setAttribute('aria-invalid', 'true');
                toast(uErr.textContent);
                ok = false;
            }
            if (!checkOperators(flagForm, $('#sa-ops-error'), !(activeOps > 0))) {
                ok = false;
            }
            if (!ok) {
                e.preventDefault();
                return;
            }
            flagForm.dataset.busy = '1';
            var b = $('#sa-save');
            $('span', b).textContent = 'Saving...';
            b.setAttribute('aria-busy', 'true');
            setTimeout(function () {
                b.disabled = true;
            }, 0);
        });

        // ---- inline "add operator" on an existing account
        $$('[data-sa-open-add]').forEach(function (b) {
            b.addEventListener('click', function () {
                var box = $('#' + b.getAttribute('data-sa-open-add'));
                box.classList.add('is-open');
                b.hidden = true;
                var f = $('input', box);
                if (f) {
                    f.focus();
                }
            });
        });
        $$('[data-sa-close-add]').forEach(function (b) {
            b.addEventListener('click', function () {
                var box = $('#' + b.getAttribute('data-sa-close-add'));
                box.classList.remove('is-open');
                $$('input[type=text], input[type=email]', box).forEach(function (i) {
                    i.value = '';
                    i.removeAttribute('aria-invalid');
                });
                $('.sa-form-error', box).hidden = true;
                var opener = $('[data-sa-open-add="' + box.id + '"]');
                opener.hidden = false;
                opener.focus();
            });
        });
        $$('.sa-inline-add form').forEach(function (f) {
            f.addEventListener('submit', function (e) {
                if (f.dataset.busy) {
                    e.preventDefault();
                    return;
                }
                if (!checkOperators(f, $('.sa-form-error', f), true)) {
                    e.preventDefault();
                    return;
                }
                f.dataset.busy = '1';
                var b = $('button[type=submit]', f);
                setTimeout(function () {
                    b.disabled = true;
                }, 0);
            });
        });

        // ---- expand / collapse operators
        $$('[data-sa-toggle]').forEach(function (b) {
            b.addEventListener('click', function () {
                var row = document.getElementById(b.getAttribute('data-sa-toggle')), open = row.hidden;
                row.hidden = !open;
                b.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
        });

        // ---- confirm, then post through the shared (signed) form.
        // The admin shell (base.js) intercepts clicks on [data-confirm], shows its own confirmation dialog and then
        // replays the click, so this handler only runs once the action has been confirmed. Without the shell, fall back to confirm().
        var actForm = $('#sa_action_form');
        $$('[data-sa-act]').forEach(function (b) {
            b.addEventListener('click', function () {
                if (!window.confirmAction && !window.confirm(b.getAttribute('data-confirm'))) {
                    return;
                }
                actForm.action = b.getAttribute('data-url');
                $('#sa-act-idst').value = b.getAttribute('data-idst') || '';
                $('#sa-act-op').value = b.getAttribute('data-op') || '';
                b.disabled = true;
                actForm.submit();
            });
        });

        // ---- search + pagination over the accounts already on the page (no extra endpoint)
        var groups = $$('.sa-acct'), searchEl = $('#sa-search'), PER = 10, cur = 1;
        var pager = $('#sa-pager'), count = $('#sa-count'), none = $('#sa-no-results'), wrap = $('.sa-table-wrap');

        function draw() {
            if (!groups.length) {
                return;
            }
            var q = searchEl ? searchEl.value.trim().toLowerCase() : '';
            var hits = groups.filter(function (g) {
                return !q || g.getAttribute('data-search').indexOf(q) !== -1;
            });
            var pages = Math.max(1, Math.ceil(hits.length / PER));
            if (cur > pages) {
                cur = pages;
            }
            groups.forEach(function (g) {
                g.hidden = true;
            });
            var from = (cur - 1) * PER;
            hits.slice(from, from + PER).forEach(function (g, i) {
                g.hidden = false;
                $('td', g).textContent = from + i + 1;
            });
            none.hidden = hits.length > 0;
            wrap.hidden = hits.length === 0;
            count.textContent = hits.length ? 'Showing ' + (from + 1) + ' to ' + Math.min(from + PER, hits.length) + ' of ' + hits.length + ' account' + (hits.length === 1 ? '' : 's') : '';
            var html = '<button type="button" data-p="' + (cur - 1) + '" aria-label="Previous page"' + (cur === 1 ? ' disabled' : '') + '><i data-lucide="chevron-left" aria-hidden="true"></i></button>';
            for (var p = 1; p <= pages; p++) {
                html += '<button type="button" data-p="' + p + '"' + (p === cur ? ' aria-current="page"' : '') + '>' + p + '</button>';
            }
            html += '<button type="button" data-p="' + (cur + 1) + '" aria-label="Next page"' + (cur === pages ? ' disabled' : '') + '><i data-lucide="chevron-right" aria-hidden="true"></i></button>';
            pager.innerHTML = html;
            icons(pager);
        }

        if (pager) {
            pager.addEventListener('click', function (e) {
                var b = e.target.closest('button[data-p]');
                if (b && !b.disabled) {
                    cur = +b.getAttribute('data-p');
                    draw();
                }
            });
        }
        if (searchEl) {
            var st;
            searchEl.addEventListener('input', function () {
                clearTimeout(st);
                st = setTimeout(function () {
                    cur = 1;
                    draw();
                }, 200);
            });
        }
        draw();

        icons(page);
    })();
</script>
