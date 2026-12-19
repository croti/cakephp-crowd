<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Auth;

use Authentication\UrlChecker\DefaultUrlChecker;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;
use Crowd\Auth\RouteUrlChecker;

class RouteUrlCheckerTest extends TestCase
{
    protected const LOGIN = ['plugin' => null, 'controller' => 'Account', 'action' => 'login'];

    protected const ADMIN_LOGIN = ['plugin' => null, 'controller' => 'AdminAccount', 'action' => 'login'];

    public function setUp(): void
    {
        parent::setUp();
        Router::reload();
        $routes = Router::createRouteBuilder('/');
        $routes->connect('/login', static::LOGIN);
        $routes->connect('/admin-login', static::ADMIN_LOGIN, ['_host' => 'admin.example.com']);
        $routes->connect('/other', ['plugin' => null, 'controller' => 'Pages', 'action' => 'other']);
    }

    public function tearDown(): void
    {
        Router::reload();
        parent::tearDown();
    }

    /**
     * A request on the given host and path, also set as the router's
     * request (context for Router::url()).
     *
     * @param string $path Path
     * @param string $host Host
     * @param string $base Base path of the app
     * @return \Cake\Http\ServerRequest
     */
    protected function request(string $path, string $host = 'example.com', string $base = ''): ServerRequest
    {
        $request = new ServerRequest([
            'url' => $path,
            'base' => $base,
            'environment' => ['HTTP_HOST' => $host, 'REQUEST_METHOD' => 'POST'],
        ]);
        Router::setRequest($request);

        return $request;
    }

    public function testRouteWithoutHost(): void
    {
        $checker = new RouteUrlChecker();

        $this->assertTrue($checker->check($this->request('/login'), static::LOGIN));
        $this->assertFalse($checker->check($this->request('/other'), static::LOGIN));
    }

    public function testStringUrl(): void
    {
        $checker = new RouteUrlChecker();

        $this->assertTrue($checker->check($this->request('/login'), '/login'));
        $this->assertFalse($checker->check($this->request('/other'), '/login'));
    }

    public function testHostBoundRoute(): void
    {
        $request = $this->request('/admin-login', 'admin.example.com');
        $this->assertSame('http://admin.example.com/admin-login', Router::url(static::ADMIN_LOGIN));

        // The reason for this class: an absolute URL never equals the path.
        $this->assertFalse((new DefaultUrlChecker())->check($request, static::ADMIN_LOGIN));
        $this->assertTrue((new RouteUrlChecker())->check($request, static::ADMIN_LOGIN));
    }

    public function testHostIsCompared(): void
    {
        $checker = new RouteUrlChecker();

        $this->assertTrue($checker->check($this->request('/admin-login', 'ADMIN.example.com'), static::ADMIN_LOGIN));
        $this->assertFalse($checker->check($this->request('/admin-login', 'www.example.com'), static::ADMIN_LOGIN));
    }

    public function testBasePath(): void
    {
        $checker = new RouteUrlChecker();

        $this->assertTrue($checker->check($this->request('/login', 'example.com', '/sub'), static::LOGIN));
        $this->assertTrue($checker->check($this->request('/admin-login', 'admin.example.com', '/sub'), static::ADMIN_LOGIN));
        $this->assertFalse($checker->check($this->request('/other', 'example.com', '/sub'), static::LOGIN));
    }

    public function testListOfUrls(): void
    {
        $checker = new RouteUrlChecker();
        $urls = [static::LOGIN, static::ADMIN_LOGIN];

        $this->assertTrue($checker->check($this->request('/login'), $urls));
        $this->assertTrue($checker->check($this->request('/admin-login', 'admin.example.com'), $urls));
        $this->assertFalse($checker->check($this->request('/other'), $urls));
    }

    public function testCheckFullUrlLikeTheDefault(): void
    {
        $checker = new RouteUrlChecker();
        $request = $this->request('/admin-login', 'admin.example.com');

        $this->assertSame(
            (new DefaultUrlChecker())->check($request, static::ADMIN_LOGIN, ['checkFullUrl' => true]),
            $checker->check($request, static::ADMIN_LOGIN, ['checkFullUrl' => true]),
        );
    }
}
