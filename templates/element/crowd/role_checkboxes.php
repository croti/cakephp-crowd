<?php
/**
 * Role choice as checkboxes (`roles._ids`).
 *
 * @var \Cake\View\View $this
 * @var array<int, string> $roles Roles the signed-in user may hand out
 * @var array<int> $checked Ids that are checked
 * @var string|null $error Error message
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$checked ??= [];
?>
<fieldset class="mb-3">
    <legend class="form-label fs-6 float-none"><?= __d('crowd', 'Roles') ?></legend>
    <input type="hidden" name="roles[_ids]" value="">
    <?php if ($roles === []) : ?>
        <p class="small text-body-secondary mb-0"><?= __d('crowd', 'There are no roles yet.') ?></p>
    <?php endif; ?>
    <?php foreach ($roles as $id => $name) : ?>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="roles[_ids][]" value="<?= (int)$id ?>"
                id="crowd-role-<?= (int)$id ?>"<?= in_array((int)$id, $checked, true) ? ' checked' : '' ?>>
            <label class="form-check-label" for="crowd-role-<?= (int)$id ?>"><?= h($name) ?></label>
        </div>
    <?php endforeach; ?>
    <?php if (!empty($error)) : ?>
        <div class="invalid-feedback d-block"><?= h($error) ?></div>
    <?php endif; ?>
</fieldset>
