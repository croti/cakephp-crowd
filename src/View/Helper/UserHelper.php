<?php
declare(strict_types=1);

namespace Crowd\View\Helper;

use Cake\Http\ServerRequest;
use Cake\Routing\Exception\MissingRouteException;
use Cake\Routing\Router;
use Cake\View\Helper;
use Crowd\Auth\CrowdAuthenticationProvider;
use Crowd\Model\Entity\User;
use Crowd\Permission\Action;
use Crowd\Permission\PermissionChecker;

/**
 * The signed-in user in templates:
 *
 *     $this->User->isLoggedIn()
 *     $this->User->get('name')
 *     $this->User->can(['prefix' => 'Admin', 'controller' => 'Posts', 'action' => 'edit'])
 *     $this->User->can('/admin/posts')
 *
 * Load it in `AppView::initialize()`: `$this->addHelper('Crowd.User');`
 *
 * @extends \Cake\View\Helper<\Cake\View\View>
 */
class UserHelper extends Helper
{
    protected ?PermissionChecker $checker = null;

    /**
     * The signed-in user, or null.
     *
     * @return \Crowd\Model\Entity\User|null
     */
    public function user(): ?User
    {
        $identity = $this->getView()->getRequest()->getAttribute('identity');
        $user = $identity?->getOriginalData();

        return $user instanceof User ? $user : null;
    }

    /**
     * @return bool
     */
    public function isLoggedIn(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Whether someone else is signed in as this user ("sign in as" in the
     * management pages). The way back: a POST to `/impersonation/stop`.
     *
     * @return bool
     */
    public function isImpersonating(): bool
    {
        $request = $this->getView()->getRequest();

        return $this->user() !== null
            && $request->getSession()->check(CrowdAuthenticationProvider::IMPERSONATOR_KEY);
    }

    /**
     * A field of the signed-in user, e.g. 'name', 'email', 'display_name'.
     *
     * @param string $field Field
     * @param mixed $default Value for guests and empty fields
     * @return mixed
     */
    public function get(string $field, mixed $default = null): mixed
    {
        return $this->user()?->get($field) ?? $default;
    }

    /**
     * Whether the user has a role (by alias).
     *
     * @param string $alias Role alias
     * @return bool
     */
    public function hasRole(string $alias): bool
    {
        foreach ($this->user()->roles ?? [] as $role) {
            if ($role->alias === $alias) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the user (or a guest) may open a URL: a route array or a path
     * of this app. Unknown URLs give false.
     *
     * @param array<string, mixed>|string $url Route or path
     * @return bool
     */
    public function can(array|string $url): bool
    {
        $action = $this->action($url);
        if ($action === null) {
            return false;
        }
        $this->checker ??= new PermissionChecker();

        return $this->checker->allows($this->user(), $action);
    }

    /**
     * @param array<string, mixed>|string $url Route or path
     * @return \Crowd\Permission\Action|null
     */
    protected function action(array|string $url): ?Action
    {
        $request = $this->getView()->getRequest();
        if (is_array($url)) {
            $current = $request->getAttribute('params') ?? [];
            $url += [
                'plugin' => $current['plugin'] ?? null,
                'prefix' => $current['prefix'] ?? null,
                'controller' => $current['controller'] ?? null,
                'action' => 'index',
            ];

            return Action::fromParams($url);
        }

        $base = (string)$request->getAttribute('base');
        $path = (string)parse_url($url, PHP_URL_PATH);
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base)) ?: '/';
        }
        try {
            return Action::fromParams(Router::getRouteCollection()->parseRequest(new ServerRequest(['url' => $path])));
        } catch (MissingRouteException) {
            return null;
        }
    }
}
