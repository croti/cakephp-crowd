<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller;

use Crowd\Auth\CrowdAuthenticationProvider;
use Crowd\Auth\SessionAuthenticator;
use Crowd\Test\TestCase\Controller\Manage\ManageTestCase;

/**
 * A new password ends the sessions on other devices; the session that set
 * it goes on.
 */
class SessionStampTest extends ManageTestCase
{
    /**
     * The next request carries on with the session of the last one.
     *
     * @return void
     */
    protected function carrySession(): void
    {
        $this->_session = $_SESSION ?? [];
    }

    /**
     * Signed in, with the stamp the first page gives an older session.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return array<string, mixed> The session
     */
    protected function signedIn($user): array
    {
        $this->signIn($user);
        $this->get('/profile');
        $this->assertResponseOk();
        $this->assertSession(SessionAuthenticator::stamp($this->Users->get($user->id)), SessionAuthenticator::STAMP_KEY);
        $this->carrySession();

        return $this->_session;
    }

    public function testANewPasswordInTheProfileSignsOutOtherDevices(): void
    {
        $ann = $this->user('ann@example.com', [], 'Ann');
        $other = $this->signedIn($ann);

        $this->post('/profile/password', [
            'current_password' => 'secret123', 'password' => 'brandnew12', 'password_confirm' => 'brandnew12',
        ]);
        $this->assertRedirect('/profile');
        $this->carrySession();

        // This session goes on.
        $this->get('/profile');
        $this->assertResponseOk();

        // The other device is signed out.
        $this->_session = $other;
        $this->get('/profile');
        $this->assertRedirectContains('/login');
        $this->assertSession(null, 'Auth');
    }

    public function testAPasswordSetElsewhereSignsOut(): void
    {
        $ann = $this->user('ann@example.com', [], 'Ann');
        $this->signedIn($ann);

        // A reset, or a manager setting a new one.
        $user = $this->Users->get($ann->id);
        $user->password = 'brandnew12';
        $this->Users->saveOrFail($user);

        $this->get('/profile');
        $this->assertRedirectContains('/login');
    }

    public function testOtherChangesKeepTheSession(): void
    {
        $ann = $this->user('ann@example.com', [], 'Ann');
        $this->signedIn($ann);
        $this->Users->updateAll(['name' => 'Ann Smith'], ['id' => $ann->id]);

        $this->get('/profile');
        $this->assertResponseOk();
    }

    public function testAFreshSignInGetsTheStamp(): void
    {
        $this->user('ann@example.com', [], 'Ann');
        $this->enableCsrfToken();
        $this->post('/login', ['identity' => 'ann@example.com', 'password' => 'secret123']);
        $this->assertRedirect();
        $ann = $this->Users->find()->where(['email' => 'ann@example.com'])->firstOrFail();
        $this->assertSession(SessionAuthenticator::stamp($ann), SessionAuthenticator::STAMP_KEY);
    }

    public function testOwnNewPasswordInTheManagementPagesKeepsTheSession(): void
    {
        $other = $this->signedIn($this->admin);

        $this->post('/admin/crowd/users/edit/' . $this->admin->id, [
            'email' => 'admin@example.com',
            'password' => 'brandnew12',
            'roles' => ['_ids' => [$this->super->id]],
        ]);
        $this->assertRedirect('/admin/crowd/users/edit/' . $this->admin->id);
        $this->carrySession();

        $this->get('/admin/crowd');
        $this->assertResponseOk();

        $this->_session = $other;
        $this->get('/admin/crowd');
        $this->assertRedirectContains('/login');
    }

    public function testImpersonationAndBack(): void
    {
        $ann = $this->user('ann@example.com', [$this->editor], 'Ann');
        $this->signedIn($this->admin);

        $this->post('/admin/crowd/users/impersonate/' . $ann->id);
        $this->assertSession($ann->id, 'Auth');
        $this->carrySession();
        $this->get('/profile');
        $this->assertResponseContains('You are signed in as Ann.');
        $this->carrySession();

        $this->post('/impersonation/stop');
        $this->assertSession($this->admin->id, 'Auth');
        $this->assertSession(null, CrowdAuthenticationProvider::IMPERSONATOR_KEY);
        $this->carrySession();
        $this->get('/admin/crowd');
        $this->assertResponseOk();
    }

    public function testSignOutRemovesTheStamp(): void
    {
        $this->signedIn($this->admin);
        $this->post('/logout');

        $this->assertSession(null, SessionAuthenticator::STAMP_KEY);
    }
}
