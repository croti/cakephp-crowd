<?php
declare(strict_types=1);

namespace Crowd\Model\Table;

use Cake\ORM\Table;
use Crowd\Model\Entity\Permission;
use Crowd\Permission\PermissionChecker;

/**
 * The permission matrix.
 *
 * @property \Cake\ORM\Association\BelongsTo<\Crowd\Model\Table\RolesTable> $Roles
 */
class PermissionsTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crowd_permissions');
        $this->setEntityClass(Permission::class);
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
        $this->belongsTo('Roles', ['className' => 'Crowd.Roles', 'foreignKey' => 'role_id']);
    }

    /**
     * Allow a role an action; `*` as action allows the whole controller.
     *
     * @param int $roleId Role
     * @param string $resource `[Plugin.][Prefix/]Controller`
     * @param string $action Action or '*'
     * @return void
     */
    public function allow(int $roleId, string $resource, string $action): void
    {
        $exists = $this->exists(['role_id' => $roleId, 'resource' => $resource, 'action' => $action]);
        if (!$exists) {
            $this->saveOrFail($this->newEntity(['role_id' => $roleId, 'resource' => $resource, 'action' => $action]));
        }
        PermissionChecker::reset();
    }

    /**
     * Take an allowance back.
     *
     * @param int $roleId Role
     * @param string $resource `[Plugin.][Prefix/]Controller`
     * @param string $action Action or '*'
     * @return void
     */
    public function deny(int $roleId, string $resource, string $action): void
    {
        $this->deleteAll(['role_id' => $roleId, 'resource' => $resource, 'action' => $action]);
        PermissionChecker::reset();
    }

    /**
     * After any change, cached grants are stale.
     *
     * @return void
     */
    public function afterSave(): void
    {
        PermissionChecker::reset();
    }

    /**
     * @return void
     */
    public function afterDelete(): void
    {
        PermissionChecker::reset();
    }
}
