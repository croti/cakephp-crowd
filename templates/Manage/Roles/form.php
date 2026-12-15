<?php
/**
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\Role $role
 */
use function Cake\I18n\__d;

$title = $role->isNew() ? __d('crowd', 'New role') : (string)$role->getOriginal('name');
echo $this->element('Crowd.crowd/manage_header', [
    'title' => $title,
    'crumbs' => [[__d('crowd', 'Roles'), ['action' => 'index']], [$title]],
]);
?>
<div class="card" style="max-width: 40rem;">
    <div class="card-body">
        <?= $this->Form->create($role, ['class' => 'crowd-form']) ?>
        <?= $this->element('Crowd.crowd/field', ['field' => 'name', 'options' => [
            'label' => __d('crowd', 'Name'),
        ]]) ?>
        <?= $this->element('Crowd.crowd/field', ['field' => 'alias', 'options' => [
            'label' => __d('crowd', 'Alias'),
            'help' => __d('crowd', 'Short name for code and the command line, e.g. "editor".'),
        ]]) ?>
        <?= $this->element('Crowd.crowd/field', ['field' => 'description', 'options' => [
            'type' => 'textarea',
            'rows' => 2,
            'label' => __d('crowd', 'Description'),
        ]]) ?>
        <?php if ($this->User->user()?->isSuper()) : ?>
            <?= $this->element('Crowd.crowd/field', ['field' => 'is_super', 'options' => [
                'type' => 'checkbox',
                'label' => __d('crowd', 'Super role: may do everything, without the matrix'),
            ]]) ?>
        <?php endif; ?>
        <?= $this->Form->button(__d('crowd', 'Save'), ['class' => 'btn btn-primary']) ?>
        <?= $this->Html->link(__d('crowd', 'Cancel'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
        <?= $this->Form->end() ?>
    </div>
</div>
