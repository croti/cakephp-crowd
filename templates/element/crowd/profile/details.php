<?php
/**
 * Fields of Crowd's profile table: picture and short text. With your own
 * profile table, point Crowd.profile.element to your own element; its
 * fields are named "profile.<column>". The user management shows it too,
 * with `$manage` true (an administrator edits someone else's profile).
 *
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var bool|null $manage
 */
use Cake\Core\Configure;
use Cake\I18n\Number;
use function Cake\Core\h;
use function Cake\I18n\__d;

$manage ??= false;
$avatar = $user->avatarUrl();
// Under an alias of its own: the app may have a "User" helper of its own.
$users = $this->helpers()->has('CrowdUser')
    ? $this->CrowdUser
    : $this->loadHelper('CrowdUser', ['className' => 'Crowd.User']);
$types = implode(', ', array_map('strtoupper', (array)Configure::read('Crowd.profile.avatar.types', [])));
$maxSize = Number::toReadableSize((int)Configure::read('Crowd.profile.avatar.maxSize', 0));
?>
<div class="d-flex align-items-start gap-3">
    <?= $users->avatar($user, ['size' => 64]) ?>
    <div class="flex-grow-1 min-w-0">
        <?= $this->element('Crowd.crowd/field', ['field' => 'profile.avatar_file', 'options' => [
            'type' => 'file',
            'label' => __d('crowd', 'Picture'),
            'accept' => 'image/*',
            'required' => false,
            'help' => h(__d('crowd', '{0}, at most {1}.', $types, $maxSize)),
        ]]) ?>
        <?php if ($avatar !== null) : ?>
            <?= $this->element('Crowd.crowd/field', ['field' => 'profile.avatar_remove', 'options' => [
                'type' => 'checkbox',
                'label' => __d('crowd', 'Remove the picture'),
            ]]) ?>
        <?php endif; ?>
    </div>
</div>
<?= $this->element('Crowd.crowd/field', ['field' => 'profile.bio', 'options' => [
    'type' => 'textarea',
    'rows' => 4,
    'label' => $manage ? __d('crowd', 'About the person') : __d('crowd', 'About you'),
    'required' => false,
]]) ?>
