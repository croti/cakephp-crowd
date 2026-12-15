<?php
declare(strict_types=1);

namespace Crowd\Model\Entity;

use Cake\ORM\Entity;

/**
 * One cell of the permission matrix: the role may open the action.
 *
 * @property int $id
 * @property int $role_id
 * @property string $resource
 * @property string $action
 * @property \Cake\I18n\DateTime|null $created
 */
class Permission extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'role_id' => true,
        'resource' => true,
        'action' => true,
    ];
}
