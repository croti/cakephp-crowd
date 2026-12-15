<?php
/**
 * Bootstrap pagination, with BootstrapUI's PaginatorHelper and CakePHP's.
 *
 * @var \Cake\View\View $this
 */
use function Cake\I18n\__d;

if (!$this->Paginator->hasPage(2)) {
    return;
}
if (!str_starts_with(get_class($this->Paginator), 'BootstrapUI\\')) {
    $this->Paginator->setTemplates([
        'number' => '<li class="page-item"><a class="page-link" href="{{url}}">{{text}}</a></li>',
        'current' => '<li class="page-item active" aria-current="page"><span class="page-link">{{text}}</span></li>',
        'ellipsis' => '<li class="page-item disabled"><span class="page-link">…</span></li>',
        'prevActive' => '<li class="page-item"><a class="page-link" rel="prev" href="{{url}}">{{text}}</a></li>',
        'prevDisabled' => '<li class="page-item disabled"><span class="page-link">{{text}}</span></li>',
        'nextActive' => '<li class="page-item"><a class="page-link" rel="next" href="{{url}}">{{text}}</a></li>',
        'nextDisabled' => '<li class="page-item disabled"><span class="page-link">{{text}}</span></li>',
    ]);
}
?>
<nav class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3" aria-label="<?= __d('crowd', 'Pages') ?>">
    <div class="small text-body-secondary">
        <?= $this->Paginator->counter(__d('crowd', '{{start}}–{{end}} of {{count}}')) ?>
    </div>
    <ul class="pagination pagination-sm mb-0">
        <?= $this->Paginator->prev('‹') ?>
        <?= $this->Paginator->numbers(['modulus' => 4]) ?>
        <?= $this->Paginator->next('›') ?>
    </ul>
</nav>
