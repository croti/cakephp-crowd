<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\AccessCell;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use Crowd\Permission\PermissionChecker;

/**
 * Public profile pages: only for users who switched theirs on, open to
 * guests, never with the e-mail address.
 */
class PeopleTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'plugin.Crowd.Users',
        'plugin.Crowd.Profiles',
        'plugin.Crowd.Roles',
        'plugin.Crowd.RolesUsers',
        'plugin.Crowd.Tokens',
        'plugin.Crowd.Permissions',
        'plugin.Crowd.Access',
        'plugin.Crowd.Log',
    ];

    protected UsersTable $Users;

    protected User $ann;

    /**
     * @var list<array{0: string, 1: callable}>
     */
    protected array $listeners = [];

    public function setUp(): void
    {
        parent::setUp();
        PermissionChecker::reset();
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        Configure::write('Crowd.profile.avatar.url', '/pictures');
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->getTableLocator()->get('Crowd.Users');
        $this->Users = $users;
        $this->ann = $this->user('ann@example.com', 'Ann Smith');
    }

    public function tearDown(): void
    {
        foreach ($this->listeners as [$name, $listener]) {
            EventManager::instance()->off($name, $listener);
        }
        parent::tearDown();
        CrowdPlugin::loadConfig();
        PermissionChecker::reset();
    }

    /**
     * Without the switch: 404, as for an unknown id.
     *
     * @return void
     */
    public function testHiddenByDefault(): void
    {
        $this->get('/people/' . $this->ann->id);
        $this->assertResponseCode(404);

        $this->profile($this->ann, ['bio' => 'Hello.']);
        $this->get('/people/' . $this->ann->id);
        $this->assertResponseCode(404);

        $this->get('/people/999');
        $this->assertResponseCode(404);
    }

    /**
     * Switched on: guests see name, picture and text, not the e-mail address.
     *
     * @return void
     */
    public function testPublicPage(): void
    {
        $this->profile($this->ann, ['bio' => "Hello.\nBakes cakes.", 'public' => true, 'avatar' => '0123456789abcdef.png']);

        $this->get('/people/' . $this->ann->id);
        $this->assertResponseOk();
        $this->assertResponseContains('<h1 class="h2 mb-0">Ann Smith</h1>');
        $this->assertResponseContains('Hello.<br />');
        $this->assertResponseContains('src="/pictures/0123456789abcdef.png"');
        $this->assertResponseNotContains('ann@example.com');
    }

    /**
     * Without name and user name the page says "Member"; the initials do
     * not come from the e-mail address.
     *
     * @return void
     */
    public function testNoNameNoEmail(): void
    {
        $bob = $this->user('bob.jones@example.com', null);
        $this->profile($bob, ['public' => true]);

        $this->get('/people/' . $bob->id);
        $this->assertResponseOk();
        $this->assertResponseContains('<h1 class="h2 mb-0">Member</h1>');
        $this->assertResponseNotContains('bob.jones');
        $this->assertResponseNotContains('>BJ<');
    }

    /**
     * Blocked accounts have no page.
     *
     * @return void
     */
    public function testBlocked(): void
    {
        $this->profile($this->ann, ['public' => true]);
        $this->ann->status = User::STATUS_BLOCKED;
        $this->Users->saveOrFail($this->ann);

        $this->get('/people/' . $this->ann->id);
        $this->assertResponseCode(404);
    }

    /**
     * Switched off by config, or a profile table without the column.
     *
     * @return void
     */
    public function testSwitchedOff(): void
    {
        $this->profile($this->ann, ['public' => true]);
        Configure::write('Crowd.people.path', false);
        $this->assertFalse(CrowdPlugin::publicProfiles());
        $this->get('/people/' . $this->ann->id);
        $this->assertResponseCode(404);

        Configure::write('Crowd.people.path', '/people');
        $this->assertTrue(CrowdPlugin::publicProfiles());
        Configure::write('Crowd.profile.table', 'Crowd.Log');
        $this->assertFalse(CrowdPlugin::publicProfiles());
    }

    /**
     * The guests column of the matrix closes the pages to guests.
     *
     * @return void
     */
    public function testSignedInOnly(): void
    {
        $this->profile($this->ann, ['public' => true]);
        /** @var \Crowd\Model\Table\AccessTable $access */
        $access = $this->getTableLocator()->get('Crowd.Access');
        $access->store(AccessCell::GUESTS, 'Crowd.People', ['*' => false, 'view' => false]);
        $access->store(AccessCell::USERS, 'Crowd.People', ['*' => false, 'view' => true]);

        $this->get('/people/' . $this->ann->id);
        $this->assertRedirectContains('/login');

        $this->session(['Auth' => $this->ann->id]);
        $this->get('/people/' . $this->ann->id);
        $this->assertResponseOk();
    }

    /**
     * The own profile page switches the page on and off and links to it.
     *
     * @return void
     */
    public function testSwitchOnProfilePage(): void
    {
        $this->session(['Auth' => $this->ann->id]);
        $this->get('/profile');
        $this->assertResponseContains('name="profile[public]"');
        $this->assertResponseContains('Show my profile page publicly');
        $this->assertResponseNotContains('View your public page');

        $this->post('/profile', ['name' => 'Ann Smith', 'email' => 'ann@example.com', 'profile' => ['public' => '1']]);
        $this->assertRedirect('/profile');
        $this->assertTrue($this->stored($this->ann)?->get('public'));
        $this->get('/profile');
        $this->assertResponseContains('href="/people/' . $this->ann->id . '"');

        $this->post('/profile', ['name' => 'Ann Smith', 'email' => 'ann@example.com', 'profile' => ['public' => '0']]);
        $this->assertFalse($this->stored($this->ann)?->get('public'));
    }

    /**
     * Administrators see the state but cannot switch it on for someone.
     *
     * @return void
     */
    public function testAdminsCannotSwitchIt(): void
    {
        $admin = $this->user('admin@example.com', 'Admin');
        $admin->roles = [$this->Users->Roles->superRole()];
        $this->Users->saveOrFail($admin);
        $this->profile($this->ann, ['bio' => 'Hi.']);
        $this->session(['Auth' => $admin->id]);

        $this->get('/admin/crowd/users/edit/' . $this->ann->id);
        $this->assertResponseOk();
        $this->assertResponseContains('The public profile page is switched off.');
        $this->assertResponseNotContains('name="profile[public]"');

        $this->post('/admin/crowd/users/edit/' . $this->ann->id, [
            'email' => 'ann@example.com',
            'name' => 'Ann Smith',
            'status' => 'active',
            'profile' => ['bio' => 'Hi.', 'public' => '1'],
        ]);
        $this->assertFalse($this->stored($this->ann)?->get('public'));
    }

    /**
     * Other plugins add sections.
     *
     * @return void
     */
    public function testSections(): void
    {
        $this->profile($this->ann, ['public' => true]);
        $listener = function (EventInterface $event): void {
            $sections = $event->getData('sections');
            $sections[] = ['title' => 'Elsewhere', 'element' => 'Crowd.crowd/status', 'data' => ['status' => 'active']];
            $event->setData('sections', $sections);
        };
        EventManager::instance()->on('Crowd.Person.sections', $listener);
        $this->listeners[] = ['Crowd.Person.sections', $listener];

        $this->get('/people/' . $this->ann->id);
        $this->assertResponseOk();
        $this->assertResponseContains('<h2 class="h5 mb-3">Elsewhere</h2>');
    }

    protected function user(string $email, ?string $name): User
    {
        return $this->Users->saveOrFail($this->Users->newEntity([
            'email' => $email,
            'name' => $name,
            'password' => 'secret123',
        ]));
    }

    /**
     * @param \Crowd\Model\Entity\User $user User
     * @param array<string, mixed> $data Columns
     * @return void
     */
    protected function profile(User $user, array $data): void
    {
        $profiles = $this->getTableLocator()->get('Crowd.Profiles');
        $profile = $profiles->newEmptyEntity();
        $profile->patch(['user_id' => $user->id] + $data, ['guard' => false]);
        $profiles->saveOrFail($profile);
    }

    protected function stored(User $user): ?EntityInterface
    {
        return $this->getTableLocator()->get('Crowd.Profiles')->find()->where(['user_id' => $user->id])->first();
    }
}
