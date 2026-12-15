<?php
declare(strict_types=1);

namespace Crowd\Permission;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\ORM\Locator\LocatorAwareTrait;
use Crowd\Attribute\PublicAccess;
use Crowd\Attribute\SignedIn;
use Crowd\Model\Entity\User;
use ReflectionClass;
use ReflectionException;

/**
 * Decides whether a user (or a guest) may open a controller action:
 *
 * 1. public actions: everybody (`#[PublicAccess]`, `Crowd.access.public`)
 * 2. guests: nothing else
 * 3. users with a super role: everything
 * 4. `#[SignedIn]` actions and `Crowd.access.signedIn`: every user
 * 5. otherwise the permission matrix of the user's roles
 */
class PermissionChecker
{
    use LocatorAwareTrait;

    /**
     * Access levels per action key, from attributes and config.
     *
     * @var array<string, string>
     */
    protected static array $levels = [];

    /**
     * Allowed resource::action pairs per role set.
     *
     * @var array<string, array<string, true>>
     */
    protected static array $grants = [];

    /**
     * @param \Crowd\Model\Entity\User|null $user Signed-in user (with roles) or null
     * @param \Crowd\Permission\Action $action Action
     * @return bool
     */
    public function allows(?User $user, Action $action): bool
    {
        $access = $this->access($action);
        if ($access === Action::PUBLIC) {
            return true;
        }
        if ($user === null) {
            return false;
        }
        if ($user->isSuper() || $access === Action::SIGNED_IN) {
            return true;
        }
        $grants = $this->grants($user);

        return isset($grants[$action->resource() . '::' . $action->action])
            || isset($grants[$action->resource() . '::*']);
    }

    /**
     * Access level of an action: public, signedIn or matrix. Config wins
     * over attributes; a method attribute over a class attribute.
     *
     * @param \Crowd\Permission\Action $action Action
     * @return string
     */
    public function access(Action $action): string
    {
        $key = $action->key();
        if (isset(static::$levels[$key])) {
            return static::$levels[$key];
        }

        $level = Action::MATRIX;
        if ($action->isAllRecords()) {
            // Others' records: only super roles and the matrix.
            return static::$levels[$key] = Action::MATRIX;
        }
        if ($this->matches($key, (array)Configure::read('Crowd.access.public', []))) {
            $level = Action::PUBLIC;
        } elseif ($this->matches($key, (array)Configure::read('Crowd.access.signedIn', []))) {
            $level = Action::SIGNED_IN;
        } else {
            $level = $this->attributeLevel($action) ?? Action::MATRIX;
        }

        return static::$levels[$key] = $level;
    }

    /**
     * Forget the cached levels and grants (after config or matrix changes).
     *
     * @return void
     */
    public static function reset(): void
    {
        static::$levels = [];
        static::$grants = [];
        $config = Configure::read('Crowd.cache');
        if (is_string($config) && Cache::getConfig($config)) {
            Cache::clear($config);
        }
    }

    /**
     * Whether a key matches one of the patterns. `*` matches any text:
     * 'DebugKit.*', 'Pages::*', 'Admin/*', 'Blog::view'.
     *
     * @param string $key Action key
     * @param array<mixed> $patterns Patterns
     * @return bool
     */
    public function matches(string $key, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (is_string($pattern) && fnmatch($pattern, $key)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param \Crowd\Permission\Action $action Action
     * @return string|null
     */
    protected function attributeLevel(Action $action): ?string
    {
        $class = $action->controllerClass();
        if ($class === null) {
            return null;
        }
        try {
            $reflection = new ReflectionClass($class);
            if ($reflection->hasMethod($action->action)) {
                $level = $this->levelOf($reflection->getMethod($action->action)->getAttributes());
                if ($level !== null) {
                    return $level;
                }
            }

            return $this->levelOf($reflection->getAttributes());
        } catch (ReflectionException) {
            return null;
        }
    }

    /**
     * @param array<\ReflectionAttribute<object>> $attributes Attributes
     * @return string|null
     */
    protected function levelOf(array $attributes): ?string
    {
        foreach ($attributes as $attribute) {
            if ($attribute->getName() === PublicAccess::class) {
                return Action::PUBLIC;
            }
            if ($attribute->getName() === SignedIn::class) {
                return Action::SIGNED_IN;
            }
        }

        return null;
    }

    /**
     * Allowed `resource::action` pairs of the user's roles.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return array<string, true>
     */
    protected function grants(User $user): array
    {
        $roleIds = array_map(fn($role): int => (int)$role->id, $user->roles ?? []);
        if ($roleIds === []) {
            return [];
        }
        sort($roleIds);
        $key = 'grants_' . implode('_', $roleIds);
        if (isset(static::$grants[$key])) {
            return static::$grants[$key];
        }

        $config = Configure::read('Crowd.cache');
        $useCache = is_string($config) && Cache::getConfig($config) !== null;
        $grants = $useCache ? Cache::read($key, $config) : null;
        if (!is_array($grants)) {
            $grants = [];
            $rows = $this->fetchTable('Crowd.Permissions')->find()
                ->select(['resource', 'action'])
                ->where(['role_id IN' => $roleIds])
                ->disableHydration()
                ->all();
            foreach ($rows as $row) {
                $grants[$row['resource'] . '::' . $row['action']] = true;
            }
            if ($useCache) {
                Cache::write($key, $grants, $config);
            }
        }

        /** @var array<string, true> $grants */
        return static::$grants[$key] = $grants;
    }
}
