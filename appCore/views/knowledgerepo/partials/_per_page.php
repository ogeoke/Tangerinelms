<?php include __DIR__ . "/_view.php"; ?>
<form method="get" action="index.php" class="knr-per-page">
    <?php foreach (($queryParams ?? []) as $name => $value) :
        ?><input type="hidden" name="<?= $krEscape($name) ?>"
                                                                      value="<?= $krEscape($value) ?>" /><?php
    endforeach; ?>
    <input type="hidden" name="page" value="1"/>
    <label for="<?= $krEscape($selectId ?? '') ?>">Items per page</label>
    <select id="<?= $krEscape($selectId ?? '') ?>" name="per_page"
            class="form-select js-knr-per-page"><?php foreach (($perPageOptions ?? []) as $option) : ?>
            <option value="<?= (int)$option ?>"<?= (int)($perPage ?? 0) === (int)$option ? ' selected' : '' ?>><?= (int)$option ?></option><?php
                                                endforeach; ?>
    </select>
</form>
