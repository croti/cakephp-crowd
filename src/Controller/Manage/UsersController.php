<?php
declare(strict_types=1);

namespace Crowd\Controller\Manage;

use Cake\Core\Configure;
use Cake\Http\Response;
use Crowd\Auth\SessionAuthenticator;
use Crowd\CrowdPlugin;
use Crowd\Mailer\UserMailer;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\Role;
use Crowd\Model\Entity\Token;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use Crowd\TwoFactor\TwoFactor;
use Throwable;
use function Cake\I18n\__d;

/**
 * Users: list and search, create, invite, edit, block, delete, send a
 * link, sign in as the user.
 *
 * Rules on top of the permission matrix: only super users touch super
 * users and hand out super roles; nobody blocks, deletes or signs in as
 * themselves; the last active super user stays.
 */
class UsersController extends AppController
{
    protected UsersTable $Users;

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->fetchTable('Crowd.Users');
        $this->Users = $users;
    }

    /**
     * List with search (`q`), status and role filter.
     *
     * @return void
     */
    public function index(): void
    {
        $q = (string)$this->request->getQuery('q', '');
        $status = (string)$this->request->getQuery('status', '');
        $role = (string)$this->request->getQuery('role', '');
        $query = $this->Users->find('search', q: $q, status: $status, role: $role);

        $users = $this->paginate($query, [
            'sortableFields' => ['email', 'username', 'name', 'status', 'last_login', 'created'],
            'order' => ['Users.created' => 'desc'],
        ]);
        $roles = $this->Users->Roles->find('list')->orderBy(['name' => 'asc'])->toArray();

        $this->set(compact('users', 'roles', 'q', 'status', 'role'));
        $this->set('invitationsOn', CrowdPlugin::invitationsOn());
    }

    /**
     * Create a user with a password.
     *
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $user = $this->Users->newEmptyEntity();
        if ($this->request->is('post')) {
            $user = $this->Users->newEntity($this->userData(null), $this->patchOptions());
            if ($this->checkSuper($user, null) && $this->Users->save($user)) {
                $this->audit(LogEntry::USER_CREATED, $user->email);
                $this->Flash->success(__d('crowd', 'The user {0} is created.', $user->display_name));

                return $this->redirect(['action' => 'edit', $user->id]);
            }
            $this->Flash->error(__d('crowd', 'Please check your entries.'));
        }
        $this->set('user', $user);
        $this->set('roles', $this->roleOptions());
        $this->render('form');

        return null;
    }

    /**
     * Invite a person by e-mail: they choose their password.
     *
     * @return \Cake\Http\Response|null
     */
    public function invite(): ?Response
    {
        $user = $this->Users->newEmptyEntity();
        if ($this->request->is('post')) {
            $ids = $this->allowedRoleIds((array)$this->request->getData('roles._ids'));
            $roles = $ids === [] ? [] : $this->Users->Roles->find()->where(['id IN' => $ids])->all()->toList();
            /** @var array<\Crowd\Model\Entity\Role> $roles */
            $user = $this->Users->invite((array)$this->request->getData(), $roles);
            if (!$user->hasErrors()) {
                $this->mail($user, Token::INVITATION);
                $this->audit(LogEntry::INVITED, $user->email);
                $this->Flash->success(__d('crowd', 'The invitation to {0} is sent.', $user->email));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__d('crowd', 'Please check your entries.'));
        }
        $this->set('user', $user);
        $this->set('roles', $this->roleOptions());

        return null;
    }

    /**
     * Edit a user; an empty password keeps the old one. With a profile
     * table (`Crowd.profile.table`) its fields are edited here too, in the
     * element `Crowd.profile.element` (with `manage` true).
     *
     * @param string $id User id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        $user = $this->Users->get($id, contain: $this->Users->withProfile(['Roles']));
        if (!$this->mayTouch($user)) {
            return $this->redirect(['action' => 'index']);
        }
        if ($this->request->is(['post', 'put', 'patch'])) {
            $before = $this->snapshot($user);
            $options = $this->patchOptions();
            if ($this->Users->hasAssociation('Profiles')) {
                $options['fields'][] = 'profile';
                // The public page is the person's own choice.
                $options['associated']['Profiles'] = ['accessibleFields' => ['public' => false]];
            }
            $user = $this->Users->patchEntity($user, $this->userData($user), $options);
            $changes = $this->changes($before, $this->snapshot($user));
            $profile = $this->Users->changedProfileFields($user);
            if ($profile !== []) {
                $changes['profile'] = $profile;
            }
            if ($this->checkSuper($user, $before) && $this->Users->save($user)) {
                // A new password of one's own: this session goes on, other
                // devices are signed out.
                if ($user->id === $this->me()->id && isset($changes['password'])) {
                    SessionAuthenticator::restamp($this->request->getSession(), $user);
                }
                if ($changes !== []) {
                    $this->audit(LogEntry::USER_CHANGED, $user->email, $changes);
                }
                $this->Flash->success(__d('crowd', 'The user {0} is saved.', $user->display_name));

                return $this->redirect(['action' => 'edit', $user->id]);
            }
            $this->Flash->error(__d('crowd', 'Please check your entries.'));
        }

        /** @var \Crowd\Model\Table\LogTable $log */
        $log = $this->fetchTable('Crowd.Log');
        $history = $log->find('search')
            ->where(['OR' => ['Log.user_id' => $user->id, 'Log.target' => $user->email]])
            ->limit(10)
            ->all();

        $this->set(compact('user', 'history'));
        $this->set('roles', $this->roleOptions());
        $this->set('isMe', $user->id === $this->me()->id);
        $this->render('form');

        return null;
    }

    /**
     * Block or unblock (POST).
     *
     * @param string $id User id
     * @return \Cake\Http\Response|null
     */
    public function block(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $user = $this->Users->get($id, contain: ['Roles']);
        if (!$this->mayTouch($user, true)) {
            return $this->redirect(['action' => 'edit', $id]);
        }
        $blocking = $user->status !== User::STATUS_BLOCKED;
        if ($blocking && $this->isLastSuper($user)) {
            $this->Flash->error(__d('crowd', 'This is the last active super user.'));

            return $this->redirect(['action' => 'edit', $id]);
        }
        $user->status = $blocking ? User::STATUS_BLOCKED : User::STATUS_ACTIVE;
        $this->Users->saveOrFail($user);
        $this->audit($blocking ? LogEntry::USER_BLOCKED : LogEntry::USER_UNBLOCKED, $user->email);
        $this->Flash->success($blocking
            ? __d('crowd', '{0} is blocked and signed out.', $user->display_name)
            : __d('crowd', '{0} may sign in again.', $user->display_name));

        return $this->redirect(['action' => 'edit', $id]);
    }

    /**
     * Lift a lockout after failed sign-ins (POST).
     *
     * @param string $id User id
     * @return \Cake\Http\Response|null
     */
    public function unlock(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $user = $this->Users->get($id, contain: ['Roles']);
        if (!$this->mayTouch($user)) {
            return $this->redirect(['action' => 'index']);
        }
        $this->Users->unlock($user);
        $this->audit(LogEntry::USER_UNLOCKED, $user->email);
        $this->Flash->success(__d('crowd', '{0} may sign in again.', $user->display_name));

        return $this->redirect(['action' => 'edit', $id]);
    }

    /**
     * Switch off a user's second factor, e.g. phone and recovery codes lost
     * (POST). The user signs in with the password and may set it up again.
     *
     * @param string $id User id
     * @return \Cake\Http\Response|null
     */
    public function resetTwoFactor(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $user = $this->Users->get($id, contain: ['Roles']);
        if (!$this->mayTouch($user)) {
            return $this->redirect(['action' => 'index']);
        }
        (new TwoFactor())->disable($user);
        $this->audit(LogEntry::TWO_FACTOR_RESET, $user->email);
        $this->Flash->success(__d('crowd', 'Two-factor sign-in of {0} is off.', $user->display_name));

        return $this->redirect(['action' => 'edit', $id]);
    }

    /**
     * Delete (POST).
     *
     * @param string $id User id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $user = $this->Users->get($id, contain: ['Roles']);
        if (!$this->mayTouch($user, true)) {
            return $this->redirect(['action' => 'edit', $id]);
        }
        if ($this->isLastSuper($user)) {
            $this->Flash->error(__d('crowd', 'This is the last active super user.'));

            return $this->redirect(['action' => 'edit', $id]);
        }
        $this->Users->deleteOrFail($user);
        $this->audit(LogEntry::USER_DELETED, $user->email);
        $this->Flash->success(__d('crowd', 'The user {0} is deleted.', $user->display_name));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Send the link that fits (POST): the invitation again for invited
     * users, the confirmation for unconfirmed ones, else a password reset.
     *
     * @param string $id User id
     * @return \Cake\Http\Response|null
     */
    public function sendLink(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $user = $this->Users->get($id, contain: ['Roles']);
        if (!$this->mayTouch($user)) {
            return $this->redirect(['action' => 'index']);
        }
        if ($user->status === User::STATUS_BLOCKED) {
            $this->Flash->error(__d('crowd', 'Unblock the user first.'));

            return $this->redirect(['action' => 'edit', $id]);
        }
        $type = Token::PASSWORD_RESET;
        if ($user->status === User::STATUS_PENDING) {
            $type = $user->password === null ? Token::INVITATION : Token::CONFIRM_EMAIL;
        }
        $this->mail($user, $type);
        $this->audit(LogEntry::LINK_SENT, $user->email, ['type' => $type]);
        $this->Flash->success(match ($type) {
            Token::INVITATION => __d('crowd', 'The invitation is sent again.'),
            Token::CONFIRM_EMAIL => __d('crowd', 'The confirmation link is sent again.'),
            default => __d('crowd', 'A link to set a new password is sent.'),
        });

        return $this->redirect(['action' => 'edit', $id]);
    }

    /**
     * Sign in as the user (POST), to see what they see. The profile page
     * leads back.
     *
     * @param string $id User id
     * @return \Cake\Http\Response|null
     */
    public function impersonate(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $user = $this->Users->get($id, contain: ['Roles']);
        if (!$this->mayTouch($user, true)) {
            return $this->redirect(['action' => 'edit', $id]);
        }
        if ($user->status !== User::STATUS_ACTIVE) {
            $this->Flash->error(__d('crowd', 'Only active users can be impersonated.'));

            return $this->redirect(['action' => 'edit', $id]);
        }
        try {
            $this->Authentication->impersonate($user);
        } catch (Throwable) {
            $this->Flash->error(__d(
                'crowd',
                'Impersonation is not possible right now. Reload the page and try again.',
            ));

            return $this->redirect(['action' => 'edit', $id]);
        }
        $this->audit(LogEntry::IMPERSONATION_STARTED, $user->email);
        $this->Flash->success(__d(
            'crowd',
            'You see the site as {0} now. Your profile page leads back.',
            $user->display_name,
        ));

        return $this->redirect((string)Configure::read('Crowd.account.loginRedirect', '/'));
    }

    /**
     * Whether the signed-in user may change this user; flashes why not.
     *
     * @param \Crowd\Model\Entity\User $user Target
     * @param bool $notMe Also refuse the signed-in user themselves
     * @return bool
     */
    protected function mayTouch(User $user, bool $notMe = false): bool
    {
        $me = $this->me();
        if ($notMe && $user->id === $me->id) {
            $this->Flash->error(__d('crowd', 'You cannot do this to yourself.'));

            return false;
        }
        if ($user->isSuper() && !$me->isSuper()) {
            $this->Flash->error(__d('crowd', 'Only super users may change super users.'));

            return false;
        }

        return true;
    }

    /**
     * Whether the user is the only active super user.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return bool
     */
    protected function isLastSuper(User $user): bool
    {
        return $user->status === User::STATUS_ACTIVE
            && $user->isSuper()
            && $this->Users->superUserCount($user->id) === 0;
    }

    /**
     * After patching: keep one active super user. Adds an error and returns
     * false when the change would remove the last one.
     *
     * @param \Crowd\Model\Entity\User $user Patched user
     * @param array<string, mixed>|null $before Snapshot before; null for new users
     * @return bool
     */
    protected function checkSuper(User $user, ?array $before): bool
    {
        if ($before === null || !$before['super'] || $before['status'] !== User::STATUS_ACTIVE) {
            return true;
        }
        $roles = $user->roles ?? [];
        $stillSuper = array_filter($roles, fn(Role $role): bool => $role->is_super) !== [];
        if ($stillSuper && $user->status === User::STATUS_ACTIVE) {
            return true;
        }
        if ($this->Users->superUserCount($user->id) > 0) {
            return true;
        }
        $user->setError('roles', [__d('crowd', 'This is the last active super user.')]);

        return false;
    }

    /**
     * Form data with only the allowed roles; an empty password is dropped.
     *
     * @param \Crowd\Model\Entity\User|null $user Edited user; null for new ones
     * @return array<string, mixed>
     */
    protected function userData(?User $user): array
    {
        $data = (array)$this->request->getData();
        if ($user !== null && (string)($data['password'] ?? '') === '') {
            unset($data['password']);
        }
        $ids = $this->allowedRoleIds((array)($data['roles']['_ids'] ?? []));
        if ($user !== null && !$this->me()->isSuper()) {
            // Keep super roles the user has (only reachable by super users anyway).
            foreach ($user->roles ?? [] as $role) {
                if ($role->is_super) {
                    $ids[] = $role->id;
                }
            }
        }
        $data['roles'] = ['_ids' => array_values(array_unique($ids))];
        if ($user !== null && $user->id === $this->me()->id) {
            unset($data['status']);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    protected function patchOptions(): array
    {
        return [
            'fields' => ['email', 'username', 'name', 'password', 'status', 'roles'],
            'accessibleFields' => ['status' => true, 'roles' => true],
            'associated' => ['Roles' => ['onlyIds' => true]],
        ];
    }

    /**
     * Role ids the signed-in user may hand out.
     *
     * @param array<mixed> $ids Submitted ids
     * @return list<int>
     */
    protected function allowedRoleIds(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $query = $this->Users->Roles->find()->select(['id'])->where(['id IN' => $ids]);
        if (!$this->me()->isSuper()) {
            $query->where(['is_super' => false]);
        }

        return array_values(array_map(intval(...), $query->all()->extract('id')->toList()));
    }

    /**
     * Roles for the form: all for super users, others without super roles.
     *
     * @return array<int, string>
     */
    protected function roleOptions(): array
    {
        $query = $this->Users->Roles->find('list')->orderBy(['name' => 'asc']);
        if (!$this->me()->isSuper()) {
            $query->where(['is_super' => false]);
        }

        /** @var array<int, string> */
        return $query->toArray();
    }

    /**
     * @param \Crowd\Model\Entity\User $user User
     * @return array<string, mixed>
     */
    protected function snapshot(User $user): array
    {
        $roles = array_map(fn(Role $role): string => $role->alias, $user->roles ?? []);
        sort($roles);

        return [
            'email' => $user->email,
            'username' => $user->username,
            'name' => $user->name,
            'status' => $user->status,
            'roles' => implode(', ', $roles),
            'password' => $user->isDirty('password') ? 'new' : '',
            'super' => $user->isSuper(),
        ];
    }

    /**
     * What changed, for the log (never the password itself).
     *
     * @param array<string, mixed> $before Before
     * @param array<string, mixed> $after After
     * @return array<string, mixed>
     */
    protected function changes(array $before, array $after): array
    {
        $changes = [];
        foreach (['email', 'username', 'name', 'status', 'roles'] as $field) {
            if ($before[$field] !== $after[$field]) {
                $changes[$field] = ['from' => $before[$field], 'to' => $after[$field]];
            }
        }
        if ($after['password'] === 'new') {
            $changes['password'] = 'changed';
        }

        return $changes;
    }

    /**
     * @param \Crowd\Model\Entity\User $user Recipient
     * @param string $type Token type
     * @return void
     */
    protected function mail(User $user, string $type): void
    {
        /** @var \Crowd\Model\Table\TokensTable $tokens */
        $tokens = $this->fetchTable('Crowd.Tokens');
        $action = match ($type) {
            Token::INVITATION => 'invitation',
            Token::CONFIRM_EMAIL => 'confirmEmail',
            default => 'passwordReset',
        };
        (new UserMailer())->send($action, [$user, $tokens->issue($user, $type)]);
    }
}
