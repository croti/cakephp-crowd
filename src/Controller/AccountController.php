<?php
declare(strict_types=1);

namespace Crowd\Controller;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use function Cake\I18n\__d;

/**
 * Sign-in and sign-out.
 */
class AccountController extends AppController
{
    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->Authentication->allowUnauthenticated(['login', 'logout']);
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);
        $this->viewBuilder()->setLayout(CrowdPlugin::layout('account'));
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
                $users = $this->fetchTable('Crowd.Users');
                if ($user instanceof User && $users instanceof UsersTable) {
                    $users->recordLogin($user);
                }
            }

            $target = $this->Authentication->getLoginRedirect()
                ?? (string)Configure::read('Crowd.account.loginRedirect', '/');

            return $this->redirect($target);
        }

        if ($this->request->is('post')) {
            $this->Flash->error(__d('crowd', 'The e-mail address, user name or password is not correct.'));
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
            $this->Authentication->logout();
            $this->Flash->success(__d('crowd', 'You are signed out.'));
        }

        return $this->redirect((string)Configure::read('Crowd.account.logoutRedirect', '/'));
    }
}
