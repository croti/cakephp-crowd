<?php
/**
 * Two-factor sign-in is on: recovery codes, trusted browsers, switch off.
 *
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var int $left Recovery codes left
 * @var list<\Crowd\Model\Entity\TrustedDevice> $devices
 * @var string|null $thisDevice Token hash of this browser's cookie
 * @var bool $mailAllowed
 */
use Crowd\CrowdPlugin;
use function Cake\Core\h;
use function Cake\I18n\__d;
use function Cake\I18n\__dn;

$this->assign('title', __d('crowd', 'Two-factor sign-in'));
?>
<div class="row">
    <div class="crowd-profile col-lg-8 col-xl-6">
        <?= $this->element('Crowd.crowd/page_title') ?>
        <div class="alert alert-success">
            <?= __d('crowd', 'On since {0}. Signing in needs a code from your authenticator app.', h($user->two_factor_since?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE]))) ?>
            <?php if ($mailAllowed) : ?>
                <?= __d('crowd', 'Without the phone, a code by e-mail or a recovery code works as well.') ?>
            <?php endif; ?>
        </div>

        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h5 card-title"><?= __d('crowd', 'Recovery codes') ?></h2>
                <p class="<?= $left <= 2 ? 'text-danger' : 'text-body-secondary' ?>">
                    <?= __dn('crowd', '{0} code left.', '{0} codes left.', $left, $left) ?>
                </p>
                <?= $this->Form->create(null, ['class' => 'crowd-form', 'url' => CrowdPlugin::profileUrl('twoFactorCodes')]) ?>
                <div class="row g-2 align-items-end">
                    <div class="col-sm">
                        <?= $this->element('Crowd.crowd/field', ['field' => 'current_password', 'options' => [
                            'type' => 'password',
                            'label' => __d('crowd', 'Current password'),
                            'autocomplete' => 'current-password',
                            'required' => true,
                            'id' => 'codes-password',
                        ]]) ?>
                    </div>
                    <div class="col-sm-auto mb-3">
                        <?= $this->Form->button(__d('crowd', 'Make new codes'), ['class' => 'btn btn-outline-secondary']) ?>
                    </div>
                </div>
                <?= $this->Form->end() ?>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h5 card-title"><?= __d('crowd', 'Trusted browsers') ?></h2>
                <?php if ($devices === []) : ?>
                    <p class="text-body-secondary mb-0"><?= __d('crowd', 'None. Tick "Trust this browser" when you sign in, and it asks for the code less often.') ?></p>
                <?php else : ?>
                    <ul class="list-group list-group-flush mb-3">
                        <?php foreach ($devices as $device) : ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center gap-2 px-0">
                                <span>
                                    <?= h($device->label) ?>
                                    <?php if ($thisDevice !== null && hash_equals($device->token_hash, $thisDevice)) : ?>
                                        <span class="badge text-bg-primary"><?= __d('crowd', 'this browser') ?></span>
                                    <?php endif; ?>
                                    <br><small class="text-body-secondary"><?= __d(
                                        'crowd',
                                        'Last used {0}, trusted until {1}',
                                        h($device->last_used?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE])),
                                        h($device->expires->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE])),
                                    ) ?></small>
                                </span>
                                <?= $this->Form->postButton(__d('crowd', 'Forget'), CrowdPlugin::profileUrl('twoFactorForget'), [
                                    'data' => ['id' => $device->id],
                                    'class' => 'btn btn-sm btn-outline-secondary',
                                ]) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?= $this->Form->postButton(__d('crowd', 'Forget all'), CrowdPlugin::profileUrl('twoFactorForget'), [
                        'class' => 'btn btn-sm btn-outline-secondary',
                    ]) ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="card mb-4 border-danger-subtle">
            <div class="card-body">
                <h2 class="h5 card-title"><?= __d('crowd', 'Switch off') ?></h2>
                <p class="text-body-secondary"><?= __d('crowd', 'Then the password alone signs you in again.') ?></p>
                <?= $this->Form->create(null, ['class' => 'crowd-form', 'url' => CrowdPlugin::profileUrl('twoFactorDisable')]) ?>
                <?= $this->element('Crowd.crowd/field', ['field' => 'code', 'options' => [
                    'label' => __d('crowd', 'Code from the app or a recovery code'),
                    'autocomplete' => 'one-time-code',
                    'required' => true,
                    'class' => 'form-control font-monospace',
                ]]) ?>
                <?= $this->element('Crowd.crowd/field', ['field' => 'current_password', 'options' => [
                    'type' => 'password',
                    'label' => __d('crowd', 'Current password'),
                    'autocomplete' => 'current-password',
                    'required' => true,
                    'id' => 'disable-password',
                ]]) ?>
                <?= $this->Form->button(__d('crowd', 'Switch off'), ['class' => 'btn btn-outline-danger']) ?>
                <?= $this->Form->end() ?>
            </div>
        </div>
        <?= $this->Html->link(__d('crowd', 'Back to your profile'), CrowdPlugin::profileUrl(), ['class' => 'btn btn-link px-0']) ?>
    </div>
</div>
