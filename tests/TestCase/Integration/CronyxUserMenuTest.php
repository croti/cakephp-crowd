<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Integration;

use Cake\Core\Configure;
use Cake\Event\EventManager;
use Cake\Routing\Router;
use Crowd\Auth\CrowdAuthenticationProvider;
use Crowd\Integration\CronyxUserMenu;
use Crowd\Test\TestCase\Controller\Manage\ManageTestCase;

/**
 * Cronyx's user menu filled by Crowd (Cronyx itself is not needed: the
 * listener only writes settings and a view variable).
 */
class CronyxUserMenuTest extends ManageTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        Configure::write('Crowd.cronyx', true);
        Configure::write('Cronyx', ['admin' => ['user' => [
            'links' => [['label' => 'Settings', 'url' => '/settings']],
            'logout' => null,
        ]], 'navbar' => ['cta' => null]]);
    }

    public function tearDown(): void
    {
        while (($menu = CronyxUserMenu::registered()) !== null) {
            EventManager::instance()->off($menu);
        }
        Configure::delete('Cronyx');
        parent::tearDown();
    }

    public function testAvatar(): void
    {
        Configure::write('Crowd.profile.avatar.url', '/pictures');
        $profiles = $this->getTableLocator()->get('Crowd.Profiles');
        $profile = $profiles->newEmptyEntity();
        $profile->set('user_id', $this->admin->id);
        $profile->set('avatar', '0123456789abcdef.webp');
        $profiles->saveOrFail($profile);
        $this->signIn($this->admin);
        $this->get('/open');

        $this->assertSame('/pictures/0123456789abcdef.webp', $this->viewVariable('cronyxUser')['avatar']);
    }

    public function testGuests(): void
    {
        $this->get('/open');

        $this->assertResponseOk();
        $cta = Configure::read('Cronyx.navbar.cta');
        $this->assertSame(['Sign in', '/login'], [$cta['label'], Router::url($cta['url'])]);
        $this->assertNull($this->viewVariable('cronyxUser'));
    }

    public function testSignedIn(): void
    {
        $this->signIn($this->admin);
        $this->get('/open');

        $this->assertSame(
            ['name' => 'Admin', 'email' => 'admin@example.com', 'role' => 'Administrator', 'avatar' => null],
            $this->viewVariable('cronyxUser'),
        );
        $links = Configure::read('Cronyx.admin.user.links');
        $this->assertSame(
            ['Your profile', 'Users and permissions', null, 'Settings'],
            array_map(fn($l) => $l['label'] ?? null, $links),
        );
        $this->assertSame('/logout', Router::url(Configure::read('Cronyx.admin.user.logout')));
        $this->assertNull(Configure::read('Cronyx.navbar.cta'), 'Cronyx shows its user menu instead');
    }

    public function testNameButtonWithoutCronyxUserMenu(): void
    {
        Configure::write('Cronyx.navbar.userMenu', false);
        $this->signIn($this->admin);
        $this->get('/open');

        $cta = Configure::read('Cronyx.navbar.cta');
        $this->assertSame(['Admin', '/profile'], [$cta['label'], Router::url($cta['url'])]);
    }

    public function testNoManagementLinkWithoutPermission(): void
    {
        $this->signIn($this->user('ann@example.com', [$this->editor], 'Ann'));
        $this->get('/open');

        $labels = array_map(fn($l) => $l['label'] ?? null, Configure::read('Cronyx.admin.user.links'));
        $this->assertNotContains('Users and permissions', $labels);
        // Settings of the app stay as they were on the next request.
        $this->get('/open');
        $this->assertCount(3, Configure::read('Cronyx.admin.user.links'));
    }

    public function testImpersonating(): void
    {
        $ann = $this->user('ann@example.com', [$this->editor], 'Ann');
        $this->session(['Auth' => $ann->id, CrowdAuthenticationProvider::IMPERSONATOR_KEY => $this->admin->id]);
        $this->get('/open');

        $this->assertSame('Signed in as this user', $this->viewVariable('cronyxUser')['role']);
        $first = Configure::read('Cronyx.admin.user.links')[0];
        $this->assertSame(['Back to my account', '/impersonation/stop'], [$first['label'], Router::url($first['url'])]);

        // A link is a GET: it leads to the profile with the button, only a POST stops.
        $this->get('/impersonation/stop');
        $this->assertRedirect('/profile');
        $this->assertSession($ann->id, 'Auth');
        $this->enableCsrfToken();
        $this->post('/impersonation/stop');
        $this->assertSession($this->admin->id, 'Auth');
    }

    public function testTheAppsOwnSettingsWin(): void
    {
        Configure::write('Cronyx.admin.user.logout', '/my-logout');
        Configure::write('Cronyx.navbar.cta', ['label' => 'Mine', 'url' => '/mine']);
        $this->signIn($this->admin);
        $this->get('/open');

        $this->assertSame('/my-logout', Configure::read('Cronyx.admin.user.logout'));
        $this->assertSame(['label' => 'Mine', 'url' => '/mine'], Configure::read('Cronyx.navbar.cta'));
    }
}
