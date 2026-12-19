<?php
/**
 * Set up two-factor sign-in: scan the QR code, confirm with a code and the
 * password.
 *
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var string $secret Base32 secret
 * @var string $uri otpauth:// address for the QR code
 */
use Crowd\CrowdPlugin;
use function Cake\Core\h;
use function Cake\I18n\__d;

$this->assign('title', __d('crowd', 'Two-factor sign-in'));
?>
<div class="row">
    <div class="crowd-profile col-lg-8 col-xl-6">
        <?= $this->element('Crowd.crowd/page_title') ?>
        <p><?= __d('crowd', 'With it, signing in needs your password and a code from an authenticator app on your phone, such as Aegis, Google Authenticator, Microsoft Authenticator or 1Password. Whoever learns your password still cannot get in.') ?></p>
        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h5 card-title mb-3"><?= __d('crowd', '1. Scan the QR code with the app') ?></h2>
                <div class="d-flex flex-wrap gap-4 align-items-center">
                    <div id="crowd-qr" class="bg-white p-2 rounded" style="width: 196px; height: 196px;" data-uri="<?= h($uri) ?>" role="img" aria-label="<?= h(__d('crowd', 'QR code for the authenticator app')) ?>"></div>
                    <div class="small">
                        <p class="mb-1 text-body-secondary"><?= __d('crowd', 'No camera? Enter this key in the app:') ?></p>
                        <code class="d-block fs-6 user-select-all text-break"><?= h(trim(chunk_split($secret, 4, ' '))) ?></code>
                        <p class="mt-2 mb-0 text-body-secondary"><?= __d('crowd', 'Time-based, 6 digits, 30 seconds.') ?></p>
                    </div>
                </div>
            </div>
        </div>
        <div class="card mb-4">
            <div class="card-body">
                <h2 class="h5 card-title mb-3"><?= __d('crowd', '2. Confirm') ?></h2>
                <?= $this->Form->create(null, ['class' => 'crowd-form', 'url' => CrowdPlugin::profileUrl('twoFactor')]) ?>
                <?= $this->element('Crowd.crowd/field', ['field' => 'code', 'options' => [
                    'label' => __d('crowd', 'Code from the app'),
                    'autocomplete' => 'one-time-code',
                    'inputmode' => 'numeric',
                    'maxlength' => 7,
                    'required' => true,
                    'class' => 'form-control font-monospace',
                ]]) ?>
                <?= $this->element('Crowd.crowd/field', ['field' => 'current_password', 'options' => [
                    'type' => 'password',
                    'label' => __d('crowd', 'Current password'),
                    'autocomplete' => 'current-password',
                    'required' => true,
                ]]) ?>
                <?= $this->Form->button(__d('crowd', 'Switch on'), ['class' => 'btn btn-primary']) ?>
                <?= $this->Html->link(__d('crowd', 'Cancel'), CrowdPlugin::profileUrl(), ['class' => 'btn btn-link']) ?>
                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>
</div>
<script type="module">
import qrcode from '<?= $this->Url->assetUrl('Crowd.qrcode.mjs', ['pathPrefix' => 'js/']) ?>';
const box = document.getElementById('crowd-qr');
const qr = qrcode(0, 'M');
qr.addData(box.dataset.uri);
qr.make();
box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
</script>
