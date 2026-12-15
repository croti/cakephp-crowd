<?php
declare(strict_types=1);

namespace TestApp\Controller\Admin;

use TestApp\Controller\AppController;

/**
 * Only through the permission matrix.
 */
class ArticlesController extends AppController
{
    public function index(): void
    {
        $this->viewBuilder()->setTemplatePath('Admin/Articles')->setTemplate('page');
        $this->set('page', 'index');
    }

    public function edit(int $id): void
    {
        $this->viewBuilder()->setTemplatePath('Admin/Articles')->setTemplate('page');
        $this->set('page', 'edit ' . $id);
    }

    public function delete(int $id): void
    {
        $this->viewBuilder()->setTemplatePath('Admin/Articles')->setTemplate('page');
        $this->set('page', 'delete ' . $id);
    }

    protected function helper(): void
    {
    }
}
