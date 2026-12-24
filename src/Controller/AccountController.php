<?php
declare(strict_types=1);

namespace Crowd\Controller;

use Authentication\AuthenticationService;
use Authentication\Authenticator\FormAuthenticator;
use Authentication\Identifier\PasswordIdentifier as BasePasswordIdentifier;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Utility\Security;
use Crowd\Auth\CrowdAuthenticationProvider;
use Crowd\CrowdPlugin;
use Crowd\Mailer\UserMailer;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\Token;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\TokensTable;
use Crowd\Model\Table\UsersTable;
use Crowd\TwoFactor\TwoFactor;
use Crowd\Validation\PasswordRules;
use DateTimeImmutable;
use function Cake\I18n\__d;
use function Cake\I18n\__dn;

/**
 * Pages for guests: sign-in (with the second factor), sign-out,
 * registration and its confirmation, password reset, accepting an invitation.
 */
class AccountController extends AppController
{
    protected UsersTable $Users;

    protected TokensTable $Tokens;

    protected TwoFactor $TwoFactor;

    /**
     * Session key of a sign-in that waits for the second factor.
     */
    public const PENDING = 'Crowd.TwoFactor';

    /**
     * Minutes to enter the second factor, wrong codes allowed, e-mails allowed.
     */
    public const PENDING_MINUTES = 10;

    public const PENDING_TRIES = 5;

    public const PENDING_MAILS = 3;

    /**
     * Wrong codes in a row that lock the account when `Crowd.lockout` is
     * switched off: guessing codes stays bounded.
     */
    public const CODE_LOCKOUT_ATTEMPTS = 10;

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->Authentication->allowUnauthenticated([
            'login', 'logout', 'register', 'confirm', 'forgot', 'reset', 'accept', 'verify', 'sendCode',
        ]);
        $this->TwoFactor = new TwoFactor();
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
        // The form of the second factor posts here: only at the sign-in
        // address does "stay signed in" set its cookie. It sends the code
        // alone; a code next to identity or password is ignored, so such a
        // post is a sign-in by password with second factor and counted
        // failures like any other.
        if ($this->request->is('post') && $this->isCodeStep()) {
            return $this->submitCode();
        }
        $result = $this->Authentication->getResult();

