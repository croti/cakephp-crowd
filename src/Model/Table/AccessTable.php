<?php
declare(strict_types=1);

namespace Crowd\Model\Table;

use Cake\ORM\Table;
use Crowd\Model\Entity\AccessCell;
use Crowd\Permission\PermissionChecker;

/**
 * The guests and signed-in columns of the permission matrix, stored per
 * controller while they differ from their defaults.
 */
class AccessTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crowd_access');
        $this->setEntityClass(AccessCell::class);
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
    }

    /**
     * Stored cells: audience => resource => action => allowed.
     *
     * @return array<string, array<string, array<string, bool>>>
     */
    public function cells(): array
    {
        $cells = [];
        $rows = $this->find()->select(['audience', 'resource', 'action', 'allowed'])->disableHydration()->all();
        foreach ($rows as $row) {
            $cells[(string)$row['audience']][(string)$row['resource']][(string)$row['action']] = (bool)$row['allowed'];
        }

        return $cells;
    }

    /**
     * Replace the cells of one controller in one column; null goes back to
     * its defaults.
     *
     * @param string $audience `AccessCell::GUESTS` or `AccessCell::USERS`
     * @param string $resource `[Plugin.][Prefix/]Controller`
     * @param array<string, bool>|null $cells action (or '*') => allowed
     * @return void
     */
    public function store(string $audience, string $resource, ?array $cells): void
    {
        $this->getConnection()->transactional(function () use ($audience, $resource, $cells): void {
            $this->deleteAll(['audience' => $audience, 'resource' => $resource]);
            foreach ($cells ?? [] as $action => $allowed) {
                $this->saveOrFail($this->newEntity([
                    'audience' => $audience,
                    'resource' => $resource,
                    'action' => (string)$action,
                    'allowed' => $allowed,
                ]));
            }
        });
        PermissionChecker::reset();
    }
}
