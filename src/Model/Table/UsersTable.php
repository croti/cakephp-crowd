<?php
declare(strict_types=1);

namespace Crowd\Model\Table;

use ArrayObject;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\I18n\DateTime;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Validation\Validator;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\User;
use Crowd\Validation\PasswordRules;
use Psr\Http\Message\UploadedFileInterface;
use function Cake\I18n\__d;

/**
 * Users.
 *
 * @property \Cake\ORM\Association\BelongsToMany<\Crowd\Model\Table\RolesTable> $Roles
 * @property \Cake\ORM\Association\HasOne<\Cake\ORM\Table> $Profiles Only with Crowd.profile.table
 * @method \Crowd\Model\Entity\User newEmptyEntity()
 * @method \Crowd\Model\Entity\User get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Crowd\Model\Entity\User patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crowd\Model\Entity\User newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crowd\Model\Entity\User saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 */
class UsersTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crowd_users');
        $this->setEntityClass(User::class);
        $this->setDisplayField('email');
        $this->addBehavior('Timestamp');

        $this->belongsToMany('Roles', [
            'className' => 'Crowd.Roles',
            'joinTable' => 'crowd_roles_users',
            'foreignKey' => 'user_id',
            'targetForeignKey' => 'role_id',
            'sort' => ['Roles.name' => 'ASC'],
        ]);

        $profiles = CrowdPlugin::profileTable();
        if ($profiles !== null) {
            $this->hasOne('Profiles', [
                'className' => $profiles,
                'foreignKey' => 'user_id',
                'dependent' => true,
                // Deleting a profile deletes its picture too.
                'cascadeCallbacks' => true,
            ]);
        }
    }

    /**
     * An empty user name is none (null): the unique index allows many of those.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \ArrayObject<string, mixed> $data Request data
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        if (isset($data['username']) && is_string($data['username']) && trim($data['username']) === '') {
            $data['username'] = null;
        }
    }

    /**
     * A new e-mail address or password: links still open (reset, invitation,
     * confirmation) stop working; they may have gone to the old address.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Crowd\Model\Entity\User $user User
     * @param \ArrayObject<string, mixed> $options Options
     * @return void
     */
    public function afterSave(EventInterface $event, User $user, ArrayObject $options): void
    {
        if ($user->isNew() || (!$user->isDirty('email') && !$user->isDirty('password'))) {
            return;
        }
        TableRegistry::getTableLocator()->get('Crowd.Tokens')->deleteAll(['user_id' => $user->id, 'used IS' => null]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->requirePresence('email', 'create')
            ->email('email', false, __d('crowd', 'Please enter a valid e-mail address.'))
            ->maxLength('email', 255)
            ->allowEmptyString('username')
            ->maxLength('username', 100)
            ->regex(
                'username',
                '/^[\p{L}\p{N}._-]+$/u',
                __d('crowd', 'Use letters, digits, dots, dashes and underscores only.'),
            )
            ->add('username', 'notEmail', [
                'rule' => fn($value): bool => !str_contains((string)$value, '@'),
                'message' => __d('crowd', 'The user name must not contain "@".'),
            ])
            ->allowEmptyString('password', null, 'update')
            ->requirePresence('password', 'create')
            ->notEmptyString('password', __d('crowd', 'Please enter a password.'), 'create')
            ->allowEmptyString('name')
            ->maxLength('name', 255)
            ->inList('status', [User::STATUS_ACTIVE, User::STATUS_BLOCKED, User::STATUS_PENDING]);

        return PasswordRules::apply($validator);
    }

    /**
     * Registration: like the default, plus the repeated password.
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationRegister(Validator $validator): Validator
    {
        return $this->confirmPassword($this->validationDefault($validator));
    }

    /**
     * Invitation: no password yet, the user sets it when accepting.
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationInvite(Validator $validator): Validator
    {
        $validator = $this->validationDefault($validator);
        $validator->remove('password');

        return $validator->allowEmptyString('password');
    }

    /**
     * Setting a new password (reset, invitation, change): password and its
     * repetition.
     *
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationPassword(Validator $validator): Validator
    {
        $validator = $this->validationDefault($validator);
        $validator
            ->requirePresence('password')
            ->notEmptyString('password', __d('crowd', 'Please enter a password.'));

        return $this->confirmPassword($validator);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    protected function confirmPassword(Validator $validator): Validator
    {
        return $validator
            ->requirePresence('password_confirm', true, __d('crowd', 'Please repeat the password.'))
            ->sameAs('password_confirm', 'password', __d('crowd', 'The passwords do not match.'));
    }

    /**
     * A person registers: pending until the e-mail is confirmed (or active
     * at once with `Crowd.registration.confirm` = false).
     *
     * @param array<string, mixed> $data Form data
     * @return \Crowd\Model\Entity\User Saved, or with errors
     */
    public function register(array $data): User
    {
        $user = $this->newEntity($data, [
            'validate' => 'register',
            'fields' => ['email', 'username', 'name', 'password', 'locale'],
        ]);
        $user->status = Configure::read('Crowd.registration.confirm', true)
            ? User::STATUS_PENDING
            : User::STATUS_ACTIVE;
        $user->roles = $this->defaultRoles();
        $this->save($user);

        return $user;
    }

    /**
     * Invite a person: pending, without password, until they accept.
     *
     * @param array<string, mixed> $data E-mail address, name, …
     * @param array<\Crowd\Model\Entity\Role>|null $roles Roles; null = `Crowd.registration.roles`
     * @return \Crowd\Model\Entity\User Saved, or with errors
     */
    public function invite(array $data, ?array $roles = null): User
    {
        $user = $this->newEntity($data, [
            'validate' => 'invite',
            'fields' => ['email', 'username', 'name', 'locale'],
        ]);
        $user->status = User::STATUS_PENDING;
        $user->roles = $roles ?? $this->defaultRoles();
        $this->save($user);

        return $user;
    }

    /**
     * Roles from `Crowd.registration.roles` that exist.
     *
     * @return array<\Crowd\Model\Entity\Role>
     */
    public function defaultRoles(): array
    {
        $aliases = array_values(array_filter((array)Configure::read('Crowd.registration.roles', []), 'is_string'));
        if ($aliases === []) {
            return [];
        }

        /** @var array<\Crowd\Model\Entity\Role> */
        return $this->Roles->find()->where(['alias IN' => $aliases])->all()->toList();
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['email'], __d('crowd', 'This e-mail address is already in use.')));
        $rules->add($rules->isUnique(
            ['username'],
            ['allowMultipleNulls' => true, 'message' => __d('crowd', 'This user name is already taken.')],
        ));

        return $rules;
    }

    /**
     * Users that may sign in, with their roles (and profile).
     *
     * @param \Cake\ORM\Query\SelectQuery<\Crowd\Model\Entity\User> $query Query
     * @return \Cake\ORM\Query\SelectQuery<\Crowd\Model\Entity\User>
     */
    public function findActive(SelectQuery $query): SelectQuery
    {
        return $query
            ->where([$this->aliasField('status') => User::STATUS_ACTIVE])
            ->contain($this->withProfile(['Roles']));
    }

    /**
     * Associations to contain, plus the profile when there is one.
     *
     * @param list<string> $contain Other associations
     * @return list<string>
     */
    public function withProfile(array $contain = []): array
    {
        if ($this->hasAssociation('Profiles')) {
            $contain[] = 'Profiles';
        }

        return $contain;
    }

    /**
     * Changed fields of a patched user's profile, for the log: a new or
     * removed picture counts as "avatar", an empty upload field not at all.
     *
     * @param \Crowd\Model\Entity\User $user Patched user
     * @return list<string>
     */
    public function changedProfileFields(User $user): array
    {
        $profile = $user->profile ?? null;
        if (!$profile instanceof EntityInterface) {
            return [];
        }
        $changed = [];
        foreach ($profile->getDirty() as $field) {
            if ($field === 'avatar_file') {
                $file = $profile->get($field);
                if (!$file instanceof UploadedFileInterface || $file->getError() === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $field = 'avatar';
            } elseif ($field === 'avatar_remove') {
                if (!$profile->get($field) || !$profile->get('avatar')) {
                    continue;
                }
                $field = 'avatar';
            } elseif (in_array($field, ['user_id', 'id'], true)) {
                continue;
            }
            $changed[] = $field;
        }

        return array_values(array_unique($changed));
    }

    /**
     * Active users with a super role, without one user.
     *
     * @param int|null $except User id to leave out
     * @return int
     */
    public function superUserCount(?int $except = null): int
    {
        $query = $this->find()
            ->where([$this->aliasField('status') => User::STATUS_ACTIVE])
            ->matching('Roles', fn(SelectQuery $q): SelectQuery => $q->where(['Roles.is_super' => true]))
            ->distinct([$this->aliasField('id')]);
        if ($except !== null) {
            $query->where([$this->aliasField('id') . ' !=' => $except]);
        }

        return $query->count();
    }

    /**
     * Search for the user list: `q` (e-mail, user name, name), `status`, `role` (id).
     *
     * @param \Cake\ORM\Query\SelectQuery<\Crowd\Model\Entity\User> $query Query
     * @param string|null $q Text
     * @param string|null $status Status
     * @param string|int|null $role Role id
     * @return \Cake\ORM\Query\SelectQuery<\Crowd\Model\Entity\User>
     */
    public function findSearch(
        SelectQuery $query,
        ?string $q = null,
        ?string $status = null,
        int|string|null $role = null,
    ): SelectQuery {
        $query->contain($this->withProfile(['Roles']));
        if ($q !== null && trim($q) !== '') {
            $like = '%' . trim($q) . '%';
            $query->where(['OR' => [
                $this->aliasField('email') . ' LIKE' => $like,
                $this->aliasField('username') . ' LIKE' => $like,
                $this->aliasField('name') . ' LIKE' => $like,
            ]]);
        }
        if ($status !== null && $status !== '') {
            $query->where([$this->aliasField('status') => $status]);
        }
        if ($role !== null && $role !== '') {
            $roleId = (int)$role;
            $query->innerJoinWith('Roles', fn(SelectQuery $q): SelectQuery => $q->where(['Roles.id' => $roleId]));
        }

        return $query;
    }

    /**
     * Active users who are not locked: may sign in with a password.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Crowd\Model\Entity\User> $query Query
     * @return \Cake\ORM\Query\SelectQuery<\Crowd\Model\Entity\User>
     */
    public function findSignIn(SelectQuery $query): SelectQuery
    {
        $field = $this->aliasField('locked_until');

        return $this->findActive($query)
            ->where(['OR' => [$field . ' IS' => null, $field . ' <=' => new DateTime()]]);
    }

    /**
     * Count a failed sign-in for the identity (e-mail address or user name)
     * and lock the account when `Crowd.lockout.attempts` is reached.
     *
     * @param string $identity What was typed in
     * @param int|null $attempts Lock after this many instead of `Crowd.lockout.attempts`
     * @return \Crowd\Model\Entity\User|null The user, if this attempt locked them
     */
    public function recordFailure(string $identity, ?int $attempts = null): ?User
    {
        $identity = trim($identity);
        if ($identity === '') {
            return null;
        }
        $or = [];
        foreach ((array)Configure::read('Crowd.identityFields', ['email']) as $field) {
            $or[$this->aliasField((string)$field)] = $identity;
        }
        /** @var \Crowd\Model\Entity\User|null $user */
        $user = $this->find()->where(['OR' => $or])->first();
        if ($user === null || $user->isLocked()) {
            return null;
        }

        // Counted in the database, not read, added and written back: many
        // attempts at the same time must not slip past the lockout.
        $count = $this->updateQuery();
        $count->set(['failed_logins' => $count->expr('failed_logins + 1')])
            ->where(['id' => $user->id])
            ->execute();
        $attempts ??= (int)Configure::read('Crowd.lockout.attempts', 0);
        if ($attempts <= 0) {
            return null;
        }
        // Only the attempt that reaches the limit locks, once.
        $until = new DateTime((string)Configure::read('Crowd.lockout.duration', '+15 minutes'));
        $lock = $this->updateQuery()
            ->set(['locked_until' => $until, 'failed_logins' => 0])
            ->where(['id' => $user->id, 'failed_logins >=' => $attempts])
            ->execute();
        if ($lock->rowCount() === 0) {
            return null;
        }
        $user->locked_until = $until;
        $user->failed_logins = 0;

        return $user;
    }

    /**
     * Lift a lockout.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return void
     */
    public function unlock(User $user): void
    {
        $this->updateAll(['failed_logins' => 0, 'locked_until' => null], ['id' => $user->id]);
        $user->failed_logins = 0;
        $user->locked_until = null;
    }

    /**
     * Note a successful sign-in.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return void
     */
    public function recordLogin(User $user): void
    {
        $this->updateAll(
            ['last_login' => new DateTime(), 'failed_logins' => 0, 'locked_until' => null],
            ['id' => $user->id],
        );
    }
}
