<?php
defined('IN_TANGERINE365') or exit('Direct access is forbidden.');

use Plugin\Attestation\Attestation;

/** @var array $a the attestation to answer */
/** @var array $person */
/** @var array $course */
/** @var string $error */
/** @var string $typed name already typed, after an error */
/** @var bool $blocking the course, or part of it, stays closed until it is accepted */
/** @var string $courseUrl */
/** @var int $idCourse */
/** @var int $idItem */
/** @var bool $preview */
$object = Attestation::forObject($a) ? Attestation::plain($a['lo_title'] ?? '') : '';
echo getContentHeader($h($a['title']), [], $course['name']);
if ($preview) {
    echo '<div class="alert alert-info" role="note">This is a preview. Nothing is recorded. <a class="alert-link" href="index.php?r=lms/attestation/manage">Back to attestations</a></div>';
}
if ($error !== '') {
    echo '<div class="alert alert-danger" role="alert">' . $h($error) . '</div>';
} elseif ($a['state'] === 'declined') {
    echo '<div class="alert alert-warning" role="status">You declined this attestation on ' . $h($a['submission']['submitted_at']) . '.'
        . (!empty($a['mandatory']) ? ' It is required, so you can read it again and change your answer.' : ' You can change your answer.') . '</div>';
} elseif ($a['state'] === 'renew') {
    echo '<div class="alert alert-warning" role="status">This statement has changed since you accepted it. Please read it and respond again.</div>';
} elseif ($a['state'] === 'expired') {
    echo '<div class="alert alert-warning" role="status">Your earlier attestation has expired. Please read the statement and respond again.</div>';
} elseif ($a['state'] === 'accepted' && ($until = Attestation::validUntil($a, $a['submission']['submitted_at']))) {
    echo '<div class="alert alert-info" role="status">Your attestation is valid until ' . date('Y-m-d', $until) . '. You can respond again now to renew it.</div>';
} elseif ($blocking) {
    echo '<div class="alert alert-info" role="status">Please respond to this statement to '
        . (['before_lo' => 'open ' . $h($object), 'after_lo' => 'go on after ' . $h($object)][$a['placement']] ?? 'open the course') . '.</div>';
}
$details = array_filter(['Learner' => $person['full_name'], 'Employee ID' => $person['employee_id'], 'Course' => $course['name'], 'Learning object' => $object, 'Date' => date('Y-m-d')]);
?>
<form class="og-panel att-panel att-answer" method="post" action="index.php?r=lms/attestation/submit">
    <div class="att-statement"><?php echo $a['statement']; // purified when it was saved ?></div>
    <dl class="att-details">
        <?php foreach ($details as $label => $value): ?>
            <div><dt><?php echo $label; ?></dt><dd><?php echo $h($value); ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <fieldset<?php echo $preview ? ' disabled' : ''; ?>>
        <legend class="visually-hidden">Your response</legend>
        <input type="hidden" name="authentic_request" value="<?php echo $h($signature); ?>">
        <input type="hidden" name="id_course" value="<?php echo $idCourse; ?>">
        <input type="hidden" name="id_item" value="<?php echo $idItem; ?>">
        <input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
        <input type="hidden" name="hash" value="<?php echo $h($a['content_hash']); ?>">
        <?php if (!empty($a['require_full_name'])): ?>
            <div class="att-field">
                <label for="att-name">Type your full name to confirm</label>
                <input class="form-control" type="text" id="att-name" name="typed_name" maxlength="255" autocomplete="name" required value="<?php echo $h($typed); ?>">
            </div>
        <?php endif; ?>
        <?php if (!empty($a['require_signature'])): ?>
            <div class="att-field att-signature">
                <span id="att-sign-label">Draw your signature</span>
                <canvas id="att-sign" width="600" height="180" role="img" aria-labelledby="att-sign-label"></canvas>
                <input type="hidden" name="signature" id="att-signature">
                <div class="att-sign-tools">
                    <label for="att-sign-typed">Cannot draw? Type your signature</label>
                    <input class="form-control" type="text" id="att-sign-typed" maxlength="60" autocomplete="off">
                    <button class="btn btn-default btn-sm" type="button" id="att-sign-clear">Clear</button>
                </div>
                <p class="text-danger mb-0" id="att-sign-error" role="alert" hidden>Sign in the box before you accept.</p>
            </div>
        <?php endif; ?>
        <?php if ($a['response_type'] === 'checkbox'): ?>
            <label class="att-check"><input type="checkbox" name="confirm" value="1" required><span><?php
                echo in_array($a['placement'], ['start', 'before_lo'], true) ? 'I have read and understood the declaration.' : 'I hereby attest to the above declaration.'; ?></span></label>
        <?php endif; ?>
        <div class="att-buttons">
            <button class="btn btn-primary" type="submit" name="accept" value="1"><?php echo $h($a['accept_label']); ?></button>
            <button class="btn btn-default" type="submit" name="decline" value="1" formnovalidate><?php echo $h($a['decline_label']); ?></button>
        </div>
    </fieldset>
    <small class="text-muted">Version <?php echo Attestation::versionLabel($a['version']); ?></small>
