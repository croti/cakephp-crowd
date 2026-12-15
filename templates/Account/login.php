<?php
/**
 * Sign-in form. Works with Crowd's own layout and with Cronyx's `login`
 * layout (blocks `title`, `below`; variable `subtitle`).
 *
 * @var \Cake\View\View $this
 * @var bool $remember Whether "stay signed in" is offered
 */
use function Cake\I18n\__d;

$this->assign('title', __d('crowd', 'Sign in'));
$this->set('subtitle', __d('crowd', 'With your e-mail address or user name.'));
?>
<?= $this->Form->create(null, ['class' => 'crowd-form']) ?>
<div class="mb-3">
    <?= $this->Form->control('identity', [
        'label' => ['text' => __d('crowd', 'E-mail or user name'), 'class' => 'form-label'],
        'class' => 'form-control',
        'autocomplete' => 'username',
        'autofocus' => true,
        'required' => true,
        'templates' => ['inputContainer' => '{{content}}'],
    ]) ?>
</div>
<div class="mb-3">
    <?= $this->Form->control('password', [
        'type' => 'password',
        'label' => ['text' => __d('crowd', 'Password'), 'class' => 'form-label'],
        'class' => 'form-control',
        'autocomplete' => 'current-password',
        'required' => true,
        'templates' => ['inputContainer' => '{{content}}'],
    ]) ?>
</div>
<?php if ($remember) : ?>
    <div class="form-check mb-3">
        <?= $this->Form->checkbox('remember_me', ['id' => 'crowd-remember', 'class' => 'form-check-input', 'hiddenField' => false]) ?>
        <label class="form-check-label" for="crowd-remember"><?= __d('crowd', 'Stay signed in') ?></label>
    </div>
<?php endif; ?>
<?= $this->Form->button(__d('crowd', 'Sign in'), ['class' => 'btn btn-primary w-100']) ?>
<?= $this->Form->end() ?>
