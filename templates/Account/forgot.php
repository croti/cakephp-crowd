<?php
/**
 * @var \Cake\View\View $this
 */
use function Cake\I18n\__d;

$this->assign('title', __d('crowd', 'Forgot your password?'));
$this->set('subtitle', __d('crowd', 'We send you a link to choose a new one.'));
?>
<?= $this->Form->create(null, ['class' => 'crowd-form']) ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'email', 'options' => [
    'type' => 'email',
    'label' => __d('crowd', 'E-mail address'),
    'autocomplete' => 'email',
    'autofocus' => true,
    'required' => true,
]]) ?>
<?= $this->Form->button(__d('crowd', 'Send link'), ['class' => 'btn btn-primary w-100']) ?>
<?= $this->Form->end() ?>
<?php $this->start('below'); ?>
<?= $this->Html->link(__d('crowd', 'Back to sign-in'), ['action' => 'login']) ?>
<?php $this->end(); ?>
