<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Auth;

use Authentication\PasswordHasher\DefaultPasswordHasher;

/**
 * Counts what the hasher does.
 */
class CountingHasher extends DefaultPasswordHasher
{
    public static int $hashed = 0;

    public static int $checked = 0;

    public function hash(string $password): string
    {
        static::$hashed++;

        return parent::hash($password);
    }

    public function check(string $password, string $hashedPassword): bool
    {
        static::$checked++;

        return parent::check($password, $hashedPassword);
    }
}
