<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Auth;

use Cake\TestSuite\TestCase;
use Crowd\Auth\PasswordIdentifier;

/**
 * Without an account the password is hashed anyway: the answer takes as
 * long as for a real account.
 */
class PasswordIdentifierTest extends TestCase
{
    protected array $fixtures = ['plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers'];

    public function testUnknownAccountsCostAsMuch(): void
    {
        $users = $this->getTableLocator()->get('Crowd.Users');
        $users->saveOrFail($users->newEntity(['email' => 'ann@example.com', 'password' => 'secret123']));
        $identifier = new PasswordIdentifier([
            'fields' => ['username' => ['email'], 'password' => 'password'],
            'resolver' => ['className' => 'Authentication.Orm', 'userModel' => 'Crowd.Users'],
            'passwordHasher' => CountingHasher::class,
        ]);
        CountingHasher::$hashed = CountingHasher::$checked = 0;

        $this->assertNull($identifier->identify(['username' => 'nobody@example.com', 'password' => 'secret123']));
        $this->assertSame(1, CountingHasher::$hashed);
        $this->assertSame(0, CountingHasher::$checked);

        $this->assertNull($identifier->identify(['username' => 'ann@example.com', 'password' => 'wrong-one']));
        $this->assertNotNull($identifier->identify(['username' => 'ann@example.com', 'password' => 'secret123']));
        $this->assertSame(1, CountingHasher::$hashed);
        $this->assertSame(2, CountingHasher::$checked);
    }
}
