<?php
/**
 * Crowd's own layout for the account pages: a centred card. Used when
 * Cronyx is not loaded. Same blocks as Cronyx's `login` layout:
 * `title`, `below`, variable `subtitle`.
 *
 * @var \Cake\View\View $this
 */
use Cake\Core\Configure;
use Cake\I18n\I18n;
use function Cake\Core\h;

$title = $this->fetch('title');
$subtitle = $this->get('subtitle');
$bootstrap = Configure::read('Crowd.bootstrapCss');
?>
<!DOCTYPE html>
<html lang="<?= h(str_replace('_', '-', I18n::getLocale())) ?>">
<head>
    <?= $this->Html->charset() ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($title) ?></title>
    <?php if (is_string($bootstrap) && $bootstrap !== '') : ?>
        <?= $this->Html->css($bootstrap) ?>
    <?php endif; ?>
    <?= $this->fetch('meta') ?>
    <?= $this->fetch('css') ?>
</head>
<body class="bg-body-tertiary">
    <main class="container py-5" style="max-width: 28rem;">
        <?= $this->Flash->render() ?>
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <?php if ($title !== '') : ?>
                    <h1 class="h4 mb-1"><?= h($title) ?></h1>
                <?php endif; ?>
                <?php if (is_string($subtitle) && $subtitle !== '') : ?>
                    <p class="text-body-secondary mb-4"><?= h($subtitle) ?></p>
                <?php endif; ?>
                <?= $this->fetch('content') ?>
            </div>
        </div>
        <?php if ($this->fetch('below') !== '') : ?>
            <div class="text-center mt-3"><?= $this->fetch('below') ?></div>
        <?php endif; ?>
    </main>
    <?= $this->fetch('script') ?>
</body>
</html>
