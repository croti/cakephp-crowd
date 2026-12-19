<?php
declare(strict_types=1);

namespace Crowd\Model\Entity;

use Cake\ORM\Entity;
use function Cake\I18n\__d;

/**
 * One line of the log.
 *
 * @property int $id
 * @property string $event
 * @property int|null $user_id
 * @property string|null $actor
 * @property string|null $target
 * @property string|null $details JSON
 * @property string|null $ip
 * @property \Cake\I18n\DateTime|null $created
 */
class LogEntry extends Entity
{
    public const LOGIN = 'login';
    public const LOGIN_FAILED = 'login_failed';
    public const LOGOUT = 'logout';
    public const REGISTERED = 'registered';
    public const EMAIL_CONFIRMED = 'email_confirmed';
    public const PASSWORD_RESET = 'password_reset';
    public const INVITED = 'invited';
    public const INVITATION_ACCEPTED = 'invitation_accepted';
    public const PROFILE_CHANGED = 'profile_changed';
    public const PASSWORD_CHANGED = 'password_changed';
    public const USER_CREATED = 'user_created';
    public const USER_CHANGED = 'user_changed';
    public const USER_BLOCKED = 'user_blocked';
    public const USER_UNBLOCKED = 'user_unblocked';
    public const USER_DELETED = 'user_deleted';
    public const USER_LOCKED = 'user_locked';
    public const USER_UNLOCKED = 'user_unlocked';
    public const LINK_SENT = 'link_sent';
    public const ROLE_CREATED = 'role_created';
    public const ROLE_CHANGED = 'role_changed';
    public const ROLE_DELETED = 'role_deleted';
    public const PERMISSIONS_CHANGED = 'permissions_changed';
    public const IMPERSONATION_STARTED = 'impersonation_started';
    public const IMPERSONATION_STOPPED = 'impersonation_stopped';
    public const TWO_FACTOR_ENABLED = 'two_factor_enabled';
    public const TWO_FACTOR_DISABLED = 'two_factor_disabled';
    public const TWO_FACTOR_FAILED = 'two_factor_failed';
    public const TWO_FACTOR_MAIL = 'two_factor_mail';
    public const TWO_FACTOR_RECOVERY_USED = 'two_factor_recovery_used';
    public const TWO_FACTOR_CODES_RENEWED = 'two_factor_codes_renewed';
    public const TWO_FACTOR_RESET = 'two_factor_reset';

    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'event' => true,
        'user_id' => true,
        'actor' => true,
        'target' => true,
        'details' => true,
        'ip' => true,
    ];

    /**
     * Readable name of an event.
     *
     * @param string $event Event
     * @return string
     */
    public static function label(string $event): string
    {
        return match ($event) {
            self::LOGIN => __d('crowd', 'Signed in'),
            self::LOGIN_FAILED => __d('crowd', 'Sign-in failed'),
            self::LOGOUT => __d('crowd', 'Signed out'),
            self::REGISTERED => __d('crowd', 'Registered'),
            self::EMAIL_CONFIRMED => __d('crowd', 'E-mail confirmed'),
            self::PASSWORD_RESET => __d('crowd', 'Password reset'),
            self::INVITED => __d('crowd', 'Invited'),
            self::INVITATION_ACCEPTED => __d('crowd', 'Invitation accepted'),
            self::PROFILE_CHANGED => __d('crowd', 'Profile changed'),
            self::PASSWORD_CHANGED => __d('crowd', 'Password changed'),
            self::USER_CREATED => __d('crowd', 'User created'),
            self::USER_CHANGED => __d('crowd', 'User changed'),
            self::USER_BLOCKED => __d('crowd', 'User blocked'),
            self::USER_UNBLOCKED => __d('crowd', 'User unblocked'),
            self::USER_DELETED => __d('crowd', 'User deleted'),
            self::USER_LOCKED => __d('crowd', 'Locked after failed sign-ins'),
            self::USER_UNLOCKED => __d('crowd', 'Lock lifted'),
            self::LINK_SENT => __d('crowd', 'Link sent'),
            self::ROLE_CREATED => __d('crowd', 'Role created'),
            self::ROLE_CHANGED => __d('crowd', 'Role changed'),
            self::ROLE_DELETED => __d('crowd', 'Role deleted'),
            self::PERMISSIONS_CHANGED => __d('crowd', 'Permissions changed'),
            self::IMPERSONATION_STARTED => __d('crowd', 'Signed in as user'),
            self::IMPERSONATION_STOPPED => __d('crowd', 'Back from user'),
            self::TWO_FACTOR_ENABLED => __d('crowd', 'Two-factor sign-in switched on'),
            self::TWO_FACTOR_DISABLED => __d('crowd', 'Two-factor sign-in switched off'),
            self::TWO_FACTOR_FAILED => __d('crowd', 'Wrong second-factor code'),
            self::TWO_FACTOR_MAIL => __d('crowd', 'Sign-in code sent by e-mail'),
            self::TWO_FACTOR_RECOVERY_USED => __d('crowd', 'Recovery code used'),
            self::TWO_FACTOR_CODES_RENEWED => __d('crowd', 'New recovery codes'),
            self::TWO_FACTOR_RESET => __d('crowd', 'Two-factor sign-in reset'),
            default => $event,
        };
    }

    /**
     * Details as an array.
     *
     * @return array<string, mixed>
     */
    public function detailList(): array
    {
        if ($this->details === null || $this->details === '') {
            return [];
        }
        $details = json_decode($this->details, true);

        return is_array($details) ? $details : [];
    }
}
