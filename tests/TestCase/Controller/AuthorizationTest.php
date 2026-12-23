<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\Role;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\PermissionsTable;
use Crowd\Model\Table\UsersTable;
use Crowd\Permission\PermissionChecker;

/**
 * Every request is checked against the permission matrix.
 */
class AuthorizationTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers',
        'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.Log',
    ];

    protected UsersTable $Users;

    protected PermissionsTable $Permissions;

    protected Role $editor;

    public function setUp(): void
    {
        parent::setUp();
        $this->enableCsrfToken();
        PermissionChecker::reset();
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->getTableLocator()->get('Crowd.Users');
        $this->Users = $users;
        /** @var \Crowd\Model\Table\PermissionsTable $permissions */
        $permissions = $this->getTableLocator()->get('Crowd.Permissions');
        $this->Permissions = $permissions;
        $this->editor = $this->Users->Roles->saveOrFail(
            $this->Users->Roles->newEntity(['alias' => 'editor', 'name' => 'Editor']),
        );
    }

    public function tearDown(): void
    {
        CrowdPlugin::loadConfig();
        PermissionChecker::reset();
        parent::tearDown();
    }

    /**
     * @param list<\Crowd\Model\Entity\Role> $roles
     */
    protected function signInAs(array $roles = []): User
    {
        $user = $this->Users->newEntity(['email' => 'u' . count($roles) . uniqid() . '@example.com', 'password' => 'secret123']);
        $user->roles = $roles;
        $user = $this->Users->saveOrFail($user);
        $this->session(['Auth' => $user->id]);

        return $user;
    }

    public function testGuestsGoToTheSignIn(): void
    {
        $this->get('/admin/articles');

        $this->assertRedirect('/login?redirect=%2Fadmin%2Farticles');
    }

    public function testGuestsHeadGoesToTheSignInToo(): void
    {
        $this->head('/admin/articles');

        $this->assertRedirect('/login?redirect=%2Fadmin%2Farticles');
    }

    public function testGuestsPostIsForbidden(): void
    {
        $this->enableCsrfToken();
        $this->post('/admin/articles');

        $this->assertResponseCode(403);
    }

    public function testPublicActions(): void
    {
        $this->get('/open');
        $this->assertResponseOk();

        $this->get('/login');
        $this->assertResponseOk();
    }

    public function testPublicByConfig(): void
    {
        $this->get('/hidden');
        $this->assertRedirectContains('/login');

        Configure::write('Crowd.access.public', ['Pages::hid*']);
        PermissionChecker::reset();
        $this->get('/hidden');
        $this->assertResponseOk();
    }

    public function testSignedInActions(): void
    {
        $this->signInAs();
        $this->get('/secret');
        $this->assertResponseOk();

        $this->get('/profile');
        $this->assertResponseOk();
    }

    public function testUsersWithoutPermissionAreForbidden(): void
    {
        $this->signInAs();
        $this->get('/admin/articles');

        $this->assertResponseCode(403);
    }

    public function testMatrix(): void
    {
        $this->Permissions->allow($this->editor->id, 'Admin/Articles', 'index');
        $this->signInAs([$this->editor]);

        $this->get('/admin/articles');
        $this->assertResponseContains('ARTICLES index');
        $this->get('/admin/articles/edit/3');
        $this->assertResponseCode(403);

        $this->Permissions->allow($this->editor->id, 'Admin/Articles', '*');
        $this->get('/admin/articles/edit/3');
        $this->assertResponseContains('ARTICLES edit 3');

        $this->Permissions->deny($this->editor->id, 'Admin/Articles', '*');
        $this->get('/admin/articles/edit/3');
        $this->assertResponseCode(403);
    }

    public function testSuperUsersMayDoEverything(): void
    {
        $this->signInAs([$this->Users->Roles->superRole()]);

        $this->get('/admin/articles/delete/1');
        $this->assertResponseContains('ARTICLES delete 1');
    }

    public function testBlockedUsersLoseAccess(): void
    {
        $user = $this->signInAs([$this->Users->Roles->superRole()]);
        $user->status = User::STATUS_BLOCKED;
        $this->Users->saveOrFail($user);

        $this->get('/admin/articles');
        $this->assertRedirectContains('/login');
    }

    public function testSwitchedOff(): void
    {
        Configure::write('Crowd.authorization', false);
        $this->signInAs();

        $this->get('/admin/articles');
        $this->assertResponseContains('ARTICLES index');
    }
}
