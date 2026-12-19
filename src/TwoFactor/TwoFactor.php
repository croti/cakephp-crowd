<?php
declare(strict_types=1);

namespace Crowd\TwoFactor;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Utility\Security;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\TrustedDevicesTable;
use Crowd\Model\Table\UsersTable;
use Throwable;
use function Cake\I18n\__d;

/**
 * The second factor of a user: switch it on and off, check codes from the
 * authenticator app and recovery codes, remember trusted browsers.
 *
 * Configuration under `Crowd.twoFactor`: `enabled` (offer it at all),
 * `issuer` (name in the app), `trustDays`, `cookie`, `mail` (code by e-mail
 * as a fallback).
 */
class TwoFactor
{
    use LocatorAwareTrait;

    public const RECOVERY_CODES = 10;

    public const APP = 'app';

    public const RECOVERY = 'recovery';

    /**
     * Characters of recovery codes: no 0/o, 1/l/i.
     */
    protected const RECOVERY_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    /**
     * Whether users may switch on a second factor.
     *
     * @return bool
     */
    public static function available(): bool
    {
        return Configure::read('Crowd.twoFactor.enabled', true) !== false;
    }

    /**
     * Whether a code by e-mail may stand in for the app.
     *
     * @return bool
     */
    public static function mailAllowed(): bool
    {
        return Configure::read('Crowd.twoFactor.mail', true) !== false;
    }

    /**
     * Days a trusted browser skips the second factor; 0: never trusted.
     *
     * @return int
     */
    public static function trustDays(): int
    {
        return max(0, (int)Configure::read('Crowd.twoFactor.trustDays', 30));
    }

    /**
     * Name of the cookie of trusted browsers.
     *
     * @return string
     */
    public static function cookieName(): string
    {
        return (string)Configure::read('Crowd.twoFactor.cookie', 'CrowdTrusted');
    }

