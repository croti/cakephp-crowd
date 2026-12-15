<?php
declare(strict_types=1);

namespace Crowd\Controller;

use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Core\App;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use Cake\Utility\Inflector;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use Crowd\Validation\PasswordRules;
use Psr\Http\Message\UploadedFileInterface;
use function Cake\I18n\__d;

/**
 * The signed-in user's own profile and password.
 */
class ProfileController extends AppController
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
        $profile = $user->profile ?? null;
        if ($profile instanceof EntityInterface) {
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
                }
                $changed[] = 'profile.' . $field;
            }
        }

        return array_values(array_unique($changed));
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
        if (!$this->impersonating()) {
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
                // Keep the session; other devices' "stay signed in" cookies
                // stop working, as they include the old password hash.
                $this->Authentication->setIdentity($user);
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
