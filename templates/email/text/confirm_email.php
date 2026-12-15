<?php
/**
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var string $url
 */
use function Cake\I18n\__d;

?>
<?= __d('crowd', 'Hello {0},', $user->display_name) ?>


<?= __d('crowd', 'Thank you for signing up. Confirm your e-mail address with this link:') ?>


<?= $url ?>


<?= __d('crowd', 'If you did not sign up, ignore this e-mail.') ?>

