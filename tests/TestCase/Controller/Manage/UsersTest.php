<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller\Manage;

use Crowd\Auth\CrowdAuthenticationProvider;
use Crowd\Model\Entity\User;

class UsersTest extends ManageTestCase
{
    public function testGuestsGoToTheSignIn(): void
    {
        $this->get('/admin/crowd');

        $this->assertRedirect('/login?redirect=%2Fadmin%2Fcrowd');
    }

    public function testUsersWithoutPermissionAreRefused(): void
    {
        $this->signIn($this->user('ann@example.com', [$this->editor]));
        $this->get('/admin/crowd/users');

        $this->assertResponseCode(403);
    }

    public function testListAndSearch(): void
    {
        $this->user('ann@example.com', [$this->editor], 'Ann Smith');
        $this->user('bob@example.com', [], 'Bob Jones', User::STATUS_BLOCKED);
        $this->signIn($this->admin);

        $this->get('/admin/crowd');
        $this->assertResponseOk();
        $this->assertResponseContains('Ann Smith');
        $this->assertResponseContains('Bob Jones');
        $this->assertResponseContains('href="/admin/crowd/roles"');

        $this->get('/admin/crowd/users?q=smith');
        $this->assertResponseContains('Ann Smith');
        $this->assertResponseNotContains('Bob Jones');

        $this->get('/admin/crowd/users?status=blocked');
        $this->assertResponseNotContains('Ann Smith');
        $this->assertResponseContains('Bob Jones');

        $this->get('/admin/crowd/users?role=' . $this->editor->id);
        $this->assertResponseContains('Ann Smith');
        $this->assertResponseNotContains('Bob Jones');
    }

    public function testManagersSeeOnlyTheirTabs(): void
    {
        $this->signIn($this->user('max@example.com', [$this->manager]));
        $this->get('/admin/crowd');

        $this->assertResponseOk();
        $this->assertResponseNotContains('href="/admin/crowd/roles"');
        $this->assertResponseNotContains('href="/admin/crowd/permissions"');
    }

    public function testAdd(): void
    {
        $this->signIn($this->admin);
        $this->post('/admin/crowd/users/add', [
            'email' => 'new@example.com',
            'name' => 'New',
            'password' => 'secret123',
            'status' => 'active',
            'roles' => ['_ids' => [$this->editor->id]],
        ]);

        $user = $this->Users->find()->where(['email' => 'new@example.com'])->contain('Roles')->firstOrFail();
        $this->assertRedirect('/admin/crowd/users/edit/' . $user->id);
        $this->assertSame(['editor'], array_map(fn($r) => $r->alias, $user->roles));
        $this->assertContains('user_created:new@example.com', $this->events());
    }

    public function testAddNeedsAPassword(): void
    {
        $this->signIn($this->admin);
        $this->post('/admin/crowd/users/add', ['email' => 'new@example.com', 'password' => '']);

        $this->assertResponseOk();
        $this->assertResponseContains('Please enter a password.');
        $this->assertFalse($this->Users->exists(['email' => 'new@example.com']));
    }

    public function testEditKeepsAnEmptyPasswordAndLogsChanges(): void
    {
        $ann = $this->user('ann@example.com', [], 'Ann');
        $hash = $ann->password;
        $this->signIn($this->admin);

        $this->get('/admin/crowd/users/edit/' . $ann->id);
        $this->assertResponseOk();
        $this->assertResponseContains('Sign in as this user');

        $this->post('/admin/crowd/users/edit/' . $ann->id, [
            'email' => 'ann@example.com',
            'name' => 'Ann Smith',
            'password' => '',
            'status' => 'active',
            'roles' => ['_ids' => [$this->editor->id]],
        ]);

        $this->assertRedirect('/admin/crowd/users/edit/' . $ann->id);
        $ann = $this->reload($ann);
        $this->assertSame('Ann Smith', $ann->name);
        $this->assertSame($hash, $ann->password);
        $entry = $this->Log->find()->where(['event' => 'user_changed'])->firstOrFail();
        $this->assertSame([
            'name' => ['from' => 'Ann', 'to' => 'Ann Smith'],
            'roles' => ['from' => '', 'to' => 'editor'],
        ], $entry->detailList());
        $this->assertSame('Admin', $entry->actor);
    }

