<?php
/**
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 */
use function Cake\I18n\__d;

$this->assign('title', __d('crowd', 'Change password'));
?>
<div class="row">
    <div class="crowd-profile col-lg-8 col-xl-6">
        <?= $this->element('Crowd.crowd/page_title') ?>
        <div class="card">
            <div class="card-body">
                <?= $this->Form->create($user, ['class' => 'crowd-form']) ?>
                <?= $this->element('Crowd.crowd/field', ['field' => 'current_password', 'options' => [
                    'type' => 'password',
                    'label' => __d('crowd', 'Current password'),
                    'autocomplete' => 'current-password',
                    'value' => '',
                    'required' => true,
                ]]) ?>
                <?= $this->element('Crowd.crowd/field', ['field' => 'password', 'options' => [
                    'type' => 'password',
                    'label' => __d('crowd', 'New password'),
                    'autocomplete' => 'new-password',
                    'help' => \Crowd\Validation\PasswordRules::hint(),
                    'value' => '',
                    'required' => true,
                ]]) ?>
                <?= $this->element('Crowd.crowd/field', ['field' => 'password_confirm', 'options' => [
                    'type' => 'password',
                    'label' => __d('crowd', 'Repeat new password'),
                    'autocomplete' => 'new-password',
                    'value' => '',
                    'required' => true,
                ]]) ?>
                <?= $this->Form->button(__d('crowd', 'Change password'), ['class' => 'btn btn-primary']) ?>
                <?= $this->Html->link(__d('crowd', 'Cancel'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>
</div>
