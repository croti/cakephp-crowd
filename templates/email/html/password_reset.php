<?php
/**
 * @var \Cake\View\View $this
 * @var \Crowd\Model\Entity\User $user
 * @var string $url
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

?>
<p><?= h(__d('crowd', 'Hello {0},', $user->display_name)) ?></p>
<p><?= h(__d('crowd', 'Somebody asked to reset the password of your account. Choose a new one with this link:')) ?></p>
<p style="margin:28px 0;">
    <a href="<?= h($url) ?>" style="background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;display:inline-block;"><?= h(__d('crowd', 'Choose a new password')) ?></a>
</p>
<p style="font-size:13px;color:#6b7280;"><?= h(__d('crowd', 'The link works once and only for a short time. If you did not ask for it, ignore this e-mail; your password stays as it is.')) ?></p>
<p style="font-size:12px;color:#9ca3af;word-break:break-all;"><?= h($url) ?></p>
