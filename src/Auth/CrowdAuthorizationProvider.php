<?php
declare(strict_types=1);

namespace Crowd\Auth;

use Authorization\AuthorizationService;
use Authorization\AuthorizationServiceInterface;
use Authorization\AuthorizationServiceProviderInterface;
use Authorization\Policy\MapResolver;
use Authorization\Policy\OrmResolver;
use Authorization\Policy\ResolverCollection;
use Cake\Http\ServerRequest;
use Crowd\Policy\RequestPolicy;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Requests go to Crowd's RequestPolicy (the permission matrix); entities
 * and tables to the app's own policies (`App\Policy\ArticlePolicy` …), so
 * rules like "only your own articles" can be added in the usual way.
 */
class CrowdAuthorizationProvider implements AuthorizationServiceProviderInterface
{
    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request Request
     * @return \Authorization\AuthorizationServiceInterface
     */
    public function getAuthorizationService(ServerRequestInterface $request): AuthorizationServiceInterface
    {
        $map = new MapResolver();
        $map->map(ServerRequest::class, RequestPolicy::class);

        return new AuthorizationService(new ResolverCollection([$map, new OrmResolver()]));
    }
}
