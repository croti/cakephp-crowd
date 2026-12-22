<?php
declare(strict_types=1);

namespace Crowd\Auth;

use Authentication\AuthenticationService;
use Authentication\AuthenticationServiceInterface;
use Authentication\AuthenticationServiceProviderInterface;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Builds the authentication service from the `Crowd` config:
 *
 * - the session keeps only the user id and loads the user on each request,
 *   so blocking a user takes effect at once,
 * - the sign-in form accepts the e-mail address or the user name,
 * - "stay signed in" sets an encrypted cookie (HttpOnly, SameSite=Lax, and
 *   Secure when the request came over https).
 *
 * Only active users can sign in (finder `active`).
 */
class CrowdAuthenticationProvider implements AuthenticationServiceProviderInterface
{
    /**
     * Session key of the real user while they impersonate another one
     * (cakephp/authentication's default).
     */
    public const IMPERSONATOR_KEY = 'AuthImpersonate';

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @return \Authentication\AuthenticationServiceInterface
     */
    public function getAuthenticationService(ServerRequestInterface $request): AuthenticationServiceInterface
    {
        $loginUrl = static::loginUrl();
        // Also matches when the sign-in route is bound to a host (`_host`).
        $urlChecker = ['className' => RouteUrlChecker::class];
        $resolver = [
            'className' => 'Authentication.Orm',
            'userModel' => 'Crowd.Users',
            'finder' => 'active',
        ];
        // Signing in with a password also needs the account not locked.
        $signIn = ['finder' => 'signIn'] + $resolver;

        $authenticators = [
            'Authentication.PrimaryKeySession' => [
                'identifier' => [
                    'className' => 'Authentication.Token',
                    'tokenField' => 'id',
                    'dataField' => 'key',
                    'resolver' => $resolver,
                ],
            ],
            'Authentication.Form' => [
                'loginUrl' => $loginUrl,
                'urlChecker' => $urlChecker,
                'fields' => ['username' => 'identity', 'password' => 'password'],
                'identifier' => [
                    'className' => 'Authentication.Password',
                    'fields' => [
                        'username' => (array)Configure::read('Crowd.identityFields', ['email']),
                        'password' => 'password',
                    ],
                    'resolver' => $signIn,
                ],
            ],
        ];

        $cookie = Configure::read('Crowd.remember.cookie');
        if (is_string($cookie) && $cookie !== '') {
            $authenticators['Authentication.Cookie'] = [
                'loginUrl' => $loginUrl,
                'urlChecker' => $urlChecker,
                'rememberMeField' => 'remember_me',
                'fields' => ['username' => 'email', 'password' => 'password'],
                'cookie' => [
                    'name' => $cookie,
                    'expires' => (string)Configure::read('Crowd.remember.expires', '+30 days'),
                    'httponly' => true,
                    'secure' => static::isHttps($request),
                    'samesite' => 'Lax',
                ],
                'identifier' => [
                    'className' => 'Authentication.Password',
                    'fields' => ['username' => 'email', 'password' => 'password'],
                    'resolver' => $signIn,
                ],
            ];
        }

        return new AuthenticationService([
            'authenticators' => $authenticators,
            'unauthenticatedRedirect' => $loginUrl,
            'queryParam' => 'redirect',
            'redirectValidation' => ['enabled' => true],
        ]);
    }

    /**
     * Whether the request came over https, also behind a proxy that says so
     * in `X-Forwarded-Proto` (it only decides whether cookies are Secure).
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @return bool
     */
    public static function isHttps(ServerRequestInterface $request): bool
    {
        if ($request instanceof ServerRequest && $request->is('https')) {
            return true;
        }

        return $request->getUri()->getScheme() === 'https'
            || strtolower(trim($request->getHeaderLine('X-Forwarded-Proto'))) === 'https';
    }

    /**
     * Route of the sign-in page, or null when Crowd has no account routes.
     * A route, not a URL: the authenticators compare it with the request
     * themselves, including the app's base path.
     *
     * @return array<string, mixed>|null
     */
    public static function loginUrl(): ?array
    {
        if (!is_string(Configure::read('Crowd.account.path'))) {
            return null;
        }

        return ['plugin' => 'Crowd', 'prefix' => false, 'controller' => 'Account', 'action' => 'login'];
    }
}
