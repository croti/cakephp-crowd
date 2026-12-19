<?php
/**
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var string $code
 */
use Crowd\Controller\AccountController;
use function Cake\Core\h;
use function Cake\I18n\__d;

?>
<p><?= h(__d('crowd', 'Hello {0},', $user->display_name)) ?></p>
<p><?= h(__d('crowd', 'your code to sign in:')) ?></p>
<p style="margin:28px 0;font-size:28px;font-weight:700;letter-spacing:6px;font-family:monospace;"><?= h($code) ?></p>
<p style="font-size:13px;color:#6b7280;"><?= h(__d('crowd', 'It works for {0} minutes. If you did not just try to sign in, change your password: somebody knows it.', AccountController::PENDING_MINUTES)) ?></p>
