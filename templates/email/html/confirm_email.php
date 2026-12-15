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
<p><?= h(__d('crowd', 'Thank you for signing up. Confirm your e-mail address with this link:')) ?></p>
<p style="margin:28px 0;">
    <a href="<?= h($url) ?>" style="background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 20px;border-radius:6px;display:inline-block;"><?= h(__d('crowd', 'Confirm e-mail address')) ?></a>
</p>
<p style="font-size:13px;color:#6b7280;"><?= h(__d('crowd', 'If you did not sign up, ignore this e-mail.')) ?></p>
<p style="font-size:12px;color:#9ca3af;word-break:break-all;"><?= h($url) ?></p>
