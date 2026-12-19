<?php
/**
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var string $code
 */
use Crowd\Controller\AccountController;
use function Cake\I18n\__d;

?>
<?= __d('crowd', 'Hello {0},', $user->display_name) ?>


<?= __d('crowd', 'your code to sign in:') ?>


    <?= $code ?>


<?= __d('crowd', 'It works for {0} minutes. If you did not just try to sign in, change your password: somebody knows it.', AccountController::PENDING_MINUTES) ?>

