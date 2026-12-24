<?php
/**
 * Create and edit a user; when editing, with the profile fields
 * (element Crowd.profile.element, given `manage` true).
 *
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var array<int, string> $roles
 * @var iterable<\Crowd\Model\Entity\LogEntry>|null $history
 * @var bool|null $isMe
 */
use Cake\Core\Configure;
use Crowd\CrowdPlugin;
use Crowd\TwoFactor\TwoFactor;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\User;
use function Cake\Core\h;
use function Cake\I18n\__d;

$new = $user->isNew();
$isMe ??= false;
$title = $new ? __d('crowd', 'New user') : $user->display_name;
echo $this->element('Crowd.crowd/manage_header', [
    'title' => $title,
    'crumbs' => [[__d('crowd', 'Users'), ['action' => 'index']], [$title]],
]);
$roleIds = array_map(fn($role): int => (int)$role->id, (array)($user->roles ?? []));
$roleError = $user->getError('roles');
$can = fn(string $action): bool => !$new && $this->User->can(['action' => $action, 'pass' => [$user->id]]);
$details = Configure::read('Crowd.profile.element');
$hasProfile = !$new && CrowdPlugin::profileTable() !== null && is_string($details) && $details !== '';
?>
<div class="row g-4">
    <div class="col-lg-7">
        <?= $this->Form->create($user, ['class' => 'crowd-form', 'type' => $hasProfile ? 'file' : 'post']) ?>
        <div class="card<?= $hasProfile ? ' mb-4' : '' ?>">
            <div class="card-body">
                <?= $this->element('Crowd.crowd/field', ['field' => 'name', 'options' => [
                    'label' => __d('crowd', 'Name'),
                    'autocomplete' => 'off',
                ]]) ?>
                <?= $this->element('Crowd.crowd/field', ['field' => 'email', 'options' => [
                    'type' => 'email',
                    'label' => __d('crowd', 'E-mail address'),
                    'autocomplete' => 'off',
                ] + ($isMe ? [
                    'disabled' => true,
                    'help' => __d('crowd', 'Change your own e-mail address and password in your profile.'),
                ] : [])]) ?>
                <?= $this->element('Crowd.crowd/field', ['field' => 'username', 'options' => [
                    'label' => __d('crowd', 'User name'),
                    'autocomplete' => 'off',
                    'help' => __d('crowd', 'Optional; to sign in instead of the e-mail address.'),
                ]]) ?>
                <?php if (!$isMe) : ?>
                <?= $this->element('Crowd.crowd/field', ['field' => 'password', 'options' => [
                    'type' => 'password',
                    'label' => $new ? __d('crowd', 'Password') : __d('crowd', 'New password'),
                    'autocomplete' => 'new-password',
                    'value' => '',
                    'required' => $new,
                    'help' => $new
                        ? \Crowd\Validation\PasswordRules::hint()
                        : \Crowd\Validation\PasswordRules::hint() . ' ' . __d('crowd', 'Leave empty to keep the password.'),
                ]]) ?>
                <?php endif; ?>
                <?php if (!$isMe) : ?>
                    <?= $this->element('Crowd.crowd/field', ['field' => 'status', 'options' => [
                        'type' => 'select',
                        'label' => __d('crowd', 'Status'),
                        'options' => [
                            User::STATUS_ACTIVE => __d('crowd', 'Active'),
                            User::STATUS_PENDING => __d('crowd', 'Pending'),
                            User::STATUS_BLOCKED => __d('crowd', 'Blocked'),
                        ],
                        'default' => User::STATUS_ACTIVE,
                        'class' => 'form-select',
                    ]]) ?>
                <?php endif; ?>
                <?= $this->element('Crowd.crowd/role_checkboxes', [
                    'roles' => $roles,
                    'checked' => $roleIds,
                    'error' => is_array($roleError) ? (string)reset($roleError) : null,
                ]) ?>
                <?php if (!$hasProfile) : ?>
                    <?= $this->Form->button(__d('crowd', 'Save'), ['class' => 'btn btn-primary']) ?>
                    <?= $this->Html->link(__d('crowd', 'Cancel'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($hasProfile) : ?>
            <div class="card mb-4 crowd-manage-profile">
                <div class="card-body">
                    <h2 class="h5 card-title mb-3"><?= __d('crowd', 'Profile') ?></h2>
                    <?= $this->element($details, ['user' => $user, 'manage' => true]) ?>
                    <?php if (CrowdPlugin::publicProfiles()) : ?>
                        <?php $isPublic = (bool)$user->profile?->getOriginal('public'); ?>
                        <p class="small text-body-secondary border-top pt-3 mb-0 crowd-manage-public">
                            <?= $isPublic
                                ? __d('crowd', 'The public profile page is switched on.')
                                : __d('crowd', 'The public profile page is switched off.') ?>
                            <?php if ($isPublic) : ?>
                                <?= $this->Html->link(__d('crowd', 'View'), CrowdPlugin::personUrl($user->id)) ?>
                            <?php endif; ?>
                            <?= __d('crowd', 'Only the person can change this.') ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
            <?= $this->Form->button(__d('crowd', 'Save'), ['class' => 'btn btn-primary']) ?>
            <?= $this->Html->link(__d('crowd', 'Cancel'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
        <?php endif; ?>
        <?= $this->Form->end() ?>
    </div>

    <?php if (!$new) : ?>
        <div class="col-lg-5">
            <div class="card mb-4">
                <div class="card-body">
                    <dl class="row small mb-0">
                        <dt class="col-5"><?= __d('crowd', 'Status') ?></dt>
                        <dd class="col-7"><?= $this->element('Crowd.crowd/status', ['status' => $user->getOriginal('status')]) ?></dd>
                        <?php if ($user->isLocked()) : ?>
                            <dt class="col-5"><?= __d('crowd', 'Locked until') ?></dt>
                            <dd class="col-7">
                                <?= h($user->locked_until?->i18nFormat()) ?>
                                <?php if ($can('unlock')) : ?>
                                    <?= $this->Form->postLink(
                                        __d('crowd', 'Unlock'),
                                        ['action' => 'unlock', $user->id],
                                        ['class' => 'btn btn-sm btn-outline-warning ms-2'],
                                    ) ?>
                                <?php endif; ?>
                            </dd>
                        <?php endif; ?>
                        <?php if (TwoFactor::available()) : ?>
                            <dt class="col-5"><?= __d('crowd', 'Two-factor sign-in') ?></dt>
                            <dd class="col-7">
                                <?php if ($user->hasTwoFactor()) : ?>
                                    <?= __d('crowd', 'on') ?>
                                    <?php if (!$isMe && $can('resetTwoFactor')) : ?>
                                        <?= $this->Form->postLink(
                                            __d('crowd', 'Reset'),
                                            ['action' => 'resetTwoFactor', $user->id],
                                            [
                                                'class' => 'btn btn-sm btn-outline-warning ms-2',
                                                'confirm' => __d('crowd', 'Switch off the two-factor sign-in of {0}? Then the password alone signs in.', $user->display_name),
                                            ],
                                        ) ?>
                                    <?php endif; ?>
                                <?php else : ?>
                                    <?= __d('crowd', 'off') ?>
                                <?php endif; ?>
                            </dd>
                        <?php endif; ?>
                        <dt class="col-5"><?= __d('crowd', 'Last sign-in') ?></dt>
                        <dd class="col-7"><?= $user->last_login ? h($user->last_login->i18nFormat()) : '–' ?></dd>
                        <dt class="col-5"><?= __d('crowd', 'Created') ?></dt>
                        <dd class="col-7 mb-0"><?= $user->created ? h($user->created->i18nFormat()) : '–' ?></dd>
                    </dl>
                </div>
                <?php if (!$isMe) : ?>
                    <div class="card-footer d-flex flex-wrap gap-2">
                        <?php if ($can('sendLink') && $user->getOriginal('status') !== User::STATUS_BLOCKED) : ?>
                            <?= $this->Form->postLink(
                                match (true) {
                                    $user->getOriginal('status') !== User::STATUS_PENDING => __d('crowd', 'Send password link'),
                                    $user->getOriginal('password') === null => __d('crowd', 'Send invitation again'),
                                    default => __d('crowd', 'Send confirmation again'),
                                },
                                ['action' => 'sendLink', $user->id],
                                ['class' => 'btn btn-sm btn-outline-secondary'],
                            ) ?>
                        <?php endif; ?>
                        <?php if ($can('impersonate') && $user->getOriginal('status') === User::STATUS_ACTIVE) : ?>
                            <?= $this->Form->postLink(
                                __d('crowd', 'Sign in as this user'),
                                ['action' => 'impersonate', $user->id],
                                ['class' => 'btn btn-sm btn-outline-secondary'],
                            ) ?>
                        <?php endif; ?>
                        <?php if ($can('block')) : ?>
                            <?= $this->Form->postLink(
                                $user->getOriginal('status') === User::STATUS_BLOCKED ? __d('crowd', 'Unblock') : __d('crowd', 'Block'),
                                ['action' => 'block', $user->id],
                                ['class' => 'btn btn-sm btn-outline-warning'],
                            ) ?>
                        <?php endif; ?>
                        <?php if ($can('delete')) : ?>
                            <?= $this->Form->postLink(
                                __d('crowd', 'Delete'),
                                ['action' => 'delete', $user->id],
                                [
                                    'class' => 'btn btn-sm btn-outline-danger',
                                    'confirm' => __d('crowd', 'Delete {0} for good?', $user->display_name),
                                ],
                            ) ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($history) && $this->User->can(['controller' => 'Log', 'action' => 'index'])) : ?>
                <div class="card">
                    <div class="card-header d-flex justify-content-between">
                        <span><?= __d('crowd', 'Recent activity') ?></span>
                        <?= $this->Html->link(
                            __d('crowd', 'All'),
                            ['controller' => 'Log', 'action' => 'index', '?' => ['q' => $user->email]],
                            ['class' => 'small'],
                        ) ?>
                    </div>
                    <ul class="list-group list-group-flush small">
                        <?php foreach ($history as $entry) : ?>
                            <li class="list-group-item d-flex justify-content-between gap-2">
                                <span><?= h(LogEntry::label($entry->event)) ?></span>
                                <span class="text-body-secondary text-nowrap"><?= $entry->created ? h($entry->created->i18nFormat()) : '' ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
