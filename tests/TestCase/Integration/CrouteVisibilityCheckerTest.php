<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Integration;

use Authentication\Identity;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Croute\Visibility\VisibilityCheckerInterface;
use Crowd\Integration\CrouteVisibilityChecker;
use Crowd\Model\Entity\User;
use Crowd\Test\TestCase\Controller\Manage\ManageTestCase;
use TestApp\Application;

/**
 * Croute menu items the user may not open are hidden.
 */
class CrouteVisibilityCheckerTest extends ManageTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        if (!interface_exists(VisibilityCheckerInterface::class)) {
            $this->markTestSkipped('Croute is not installed.');
        }
        // Routes of the test app, for links given as paths.
        $app = new Application(CONFIG);
        $app->bootstrap();
        $app->pluginBootstrap();
        $builder = Router::createRouteBuilder('/');
        $app->routes($builder);
        $app->pluginRoutes($builder);
    }

    protected function request(?User $user): ServerRequest
    {
        $request = new ServerRequest(['url' => '/']);

        return $user === null ? $request : $request->withAttribute('identity', new Identity($this->reload($user)));
    }

    public function testRoutesAndLinks(): void
    {
        $checker = new CrouteVisibilityChecker();
        $ann = $this->user('ann@example.com', [$this->editor]);
        $this->Permissions->allow($this->editor->id, 'Admin/Articles', 'index');

        $route = ['type' => 'route', 'route' => ['plugin' => false, 'prefix' => 'Admin', 'controller' => 'Articles', 'action' => 'index']];
        $delete = ['type' => 'route', 'route' => ['prefix' => 'Admin', 'controller' => 'Articles', 'action' => 'delete']];
        $open = ['type' => 'link', 'url' => '/open'];
        $secret = ['type' => 'link', 'url' => '/secret'];
        $external = ['type' => 'link', 'url' => 'https://example.org/secret'];
        $heading = ['type' => 'heading'];

        $guest = $this->request(null);
        $this->assertFalse($checker->isVisible($route, $guest));
        $this->assertTrue($checker->isVisible($open, $guest));
        $this->assertFalse($checker->isVisible($secret, $guest));
        $this->assertTrue($checker->isVisible($external, $guest));
        $this->assertTrue($checker->isVisible($heading, $guest));

        $asAnn = $this->request($ann);
        $this->assertTrue($checker->isVisible($route, $asAnn));
        $this->assertFalse($checker->isVisible($delete, $asAnn));
        $this->assertTrue($checker->isVisible($secret, $asAnn));
        $this->assertTrue($checker->isVisible(['type' => 'link', 'url' => '/admin/articles'], $asAnn));

        $this->assertTrue($checker->isVisible($delete, $this->request($this->admin)));
    }

    public function testRoles(): void
    {
        $checker = new CrouteVisibilityChecker();
        $item = ['type' => 'heading', 'permissions' => ['roles' => ['editor']]];

        $this->assertFalse($checker->isVisible($item, $this->request(null)));
        $this->assertFalse($checker->isVisible($item, $this->request($this->user('max@example.com', [$this->manager]))));
        $this->assertTrue($checker->isVisible($item, $this->request($this->user('ann@example.com', [$this->editor]))));
        $this->assertTrue($checker->isVisible($item, $this->request($this->admin)));
    }
}
