<?php
/**
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var bool $impersonating
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$this->assign('title', __d('crowd', 'Your profile'));
?>
<div class="crowd-profile" style="max-width: 36rem;">
    <?= $this->element('Crowd.crowd/page_title') ?>
    <?php if (!empty($impersonating)) : ?>
        <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2">
            <span><?= __d('crowd', 'You are signed in as {0}.', h($user->display_name)) ?></span>
            <?= $this->Form->postLink(
                __d('crowd', 'Back to my account'),
                ['action' => 'stopImpersonating'],
                ['class' => 'btn btn-sm btn-warning'],
            ) ?>
        </div>
    <?php endif; ?>
    <div class="card mb-4">
        <div class="card-body">
            <?= $this->Form->create($user, ['class' => 'crowd-form']) ?>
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
            <?= $this->Form->button(__d('crowd', 'Save'), ['class' => 'btn btn-primary']) ?>
            <?= $this->Html->link(__d('crowd', 'Change password'), ['action' => 'password'], ['class' => 'btn btn-link']) ?>
            <?= $this->Form->end() ?>
        </div>
    </div>
</div>
