<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller\Manage;

class PermissionsTest extends ManageTestCase
{
    public function testMatrix(): void
    {
        $this->Permissions->allow($this->editor->id, 'Admin/Articles', 'edit');
        $this->signIn($this->admin);
        $this->get('/admin/crowd/permissions');

        $this->assertResponseOk();
        // Columns: the roles without the super role.
        $this->assertResponseContains('<th scope="col" class="text-center">Editor</th>');
        $this->assertResponseNotContains('<th scope="col" class="text-center">Administrator</th>');
        $this->assertResponseContains('Super roles may open everything: Administrator.');
        // Rows from the controllers; public actions are not editable.
        $this->assertResponseContains('<code>Admin/Articles</code>');
        $this->assertResponseContains('open to everybody');
        $this->assertResponseRegExp(
            '/name="grants\[' . $this->editor->id . '\]\[\]" value="Admin\/Articles::edit"[^>]*checked/',
        );
    }

    public function testGuestsAndSignedInColumns(): void
    {
        $this->signIn($this->admin);
        $this->get('/admin/crowd/permissions');

        $this->assertResponseContains('<th scope="col" class="text-center">Guests</th>');
        $this->assertResponseContains('<th scope="col" class="text-center">Signed-in users</th>');
        // Attributes tick the cells by default; they can be unticked.
        $this->assertResponseRegExp('/name="guests\[\]" value="Pages::open"[^>]*checked/');
        $this->assertResponseRegExp('/name="users\[\]" value="Pages::secret"[^>]*checked/');
        $this->assertResponseRegExp('/name="guests\[\]" value="Pages::hidden" id="[^"]+" data-crowd/');
        // Sign-in and the way back after "sign in as" cannot be changed.
        $this->assertResponseContains('always open to everybody');
        $this->assertResponseContains('always open to everybody signed in');
        $this->assertResponseNotContains('value="Crowd.Account::login"');
        $this->assertResponseNotContains('value="Crowd.Profile::stopImpersonating"');
    }

    public function testLockAndOpenForGuests(): void
    {
        $this->signIn($this->admin);
        $this->post('/admin/crowd/permissions', ['guests_shown' => '1', 'guests' => ['', 'Pages::hidden', 'Crowd.People::view']]);
        $this->assertRedirect('/admin/crowd/permissions');

        /** @var \Crowd\Model\Table\AccessTable $access */
        $access = $this->getTableLocator()->get('Crowd.Access');
        // Only controllers that differ from their defaults are stored.
        $cells = $access->cells();
        ksort($cells['guests']['Pages']);
        $this->assertSame(['guests' => ['Pages' => ['*' => false, 'hidden' => true, 'open' => false, 'secret' => false]]], $cells);
        $entry = $this->Log->find()->where(['event' => 'permissions_changed', 'target' => 'guests'])->firstOrFail();
        $this->assertSame(['allowed' => ['Pages::hidden'], 'denied' => ['Pages::open']], $entry->detailList());

        $this->_session = [];
        $this->get('/open');
        $this->assertRedirectContains('/login');
        $this->get('/hidden');
        $this->assertResponseOk();
        $this->get('/login');
        $this->assertResponseOk();

        // Ticked like the defaults again: nothing is stored.
        $this->signIn($this->admin);
        $this->post('/admin/crowd/permissions', ['guests_shown' => '1', 'guests' => ['', 'Pages::open', 'Crowd.People::view']]);
        $this->assertSame([], $access->cells());
    }

    public function testSignedInColumn(): void
    {
        $ann = $this->user('ann@example.com', []);
        $this->signIn($this->admin);
        $this->post('/admin/crowd/permissions', ['users_shown' => '1', 'users' => ['', 'Pages::hidden']]);

        $entry = $this->Log->find()->where(['event' => 'permissions_changed', 'target' => 'signed-in'])->firstOrFail();
        $details = $entry->detailList();
        $this->assertSame(['Pages::hidden'], $details['allowed']);
        // Unticked: also the profile pages, ticked by default.
        $this->assertContains('Pages::secret', $details['denied']);
        $this->assertContains('Crowd.Profile::*', $details['denied']);

        $this->signIn($ann);
        $this->get('/hidden');
        $this->assertResponseOk();
        $this->get('/secret');
        $this->assertResponseCode(403);
        $this->_session = [];
        $this->get('/hidden');
        $this->assertRedirectContains('/login');
    }

    public function testSave(): void
    {
        $this->Permissions->allow($this->editor->id, 'Admin/Articles', 'edit');
        $this->Permissions->allow($this->editor->id, 'Gone', 'old');
        $this->signIn($this->admin);

        $this->post('/admin/crowd/permissions', ['grants' => [
            $this->editor->id => ['', 'Admin/Articles::index', 'Admin/Articles::*', 'Not/Real::thing'],
            $this->manager->id => [''],
        ]]);

        $this->assertRedirect('/admin/crowd/permissions');
        $rows = $this->Permissions->find()->where(['role_id' => $this->editor->id])
            ->orderBy(['resource' => 'asc', 'action' => 'asc'])->all()
            ->map(fn($p) => $p->resource . '::' . $p->action)->toList();
        // Unknown keys are ignored; cells of vanished actions stay for `prune`.
        $this->assertSame(['Admin/Articles::*', 'Admin/Articles::index', 'Gone::old'], $rows);
        // The manager's column was empty: its user permissions are gone.
        $this->assertSame(0, $this->Permissions->find()->where(['role_id' => $this->manager->id])->count());

        $entry = $this->Log->find()->where(['event' => 'permissions_changed', 'target' => 'editor'])->firstOrFail();
        $this->assertSame([
            'allowed' => ['Admin/Articles::index', 'Admin/Articles::*'],
            'denied' => ['Admin/Articles::edit'],
        ], $entry->detailList());
    }

    public function testSaveOneRoleLeavesTheOthers(): void
    {
        $this->signIn($this->admin);
        $this->post('/admin/crowd/permissions?role=' . $this->editor->id, ['grants' => [
            $this->editor->id => ['Admin/Articles::index'],
            $this->manager->id => [''],
        ]]);

        $this->assertRedirect('/admin/crowd/permissions?role=' . $this->editor->id);
        $this->assertSame(1, $this->Permissions->find()->where(['role_id' => $this->manager->id])->count());
    }

    public function testTheNewPermissionWorksAtOnce(): void
    {
        $ann = $this->user('ann@example.com', [$this->editor]);
        $this->signIn($ann);
        $this->get('/admin/articles');
        $this->assertResponseCode(403);

        $this->signIn($this->admin);
        $this->post('/admin/crowd/permissions', ['grants' => [$this->editor->id => ['Admin/Articles::index']]]);

        $this->signIn($ann);
        $this->get('/admin/articles');
        $this->assertResponseOk();
    }
}
