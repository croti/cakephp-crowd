<?php
declare(strict_types=1);

namespace Crowd\Controller\Manage;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Crowd\Controller\AppController as BaseController;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\User;
use RuntimeException;

/**
 * Base of the management pages. Who may open them is decided by the
 * permission matrix, like every other page.
 */
class AppController extends BaseController
{
    /**
     * @var array<string, mixed>
     */
    protected array $paginate = [];

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        // The templates live in Manage/ whatever the routing prefix.
        $this->viewBuilder()->setTemplatePath('Manage/' . $this->getName());
        $this->paginate['limit'] = (int)Configure::read('Crowd.manage.limit', 25);
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);
        $layout = CrowdPlugin::layout('manage');
        $this->viewBuilder()
            ->setLayout($layout)
            ->addHelper('Crowd.User');
        if ($layout === 'Cronyx.admin') {
            // Cronyx tells the area by plain layout names; tell it here.
            $this->set('cronyxArea', 'admin');
        }
        $this->set('crowdMe', $this->me());
    }

    /**
     * The signed-in user.
     *
     * @return \Crowd\Model\Entity\User
     */
    protected function me(): User
    {
        $user = $this->Authentication->getIdentity()?->getOriginalData();
        if (!$user instanceof User) {
            throw new RuntimeException('The management pages need a signed-in Crowd user.');
        }

        return $user;
    }

    /**
     * Write a line to the log.
     *
     * @param string $event Event
     * @param string|null $target What it was done to
     * @param array<string, mixed> $details More
     * @return void
     */
    protected function audit(string $event, ?string $target = null, array $details = []): void
    {
        $this->logEvent($event, $this->me(), $target, $details);
    }
}
