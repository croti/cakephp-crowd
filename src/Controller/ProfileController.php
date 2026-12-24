<?php
declare(strict_types=1);

namespace Crowd\Controller;

use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Core\App;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Utility\Inflector;
use Crowd\Auth\SessionAuthenticator;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use Crowd\TwoFactor\Totp;
use Crowd\TwoFactor\TwoFactor;
use Crowd\Validation\PasswordRules;
use function Cake\I18n\__d;
use function Cake\I18n\__dn;

/**
 * The signed-in user's own profile, password and second factor.
 */
class ProfileController extends AppController
{
    protected UsersTable $Users;

    protected TwoFactor $TwoFactor;

    /**
     * Session keys: the secret while setting up, recovery codes to show once.
     */
    public const SETUP = 'Crowd.TwoFactorSetup';

    public const CODES = 'Crowd.TwoFactorCodes';

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->TwoFactor = new TwoFactor();
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->fetchTable('Crowd.Users');
        $this->Users = $users;
    }

    /**
     * The layout (see `CrowdPlugin::profileLayout()`); Crowd's templates
     * for a subclass in the app that has none of its own.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);
        $layout = CrowdPlugin::profileLayout();
        if ($layout !== null) {
            $this->viewBuilder()->setLayout($layout);
        }
        // For the header of Crowd's own layout.
        $me = $this->Authentication->getIdentity()?->getOriginalData();
        $this->set('crowdMe', $me instanceof User ? $me : null);
        $this->useCrowdTemplates();
    }

    /**
     * Account data (name, user name, e-mail address, language) and the
     * profile (`Crowd.profile.table`), plus the sections other plugins and
     * the app add (event `Crowd.Profile.sections`). A new e-mail address
     * needs the current password.
     *
     * Events around saving: `Crowd.Profile.beforeSave` (data `user`,
     * `data`; to refuse, set an error and stop the event or set its result
     * to false) and `Crowd.Profile.afterSave` (same data; in the
     * transaction, stopping it or the result false rolls back).
     *
     * @return \Cake\Http\Response|null
     */
    public function index(): ?Response
    {
        $user = $this->Users->get($this->userId(), contain: $this->Users->withProfile());

        if ($this->request->is(['post', 'put', 'patch'])) {
            $data = (array)$this->request->getData();
            $emailChanged = isset($data['email']) && trim((string)$data['email']) !== $user->email;
            $user = $this->Users->patchEntity($user, $data, $this->patchOptions());
            if ($emailChanged && !$this->checkPassword($user, (string)($data['current_password'] ?? ''))) {
                $user->setError('current_password', __d(
                    'crowd',
                    'Please enter your current password to change the e-mail address.',
                ));
            }
            $changed = $this->changedFields($user);
            if (!$user->hasErrors() && $this->save($user, $data)) {
                if ($changed !== []) {
                    $this->logEvent(LogEntry::PROFILE_CHANGED, $user, $user->email, ['fields' => $changed]);
                }
                $this->Flash->success(__d('crowd', 'Your profile is saved.'));

                return $this->redirect(CrowdPlugin::profileUrl());
            }
            $this->Flash->error(__d('crowd', 'Please check your entries.'));
        }
        $this->set('user', $user);
        $this->set('impersonating', $this->impersonating());
        $this->set('sections', $this->sections($user));

        return null;
    }

    /**
     * Options for patching the user from the profile form: the account
     * fields a user may change, and the profile.
     *
     * @return array<string, mixed>
     */
    protected function patchOptions(): array
    {
        $options = ['fields' => ['name', 'username', 'email', 'locale']];
        if ($this->Users->hasAssociation('Profiles')) {
            $options['fields'][] = 'profile';
            $options['associated'] = ['Profiles'];
        }

        return $options;
    }

    /**
     * Changed fields for the log, profile fields as "profile.bio".
     *
     * @param \Crowd\Model\Entity\User $user Patched user
     * @return list<string>
     */
    protected function changedFields(User $user): array
    {
        $changed = array_values(array_diff($user->getDirty(), ['profile']));
        foreach ($this->Users->changedProfileFields($user) as $field) {
            $changed[] = 'profile.' . $field;
        }

        return $changed;
    }

    /**
     * Save with the events `Crowd.Profile.beforeSave` and
     * `Crowd.Profile.afterSave`, in one transaction.
     *
     * @param \Crowd\Model\Entity\User $user Patched user
     * @param array<string, mixed> $data Form data
     * @return bool
     */
    protected function save(User $user, array $data): bool
    {
        $before = $this->dispatchEvent('Crowd.Profile.beforeSave', ['user' => $user, 'data' => $data]);
        if ($before->isStopped() || $before->getResult() === false || $user->hasErrors()) {
            return false;
        }

        return (bool)$this->Users->getConnection()->transactional(function () use ($user, $data): bool {
            if (!$this->Users->save($user, ['atomic' => false])) {
                return false;
            }
            $after = $this->dispatchEvent('Crowd.Profile.afterSave', ['user' => $user, 'data' => $data]);

            return !$after->isStopped() && $after->getResult() !== false;
        });
    }

    /**
     * More parts of the form: listeners of `Crowd.Profile.sections` add
     * `['title' => …, 'element' => 'Plugin.name', 'data' => [...]]` to the
     * event data `sections` (`$event->setData('sections', [...])`).
     *
     * @param \Crowd\Model\Entity\User $user User
     * @return list<array{title: string|null, element: string, data: array<string, mixed>}>
     */
    protected function sections(User $user): array
    {
        $event = $this->dispatchEvent('Crowd.Profile.sections', ['user' => $user, 'sections' => []]);
        $sections = [];
        foreach ((array)$event->getData('sections') as $section) {
            if (!is_array($section) || !is_string($section['element'] ?? null) || $section['element'] === '') {
                continue;
            }
            $sections[] = [
                'title' => isset($section['title']) ? (string)$section['title'] : null,
                'element' => $section['element'],
                'data' => (array)($section['data'] ?? []),
            ];
        }

        return $sections;
    }

    /**
     * A subclass in the app (Crowd.profile.controller) renders Crowd's
     * templates while the app has none of its own for the action.
     *
     * @return void
     */
    protected function useCrowdTemplates(): void
    {
        $builder = $this->viewBuilder();
        if ($builder->getPlugin() !== null || static::class === self::class) {
            return;
        }
        $path = $builder->getTemplatePath() ?? $this->getName();
        $template = $builder->getTemplate() ?? $this->request->getParam('action');
        $file = str_replace('/', DIRECTORY_SEPARATOR, $path . '/' . Inflector::underscore((string)$template)) . '.php';
        foreach (App::path('templates') as $dir) {
            if (is_file($dir . $file)) {
                return;
            }
        }
        $builder->setPlugin('Crowd')->setTemplatePath('Profile');
    }

    /**
     * Back from "sign in as" to one's own account. GET as well, for menu
     * links: it only ever gives the real user their account back.
     *
     * @return \Cake\Http\Response|null
     */
    public function stopImpersonating(): ?Response
    {
        $this->request->allowMethod(['get', 'post']);
        // Only a POST: GET goes to the profile, which has the button.
        if (!$this->request->is('post') || !$this->impersonating()) {
            return $this->redirect(CrowdPlugin::profileUrl());
        }
        $user = $this->Authentication->getIdentity()?->getOriginalData();
        $this->Authentication->stopImpersonating();
        $me = $this->Users->find('active')
            ->where(['Users.id' => (int)$this->request->getSession()->read('Auth')])
            ->first();
        $this->logEvent(
            LogEntry::IMPERSONATION_STOPPED,
            $me instanceof User ? $me : null,
            $user instanceof User ? $user->email : null,
        );
        $this->Flash->success(__d('crowd', 'You are yourself again.'));

        return $this->redirect(CrowdPlugin::path() !== null
            ? CrowdPlugin::url(['controller' => 'Users', 'action' => 'index'])
            : (string)Configure::read('Crowd.account.loginRedirect', '/'));
    }

    /**
     * Change the password: the current one and the new one twice.
     *
     * @return \Cake\Http\Response|null
     */
    public function password(): ?Response
    {
        $user = $this->Users->get($this->userId());

        if ($this->request->is(['post', 'put', 'patch'])) {
            $data = (array)$this->request->getData();
            $data[PasswordRules::PERSONAL] = [$user->email, $user->username, $user->name];
            $current = (string)($data['current_password'] ?? '');
            $user = $this->Users->patchEntity($user, $data, ['validate' => 'password', 'fields' => ['password']]);
            if (!$this->checkPassword($this->Users->get($user->id), $current)) {
                $user->setError('current_password', __d('crowd', 'The current password is not correct.'));
            }
            if (!$user->hasErrors() && $this->Users->save($user)) {
                // Keep this session. Other devices are signed out, and their
                // "stay signed in" cookies stop working (both go by the hash).
                $this->Authentication->setIdentity($user);
                SessionAuthenticator::restamp($this->request->getSession(), $user);
                $this->logEvent(LogEntry::PASSWORD_CHANGED, $user, $user->email);
                $this->Flash->success(__d('crowd', 'Your password is changed.'));

                return $this->redirect(CrowdPlugin::profileUrl());
            }
            $this->Flash->error(__d('crowd', 'Please check your entries.'));
        }
        $this->set('user', $user);

        return null;
    }

    /**
     * Two-factor sign-in: switched off, set it up (QR code, confirm with a
     * code and the password); switched on, its state, recovery codes and
     * trusted browsers.
     *
     * @return \Cake\Http\Response|null
     */
    public function twoFactor(): ?Response
    {
        $this->requireTwoFactor();
        $user = $this->Users->get($this->userId());
        $session = $this->request->getSession();

        if ($user->hasTwoFactor()) {
            $session->delete(self::SETUP);
            $token = $this->request->getCookie(TwoFactor::cookieName());
            $this->set([
                'user' => $user,
                'left' => $this->TwoFactor->recoveryLeft($user),
                'devices' => $this->TwoFactor->devices($user),
                'thisDevice' => is_string($token) ? hash('sha256', $token) : null,
                'mailAllowed' => TwoFactor::mailAllowed(),
            ]);
            $this->viewBuilder()->setTemplate('two_factor');

            return null;
        }

        $secret = $session->read(self::SETUP);
        if (!is_string($secret) || $secret === '') {
            $secret = Totp::newSecret();
            $session->write(self::SETUP, $secret);
        }
        if ($this->request->is('post')) {
            $step = Totp::verify($secret, (string)$this->request->getData('code'));
            $passwordOk = $this->checkPassword($user, (string)$this->request->getData('current_password'));
            if ($step !== null && $passwordOk) {
                $codes = $this->TwoFactor->enable($user, $secret, $step);
                $session->delete(self::SETUP);
                $session->write(self::CODES, $codes);
                // A new hash of the same password: "stay signed in" cookies on
                // other devices stop working, they were made without the factor.
                $user->password = (string)$this->request->getData('current_password');
                $this->Users->saveOrFail($user, ['validate' => false]);
                $this->Authentication->setIdentity($this->Users->get($user->id, finder: 'active'));
                $this->logEvent(LogEntry::TWO_FACTOR_ENABLED, $user, $user->email);
                $this->Flash->success(__d('crowd', 'Two-factor sign-in is on.'));

                return $this->redirect(CrowdPlugin::profileUrl('twoFactorCodes'));
            }
            $this->Flash->error($passwordOk
                ? __d('crowd', 'The code is not correct. Check the time on your phone and try the next code.')
                : __d('crowd', 'The current password is not correct.'));
        }
        $this->set([
            'user' => $user,
            'secret' => $secret,
            'uri' => Totp::uri($secret, $user->email, TwoFactor::issuer()),
        ]);
        $this->viewBuilder()->setTemplate('two_factor_setup');

        return null;
    }

    /**
     * Recovery codes: shown once after they were made (GET); new ones with
     * the password (POST).
     *
     * @return \Cake\Http\Response|null
     */
    public function twoFactorCodes(): ?Response
    {
        $this->requireTwoFactor();
        $user = $this->Users->get($this->userId());
        if (!$user->hasTwoFactor()) {
            return $this->redirect(CrowdPlugin::profileUrl('twoFactor'));
        }
        $session = $this->request->getSession();
        if ($this->request->is('post')) {
            if (!$this->checkPassword($user, (string)$this->request->getData('current_password'))) {
                $this->Flash->error(__d('crowd', 'The current password is not correct.'));

                return $this->redirect(CrowdPlugin::profileUrl('twoFactor'));
            }
            $session->write(self::CODES, $this->TwoFactor->newRecoveryCodes($user));
            $this->logEvent(LogEntry::TWO_FACTOR_CODES_RENEWED, $user, $user->email);

            return $this->redirect(CrowdPlugin::profileUrl('twoFactorCodes'));
        }
        $codes = $session->consume(self::CODES);
        if (!is_array($codes) || $codes === []) {
            return $this->redirect(CrowdPlugin::profileUrl('twoFactor'));
        }
        $this->set(['user' => $user, 'codes' => $codes]);
        $this->viewBuilder()->setTemplate('two_factor_codes');

        return null;
    }

    /**
     * Switch the second factor off, with the password and a code.
     *
     * @return \Cake\Http\Response|null
     */
    public function twoFactorDisable(): ?Response
    {
        $this->request->allowMethod(['post']);
        $this->requireTwoFactor();
        $user = $this->Users->get($this->userId());
        if (!$user->hasTwoFactor()) {
            return $this->redirect(CrowdPlugin::profileUrl('twoFactor'));
        }
        $passwordOk = $this->checkPassword($user, (string)$this->request->getData('current_password'));
        $codeOk = $passwordOk && $this->TwoFactor->check($user, (string)$this->request->getData('code')) !== null;
        if (!$codeOk) {
            $this->Flash->error($passwordOk
                ? __d('crowd', 'The code is not correct.')
                : __d('crowd', 'The current password is not correct.'));

            return $this->redirect(CrowdPlugin::profileUrl('twoFactor'));
        }
        $this->TwoFactor->disable($user);
        $this->logEvent(LogEntry::TWO_FACTOR_DISABLED, $user, $user->email);
        $this->Flash->success(__d('crowd', 'Two-factor sign-in is off.'));

        return $this->redirect(CrowdPlugin::profileUrl('twoFactor'));
    }

    /**
     * Forget one trusted browser (`id`) or all.
     *
     * @return \Cake\Http\Response|null
     */
    public function twoFactorForget(): ?Response
    {
        $this->request->allowMethod(['post']);
        $this->requireTwoFactor();
        $user = $this->Users->get($this->userId());
        $id = $this->request->getData('id');
        $count = $this->TwoFactor->forget($user, is_numeric($id) ? (int)$id : null);
        $this->Flash->success(__dn(
            'crowd',
            '{0} browser forgotten. It asks for the second factor again.',
            '{0} browsers forgotten. They ask for the second factor again.',
            $count,
            $count,
        ));
        if (!is_numeric($id)) {
            $this->response = $this->response->withExpiredCookie(new Cookie(TwoFactor::cookieName()));
        }

        return $this->redirect(CrowdPlugin::profileUrl('twoFactor'));
    }

    /**
     * 404 when the app does not offer a second factor.
     *
     * @return void
     */
    protected function requireTwoFactor(): void
    {
        if (!TwoFactor::available()) {
            throw new NotFoundException();
        }
    }

    /**
     * @return int
     */
    protected function userId(): int
    {
        return (int)$this->Authentication->getIdentityData('id');
    }

    /**
     * @param \Crowd\Model\Entity\User $user User as stored
     * @param string $password Plain password
     * @return bool
     */
    protected function checkPassword(User $user, string $password): bool
    {
        $hash = $user->getOriginal('password');

        return $password !== '' && is_string($hash) && (new DefaultPasswordHasher())->check($password, $hash);
    }
}
