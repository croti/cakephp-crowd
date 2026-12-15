<?php
/**
 * New password after a reset link or an invitation.
 *
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var bool $invitation
 */
use function Cake\I18n\__d;

$this->assign('title', $invitation ? __d('crowd', 'Welcome') : __d('crowd', 'Choose a new password'));
$this->set('subtitle', $invitation
    ? __d('crowd', 'Choose a password for {0}.', $user->email)
    : $user->email);
?>
<?= $this->Form->create($user, ['class' => 'crowd-form']) ?>
<?php if ($invitation) : ?>
    <?= $this->element('Crowd.crowd/field', ['field' => 'name', 'options' => [
        'label' => __d('crowd', 'Name'),
        'autocomplete' => 'name',
    ]]) ?>
<?php endif; ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'password', 'options' => [
    'type' => 'password',
    'label' => __d('crowd', 'New password'),
    'autocomplete' => 'new-password',
    'help' => \Crowd\Validation\PasswordRules::hint(),
    'value' => '',
    'required' => true,
    'autofocus' => !$invitation,
]]) ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'password_confirm', 'options' => [
    'type' => 'password',
    'label' => __d('crowd', 'Repeat password'),
    'autocomplete' => 'new-password',
    'value' => '',
    'required' => true,
]]) ?>
<?= $this->Form->button($invitation ? __d('crowd', 'Create account') : __d('crowd', 'Save password'), ['class' => 'btn btn-primary w-100']) ?>
<?= $this->Form->end() ?>
