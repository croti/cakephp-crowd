<?php
/**
 * Sign out: only a POST does it, so a link or picture on another site
 * signs nobody out.
 *
 * @var \Cake\View\View $this
 */
use function Cake\I18n\__d;

$this->assign('title', __d('crowd', 'Sign out'));
?>
<?= $this->Form->postButton(__d('crowd', 'Sign out'), ['action' => 'logout'], ['class' => 'btn btn-primary w-100']) ?>
