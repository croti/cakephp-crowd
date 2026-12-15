<?php
declare(strict_types=1);

namespace Crowd;

use Authentication\Middleware\AuthenticationMiddleware;
use Cake\Console\CommandCollection;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Core\PluginApplicationInterface;
use Cake\Http\Middleware\EncryptedCookieMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;
use Cake\Utility\Security;
use Crowd\Auth\CrowdAuthenticationProvider;
use Crowd\Command\CreateAdminCommand;

/**
 * Crowd user management plugin.
 */
class CrowdPlugin extends BasePlugin
{
    /**
     * @var bool
     */
    protected bool $servicesEnabled = false;

    /**
     * @param \Cake\Core\PluginApplicationInterface $app The host application
     * @return void
     */
    public function bootstrap(PluginApplicationInterface $app): void
    {
        static::loadConfig();
    }

    /**
     * Account pages at `Crowd.account.path` (/login, /logout).
     *
     * @param \Cake\Routing\RouteBuilder $routes Route builder
     * @return void
     */
    public function routes(RouteBuilder $routes): void
    {
        $path = Configure::read('Crowd.account.path');
        if (is_string($path)) {
            $routes->scope('/' . trim($path, '/'), ['plugin' => 'Crowd'], function (RouteBuilder $routes): void {
                $routes->setRouteClass(DashedRoute::class);
                $routes->connect('/login', ['controller' => 'Account', 'action' => 'login']);
                $routes->connect('/logout', ['controller' => 'Account', 'action' => 'logout']);
            });
        }
    }

    /**
     * The authentication middleware, plus encryption for the "stay signed
     * in" cookie. Switch off with `Crowd.middleware` = false.
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue Queue
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        if (!Configure::read('Crowd.middleware')) {
            return $middlewareQueue;
        }
        $cookie = Configure::read('Crowd.remember.cookie');
        if (is_string($cookie) && $cookie !== '') {
            $middlewareQueue->add(new EncryptedCookieMiddleware([$cookie], Security::getSalt()));
        }

        return $middlewareQueue->add(new AuthenticationMiddleware(new CrowdAuthenticationProvider()));
    }

    /**
     * @param \Cake\Console\CommandCollection $commands Commands
     * @return \Cake\Console\CommandCollection
     */
    public function console(CommandCollection $commands): CommandCollection
    {
        return $commands->add('crowd create-admin', CreateAdminCommand::class);
    }

    /**
     * Write the merged configuration to `Configure::read('Crowd')`.
     *
     * @return void
     */
    public static function loadConfig(): void
    {
        /** @var array<string, mixed> $defaults */
        $defaults = require dirname(__DIR__) . DS . 'config' . DS . 'crowd.php';
        Configure::write('Crowd', static::merge($defaults, (array)Configure::read('Crowd', [])));
    }

    /**
     * Recursive merge for associative arrays; lists replace the default.
     *
     * @param array<array-key, mixed> $defaults Defaults
     * @param array<array-key, mixed> $values App values
     * @return array<array-key, mixed>
     */
    public static function merge(array $defaults, array $values): array
    {
        foreach ($values as $key => $value) {
            if (
                is_array($value)
                && isset($defaults[$key])
                && is_array($defaults[$key])
                && !array_is_list($value)
                && !array_is_list($defaults[$key])
            ) {
                $defaults[$key] = static::merge($defaults[$key], $value);
            } else {
                $defaults[$key] = $value;
            }
        }

        return $defaults;
    }

    /**
     * Layout for an area of Crowd ('account' or 'manage'): the configured
     * one, else Cronyx's when it is loaded, else Crowd's own.
     *
     * @param string $area 'account' or 'manage'
     * @return string
     */
    public static function layout(string $area): string
    {
        $layout = Configure::read('Crowd.layouts.' . $area);
        if (is_string($layout) && $layout !== '') {
            return $layout;
        }
        if (Plugin::isLoaded('Cronyx')) {
            return $area === 'account' ? 'Cronyx.login' : 'Cronyx.admin';
        }

        return $area === 'account' ? 'Crowd.account' : 'Crowd.manage';
    }
}
