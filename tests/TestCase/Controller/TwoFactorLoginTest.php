<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Cake\TestSuite\TestEmailTransport;
use Crowd\Controller\AccountController;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use Crowd\TwoFactor\Totp;
use Crowd\TwoFactor\TwoFactor;

/**
 * Signing in with the second factor: code from the app, recovery code, code
 * by e-mail, trusted browsers, "stay signed in".
 */
class TwoFactorLoginTest extends TestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    protected array $fixtures = [
        'plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers', 'plugin.Crowd.Tokens',
        'plugin.Crowd.Permissions', 'plugin.Crowd.Log', 'plugin.Crowd.TrustedDevices',
    ];

    protected UsersTable $Users;

    protected User $user;

    protected string $secret;

    /**
     * @var list<string>
     */
    protected array $codes;

    public function setUp(): void
    {
        parent::setUp();
        $this->disableErrorHandlerMiddleware();
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->getTableLocator()->get('Crowd.Users');
        $this->Users = $users;
        $this->user = $this->Users->saveOrFail($this->Users->newEntity([
            'email' => 'ann@example.com',
            'username' => 'ann',
            'password' => 'secret123',
        ]));
        $this->secret = Totp::newSecret();
        $this->codes = (new TwoFactor())->enable($this->user, $this->secret);
    }

    public function tearDown(): void
    {
        CrowdPlugin::loadConfig();
        parent::tearDown();
    }

    /**
     * The next request carries on with the session of the last one.
     *
     * @return void
     */
    protected function carrySession(): void
    {
        // $_SESSION, like the session assertions: Session::read() would start
        // the closed CLI session afresh and empty it.
        $this->_session = $_SESSION ?? [];
    }

    /**
     * Password step; the next request carries its session.
     *
     * @param array<string, mixed> $extra More form fields
     * @return void
     */
    protected function password(array $extra = []): void
    {
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123'] + $extra);
        $this->carrySession();
    }

    protected function appCode(int $offset = 0): string
    {
        return Totp::code($this->secret, Totp::step() + $offset);
    }

    public function testThePasswordAloneDoesNotSignIn(): void
    {
        $this->post('/login?redirect=%2Fsecret', ['identity' => 'ann', 'password' => 'secret123']);

        $this->assertRedirect('/login/verify');
        $this->assertSessionNotHasKey('Auth');
        $this->assertSession($this->user->id, AccountController::PENDING . '.id');
        $this->assertNull($this->Users->get($this->user->id)->last_login);

        // Still a guest.
        $this->carrySession();
        $this->get('/secret');
        $this->assertRedirectContains('/login');
    }

    public function testTheSecondStepPage(): void
    {
        $this->password();
        $this->get('/login/verify');

        $this->assertResponseOk();
        $this->assertResponseContains('name="crowd_code"');
        $this->assertResponseContains('autocomplete="one-time-code"');
        $this->assertResponseContains('action="/login"');
        $this->assertResponseContains('name="trust"');
        $this->assertResponseContains('/login/code');
        $this->assertResponseNotContains('name="remember_me"');
    }

    public function testCodeFromTheApp(): void
    {
        $this->post('/login?redirect=%2Fsecret', ['identity' => 'ann', 'password' => 'secret123']);
        $this->carrySession();
        $this->post('/login', ['crowd_code' => $this->appCode()]);

        $this->assertRedirect('/secret');
        $this->assertSession($this->user->id, 'Auth');
        $this->assertSessionNotHasKey(AccountController::PENDING);
        $this->assertNotNull($this->Users->get($this->user->id)->last_login);
        /** @var \Crowd\Model\Entity\LogEntry $log */
        $log = $this->getTableLocator()->get('Crowd.Log')->find()->where(['event' => LogEntry::LOGIN])->firstOrFail();
        $this->assertSame(['second_factor' => 'app'], $log->detailList());
    }

    public function testWrongCode(): void
    {
        $this->password();
        $this->post('/login', ['crowd_code' => $this->appCode() === '000000' ? '111111' : '000000']);

        $this->assertRedirect('/login/verify');
        $this->assertSessionNotHasKey('Auth');
        $this->assertFlashMessage('The code is not correct.');
        $this->assertSession(1, AccountController::PENDING . '.tries');
        $this->assertSame(1, $this->getTableLocator()->get('Crowd.Log')->find()->where(['event' => LogEntry::TWO_FACTOR_FAILED])->count());
    }

    public function testTooManyWrongCodes(): void
    {
        $this->password();
        for ($i = 0; $i < AccountController::PENDING_TRIES; $i++) {
            $this->post('/login', ['crowd_code' => 'nope-nope']);
            $this->carrySession();
        }

        $this->assertRedirect('/login');
        $this->assertFlashMessage('Too many wrong codes. Please sign in again.');
        $this->assertSessionNotHasKey(AccountController::PENDING);
        // Five in a row reach the lockout.
        $this->assertNotNull($this->Users->get($this->user->id)->locked_until);
        $this->assertSame(1, $this->getTableLocator()->get('Crowd.Log')->find()->where(['event' => LogEntry::USER_LOCKED])->count());

        // The right code is too late now.
        $this->post('/login', ['crowd_code' => $this->appCode()]);
        $this->assertSessionNotHasKey('Auth');
    }

    public function testACodeNextToThePasswordDoesNotSkipTheSecondFactor(): void
    {
        $this->post('/login?redirect=%2Fsecret', [
            'identity' => 'ann', 'password' => 'secret123', 'crowd_code' => '123456', 'remember_me' => '1',
        ]);

        $this->assertRedirect('/login/verify');
        $this->assertSessionNotHasKey('Auth');
        $this->assertSession($this->user->id, AccountController::PENDING . '.id');
        $header = $this->_response->getHeaderLine('Set-Cookie');
        if (str_contains($header, 'CrowdRemember=')) {
            $this->assertMatchesRegularExpression('/CrowdRemember=[^;]*; expires=Thu, 01-Jan-1970/', $header);
        }
        $this->assertNull($this->Users->get($this->user->id)->last_login);

        $this->carrySession();
        $this->get('/secret');
        $this->assertRedirectContains('/login');
    }

    public function testAWrongPasswordNextToACodeIsCounted(): void
    {
        $this->post('/login', ['identity' => 'ann', 'password' => 'wrong-one', 'crowd_code' => '123456']);

        $this->assertResponseOk();
        $this->assertSessionNotHasKey('Auth');
        $this->assertSame(1, $this->Users->get($this->user->id)->failed_logins);
        $this->assertSame(1, $this->getTableLocator()->get('Crowd.Log')->find()->where(['event' => LogEntry::LOGIN_FAILED])->count());
    }

    public function testANewPasswordStepGivesNoFreshTries(): void
    {
        $wrong = $this->appCode() === '000000' ? '111111' : '000000';
        for ($round = 0; $round < 2; $round++) {
            $this->_session = [];
            $this->password();
            for ($i = 0; $i < 3; $i++) {
                if ($this->Users->get($this->user->id)->locked_until !== null) {
                    break;
                }
                $this->post('/login', ['crowd_code' => $wrong]);
                $this->carrySession();
            }
        }

        // 3 + 2 wrong codes: locked, also against the right password and code.
        $this->assertNotNull($this->Users->get($this->user->id)->locked_until);
        $this->_session = [];
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123']);
        $this->assertNoRedirect();
        $this->assertSessionNotHasKey(AccountController::PENDING);
    }

    public function testGuessingCodesStaysBoundedWithoutLockout(): void
    {
        Configure::write('Crowd.lockout.attempts', 0);
        $wrong = $this->appCode() === '000000' ? '111111' : '000000';
        for ($round = 0; $round < 3; $round++) {
            $this->_session = [];
            $this->password();
            for ($i = 0; $i < 4; $i++) {
                if ($this->Users->get($this->user->id)->locked_until !== null) {
                    break;
                }
                $this->post('/login', ['crowd_code' => $wrong]);
                $this->carrySession();
            }
        }

        $this->assertNotNull($this->Users->get($this->user->id)->locked_until);
        // Wrong passwords alone still lock nobody.
        $this->Users->unlock($this->user);
        for ($i = 0; $i < 12; $i++) {
            $this->post('/login', ['identity' => 'ann', 'password' => 'wrong-one']);
        }
        $this->assertNull($this->Users->get($this->user->id)->locked_until);
    }

    public function testRecoveryCode(): void
    {
        $this->password();
        $this->post('/login', ['crowd_code' => $this->codes[0]]);

        $this->assertSession($this->user->id, 'Auth');
        $this->assertFlashMessage('You used a recovery code. 9 codes are left; you can make new ones in your profile.');

        // Not twice.
        $this->_session = [];
        $this->password();
        $this->post('/login', ['crowd_code' => $this->codes[0]]);
        $this->assertSessionNotHasKey('Auth');
    }

    public function testCodeByEmail(): void
    {
        $this->password();
        $this->post('/login/code');

        $this->assertRedirect('/login/verify');
        $this->assertMailCount(1);
        $this->assertMailSentTo('ann@example.com');
        $this->assertMailSubjectContains('Your sign-in code');
        $messages = TestEmailTransport::getMessages();
        preg_match('/\b(\d{6})\b/', $messages[0]->getBodyText(), $match);
        $this->assertNotEmpty($match);

        $this->carrySession();
        $this->get('/login/verify');
        $this->assertResponseContains('Enter the code from the e-mail');

        $this->post('/login', ['crowd_code' => $match[1]]);
        $this->assertSession($this->user->id, 'Auth');
    }

    public function testOnlyThreeMails(): void
    {
        $this->password();
        for ($i = 0; $i < AccountController::PENDING_MAILS + 1; $i++) {
            $this->post('/login/code');
            $this->carrySession();
        }

        $this->assertMailCount(AccountController::PENDING_MAILS);
        $this->assertFlashMessage('No more codes by e-mail for this sign-in. Please start again.');
    }

    public function testNoMailWhenSwitchedOff(): void
    {
        Configure::write('Crowd.twoFactor.mail', false);
        $this->password();
        $this->get('/login/verify');
        $this->assertResponseNotContains('/login/code');

        $this->expectException(NotFoundException::class);
        $this->post('/login/code');
    }

    public function testWithoutPendingSignIn(): void
    {
        $this->get('/login/verify');
        $this->assertRedirect('/login');

        $this->post('/login', ['crowd_code' => $this->appCode()]);
        $this->assertRedirect('/login');
        $this->assertSessionNotHasKey('Auth');
    }

    public function testPendingSignInRunsOut(): void
    {
        $this->password();
        $this->_session[AccountController::PENDING]['at'] = time() - AccountController::PENDING_MINUTES * 60 - 1;
        $this->post('/login', ['crowd_code' => $this->appCode()]);

        $this->assertRedirect('/login');
        $this->assertSessionNotHasKey('Auth');
    }

    public function testBlockedMeanwhile(): void
    {
        $this->password();
        $this->Users->updateAll(['status' => User::STATUS_BLOCKED], ['id' => $this->user->id]);
        $this->post('/login', ['crowd_code' => $this->appCode()]);

        $this->assertSessionNotHasKey('Auth');
    }

    public function testTrustedCookieIsSecureBehindAProxy(): void
    {
        $this->configRequest(['headers' => ['X-Forwarded-Proto' => 'https']]);
        $this->password();
        $this->configRequest(['headers' => ['X-Forwarded-Proto' => 'https']]);
        $this->post('/login', ['crowd_code' => $this->appCode(), 'trust' => '1']);

        $this->assertTrue($this->_response->getCookie('CrowdTrusted')['secure'] ?? null);
    }

    public function testTrustThisBrowser(): void
    {
        $this->password();
        $this->post('/login', ['crowd_code' => $this->appCode(), 'trust' => '1']);

        $cookie = $this->_response->getCookie('CrowdTrusted');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie['httponly']);
        $this->assertSame('Lax', $cookie['samesite']);
        $this->assertFalse($cookie['secure']);
        $this->assertGreaterThan(time() + 29 * 86400, $cookie['expires']);

        // Next time the password is enough.
        $this->_session = [];
        $this->cookie('CrowdTrusted', (string)$cookie['value']);
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123']);
        $this->assertRedirect('/');
        $this->assertSession($this->user->id, 'Auth');
    }

    public function testNoTrustWithoutTheBox(): void
    {
        $this->password();
        $this->post('/login', ['crowd_code' => $this->appCode()]);

        $this->assertNull($this->_response->getCookie('CrowdTrusted'));
        $this->assertSame(0, $this->getTableLocator()->get('Crowd.TrustedDevices')->find()->count());
    }

    public function testStaySignedInAfterTheCode(): void
    {
        $this->password(['remember_me' => '1']);
        // The password step sets no cookie; it only removes one (undoing the sign-in).
        $header = $this->_response->getHeaderLine('Set-Cookie');
        if (str_contains($header, 'CrowdRemember=')) {
            $this->assertMatchesRegularExpression('/CrowdRemember=[^;]*; expires=Thu, 01-Jan-1970/', $header);
        }

        $this->get('/login/verify');
        $this->assertResponseContains('name="remember_me"');

        $this->post('/login', ['crowd_code' => $this->appCode(), 'remember_me' => '1']);
        $this->assertSession($this->user->id, 'Auth');
        $this->assertHeaderContains('Set-Cookie', 'CrowdRemember=Q2FrZQ');
    }

    public function testWithoutSecondFactorNothingChanges(): void
    {
        (new TwoFactor())->disable($this->user);
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123']);

        $this->assertRedirect('/');
        $this->assertSession($this->user->id, 'Auth');
    }

    public function testSwitchedOffForTheApp(): void
    {
        Configure::write('Crowd.twoFactor.enabled', false);
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123']);

        $this->assertSession($this->user->id, 'Auth');
    }

    public function testSignedInAlreadyGoesOn(): void
    {
        $this->session(['Auth' => $this->user->id]);
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123']);

        $this->assertRedirect('/');
        $this->assertSession($this->user->id, 'Auth');
    }
}
