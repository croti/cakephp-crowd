<?php
/**
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var string $note
 */
use function Cake\Core\h;

?>
<p class="profile-extra">Extra for <?= h($user->email) ?>: <?= h($note) ?></p>
<?= $this->Form->control('extra.nickname', ['label' => 'Nickname']) ?>
