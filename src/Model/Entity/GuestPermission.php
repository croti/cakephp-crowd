<?php
declare(strict_types=1);

namespace Crowd\Model\Entity;

use Cake\ORM\Entity;

/**
 * One cell of the guests column: guests may (or may not) open the action.
 *
 * @property int $id
 * @property string $resource
 * @property string $action
 * @property bool $allowed
 * @property \Cake\I18n\DateTime|null $created
 */
class GuestPermission extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'resource' => true,
        'action' => true,
        'allowed' => true,
    ];
}
