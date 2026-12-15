<?php
declare(strict_types=1);

namespace Crowd\Middleware\UnauthorizedHandler;

use Authorization\Exception\Exception;
use Authorization\Middleware\UnauthorizedHandler\HandlerInterface;
use Cake\Http\Response;
use Cake\Routing\Router;
use Crowd\Auth\CrowdAuthenticationProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Guests who may not open a page go to the sign-in page (and come back
 * after signing in); signed-in users get "403 Forbidden".
 */
class GuestRedirectHandler implements HandlerInterface
{
    /**
     * @param \Authorization\Exception\Exception $exception Exception
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param array<string, mixed> $options Options
     * @return \Psr\Http\Message\ResponseInterface
     */
    public function handle(
        Exception $exception,
        ServerRequestInterface $request,
        array $options = [],
    ): ResponseInterface {
        $login = CrowdAuthenticationProvider::loginUrl();
        if ($request->getAttribute('identity') !== null || $login === null || $request->getMethod() !== 'GET') {
            throw $exception;
        }

        $uri = $request->getUri();
        $target = $uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '');
        // Without the base path, like cakephp/authentication's own redirect.
        $url = Router::url($login + ['?' => ['redirect' => $target]]);

        return (new Response())->withStatus(302)->withHeader('Location', $url);
    }
}
