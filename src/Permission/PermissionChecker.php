<?php
declare(strict_types=1);

namespace Crowd\Permission;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Database\Exception\DatabaseException;
use Cake\ORM\Locator\LocatorAwareTrait;
use Crowd\Attribute\PublicAccess;
use Crowd\Attribute\SignedIn;
use Crowd\Model\Entity\User;
use PDOException;
use ReflectionClass;
use ReflectionException;

/**
 * Decides whether a user (or a guest) may open a controller action:
 *
 * 1. `Crowd.access.always` (sign-in and co.): everybody, cannot be locked
 * 2. public actions: everybody. The guests column of the matrix decides;
 *    for controllers it does not list, `Crowd.access.public` and
 *    `#[PublicAccess]` are the defaults
 * 3. guests: nothing else
 * 4. users with a super role: everything
 * 5. `#[SignedIn]` actions and `Crowd.access.signedIn`: every user
 * 6. otherwise the permission matrix of the user's roles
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
     * Stored guests column: resource => action => allowed; null = not read yet.
     *
     * @var array<string, array<string, bool>>|null
     */
    protected static ?array $guests = null;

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
     * Access level of an action: public, signedIn or matrix.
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
        if ($action->isAllRecords()) {
            // Others' records: only super roles and the matrix.
            return static::$levels[$key] = Action::MATRIX;
        }

        return static::$levels[$key] = $this->fixedAccess($action)
            ?? ($this->guestsMay($action) ? Action::PUBLIC : Action::MATRIX);
    }

    /**
     * The level the guests column cannot change: public for
     * `Crowd.access.always`, signedIn for `Crowd.access.signedIn` and
     * `#[SignedIn]`; null when the column decides.
     *
     * @param \Crowd\Permission\Action $action Action (or `*` for the whole controller)
     * @return string|null
     */
    public function fixedAccess(Action $action): ?string
    {
        if ($this->matches($action->key(), (array)Configure::read('Crowd.access.always', []))) {
            return Action::PUBLIC;
        }

        return $this->defaultAccess($action) === Action::SIGNED_IN ? Action::SIGNED_IN : null;
    }

    /**
     * Level from config and attributes alone, without the guests column.
     * Config wins over attributes; a method attribute over a class attribute.
     *
     * @param \Crowd\Permission\Action $action Action (or `*` for the whole controller)
     * @return string
     */
    public function defaultAccess(Action $action): string
    {
        $key = $action->key();
        if ($this->matches($key, (array)Configure::read('Crowd.access.public', []))) {
            return Action::PUBLIC;
        }
        if ($this->matches($key, (array)Configure::read('Crowd.access.signedIn', []))) {
            return Action::SIGNED_IN;
        }

        return $this->attributeLevel($action) ?? Action::MATRIX;
    }

    /**
     * Whether guests may open the action: the stored column of its
     * controller (the action or `*`), else the defaults.
     *
     * @param \Crowd\Permission\Action $action Action
     * @return bool
     */
    public function guestsMay(Action $action): bool
    {
        $cells = $this->guestCells()[$action->resource()] ?? null;
        if ($cells !== null) {
            return ($cells[$action->action] ?? false) || ($cells['*'] ?? false);
        }

        return $this->defaultAccess($action) === Action::PUBLIC;
    }

    /**
     * Stored guests column: resource => action => allowed.
     *
     * @return array<string, array<string, bool>>
     */
    public function guestCells(): array
    {
        if (static::$guests !== null) {
            return static::$guests;
        }
        $config = Configure::read('Crowd.cache');
        $useCache = is_string($config) && Cache::getConfig($config) !== null;
        $cells = $useCache ? Cache::read('guests', $config) : null;
        if (!is_array($cells)) {
            try {
                /** @var \Crowd\Model\Table\GuestPermissionsTable $table */
                $table = $this->fetchTable('Crowd.GuestPermissions');
                $cells = $table->cells();
            } catch (DatabaseException | PDOException) {
                // Table not migrated yet: the defaults apply.
                return static::$guests = [];
            }
            if ($useCache) {
                Cache::write('guests', $cells, $config);
            }
        }

        /** @var array<string, array<string, bool>> $cells */
        return static::$guests = $cells;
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
        static::$guests = null;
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
