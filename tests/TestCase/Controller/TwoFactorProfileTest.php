<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller;

use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use Crowd\TwoFactor\Totp;
use Crowd\TwoFactor\TwoFactor;
use function Cake\Core\h;

/**
 * Setting up and managing the second factor in the profile.
 */
class TwoFactorProfileTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers', 'plugin.Crowd.Tokens',
        'plugin.Crowd.Permissions', 'plugin.Crowd.Log', 'plugin.Crowd.TrustedDevices',
    ];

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
            'password' => 'secret123',
        ]));
        $this->session(['Auth' => $this->user->id]);
    }

    public function tearDown(): void
    {
        CrowdPlugin::loadConfig();
        parent::tearDown();
    }

    protected function carrySession(): void
    {
        $this->_session = $_SESSION ?? [];
    }

    protected function fresh(): User
    {
        return $this->Users->get($this->user->id);
    }

    /**
     * Switched on directly, with the secret.
     *
     * @return array{0: string, 1: list<string>}
     */
    protected function switchedOn(): array
    {
        $secret = Totp::newSecret();

        return [$secret, (new TwoFactor())->enable($this->user, $secret)];
    }

    public function testGuestsGoToTheSignIn(): void
    {
        $this->_session = [];
        $this->get('/profile/two-factor');

        $this->assertRedirectContains('/login');
    }

    public function testProfileLinksToIt(): void
    {
        $this->get('/profile');

        $this->assertResponseContains('/profile/two-factor');
    }

    public function testSetupPage(): void
    {
        $this->get('/profile/two-factor');

        $this->assertResponseOk();
        $secret = $_SESSION['Crowd']['TwoFactorSetup'] ?? null;
        $this->assertIsString($secret);
        $this->assertResponseContains('data-uri="otpauth://totp/');
        $this->assertResponseContains(h(trim(chunk_split($secret, 4, ' '))));
        // no inline script (Content Security Policy): the QR code comes from a file
        $this->assertResponseContains('<script src="/crowd/js/crowd-2fa.js" type="module"></script>');
        $this->assertNoInlineScripts();
        $this->assertResponseContains('name="current_password"');

        // The same secret on reload, until it is confirmed.
        $this->carrySession();
        $this->get('/profile/two-factor');
        $this->assertResponseContains(h(trim(chunk_split($secret, 4, ' '))));
    }

    /**
     * The page needs no inline script and no event handler attribute (the
     * fallback layout around it is not checked).
     *
     * @return void
     */
    protected function assertNoInlineScripts(): void
    {
        $body = (string)$this->_response->getBody();
        $start = strpos($body, 'class="crowd-profile');
        $this->assertNotFalse($start);
        $body = substr($body, $start);
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)[^>]*>/', $body);
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+=/i', $body);
    }

    /**
     * @return string The secret of the setup page
     */
    protected function openSetup(): string
    {
        $this->get('/profile/two-factor');
        $this->carrySession();

        return (string)$_SESSION['Crowd']['TwoFactorSetup'];
    }

    public function testSwitchOn(): void
    {
        $secret = $this->openSetup();
        $hashBefore = (string)$this->fresh()->password;
        $this->post('/profile/two-factor', [
            'code' => Totp::code($secret, Totp::step()),
            'current_password' => 'secret123',
        ]);

        $this->assertRedirect('/profile/two-factor/codes');
        $user = $this->fresh();
        $this->assertTrue($user->hasTwoFactor());
        $this->assertSame($secret, (new TwoFactor())->decrypt($user->two_factor_secret));
        // Same password, new hash: old "stay signed in" cookies stop working.
        $this->assertNotSame($hashBefore, (string)$user->password);
        $this->assertTrue((new DefaultPasswordHasher())->check('secret123', (string)$user->password));
        $this->assertSession($this->user->id, 'Auth');
        $this->assertSame(1, $this->getTableLocator()->get('Crowd.Log')->find()->where(['event' => LogEntry::TWO_FACTOR_ENABLED])->count());

        // The codes, once.
        $this->carrySession();
        $this->get('/profile/two-factor/codes');
        $this->assertResponseOk();
        $this->assertSame(10, preg_match_all('/<li class="col">[a-z2-9]{5}-[a-z2-9]{5}<\/li>/', (string)$this->_response->getBody()));
        $this->assertResponseContains('data-crowd-copy="#crowd-codes li" data-crowd-copied="Copied"');
        $this->assertResponseContains('data-crowd-print');
        $this->assertNoInlineScripts();
        $this->carrySession();
        $this->get('/profile/two-factor/codes');
        $this->assertRedirect('/profile/two-factor');
    }

    public function testSwitchOnNeedsTheRightCode(): void
    {
        $secret = $this->openSetup();
        $wrong = Totp::code($secret, Totp::step() + 5);
        $this->post('/profile/two-factor', ['code' => $wrong, 'current_password' => 'secret123']);

        $this->assertResponseOk();
        $this->assertFalse($this->fresh()->hasTwoFactor());
        $this->assertFlashMessage('The code is not correct. Check the time on your phone and try the next code.');
    }

    public function testSwitchOnNeedsThePassword(): void
    {
        $secret = $this->openSetup();
        $this->post('/profile/two-factor', ['code' => Totp::code($secret, Totp::step()), 'current_password' => 'wrong']);

        $this->assertFalse($this->fresh()->hasTwoFactor());
        $this->assertFlashMessage('The current password is not correct.');
    }

    public function testStatusPage(): void
    {
        $this->switchedOn();
        (new TwoFactor())->trust($this->user, 'Firefox, Windows');
        $this->get('/profile/two-factor');

        $this->assertResponseOk();
        $this->assertResponseContains('10 codes left.');
        $this->assertResponseContains('Firefox, Windows');
        $this->assertResponseContains('/profile/two-factor/disable');
    }

    public function testNewRecoveryCodes(): void
    {
        [, $old] = $this->switchedOn();
        $this->post('/profile/two-factor/codes', ['current_password' => 'secret123']);

        $this->assertRedirect('/profile/two-factor/codes');
        $this->assertNull((new TwoFactor())->check($this->user, $old[0]));
        $this->carrySession();
        $this->get('/profile/two-factor/codes');
        $this->assertResponseOk();
    }

    public function testNewRecoveryCodesNeedThePassword(): void
    {
        [, $old] = $this->switchedOn();
        $this->post('/profile/two-factor/codes', ['current_password' => 'wrong']);

        $this->assertFlashMessage('The current password is not correct.');
        $this->assertSame(TwoFactor::RECOVERY, (new TwoFactor())->check($this->user, $old[0]));
    }

    public function testSwitchOff(): void
    {
        [$secret] = $this->switchedOn();
        $this->post('/profile/two-factor/disable', [
            'code' => Totp::code($secret, Totp::step()),
            'current_password' => 'secret123',
        ]);

        $this->assertRedirect('/profile/two-factor');
        $this->assertFalse($this->fresh()->hasTwoFactor());
        $this->assertFlashMessage('Two-factor sign-in is off.');
    }

    public function testSwitchOffNeedsPasswordAndCode(): void
    {
        [$secret] = $this->switchedOn();
        $this->post('/profile/two-factor/disable', ['code' => Totp::code($secret, Totp::step()), 'current_password' => 'wrong']);
        $this->assertTrue($this->fresh()->hasTwoFactor());

        $this->post('/profile/two-factor/disable', ['code' => '000000', 'current_password' => 'secret123']);
        $this->assertTrue($this->fresh()->hasTwoFactor());
        $this->assertFlashMessage('The code is not correct.');
    }

    public function testForgetBrowsers(): void
    {
        $this->switchedOn();
        $twoFactor = new TwoFactor();
        $twoFactor->trust($this->user, 'Firefox, Windows');
        $twoFactor->trust($this->user, 'Safari, iPhone');
        $first = $twoFactor->devices($this->user)[0];

        $this->post('/profile/two-factor/forget', ['id' => $first->id]);
        $this->assertCount(1, $twoFactor->devices($this->user));

        $this->post('/profile/two-factor/forget');
        $this->assertSame([], $twoFactor->devices($this->user));
        $cookie = $this->_response->getCookie('CrowdTrusted');
        $this->assertNotNull($cookie);
        $this->assertLessThan(time(), $cookie['expires']);
    }

    public function testNotOfferedWhenSwitchedOff(): void
    {
        Configure::write('Crowd.twoFactor.enabled', false);
        $this->get('/profile');
        $this->assertResponseNotContains('/profile/two-factor');

        $this->expectException(NotFoundException::class);
        $this->get('/profile/two-factor');
    }
}
