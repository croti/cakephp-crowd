<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller\Manage;

class RolesTest extends ManageTestCase
{
    public function testList(): void
    {
        $this->user('ann@example.com', [$this->editor]);
        $this->signIn($this->admin);
        $this->get('/admin/crowd/roles');

        $this->assertResponseOk();
        $this->assertResponseContains('Editor');
        $this->assertResponseContains('may do everything');
        $this->assertResponseContains('/admin/crowd?role=' . $this->editor->id);
    }

    public function testAddEditDelete(): void
    {
        $this->signIn($this->admin);

        $this->post('/admin/crowd/roles/add', ['alias' => 'author', 'name' => 'Author']);
        $this->assertRedirect('/admin/crowd/roles');
        $role = $this->Users->Roles->find()->where(['alias' => 'author'])->firstOrFail();

        $this->post('/admin/crowd/roles/edit/' . $role->id, ['name' => 'Writer', 'alias' => 'author']);
        $this->assertRedirect('/admin/crowd/roles');
        $this->assertSame('Writer', $this->Users->Roles->get($role->id)->name);

        $this->post('/admin/crowd/roles/delete/' . $role->id);
        $this->assertFalse($this->Users->Roles->exists(['id' => $role->id]));
        $this->assertSame(['role_created:author', 'role_changed:author', 'role_deleted:author'], $this->events());
    }

    public function testAliasRules(): void
    {
        $this->signIn($this->admin);
        $this->post('/admin/crowd/roles/add', ['alias' => 'Bad Alias', 'name' => 'X']);

        $this->assertResponseOk();
        $this->assertResponseContains('Use small letters, digits, dashes and underscores only.');
    }

    public function testOnlySuperUsersTouchSuperRoles(): void
    {
        $this->Permissions->allow($this->manager->id, 'Crowd.Manage/Roles', '*');
        $this->signIn($this->user('max@example.com', [$this->manager]));

        $this->post('/admin/crowd/roles/delete/' . $this->super->id);
        $this->assertFlashMessage('Only super users may change super roles.');
        $this->assertTrue($this->Users->Roles->exists(['id' => $this->super->id]));

        // Nor can they make a role super.
        $this->post('/admin/crowd/roles/edit/' . $this->editor->id, ['name' => 'Editor', 'is_super' => '1']);
        $this->assertFalse($this->Users->Roles->get($this->editor->id)->is_super);
    }

    public function testTheLastSuperRoleStays(): void
    {
        $this->signIn($this->admin);

        $this->post('/admin/crowd/roles/delete/' . $this->super->id);
        $this->assertFlashMessage('Nobody else would be a super user any more.');

        $this->post('/admin/crowd/roles/edit/' . $this->super->id, ['name' => 'Administrator', 'is_super' => '0']);
        $this->assertResponseOk();
        $this->assertTrue($this->Users->Roles->get($this->super->id)->is_super);
    }
}
