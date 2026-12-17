<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Attestation\Attestation;

/** @var array $a field values */
/** @var array $objects the course's learning objects, id => title */
/** @var int $id 0 for a new attestation */
/** @var int $version */
/** @var bool $answered learners answered the current version, so changed wording becomes a new one */
/** @var string[] $errors */
require_once _base_ . '/lib/lib.editor.php';

$select = static function (string $name, string $label, array $options, string $help = '') use ($a, $h): void {
    echo '<div class="att-field"><label for="att-' . $name . '">' . $label . '</label><select class="form-select" id="att-' . $name . '" name="' . $name . '">';
    foreach ($options as $value => $text) {
        echo '<option value="' . $value . '"' . ($a[$name] === $value ? ' selected' : '') . '>' . $h($text) . '</option>';
    }
    echo '</select>' . ($help ? '<small>' . $help . '</small>' : '') . '</div>';
};
$input = static function (string $name, string $label, string $attributes = 'type="text" maxlength="100" required', string $help = '') use ($a, $h): void {
    $value = strpos($attributes, 'type="date"') === 0 ? substr((string) $a[$name], 0, 10) : $a[$name];
    echo '<div class="att-field"><label for="att-' . $name . '">' . $label . '</label><input class="form-control" id="att-' . $name . '" name="' . $name . '" value="' . $h($value) . '" ' . $attributes . '>'
        . ($help ? '<small>' . $help . '</small>' : '') . '</div>';
};
$check = static function (string $name, string $label, string $help = '', string $class = '') use ($a): void {
    echo '<label class="att-check ' . $class . '"><input type="checkbox" name="' . $name . '" value="1"' . (!empty($a[$name]) ? ' checked' : '') . '><span>' . $label
        . ($help ? '<small>' . $help . '</small>' : '') . '</span></label>';
};

echo getContentHeader($id ? 'Edit attestation' : 'New attestation', [['label' => 'Attestations', 'url' => 'index.php?r=lms/attestation/manage'], ['label' => $id ? 'Edit' : 'New']],
    $id ? 'Version ' . Attestation::versionLabel($version) : 'Learners see the title and statement exactly as you write them here.');
foreach ($errors as $error) {
    echo getErrorUi($h($error));
}
echo Form::openForm('attestation_form', 'index.php?r=lms/attestation/save', 'att-form');
?>
    <input type="hidden" name="id" value="<?php echo $id; ?>">
    <input type="hidden" name="version" value="<?php echo $version; ?>">

    <section class="og-panel att-panel">
        <h2>Statement</h2>
        <?php $input('title', 'Title', 'type="text" maxlength="255" required'); ?>
        <div class="att-grid">
            <?php $select('type', 'Type', Attestation::TYPES); $select('placement', 'Placement', Attestation::PLACEMENTS); ?>
        </div>
        <div class="att-object-only"><?php
            $a['id_org'] = (int) ($a['id_org'] ?? 0);
            $select('id_org', 'Learning object or assessment', [0 => $objects ? 'Choose one' : 'This course has no learning objects yet'] + $objects,
                'Before: asked when the learner opens it. After: asked once the learner has completed it, or passed it if it is an assessment.'); ?></div>
        <div class="att-field">
            <label for="att-statement">What the learner attests to</label>
            <?php echo loadHtmlEditor('attestation_form', 'att-statement', 'statement', (string) $a['statement'], '', false, true); ?>
        </div>
        <?php if ($answered): ?>
            <div class="alert alert-info" role="note">
                <p>Learners have already answered this version. If you change the title, statement or response, it is saved as version <?php echo Attestation::versionLabel($version + 1); ?> and their earlier answers are kept.</p>
                <label class="att-check"><input type="checkbox" name="reattest" value="1"><span>Ask everyone to attest again to the new version<small>Leave this off for small corrections. Learners who completed the course keep their completion and certificate.</small></span></label>
            </div>
        <?php endif; ?>
    </section>

    <section class="og-panel att-panel">
        <h2>Response</h2>
        <div class="att-grid">
            <?php $select('response_type', 'How learners respond', Attestation::RESPONSES); ?>
            <?php $input('accept_label', 'Acceptance button'); $input('decline_label', 'Decline button'); ?>
        </div>
        <?php $check('require_full_name', 'Learners must type their full name', 'It is compared with the name on their profile.'); ?>
        <?php $check('require_signature', 'Learners must sign', 'They draw their signature on the screen, or type it if they cannot draw. It is kept with the record and printed on its PDF.'); ?>
        <?php $check('allow_resubmission', 'Learners may submit again after accepting', 'A learner who declined can always respond again.'); ?>
        <?php $check('notify_decline', 'Email the course teachers when a learner declines'); ?>
    </section>

    <section class="og-panel att-panel">
        <h2>Requirement</h2>
        <?php $check('mandatory', 'This attestation is mandatory'); ?>
        <fieldset class="att-holds">
            <legend>Until it is accepted, hold:</legend>
            <?php $check('block_progress', '<span class="att-progress">Access to the course</span>', '', 'att-progress-only'); ?>
            <?php $check('block_completion', 'Course completion', 'The course is completed as soon as the learner accepts.'); ?>
            <?php $check('block_certificate', 'The certificate', 'Certificates already issued stay valid.'); ?>
        </fieldset>
    </section>

    <section class="og-panel att-panel">
        <h2>Dates</h2>
        <div class="att-grid">
            <?php $input('valid_from', 'Effective date', 'type="date"', 'Empty: as soon as it is switched on.'); ?>
            <?php $input('valid_months', 'Valid for (months)', 'type="number" min="0" max="120" required', '0: an acceptance does not expire.'); ?>
            <?php $input('renew_on', 'Everyone renews on', 'type="date"', 'Acceptances given before this date expire on it.'); ?>
            <?php $input('remind_days', 'Remind learners (days before)', 'type="number" min="0" max="180" required', 'Emails each learner that many days before their acceptance expires, and once more when it has. 0: no emails.'); ?>
        </div>
    </section>

    <section class="og-panel att-panel">
        <?php $check('enabled', 'Switched on'); ?>
        <?php $check('ask_completed', 'Also ask learners who already completed the course', 'They get a prompt when they sign in. They keep their completion and any certificate already issued.'); ?>
        <div class="att-holds att-completed-only"><?php $check('email_completed', 'Email them when I save', 'Goes once to each learner who completed the course and still has to answer. Tick it again later to send a reminder.'); ?></div>
    </section>

    <div class="att-buttons">
        <button class="btn btn-primary" type="submit">Save attestation</button>
        <a class="btn btn-default" href="index.php?r=lms/attestation/manage">Cancel</a>
    </div>
<?php echo Form::closeForm(); ?>
<script>
(function () {
    const form = document.getElementById('attestation_form');
    const sync = () => {
        form.querySelector('.att-holds').hidden = !form.mandatory.checked;
        form.querySelector('.att-completed-only').hidden = !form.enabled.checked || !form.ask_completed.checked;
        form.querySelector('.att-progress-only').hidden = form.placement.value === 'end';
        form.querySelector('.att-progress').textContent = {before_lo: 'Access to that learning object', after_lo: 'Access to the learning objects that come after it'}[form.placement.value] || 'Access to the course';
        form.querySelector('.att-object-only').hidden = !form.placement.value.endsWith('_lo');
    };
    form.addEventListener('change', sync);
    sync();
})();
</script>
