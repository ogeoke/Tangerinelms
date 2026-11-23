<?php
/* Subscription payments: every tenant's for the base Super Admin, the tenant's own for a tenant admin (the controller filters). */
include_once __DIR__ . '/_ui.php';
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$payments = is_array($payments ?? null) ? $payments : [];
$allTenants = isBaseSuperAdmin();
$tone = static fn ($s) => ['completed' => 'success', 'successful' => 'success', 'pending' => 'warning', 'failed' => 'danger', 'refunded' => 'info'][$s] ?? '';
$paid = array_filter($payments, static fn ($p) => in_array($p['status'], ['completed', 'successful'], true));
$byCurrency = [];
foreach ($paid as $p) { $c = strtoupper((string) $p['currency']); $byCurrency[$c] = ($byCurrency[$c] ?? 0) + (float) $p['amount']; }
$pending = count(array_filter($payments, static fn ($p) => $p['status'] === 'pending'));
$failed = count(array_filter($payments, static fn ($p) => $p['status'] === 'failed'));
?>
<div class="mt">
  <header class="mt-page">
    <div class="mt-page__title">
      <h1><?php echo $allTenants ? 'Subscription payments' : 'Transactions'; ?></h1>
      <p><?php echo $allTenants ? 'Payments from every tenant and their status.' : 'Your subscription payments and their status.'; ?></p>
    </div>
  </header>

  <section class="mt-stats" aria-label="Summary">
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="wallet" aria-hidden="true"></i></span><div><div class="mt-stat__label">Collected</div><div class="mt-stat__value"><?php
      echo $byCurrency ? $e(implode(' · ', array_map(static fn ($c, $a) => $c . ' ' . number_format($a, 2), array_keys($byCurrency), $byCurrency))) : '0.00'; ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="circle-check" aria-hidden="true"></i></span><div><div class="mt-stat__label">Successful</div><div class="mt-stat__value"><?php echo count($paid); ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="clock" aria-hidden="true"></i></span><div><div class="mt-stat__label">Pending</div><div class="mt-stat__value"><?php echo $pending; ?></div></div></div>
    <div class="mt-card mt-stat"><span class="mt-stat__icon"><i data-lucide="circle-x" aria-hidden="true"></i></span><div><div class="mt-stat__label">Failed</div><div class="mt-stat__value"><?php echo $failed; ?></div></div></div>
  </section>

  <section class="mt-card mt-card--flush" aria-labelledby="mt-payments-title">
    <div class="mt-toolbar">
      <h2 id="mt-payments-title" class="mt-h2" style="margin:0">Payment history</h2>
      <?php if ($payments) { ?>
      <div class="mt-page__actions">
        <label class="mt-search"><span class="visually-hidden">Search payments</span><i data-lucide="search" aria-hidden="true"></i>
          <input type="search" class="mt-input" id="mtPaySearch" placeholder="Search<?php echo $allTenants ? ' tenant or' : ''; ?> package" autocomplete="off"></label>
        <label><span class="visually-hidden">Status</span>
          <select class="mt-input" id="mtPayStatus" style="min-width:9rem">
            <option value="">All statuses</option>
            <?php foreach (array_unique(array_column($payments, 'status')) as $s) { ?><option value="<?php echo $e($s); ?>"><?php echo $e(ucfirst((string) $s)); ?></option><?php } ?>
          </select></label>
      </div>
      <?php } ?>
    </div>
    <?php if (!$payments) { ?>
    <div class="mt-card__body"><p class="mt-empty mt-empty--lg"><i data-lucide="receipt" aria-hidden="true"></i>No payments yet.</p></div>
    <?php } else { ?>
    <div class="mt-table-wrap">
      <table class="mt-table" id="paymentsTable">
        <thead>
          <tr>
            <?php if ($allTenants) { ?><th scope="col">Tenant</th><?php } ?>
            <th scope="col">Package</th>
            <th scope="col" class="mt-num">Amount</th>
            <th scope="col">Period</th>
            <th scope="col">Paid on</th>
            <th scope="col">Method</th>
            <th scope="col">Status</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($payments as $payment) { ?>
          <tr data-status="<?php echo $e($payment['status']); ?>" data-search="<?php echo $e(mb_strtolower(($payment['tenant_name'] ?? '') . ' ' . $payment['package_name'])); ?>">
            <?php if ($allTenants) { ?><td class="mt-strong"><?php echo $e($payment['tenant_name']); ?></td><?php } ?>
            <td><?php echo $e($payment['package_name']); ?><?php if (!empty($payment['user_range'])) { ?><div class="mt-muted"><?php echo $e($payment['user_range']); ?> users</div><?php } ?></td>
            <td class="mt-num mt-nowrap"><span class="mt-strong"><?php echo $e(strtoupper((string) $payment['currency'])); ?> <?php echo number_format((float) $payment['amount'], 2); ?></span>
              <?php if ($payment['discount_amount'] > 0) { ?><div class="mt-muted">−<?php echo number_format((float) $payment['discount_amount'], 2); ?> discount</div><?php } ?></td>
            <td class="mt-nowrap"><?php echo $e($payment['period_formatted']); ?></td>
            <td class="mt-nowrap"><?php echo $e($payment['payment_date_formatted']); ?></td>
            <td><?php echo $e(ucwords((string) $payment['payment_method'])); ?></td>
            <td><span class="mt-badge<?php echo $tone($payment['status']) ? ' mt-badge--' . $tone($payment['status']) : ''; ?>"><?php echo $e(ucfirst((string) $payment['status'])); ?></span></td>
          </tr>
        <?php } ?>
          <tr id="mtPayNoMatch" hidden><td colspan="<?php echo $allTenants ? 7 : 6; ?>"><p class="mt-empty">No payments match.</p></td></tr>
        </tbody>
      </table>
    </div>
    <?php } ?>
  </section>
</div>
<script>
  (function () {
    var q = document.getElementById('mtPaySearch'), st = document.getElementById('mtPayStatus');
    if (!q) { return; }
    function filter() {
      var term = q.value.trim().toLowerCase(), s = st.value, shown = 0;
      document.querySelectorAll('#paymentsTable tbody tr[data-status]').forEach(function (tr) {
        var hit = (!term || tr.dataset.search.indexOf(term) !== -1) && (!s || tr.dataset.status === s);
        tr.hidden = !hit; if (hit) { shown++; }
      });
      document.getElementById('mtPayNoMatch').hidden = shown > 0;
    }
    q.addEventListener('input', filter); st.addEventListener('change', filter);
  })();
  if (window.lucide) { window.lucide.createIcons(); }
</script>
