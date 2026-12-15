<?php
declare(strict_types=1);

namespace Crowd\Integration;

use Cake\Http\ServerRequest;
use Croute\Visibility\VisibilityCheckerInterface;
use Crowd\Model\Entity\User;
use Crowd\Permission\Action;
use Crowd\Permission\PermissionChecker;

/**
 * Hides Croute menu items the user may not open: route items and links to
 * pages of this app are checked against Crowd's permissions; external
 * links stay. An item may also name roles in its `permissions` field:
 * `{"roles": ["editor", "manager"]}` shows it only to users with one of
 * them (and super users).
 *
 * Crowd registers it as `Croute.visibilityChecker` when Croute is loaded
 * and no other checker is set (`Crowd.croute` = false switches it off).
 */
class CrouteVisibilityChecker implements VisibilityCheckerInterface
{
    /**
     * @param \Crowd\Permission\PermissionChecker $checker Checker
     */
    public function __construct(protected PermissionChecker $checker = new PermissionChecker())
    {
    }

    /**
     * @param array<string, mixed> $item Stored item
     * @param \Cake\Http\ServerRequest|null $request Current request
     * @return bool
     */
    public function isVisible(array $item, ?ServerRequest $request): bool
    {
        $user = $request?->getAttribute('identity')?->getOriginalData();
        $user = $user instanceof User ? $user : null;

        $roles = array_filter((array)($item['permissions']['roles'] ?? []), 'is_string');
        if ($roles !== [] && !$this->hasRole($user, $roles)) {
            return false;
        }

        $action = match ($item['type'] ?? null) {
            'route' => Action::fromParams((array)($item['route'] ?? [])),
            'link' => is_string($item['url'] ?? null)
                ? Action::fromPath($item['url'], (string)$request?->getAttribute('base'))
                : null,
            default => null,
        };

        return $action === null || $this->checker->allows($user, $action);
    }

    /**
     * @param \Crowd\Model\Entity\User|null $user User
     * @param array<string> $aliases Role aliases
     * @return bool
     */
    protected function hasRole(?User $user, array $aliases): bool
    {
        if ($user === null) {
            return false;
        }
        if ($user->isSuper()) {
            return true;
        }
        foreach ($user->roles ?? [] as $role) {
            if (in_array($role->alias, $aliases, true)) {
                return true;
            }
        }

        return false;
    }
}
