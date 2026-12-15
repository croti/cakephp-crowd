<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Permission;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\Role;
use Crowd\Model\Entity\User;
use Crowd\Permission\Action;
use Crowd\Permission\ActionScanner;
use Crowd\Permission\PermissionChecker;

class PermissionCheckerTest extends TestCase
{
    protected array $fixtures = [
        'plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers',
        'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.GuestPermissions',
        'plugin.Crowd.Log',
    ];

    public function setUp(): void
    {
        parent::setUp();
        PermissionChecker::reset();
    }

    public function tearDown(): void
    {
        CrowdPlugin::loadConfig();
        PermissionChecker::reset();
        parent::tearDown();
    }

    public function testActionFromParams(): void
    {
        $action = Action::fromParams(['plugin' => 'Shop', 'prefix' => 'admin/shop', 'controller' => 'order-items', 'action' => 'edit']);

        $this->assertNotNull($action);
        $this->assertSame('Shop.Admin/Shop/OrderItems::edit', $action->key());
        $this->assertNull(Action::fromParams(['plugin' => null]));
    }

    public function testLevelsFromAttributesAndConfig(): void
    {
        $checker = new PermissionChecker();
        $this->assertSame(Action::PUBLIC, $checker->access(new Action(null, null, 'Pages', 'open')));
        $this->assertSame(Action::SIGNED_IN, $checker->access(new Action(null, null, 'Pages', 'secret')));
        $this->assertSame(Action::MATRIX, $checker->access(new Action(null, null, 'Pages', 'hidden')));
        $this->assertSame(Action::PUBLIC, $checker->access(new Action('Crowd', null, 'Account', 'login')));
        $this->assertSame(Action::SIGNED_IN, $checker->access(new Action('Crowd', null, 'Profile', 'index')));

        Configure::write('Crowd.access.public', ['Admin/*']);
        PermissionChecker::reset();
        $this->assertSame(Action::PUBLIC, $checker->access(new Action(null, 'Admin', 'Articles', 'edit')));
    }

    public function testGuestsColumnDecides(): void
    {
        $checker = new PermissionChecker();
        $open = new Action(null, null, 'Pages', 'open');
        $hidden = new Action(null, null, 'Pages', 'hidden');
        /** @var \Crowd\Model\Table\GuestPermissionsTable $guests */
        $guests = $this->getTableLocator()->get('Crowd.GuestPermissions');

        // #[PublicAccess] is only the default: the column may lock it ...
        $this->assertSame(Action::PUBLIC, $checker->defaultAccess($open));
        $this->assertNull($checker->fixedAccess($open));
        $guests->store('Pages', ['*' => false, 'open' => false, 'hidden' => false]);
        $this->assertSame(Action::MATRIX, $checker->access($open));
        $this->assertFalse($checker->allows(null, $open));

        // ... and open others; stored cells replace all defaults of the controller.
        $guests->store('Pages', ['hidden' => true]);
        $this->assertSame(Action::PUBLIC, $checker->access($hidden));
        $this->assertSame(Action::MATRIX, $checker->access($open));
        $guests->store('Pages', ['*' => true]);
        $this->assertTrue($checker->allows(null, $open));

        // Back to the defaults.
        $guests->store('Pages', null);
        $this->assertSame(Action::PUBLIC, $checker->access($open));
        $this->assertSame(Action::MATRIX, $checker->access($hidden));
    }

    public function testSignInAndSignedInStayFixed(): void
    {
        $checker = new PermissionChecker();
        $login = new Action('Crowd', null, 'Account', 'login');
        $secret = new Action(null, null, 'Pages', 'secret');
        /** @var \Crowd\Model\Table\GuestPermissionsTable $guests */
        $guests = $this->getTableLocator()->get('Crowd.GuestPermissions');
        $guests->store('Crowd.Account', ['*' => false, 'login' => false]);
        $guests->store('Pages', ['secret' => true]);

        $this->assertSame(Action::PUBLIC, $checker->fixedAccess($login));
        $this->assertSame(Action::PUBLIC, $checker->access($login));
        $this->assertSame(Action::SIGNED_IN, $checker->fixedAccess($secret));
        $this->assertSame(Action::SIGNED_IN, $checker->access($secret));
    }

    public function testMatches(): void
    {
        $checker = new PermissionChecker();

        $this->assertTrue($checker->matches('DebugKit.Toolbar::view', ['DebugKit.*']));
        $this->assertTrue($checker->matches('Pages::display', ['Blog::*', 'Pages::*']));
        $this->assertFalse($checker->matches('Admin/Pages::display', ['Pages::*']));
        $this->assertFalse($checker->matches('Pages::display', [null, 3]));
    }

    public function testGuestsAndRoles(): void
    {
        $checker = new PermissionChecker();
        $edit = new Action(null, 'Admin', 'Articles', 'edit');
        $roles = $this->getTableLocator()->get('Crowd.Roles');
        $editor = $roles->saveOrFail($roles->newEntity(['alias' => 'editor', 'name' => 'Editor']));
        $user = new User(['id' => 1]);
        $user->roles = [$editor];

        $this->assertFalse($checker->allows(null, $edit));
        $this->assertFalse($checker->allows($user, $edit));

        $this->getTableLocator()->get('Crowd.Permissions')->allow($editor->id, 'Admin/Articles', 'edit');
        $this->assertTrue($checker->allows($user, $edit));
        $this->assertFalse($checker->allows($user, new Action(null, 'Admin', 'Articles', 'delete')));
        $this->assertFalse($checker->allows(null, $edit));

        $super = new User(['id' => 2]);
        $super->roles = [new Role(['id' => 8, 'is_super' => true])];
        $this->assertTrue($checker->allows($super, new Action(null, 'Admin', 'Articles', 'delete')));
    }

    public function testScanner(): void
    {
        $actions = (new ActionScanner())->scan();
        $keys = array_keys($actions);

        $this->assertContains('Pages::secret', $keys);
        $this->assertContains('Admin/Articles::index', $keys);
        $this->assertContains('Admin/Articles::edit', $keys);
        $this->assertContains('Crowd.Account::login', $keys);
        $this->assertNotContains('Admin/Articles::helper', $keys, 'protected methods are no actions');
        $this->assertNotContains('Pages::initialize', $keys);
        $this->assertSame(Action::PUBLIC, $actions['Pages::open']->access);
        $this->assertSame(Action::MATRIX, $actions['Admin/Articles::index']->access);
        $this->assertLessThan(array_search('Crowd.Account::login', $keys), array_search('Pages::open', $keys), 'app first');
    }
}
