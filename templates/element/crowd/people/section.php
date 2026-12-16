<?php
/**
 * One section of a public profile page, added by a listener of the event
 * Crowd.Person.sections: the title and the section's element.
 *
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var array{title: string|null, element: string, data: array<string, mixed>} $section
 */
use function Cake\Core\h;

?>
<section class="crowd-person-section mb-4">
    <?php if ($section['title'] !== null && $section['title'] !== '') : ?>
        <h2 class="h5 mb-3"><?= h($section['title']) ?></h2>
    <?php endif; ?>
    <?= $this->element($section['element'], ['user' => $user] + $section['data']) ?>
</section>
