<?php
declare(strict_types=1);

namespace Crowd\Policy;

use Authorization\IdentityInterface;
use Authorization\Policy\RequestPolicyInterface;
use Cake\Http\ServerRequest;
use Crowd\Model\Entity\User;
use Crowd\Permission\Action;
use Crowd\Permission\PermissionChecker;

/**
 * Checks every request against the permission matrix.
 */
class RequestPolicy implements RequestPolicyInterface
{
    /**
     * @param \Crowd\Permission\PermissionChecker $checker Checker
     */
    public function __construct(protected PermissionChecker $checker = new PermissionChecker())
    {
    }

    /**
     * @param \Authorization\IdentityInterface|null $identity Identity
     * @param \Cake\Http\ServerRequest $request Request
     * @return bool
     */
    public function canAccess(?IdentityInterface $identity, ServerRequest $request): bool
    {
        $action = Action::fromParams($request->getAttribute('params') ?? []);
        if ($action === null) {
            return true;
        }
        $user = $identity?->getOriginalData();

        return $this->checker->allows($user instanceof User ? $user : null, $action);
    }
}
