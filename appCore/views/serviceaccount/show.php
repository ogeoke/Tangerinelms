<?php
$h = static function ($v) { return htmlspecialchars((string)$v); };
$rows = !empty($old['operators']) ? $old['operators'] : [['name' => '', 'email' => '']];
$operatorRow = static function ($name, $email, $removable) use ($h) {
    return '<div class="row g-2 mb-2 op-row">'
        . '<div class="col-md-5"><input type="text" class="form-control" name="op_name[]" placeholder="Operator full name" value="' . $h($name) . '"></div>'
        . '<div class="col-md-5"><input type="email" class="form-control" name="op_email[]" placeholder="Operator email" value="' . $h($email) . '"></div>'
        . '<div class="col-md-2">' . ($removable ? '<button type="button" class="btn btn-sm btn-outline-danger op-remove">Remove</button>' : '') . '</div></div>';
};
?>
<div class="content-header"></div>
<div class="row"><div class="col-12">
    <?php foreach ($errors as $e): ?><div class="alert alert-danger"><?php echo $h($e); ?></div><?php endforeach; ?>
    <?php if ($notice): ?><div class="alert alert-success"><?php echo $h($notice); ?></div><?php endif; ?>

    <div class="box">
        <div class="box-header">
            <h3 class="box-title border-0 primary-color fw-bold">Flag a service account</h3>
            <h6 class="box-subtitle text-muted">A service account is the shared vendor login. After the password, each person must enter their own operator code, and every audit entry records who it was.</h6>
        </div>
        <div class="box-body">
            <div class="alert alert-info">Add at least one operator before saving. The account cannot be flagged without one, otherwise nobody could sign in to it.</div>
            <?php echo Form::openForm('service_account_form', 'index.php?r=adm/serviceaccount/save', false, false, '', 'novalidate'); ?>
            <div class="mb-3">
                <label class="form-label" for="sa_userid">Account username</label>
                <input type="text" class="form-control" id="sa_userid" name="userid" list="sa_userid_list" autocomplete="off" placeholder="Type at least 3 letters, then pick a super admin" value="<?php echo $h($old['userid'] ?? ''); ?>" required>
                <datalist id="sa_userid_list"></datalist>
                <div class="form-text">Only super admin accounts can be selected.</div>
            </div>
            <label class="form-label">Operators</label>
            <div id="op-rows"><?php foreach ($rows as $i => $r) { echo $operatorRow($r['name'], $r['email'], $i > 0); } ?></div>
            <button type="button" class="btn btn-sm btn-outline-secondary mb-3" id="op-add">+ Add another operator</button>
            <div><button type="submit" class="forma-button" id="sa-save">Save service account</button></div>
            <?php echo Form::closeForm(); ?>
        </div>
    </div>

    <div class="box mt-4">
        <div class="box-header"><h3 class="box-title border-0 primary-color fw-bold">Service accounts</h3></div>
        <div class="box-body">
        <?php if (!$accounts): ?><p class="text-muted">No service account yet.</p><?php endif; ?>
        <?php foreach ($accounts as $a): ?>
            <div class="card mb-3"><div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong><?php echo $h(\FormaLms\lib\Forma::getAclManager()->relativeId($a['userid'])); ?></strong>
                    <?php echo Form::openForm('unflag_' . (int)$a['idst'], 'index.php?r=adm/serviceaccount/unflag', false, false, '', 'data-confirm="Remove the service account flag? Its operators are kept."'); ?>
                        <input type="hidden" name="idst" value="<?php echo (int)$a['idst']; ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">Remove flag</button>
                    <?php echo Form::closeForm(); ?>
                </div>
                <table class="table table-sm">
                    <thead><tr><th>Operator</th><th>Email</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($a['operators'] as $o): ?>
                        <tr>
                            <td><?php echo $h($o['name']); ?></td>
                            <td><?php echo $h($o['email']); ?></td>
                            <td><?php echo !empty($o['active']) ? 'Active' : 'Deactivated'; ?></td>
                            <td><?php if (!empty($o['active'])): ?>
                                <?php echo Form::openForm('deact_' . (int)$o['id_operator'], 'index.php?r=adm/serviceaccount/deactivate', false, false, '', 'data-confirm="Deactivate this operator? They will no longer be able to sign in to the service account."'); ?>
                                    <input type="hidden" name="id_operator" value="<?php echo (int)$o['id_operator']; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Deactivate</button>
                                <?php echo Form::closeForm(); ?>
                            <?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php echo Form::openForm('addop_' . (int)$a['idst'], 'index.php?r=adm/serviceaccount/addoperator', false, false, '', 'novalidate'); ?>
                    <input type="hidden" name="idst" value="<?php echo (int)$a['idst']; ?>">
                    <?php echo $operatorRow('', '', false); ?>
                    <button type="submit" class="btn btn-sm forma-button">Add operator</button>
                <?php echo Form::closeForm(); ?>
            </div></div>
        <?php endforeach; ?>
        </div>
    </div>
