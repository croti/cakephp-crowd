<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller\Manage;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Configure;
use Cake\I18n\DateTime;

class LogTest extends ManageTestCase
{
    use ConsoleIntegrationTestTrait;

    public function testSignInsAreLogged(): void
    {
        $this->post('/login', ['identity' => 'admin@example.com', 'password' => 'wrong']);
        $this->post('/login', ['identity' => 'admin@example.com', 'password' => 'secret123']);

        $this->assertSame(['login_failed:admin@example.com', 'login:'], $this->events());
        $login = $this->Log->find()->where(['event' => 'login'])->firstOrFail();
        $this->assertSame($this->admin->id, $login->user_id);
        $this->assertSame('Admin', $login->actor);
    }

    public function testLogCanBeSwitchedOff(): void
    {
        Configure::write('Crowd.log', false);
        $this->post('/login', ['identity' => 'admin@example.com', 'password' => 'wrong']);

        $this->assertSame([], $this->events());
    }

    public function testPageWithFilter(): void
    {
        $this->Log->record('login_failed', null, 'mallory@example.com');
        $this->Log->record('user_blocked', $this->admin, 'ann@example.com');
        $this->signIn($this->admin);

        $this->get('/admin/crowd/log');
        $this->assertResponseOk();
        $this->assertResponseContains('mallory@example.com');
        $this->assertResponseContains('User blocked');

        $this->get('/admin/crowd/log?event=user_blocked');
        $this->assertResponseNotContains('mallory@example.com');
        $this->assertResponseContains('ann@example.com');
    }

    public function testDeletingAUserKeepsTheLines(): void
    {
        $ann = $this->user('ann@example.com', [], 'Ann');
        $this->Log->record('login', $ann);
        $this->Users->delete($ann);

        $entry = $this->Log->find()->firstOrFail();
        $this->assertNull($entry->user_id);
        $this->assertSame('Ann', $entry->actor);
    }

    public function testCommand(): void
    {
        $this->Log->record('login', $this->admin);
        $old = $this->Log->newEntity(['event' => 'login']);
        $old->set('created', new DateTime('-100 days'));
        $this->Log->saveOrFail($old);

        $this->exec('crowd log');
        $this->assertExitSuccess();
        $this->assertOutputContains('login');

        $this->exec('crowd log prune --days 90');
        $this->assertOutputContains('Deleted 1 lines');
        $this->assertSame(1, $this->Log->find()->count());
    }
}
