<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\TestSuite\TestCase;

class CreateAdminCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    protected array $fixtures = ['plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers', 'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.Log'];

    public function testCreatesASuperUser(): void
    {
        $this->exec('crowd create-admin --email boss@example.com --name Boss --password secret123');

        $this->assertExitSuccess();
        $user = $this->getTableLocator()->get('Crowd.Users')->find()->contain(['Roles'])->firstOrFail();
        $this->assertSame('boss@example.com', $user->email);
        $this->assertSame('active', $user->status);
        $this->assertTrue($user->isSuper());
    }

    public function testAsksForMissingValues(): void
    {
        $this->exec('crowd create-admin', ['boss@example.com', 'secret123']);

        $this->assertExitSuccess();
        $this->assertSame(1, $this->getTableLocator()->get('Crowd.Users')->find()->count());
    }

    public function testShowsValidationErrors(): void
    {
        $this->exec('crowd create-admin --email boss@example.com --password short');

        $this->assertExitError();
        $this->assertErrorContains('password');
    }
}