</form>
<?php if (!$preview): ?>
    <p>
        <?php if (!$blocking): ?><a href="<?php echo $h($courseUrl); ?>">Continue without responding</a> · <?php
        elseif (Attestation::forObject($a)): ?><a href="index.php?modname=course&amp;op=aula&amp;idCourse=<?php echo $idCourse; ?>">Back to the course</a> · <?php endif; ?>
        <a href="index.php?r=lms/mycourses/show">Back to My Courses</a>
    </p>
<?php endif; ?>
<?php if (!empty($a['require_signature'])): ?>
<script>
(function () {
    const canvas = document.getElementById('att-sign'), typed = document.getElementById('att-sign-typed'), error = document.getElementById('att-sign-error');
    const pen = canvas.getContext('2d');
    let drawing = false, signed = false;
    const clear = () => {
        pen.fillStyle = '#fff';
        pen.fillRect(0, 0, canvas.width, canvas.height);
        pen.fillStyle = pen.strokeStyle = '#111';
        signed = false;
    };
    const at = (e) => {
        const box = canvas.getBoundingClientRect();
        return [(e.clientX - box.left) * canvas.width / box.width, (e.clientY - box.top) * canvas.height / box.height];
    };
    clear();
    pen.lineWidth = 3;
    pen.lineCap = pen.lineJoin = 'round';
    canvas.addEventListener('pointerdown', (e) => {
        if (<?php echo $preview ? 'true' : 'false'; ?>) return;
        if (typed.value) { typed.value = ''; clear(); }
        drawing = true;
        canvas.setPointerCapture(e.pointerId);
        pen.beginPath();
        pen.moveTo(...at(e));
    });
    canvas.addEventListener('pointermove', (e) => {
        if (!drawing) return;
        pen.lineTo(...at(e));
        pen.stroke();
        signed = true;
        error.hidden = true;
    });
    ['pointerup', 'pointercancel'].forEach((name) => canvas.addEventListener(name, () => { drawing = false; }));
    typed.addEventListener('input', () => {
        clear();
        const text = typed.value.trim();
        if (!text) return;
        let size = 72;
        do { pen.font = 'italic ' + size + 'px "Snell Roundhand", "Segoe Script", "Brush Script MT", cursive'; size -= 4; } while (pen.measureText(text).width > canvas.width - 40 && size > 12);
        pen.textBaseline = 'middle';
        pen.fillText(text, 20, canvas.height / 2);
        signed = true;
        error.hidden = true;
    });
    document.getElementById('att-sign-clear').addEventListener('click', () => { typed.value = ''; clear(); });
    canvas.closest('form').addEventListener('submit', (e) => {
        if (e.submitter && e.submitter.name === 'decline') return;
        if (!signed) {
            e.preventDefault();
            error.hidden = false;
            typed.focus();
            return;
        }
        document.getElementById('att-signature').value = canvas.toDataURL('image/png').split(',')[1];
    });
})();
</script>
<?php endif; ?>
