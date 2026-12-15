<?php
/**
 * Page heading from the `title` block, unless the layout shows it already
 * (Cronyx's admin layout puts it in its toolbar).
 *
 * @var \Cake\View\View $this
 */
use Cake\Core\Plugin;
use function Cake\Core\h;

if (Plugin::isLoaded('Cronyx') && $this->helpers()->has('Theme') && $this->Theme->area() === 'admin') {
    return;
}
?>
<h1 class="h3 mb-4"><?= h($this->fetch('title')) ?></h1>
