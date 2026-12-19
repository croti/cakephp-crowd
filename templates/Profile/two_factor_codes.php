<?php
/**
 * The recovery codes, shown once.
 *
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var list<string> $codes
 */
use Crowd\CrowdPlugin;
use function Cake\Core\h;
use function Cake\I18n\__d;

$this->assign('title', __d('crowd', 'Recovery codes'));
?>
<div class="row">
    <div class="crowd-profile col-lg-8 col-xl-6">
        <?= $this->element('Crowd.crowd/page_title') ?>
        <div class="alert alert-warning">
            <?= __d('crowd', 'Keep these codes in a safe place, e.g. print them or store them in your password manager. Each one signs you in once when your phone is not at hand. They are shown only now.') ?>
        </div>
        <div class="card mb-4">
            <div class="card-body">
                <ul class="list-unstyled row row-cols-2 g-2 mb-0 font-monospace fs-5" id="crowd-codes">
                    <?php foreach ($codes as $code) : ?>
                        <li class="col"><?= h($code) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
        <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText([...document.querySelectorAll('#crowd-codes li')].map(e => e.textContent).join('\n')).then(() => { this.textContent = <?= h(json_encode(__d('crowd', 'Copied'))) ?>; })"><?= __d('crowd', 'Copy') ?></button>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><?= __d('crowd', 'Print') ?></button>
        <?= $this->Html->link(__d('crowd', 'Done'), CrowdPlugin::profileUrl('twoFactor'), ['class' => 'btn btn-primary']) ?>
    </div>
</div>
