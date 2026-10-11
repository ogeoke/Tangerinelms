<?php
echo getContentHeader(
    'Service Account',
    [['label' => 'Users'], ['label' => 'User Management'], ['label' => 'Service Account', 'url' => 'index.php?r=adm/serviceaccount/show'], ['label' => 'Operator codes']],
    'One-time codes for ' . $userid
);
?>
<div class="row"><div class="col-12"><div class="box">
    <div class="box-header">
        <h3 class="box-title border-0 primary-color fw-bold">Operator codes for <?php echo htmlspecialchars($userid); ?></h3>
        <h6 class="box-subtitle text-muted">Copy each code now and hand it to its owner. Only a hash is stored, so a code cannot be shown again.</h6>
    </div>
    <div class="box-body">
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>Operator</th><th>Email</th><th>Code</th></tr></thead>
                <tbody>
                <?php foreach ($codes as $c): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($c['name']); ?></td>
                        <td><?php echo htmlspecialchars($c['email']); ?></td>
                        <td><code class="fs-5"><?php echo htmlspecialchars($c['code']); ?></code></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <a href="index.php?r=adm/serviceaccount/show" class="forma-button mt-3 d-inline-block">Done</a>
    </div>
</div></div></div>
