<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Permission;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\AccessCell;
use Crowd\Model\Entity\Role;
use Crowd\Model\Entity\User;
use Crowd\Permission\Action;
use Crowd\Permission\ActionScanner;
use Crowd\Permission\PermissionChecker;

class PermissionCheckerTest extends TestCase
{
    protected array $fixtures = [
        'plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers',
        'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.Access',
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
        /** @var \Crowd\Model\Table\AccessTable $access */
        $access = $this->getTableLocator()->get('Crowd.Access');

        // #[PublicAccess] is only the default: the column may lock it ...
        $this->assertSame(Action::PUBLIC, $checker->defaultAccess($open));
        $this->assertNull($checker->fixedAccess($open));
        $access->store(AccessCell::GUESTS, 'Pages', ['*' => false, 'open' => false, 'hidden' => false]);
        $this->assertSame(Action::MATRIX, $checker->access($open));
        $this->assertFalse($checker->allows(null, $open));

        // ... and open others; stored cells replace all defaults of the controller.
        $access->store(AccessCell::GUESTS, 'Pages', ['hidden' => true]);
        $this->assertSame(Action::PUBLIC, $checker->access($hidden));
        $this->assertSame(Action::MATRIX, $checker->access($open));
        $access->store(AccessCell::GUESTS, 'Pages', ['*' => true]);
        $this->assertTrue($checker->allows(null, $open));

        // Back to the defaults.
        $access->store(AccessCell::GUESTS, 'Pages', null);
        $this->assertSame(Action::PUBLIC, $checker->access($open));
        $this->assertSame(Action::MATRIX, $checker->access($hidden));
    }

    public function testSignedInColumnDecides(): void
    {
        $checker = new PermissionChecker();
        $secret = new Action(null, null, 'Pages', 'secret');
        $hidden = new Action(null, null, 'Pages', 'hidden');
        $user = new User(['id' => 1]);
        $user->roles = [];
        /** @var \Crowd\Model\Table\AccessTable $access */
        $access = $this->getTableLocator()->get('Crowd.Access');

        // #[SignedIn] is the default of the column, no longer fixed.
        $this->assertNull($checker->fixedAccess($secret));
        $this->assertSame(Action::SIGNED_IN, $checker->access($secret));
        $this->assertFalse($checker->allows($user, $hidden));

        $access->store(AccessCell::USERS, 'Pages', ['secret' => false, 'hidden' => true]);
        $this->assertSame(Action::MATRIX, $checker->access($secret));
        $this->assertFalse($checker->allows($user, $secret));
        $this->assertSame(Action::SIGNED_IN, $checker->access($hidden));
        $this->assertTrue($checker->allows($user, $hidden));
        $this->assertFalse($checker->allows(null, $hidden));

        // Open to guests wins over the signed-in column.
        $access->store(AccessCell::GUESTS, 'Pages', ['hidden' => true]);
        $this->assertSame(Action::PUBLIC, $checker->access($hidden));
    }

    public function testSignInAndWayBackStayFixed(): void
    {
        $checker = new PermissionChecker();
        $login = new Action('Crowd', null, 'Account', 'login');
        $back = new Action('Crowd', null, 'Profile', 'stopImpersonating');
        /** @var \Crowd\Model\Table\AccessTable $access */
        $access = $this->getTableLocator()->get('Crowd.Access');
        $access->store(AccessCell::GUESTS, 'Crowd.Account', ['*' => false, 'login' => false]);
        $access->store(AccessCell::USERS, 'Crowd.Profile', ['*' => false, 'stopImpersonating' => false]);

        $this->assertSame(Action::PUBLIC, $checker->fixedAccess($login));
        $this->assertSame(Action::PUBLIC, $checker->access($login));
        $this->assertSame(Action::SIGNED_IN, $checker->fixedAccess($back));
        $this->assertSame(Action::SIGNED_IN, $checker->access($back));
        $this->assertSame(Action::MATRIX, $checker->access(new Action('Crowd', null, 'Profile', 'index')));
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
