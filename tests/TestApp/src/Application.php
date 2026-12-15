<?php
declare(strict_types=1);

namespace TestApp;

use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\Routing\Middleware\RoutingMiddleware;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;
use Crowd\CrowdPlugin;

/**
 * Minimal application for the integration tests. Crowd adds the
 * authentication middleware itself.
 */
class Application extends BaseApplication
{
    public function bootstrap(): void
    {
        // The constructor replaced the global plugin collection.
        $this->addPlugin(new CrowdPlugin(['path' => ROOT . DS]));
    }

    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        return $middlewareQueue
            ->add(new RoutingMiddleware($this))
            ->add(new BodyParserMiddleware());
    }

    public function routes(RouteBuilder $routes): void
    {
        $routes->connect('/secret', ['controller' => 'Pages', 'action' => 'secret']);
        $routes->connect('/open', ['controller' => 'Pages', 'action' => 'open']);
        $routes->connect('/hidden', ['controller' => 'Pages', 'action' => 'hidden']);
        $routes->connect('/notes/{action}/*', ['controller' => 'Notes']);
        $routes->connect('/notes', ['controller' => 'Notes', 'action' => 'index']);
        $routes->prefix('Admin', function (RouteBuilder $routes): void {
            $routes->fallbacks(DashedRoute::class);
        });
    }
}
