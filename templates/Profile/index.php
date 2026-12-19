<?php
/**
 * Own profile: account data, profile fields (Crowd.profile.element) and the
 * sections other plugins and the app add (event Crowd.Profile.sections).
 * Each part is an element of its own, to override one at a time:
 * crowd/profile/account, crowd/profile/details, crowd/profile/section.
 *
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var bool $impersonating
 * @var list<array{title: string|null, element: string, data: array<string, mixed>}> $sections
 */
use Cake\Core\Configure;
use Crowd\CrowdPlugin;
use Crowd\TwoFactor\TwoFactor;
use function Cake\Core\h;
use function Cake\I18n\__d;

$this->assign('title', __d('crowd', 'Your profile'));
$details = Configure::read('Crowd.profile.element');
$hasProfile = CrowdPlugin::profileTable() !== null && is_string($details) && $details !== '';
?>
<div class="row">
    <div class="crowd-profile col-lg-8 col-xl-6">
        <?= $this->element('Crowd.crowd/page_title') ?>
        <?php if (!empty($impersonating)) : ?>
            <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span><?= __d('crowd', 'You are signed in as {0}.', h($user->display_name)) ?></span>
                <?= $this->Form->postLink(
                    __d('crowd', 'Back to my account'),
                    [
                        'plugin' => 'Crowd',
                        'prefix' => false,
                        'controller' => 'Profile',
                        'action' => 'stopImpersonating',
                    ],
                    ['class' => 'btn btn-sm btn-warning'],
                ) ?>
            </div>
        <?php endif; ?>
        <?= $this->Form->create($user, ['class' => 'crowd-form', 'type' => 'file']) ?>
        <div class="card mb-4">
            <div class="card-body">
                <?= $this->element('Crowd.crowd/profile/account', ['user' => $user]) ?>
            </div>
        </div>
        <?php if ($hasProfile) : ?>
            <div class="card mb-4">
                <div class="card-body">
                    <?= $this->element($details, ['user' => $user]) ?>
                    <?php if (CrowdPlugin::publicProfiles()) : ?>
                        <?= $this->element('Crowd.crowd/profile/public', ['user' => $user]) ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        <?php foreach ($sections ?? [] as $section) : ?>
            <?= $this->element('Crowd.crowd/profile/section', ['user' => $user, 'section' => $section]) ?>
        <?php endforeach; ?>
        <div class="mb-4">
            <?= $this->Form->button(__d('crowd', 'Save'), ['class' => 'btn btn-primary']) ?>
            <?= $this->Html->link(
                __d('crowd', 'Change password'),
                CrowdPlugin::profileUrl('password'),
                ['class' => 'btn btn-link'],
            ) ?>
            <?php if (TwoFactor::available()) : ?>
                <?= $this->Html->link(
                    __d('crowd', 'Two-factor sign-in') . ($user->hasTwoFactor() ? ' ✓' : ''),
                    CrowdPlugin::profileUrl('twoFactor'),
                    ['class' => 'btn btn-link'],
                ) ?>
            <?php endif; ?>
        </div>
        <?= $this->Form->end() ?>
    </div>
</div>
