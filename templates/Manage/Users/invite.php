<?php
/**
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var array<int, string> $roles
 */
use function Cake\I18n\__d;

$title = __d('crowd', 'Invite');
echo $this->element('Crowd.crowd/manage_header', [
    'title' => $title,
    'crumbs' => [[__d('crowd', 'Users'), ['action' => 'index']], [$title]],
]);
$roleIds = array_map(fn($role): int => (int)$role->id, (array)($user->roles ?? []));
?>
<div class="card" style="max-width: 40rem;">
    <div class="card-body">
        <p class="text-body-secondary"><?= __d('crowd', 'The person gets an e-mail with a link to choose a password.') ?></p>
        <?= $this->Form->create($user, ['class' => 'crowd-form']) ?>
        <?= $this->element('Crowd.crowd/field', ['field' => 'email', 'options' => [
            'type' => 'email',
            'label' => __d('crowd', 'E-mail address'),
            'autocomplete' => 'off',
        ]]) ?>
        <?= $this->element('Crowd.crowd/field', ['field' => 'name', 'options' => [
            'label' => __d('crowd', 'Name'),
            'autocomplete' => 'off',
            'help' => __d('crowd', 'Optional; they can change it.'),
        ]]) ?>
        <?= $this->element('Crowd.crowd/role_checkboxes', ['roles' => $roles, 'checked' => $roleIds]) ?>
        <?= $this->Form->button(__d('crowd', 'Send invitation'), ['class' => 'btn btn-primary']) ?>
        <?= $this->Html->link(__d('crowd', 'Cancel'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
        <?= $this->Form->end() ?>
    </div>
</div>
