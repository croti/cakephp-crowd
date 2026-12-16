<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\View;

use Authentication\Identity;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use Cake\View\View;
use Crowd\Model\Entity\User;
use Crowd\Permission\PermissionChecker;
use Crowd\View\Helper\UserHelper;
use TestApp\Application;

class UserHelperTest extends TestCase
{
    protected array $fixtures = [
        'plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers',
        'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.Log',
    ];

    public function setUp(): void
    {
        parent::setUp();
        PermissionChecker::reset();
        Router::reload();
        $app = new Application(CONFIG);
        $app->bootstrap();
        $app->pluginBootstrap();
        $builder = Router::createRouteBuilder('/');
        $app->routes($builder);
        $app->pluginRoutes($builder);
    }

    protected function helper(?User $user, string $base = ''): UserHelper
    {
        $request = (new ServerRequest(['base' => $base]))
            ->withAttribute('params', ['plugin' => null, 'prefix' => 'Admin', 'controller' => 'Articles', 'action' => 'index']);
        if ($user !== null) {
            $request = $request->withAttribute('identity', new Identity($user));
        }

        return new UserHelper(new View($request));
    }

    public function testAvatar(): void
    {
        $this->assertSame('', $this->helper(null)->avatar());

        $user = new User(['id' => 1, 'name' => 'ann smith', 'email' => 'ann@example.com']);
        $initials = $this->helper($user)->avatar(null, ['size' => 32, 'class' => 'me-2']);
        $this->assertStringStartsWith(
            '<span class="crowd-avatar rounded-circle flex-shrink-0 me-2 crowd-avatar-initials d-inline-flex',
            $initials,
        );
        $this->assertStringContainsString('style="width:32px;height:32px;font-size:13px;"', $initials);
        $this->assertStringNotContainsString('#', $initials);
        $this->assertStringEndsWith('>AS</span>', $initials);

        Configure::write('Crowd.profile.avatar.url', '/pictures');
        $user->profile = new Entity(['avatar' => '0123456789abcdef.jpg']);
        $this->assertSame(
            '<img class="crowd-avatar rounded-circle flex-shrink-0 object-fit-cover" '
                . 'src="/pictures/0123456789abcdef.jpg" alt="Ann" width="40" height="40" '
                . 'style="width:40px;height:40px;">',
            $this->helper(null)->avatar($user, ['alt' => 'Ann']),
        );
        $this->assertSame('/pictures/0123456789abcdef.jpg', $user->avatarUrl());
    }

    public function testGuest(): void
    {
        $helper = $this->helper(null);

        $this->assertFalse($helper->isLoggedIn());
        $this->assertSame('-', $helper->get('name', '-'));
        $this->assertFalse($helper->hasRole('editor'));
        $this->assertTrue($helper->can('/open'));
        $this->assertFalse($helper->can('/secret'));
        $this->assertFalse($helper->can('/no/such/page'));
    }

    public function testUser(): void
    {
        $user = new User(['id' => 1, 'name' => 'Ann', 'email' => 'ann@example.com']);
        $roles = $this->getTableLocator()->get('Crowd.Roles');
        $editor = $roles->saveOrFail($roles->newEntity(['alias' => 'editor', 'name' => 'Editor']));
        $user->roles = [$editor];
        $this->getTableLocator()->get('Crowd.Permissions')->allow($editor->id, 'Admin/Articles', 'edit');
        $helper = $this->helper($user, '/sub');

        $this->assertTrue($helper->isLoggedIn());
        $this->assertSame('Ann', $helper->get('name'));
        $this->assertTrue($helper->hasRole('editor'));
        $this->assertTrue($helper->can('/secret'));
        $this->assertTrue($helper->can(['action' => 'edit', 1]), 'relative to the current controller');
        $this->assertTrue($helper->can('/sub/admin/articles/edit/1'), 'base path is removed');
        $this->assertFalse($helper->can(['action' => 'delete', 1]));
        $this->assertFalse($helper->can(['prefix' => false, 'controller' => 'Pages', 'action' => 'hidden']));
    }
}
