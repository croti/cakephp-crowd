<?php
declare(strict_types=1);

namespace Crowd\Model\Entity;

use Cake\ORM\Entity;

/**
 * A one-time token. The plain token goes out by e-mail; only its hash is
 * stored.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property string $token_hash
 * @property \Cake\I18n\DateTime $expires
 * @property \Cake\I18n\DateTime|null $used
 * @property \Cake\I18n\DateTime|null $created
 * @property \Crowd\Model\Entity\User $user
 */
class Token extends Entity
{
    public const INVITATION = 'invitation';
    public const PASSWORD_RESET = 'password_reset';
    public const CONFIRM_EMAIL = 'confirm_email';

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [];
}
