<?php
$meeting = isset($meeting) && is_array($meeting) ? $meeting : [];
$participants = isset($participants) && is_array($participants) ? $participants : [];
$attendance = isset($attendance) && is_array($attendance) ? $attendance : [];

echo getContentHeader(
    'Manage Meeting',
    [],
    'Manage participants and view attendance for this meeting.',
    [
        [
            'label' => 'Back to Meetings',
            'url' => 'index.php?r=lms/tangerinelive/show',
            'class' => 'btn-sm forma-button forma-button-v1',
            'icon' => '<i class="fa fa-arrow-left"></i>',
        ],
    ]
);
?>

<div class="box">
    <div class="box-body">
        <h4><?= htmlspecialchars($meeting['title'] ?? '') ?></h4>
        <p><strong>Provider:</strong> <?= htmlspecialchars($meeting['provider'] ?? '') ?></p>
        <p><strong>Start:</strong> <?= htmlspecialchars($meeting['start'] ?? '') ?></p>

        <hr>

        <h5>Participants</h5>

        <table class="table">
            <thead>
            <tr><th>User</th><th>Added At</th><th>Actions</th></tr>
            </thead>
            <tbody>
            <?php foreach ($participants as $p): ?>
                <tr>
                    <td><?= htmlspecialchars($p['label']) ?></td>
                    <td><?= htmlspecialchars($p['created_at']) ?></td>
                    <td>
                        <form method="post" action="index.php?r=lms/tangerinelive/manage&id=<?= (int)$meeting['id'] ?>" style="display:inline-block;">
                            <input type="hidden" name="action" value="remove_participant">
                            <input type="hidden" name="user_id" value="<?= (int)$p['user_id'] ?>">
                            <button type="submit" class="btn btn-sm btn-danger">Remove</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <form method="post" action="index.php?r=lms/tangerinelive/manage&id=<?= (int)$meeting['id'] ?>" class="mb-4">
            <input type="hidden" name="action" value="add_participant">
            <div class="d-flex gap-2 align-items-center">
                <input type="number" name="user_id" class="form-control w-auto" placeholder="User ID to add" required>
                <button type="submit" class="forma-button">Add Participant</button>
            </div>
        </form>

        <hr>

        <h5>Attendance</h5>
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                <tr>
                    <th>User</th>
                    <th>Status</th>
                    <th>Joined At</th>
                    <th>Left At</th>
                    <th>Duration (min)</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($attendance as $a): ?>
                    <tr>
                        <td><?= htmlspecialchars($a['user_label']) ?></td>
                        <td><?= htmlspecialchars(ucfirst($a['attendance_status'])) ?></td>
                        <td><?= htmlspecialchars($a['joined_at']) ?></td>
                        <td><?= htmlspecialchars($a['left_at']) ?></td>
                        <td><?= (int)$a['total_duration_minutes'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

