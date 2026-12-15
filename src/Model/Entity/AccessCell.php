<?php
declare(strict_types=1);

namespace Crowd\Model\Entity;

use Cake\ORM\Entity;

/**
 * One cell of the guests or signed-in column of the permission matrix.
 *
 * @property int $id
 * @property string $audience guests | users
 * @property string $resource
 * @property string $action
 * @property bool $allowed
 * @property \Cake\I18n\DateTime|null $created
 */
class AccessCell extends Entity
{
    /**
     * Visitors who are not signed in.
     */
    public const GUESTS = 'guests';

    /**
     * Everybody signed in, whatever their roles.
     */
    public const USERS = 'users';

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'audience' => true,
        'resource' => true,
        'action' => true,
        'allowed' => true,
    ];
}
