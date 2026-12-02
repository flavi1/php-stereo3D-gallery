<form method="get" action="" class="lang" id="lang-form">
    <?php foreach ($langFields as [$fieldName, $fieldValue]) : ?>
        <input type="hidden" name="<?= $e($fieldName) ?>" value="<?= $e($fieldValue) ?>">
    <?php endforeach; ?>
    <label for="lang-select"><?= $e($t['language']) ?></label>
    <select id="lang-select" name="lang">
        <?php foreach ($languages as $code => $name) : ?>
            <option value="<?= $e($code) ?>" lang="<?= $e($code) ?>"<?= $code === $lang ? ' selected' : '' ?>><?= $e($name) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn lang__go"><?= $e($t['days_apply']) ?></button>
</form>
