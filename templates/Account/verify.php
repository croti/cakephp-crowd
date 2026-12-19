<?php
/**
 * Second step of the sign-in. The form posts to the sign-in address (see
 * AccountController::login()).
 *
 * @var \Cake\View\View $this
 * @var bool $remember "Stay signed in" was ticked
 * @var int $trustDays Days a trusted browser skips this step; 0: not offered
 * @var bool $mailAllowed A code by e-mail may be sent (now)
 * @var bool $mailSent A code by e-mail was sent
 */
use function Cake\I18n\__d;
use function Cake\I18n\__dn;

$this->assign('title', __d('crowd', 'Second step'));
$this->set('subtitle', $mailSent
    ? __d('crowd', 'Enter the code from the e-mail, the code from your authenticator app or a recovery code.')
    : __d('crowd', 'Enter the code from your authenticator app, or one of your recovery codes.'));
?>
<?= $this->Form->create(null, ['class' => 'crowd-form', 'url' => ['action' => 'login']]) ?>
<?= $this->element('Crowd.crowd/field', ['field' => 'crowd_code', 'options' => [
    'label' => __d('crowd', 'Code'),
    'autocomplete' => 'one-time-code',
    'autofocus' => true,
    'required' => true,
    'maxlength' => 20,
    'class' => 'form-control font-monospace',
    'spellcheck' => 'false',
    'autocapitalize' => 'off',
]]) ?>
<?php if ($remember) : ?>
    <?= $this->Form->hidden('remember_me', ['value' => '1']) ?>
<?php endif; ?>
<?php if ($trustDays > 0) : ?>
    <?= $this->element('Crowd.crowd/field', ['field' => 'trust', 'options' => [
        'type' => 'checkbox',
        'label' => __dn('crowd', 'Trust this browser for {0} day', 'Trust this browser for {0} days', $trustDays, $trustDays),
        'hiddenField' => false,
    ]]) ?>
<?php endif; ?>
<?= $this->Form->button(__d('crowd', 'Sign in'), ['class' => 'btn btn-primary w-100']) ?>
<?= $this->Form->end() ?>
<?php if ($mailAllowed) : ?>
    <?= $this->Form->postButton(
        $mailSent ? __d('crowd', 'Send another code by e-mail') : __d('crowd', 'No phone at hand? Send a code by e-mail'),
        ['action' => 'sendCode'],
        ['class' => 'btn btn-link w-100 mt-2', 'form' => ['class' => 'crowd-form-mail']],
    ) ?>
<?php endif; ?>
<?php $this->start('below'); ?>
<?= $this->Html->link(__d('crowd', 'Back to sign-in'), ['action' => 'login']) ?>
<?php $this->end(); ?>
