<?php
declare(strict_types=1);

namespace Crowd\Controller;

use App\Controller\AppController as BaseController;
use Crowd\Auth\CrowdAuthenticationProvider;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\LogTable;

/**
 * Base of Crowd's controllers. Extends the app's AppController, so its
 * theme, helpers and components apply.
 *
 * @property \Authentication\Controller\Component\AuthenticationComponent $Authentication
 * @property \Cake\Controller\Component\FlashComponent $Flash
 */
class AppController extends BaseController
{
    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        if (!$this->components()->has('Flash')) {
            $this->loadComponent('Flash');
        }
        if (!$this->components()->has('Authentication')) {
            $this->loadComponent('Authentication.Authentication');
        }
    }

    /**
     * Whether the signed-in user is someone else signed in as this user.
     *
     * @return bool
     */
    protected function impersonating(): bool
    {
        return $this->request->getSession()->check(CrowdAuthenticationProvider::IMPERSONATOR_KEY);
    }

    /**
     * Write a line to Crowd's log.
     *
     * @param string $event Event (LogEntry constants)
     * @param \Crowd\Model\Entity\User|null $actor Who did it
     * @param string|null $target What it was done to
     * @param array<string, mixed> $details More
     * @return void
     */
    protected function logEvent(string $event, ?User $actor, ?string $target = null, array $details = []): void
    {
        $log = $this->fetchTable('Crowd.Log');
        assert($log instanceof LogTable);
        $log->record($event, $actor, $target, $details, $this->request);
    }
}