    /**
     * Name of the site in the authenticator app.
     *
     * @return string
     */
    public static function issuer(): string
    {
        foreach (['Crowd.twoFactor.issuer', 'Crowd.layouts.brand', 'App.name'] as $key) {
            $name = Configure::read($key);
            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return 'CakePHP';
    }

    /**
     * A short name for a browser from its user agent, e.g. "Firefox, Windows".
     *
     * @param string $userAgent User agent
     * @return string
     */
    public static function label(string $userAgent): string
    {
        $browsers = ['Edg/' => 'Edge', 'OPR/' => 'Opera', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome',
            'Safari/' => 'Safari'];
        $systems = ['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows',
            'Mac OS X' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux'];
        $found = [];
        foreach ([$browsers, $systems] as $list) {
            foreach ($list as $needle => $name) {
                if (str_contains($userAgent, $needle)) {
                    $found[] = $name;
                    break;
                }
            }
        }

        return $found === [] ? __d('crowd', 'Unknown browser') : implode(', ', $found);
    }

    /**
     * Switches the second factor on with a secret the user has confirmed.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @param string $secret Base32 secret
     * @param int|null $step Step of the confirming code; it cannot be used again
     * @return list<string> The recovery codes, to show once
     */
    public function enable(User $user, string $secret, ?int $step = null): array
    {
        $codes = $this->makeRecoveryCodes();
        $this->users()->updateAll([
            'two_factor_secret' => $this->encrypt($secret),
            'two_factor_since' => new DateTime(),
            'two_factor_step' => $step,
            'two_factor_recovery' => $this->hashList($codes),
        ], ['id' => $user->id]);

        return $codes;
    }

    /**
     * Switches it off: secret, recovery codes and trusted browsers go.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return void
     */
    public function disable(User $user): void
    {
        $this->users()->updateAll([
            'two_factor_secret' => null,
            'two_factor_since' => null,
            'two_factor_step' => null,
            'two_factor_recovery' => null,
        ], ['id' => $user->id]);
        $this->forget($user);
    }

    /**
     * Checks a code from the app or a recovery code; each works once.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @param string $code What was typed
     * @return string|null self::APP, self::RECOVERY or null
     */
    public function check(User $user, string $code): ?string
    {
        $row = $this->fresh($user);
        if ($row === null || !$row->hasTwoFactor()) {
            return null;
        }
        $digits = (string)preg_replace('/\s+/', '', $code);
        if (preg_match('/^\d{' . Totp::DIGITS . '}$/', $digits)) {
            $secret = $this->decrypt($row->two_factor_secret);
            $step = $secret === null ? null : Totp::verify($secret, $digits, $row->two_factor_step);
            if ($step === null) {
                return null;
            }
            // Only if no other request used this or a later step meanwhile.
            $field = 'two_factor_step';
            $used = $this->users()->updateAll(
                [$field => $step],
                ['id' => $row->id, 'OR' => [$field . ' IS' => null, $field . ' <' => $step]],
            );

            return $used === 1 ? self::APP : null;
        }

        $hashes = $this->recoveryHashes($row);
        $hash = $this->recoveryHash($code);
        $index = array_search($hash, $hashes, true);
        if ($index === false) {
            return null;
        }
        unset($hashes[$index]);
        $used = $this->users()->updateAll(
            ['two_factor_recovery' => json_encode(array_values($hashes))],
            ['id' => $row->id, 'two_factor_recovery' => $row->two_factor_recovery],
        );

        return $used === 1 ? self::RECOVERY : null;
    }

    /**
     * New recovery codes; the old ones stop working.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return list<string>
     */
    public function newRecoveryCodes(User $user): array
    {
        $codes = $this->makeRecoveryCodes();
        $this->users()->updateAll(['two_factor_recovery' => $this->hashList($codes)], ['id' => $user->id]);

        return $codes;
    }

    /**
     * How many recovery codes are left.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return int
     */
    public function recoveryLeft(User $user): int
    {
        $row = $this->fresh($user);

        return $row === null ? 0 : count($this->recoveryHashes($row));
    }

    /**
     * Trusts this browser for `trustDays`.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @param string $label Browser and system
     * @return string The plain token for the cookie
     */
    public function trust(User $user, string $label): string
    {
        $devices = $this->devicesTable();
        $devices->deleteAll(['user_id' => $user->id, 'expires <' => new DateTime()]);
        $plain = bin2hex(Security::randomBytes(32));
        $device = $devices->newEmptyEntity();
        $device->user_id = $user->id;
        $device->token_hash = hash('sha256', $plain);
        $device->label = mb_substr($label, 0, 120);
        $device->last_used = new DateTime();
        $device->expires = (new DateTime())->addDays(self::trustDays());
        $devices->saveOrFail($device);

        return $plain;
    }

    /**
     * Whether the browser with this cookie token is trusted by the user.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @param string|null $token Plain token from the cookie
     * @return bool
     */
    public function isTrusted(User $user, ?string $token): bool
    {
        if ($token === null || $token === '' || self::trustDays() === 0) {
            return false;
        }
        $devices = $this->devicesTable();
        /** @var \Crowd\Model\Entity\TrustedDevice|null $device */
        $device = $devices->find()->where([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'expires >' => new DateTime(),
        ])->first();
        if ($device === null) {
            return false;
        }
        $devices->updateAll(['last_used' => new DateTime()], ['id' => $device->id]);

        return true;
    }

    /**
     * The user's trusted browsers, newest use first.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return list<\Crowd\Model\Entity\TrustedDevice>
     */
    public function devices(User $user): array
    {
        /** @var list<\Crowd\Model\Entity\TrustedDevice> $list */
        $list = $this->devicesTable()->find()
            ->where(['user_id' => $user->id, 'expires >' => new DateTime()])
            ->orderByDesc('last_used')
            ->all()
            ->toList();

        return $list;
    }

    /**
     * Forgets one trusted browser, or all of the user.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @param int|null $id Device id, or all
     * @return int How many
     */
    public function forget(User $user, ?int $id = null): int
    {
        $conditions = ['user_id' => $user->id];
        if ($id !== null) {
            $conditions['id'] = $id;
        }

        return $this->devicesTable()->deleteAll($conditions);
    }

    /**
     * Encrypts the secret with a key derived from the app's salt.
     *
     * @param string $secret Base32 secret
     * @return string
     */
    public function encrypt(string $secret): string
    {
        return base64_encode(Security::encrypt($secret, $this->key()));
    }

    /**
     * @param string|null $stored Encrypted secret
     * @return string|null Null when missing or not readable (salt changed)
     */
    public function decrypt(?string $stored): ?string
    {
        if ($stored === null || $stored === '') {
            return null;
        }
        try {
            $plain = Security::decrypt((string)base64_decode($stored, true), $this->key());
        } catch (Throwable) {
            return null;
        }

        return is_string($plain) && $plain !== '' ? $plain : null;
    }

    /**
     * @return string
     */
    protected function key(): string
    {
        return hash('sha256', Security::getSalt() . '|crowd-two-factor');
    }

    /**
     * @return list<string> Codes like "abcde-fghjk"
     */
    protected function makeRecoveryCodes(): array
    {
        $codes = [];
        $last = strlen(self::RECOVERY_ALPHABET) - 1;
        for ($n = 0; $n < self::RECOVERY_CODES; $n++) {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= self::RECOVERY_ALPHABET[random_int(0, $last)];
            }
            $codes[] = substr($code, 0, 5) . '-' . substr($code, 5);
        }

        return $codes;
    }

    /**
     * @param string $code Recovery code as typed
     * @return string
     */
    protected function recoveryHash(string $code): string
    {
        return hash('sha256', strtolower((string)preg_replace('/[\s-]+/', '', $code)));
    }

    /**
     * @param list<string> $codes Plain codes
     * @return string JSON
     */
    protected function hashList(array $codes): string
    {
        return (string)json_encode(array_map(fn(string $c): string => $this->recoveryHash($c), $codes));
    }

    /**
     * @param \Crowd\Model\Entity\User $row User as stored
     * @return list<string>
     */
    protected function recoveryHashes(User $row): array
    {
        $list = json_decode((string)$row->two_factor_recovery, true);

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    /**
     * The user's two-factor fields as stored now.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return \Crowd\Model\Entity\User|null
     */
    protected function fresh(User $user): ?User
    {
        /** @var \Crowd\Model\Entity\User|null $row */
        $row = $this->users()->find()
            ->select(['id', 'two_factor_secret', 'two_factor_since', 'two_factor_step', 'two_factor_recovery'])
            ->where(['id' => $user->id])
            ->first();

        return $row;
    }

    /**
     * @return \Crowd\Model\Table\UsersTable
     */
    protected function users(): UsersTable
    {
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->fetchTable('Crowd.Users');

        return $users;
    }

    /**
     * @return \Crowd\Model\Table\TrustedDevicesTable
     */
    protected function devicesTable(): TrustedDevicesTable
    {
        /** @var \Crowd\Model\Table\TrustedDevicesTable $devices */
        $devices = $this->fetchTable('Crowd.TrustedDevices');

        return $devices;
    }
}
