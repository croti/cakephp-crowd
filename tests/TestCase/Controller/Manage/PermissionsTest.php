<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller\Manage;

class PermissionsTest extends ManageTestCase
{
    public function testMatrix(): void
    {
        $this->Permissions->allow($this->editor->id, 'Admin/Articles', 'edit');
        $this->signIn($this->admin);
        $this->get('/admin/crowd/permissions');

        $this->assertResponseOk();
        // Columns: the roles without the super role.
        $this->assertResponseContains('<th scope="col" class="text-center">Editor</th>');
        $this->assertResponseNotContains('<th scope="col" class="text-center">Administrator</th>');
        $this->assertResponseContains('Super roles may open everything: Administrator.');
        // Rows from the controllers; public actions are not editable.
        $this->assertResponseContains('<code>Admin/Articles</code>');
        $this->assertResponseContains('open to everybody');
        $this->assertResponseRegExp(
            '/name="grants\[' . $this->editor->id . '\]\[\]" value="Admin\/Articles::edit"[^>]*checked/',
        );
    }

    public function testSave(): void
    {
        $this->Permissions->allow($this->editor->id, 'Admin/Articles', 'edit');
        $this->Permissions->allow($this->editor->id, 'Gone', 'old');
        $this->signIn($this->admin);

        $this->post('/admin/crowd/permissions', ['grants' => [
            $this->editor->id => ['', 'Admin/Articles::index', 'Admin/Articles::*', 'Not/Real::thing'],
            $this->manager->id => [''],
        ]]);

        $this->assertRedirect('/admin/crowd/permissions');
        $rows = $this->Permissions->find()->where(['role_id' => $this->editor->id])
            ->orderBy(['resource' => 'asc', 'action' => 'asc'])->all()
            ->map(fn($p) => $p->resource . '::' . $p->action)->toList();
        // Unknown keys are ignored; cells of vanished actions stay for `prune`.
        $this->assertSame(['Admin/Articles::*', 'Admin/Articles::index', 'Gone::old'], $rows);
        // The manager's column was empty: its user permissions are gone.
        $this->assertSame(0, $this->Permissions->find()->where(['role_id' => $this->manager->id])->count());

        $entry = $this->Log->find()->where(['event' => 'permissions_changed', 'target' => 'editor'])->firstOrFail();
        $this->assertSame([
            'allowed' => ['Admin/Articles::index', 'Admin/Articles::*'],
            'denied' => ['Admin/Articles::edit'],
        ], $entry->detailList());
    }

    public function testSaveOneRoleLeavesTheOthers(): void
    {
        $this->signIn($this->admin);
        $this->post('/admin/crowd/permissions?role=' . $this->editor->id, ['grants' => [
            $this->editor->id => ['Admin/Articles::index'],
            $this->manager->id => [''],
        ]]);

        $this->assertRedirect('/admin/crowd/permissions?role=' . $this->editor->id);
        $this->assertSame(1, $this->Permissions->find()->where(['role_id' => $this->manager->id])->count());
    }

    public function testTheNewPermissionWorksAtOnce(): void
    {
        $ann = $this->user('ann@example.com', [$this->editor]);
        $this->signIn($ann);
        $this->get('/admin/articles');
        $this->assertResponseCode(403);

        $this->signIn($this->admin);
        $this->post('/admin/crowd/permissions', ['grants' => [$this->editor->id => ['Admin/Articles::index']]]);

        $this->signIn($ann);
        $this->get('/admin/articles');
        $this->assertResponseOk();
    }
}
