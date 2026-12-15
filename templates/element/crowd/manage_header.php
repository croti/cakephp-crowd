<?php
/**
 * Head of the management pages: title, actions, tabs.
 *
 * In Cronyx's admin layout the title, breadcrumbs and actions go to the
 * layout's toolbar (blocks `title` and `actions`); elsewhere they are
 * rendered here.
 *
 * @var \Cake\View\View $this
 * @var string $title Page title
 * @var string $actions Buttons (HTML)
 * @var array<array{0: string, 1?: array<string, mixed>|string|null}> $crumbs Breadcrumbs below the tab's
 */
use Cake\Core\Plugin;
use function Cake\Core\h;
use function Cake\I18n\__d;

$actions ??= '';
$crumbs ??= [];
$tabs = [
    'Users' => __d('crowd', 'Users'),
    'Roles' => __d('crowd', 'Roles'),
    'Permissions' => __d('crowd', 'Permissions'),
    'Log' => __d('crowd', 'Log'),
];
$current = $this->getRequest()->getParam('controller');

$this->Breadcrumbs->add(__d('crowd', 'Users and permissions'), ['controller' => 'Users', 'action' => 'index']);
foreach ($crumbs as $crumb) {
    $this->Breadcrumbs->add($crumb[0], $crumb[1] ?? null);
}
$this->assign('title', $title);

$inToolbar = Plugin::isLoaded('Cronyx') && $this->helpers()->has('Theme') && $this->Theme->area() === 'admin';
if ($inToolbar) :
    $this->append('actions', $actions);
else : ?>
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3">
        <div>
            <?= $this->Breadcrumbs->render(['class' => 'breadcrumb mb-1']) ?>
            <h1 class="h3 mb-0"><?= h($title) ?></h1>
        </div>
        <?php if ($actions !== '') : ?>
            <div class="d-flex flex-wrap gap-2"><?= $actions ?></div>
        <?php endif; ?>
    </div>
<?php endif; ?>
<ul class="nav nav-tabs mb-4">
    <?php foreach ($tabs as $controller => $label) :
        $url = ['plugin' => 'Crowd', 'prefix' => 'Manage', 'controller' => $controller, 'action' => 'index'];
        if (!$this->User->can($url)) {
            continue;
        }
        $active = $controller === $current;
        ?>
        <li class="nav-item">
            <?= $this->Html->link($label, $url, [
                'class' => 'nav-link' . ($active ? ' active' : ''),
                'aria-current' => $active ? 'page' : false,
            ]) ?>
        </li>
    <?php endforeach; ?>
</ul>
