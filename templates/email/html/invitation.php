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
<p><?= h(__d('crowd', 'You are invited to sign up. Choose your password with this link:')) ?></p>
<p style="margin:28px 0;">
    <a href="<?= h($url) ?>" style="background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;display:inline-block;"><?= h(__d('crowd', 'Accept invitation')) ?></a>
</p>
<p style="font-size:13px;color:#6b7280;"><?= h(__d('crowd', 'The link is valid for a limited time. If you did not expect this e-mail, ignore it.')) ?></p>
<p style="font-size:12px;color:#9ca3af;word-break:break-all;"><?= h($url) ?></p>
