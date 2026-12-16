<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller\Manage;

use Cake\Core\Configure;
use Laminas\Diactoros\UploadedFile;

/**
 * Profile fields in the user management: shown and edited beside the
 * account, picture in the list, changes in the log.
 */
class UserProfileTest extends ManageTestCase
{
    /**
     * A 1×1 PNG.
     */
    protected const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    protected string $dir;

    public function setUp(): void
    {
        parent::setUp();
        $this->dir = TMP . 'crowd-avatars-manage-' . getmypid() . DS;
        Configure::write('Crowd.profile.avatar.path', $this->dir);
        Configure::write('Crowd.profile.avatar.url', '/pictures');
    }

    public function tearDown(): void
    {
        if (str_contains($this->dir, 'crowd-avatars-manage-') && is_dir($this->dir)) {
            foreach (glob($this->dir . '*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    protected function upload(): UploadedFile
    {
        $content = (string)base64_decode(self::PNG);
        $path = (string)tempnam(TMP, 'up');
        file_put_contents($path, $content);

        return new UploadedFile($path, strlen($content), UPLOAD_ERR_OK, 'me.png', 'image/png');
    }

    /**
     * @return array<string, mixed>
     */
    protected function account(): array
    {
        return ['email' => 'ann@example.com', 'name' => 'Ann', 'password' => '', 'status' => 'active'];
    }

    protected function profile(int $userId): ?object
    {
        return $this->getTableLocator()->get('Crowd.Profiles')->find()->where(['user_id' => $userId])->first();
    }

    /**
     * @param array<string, mixed> $data Profile fields
     */
    protected function addProfile(int $userId, array $data): void
    {
        $profiles = $this->getTableLocator()->get('Crowd.Profiles');
        $profile = $profiles->newEmptyEntity();
        $profile->patch(['user_id' => $userId] + $data, ['guard' => false]);
        $profiles->saveOrFail($profile);
    }

    public function testFormShowsTheProfile(): void
    {
        $ann = $this->user('ann@example.com', [], 'Ann');
        $this->addProfile($ann->id, ['bio' => 'Gardener & <cook>']);
        $this->signIn($this->admin);

        $this->get('/admin/crowd/users/edit/' . $ann->id);
        $this->assertResponseOk();
        $this->assertResponseContains('enctype="multipart/form-data"');
        $this->assertResponseContains('crowd-manage-profile');
        $this->assertResponseContains('name="profile[avatar_file]"');
        $this->assertResponseContains('About the person');
        $this->assertResponseNotContains('About you');
        $this->assertResponseContains('Gardener &amp; &lt;cook&gt;</textarea>');

        $this->get('/admin/crowd/users/add');
        $this->assertResponseNotContains('crowd-manage-profile', 'New users get their profile later');
    }

    public function testAdminsEditTheProfile(): void
    {
        $ann = $this->user('ann@example.com', [], 'Ann');
        $this->signIn($this->admin);

        $this->post('/admin/crowd/users/edit/' . $ann->id, $this->account() + [
            'profile' => ['bio' => 'Hello', 'avatar_file' => $this->upload()],
        ]);
        $this->assertRedirect('/admin/crowd/users/edit/' . $ann->id);
        $profile = $this->profile($ann->id);
        $this->assertNotNull($profile);
        $this->assertSame('Hello', $profile->get('bio'));
        $avatar = (string)$profile->get('avatar');
        $this->assertFileExists($this->dir . $avatar);

        $entry = $this->Log->find()->where(['event' => 'user_changed'])->firstOrFail();
        $this->assertSame(['profile' => ['bio', 'avatar']], $entry->detailList());
        $this->assertSame('Admin', $entry->actor);

        // An unsuitable picture is removed.
        $this->post('/admin/crowd/users/edit/' . $ann->id, $this->account() + [
            'profile' => ['bio' => 'Hello', 'avatar_remove' => '1', 'avatar_file' => new UploadedFile('', 0, UPLOAD_ERR_NO_FILE)],
        ]);
        $this->assertRedirect('/admin/crowd/users/edit/' . $ann->id);
        $this->assertNull($this->profile($ann->id)?->get('avatar'));
        $this->assertFileDoesNotExist($this->dir . $avatar);
        $entry = $this->Log->find()->where(['event' => 'user_changed'])->orderBy(['id' => 'desc'])->firstOrFail();
        $this->assertSame(['profile' => ['avatar']], $entry->detailList());
    }

    public function testProfileErrorsKeepTheForm(): void
    {
        $ann = $this->user('ann@example.com', [], 'Ann');
        $this->signIn($this->admin);

        $this->post('/admin/crowd/users/edit/' . $ann->id, ['name' => 'Ann Smith'] + $this->account() + [
            'profile' => ['bio' => str_repeat('x', 2001)],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('Please check your entries.');
        $this->assertSame('Ann', $this->reload($ann)->name, 'Nothing is saved');
    }

    public function testListShowsThePicture(): void
    {
        $ann = $this->user('ann@example.com', [], 'Ann');
        $this->addProfile($ann->id, ['avatar' => '0123456789abcdef.png']);
        $this->signIn($this->admin);

        $this->get('/admin/crowd/users');
        $this->assertResponseOk();
        $this->assertResponseContains('<img class="crowd-avatar rounded-circle flex-shrink-0 object-fit-cover" src="/pictures/0123456789abcdef.png"');
    }

    public function testWithoutProfileTable(): void
    {
        Configure::write('Crowd.profile.table', false);
        $this->getTableLocator()->clear();
        $users = $this->getTableLocator()->get('Crowd.Users');
        $ann = $users->saveOrFail($users->newEntity(['email' => 'ann@example.com', 'password' => 'secret123']));
        $this->signIn($this->admin);

        $this->get('/admin/crowd/users/edit/' . $ann->id);
        $this->assertResponseOk();
        $this->assertResponseNotContains('crowd-manage-profile');
        $this->assertResponseNotContains('multipart/form-data');

        $this->post('/admin/crowd/users/edit/' . $ann->id, $this->account() + ['profile' => ['bio' => 'Hi']]);
        $this->assertRedirect('/admin/crowd/users/edit/' . $ann->id);
    }
}
