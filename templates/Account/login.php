<?php
/**
 * Sign-in form. Works with Crowd's own layout and with Cronyx's `login`
 * layout (blocks `title`, `below`; variable `subtitle`).
 *
 * @var \Cake\View\View $this
 * @var bool $remember Whether "stay signed in" is offered
 * @var bool $registrationOpen Whether people may register
 */
use function Cake\I18n\__d;

$this->assign('title', __d('crowd', 'Sign in'));
$this->set('subtitle', __d('crowd', 'With your e-mail address or user name.'));
?>
<?= $this->Form->create(null, ['class' => 'crowd-form']) ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'identity', 'options' => [
    'label' => __d('crowd', 'E-mail or user name'),
    'autocomplete' => 'username',
    'autofocus' => true,
    'required' => true,
]]) ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'password', 'options' => [
    'type' => 'password',
    'label' => __d('crowd', 'Password'),
    'autocomplete' => 'current-password',
    'required' => true,
]]) ?>
<?php if ($remember) : ?>
    <?= $this->element('Crowd.crowd/field', ['field' => 'remember_me', 'options' => [
        'type' => 'checkbox',
        'label' => __d('crowd', 'Stay signed in'),
        'hiddenField' => false,
    ]]) ?>
<?php endif; ?>
<?= $this->Form->button(__d('crowd', 'Sign in'), ['class' => 'btn btn-primary w-100']) ?>
<?= $this->Form->end() ?>
<?php $this->start('below'); ?>
<?= $this->Html->link(__d('crowd', 'Forgot your password?'), ['action' => 'forgot']) ?>
<?php if ($registrationOpen) : ?>
    <span class="mx-2 text-body-tertiary">·</span>
    <?= $this->Html->link(__d('crowd', 'Create an account'), ['action' => 'register']) ?>
<?php endif; ?>
<?php $this->end(); ?>
