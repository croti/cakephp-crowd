<?php
declare(strict_types=1);

namespace Crowd\Auth;

use ArrayAccess;
use Authentication\Identifier\PasswordIdentifier as BasePasswordIdentifier;

/**
 * Like `Authentication.Password`, but as slow for unknown, locked and
 * unconfirmed accounts as for a real one: without an account the password
 * is hashed once, which costs what checking it would. The answer time tells
 * nobody which accounts exist.
 */
class PasswordIdentifier extends BasePasswordIdentifier
{
    /**
     * @param \ArrayAccess<string, mixed>|array<string, mixed>|null $identity The identity or null
     * @param string|null $password The password
     * @return bool
     */
    protected function _checkPassword(ArrayAccess|array|null $identity, ?string $password): bool
    {
        if ($identity === null) {
            $this->getPasswordHasher()->hash((string)$password);

            return false;
        }

        return parent::_checkPassword($identity, $password);
    }
}
