<?php
/**
 * @var \Cake\View\View $this
 */
use function Cake\Core\h;

?>
<title><?= h($this->fetch('title')) ?></title>
<?= $this->Flash->render() ?>
<?= $this->fetch('actions') ?>
<?= $this->fetch('content') ?>
