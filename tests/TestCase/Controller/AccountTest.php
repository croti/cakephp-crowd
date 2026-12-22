<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;

/**
 * Sign-in and sign-out at /login and /logout.
 */
class AccountTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers', 'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.Log'];

    protected UsersTable $Users;

    protected User $user;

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
    }

    public function tearDown(): void
    {
        CrowdPlugin::loadConfig();
        parent::tearDown();
    }

    public function testLoginForm(): void
    {
        $this->get('/login');

        $this->assertResponseOk();
        $this->assertResponseContains('name="identity"');
        $this->assertResponseContains('name="remember_me"');
        $this->assertResponseContains('<title>Sign in</title>');
    }

    public function testLoginWithEmail(): void
    {
        $this->post('/login', ['identity' => 'ann@example.com', 'password' => 'secret123']);

        $this->assertRedirect('/');
        $this->assertSession($this->user->id, 'Auth');
        $this->assertNotNull($this->Users->get($this->user->id)->last_login);
    }

    public function testLoginWithUsername(): void
    {
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123']);

        $this->assertRedirect('/');
        $this->assertSession($this->user->id, 'Auth');
    }

    public function testWrongPassword(): void
    {
        $this->post('/login', ['identity' => 'ann', 'password' => 'wrong-one']);

        $this->assertResponseOk();
        $this->assertSessionNotHasKey('Auth');
        $this->assertFlashElement('flash/error');
    }

    public function testBlockedUserCannotSignIn(): void
    {
        $this->user->status = User::STATUS_BLOCKED;
        $this->Users->saveOrFail($this->user);

        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123']);

        $this->assertSessionNotHasKey('Auth');
    }

    public function testBlockingSignsOutAtOnce(): void
    {
        $this->session(['Auth' => $this->user->id]);
        $this->get('/secret');
        $this->assertResponseContains('SECRET for ann@example.com');

        $this->user->status = User::STATUS_BLOCKED;
        $this->Users->saveOrFail($this->user);
        $this->session(['Auth' => $this->user->id]);
        $this->get('/secret');
        $this->assertRedirectContains('/login?redirect=%2Fsecret');
    }

    public function testBackToTheBlockedPage(): void
    {
        $this->get('/secret');
        $this->assertRedirect('/login?redirect=%2Fsecret');

        $this->post('/login?redirect=%2Fsecret', ['identity' => 'ann', 'password' => 'secret123']);
        $this->assertRedirect('/secret');
    }

    public function testSignedInUsersSkipTheForm(): void
    {
        $this->session(['Auth' => $this->user->id]);
        $this->get('/login');

        $this->assertRedirect('/');
    }

    public function testStaySignedIn(): void
    {
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123', 'remember_me' => '1']);

        // Set as an encrypted header, not in the response's cookie collection.
        $this->assertHeaderContains('Set-Cookie', 'CrowdRemember=Q2FrZQ');
        $this->assertHeaderContains('Set-Cookie', 'httponly');
        $this->assertHeaderContains('Set-Cookie', 'samesite=Lax');
        // Over plain http the browser must still get it back.
        $this->assertHeaderNotContains('Set-Cookie', 'secure');
    }

    public function testStaySignedInIsSecureOverHttps(): void
    {
        $this->configRequest(['environment' => ['HTTPS' => 'on']]);
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123', 'remember_me' => '1']);

        $this->assertHeaderContains('Set-Cookie', 'CrowdRemember=Q2FrZQ');
        $this->assertHeaderContains('Set-Cookie', 'secure');
    }

    public function testStaySignedInIsSecureBehindAProxy(): void
    {
        $this->configRequest(['headers' => ['X-Forwarded-Proto' => 'https']]);
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123', 'remember_me' => '1']);

        $this->assertHeaderContains('Set-Cookie', 'CrowdRemember=Q2FrZQ');
        $this->assertHeaderContains('Set-Cookie', 'secure');
    }

    public function testTheCookieSignsInAgain(): void
    {
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123', 'remember_me' => '1']);
        preg_match('/CrowdRemember=([^;]+)/', $this->_response->getHeaderLine('Set-Cookie'), $match);

        // A new visit: no session, only the cookie.
        $this->_session = [];
        $this->cookie('CrowdRemember', urldecode($match[1]));
        $this->get('/secret');

        $this->assertResponseContains('SECRET for ann@example.com');
    }

    public function testNoCookieWithoutTheBox(): void
    {
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123']);

        $this->assertStringNotContainsString('CrowdRemember', $this->_response->getHeaderLine('Set-Cookie'));
    }

    public function testRememberSwitchedOff(): void
    {
        Configure::write('Crowd.remember.cookie', false);
        $this->get('/login');

        $this->assertResponseNotContains('remember_me');
    }

    public function testLogout(): void
    {
        $this->session(['Auth' => $this->user->id]);
        $this->post('/logout');

        $this->assertRedirect('/');
        $this->assertSessionNotHasKey('Auth');
        $this->assertFlashElement('flash/success');
    }

    public function testOtherAccountPath(): void
    {
        Configure::write('Crowd.account.path', '/account');

        $this->get('/account/login');
        $this->assertResponseOk();
        $this->get('/secret');
        $this->assertRedirect('/account/login?redirect=%2Fsecret');
    }

    public function testAppInASubfolder(): void
    {
        Configure::write('App.base', '/myapp');
        $this->configRequest(['environment' => ['REQUEST_URI' => '/myapp/login']]);
        $this->post('/login', ['identity' => 'ann', 'password' => 'secret123']);
        Configure::write('App.base', false);

        $this->assertSession($this->user->id, 'Auth');
    }

    public function testOwnLayoutWithoutCronyx(): void
    {
        $this->assertSame('Crowd.account', CrowdPlugin::layout('account'));
        Configure::write('Crowd.layouts.account', 'mine');
        $this->assertSame('mine', CrowdPlugin::layout('account'));
    }
}
