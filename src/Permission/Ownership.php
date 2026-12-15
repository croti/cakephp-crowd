<?php
declare(strict_types=1);

namespace Crowd\Permission;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Query\SelectQuery;
use Crowd\Attribute\OwnRecords;
use Crowd\Model\Entity\User;
use ReflectionClass;
use ReflectionException;

/**
 * Record-level checks for controllers with `#[OwnRecords]`: a user may
 * use a listed action on their own records; on others' records only with
 * the matrix entry "all records" (`Resource::action@all`), the whole
 * controller (`Resource::*`) or a super role.
 */
class Ownership
{
    /**
     * @var array<string, \Crowd\Attribute\OwnRecords|null>
     */
    protected static array $attributes = [];

    /**
     * @param \Crowd\Permission\PermissionChecker $checker Checker
     */
    public function __construct(protected PermissionChecker $checker = new PermissionChecker())
    {
    }

    /**
     * The `#[OwnRecords]` attribute of a controller class, or null.
     *
     * @param string|null $class Controller class
     * @return \Crowd\Attribute\OwnRecords|null
     */
    public static function attribute(?string $class): ?OwnRecords
    {
        if ($class === null) {
            return null;
        }
        if (!array_key_exists($class, static::$attributes)) {
            $found = null;
            try {
                if (class_exists($class)) {
                    $attributes = (new ReflectionClass($class))->getAttributes(OwnRecords::class);
                    $found = $attributes ? $attributes[0]->newInstance() : null;
                }
            } catch (ReflectionException) {
                $found = null;
            }
            static::$attributes[$class] = $found;
        }

        return static::$attributes[$class];
    }

    /**
     * Owner column when the action is limited to one's own records, else null.
     *
     * @param \Crowd\Permission\Action $action Action
     * @return string|null
     */
    public function field(Action $action): ?string
    {
        $attribute = static::attribute($action->controllerClass());
        if ($attribute === null || !in_array($action->action, $attribute->actions, true)) {
            return null;
        }

        return $attribute->field;
    }

    /**
     * Whether the user may use the action on all records, not only their own.
     *
     * @param \Crowd\Model\Entity\User|null $user User
     * @param \Crowd\Permission\Action $action Action
     * @return bool
     */
    public function allRecords(?User $user, Action $action): bool
    {
        return $this->field($action) === null || $this->checker->allows($user, $action->allRecords());
    }

    /**
     * Whether the user may use the action on this record.
     *
     * @param \Crowd\Model\Entity\User|null $user User
     * @param \Crowd\Permission\Action $action Action
     * @param \Cake\Datasource\EntityInterface $record Record
     * @return bool
     */
    public function allows(?User $user, Action $action, EntityInterface $record): bool
    {
        if (!$this->checker->allows($user, $action)) {
            return false;
        }
        $field = $this->field($action);
        if ($field === null || $this->allRecords($user, $action)) {
            return true;
        }

        return $user !== null && (string)$record->get($field) === (string)$user->id;
    }

    /**
     * Limit a query to the user's own records, unless they may see all.
     *
     * @template TQuery of \Cake\ORM\Query\SelectQuery
     * @param TQuery $query Query
     * @param \Crowd\Model\Entity\User|null $user User
     * @param \Crowd\Permission\Action $action Action
     * @return TQuery
     */
    public function scope(SelectQuery $query, ?User $user, Action $action): SelectQuery
    {
        $field = $this->field($action);
        if ($field === null || $this->allRecords($user, $action)) {
            return $query;
        }
        $column = $query->getRepository()->aliasField($field);
        if ($user === null) {
            return $query->where(['1 = 0']);
        }

        return $query->where([$column => $user->id]);
    }

    /**
     * Forget the cached attributes (tests).
     *
     * @return void
     */
    public static function reset(): void
    {
        static::$attributes = [];
    }
}
