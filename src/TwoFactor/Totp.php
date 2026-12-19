<?php
declare(strict_types=1);

namespace Crowd\TwoFactor;

/**
 * Time-based one-time passwords (RFC 6238) as authenticator apps make them:
 * HMAC-SHA1, 6 digits, 30-second steps, the secret in Base32.
 */
class Totp
{
    public const DIGITS = 6;

    public const PERIOD = 30;

    /**
     * Steps before and after the current one that still count (clocks drift).
     */
    public const WINDOW = 1;

    protected const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * A new random secret: 160 bits in Base32 (32 characters).
     *
     * @return string
     */
    public static function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /**
     * The time step of a moment.
     *
     * @param int|null $time Unix time, default now
     * @return int
     */
    public static function step(?int $time = null): int
    {
        return intdiv($time ?? time(), self::PERIOD);
    }

    /**
     * The code of a time step.
     *
     * @param string $secret Base32 secret
     * @param int $step Time step
     * @return string
     */
    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 0x0f;
        $number = (
            ((ord($hash[$offset]) & 0x7f) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3])
        ) % (10 ** self::DIGITS);

        return str_pad((string)$number, self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Checks a typed code. Only steps after `$lastStep` count, so a code
     * works once.
     *
     * @param string $secret Base32 secret
     * @param string $code What was typed (spaces are ignored)
     * @param int|null $lastStep The step last used
     * @param int|null $time Unix time, default now
     * @return int|null The matching step, or null
     */
    public static function verify(string $secret, string $code, ?int $lastStep = null, ?int $time = null): ?int
    {
        $code = (string)preg_replace('/\s+/', '', $code);
        if (!preg_match('/^\d{' . self::DIGITS . '}$/', $code)) {
            return null;
        }
        $now = self::step($time);
        for ($step = $now - self::WINDOW; $step <= $now + self::WINDOW; $step++) {
            if ($lastStep !== null && $step <= $lastStep) {
                continue;
            }
            if (hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /**
     * The otpauth:// address an authenticator app reads from the QR code.
     *
     * @param string $secret Base32 secret
     * @param string $account Account name shown in the app (e-mail address)
     * @param string $issuer Name of the site
     * @return string
     */
    public static function uri(string $secret, string $account, string $issuer): string
    {
        $label = rawurlencode($issuer) . ':' . rawurlencode($account);

        return 'otpauth://totp/' . $label . '?' . http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param string $bytes Binary
     * @return string
     */
    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[(int)bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    /**
     * @param string $text Base32 (case and spaces do not matter, no padding needed)
     * @return string
     */
    public static function base32Decode(string $text): string
    {
        $text = strtoupper((string)preg_replace('/[\s=]+/', '', $text));
        $bits = '';
        foreach (str_split($text) as $char) {
            $value = strpos(self::ALPHABET, $char);
            if ($value === false) {
                continue;
            }
            $bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr((int)bindec($byte));
            }
        }

        return $out;
    }
}
