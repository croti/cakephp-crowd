<?php
declare(strict_types=1);

namespace Crowd\Model\Entity;

use ArrayAccess;
use Authentication\IdentityInterface;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Entity;
use Crowd\Model\Behavior\AvatarBehavior;

/**
 * A user. Setting `password` stores its hash.
 *
 * @property int $id
 * @property string $email
 * @property string|null $username
 * @property string|null $password
 * @property string|null $name
 * @property string $status
 * @property string|null $locale
 * @property \Cake\I18n\DateTime|null $last_login
 * @property int $failed_logins
 * @property \Cake\I18n\DateTime|null $locked_until
 * @property string|null $two_factor_secret Authenticator secret, encrypted (see TwoFactor)
 * @property \Cake\I18n\DateTime|null $two_factor_since When the second factor was switched on
 * @property int|null $two_factor_step Time step of the last code used
 * @property string|null $two_factor_recovery JSON list of recovery code hashes
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property array<\Crowd\Model\Entity\Role> $roles
 * @property \Cake\Datasource\EntityInterface|null $profile With Crowd.profile.table, when contained
 * @property-read string $display_name Name, else user name, else e-mail address
 */
class User extends Entity implements IdentityInterface
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_BLOCKED = 'blocked';
    public const STATUS_PENDING = 'pending';

    /**
     * Status and roles are set by the management, not by forms of the user.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'email' => true,
        'username' => true,
        'password' => true,
        'name' => true,
        'locale' => true,
    ];

    /**
     * @var array<string>
     */
    protected array $_hidden = [
        'password',
        'two_factor_secret',
        'two_factor_step',
        'two_factor_recovery',
    ];

    /**
     * URL of the profile picture, or null (no profile or picture, or the
     * profile not loaded).
     *
     * @return string|null
     */
    public function avatarUrl(): ?string
    {
        $profile = $this->profile ?? null;
        $file = $profile instanceof EntityInterface ? $profile->get('avatar') : null;

        return is_string($file) ? AvatarBehavior::url($file) : null;
    }

    /**
     * Whether the user signs in with a second factor.
     *
     * @return bool
     */
    public function hasTwoFactor(): bool
    {
        return ($this->two_factor_since ?? null) !== null && ($this->two_factor_secret ?? null) !== null;
    }

    /**
     * Whether failed sign-ins locked the account for now.
     *
     * @return bool
     */
    public function isLocked(): bool
    {
        $until = $this->locked_until ?? null;

        return $until !== null && $until->isFuture();
    }

    /**
     * @param string|null $password Plain password
     * @return string|null
     */
    protected function _setPassword(?string $password): ?string
    {
        if ($password === null || $password === '') {
            return null;
        }

        return (new DefaultPasswordHasher())->hash($password);
    }

    /**
     * Name for public pages: name, else user name; never the e-mail
     * address. Null without either.
     *
     * @return string|null
     */
    public function publicName(): ?string
    {
        foreach ([$this->name ?? null, $this->username ?? null] as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * Name to show: the name, else the user name, else the e-mail address.
     *
     * @return string
     */
    protected function _getDisplayName(): string
    {
        foreach ([$this->name ?? null, $this->username ?? null] as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return (string)($this->email ?? '');
    }

    /**
     * Whether one of the user's roles may do everything.
     *
     * @return bool
     */
    public function isSuper(): bool
    {
        foreach ($this->roles ?? [] as $role) {
            if ($role->is_super) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<mixed>|string|int|null
     */
    public function getIdentifier(): array|string|int|null
    {
        return $this->id;
    }

    /**
     * @inheritDoc
     */
    public function getOriginalData(): ArrayAccess|array
    {
        return $this;
    }
}
