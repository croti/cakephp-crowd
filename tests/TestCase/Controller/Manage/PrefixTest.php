<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller\Manage;

use Cake\Core\Configure;
use Crowd\Controller\Manage\UsersController;
use Crowd\CrowdPlugin;
use Crowd\Permission\ActionScanner;

/**
 * `Crowd.manage.prefix`: the management pages under another routing
 * prefix; the controllers and templates stay in Manage.
 */
class PrefixTest extends ManageTestCase
{
    public function tearDown(): void
    {
        Configure::delete('Crowd');
        parent::tearDown();
    }

    public function testDefaults(): void
    {
        $this->assertSame('Manage', CrowdPlugin::prefix());
        $this->assertSame('/admin/crowd', CrowdPlugin::path());
        $this->assertSame(
            ['prefix' => 'Manage', 'plugin' => 'Crowd', 'controller' => 'Users'],
            CrowdPlugin::url(['controller' => 'Users']),
        );
        $this->assertNull(Configure::read('Crowd.discovery.prefixes.Crowd'));
    }

    public function testPrefixAndPath(): void
    {
        Configure::write('Crowd.manage.prefix', 'admin/user_tools');
        Configure::write('Crowd.manage.path', null);
        $this->assertSame('Admin/UserTools', CrowdPlugin::prefix());
        $this->assertSame('/admin/user-tools/crowd', CrowdPlugin::path());

        Configure::write('Crowd.manage.path', false);
        $this->assertNull(CrowdPlugin::path());
    }

    /**
     * The scanner maps a folder to the prefix the plugin announced.
     */
    public function testRoutingPrefixOfScanner(): void
    {
        $this->assertSame('Manage', ActionScanner::routingPrefix('Crowd', 'Manage'));
        $this->assertSame('Admin', ActionScanner::routingPrefix(null, 'Admin'));

        Configure::write('Crowd.discovery.prefixes', ['Shop' => ['Manage' => 'Admin/Shop']]);
        $this->assertSame('Admin/Shop', ActionScanner::routingPrefix('Shop', 'Manage'));
        $this->assertSame('Other', ActionScanner::routingPrefix('Shop', 'Other'));
        $this->assertSame('Manage', ActionScanner::routingPrefix('Crowd', 'Manage'));
    }

    /**
     * Under the prefix Admin: rights, pages, links and the matrix carry it.
     */
    public function testAdminPrefix(): void
    {
        Configure::write('Crowd.manage.prefix', 'Admin');
        CrowdPlugin::announcePrefix();
        $this->assertSame('Admin', Configure::read('Crowd.discovery.prefixes.Crowd.Manage'));

        $this->Permissions->allow($this->manager->id, 'Crowd.Admin/Users', '*');
        $this->signIn($this->user('manager@example.com', [$this->manager]));
        $this->get('/admin/crowd/users');
        $this->assertResponseOk();
        $this->assertSame('Admin', $this->_controller?->getRequest()->getParam('prefix'));
        $this->assertInstanceOf(UsersController::class, $this->_controller);
        $this->assertResponseContains('href="/admin/crowd/users/add"');
        // Only the user pages: the roles stay closed.
        $this->get('/admin/crowd/roles');
        $this->assertResponseCode(403);

        $this->signIn($this->admin);
        $this->get('/admin/crowd/permissions');
        $this->assertResponseOk();
        $this->assertResponseContains('Crowd.Admin/Users');
        $this->assertResponseNotContains('Crowd.Manage/Users');
    }
}
