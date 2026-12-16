<?php
/**
 * A user's public profile page: picture, name, the text about the person
 * and the sections other plugins add (event Crowd.Person.sections). Never
 * the e-mail address. Override in templates/plugin/Crowd/People/view.php;
 * each section uses the element crowd/people/section.
 *
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var string $name
 * @var list<array{title: string|null, element: string, data: array<string, mixed>}> $sections
 */
use function Cake\Core\h;

$this->assign('title', $name);
// Under an alias of its own: the app may have a "User" helper of its own.
$users = $this->helpers()->has('CrowdUser')
    ? $this->CrowdUser
    : $this->loadHelper('CrowdUser', ['className' => 'Crowd.User']);
$bio = $user->profile?->get('bio');
?>
<div class="crowd-person container py-4">
    <div class="row justify-content-center">
        <div class="col-lg-10 col-xl-8">
            <div class="d-flex align-items-center gap-3 mb-4">
                <?= $users->avatar($user, ['size' => 96, 'name' => $name]) ?>
                <h1 class="h2 mb-0"><?= h($name) ?></h1>
            </div>
            <?php if (is_string($bio) && trim($bio) !== '') : ?>
                <div class="crowd-person-bio mb-4"><?= nl2br(h(trim($bio))) ?></div>
            <?php endif; ?>
            <?php foreach ($sections as $section) : ?>
                <?= $this->element('Crowd.crowd/people/section', ['user' => $user, 'section' => $section]) ?>
            <?php endforeach; ?>
        </div>
    </div>
</div>
