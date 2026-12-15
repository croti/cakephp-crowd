<?php
declare(strict_types=1);

namespace Crowd\Model\Table;

use Cake\ORM\Table;
use Crowd\Model\Entity\GuestPermission;
use Crowd\Permission\PermissionChecker;

/**
 * The guests column of the permission matrix, stored per controller.
 */
class GuestPermissionsTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crowd_guest_permissions');
        $this->setEntityClass(GuestPermission::class);
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
    }

    /**
     * Stored cells: resource => action => allowed.
     *
     * @return array<string, array<string, bool>>
     */
    public function cells(): array
    {
        $cells = [];
        $rows = $this->find()->select(['resource', 'action', 'allowed'])->disableHydration()->all();
        foreach ($rows as $row) {
            $cells[(string)$row['resource']][(string)$row['action']] = (bool)$row['allowed'];
        }

        return $cells;
    }

    /**
     * Replace the cells of one controller; null goes back to its defaults.
     *
     * @param string $resource `[Plugin.][Prefix/]Controller`
     * @param array<string, bool>|null $cells action (or '*') => allowed
     * @return void
     */
    public function store(string $resource, ?array $cells): void
    {
        $this->getConnection()->transactional(function () use ($resource, $cells): void {
            $this->deleteAll(['resource' => $resource]);
            foreach ($cells ?? [] as $action => $allowed) {
                $this->saveOrFail($this->newEntity(
                    ['resource' => $resource, 'action' => (string)$action, 'allowed' => $allowed],
                ));
            }
        });
        PermissionChecker::reset();
    }
}
