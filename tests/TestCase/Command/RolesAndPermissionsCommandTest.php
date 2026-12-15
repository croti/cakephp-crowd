<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crowd\Permission\PermissionChecker;

class RolesAndPermissionsCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    protected array $fixtures = [
        'plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers',
        'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.Log',
    ];

    public function setUp(): void
    {
        parent::setUp();
        PermissionChecker::reset();
    }

    public function testRoles(): void
    {
        $users = $this->getTableLocator()->get('Crowd.Users');
        $users->saveOrFail($users->newEntity(['email' => 'ann@example.com', 'password' => 'secret123']));

        $this->exec('crowd role add editor Editor');
        $this->assertExitSuccess();
        $this->exec('crowd role add "Bad Alias" X');
        $this->assertExitError();

        $this->exec('crowd role assign editor ann@example.com');
        $this->assertExitSuccess();
        $this->exec('crowd role list');
        $this->assertOutputRegExp('/editor\s*\|\s*Editor\s*\|\s*\|\s*1/');

        $this->exec('crowd role assign editor nobody@example.com');
        $this->assertExitError();
        $this->assertErrorContains('Unknown user');

        $this->exec('crowd role unassign editor ann@example.com');
        $this->assertSame([], $users->find()->contain(['Roles'])->firstOrFail()->roles);
    }

    public function testPermissions(): void
    {
        $this->exec('crowd role add editor Editor');

        $this->exec('crowd permissions allow editor "Admin/Articles::edit"');
        $this->assertExitSuccess();
        $this->exec('crowd permissions allow editor "Admin/Nothing::edit"');
        $this->assertExitError();
        $this->exec('crowd permissions allow nobody "Admin/Articles::edit"');
        $this->assertErrorContains('Unknown role');

        $this->exec('crowd permissions');
        $this->assertOutputRegExp('/Admin\/Articles::edit\s*\|\s*editor/');
        $this->assertOutputRegExp('/Pages::open\s*\|\s*everybody/');
        $this->assertOutputRegExp('/Pages::secret\s*\|\s*signed in/');
        $this->assertOutputRegExp('/Admin\/Articles::delete\s*\|\s*-/');

        $this->exec('crowd permissions allow editor Admin/Articles');
        $this->exec('crowd permissions');
        $this->assertOutputRegExp('/Admin\/Articles::delete\s*\|\s*editor/');

        $this->exec('crowd permissions deny editor "Admin/Articles::*"');
        $this->exec('crowd permissions deny editor "Admin/Articles::edit"');
        $this->assertSame(0, $this->getTableLocator()->get('Crowd.Permissions')->find()->count());
    }

    public function testPrune(): void
    {
        $this->exec('crowd role add editor Editor');
        $permissions = $this->getTableLocator()->get('Crowd.Permissions');
        $roleId = $this->getTableLocator()->get('Crowd.Roles')->find()->firstOrFail()->id;
        $permissions->saveOrFail($permissions->newEntity(['role_id' => $roleId, 'resource' => 'Gone', 'action' => 'index']));
        $permissions->saveOrFail($permissions->newEntity(['role_id' => $roleId, 'resource' => 'Admin/Articles', 'action' => '*']));

        $this->exec('crowd permissions prune');

        $this->assertOutputContains('Removed Gone::index');
        $this->assertSame(1, $permissions->find()->count());
    }
}
