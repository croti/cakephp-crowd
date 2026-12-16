<?php
/**
 * The switch for the public profile page, below the profile fields of the
 * own profile page (only with Crowd.people.path and a profile table with
 * the column `public`).
 *
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 */
use Crowd\CrowdPlugin;
use function Cake\Core\h;
use function Cake\I18n\__d;

$profile = $user->profile ?? null;
$isPublic = $profile !== null && !$profile->isNew() && (bool)$profile->getOriginal('public');
?>
<div class="crowd-profile-public border-top pt-3 mt-1">
    <?= $this->element('Crowd.crowd/field', ['field' => 'profile.public', 'options' => [
        'type' => 'checkbox',
        'label' => __d('crowd', 'Show my profile page publicly'),
    ]]) ?>
    <p class="form-text mt-n2 mb-0">
        <?= h(__d('crowd', 'Your name, picture and the text about you; never your e-mail address.')) ?>
        <?php if ($isPublic) : ?>
            <?= $this->Html->link(__d('crowd', 'View your public page'), CrowdPlugin::personUrl($user->id)) ?>
        <?php endif; ?>
    </p>
</div>
