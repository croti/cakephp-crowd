<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\TwoFactor;

use Cake\TestSuite\TestCase;
use Crowd\TwoFactor\Totp;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * One-time passwords against the test vectors of RFC 6238.
 */
class TotpTest extends TestCase
{
    /**
     * "12345678901234567890" in Base32, the SHA-1 secret of RFC 6238.
     */
    protected const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    /**
     * Times and the last six digits of the RFC's eight-digit codes.
     *
     * @return array<string, array{int, string}>
     */
    public static function vectors(): array
    {
        return [
            '59' => [59, '287082'],
            '1111111109' => [1111111109, '081804'],
            '1111111111' => [1111111111, '050471'],
            '1234567890' => [1234567890, '005924'],
            '2000000000' => [2000000000, '279037'],
            '20000000000' => [20000000000, '353130'],
        ];
    }

    #[DataProvider('vectors')]
    public function testCodesOfTheRfc(int $time, string $code): void
    {
        $this->assertSame($code, Totp::code(self::SECRET, Totp::step($time)));
    }

    public function testBase32BothWays(): void
    {
        $this->assertSame('12345678901234567890', Totp::base32Decode(self::SECRET));
        $this->assertSame(self::SECRET, Totp::base32Encode('12345678901234567890'));
        $this->assertSame('12345678901234567890', Totp::base32Decode('gezd gnbv gy3t qojq gezd gnbv gy3t qojq'));
        $bytes = random_bytes(20);
        $this->assertSame($bytes, Totp::base32Decode(Totp::base32Encode($bytes)));
    }

    public function testNewSecret(): void
    {
        $secret = Totp::newSecret();
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertNotSame($secret, Totp::newSecret());
    }

    public function testVerifyAllowsOneStepOfDrift(): void
    {
        $time = 1234567890;
        $step = Totp::step($time);
        $this->assertSame($step, Totp::verify(self::SECRET, '005924', null, $time));
        $this->assertSame($step, Totp::verify(self::SECRET, '005 924', null, $time + 25));
        $this->assertSame($step - 1, Totp::verify(self::SECRET, Totp::code(self::SECRET, $step - 1), null, $time));
        $this->assertSame($step + 1, Totp::verify(self::SECRET, Totp::code(self::SECRET, $step + 1), null, $time));
        $this->assertNull(Totp::verify(self::SECRET, Totp::code(self::SECRET, $step + 2), null, $time));
        $this->assertNull(Totp::verify(self::SECRET, Totp::code(self::SECRET, $step - 2), null, $time));
    }

    public function testVerifyRejectsUsedStepsAndJunk(): void
    {
        $time = 1234567890;
        $step = Totp::step($time);
        $this->assertNull(Totp::verify(self::SECRET, '005924', $step, $time));
        $this->assertNull(Totp::verify(self::SECRET, Totp::code(self::SECRET, $step - 1), $step - 1, $time));
        $this->assertNull(Totp::verify(self::SECRET, '', null, $time));
        $this->assertNull(Totp::verify(self::SECRET, '12345', null, $time));
        $this->assertNull(Totp::verify(self::SECRET, 'abcdef', null, $time));
    }

    public function testUri(): void
    {
        $uri = Totp::uri(self::SECRET, 'ann@example.com', 'My Site');

        $this->assertSame(
            'otpauth://totp/My%20Site:ann%40example.com?secret=' . self::SECRET
                . '&issuer=My%20Site&algorithm=SHA1&digits=6&period=30',
            $uri,
        );
    }
}
