<?php
/**
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 */
use function Cake\I18n\__d;

$this->assign('title', __d('crowd', 'Create an account'));
?>
<?= $this->Form->create($user, ['class' => 'crowd-form']) ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'name', 'options' => [
    'label' => __d('crowd', 'Name'),
    'autocomplete' => 'name',
]]) ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'email', 'options' => [
    'type' => 'email',
    'label' => __d('crowd', 'E-mail address'),
    'autocomplete' => 'email',
]]) ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'password', 'options' => [
    'type' => 'password',
    'label' => __d('crowd', 'Password'),
    'autocomplete' => 'new-password',
    'help' => \Crowd\Validation\PasswordRules::hint(),
    'value' => '',
]]) ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'password_confirm', 'options' => [
    'type' => 'password',
    'label' => __d('crowd', 'Repeat password'),
    'autocomplete' => 'new-password',
    'value' => '',
    'required' => true,
]]) ?>
<?= $this->Form->button(__d('crowd', 'Create account'), ['class' => 'btn btn-primary w-100']) ?>
<?= $this->Form->end() ?>
<?php $this->start('below'); ?>
<?= __d('crowd', 'Already registered?') ?> <?= $this->Html->link(__d('crowd', 'Sign in'), ['action' => 'login']) ?>
<?php $this->end(); ?>
