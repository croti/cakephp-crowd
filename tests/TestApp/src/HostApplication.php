<?php
declare(strict_types=1);

namespace TestApp;

use Cake\Routing\RouteBuilder;
use Crowd\CrowdPlugin;

/**
 * Test app whose Crowd pages live on their own host (admin.example.com),
 * like an admin area on a separate domain: Crowd's routes are connected
 * inside a scope bound to that host.
 */
class HostApplication extends Application
{
    public const HOST = 'admin.example.com';

    public function bootstrap(): void
    {
        $this->addPlugin(new CrowdPlugin(['path' => ROOT . DS, 'routes' => false]));
    }

    public function routes(RouteBuilder $routes): void
    {
        parent::routes($routes);

        $routes->scope('/', function (RouteBuilder $builder): void {
            $builder->setOptions(['_host' => static::HOST]);
            $this->getPlugins()->get('Crowd')->routes($builder);
        });
    }
}