</div></div>
<script>
(function () {
    var rows = document.getElementById('op-rows');
    var tpl = <?php echo json_encode($operatorRow('', '', true)); ?>;
    document.getElementById('op-add').addEventListener('click', function () { rows.insertAdjacentHTML('beforeend', tpl); });
    rows.addEventListener('click', function (e) { if (e.target.classList.contains('op-remove')) e.target.closest('.op-row').remove(); });
    // suggest existing users from 3 letters (super admins only)
    var userInput = document.getElementById('sa_userid'), list = document.getElementById('sa_userid_list'), known = {}, timer;
    if (userInput.value.trim()) known[userInput.value.trim()] = true; // re-rendered after a server error; server re-checks it
    userInput.addEventListener('input', function () {
        clearTimeout(timer);
        var q = userInput.value.trim();
        if (q.length < 3) { list.innerHTML = ''; return; }
        timer = setTimeout(function () {
            fetch('ajax.adm_server.php?r=adm/serviceaccount/suggest&query=' + encodeURIComponent(q), {credentials: 'same-origin'})
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    list.innerHTML = '';
                    (data.users || []).forEach(function (u) {
                        known[u.userid] = true;
                        var o = document.createElement('option');
                        o.value = u.userid;
                        o.label = u.name;
                        list.appendChild(o);
                    });
                })
                .catch(function () {});
        }, 250);
    });
    // block saving until one operator has both a name and an email (server re-checks)
    document.getElementById('service_account_form').addEventListener('submit', function (e) {
        var ok = Array.prototype.some.call(rows.querySelectorAll('.op-row'), function (r) {
            return r.querySelector('[name="op_name[]"]').value.trim() && r.querySelector('[name="op_email[]"]').value.trim();
        });
        if (!known[userInput.value.trim()]) { e.preventDefault(); LMSNotification.error('Pick a super admin account from the suggestions.'); return; }
        if (!ok) { e.preventDefault(); LMSNotification.error('Add at least one operator (name and email) before saving.'); }
    });
    // confirmations use the LMS SweetAlert style
    document.addEventListener('submit', function (e) {
        var msg = e.target.getAttribute && e.target.getAttribute('data-confirm');
        if (!msg || e.target.dataset.confirmed) return;
        e.preventDefault();
        Swal.fire({
            title: 'Are you sure?', text: msg, icon: 'warning', showCancelButton: true,
            confirmButtonText: 'Confirm', cancelButtonText: 'Cancel',
            customClass: {confirmButton: 'forma-button btn-sm me-2', cancelButton: 'forma-button forma-button-v1 btn-sm'},
            buttonsStyling: false
        }).then(function (r) { if (r.isConfirmed) { e.target.dataset.confirmed = '1'; e.target.submit(); } });
    });
})();
</script>