        if ($result !== null && $result->isValid()) {
            $target = $this->Authentication->getLoginRedirect()
                ?? (string)Configure::read('Crowd.account.loginRedirect', '/');
            $byPassword = $this->Authentication->getAuthenticationService()->getAuthenticationProvider()
                instanceof FormAuthenticator;
            if ($this->request->is('post') && $byPassword) {
                $user = $this->Authentication->getIdentity()?->getOriginalData();
                if ($user instanceof User) {
                    $this->rehash($user);
                }
                if ($user instanceof User && $this->needsSecondFactor($user)) {
                    return $this->startSecondFactor($user, $target);
                }
                if ($user instanceof User) {
                    $this->Users->recordLogin($user);
                    $this->logEvent(LogEntry::LOGIN, $user);
                }
            }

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
     * The password was right but hashed with older settings (PHP 8.4 raised
     * the bcrypt cost): hash it anew. Sessions on other devices end then,
     * like after a new password.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return void
     */
    protected function rehash(User $user): void
    {
        $service = $this->Authentication->getAuthenticationService();
        $identifier = $service instanceof AuthenticationService ? $service->getIdentificationProvider() : null;
        if (!$identifier instanceof BasePasswordIdentifier || !$identifier->needsPasswordRehash()) {
            return;
        }
        $hash = (new DefaultPasswordHasher())->hash((string)$this->request->getData('password'));
        $this->Users->updateAll(['password' => $hash], ['id' => $user->id]);
        // The middleware stores the identity after this page: with the new hash.
        $user->set('password', $hash, ['setter' => false]);
        $user->setDirty('password', false);
    }

    /**
     * Whether the post comes from the form of the second step: a code and
     * no password step fields.
     *
     * @return bool
     */
    protected function isCodeStep(): bool
    {
        return $this->request->getData('crowd_code') !== null
            && $this->request->getData('identity') === null
            && $this->request->getData('password') === null;
    }

    /**
     * Second step of the sign-in: the code from the authenticator app, a
     * recovery code or a code by e-mail. The form posts to `login`.
     *
     * @return \Cake\Http\Response|null
     */
    public function verify(): ?Response
    {
        $this->request->allowMethod(['get']);
        $user = $this->pendingUser();
        if ($user === null) {
            return $this->restart();
        }
        $pending = (array)$this->request->getSession()->read(self::PENDING);
        $this->set([
            'remember' => !empty($pending['remember']),
            'trustDays' => TwoFactor::trustDays(),
            'mailAllowed' => TwoFactor::mailAllowed() && (int)($pending['mails'] ?? 0) < self::PENDING_MAILS,
            'mailSent' => isset($pending['mail']),
        ]);

        return null;
    }

    /**
     * Sends a sign-in code by e-mail, for when the phone is not at hand.
     *
     * @return \Cake\Http\Response|null
     */
    public function sendCode(): ?Response
    {
        $this->request->allowMethod(['post']);
        if (!TwoFactor::mailAllowed()) {
            throw new NotFoundException();
        }
        $user = $this->pendingUser();
        if ($user === null) {
            return $this->restart();
        }
        $session = $this->request->getSession();
        $pending = (array)$session->read(self::PENDING);
        if ((int)($pending['mails'] ?? 0) >= self::PENDING_MAILS) {
            $this->Flash->error(__d('crowd', 'No more codes by e-mail for this sign-in. Please start again.'));

            return $this->redirect(['action' => 'verify']);
        }
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $pending['mail'] = $this->mailHash($code);
        $pending['mails'] = (int)($pending['mails'] ?? 0) + 1;
        $session->write(self::PENDING, $pending);
        (new UserMailer())->send('twoFactorCode', [$user, $code]);
        $this->logEvent(LogEntry::TWO_FACTOR_MAIL, null, $user->email);
        $this->Flash->success(__d('crowd', 'We sent a code to your e-mail address. It works for a few minutes.'));

        return $this->redirect(['action' => 'verify']);
    }

    /**
     * Sign out and go to `Crowd.account.logoutRedirect`.
     *
     * @return \Cake\Http\Response|null
     */
    public function logout(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        $signedIn = (bool)$this->Authentication->getResult()?->isValid();
        // Only a POST signs out: a link or picture on another site must not.
        // GET shows a button for it.
        if ($this->request->is('get')) {
            if (!$signedIn) {
                return $this->redirect((string)Configure::read('Crowd.account.logoutRedirect', '/'));
            }

            return null;
        }
        if ($signedIn) {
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
     * Whether this sign-in needs the second factor: switched on, and the
     * browser not trusted.
     *
     * @param \Crowd\Model\Entity\User $user User who gave the right password
     * @return bool
     */
    protected function needsSecondFactor(User $user): bool
    {
        if (!TwoFactor::available() || !$user->hasTwoFactor()) {
            return false;
        }
        $token = $this->request->getCookie(TwoFactor::cookieName());

        return !$this->TwoFactor->isTrusted($user, is_string($token) ? $token : null);
    }

    /**
     * The password was right: undo the sign-in until the second factor is in.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @param string $target Where to go afterwards
     * @return \Cake\Http\Response|null
     */
    protected function startSecondFactor(User $user, string $target): ?Response
    {
        $remember = !empty($this->request->getData('remember_me'));
        $this->Authentication->logout();
        $this->request->getSession()->write(self::PENDING, [
            'id' => $user->id,
            'at' => time(),
            'redirect' => $target,
            'remember' => $remember,
            'tries' => 0,
            'mails' => 0,
        ]);

        return $this->redirect(['action' => 'verify']);
    }

    /**
     * Checks the code of the second step and finishes the sign-in.
     *
     * @return \Cake\Http\Response|null
     */
    protected function submitCode(): ?Response
    {
        $user = $this->pendingUser();
        if ($user === null) {
            return $this->restart();
        }
        $session = $this->request->getSession();
        $pending = (array)$session->read(self::PENDING);
        $code = trim((string)$this->request->getData('crowd_code'));

        $kind = $code === '' ? null : $this->TwoFactor->check($user, $code);
        $mailHash = $pending['mail'] ?? null;
        if ($kind === null && is_string($mailHash) && preg_match('/^\d{6}$/', $code)) {
            $kind = hash_equals($mailHash, $this->mailHash($code)) ? 'mail' : null;
        }
        if ($kind === null) {
            $pending['tries'] = (int)($pending['tries'] ?? 0) + 1;
            $this->logEvent(LogEntry::TWO_FACTOR_FAILED, null, $user->email);
            // Each wrong code counts in the account, not only in the session:
            // a new password step must not give fresh tries.
            $attempts = (int)Configure::read('Crowd.lockout.attempts', 0);
            $locked = $this->Users->recordFailure(
                $user->email,
                $attempts > 0 ? $attempts : self::CODE_LOCKOUT_ATTEMPTS,
            );
            if ($locked !== null) {
                $this->logEvent(LogEntry::USER_LOCKED, null, $locked->email, [
                    'until' => $locked->locked_until?->format('Y-m-d H:i:s'),
                ]);
            }
            if ($locked !== null || $pending['tries'] >= self::PENDING_TRIES) {
                $session->delete(self::PENDING);
                $this->Flash->error(__d('crowd', 'Too many wrong codes. Please sign in again.'));

                return $this->redirect(['action' => 'login']);
            }
            $session->write(self::PENDING, $pending);
            $this->Flash->error(__d('crowd', 'The code is not correct.'));

            return $this->redirect(['action' => 'verify']);
        }

        $session->delete(self::PENDING);
        $this->Authentication->setIdentity($user);
        $this->Users->recordLogin($user);
        $this->logEvent(LogEntry::LOGIN, $user, null, ['second_factor' => $kind]);
        if ($kind === TwoFactor::RECOVERY) {
            $left = $this->TwoFactor->recoveryLeft($user);
            $this->logEvent(LogEntry::TWO_FACTOR_RECOVERY_USED, $user, $user->email, ['left' => $left]);
            $this->Flash->info(__dn(
                'crowd',
                'You used a recovery code. {0} code is left; you can make new ones in your profile.',
                'You used a recovery code. {0} codes are left; you can make new ones in your profile.',
                $left,
                $left,
            ));
        }
        if (!empty($this->request->getData('trust')) && TwoFactor::trustDays() > 0) {
            $this->trustBrowser($user);
        }

        return $this->redirect((string)($pending['redirect'] ?? '/'));
    }

    /**
     * Sets the cookie of a trusted browser.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return void
     */
    protected function trustBrowser(User $user): void
    {
        $token = $this->TwoFactor->trust($user, TwoFactor::label($this->request->getHeaderLine('User-Agent')));
        $this->response = $this->response->withCookie(Cookie::create(TwoFactor::cookieName(), $token, [
            'expires' => new DateTimeImmutable('+' . TwoFactor::trustDays() . ' days'),
            'path' => $this->request->getAttribute('webroot') ?: '/',
            'secure' => CrowdAuthenticationProvider::isHttps($this->request),
            'httponly' => true,
            'samesite' => 'Lax',
        ]));
    }

    /**
     * The user of a sign-in waiting for the second factor, or null (none,
     * too old, account no longer active).
     *
     * @return \Crowd\Model\Entity\User|null
     */
    protected function pendingUser(): ?User
    {
        $session = $this->request->getSession();
        $pending = $session->read(self::PENDING);
        if (!is_array($pending) || (int)($pending['at'] ?? 0) < time() - self::PENDING_MINUTES * 60) {
            $session->delete(self::PENDING);

            return null;
        }
        /** @var \Crowd\Model\Entity\User|null $user */
        $user = $this->Users->find('signIn')->where(['Users.id' => (int)($pending['id'] ?? 0)])->first();
        if ($user === null || !$user->hasTwoFactor()) {
            $session->delete(self::PENDING);

            return null;
        }

        return $user;
    }

    /**
     * Back to the sign-in form, the waiting sign-in is gone.
     *
     * @return \Cake\Http\Response|null
     */
    protected function restart(): ?Response
    {
        $this->Flash->error(__d('crowd', 'Please sign in again.'));

        return $this->redirect(['action' => 'login']);
    }

    /**
     * @param string $code Code from the e-mail
     * @return string
     */
    protected function mailHash(string $code): string
    {
        return hash_hmac('sha256', $code, Security::getSalt() . '|crowd-mail-code');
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
