<?php
/**
 * One section of the profile form, added by a listener of the event
 * Crowd.Profile.sections: a card with the title and the section's element.
 *
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var array{title: string|null, element: string, data: array<string, mixed>} $section
 */
use function Cake\Core\h;

?>
<div class="card mb-4">
    <div class="card-body">
        <?php if ($section['title'] !== null && $section['title'] !== '') : ?>
            <h2 class="h5 card-title mb-3"><?= h($section['title']) ?></h2>
        <?php endif; ?>
        <?= $this->element($section['element'], ['user' => $user] + $section['data']) ?>
    </div>
</div>
