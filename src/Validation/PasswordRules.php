<?php
declare(strict_types=1);

namespace Crowd\Validation;

use Cake\Core\Configure;
use Cake\Validation\Validator;
use function Cake\I18n\__d;

/**
 * Rules for new passwords from `Crowd.password`, and a sentence that
 * describes them for forms.
 */
class PasswordRules
{
    /**
     * Key in the validated data with the user's e-mail address, user name
     * and name, for the `notPersonal` rule when they are not in the form.
     */
    public const PERSONAL = 'crowd_personal';

    /**
     * Longest password, in bytes (what bcrypt reads).
     */
    public const MAX_BYTES = 72;

    /**
     * Very common passwords, lower-case.
     *
     * @var list<string>
     */
    protected const COMMON = [
        '123456', '1234567', '12345678', '123456789', '1234567890', '12345678910', '123123123', '111111111',
        '000000000', '987654321', '11111111', '00000000', '88888888', '87654321', '12341234', '11223344',
        'password', 'password1', 'password12', 'password123', 'passwort', 'passwort1', 'passwort123',
        'qwerty', 'qwerty123', 'qwertyuiop', 'qwertz', 'qwertz123', 'qwertzuiop', 'asdfghjkl', 'asdfasdf',
        'yxcvbnm123', 'iloveyou', 'iloveyou1', 'ichliebedich', 'sunshine', 'princess', 'football',
        'fussball', 'baseball', 'superman', 'batman123', 'starwars', 'pokemon1', 'welcome1', 'welcome123',
        'willkommen', 'willkommen1', 'hallo123', 'hallo1234', 'abc12345', 'abcd1234', 'abcdefgh',
        'letmein1', 'admin123', 'administrator', 'changeme', 'test1234', 'testtest', 'trustno1',
        'master123', 'dragon123', 'monkey123', 'shadow123', 'schatz123',
        'sommer2024', 'sommer2025', 'sommer2026', 'winter2024', 'winter2025', 'winter2026',
    ];

    /**
     * Add the configured rules for `password` to a validator.
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public static function apply(Validator $validator): Validator
    {
        $rules = static::config();

        // bcrypt reads only the first 72 bytes: a longer one would be cut short unseen.
        $validator->add('password', 'maxBytes', [
            'rule' => fn($value): bool => strlen((string)$value) <= static::MAX_BYTES,
            'message' => __d('crowd', 'The password may have at most {0} characters.', static::MAX_BYTES),
        ]);
        $validator->add('password', 'minLength', [
            // The plain password, before the entity hashes it.
            'rule' => ['minLength', $rules['minLength']],
            'message' => __d('crowd', 'The password needs at least {0} characters.', $rules['minLength']),
        ]);
        if ($rules['digits']) {
            $validator->add('password', 'digits', [
                'rule' => fn($value): bool => (bool)preg_match('/\d/', (string)$value),
                'message' => __d('crowd', 'The password needs a digit.'),
            ]);
        }
        if ($rules['mixedCase']) {
            $validator->add('password', 'mixedCase', [
                'rule' => fn($value): bool => (bool)preg_match('/\p{Lu}/u', (string)$value)
                    && (bool)preg_match('/\p{Ll}/u', (string)$value),
                'message' => __d('crowd', 'The password needs upper- and lower-case letters.'),
            ]);
        }
        if ($rules['symbols']) {
            $validator->add('password', 'symbols', [
                'rule' => fn($value): bool => (bool)preg_match('/[^\p{L}\p{N}]/u', (string)$value),
                'message' => __d('crowd', 'The password needs a character that is neither letter nor digit.'),
            ]);
        }
        if ($rules['notCommon']) {
            $validator->add('password', 'notCommon', [
                'rule' => fn($value): bool => !static::isCommon((string)$value),
                'message' => __d('crowd', 'This password is too common. Please choose another one.'),
            ]);
        }
        if ($rules['notPersonal']) {
            $validator->add('password', 'notPersonal', [
                'rule' => fn($value, array $context): bool => !static::isPersonal((string)$value, $context['data']),
                'message' => __d('crowd', 'The password must not contain your e-mail address, user name or name.'),
            ]);
        }

        return $validator;
    }

    /**
     * The rules as a sentence, e.g. "At least 8 characters, with a digit."
     *
     * @return string
     */
    public static function hint(): string
    {
        $rules = static::config();
        $with = [];
        if ($rules['digits']) {
            $with[] = __d('crowd', 'a digit');
        }
        if ($rules['mixedCase']) {
            $with[] = __d('crowd', 'upper- and lower-case letters');
        }
        if ($rules['symbols']) {
            $with[] = __d('crowd', 'a special character');
        }
        if ($with === []) {
            return __d('crowd', 'At least {0} characters.', $rules['minLength']);
        }

        return __d('crowd', 'At least {0} characters, with {1}.', $rules['minLength'], implode(', ', $with));
    }

    /**
     * @param string $password Plain password
     * @return bool
     */
    public static function isCommon(string $password): bool
    {
        return in_array(mb_strtolower(trim($password)), static::COMMON, true);
    }

    /**
     * Whether the password contains the e-mail address (its part before
     * the @), the user name or the name, from 4 characters on.
     *
     * @param string $password Plain password
     * @param array<string, mixed> $data Validated data
     * @return bool
     */
    public static function isPersonal(string $password, array $data): bool
    {
        $values = (array)($data[static::PERSONAL] ?? []);
        foreach (['email', 'username', 'name'] as $field) {
            $values[] = $data[$field] ?? null;
        }
        $password = mb_strtolower($password);
        foreach ($values as $value) {
            if (!is_string($value)) {
                continue;
            }
            $value = mb_strtolower(trim(explode('@', $value)[0]));
            $parts = array_merge([$value], preg_split('/[\s._-]+/u', $value) ?: []);
            foreach ($parts as $part) {
                if (mb_strlen($part) >= 4 && str_contains($password, $part)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array{minLength: int, digits: bool, mixedCase: bool, symbols: bool, notPersonal: bool, notCommon: bool}
     */
    protected static function config(): array
    {
        $config = (array)Configure::read('Crowd.password', []);

        return [
            'minLength' => max(1, (int)($config['minLength'] ?? 8)),
            'digits' => !empty($config['digits']),
            'mixedCase' => !empty($config['mixedCase']),
            'symbols' => !empty($config['symbols']),
            'notPersonal' => (bool)($config['notPersonal'] ?? true),
            'notCommon' => (bool)($config['notCommon'] ?? true),
        ];
    }
}
