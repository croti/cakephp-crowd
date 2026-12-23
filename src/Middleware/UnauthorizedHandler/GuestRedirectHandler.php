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
 * after signing in), for GET and HEAD; other methods and signed-in users get
 * "403 Forbidden".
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
        // HEAD like GET (monitors, link checkers): a redirect, not a 403 in the error log
        $reading = in_array($request->getMethod(), ['GET', 'HEAD'], true);
        if ($request->getAttribute('identity') !== null || $login === null || !$reading) {
            throw $exception;
        }

        $uri = $request->getUri();
        $target = $uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '');
        // Without the base path, like cakephp/authentication's own redirect.
        $url = Router::url($login + ['?' => ['redirect' => $target]]);

        return (new Response())->withStatus(302)->withHeader('Location', $url);
    }
}
