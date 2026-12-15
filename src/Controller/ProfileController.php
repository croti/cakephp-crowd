<?php
declare(strict_types=1);

namespace Crowd\Controller;

use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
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
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);
        $layout = Configure::read('Crowd.layouts.profile');
        if (is_string($layout) && $layout !== '') {
            $this->viewBuilder()->setLayout($layout);
        }
    }

    /**
     * Name, user name, language and e-mail address. A new e-mail address
     * needs the current password.
     *
     * @return \Cake\Http\Response|null
     */
    public function index(): ?Response
    {
        $user = $this->Users->get($this->userId());

        if ($this->request->is(['post', 'put', 'patch'])) {
            $data = (array)$this->request->getData();
            $emailChanged = isset($data['email']) && trim((string)$data['email']) !== $user->email;
            $user = $this->Users->patchEntity($user, $data, ['fields' => ['name', 'username', 'email', 'locale']]);
            if ($emailChanged && !$this->checkPassword($user, (string)($data['current_password'] ?? ''))) {
                $user->setError('current_password', __d(
                    'crowd',
                    'Please enter your current password to change the e-mail address.',
                ));
            }
            if (!$user->hasErrors() && $this->Users->save($user)) {
                $this->Flash->success(__d('crowd', 'Your profile is saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__d('crowd', 'Please check your entries.'));
        }
        $this->set('user', $user);

        return null;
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
            $current = (string)($data['current_password'] ?? '');
            $user = $this->Users->patchEntity($user, $data, ['validate' => 'password', 'fields' => ['password']]);
            if (!$this->checkPassword($this->Users->get($user->id), $current)) {
                $user->setError('current_password', __d('crowd', 'The current password is not correct.'));
            }
            if (!$user->hasErrors() && $this->Users->save($user)) {
                // Keep the session; other devices' "stay signed in" cookies
                // stop working, as they include the old password hash.
                $this->Authentication->setIdentity($user);
                $this->Flash->success(__d('crowd', 'Your password is changed.'));

                return $this->redirect(['action' => 'index']);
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
