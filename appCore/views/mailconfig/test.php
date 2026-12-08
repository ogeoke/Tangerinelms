<?php

// Settings > Test Email (1Gov). Expects $test ([] or recipient, sent, error), $api_url, $api_sender, $queue_active, $logger_active.
$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };

echo getContentHeader('Test Email', [['label' => 'System Configuration'], ['label' => 'Test Email']],
    'Send a test email through the 1Gov Email API to confirm that the LMS can deliver email.');
?>
<div class="row">
    <div class="col-12 col-lg-8">
        <div class="box">
            <div class="box-body">
                <?php if ($test): ?>
                    <div class="alert <?php echo $test['sent'] ? 'alert-success' : 'alert-danger'; ?>" role="alert">
                        <?php if ($test['sent']): ?>
                            The Email API accepted the test email for <strong><?php echo $e($test['recipient']); ?></strong>. Check the inbox (and the spam folder).
                        <?php else: ?>
                            The test email<?php echo $test['recipient'] !== '' ? ' to <strong>' . $e($test['recipient']) . '</strong>' : ''; ?> was not sent: <?php echo $e($test['error']); ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="index.php?r=adm/mailconfig/sendtest" class="row g-2 align-items-end mb-3">
                    <input type="hidden" name="authentic_request" value="<?php echo $e(Util::getSignature()); ?>" />
                    <div class="col-12 col-md-8">
                        <label class="form-label" for="test_recipient">Send a test email to</label>
                        <input type="email" class="form-control" id="test_recipient" name="recipient" maxlength="255" required
                               value="<?php echo $e($test['recipient'] ?? ''); ?>" placeholder="name@example.gov.ng" />
                    </div>
                    <div class="col-12 col-md-auto">
                        <button type="submit" class="forma-button w-100">Send test email</button>
                    </div>
                </form>

                <dl class="row mb-0">
                    <dt class="col-sm-4">Email API endpoint</dt>
                    <dd class="col-sm-8"><?php echo $e($api_url); ?></dd>
                    <dt class="col-sm-4">API sender</dt>
                    <dd class="col-sm-8"><?php echo $e($api_sender); ?></dd>
                    <dt class="col-sm-4">Email queue</dt>
                    <dd class="col-sm-8"><?php echo $queue_active
                        ? 'On: other emails wait for the queue cron job. The test skips the queue, so a test that arrives while other emails do not points to the cron job.'
                        : 'Off: emails are sent at once.'; ?></dd>
                    <dt class="col-sm-4">Emails Logger</dt>
                    <dd class="col-sm-8"><?php echo $logger_active ? 'On: the test is recorded under Reports &gt; Emails Logger.' : 'Off: the test is not recorded.'; ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
