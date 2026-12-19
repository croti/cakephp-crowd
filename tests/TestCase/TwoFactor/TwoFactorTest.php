<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\TwoFactor;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use Crowd\TwoFactor\Totp;
use Crowd\TwoFactor\TwoFactor;

/**
 * The second factor of a user: on, off, codes, trusted browsers.
 */
class TwoFactorTest extends TestCase
{
    protected array $fixtures = ['plugin.Crowd.Users', 'plugin.Crowd.TrustedDevices'];

    protected UsersTable $Users;

    protected User $user;

    protected TwoFactor $twoFactor;

    protected string $secret;

    public function setUp(): void
    {
        parent::setUp();
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->getTableLocator()->get('Crowd.Users');
        $this->Users = $users;
        $this->user = $this->Users->saveOrFail($this->Users->newEntity(['email' => 'ann@example.com', 'password' => 'secret123']));
        $this->twoFactor = new TwoFactor();
        $this->secret = Totp::newSecret();
    }

    public function tearDown(): void
    {
        CrowdPlugin::loadConfig();
        parent::tearDown();
    }

    protected function fresh(): User
    {
        return $this->Users->get($this->user->id);
    }

    public function testEnableStoresTheSecretEncrypted(): void
    {
        $codes = $this->twoFactor->enable($this->user, $this->secret);

        $user = $this->fresh();
        $this->assertTrue($user->hasTwoFactor());
        $this->assertNotNull($user->two_factor_since);
        $this->assertStringNotContainsString($this->secret, (string)$user->two_factor_secret);
        $this->assertSame($this->secret, $this->twoFactor->decrypt($user->two_factor_secret));
        $this->assertCount(10, $codes);
        $this->assertCount(10, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[a-z2-9]{5}-[a-z2-9]{5}$/', $code);
            $this->assertStringNotContainsString($code, (string)$user->two_factor_recovery);
        }
        $this->assertSame(10, $this->twoFactor->recoveryLeft($user));
        // Not in JSON or arrays of the entity.
        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery', $user->toArray());
    }

    public function testAppCodeWorksOnce(): void
    {
        $this->twoFactor->enable($this->user, $this->secret);
        $code = Totp::code($this->secret, Totp::step());

        $this->assertSame(TwoFactor::APP, $this->twoFactor->check($this->user, $code));
        $this->assertNull($this->twoFactor->check($this->user, $code));
        // An older one of the window neither.
        $this->assertNull($this->twoFactor->check($this->user, Totp::code($this->secret, Totp::step() - 1)));
        $this->assertSame(TwoFactor::APP, $this->twoFactor->check($this->user, Totp::code($this->secret, Totp::step() + 1)));
    }

    public function testTheConfirmingCodeCannotSignIn(): void
    {
        $step = Totp::step();
        $this->twoFactor->enable($this->user, $this->secret, $step);

        $this->assertNull($this->twoFactor->check($this->user, Totp::code($this->secret, $step)));
    }

    public function testRecoveryCodeWorksOnce(): void
    {
        $codes = $this->twoFactor->enable($this->user, $this->secret);

        $this->assertSame(TwoFactor::RECOVERY, $this->twoFactor->check($this->user, strtoupper(str_replace('-', ' ', $codes[3]))));
        $this->assertNull($this->twoFactor->check($this->user, $codes[3]));
        $this->assertSame(9, $this->twoFactor->recoveryLeft($this->user));
        $this->assertNull($this->twoFactor->check($this->user, 'aaaaa-aaaaa'));
    }

    public function testNewRecoveryCodesReplaceTheOld(): void
    {
        $old = $this->twoFactor->enable($this->user, $this->secret);
        $new = $this->twoFactor->newRecoveryCodes($this->user);

        $this->assertNull($this->twoFactor->check($this->user, $old[0]));
        $this->assertSame(TwoFactor::RECOVERY, $this->twoFactor->check($this->user, $new[0]));
    }

    public function testNothingWorksWhenOff(): void
    {
        $this->assertNull($this->twoFactor->check($this->user, Totp::code($this->secret, Totp::step())));
    }

    public function testUnreadableSecretAfterSaltChange(): void
    {
        $codes = $this->twoFactor->enable($this->user, $this->secret);
        $this->Users->updateAll(['two_factor_secret' => base64_encode('not encrypted')], ['id' => $this->user->id]);

        $this->assertNull($this->twoFactor->check($this->user, Totp::code($this->secret, Totp::step())));
        // Recovery codes still help.
        $this->assertSame(TwoFactor::RECOVERY, $this->twoFactor->check($this->user, $codes[0]));
    }

    public function testTrustedBrowsers(): void
    {
        $token = $this->twoFactor->trust($this->user, 'Firefox, Windows');

        $this->assertTrue($this->twoFactor->isTrusted($this->user, $token));
        $this->assertFalse($this->twoFactor->isTrusted($this->user, 'other'));
        $this->assertFalse($this->twoFactor->isTrusted($this->user, null));
        $other = $this->Users->saveOrFail($this->Users->newEntity(['email' => 'bob@example.com', 'password' => 'secret123']));
        $this->assertFalse($this->twoFactor->isTrusted($other, $token));

        $devices = $this->twoFactor->devices($this->user);
        $this->assertCount(1, $devices);
        $this->assertSame('Firefox, Windows', $devices[0]->label);
        $this->assertSame(hash('sha256', $token), $devices[0]->token_hash);

        $this->assertSame(1, $this->twoFactor->forget($this->user, $devices[0]->id));
        $this->assertFalse($this->twoFactor->isTrusted($this->user, $token));
    }

    public function testTrustExpires(): void
    {
        $token = $this->twoFactor->trust($this->user, 'Safari, iPhone');
        $this->getTableLocator()->get('Crowd.TrustedDevices')->updateAll(['expires' => '2020-01-01 00:00:00'], []);

        $this->assertFalse($this->twoFactor->isTrusted($this->user, $token));
        $this->assertSame([], $this->twoFactor->devices($this->user));
    }

    public function testNoTrustWithZeroDays(): void
    {
        $token = $this->twoFactor->trust($this->user, 'Chrome, Linux');
        Configure::write('Crowd.twoFactor.trustDays', 0);

        $this->assertFalse($this->twoFactor->isTrusted($this->user, $token));
    }

    public function testDisableForgetsEverything(): void
    {
        $this->twoFactor->enable($this->user, $this->secret);
        $this->twoFactor->trust($this->user, 'Chrome, Linux');

        $this->twoFactor->disable($this->user);

        $user = $this->fresh();
        $this->assertFalse($user->hasTwoFactor());
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery);
        $this->assertSame([], $this->twoFactor->devices($user));
    }

    public function testLabel(): void
    {
        $this->assertSame('Firefox, Windows', TwoFactor::label('Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0'));
        $this->assertSame('Edge, Windows', TwoFactor::label('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0'));
        $this->assertSame('Safari, iPhone', TwoFactor::label('Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1'));
        $this->assertSame('Chrome, Android', TwoFactor::label('Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36'));
        $this->assertSame('Unknown browser', TwoFactor::label(''));
    }

    public function testIssuer(): void
    {
        Configure::write('Crowd.twoFactor.issuer', 'Wagenvoll');
        $this->assertSame('Wagenvoll', TwoFactor::issuer());
        Configure::delete('Crowd.twoFactor.issuer');
        Configure::write('Crowd.layouts.brand', 'Brand');
        $this->assertSame('Brand', TwoFactor::issuer());
    }
}
