<?php
/**
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var string $url
 */
use function Cake\I18n\__d;

?>
<?= __d('crowd', 'Hello {0},', $user->display_name) ?>


<?= __d('crowd', 'You are invited to sign up. Choose your password with this link:') ?>


<?= $url ?>


<?= __d('crowd', 'The link is valid for a limited time. If you did not expect this e-mail, ignore it.') ?>

