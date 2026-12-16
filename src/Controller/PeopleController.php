<?php
declare(strict_types=1);

namespace Crowd\Controller;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Crowd\Attribute\PublicAccess;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use function Cake\I18n\__d;

/**
 * Public profile pages (`Crowd.people.path`): only of active users who
 * switched theirs on. Everything else, also a page that exists but is
 * switched off, gives "404 Not Found", so the pages do not tell which
 * accounts exist.
 */
class PeopleController extends AppController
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
        // Authentication does not stand in the way; whether guests may see
        // the pages is up to the permission matrix (guests column).
        $this->Authentication->allowUnauthenticated(['view']);
    }

    /**
     * Layout: `Crowd.people.layout`, else the app's default.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);
        $layout = Configure::read('Crowd.people.layout');
        if (is_string($layout) && $layout !== '') {
            $this->viewBuilder()->setLayout($layout);
        }
    }

    /**
     * A user's public profile page, with the sections other plugins add
     * (event `Crowd.Person.sections`, data `user` and `sections`; add
     * `['title' => …, 'element' => 'Plugin.name', 'data' => […]]`).
     *
     * @param string $id User id
     * @return void
     */
    #[PublicAccess]
    public function view(string $id): void
    {
        $user = CrowdPlugin::publicProfiles() ? $this->Users->find('active')
            ->contain($this->Users->withProfile())
            ->where(['Users.id' => (int)$id])
            ->first() : null;
        $profile = $user instanceof User ? $user->profile : null;
        if (!$user instanceof User || $profile === null || !$profile->get('public')) {
            throw new NotFoundException(__d('crowd', 'This page does not exist.'));
        }

        $this->set('user', $user);
        $this->set('name', $user->publicName() ?? __d('crowd', 'Member'));
        $this->set('sections', $this->sections($user));
    }

    /**
     * @param \Crowd\Model\Entity\User $user User
     * @return list<array{title: string|null, element: string, data: array<string, mixed>}>
     */
    protected function sections(User $user): array
    {
        $event = $this->dispatchEvent('Crowd.Person.sections', ['user' => $user, 'sections' => []]);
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
}
