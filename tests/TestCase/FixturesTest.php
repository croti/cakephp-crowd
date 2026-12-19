<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase;

use Cake\TestSuite\Fixture\TestFixture;
use Cake\TestSuite\TestCase;
use Crowd\Test\Fixture\AccessFixture;
use Crowd\Test\Fixture\LogFixture;
use Crowd\Test\Fixture\PermissionsFixture;
use Crowd\Test\Fixture\ProfilesFixture;
use Crowd\Test\Fixture\RolesFixture;
use Crowd\Test\Fixture\RolesUsersFixture;
use Crowd\Test\Fixture\TokensFixture;
use Crowd\Test\Fixture\TrustedDevicesFixture;
use Crowd\Test\Fixture\UsersFixture;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Apps use the fixtures of Crowd in their own tests. A CakePHP 5 app
 * turns off fallback table classes when it boots, so every fixture must
 * find a real table class of the plugin.
 */
class FixturesTest extends TestCase
{
    /**
     * @return array<string, array{0: class-string<\Cake\TestSuite\Fixture\TestFixture>, 1: string}>
     */
    public static function fixtures(): array
    {
        return [
            'Access' => [AccessFixture::class, 'crowd_access'],
            'Log' => [LogFixture::class, 'crowd_log'],
            'Permissions' => [PermissionsFixture::class, 'crowd_permissions'],
            'Profiles' => [ProfilesFixture::class, 'crowd_profiles'],
            'Roles' => [RolesFixture::class, 'crowd_roles'],
            'RolesUsers' => [RolesUsersFixture::class, 'crowd_roles_users'],
            'Tokens' => [TokensFixture::class, 'crowd_tokens'],
            'TrustedDevices' => [TrustedDevicesFixture::class, 'crowd_trusted_devices'],
            'Users' => [UsersFixture::class, 'crowd_users'],
        ];
    }

    /**
     * @param class-string<\Cake\TestSuite\Fixture\TestFixture> $class Fixture class
     * @param string $table Table name
     * @return void
     */
    #[DataProvider('fixtures')]
    public function testLoadsWithoutFallbackTableClasses(string $class, string $table): void
    {
        $this->getTableLocator()->allowFallbackClass(false);
        try {
            $fixture = new $class();
        } finally {
            $this->getTableLocator()->allowFallbackClass(true);
        }

        $this->assertInstanceOf(TestFixture::class, $fixture);
        $this->assertSame($table, $fixture->sourceName());
    }
}
