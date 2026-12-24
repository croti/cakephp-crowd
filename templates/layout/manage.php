<?php
/**
 * Crowd's own layout for the management and profile pages. Used when
 * Cronyx is not loaded and `Crowd.layouts.manage` / `.profile` are not set.
 *
 * @var \Cake\View\View $this
 */
use Cake\Core\Configure;
use Cake\I18n\I18n;
use function Cake\Core\h;
use function Cake\I18n\__d;

$bootstrap = Configure::read('Crowd.bootstrapCss');
$me = $this->get('crowdMe');
$brand = Configure::read('Crowd.layouts.brand');
$brand = is_string($brand) && $brand !== '' ? $brand : __d('crowd', 'Home');
?>
<!DOCTYPE html>
<html lang="<?= h(str_replace('_', '-', I18n::getLocale())) ?>">
<head>
    <?= $this->Html->charset() ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($this->fetch('title')) ?></title>
    <?php if (is_string($bootstrap) && $bootstrap !== '') : ?>
        <?= $this->Html->css($bootstrap) ?>
    <?php endif; ?>
    <?= $this->fetch('meta') ?>
    <?= $this->fetch('css') ?>
</head>
<body class="bg-body-tertiary">
    <nav class="navbar bg-body border-bottom mb-4">
        <div class="container">
            <?= $this->Html->link($brand, '/', ['class' => 'navbar-brand']) ?>
            <?php if ($me) : ?>
                <div class="d-flex align-items-center gap-3">
                    <?= $this->Html->link(
                        $me->display_name,
                        \Crowd\CrowdPlugin::profileUrl(),
                        ['class' => 'link-body-emphasis text-decoration-none'],
                    ) ?>
                    <?= $this->Form->postLink(
                        __d('crowd', 'Sign out'),
                        ['plugin' => 'Crowd', 'prefix' => false, 'controller' => 'Account', 'action' => 'logout'],
                        ['class' => 'btn btn-sm btn-outline-secondary'],
                    ) ?>
                </div>
            <?php endif; ?>
        </div>
    </nav>
    <main class="container pb-5">
        <?= $this->Flash->render() ?>
        <?= $this->fetch('content') ?>
    </main>
    <?= $this->fetch('script') ?>
</body>
</html>
