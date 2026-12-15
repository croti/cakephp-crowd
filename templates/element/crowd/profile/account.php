<?php
/**
 * Account fields of the profile form: name, user name, e-mail address and
 * the current password (needed for a new e-mail address).
 *
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 */
use function Cake\I18n\__d;

?>
<?= $this->element('Crowd.crowd/field', ['field' => 'name', 'options' => [
    'label' => __d('crowd', 'Name'),
    'autocomplete' => 'name',
]]) ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'username', 'options' => [
    'label' => __d('crowd', 'User name'),
    'autocomplete' => 'username',
    'help' => __d('crowd', 'Optional; you can sign in with it instead of the e-mail address.'),
]]) ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'email', 'options' => [
    'type' => 'email',
    'label' => __d('crowd', 'E-mail address'),
    'autocomplete' => 'email',
]]) ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'current_password', 'options' => [
    'type' => 'password',
    'label' => __d('crowd', 'Current password'),
    'autocomplete' => 'current-password',
    'required' => false,
    'value' => '',
    'help' => __d('crowd', 'Only needed for a new e-mail address.'),
]]) ?>
