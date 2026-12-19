<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller;

use Cake\Routing\Exception\MissingRouteException;
use Cake\Routing\RouteBuilder;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;
use TestApp\HostApplication;

/**
 * Signing in when Crowd's pages are bound to a host (`_host`), e.g. an admin
 * area on its own domain. Such routes give absolute URLs; the login form
 * must still recognise its own page (Crowd\Auth\RouteUrlChecker).
 */
class HostBoundLoginTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers', 'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.Log'];

    protected UsersTable $Users;

    protected User $user;

    public function setUp(): void
    {
        parent::setUp();
        if (!method_exists(RouteBuilder::class, 'setOptions')) {
            $this->markTestSkipped('RouteBuilder::setOptions() needs a newer CakePHP.');
        }
        $this->configApplication(HostApplication::class, [CONFIG]);
        $this->disableErrorHandlerMiddleware();
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->getTableLocator()->get('Crowd.Users');
        $this->Users = $users;
        $this->user = $this->Users->saveOrFail($this->Users->newEntity([
            'email' => 'ann@example.com',
            'password' => 'secret123',
        ]));
    }

    public function testLoginOnTheHost(): void
    {
        $this->configRequest(['environment' => ['HTTP_HOST' => HostApplication::HOST]]);
        $this->post('/login', ['identity' => 'ann@example.com', 'password' => 'secret123']);

        $this->assertRedirect('/');
        $this->assertSession($this->user->id, 'Auth');
    }

    public function testWrongPasswordOnTheHost(): void
    {
        $this->configRequest(['environment' => ['HTTP_HOST' => HostApplication::HOST]]);
        $this->post('/login', ['identity' => 'ann@example.com', 'password' => 'wrong']);

        $this->assertResponseOk();
        $this->assertSessionNotHasKey('Auth');
    }

    public function testNoLoginPageOnOtherHosts(): void
    {
        $this->configRequest(['environment' => ['HTTP_HOST' => 'www.example.com']]);
        $this->expectException(MissingRouteException::class);
        $this->post('/login', ['identity' => 'ann@example.com', 'password' => 'secret123']);
    }
}
