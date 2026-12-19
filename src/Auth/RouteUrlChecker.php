<?php
declare(strict_types=1);

namespace Crowd\Auth;

use Authentication\UrlChecker\DefaultUrlChecker;
use Cake\Routing\Router;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Login URL check that also works with host-bound routes.
 *
 * The plugin's DefaultUrlChecker compares `Router::url($loginRoute)` with
 * the path of the request. A route with a `_host` (e.g. the sign-in page
 * on an admin domain) always gives an absolute URL,
 * `http://admin.example.com/login`, which never equals `/login`: the form
 * and the "stay signed in" cookie would never sign anybody in.
 *
 * This checker compares the path, base path included, and the host as well
 * when the login URL has one. With `checkFullUrl` it behaves like the
 * DefaultUrlChecker.
 */
class RouteUrlChecker extends DefaultUrlChecker
{
    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param array<array-key, mixed>|string $loginUrls A URL, a route, or a list of them
     * @param array<string, mixed> $options Options
     * @return bool
     */
    public function check(ServerRequestInterface $request, array|string $loginUrls, array $options = []): bool
    {
        $options = $this->_mergeDefaultOptions($options);
        if ($options['checkFullUrl']) {
            return parent::check($request, $loginUrls, $options);
        }

        $list = is_array($loginUrls) && $loginUrls !== [] && array_is_list($loginUrls);
        foreach ($list ? $loginUrls : [$loginUrls] as $loginUrl) {
            if ((is_string($loginUrl) || is_array($loginUrl)) && $this->matches($request, $loginUrl)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the request goes to one login URL: same path, and same host
     * if the URL names one.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @param array<array-key, mixed>|string $loginUrl A URL or a route
     * @return bool
     */
    protected function matches(ServerRequestInterface $request, array|string $loginUrl): bool
    {
        $url = Router::url($loginUrl);

        $host = parse_url($url, PHP_URL_HOST);
        if (is_string($host) && strcasecmp($host, $request->getUri()->getHost()) !== 0) {
            return false;
        }
        $path = parse_url($url, PHP_URL_PATH);

        return (is_string($path) && $path !== '' ? $path : '/') === $this->_getUrlFromRequest($request);
    }
}
