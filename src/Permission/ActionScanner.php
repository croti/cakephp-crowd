<?php
declare(strict_types=1);

namespace Crowd\Permission;

use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;

/**
 * Finds the public actions of all controllers of the app and its plugins,
 * prefixes included, with their access level. Feeds the permission matrix.
 */
class ActionScanner
{
    /**
     * @var array<string, true>|null
     */
    protected static ?array $reserved = null;

    /**
     * @param \Crowd\Permission\PermissionChecker $checker Checker for the access levels
     */
    public function __construct(protected PermissionChecker $checker = new PermissionChecker())
    {
    }

    /**
     * All actions, keyed and sorted by `[Plugin.][Prefix/]Controller::action`.
     *
     * @return array<string, \Crowd\Permission\Action>
     */
    public function scan(): array
    {
        $actions = [];
        foreach ($this->locations() as [$plugin, $namespace, $path]) {
            foreach ($this->scanLocation($plugin, $namespace, $path) as $action) {
                $actions[$action->key()] = $action->withAccess($this->checker->access($action));
            }
        }
        // App first, by controller, `index` first, "all records" right after its action.
        $order = function (Action $action): array {
            $base = $action->isAllRecords()
                ? substr($action->action, 0, -strlen(Action::ALL_RECORDS))
                : $action->action;

            return [$action->plugin !== null, $action->resource(), $base !== 'index', $base, $action->isAllRecords()];
        };
        uasort($actions, fn(Action $a, Action $b): int => $order($a) <=> $order($b));

        return $actions;
    }

    /**
     * App controllers, then those of the loaded plugins (minus
     * `Crowd.discovery.exclude`).
     *
     * @return list<array{0: string|null, 1: string, 2: string}>
     */
    protected function locations(): array
    {
        $locations = [];
        if (defined('APP') && is_dir(APP . 'Controller')) {
            $locations[] = [null, (string)Configure::read('App.namespace', 'App'), APP . 'Controller'];
        }
        $exclude = (array)Configure::read('Crowd.discovery.exclude', []);
        foreach (Plugin::getCollection() as $plugin) {
            $name = $plugin->getName();
            if (in_array($name, $exclude, true)) {
                continue;
            }
            $path = rtrim($plugin->getClassPath(), '/\\') . DIRECTORY_SEPARATOR . 'Controller';
            if (is_dir($path)) {
                $locations[] = [$name, str_replace('/', '\\', $name), $path];
            }
        }

        return $locations;
    }

    /**
     * @param string|null $plugin Plugin
     * @param string $namespace Base namespace
     * @param string $path Controller folder
     * @return list<\Crowd\Permission\Action>
     */
    protected function scanLocation(?string $plugin, string $namespace, string $path): array
    {
        $actions = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            /** @var \SplFileInfo $file */
            $name = $file->getFilename();
            if (!str_ends_with($name, 'Controller.php')) {
                continue;
            }
            $relative = substr($file->getPath(), strlen($path));
            $segments = array_values(array_filter(preg_split('#[/\\\\]#', $relative) ?: []));
            if (in_array('Component', $segments, true)) {
                continue;
            }
            $controller = substr($name, 0, -strlen('Controller.php'));
            $class = $namespace . '\\Controller\\' . ($segments ? implode('\\', $segments) . '\\' : '')
                . $controller . 'Controller';
            if (!class_exists($class)) {
                continue;
            }
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract() || !$reflection->isSubclassOf(Controller::class)) {
                continue;
            }
            $prefix = static::routingPrefix($plugin, $segments ? implode('/', $segments) : null);
            $own = Ownership::attribute($class);
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($this->isAction($method)) {
                    $action = new Action($plugin, $prefix, $controller, $method->getName());
                    $actions[] = $action;
                    if ($own !== null && in_array($action->action, $own->actions, true)) {
                        $actions[] = $action->allRecords();
                    }
                }
            }
        }

        return $actions;
    }

    /**
     * The routing prefix of a controller folder: as named, unless
     * `Crowd.discovery.prefixes` maps it (plugin => [folder => prefix]).
     *
     * @param string|null $plugin Plugin, null for the app
     * @param string|null $folder Folder below Controller, e.g. 'Manage'
     * @return string|null
     */
    public static function routingPrefix(?string $plugin, ?string $folder): ?string
    {
        if ($plugin === null || $folder === null) {
            return $folder;
        }
        $prefix = Configure::read('Crowd.discovery.prefixes.' . $plugin);
        $prefix = is_array($prefix) ? ($prefix[$folder] ?? null) : null;

        return is_string($prefix) && trim($prefix, '/') !== '' ? trim($prefix, '/') : $folder;
    }

    /**
     * Public methods of the controller itself, not of Cake's Controller or
     * an AppController.
     *
     * @param \ReflectionMethod $method Method
     * @return bool
     */
    protected function isAction(ReflectionMethod $method): bool
    {
        if ($method->isStatic() || $method->isConstructor() || $method->isAbstract()) {
            return false;
        }
        $name = $method->getName();
        if (str_starts_with($name, '_') || isset(static::reserved()[strtolower($name)])) {
            return false;
        }
        $declaring = $method->getDeclaringClass();

        return !str_starts_with($declaring->getName(), 'Cake\\')
            && $declaring->getShortName() !== 'AppController';
    }

    /**
     * @return array<string, true>
     */
    protected static function reserved(): array
    {
        if (static::$reserved === null) {
            static::$reserved = [];
            foreach ((new ReflectionClass(Controller::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                static::$reserved[strtolower($method->getName())] = true;
            }
        }

        return static::$reserved;
    }
}
