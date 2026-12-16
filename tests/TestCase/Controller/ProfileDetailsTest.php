<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Event\EventManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crowd\CrowdPlugin;
use Crowd\Model\Behavior\AvatarBehavior;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use Laminas\Diactoros\UploadedFile;

/**
 * The profile beside the account: Crowd's profile table with picture and
 * short text, the app's own table, element and controller, and the events.
 */
class ProfileDetailsTest extends TestCase
{
    use IntegrationTestTrait;

    /**
     * A 1×1 PNG.
     */
    protected const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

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

    protected User $user;

    protected string $dir;

    /**
     * @var list<array{0: string, 1: callable}>
     */
    protected array $listeners = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->disableErrorHandlerMiddleware();
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        $this->dir = TMP . 'crowd-avatars-' . getmypid() . DS;
        Configure::write('Crowd.profile.avatar.path', $this->dir);
        Configure::write('Crowd.profile.avatar.url', '/pictures');
        $this->user = $this->users()->saveOrFail($this->users()->newEntity([
            'email' => 'ann@example.com',
            'password' => 'secret123',
        ]));
    }

    public function tearDown(): void
    {
        foreach ($this->listeners as [$name, $listener]) {
            EventManager::instance()->off($name, $listener);
        }
        if (str_contains($this->dir, 'crowd-avatars-') && is_dir($this->dir)) {
            foreach (glob($this->dir . '*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($this->dir);
        }
        parent::tearDown();
        CrowdPlugin::loadConfig();
    }

    protected function users(): UsersTable
    {
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->getTableLocator()->get('Crowd.Users');

        return $users;
    }

    protected function signIn(): void
    {
        $this->session(['Auth' => $this->user->id]);
    }

    protected function on(string $name, callable $listener): void
    {
        EventManager::instance()->on($name, $listener);
        $this->listeners[] = [$name, $listener];
    }

    protected function upload(string $content, string $name = 'me.png'): UploadedFile
    {
        $path = tempnam(TMP, 'up');
        file_put_contents((string)$path, $content);

        return new UploadedFile((string)$path, strlen($content), UPLOAD_ERR_OK, $name, 'image/png');
    }

    protected function noUpload(): UploadedFile
    {
        return new UploadedFile('', 0, UPLOAD_ERR_NO_FILE);
    }

    protected function stored(): ?string
    {
        $profile = $this->getTableLocator()->get('Crowd.Profiles')->find()
            ->where(['user_id' => $this->user->id])
            ->first();

        return $profile?->get('avatar');
    }

    public function testFormShowsTheProfile(): void
    {
        $this->signIn();
        $this->get('/profile');

        $this->assertResponseOk();
        $this->assertResponseContains('enctype="multipart/form-data"');
        $this->assertResponseContains('name="profile[avatar_file]"');
        $this->assertResponseContains('name="profile[bio]"');
        $this->assertResponseContains('crowd-avatar-initials');
        $this->assertResponseNotContains('name="profile[avatar_remove]"');
    }

    public function testSaveTheText(): void
    {
        $this->signIn();
        $this->post('/profile', [
            'name' => 'Ann',
            'profile' => ['bio' => 'Hello.', 'avatar_file' => $this->noUpload(), 'user_id' => 99, 'avatar' => '../x.php'],
        ]);

        $this->assertRedirect('/profile');
        $user = $this->users()->get($this->user->id, contain: ['Profiles']);
        $this->assertSame('Hello.', $user->profile?->get('bio'));
        $this->assertSame($this->user->id, $user->profile?->get('user_id'));
        $this->assertNull($user->profile?->get('avatar'));

        $entry = $this->getTableLocator()->get('Crowd.Log')->find()
            ->where(['event' => LogEntry::PROFILE_CHANGED])
            ->firstOrFail();
        assert($entry instanceof LogEntry);
        $this->assertSame(['name', 'profile.bio'], $entry->detailList()['fields']);

        $this->post('/profile', ['profile' => ['bio' => str_repeat('x', 2001)]]);
        $this->assertResponseOk();
        $this->assertResponseContains('Please check your entries.');
    }

    public function testPicture(): void
    {
        $this->signIn();
        $this->post('/profile', ['profile' => ['avatar_file' => $this->upload((string)base64_decode(self::PNG))]]);

        $this->assertRedirect('/profile');
        $first = $this->stored();
        $this->assertIsString($first);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{16}\.png$/', $first);
        $this->assertFileExists($this->dir . $first);

        $this->get('/profile');
        $this->assertResponseContains('<img class="crowd-avatar rounded-circle flex-shrink-0 object-fit-cover" src="/pictures/' . $first . '"');
        $this->assertResponseContains('name="profile[avatar_remove]"');

        // A new picture replaces the old file.
        $this->post('/profile', ['profile' => ['avatar_file' => $this->upload((string)base64_decode(self::PNG))]]);
        $second = $this->stored();
        $this->assertIsString($second);
        $this->assertNotSame($first, $second);
        $this->assertFileDoesNotExist($this->dir . $first);
        $this->assertFileExists($this->dir . $second);

        $this->post('/profile', ['profile' => ['avatar_remove' => '1', 'avatar_file' => $this->noUpload()]]);
        $this->assertRedirect('/profile');
        $this->assertNull($this->stored());
        $this->assertFileDoesNotExist($this->dir . $second);
    }

    public function testDeletingTheUserDeletesThePicture(): void
    {
        $this->signIn();
        $this->post('/profile', ['profile' => ['avatar_file' => $this->upload((string)base64_decode(self::PNG))]]);
        $file = (string)$this->stored();
        $this->assertFileExists($this->dir . $file);

        $this->users()->deleteOrFail($this->users()->get($this->user->id));

        $this->assertFileDoesNotExist($this->dir . $file);
        $this->assertSame(0, $this->getTableLocator()->get('Crowd.Profiles')->find()->count());
    }

    public function testWrongPictures(): void
    {
        $this->signIn();
        $this->post('/profile', ['profile' => ['avatar_file' => $this->upload('<?php echo 1;', 'evil.png')]]);

        $this->assertResponseOk();
        $this->assertResponseContains('Please choose a picture of type JPG, PNG, GIF, WEBP.');
        $this->assertNull($this->stored());

        Configure::write('Crowd.profile.avatar.types', ['jpg']);
        $this->post('/profile', ['profile' => ['avatar_file' => $this->upload((string)base64_decode(self::PNG))]]);
        $this->assertResponseContains('Please choose a picture of type JPG.');

        Configure::write('Crowd.profile.avatar.maxSize', 10);
        $this->post('/profile', ['profile' => ['avatar_file' => $this->upload((string)base64_decode(self::PNG))]]);
        $this->assertResponseContains('The picture may be at most 10 Bytes.');
        $this->assertFalse(is_dir($this->dir) && glob($this->dir . '*') !== []);
    }

    public function testPictureUrls(): void
    {
        $this->assertSame('/pictures/0123456789abcdef.png', AvatarBehavior::url('0123456789abcdef.png'));
        $this->assertNull(AvatarBehavior::url('../config/app.php'));

        Configure::write('Crowd.profile.avatar.url', null);
        $this->assertNull(AvatarBehavior::url('0123456789abcdef.png'), 'outside webroot, no URL');
        foreach (['/var/avatars', 'C:\\data\\avatars', 'D:/data/avatars'] as $absolute) {
            Configure::write('Crowd.profile.avatar.path', $absolute);
            $this->assertNull(AvatarBehavior::url('0123456789abcdef.png'), $absolute);
        }

        Configure::write('Crowd.profile.avatar.path', 'files/avatars/');
        $this->assertSame('/files/avatars/0123456789abcdef.png', AvatarBehavior::url('0123456789abcdef.png'));
        $this->assertSame(WWW_ROOT . 'files' . DS . 'avatars' . DS, AvatarBehavior::directory());
    }

    public function testWithoutProfileTable(): void
    {
        Configure::write('Crowd.profile.table', false);
        $this->getTableLocator()->clear();
        $this->signIn();
        $this->get('/profile');

        $this->assertResponseOk();
        $this->assertResponseNotContains('profile[bio]');
        $this->assertFalse($this->users()->hasAssociation('Profiles'));

        $this->post('/profile', ['name' => 'Ann', 'profile' => ['bio' => 'Hello.']]);
        $this->assertRedirect('/profile');
        $this->assertSame(0, $this->getTableLocator()->get('Crowd.Profiles')->find()->count());
    }

    public function testOwnElement(): void
    {
        Configure::write('Crowd.profile.element', 'profile_fields');
        $this->signIn();
        $this->get('/profile');

        $this->assertResponseContains('<p class="app-profile-fields">');
        $this->assertResponseNotContains('profile[bio]');
    }

    public function testSectionsAndEvents(): void
    {
        $seen = [];
        $this->on('Crowd.Profile.sections', function (EventInterface $event): void {
            $sections = (array)$event->getData('sections');
            $sections[] = ['title' => 'Extra', 'element' => 'profile_extra', 'data' => ['note' => 'hi']];
            $sections[] = ['title' => 'Broken'];
            $event->setData('sections', $sections);
        });
        $this->on('Crowd.Profile.afterSave', function (EventInterface $event) use (&$seen): void {
            $seen[] = $event->getData('data')['extra']['nickname'] ?? null;
        });
        $this->signIn();

        $this->get('/profile');
        $this->assertResponseContains('<h2 class="h5 card-title mb-3">Extra</h2>');
        $this->assertResponseContains('<p class="profile-extra">Extra for ann@example.com: hi</p>');
        $this->assertResponseContains('name="extra[nickname]"');
        $this->assertResponseNotContains('Broken');

        $this->post('/profile', ['name' => 'Ann', 'extra' => ['nickname' => 'Annie']]);
        $this->assertRedirect('/profile');
        $this->assertSame(['Annie'], $seen);
    }

    public function testBeforeSaveRefuses(): void
    {
        $this->on('Crowd.Profile.beforeSave', function (EventInterface $event): void {
            $event->getData('user')->setError('name', ['Not this name.']);
            $event->setResult(false);
        });
        $this->signIn();
        $this->post('/profile', ['name' => 'Bob']);

        $this->assertResponseOk();
        $this->assertResponseContains('Not this name.');
        $this->assertNull($this->users()->get($this->user->id)->name);
    }

    public function testAfterSaveRollsBack(): void
    {
        $this->on('Crowd.Profile.afterSave', fn(EventInterface $event) => $event->stopPropagation());
        $this->signIn();
        $this->post('/profile', ['name' => 'Bob', 'profile' => ['bio' => 'Hello.']]);

        $this->assertResponseOk();
        $this->assertNull($this->users()->get($this->user->id)->name);
        $this->assertSame(0, $this->getTableLocator()->get('Crowd.Profiles')->find()->count());
    }

    public function testOwnController(): void
    {
        Configure::write('Crowd.profile.controller', 'Profile');
        CrowdPlugin::loadConfig();
        $this->assertContains('Profile::*', Configure::read('Crowd.access.signedIn'));
        $this->assertSame(
            ['plugin' => null, 'prefix' => false, 'controller' => 'Profile', 'action' => 'password'],
            CrowdPlugin::profileUrl('password'),
        );
        $this->signIn();

        // Crowd's template, as the app has none for index.
        $this->get('/profile');
        $this->assertResponseOk();
        $this->assertTrue($this->viewVariable('appController'));
        $this->assertResponseContains('name="profile[bio]"');
        $this->assertResponseContains('href="/profile/password"');

        // The app's own template.
        $this->get('/profile/password');
        $this->assertResponseOk();
        $this->assertResponseContains("The app's own password page.");

        $this->post('/profile', ['name' => 'Ann']);
        $this->assertRedirect('/profile');
        $this->assertSame('Ann', $this->users()->get($this->user->id)->name);
    }

    public function testLayout(): void
    {
        $this->signIn();

        // Without Cronyx: Crowd's own, like the management pages.
        $this->get('/profile');
        $this->assertResponseContains('<a href="/" class="navbar-brand">Home</a>');
        $this->assertResponseContains('<a href="/profile" class="link-body-emphasis text-decoration-none">ann@example.com</a>');
        $this->assertResponseContains('bootstrap.min.css');

        Configure::write('Crowd.layouts.brand', 'My shop');
        $this->get('/profile');
        $this->assertResponseContains('<a href="/" class="navbar-brand">My shop</a>');

        // The app's layout.
        Configure::write('Crowd.layouts.profile', 'default');
        $this->get('/profile');
        $this->assertResponseNotContains('navbar-brand');
        $this->assertResponseContains('<title>Your profile</title>');
        $this->assertSame('default', CrowdPlugin::profileLayout());
    }

    public function testPluginController(): void
    {
        Configure::write('Crowd.profile.controller', 'Shop.Profile');
        CrowdPlugin::loadConfig();

        $this->assertContains('Shop.Profile::*', Configure::read('Crowd.access.signedIn'));
        $this->assertSame(
            ['plugin' => 'Shop', 'prefix' => false, 'controller' => 'Profile', 'action' => 'index'],
            CrowdPlugin::profileUrl(),
        );
    }
}
