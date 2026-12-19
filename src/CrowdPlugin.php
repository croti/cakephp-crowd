<?php
declare(strict_types=1);

namespace Crowd;

use Authentication\Middleware\AuthenticationMiddleware;
use Authorization\Middleware\AuthorizationMiddleware;
use Authorization\Middleware\RequestAuthorizationMiddleware;
use Cake\Cache\Cache;
use Cake\Console\CommandCollection;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Core\PluginApplicationInterface;
use Cake\Event\EventManager;
use Cake\Http\Middleware\EncryptedCookieMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\ORM\TableRegistry;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;
use Cake\Utility\Inflector;
use Cake\Utility\Security;
use Crowd\Auth\CrowdAuthenticationProvider;
use Crowd\Auth\CrowdAuthorizationProvider;
use Crowd\Command\CreateAdminCommand;
use Crowd\Command\InstallCommand;
use Crowd\Command\InviteCommand;
use Crowd\Command\LogCommand;
use Crowd\Command\PermissionsCommand;
use Crowd\Command\RoleCommand;
use Crowd\Command\TwoFactorCommand;
use Crowd\Install\AppConfigFile;
use Crowd\Integration\CronyxUserMenu;
use Crowd\Integration\CrouteVisibilityChecker;
use Throwable;
use function Cake\Core\pluginSplit;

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
     * Whether the controller alias autoloader is registered.
     *
     * @var bool
     */
    protected static bool $aliasing = false;

    /**
     * Routing prefix of the manage pages: `Crowd.manage.prefix`, by default
     * `Manage`; e.g. "Admin", nested "Admin/Users". Each segment is
     * camelized ("admin" becomes "Admin"). Empty: `Manage`.
     *
     * @return string
     */
    public static function prefix(): string
    {
        $prefix = Configure::read('Crowd.manage.prefix');
        $prefix = is_string($prefix) ? trim($prefix, '/ ') : '';
        if ($prefix === '') {
            return 'Manage';
        }

        return implode('/', array_map(
            fn(string $part): string => Inflector::camelize(Inflector::underscore(trim($part))),
            explode('/', $prefix),
        ));
    }

    /**
     * URL path of the manage pages: `Crowd.manage.path`, by default
     * /admin/crowd; null: /<prefix>/crowd; false or empty: no routes.
     *
     * @return string|null
     */
    public static function path(): ?string
    {
        $path = Configure::read('Crowd.manage.path');
        if ($path === null) {
            $path = implode('/', array_map(
                [Inflector::class, 'dasherize'],
                explode('/', static::prefix()),
            )) . '/crowd';
        }
        if (!is_string($path) || trim($path, '/') === '') {
            return null;
        }

        return '/' . trim($path, '/');
    }

    /**
     * URL array of a manage page with the configured prefix, for
     * links from outside those pages (inside them prefix and plugin are
     * inherited).
     *
     * @param array<array-key, mixed> $url Controller, action, pass …
     * @return array<array-key, mixed>
     */
    public static function url(array $url): array
    {
        return ['prefix' => static::prefix(), 'plugin' => 'Crowd'] + $url;
    }

    /**
     * Table class of the profiles (`Crowd.profile.table`), or null for none.
     *
     * @return string|null
     */
    public static function profileTable(): ?string
    {
        $table = Configure::read('Crowd.profile.table');

        return is_string($table) && $table !== '' ? $table : null;
    }

    /**
     * Controller of the profile pages (`Crowd.profile.controller`) as
     * plugin (null for the app) and name.
     *
     * @return array{0: string|null, 1: string}
     */
    public static function profileController(): array
    {
        $controller = Configure::read('Crowd.profile.controller');
        if (!is_string($controller) || trim($controller) === '') {
            return ['Crowd', 'Profile'];
        }

        return pluginSplit(trim($controller));
    }

    /**
     * URL array of a profile page (index, password), for links from
     * anywhere; follows `Crowd.profile.controller`.
     *
     * @param string $action Action
     * @return array<string, mixed>
     */
    public static function profileUrl(string $action = 'index'): array
    {
        [$plugin, $controller] = static::profileController();

        return ['plugin' => $plugin, 'prefix' => false, 'controller' => $controller, 'action' => $action];
    }

    /**
     * URL path of the public profile pages (`Crowd.people.path`, by default
     * /people), or null for none.
     *
     * @return string|null
     */
    public static function peoplePath(): ?string
    {
        $path = Configure::read('Crowd.people.path');
        if (!is_string($path) || trim($path, '/ ') === '') {
            return null;
        }

        return '/' . trim($path, '/ ');
    }

    /**
     * Whether there are public profile pages: a path for them, and a profile
     * table with a boolean column `public` (Crowd's has one; add it to your
     * own table to use them).
     *
     * @return bool
     */
    public static function publicProfiles(): bool
    {
        $table = static::profileTable();
        if (static::peoplePath() === null || $table === null) {
            return false;
        }
        try {
            return TableRegistry::getTableLocator()->get($table)->getSchema()->hasColumn('public');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * URL array of a user's public profile page.
     *
     * @param int $userId User id
     * @return array<string|int, mixed>
     */
    public static function personUrl(int $userId): array
    {
        return ['plugin' => 'Crowd', 'prefix' => false, 'controller' => 'People', 'action' => 'view', $userId];
    }

    /**
     * Autoloader for the controllers under another prefix. They exist once,
     * in `Crowd\Controller\Manage`; for the prefix Admin CakePHP looks
     * for `Crowd\Controller\Admin\…Controller`, which this autoloader
     * answers with an alias of the real class (only for the prefix
     * configured at that moment).
     *
     * @return void
     */
    public static function aliasControllers(): void
    {
        if (static::$aliasing) {
            return;
        }
        static::$aliasing = true;
        spl_autoload_register(function (string $class): void {
            $prefix = static::prefix();
            if ($prefix === 'Manage') {
                return;
            }
            $namespace = 'Crowd\\Controller\\' . str_replace('/', '\\', $prefix) . '\\';
            if (!str_starts_with($class, $namespace)) {
                return;
            }
            $name = substr($class, strlen($namespace));
            $isController = $name !== '' && !str_contains($name, '\\') && str_ends_with($name, 'Controller');
            if ($isController && class_exists('Crowd\\Controller\\Manage\\' . $name)) {
                class_alias('Crowd\\Controller\\Manage\\' . $name, $class);
            }
        });
    }

    /**
     * Tell the controller scanners of Crowd (permission matrix) and Croute
     * (route picker, automatic menus) that the controllers in Manage answer
     * to the configured prefix: `<Plugin>.discovery.prefixes`.
     *
     * @return void
     */
    public static function announcePrefix(): void
    {
        $prefix = static::prefix();
        foreach (['Crowd', 'Croute'] as $scanner) {
            if (!Plugin::isLoaded($scanner)) {
                continue;
            }
            $key = $scanner . '.discovery.prefixes.Crowd.Manage';
            if ($prefix === 'Manage') {
                Configure::delete($key);
            } else {
                Configure::write($key, $prefix);
            }
        }
    }

    /**
     * @param \Cake\Core\PluginApplicationInterface $app The host application
     * @return void
     */
    public function bootstrap(PluginApplicationInterface $app): void
    {
        static::loadConfig();
        static::aliasControllers();
        static::announcePrefix();

        if (Configure::read('Crowd.cache') === '_crowd_' && !Cache::getConfig('_crowd_')) {
            Cache::setConfig('_crowd_', [
                'className' => 'File',
                'prefix' => 'crowd_',
                'path' => CACHE . 'crowd' . DS,
                'duration' => '+1 day',
            ]);
        }

        if (static::integrates('cronyx', 'Cronyx')) {
            if (CronyxUserMenu::registered() === null) {
                EventManager::instance()->on(new CronyxUserMenu());
            }
        }
        if (static::integrates('croute', 'Croute') && Configure::read('Croute.visibilityChecker') === null) {
            Configure::write('Croute.visibilityChecker', CrouteVisibilityChecker::class);
        }
    }

    /**
     * Whether a bonus integration is on: `Crowd.<key>` true, or null and
     * the plugin loaded.
     *
     * @param string $key Config key ('cronyx', 'croute')
     * @param string $plugin Plugin name
     * @return bool
     */
    public static function integrates(string $key, string $plugin): bool
    {
        $setting = Configure::read('Crowd.' . $key);

        return $setting === null ? Plugin::isLoaded($plugin) : (bool)$setting;
    }

    /**
     * Account pages at `Crowd.account.path`: /login, /logout, /register,
     * /password/forgot, /password/reset/…, /invitation/…, /profile.
     * Public profile pages at `Crowd.people.path`: /people/{id}.
     * Management pages at `Crowd.manage.path` with the prefix
     * `Crowd.manage.prefix`: /users, /roles, /permissions, /log.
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
                $routes->connect('/login/verify', ['controller' => 'Account', 'action' => 'verify']);
                $routes->connect('/login/code', ['controller' => 'Account', 'action' => 'sendCode']);
                $routes->connect('/logout', ['controller' => 'Account', 'action' => 'logout']);
                $routes->connect('/register', ['controller' => 'Account', 'action' => 'register']);
                $routes->connect('/register/confirm/{token}', ['controller' => 'Account', 'action' => 'confirm'])
                    ->setPass(['token']);
                $routes->connect('/password/forgot', ['controller' => 'Account', 'action' => 'forgot']);
                $routes->connect('/password/reset/{token}', ['controller' => 'Account', 'action' => 'reset'])
                    ->setPass(['token']);
                $routes->connect('/invitation/{token}', ['controller' => 'Account', 'action' => 'accept'])
                    ->setPass(['token']);
                $routes->connect('/impersonation/stop', ['controller' => 'Profile', 'action' => 'stopImpersonating']);
            });
            [$plugin, $controller] = static::profileController();
            $routes->scope('/' . trim($path, '/'), function (RouteBuilder $routes) use ($plugin, $controller): void {
                $routes->setRouteClass(DashedRoute::class);
                $defaults = ['plugin' => $plugin, 'controller' => $controller];
                if ($plugin === null) {
                    unset($defaults['plugin']);
                }
                $routes->connect('/profile', $defaults + ['action' => 'index']);
                $routes->connect('/profile/password', $defaults + ['action' => 'password']);
                $routes->connect('/profile/two-factor', $defaults + ['action' => 'twoFactor']);
                $routes->connect('/profile/two-factor/codes', $defaults + ['action' => 'twoFactorCodes']);
                $routes->connect('/profile/two-factor/disable', $defaults + ['action' => 'twoFactorDisable']);
                $routes->connect('/profile/two-factor/forget', $defaults + ['action' => 'twoFactorForget']);
            });
        }

        $people = static::peoplePath();
        if ($people !== null) {
            $routes->scope($people, ['plugin' => 'Crowd'], function (RouteBuilder $routes): void {
                $routes->connect('/{id}', ['controller' => 'People', 'action' => 'view'])
                    ->setPatterns(['id' => '[0-9]+'])
                    ->setPass(['id']);
            });
        }

        $manage = static::path();
        if ($manage !== null) {
            static::aliasControllers();
            $routes->scope(
                $manage,
                ['plugin' => 'Crowd', 'prefix' => static::prefix()],
                function (RouteBuilder $routes): void {
                    $routes->setRouteClass(DashedRoute::class);
                    $routes->connect('/', ['controller' => 'Users', 'action' => 'index']);
                    $routes->fallbacks();
                },
            );
        }
    }

    /**
     * The authentication middleware, plus encryption for the "stay signed
     * in" cookie, then the permission check of every request
     * (`Crowd.authorization`). Switch all off with `Crowd.middleware` = false.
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

        $middlewareQueue->add(new AuthenticationMiddleware(new CrowdAuthenticationProvider()));

        if (Configure::read('Crowd.authorization')) {
            $middlewareQueue
                ->add(new AuthorizationMiddleware(new CrowdAuthorizationProvider()))
                ->add(new RequestAuthorizationMiddleware([
                    'unauthorizedHandler' => 'Crowd.GuestRedirect',
                ]));
        }

        return $middlewareQueue;
    }

    /**
     * @param \Cake\Console\CommandCollection $commands Commands
     * @return \Cake\Console\CommandCollection
     */
    public function console(CommandCollection $commands): CommandCollection
    {
        return $commands
            ->add('crowd install', InstallCommand::class)
            ->add('crowd create-admin', CreateAdminCommand::class)
            ->add('crowd invite', InviteCommand::class)
            ->add('crowd log', LogCommand::class)
            ->add('crowd role', RoleCommand::class)
            ->add('crowd permissions', PermissionsCommand::class)
            ->add('crowd two-factor', TwoFactorCommand::class);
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
        $defaults = static::merge($defaults, AppConfigFile::read());
        Configure::write('Crowd', static::merge($defaults, (array)Configure::read('Crowd', [])));

        // The app's own profile controller is open to signed-in users, like
        // Crowd's (a default of the matrix).
        [$plugin, $controller] = static::profileController();
        if ($plugin !== 'Crowd' || $controller !== 'Profile') {
            $pattern = ($plugin !== null ? $plugin . '.' : '') . $controller . '::*';
            $signedIn = (array)Configure::read('Crowd.access.signedIn', []);
            if (!in_array($pattern, $signedIn, true)) {
                $signedIn[] = $pattern;
                Configure::write('Crowd.access.signedIn', $signedIn);
            }
        }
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

    /**
     * Layout of the profile pages: the configured one
     * (`Crowd.layouts.profile`; 'default' is the app's), else the app's
     * when Cronyx is loaded (null), else Crowd's own, the one of the
     * management pages.
     *
     * @return string|null Null: the app's default layout
     */
    public static function profileLayout(): ?string
    {
        $layout = Configure::read('Crowd.layouts.profile');
        if (is_string($layout) && $layout !== '') {
            return $layout;
        }

        return Plugin::isLoaded('Cronyx') ? null : 'Crowd.manage';
    }

    /**
     * Whether people may register themselves.
     *
     * @return bool
     */
    public static function registrationOpen(): bool
    {
        return in_array(Configure::read('Crowd.registration.mode'), ['open', 'both'], true);
    }

    /**
     * Whether users may be invited.
     *
     * @return bool
     */
    public static function invitationsOn(): bool
    {
        return in_array(Configure::read('Crowd.registration.mode'), ['invite', 'both'], true);
    }
}
