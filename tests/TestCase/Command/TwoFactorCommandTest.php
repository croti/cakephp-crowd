<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use Crowd\TwoFactor\Totp;
use Crowd\TwoFactor\TwoFactor;

/**
 * bin/cake crowd two-factor status|reset
 */
class TwoFactorCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    protected array $fixtures = ['plugin.Crowd.Users', 'plugin.Crowd.Log', 'plugin.Crowd.TrustedDevices'];

    protected UsersTable $Users;

    protected User $user;

    public function setUp(): void
    {
        parent::setUp();
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->getTableLocator()->get('Crowd.Users');
        $this->Users = $users;
        $this->user = $this->Users->saveOrFail($this->Users->newEntity([
            'email' => 'ann@example.com', 'username' => 'ann', 'password' => 'secret123',
        ]));
    }

    public function testStatus(): void
    {
        $this->exec('crowd two-factor status ann@example.com');
        $this->assertExitSuccess();
        $this->assertOutputContains('two-factor sign-in is off');

        (new TwoFactor())->enable($this->user, Totp::newSecret());
        $this->exec('crowd two-factor status ann');
        $this->assertOutputContains('10 recovery codes left, 0 trusted browsers');
    }

    public function testReset(): void
    {
        (new TwoFactor())->enable($this->user, Totp::newSecret());

        $this->exec('crowd two-factor reset ann@example.com', ['n']);
        $this->assertOutputContains('Nothing changed.');
        $this->assertTrue($this->Users->get($this->user->id)->hasTwoFactor());

        $this->exec('crowd two-factor reset ann@example.com --yes');
        $this->assertExitSuccess();
        $this->assertOutputContains('is off');
        $this->assertFalse($this->Users->get($this->user->id)->hasTwoFactor());
        $this->assertSame(1, $this->getTableLocator()->get('Crowd.Log')->find()->where(['event' => LogEntry::TWO_FACTOR_RESET])->count());
    }

    public function testUnknownUser(): void
    {
        $this->exec('crowd two-factor reset nobody@example.com --yes');
        $this->assertExitError();
        $this->assertErrorContains('No user nobody@example.com.');
    }
}