    public function testOnlySuperUsersHandOutSuperRoles(): void
    {
        $ann = $this->user('ann@example.com');
        $this->signIn($this->user('max@example.com', [$this->manager]));

        $this->get('/admin/crowd/users/edit/' . $ann->id);
        $this->assertResponseNotContains('Administrator');

        $this->post('/admin/crowd/users/edit/' . $ann->id, [
            'email' => 'ann@example.com',
            'roles' => ['_ids' => [$this->super->id, $this->editor->id]],
        ]);

        $this->assertSame(['editor'], array_map(fn($r) => $r->alias, $this->reload($ann)->roles));
    }

    public function testOnlySuperUsersChangeSuperUsers(): void
    {
        $this->signIn($this->user('max@example.com', [$this->manager]));

        $this->post('/admin/crowd/users/block/' . $this->admin->id);
        $this->assertRedirect();
        $this->assertFlashMessage('Only super users may change super users.');
        $this->assertSame('active', $this->reload($this->admin)->status);

        $this->get('/admin/crowd/users/edit/' . $this->admin->id);
        $this->assertRedirect('/admin/crowd');
    }

    public function testTheLastSuperUserStays(): void
    {
        $this->signIn($this->admin);
        $this->post('/admin/crowd/users/edit/' . $this->admin->id, [
            'email' => 'admin@example.com',
            'roles' => ['_ids' => [$this->editor->id]],
        ]);

        $this->assertResponseOk();
        $this->assertResponseContains('This is the last active super user.');
        $this->assertTrue($this->reload($this->admin)->isSuper());

        // With a second super user it works.
        $this->user('root@example.com', [$this->super]);
        $this->post('/admin/crowd/users/edit/' . $this->admin->id, [
            'email' => 'admin@example.com',
            'roles' => ['_ids' => [$this->editor->id]],
        ]);
        $this->assertRedirect();
        $this->assertFalse($this->reload($this->admin)->isSuper());
    }

    public function testNobodyBlocksOrDeletesThemselves(): void
    {
        $this->signIn($this->admin);

        $this->post('/admin/crowd/users/block/' . $this->admin->id);
        $this->assertFlashMessage('You cannot do this to yourself.');
        $this->post('/admin/crowd/users/delete/' . $this->admin->id);
        $this->assertFlashMessage('You cannot do this to yourself.');
        $this->assertSame('active', $this->reload($this->admin)->status);
    }

    public function testStatusOfOneselfCannotChange(): void
    {
        $this->signIn($this->admin);
        $this->post('/admin/crowd/users/edit/' . $this->admin->id, [
            'email' => 'admin@example.com',
            'status' => 'blocked',
            'roles' => ['_ids' => [$this->super->id]],
        ]);

        $this->assertRedirect();
        $this->assertSame('active', $this->reload($this->admin)->status);
    }

    public function testBlockUnblockAndDelete(): void
    {
        $ann = $this->user('ann@example.com');
        $this->signIn($this->admin);

        $this->post('/admin/crowd/users/block/' . $ann->id);
        $this->assertSame('blocked', $this->reload($ann)->status);
        $this->post('/admin/crowd/users/block/' . $ann->id);
        $this->assertSame('active', $this->reload($ann)->status);

        $this->post('/admin/crowd/users/delete/' . $ann->id);
        $this->assertRedirect('/admin/crowd');
        $this->assertFalse($this->Users->exists(['id' => $ann->id]));
        $this->assertSame([
            'user_blocked:ann@example.com',
            'user_unblocked:ann@example.com',
            'user_deleted:ann@example.com',
        ], $this->events());
    }

    public function testActionsNeedPost(): void
    {
        $ann = $this->user('ann@example.com');
        $this->signIn($this->admin);
        $this->get('/admin/crowd/users/delete/' . $ann->id);

        $this->assertResponseCode(405);
    }

    public function testInvite(): void
    {
        $this->signIn($this->admin);
        $this->post('/admin/crowd/users/invite', [
            'email' => 'ann@example.com',
            'name' => 'Ann',
            'roles' => ['_ids' => [$this->editor->id]],
        ]);

        $this->assertRedirect('/admin/crowd');
        $ann = $this->Users->find()->where(['email' => 'ann@example.com'])->contain('Roles')->firstOrFail();
        $this->assertSame(User::STATUS_PENDING, $ann->status);
        $this->assertSame(['editor'], array_map(fn($r) => $r->alias, $ann->roles));
        $this->assertMailSentTo('ann@example.com');
        $this->assertMailContains('/invitation/');
    }

