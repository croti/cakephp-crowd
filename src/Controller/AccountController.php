<?php
declare(strict_types=1);

namespace Crowd\Controller;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Crowd\CrowdPlugin;
use Crowd\Mailer\UserMailer;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\Token;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\TokensTable;
use Crowd\Model\Table\UsersTable;
use Crowd\Validation\PasswordRules;
use function Cake\I18n\__d;

/**
 * Pages for guests: sign-in, sign-out, registration and its confirmation,
 * password reset, accepting an invitation.
 */
class AccountController extends AppController
{
    protected UsersTable $Users;

    protected TokensTable $Tokens;

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->Authentication->allowUnauthenticated([
            'login', 'logout', 'register', 'confirm', 'forgot', 'reset', 'accept',
        ]);
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->fetchTable('Crowd.Users');
        $this->Users = $users;
        /** @var \Crowd\Model\Table\TokensTable $tokens */
        $tokens = $this->fetchTable('Crowd.Tokens');
        $this->Tokens = $tokens;
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);
        $this->viewBuilder()->setLayout(CrowdPlugin::layout('account'));
        $this->set('registrationOpen', CrowdPlugin::registrationOpen());
    }

    /**
     * Sign-in form. Users who are signed in already go on at once.
     *
     * @return \Cake\Http\Response|null
     */
    public function login(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        $result = $this->Authentication->getResult();

        if ($result !== null && $result->isValid()) {
            if ($this->request->is('post')) {
                $user = $this->Authentication->getIdentity()?->getOriginalData();
                if ($user instanceof User) {
                    $this->Users->recordLogin($user);
                    $this->logEvent(LogEntry::LOGIN, $user);
                }
            }
            $target = $this->Authentication->getLoginRedirect()
                ?? (string)Configure::read('Crowd.account.loginRedirect', '/');

            return $this->redirect($target);
        }

        if ($this->request->is('post')) {
            $identity = trim((string)$this->request->getData('identity'));
            $this->logEvent(LogEntry::LOGIN_FAILED, null, $identity);
            $locked = $this->Users->recordFailure($identity);
            if ($locked !== null) {
                $this->logEvent(LogEntry::USER_LOCKED, null, $locked->email, [
                    'until' => $locked->locked_until?->format('Y-m-d H:i:s'),
                ]);
            }
            // The same answer for unknown, wrong and locked: it tells nobody
            // which addresses exist.
            $this->Flash->error(__d('crowd', 'The e-mail address, user name or password is not correct.'));
            if ((int)Configure::read('Crowd.lockout.attempts', 0) > 0) {
                $this->Flash->info(__d(
                    'crowd',
                    'After several failed attempts an account is locked for a while. "Forgot password" unlocks it.',
                ));
            }
        }
        $this->set('remember', is_string(Configure::read('Crowd.remember.cookie')));

        return null;
    }

    /**
     * Sign out and go to `Crowd.account.logoutRedirect`.
     *
     * @return \Cake\Http\Response|null
     */
    public function logout(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        if ($this->Authentication->getResult()?->isValid()) {
            $user = $this->Authentication->getIdentity()?->getOriginalData();
            $this->logEvent(LogEntry::LOGOUT, $user instanceof User ? $user : null);
            $this->Authentication->logout();
            $this->Flash->success(__d('crowd', 'You are signed out.'));
        }

        return $this->redirect((string)Configure::read('Crowd.account.logoutRedirect', '/'));
    }

    /**
     * Registration, when `Crowd.registration.mode` is 'open' or 'both'.
     *
     * @return \Cake\Http\Response|null
     */
    public function register(): ?Response
    {
        if (!CrowdPlugin::registrationOpen()) {
            throw new NotFoundException();
        }
        $user = $this->Users->newEmptyEntity();

        if ($this->request->is('post')) {
            $user = $this->Users->register((array)$this->request->getData());
            if (!$user->hasErrors()) {
                $this->logEvent(LogEntry::REGISTERED, null, $user->email);
                if ($user->status === User::STATUS_PENDING) {
                    $this->send('confirmEmail', $user, Token::CONFIRM_EMAIL);
                    $this->Flash->success(__d(
                        'crowd',
                        'Almost done: we sent you an e-mail. Open its link to confirm your address.',
                    ));
                } else {
                    $this->Flash->success(__d('crowd', 'Your account is ready. Please sign in.'));
                }

                return $this->redirect(['action' => 'login']);
            }
            $this->Flash->error(__d('crowd', 'Please check your entries.'));
        }
        $this->set('user', $user);

        return null;
    }

    /**
     * Link from the confirmation e-mail: activate the account.
     *
     * @param string $token Plain token
     * @return \Cake\Http\Response|null
     */
    public function confirm(string $token): ?Response
    {
        $this->request->allowMethod(['get']);
        $found = $this->Tokens->findValid($token, Token::CONFIRM_EMAIL);
        if ($found === null || $found->user->status !== User::STATUS_PENDING) {
            $this->Flash->error(__d('crowd', 'This link is not valid any more.'));

            return $this->redirect(['action' => 'login']);
        }

        $this->Users->updateAll(['status' => User::STATUS_ACTIVE], ['id' => $found->user_id]);
        $this->Tokens->useUp($found);
        $this->logEvent(LogEntry::EMAIL_CONFIRMED, null, $found->user->email);
        $this->Flash->success(__d('crowd', 'Your e-mail address is confirmed. Please sign in.'));

        return $this->redirect(['action' => 'login']);
    }

    /**
     * "Forgot password": sends a reset link to active users. The answer is
     * the same whether the address exists or not.
     *
     * @return \Cake\Http\Response|null
     */
    public function forgot(): ?Response
    {
        if ($this->request->is('post')) {
            $email = trim((string)$this->request->getData('email'));
            /** @var \Crowd\Model\Entity\User|null $user */
            $user = $email === '' ? null : $this->Users->find('active')->where(['Users.email' => $email])->first();
            if ($user !== null) {
                $this->send('passwordReset', $user, Token::PASSWORD_RESET);
            }
            $this->Flash->success(__d(
                'crowd',
                'If the address belongs to an account, we sent a link to choose a new password.',
            ));

            return $this->redirect(['action' => 'login']);
        }

        return null;
    }

    /**
     * Link from the reset e-mail: choose a new password.
     *
     * @param string $token Plain token
     * @return \Cake\Http\Response|null
     */
    public function reset(string $token): ?Response
    {
        return $this->choosePassword($token, Token::PASSWORD_RESET);
    }

    /**
     * Link from the invitation: choose a password (and a name), which
     * activates the account and signs the user in.
     *
     * @param string $token Plain token
     * @return \Cake\Http\Response|null
     */
    public function accept(string $token): ?Response
    {
        return $this->choosePassword($token, Token::INVITATION);
    }

    /**
     * Shared form of `reset` and `accept`.
     *
     * @param string $token Plain token
     * @param string $type Token type
     * @return \Cake\Http\Response|null
     */
    protected function choosePassword(string $token, string $type): ?Response
    {
        $found = $this->Tokens->findValid($token, $type);
        $expected = $type === Token::INVITATION ? User::STATUS_PENDING : User::STATUS_ACTIVE;
        if ($found === null || $found->user->status !== $expected) {
            $this->Flash->error(__d('crowd', 'This link is not valid any more.'));

            return $this->redirect(['action' => $type === Token::INVITATION ? 'login' : 'forgot']);
        }
        $user = $found->user;

        if ($this->request->is(['post', 'put'])) {
            $fields = $type === Token::INVITATION ? ['password', 'name'] : ['password'];
            $data = (array)$this->request->getData();
            $data[PasswordRules::PERSONAL] = [$user->email, $user->username, $user->name];
            $user = $this->Users->patchEntity($user, $data, [
                'validate' => 'password',
                'fields' => $fields,
            ]);
            if ($type === Token::INVITATION) {
                $user->status = User::STATUS_ACTIVE;
            }
            if ($this->Users->save($user)) {
                $this->Tokens->useUp($found);
                $this->Users->unlock($user);
                $this->logEvent(
                    $type === Token::INVITATION ? LogEntry::INVITATION_ACCEPTED : LogEntry::PASSWORD_RESET,
                    $user,
                    $user->email,
                );
                if ($type === Token::INVITATION) {
                    $this->Authentication->setIdentity($user);
                    $this->Users->recordLogin($user);
                    $this->Flash->success(__d('crowd', 'Welcome! Your account is ready.'));

                    return $this->redirect((string)Configure::read('Crowd.account.loginRedirect', '/'));
                }
                $this->Flash->success(__d('crowd', 'Your new password is set. Please sign in.'));

                return $this->redirect(['action' => 'login']);
            }
            $this->Flash->error(__d('crowd', 'Please check your entries.'));
        }

        $this->set(['user' => $user, 'invitation' => $type === Token::INVITATION]);
        $this->viewBuilder()->setTemplate('choose_password');

        return null;
    }

    /**
     * Issue a token and send the e-mail with its link.
     *
     * @param string $action Mailer action
     * @param \Crowd\Model\Entity\User $user Recipient
     * @param string $type Token type
     * @return void
     */
    protected function send(string $action, User $user, string $type): void
    {
        (new UserMailer())->send($action, [$user, $this->Tokens->issue($user, $type)]);
    }
}
