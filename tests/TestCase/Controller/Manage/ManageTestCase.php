<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller\Manage;

use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\Role;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\LogTable;
use Crowd\Model\Table\PermissionsTable;
use Crowd\Model\Table\UsersTable;
use Crowd\Permission\PermissionChecker;

/**
 * Shared setup of the management page tests: a super user, an editor role,
 * a manager role that may open the user pages.
 */
abstract class ManageTestCase extends TestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    protected array $fixtures = [
        'plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers',
        'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.Access',
        'plugin.Crowd.Log', 'plugin.Crowd.Profiles',
    ];

    protected UsersTable $Users;

    protected PermissionsTable $Permissions;

    protected LogTable $Log;

    protected Role $super;

    protected Role $editor;

    protected Role $manager;

    protected User $admin;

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
        /** @var \Crowd\Model\Table\LogTable $log */
        $log = $this->getTableLocator()->get('Crowd.Log');
        $this->Log = $log;

        $this->super = $this->Users->Roles->superRole();
        $this->editor = $this->role('editor', 'Editor');
        $this->manager = $this->role('manager', 'Manager');
        $this->Permissions->allow($this->manager->id, 'Crowd.Manage/Users', '*');
        $this->admin = $this->user('admin@example.com', [$this->super], 'Admin');
    }

    public function tearDown(): void
    {
        CrowdPlugin::loadConfig();
        PermissionChecker::reset();
        parent::tearDown();
    }

    protected function role(string $alias, string $name): Role
    {
        return $this->Users->Roles->saveOrFail($this->Users->Roles->newEntity(['alias' => $alias, 'name' => $name]));
    }

    /**
     * @param list<\Crowd\Model\Entity\Role> $roles
     */
    protected function user(string $email, array $roles = [], ?string $name = null, string $status = 'active'): User
    {
        $user = $this->Users->newEntity(['email' => $email, 'password' => 'secret123', 'name' => $name]);
        $user->roles = $roles;
        $user->status = $status;

        return $this->Users->saveOrFail($user);
    }

    protected function signIn(User $user): void
    {
        $this->session(['Auth' => $user->id]);
    }

    protected function reload(User $user): User
    {
        return $this->Users->get($user->id, contain: ['Roles']);
    }

    /**
     * @return list<string>
     */
    protected function events(): array
    {
        return $this->Log->find()->orderBy(['id' => 'asc'])->all()
            ->map(fn(LogEntry $e): string => $e->event . ':' . $e->target)->toList();
    }
}
