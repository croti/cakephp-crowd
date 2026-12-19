<?php
declare(strict_types=1);

namespace Crowd\Model\Entity;

use Cake\ORM\Entity;

/**
 * A browser the user trusts for a while: there the second factor is not
 * asked. The cookie holds the plain token; only its hash is stored.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property string $label Browser and system, from the user agent
 * @property \Cake\I18n\DateTime|null $last_used
 * @property \Cake\I18n\DateTime $expires
 * @property \Cake\I18n\DateTime|null $created
 */
class TrustedDevice extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [];

    /**
     * @var array<string>
     */
    protected array $_hidden = ['token_hash'];
}
