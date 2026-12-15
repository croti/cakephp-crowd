<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller;

use Authentication\Identity;
use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Cake\View\View;
use Crowd\Permission\ActionScanner;
use Crowd\Permission\Ownership;
use Crowd\Test\TestCase\Controller\Manage\ManageTestCase;
use Crowd\View\Helper\UserHelper;

/**
 * `#[OwnRecords]`: own records only, unless "all records".
 */
class OwnRecordsTest extends ManageTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        Ownership::reset();
        $this->Permissions->allow($this->editor->id, 'Notes', 'edit');
        $this->Permissions->allow($this->editor->id, 'Notes', 'index');
        $this->Permissions->allow($this->editor->id, 'Notes', 'add');
    }

    public function testOwnRecordsOnly(): void
    {
        $ann = $this->user('ann@example.com', [$this->editor]);
        $this->signIn($ann);

        $this->get('/notes/edit/' . $ann->id);
        $this->assertResponseEquals('editing');

        $this->get('/notes/edit/' . $this->admin->id);
        $this->assertResponseCode(403);

        $this->get('/notes');
        $this->assertResponseEquals('own');
    }

    public function testAllRecords(): void
    {
        $this->Permissions->allow($this->editor->id, 'Notes', 'edit@all');
        $this->Permissions->allow($this->editor->id, 'Notes', 'index@all');
        $this->signIn($this->user('ann@example.com', [$this->editor]));

        $this->get('/notes/edit/' . $this->admin->id);
        $this->assertResponseEquals('editing');
        $this->get('/notes');
        $this->assertResponseEquals('all');
    }

    public function testWholeControllerAndSuperUsers(): void
    {
        $this->Permissions->allow($this->manager->id, 'Notes', '*');
        $this->signIn($this->user('max@example.com', [$this->manager]));
        $this->get('/notes/edit/' . $this->admin->id);
        $this->assertResponseEquals('editing');

        $this->signIn($this->admin);
        $this->get('/notes/edit/999');
        $this->assertResponseEquals('editing');
    }

    public function testAssign(): void
    {
        $ann = $this->user('ann@example.com', [$this->editor]);
        $this->signIn($ann);
        $this->get('/notes/add');

        $this->assertResponseEquals((string)$ann->id);
    }

    public function testTheMatrixOffersAllRecords(): void
    {
        $keys = array_keys((new ActionScanner())->scan());
        $notes = array_values(array_filter($keys, fn($k) => str_starts_with($k, 'Notes::')));

        $this->assertSame(
            ['Notes::index', 'Notes::index@all', 'Notes::add', 'Notes::edit', 'Notes::edit@all'],
            $notes,
        );

        $this->signIn($this->admin);
        $this->get('/admin/crowd/permissions');
        $this->assertResponseContains('value="Notes::edit@all"');
        $this->assertResponseContains('also on records of others');
    }

    public function testHelper(): void
    {
        $ann = $this->user('ann@example.com', [$this->editor]);
        $ann = $this->reload($ann);
        $request = (new ServerRequest(['url' => '/notes']))->withAttribute('identity', new Identity($ann));
        $view = new View($request);
        $helper = new UserHelper($view);

        $edit = ['controller' => 'Notes', 'action' => 'edit', 1];
        $this->assertTrue($helper->can($edit, new Entity(['author_id' => $ann->id])));
        $this->assertFalse($helper->can($edit, new Entity(['author_id' => $this->admin->id])));
        $this->assertTrue($helper->can($edit));
    }
}
