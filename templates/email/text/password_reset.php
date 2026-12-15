<?php
/**
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var string $url
 */
use function Cake\I18n\__d;

?>
<?= __d('crowd', 'Hello {0},', $user->display_name) ?>


<?= __d('crowd', 'Somebody asked to reset the password of your account. Choose a new one with this link:') ?>


<?= $url ?>


<?= __d('crowd', 'The link works once and only for a short time. If you did not ask for it, ignore this e-mail; your password stays as it is.') ?>

