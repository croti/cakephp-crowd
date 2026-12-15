<?php
declare(strict_types=1);

namespace Crowd\Model\Entity;

use Cake\ORM\Entity;

/**
 * A role, e.g. "Editor". A super role may do everything.
 *
 * @property int $id
 * @property string $alias
 * @property string $name
 * @property string|null $description
 * @property bool $is_super
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 */
class Role extends Entity
{
    public const SUPER = 'superadmin';

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'alias' => true,
        'name' => true,
        'description' => true,
    ];
}
