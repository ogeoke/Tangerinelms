<div class="content-header">
</div>
<div class="row">
    <div class="col-12">
        <div class="box">
            <div class="box-header">
                <div class="row align-items-center g-2">
                    <div class="col">
                        <h3 class="box-title border-0 primary-color fw-bold">Subscription Payments</h3>
                        <h6 class="box-subtitle text-muted">View payment history, track payment status.
                        </h6>
                    </div>
                </div>
            </div>
            <div class="box-body">
                <div class="table-responsive">
                    <table class="table table-striped m-0" id="paymentsTable">
                        <thead>
                        <tr style="background-color: #f0f0f0;">
                            <th>Tenant</th>
                            <th>Subscription</th>
                            <th>User Range</th>
                            <th>Amount</th>
                            <th>Currency</th>
                            <th>Period</th>
                            <th>Payment Date</th>
                            <th>Payment Method</th>
                            <th>Status</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php
                        if (!empty($payments)) {
                            foreach ($payments as $payment) {
                                $statusClass = [
                                    'completed' => 'success',
                                    'successful' => 'success',
                                    'pending' => 'warning',
                                    'failed' => 'danger',
                                    'refunded' => 'info',
                                    'disputed' => 'secondary'
                                ][$payment['status']] ?? 'secondary';
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex flex-column">
                                            <span class="fw-bold"><?= htmlspecialchars($payment['tenant_name']) ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-column">
                                            <span class="fw-bold"><?= htmlspecialchars($payment['package_name']) ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="fw-bold">
                                            <?= htmlspecialchars($payment['user_range']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-column">
                                            <span class="fw-bold"><?= number_format($payment['amount'], 2) ?></span>
                                            <?php if ($payment['discount_amount'] > 0): ?>
                                                <small class="text-success">-<?= number_format($payment['discount_amount'], 2) ?>
                                                    discount</small>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td><?= strtoupper($payment['currency']) ?></td>
                                    <td><?= $payment['period_formatted'] ?></td>
                                    <td><?= $payment['payment_date_formatted'] ?></td>
                                    <td><?= ucwords($payment['payment_method']) ?></td>
                                    <td>
                        <span class="badge bg-<?= $statusClass ?>">
                            <?= ucfirst($payment['status']) ?>
                        </span>
                                    </td>
                                </tr>
                                <?php
                            }
                        } else {
                            ?>
                            <tr>
                                <td colspan="8" class="text-center py-4">
                                    <div class="d-flex flex-column align-items-center">
                                        <i data-lucide="receipt" class="lucide-5x text-muted mb-2"></i>
                                        <p class="text-muted">No payment records found</p>
                                    </div>
                                </td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

    </div>
</div>
