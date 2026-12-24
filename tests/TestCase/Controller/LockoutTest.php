<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Crowd\Model\Entity\Token;
use Crowd\Test\TestCase\Controller\Manage\ManageTestCase;

/**
 * Lockout after failed sign-ins.
 */
class LockoutTest extends ManageTestCase
{
    protected function failTimes(int $times, string $identity = 'ann@example.com'): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->post('/login', ['identity' => $identity, 'password' => 'wrong-one']);
        }
    }

    public function testLockedAfterTheAttempts(): void
    {
        $ann = $this->user('ann@example.com', [], 'Ann');
        $this->failTimes(4);
        $this->assertFalse($this->reload($ann)->isLocked());
        $this->assertSame(4, $this->reload($ann)->failed_logins);

        $this->failTimes(1);
        $this->assertTrue($this->reload($ann)->isLocked());

        // Even the right password does not help now, and the answer is the same.
        $this->post('/login', ['identity' => 'ann@example.com', 'password' => 'secret123']);
        $this->assertNoRedirect();
        $this->assertSession(null, 'Auth');
        $this->assertResponseContains('The e-mail address, user name or password is not correct.');
        $this->assertContains('user_locked:ann@example.com', $this->events());
    }

    public function testTheCountIsKeptInTheDatabase(): void
    {
        $ann = $this->user('ann@example.com', [], 'Ann');
        // Others counted meanwhile (requests at the same time): the next
        // attempt reads the database, not a copy, and locks once.
        $this->Users->updateAll(['failed_logins' => 7], ['id' => $ann->id]);

        $this->assertNotNull($this->Users->recordFailure('ann@example.com'));
        $this->assertTrue($this->reload($ann)->isLocked());
        $this->assertSame(0, $this->reload($ann)->failed_logins);
        $this->assertNull($this->Users->recordFailure('ann@example.com'), 'Locked already');
    }

    public function testUserNameCountsToo(): void
    {
        $ann = $this->user('ann@example.com');
        $ann->username = 'ann';
        $this->Users->saveOrFail($ann);
        $this->failTimes(5, 'ann');

        $this->assertTrue($this->reload($ann)->isLocked());
    }

    public function testTheLockEnds(): void
    {
        $ann = $this->user('ann@example.com');
        $this->Users->updateAll(['locked_until' => new DateTime('-1 minute')], ['id' => $ann->id]);
        $this->post('/login', ['identity' => 'ann@example.com', 'password' => 'secret123']);

        $this->assertRedirect('/');
        $this->assertNull($this->reload($ann)->locked_until);
    }

    public function testSuccessResetsTheCount(): void
    {
        $ann = $this->user('ann@example.com');
        $this->failTimes(3);
        $this->post('/login', ['identity' => 'ann@example.com', 'password' => 'secret123']);

        $this->assertSame(0, $this->reload($ann)->failed_logins);
    }

    public function testCanBeSwitchedOff(): void
    {
        Configure::write('Crowd.lockout.attempts', 0);
        $ann = $this->user('ann@example.com');
        $this->failTimes(6);

        $this->assertFalse($this->reload($ann)->isLocked());
    }

    public function testPasswordResetUnlocks(): void
    {
        $ann = $this->user('ann@example.com');
        $this->failTimes(5);
        /** @var \Crowd\Model\Table\TokensTable $tokens */
        $tokens = $this->getTableLocator()->get('Crowd.Tokens');
        $token = $tokens->issue($this->reload($ann), Token::PASSWORD_RESET);

        $this->post('/password/reset/' . $token, ['password' => 'brand-new-pw', 'password_confirm' => 'brand-new-pw']);

        $this->assertRedirect('/login');
        $this->assertFalse($this->reload($ann)->isLocked());
    }

    public function testManagementUnlocks(): void
    {
        $ann = $this->user('ann@example.com');
        $this->failTimes(5);
        $this->signIn($this->admin);

        $this->get('/admin/crowd');
        $this->assertResponseContains('Locked');
        $this->get('/admin/crowd/users/edit/' . $ann->id);
        $this->assertResponseContains('Locked until');

        $this->post('/admin/crowd/users/unlock/' . $ann->id);
        $this->assertFalse($this->reload($ann)->isLocked());
        $this->assertContains('user_unlocked:ann@example.com', $this->events());
    }

    public function testSessionsOfLockedUsersGoOn(): void
    {
        $ann = $this->user('ann@example.com');
        $this->Users->updateAll(['locked_until' => new DateTime('+1 hour')], ['id' => $ann->id]);
        $this->signIn($ann);
        $this->get('/profile');

        $this->assertResponseOk();
    }
}