    public function testSendLinkPicksTheRightOne(): void
    {
        $invited = $this->Users->invite(['email' => 'inv@example.com']);
        $ann = $this->user('ann@example.com');
        $this->signIn($this->admin);

        $this->post('/admin/crowd/users/send-link/' . $invited->id);
        $this->assertMailContains('/invitation/');

        $this->post('/admin/crowd/users/send-link/' . $ann->id);
        $this->assertMailContains('/password/reset/');
        $this->assertFlashMessage('A link to set a new password is sent.');
    }

    public function testOwnEmailAndPasswordOnlyInTheProfile(): void
    {
        $this->signIn($this->admin);
        $this->get('/admin/crowd/users/edit/' . $this->admin->id);
        $this->assertResponseContains('Change your own e-mail address and password in your profile.');
        $this->assertResponseNotContains('name="password"');

        $hash = $this->reload($this->admin)->password;
        $this->post('/admin/crowd/users/edit/' . $this->admin->id, [
            'email' => 'taken-over@example.com',
            'password' => 'brandnew12',
            'name' => 'Admin',
            'roles' => ['_ids' => [$this->super->id]],
        ]);

        $this->assertRedirect();
        $this->assertSame('admin@example.com', $this->reload($this->admin)->email);
        $this->assertSame($hash, $this->reload($this->admin)->password);
    }

    public function testNotOnOneself(): void
    {
        $this->signIn($this->admin);
        foreach (['reset-two-factor', 'unlock', 'send-link'] as $action) {
            $this->post('/admin/crowd/users/' . $action . '/' . $this->admin->id);
            $this->assertFlashMessage('You cannot do this to yourself.', 'flash', $action);
        }
    }

    public function testEmptyUserNamesTwice(): void
    {
        $this->signIn($this->admin);
        foreach (['one@example.com', 'two@example.com'] as $email) {
            $this->post('/admin/crowd/users/add', [
                'email' => $email, 'username' => '', 'password' => 'secret-pass1', 'status' => 'active',
            ]);
            $this->assertRedirect();
        }
        $this->assertSame(2, $this->Users->find()->where(['username IS' => null, 'email IN' => ['one@example.com', 'two@example.com']])->count());
    }

    public function testImpersonateAndBack(): void
    {
        $ann = $this->user('ann@example.com', [$this->editor], 'Ann');
        $this->signIn($this->admin);

        $this->post('/admin/crowd/users/impersonate/' . $ann->id);
        $this->assertRedirect('/');
        $this->assertSession($ann->id, 'Auth');
        $this->assertSession($this->admin->id, CrowdAuthenticationProvider::IMPERSONATOR_KEY);

        // As Ann: no management pages, the profile leads back.
        $this->session([
            'Auth' => $ann->id,
            CrowdAuthenticationProvider::IMPERSONATOR_KEY => $this->admin->id,
        ]);
        $this->get('/admin/crowd');
        $this->assertResponseCode(403);
        $this->get('/profile');
        $this->assertResponseContains('You are signed in as Ann.');

        $this->post('/impersonation/stop');
        $this->assertRedirect('/admin/crowd');
        $this->assertSession($this->admin->id, 'Auth');
        $this->assertSession(null, CrowdAuthenticationProvider::IMPERSONATOR_KEY);
        $this->assertSame([
            'impersonation_started:ann@example.com',
            'impersonation_stopped:ann@example.com',
        ], $this->events());
        $stopped = $this->Log->find()->where(['event' => 'impersonation_stopped'])->firstOrFail();
        $this->assertSame($this->admin->id, $stopped->user_id);
    }

    public function testManagersCannotImpersonateSuperUsers(): void
    {
        $this->signIn($this->user('max@example.com', [$this->manager]));
        $this->post('/admin/crowd/users/impersonate/' . $this->admin->id);

        $this->assertSession(null, CrowdAuthenticationProvider::IMPERSONATOR_KEY);
        $this->assertFlashMessage('Only super users may change super users.');
    }
}
