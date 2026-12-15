<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Configure;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\TestCase;
use Crowd\CrowdPlugin;

class InviteCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;
    use EmailTrait;

    protected array $fixtures = ['plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers', 'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.Log'];

    public function tearDown(): void
    {
        CrowdPlugin::loadConfig();
        parent::tearDown();
    }

    public function testInvites(): void
    {
        $roles = $this->getTableLocator()->get('Crowd.Roles');
        $roles->saveOrFail($roles->newEntity(['alias' => 'editor', 'name' => 'Editor']));

        $this->exec('crowd invite ann@example.com --name Ann --role editor');

        $this->assertExitSuccess();
        $this->assertMailSentTo('ann@example.com');
        $this->assertMailContains('http://localhost/invitation/');
        $this->assertMailContainsHtml('Accept invitation');
        $user = $this->getTableLocator()->get('Crowd.Users')->find()->contain(['Roles'])->firstOrFail();
        $this->assertSame('pending', $user->status);
        $this->assertNull($user->password);
        $this->assertSame('editor', $user->roles[0]->alias);
    }

    public function testUnknownRole(): void
    {
        $this->exec('crowd invite ann@example.com --role nope');

        $this->assertExitError();
        $this->assertErrorContains('Unknown role: nope');
        $this->assertNoMailSent();
    }

    public function testOffInOpenMode(): void
    {
        Configure::write('Crowd.registration.mode', 'open');
        $this->exec('crowd invite ann@example.com');

        $this->assertExitError();
        $this->assertNoMailSent();
    }

    public function testInvalidAddress(): void
    {
        $this->exec('crowd invite not-an-address');

        $this->assertExitError();
        $this->assertErrorContains('email');
    }
}
