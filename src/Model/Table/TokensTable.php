<?php
declare(strict_types=1);

namespace Crowd\Model\Table;

use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use Cake\Utility\Security;
use Crowd\Model\Entity\Token;
use Crowd\Model\Entity\User;

/**
 * One-time tokens: issue one, find a valid one, use it up.
 *
 * @property \Cake\ORM\Association\BelongsTo<\Crowd\Model\Table\UsersTable> $Users
 * @method \Crowd\Model\Entity\Token newEmptyEntity()
 */
class TokensTable extends Table
{
    /**
     * Lifetimes per type when `Crowd.tokens` sets none.
     *
     * @var array<string, string>
     */
    protected const LIFETIMES = [
        Token::INVITATION => '+7 days',
        Token::PASSWORD_RESET => '+1 hour',
        Token::CONFIRM_EMAIL => '+3 days',
    ];

    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crowd_tokens');
        $this->setEntityClass(Token::class);
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
        $this->belongsTo('Users', ['className' => 'Crowd.Users', 'foreignKey' => 'user_id']);
    }

    /**
     * Issue a token for a user. Older unused tokens of the same type are
     * dropped, so only the newest link works.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @param string $type Token::INVITATION, ::PASSWORD_RESET or ::CONFIRM_EMAIL
     * @return string The plain token for the link
     */
    public function issue(User $user, string $type): string
    {
        $this->deleteAll(['user_id' => $user->id, 'type' => $type, 'used IS' => null]);

        $plain = bin2hex(Security::randomBytes(32));
        $lifetime = Configure::read('Crowd.tokens.' . $type);
        $token = $this->newEmptyEntity();
        $token->user_id = $user->id;
        $token->type = $type;
        $token->token_hash = static::hash($plain);
        $token->expires = new DateTime(is_string($lifetime) ? $lifetime : static::LIFETIMES[$type] ?? '+1 day');
        $this->saveOrFail($token);

        return $plain;
    }

    /**
     * The unused, unexpired token of this type, with its user.
     *
     * @param string $plain Plain token from the link
     * @param string $type Token type
     * @return \Crowd\Model\Entity\Token|null
     */
    public function findValid(string $plain, string $type): ?Token
    {
        if ($plain === '' || strlen($plain) > 128) {
            return null;
        }

        /** @var \Crowd\Model\Entity\Token|null */
        return $this->find()
            ->contain(['Users'])
            ->where([
                $this->aliasField('token_hash') => static::hash($plain),
                $this->aliasField('type') => $type,
                $this->aliasField('used IS') => null,
                $this->aliasField('expires >') => new DateTime(),
            ])
            ->first();
    }

    /**
     * Mark a token as used.
     *
     * @param \Crowd\Model\Entity\Token $token Token
     * @return void
     */
    public function useUp(Token $token): void
    {
        $this->updateAll(['used' => new DateTime()], ['id' => $token->id]);
    }

    /**
     * @param string $plain Plain token
     * @return string
     */
    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
