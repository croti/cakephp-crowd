<?php
declare(strict_types=1);

namespace Crowd\Permission;

use Cake\Core\App;
use Cake\Utility\Inflector;

/**
 * A controller action, addressed as `[Plugin.][Prefix/]Controller::action`.
 */
final class Action
{
    public const PUBLIC = 'public';
    public const SIGNED_IN = 'signedIn';
    public const MATRIX = 'matrix';

    /**
     * @param string|null $plugin Plugin, e.g. 'Shop'
     * @param string|null $prefix Routing prefix, e.g. 'Admin' or 'Admin/Shop'
     * @param string $controller Controller name, e.g. 'Posts'
     * @param string $action Action, e.g. 'edit'
     * @param string $access Who may open it without the matrix: public, signedIn, matrix
     */
    public function __construct(
        public readonly ?string $plugin,
        public readonly ?string $prefix,
        public readonly string $controller,
        public readonly string $action,
        public readonly string $access = self::MATRIX,
    ) {
    }

    /**
     * From routing parameters (plugin, prefix, controller, action).
     *
     * @param array<string, mixed> $params Parameters
     * @return self|null Null without controller or action
     */
    public static function fromParams(array $params): ?self
    {
        $controller = $params['controller'] ?? null;
        $action = $params['action'] ?? null;
        if (!is_string($controller) || $controller === '' || !is_string($action) || $action === '') {
            return null;
        }
        $plugin = is_string($params['plugin'] ?? null) && $params['plugin'] !== '' ? $params['plugin'] : null;
        $prefix = is_string($params['prefix'] ?? null) && $params['prefix'] !== '' ? $params['prefix'] : null;
        if ($prefix !== null) {
            $prefix = implode('/', array_map(
                fn($part) => Inflector::camelize(str_replace('-', '_', $part)),
                explode('/', $prefix),
            ));
        }

        return new self($plugin, $prefix, Inflector::camelize(str_replace('-', '_', $controller)), $action);
    }

    /**
     * The controller part: `[Plugin.][Prefix/]Controller`.
     *
     * @return string
     */
    public function resource(): string
    {
        return ($this->plugin !== null ? $this->plugin . '.' : '')
            . ($this->prefix !== null ? $this->prefix . '/' : '')
            . $this->controller;
    }

    /**
     * `[Plugin.][Prefix/]Controller::action`.
     *
     * @return string
     */
    public function key(): string
    {
        return $this->resource() . '::' . $this->action;
    }

    /**
     * Class name of the controller.
     *
     * @return class-string<\Cake\Controller\Controller>|null
     */
    public function controllerClass(): ?string
    {
        $namespace = $this->prefix !== null ? '/' . $this->prefix : '';
        /** @var class-string<\Cake\Controller\Controller>|null */
        return App::className(
            ($this->plugin !== null ? $this->plugin . '.' : '') . $this->controller,
            'Controller' . $namespace,
            'Controller',
        );
    }

    /**
     * Copy with another access level.
     *
     * @param string $access Access level
     * @return self
     */
    public function withAccess(string $access): self
    {
        return new self($this->plugin, $this->prefix, $this->controller, $this->action, $access);
    }
}
