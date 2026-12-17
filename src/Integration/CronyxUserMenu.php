<?php
declare(strict_types=1);

namespace Crowd\Integration;

use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Event\EventListenerInterface;
use Cake\Event\EventManager;
use Closure;
use Crowd\Auth\CrowdAuthenticationProvider;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\User;
use Crowd\Permission\Action;
use Crowd\Permission\PermissionChecker;
use ReflectionFunction;
use function Cake\I18n\__d;

/**
 * Fills Cronyx's user menu from Crowd before each page is rendered:
 *
 * - the signed-in user's name, e-mail address and roles (`cronyxUser`),
 * - links to the profile, back from "sign in as", the management pages
 *   (if allowed), before the app's own links (`Cronyx.admin.user.links`),
 * - sign out (`Cronyx.admin.user.logout`, unless the app set one),
 * - the button of the frontend navbar (`Cronyx.navbar.cta`, unless the app
 *   set one): "Sign in" for guests; for signed-in users their name, but only
 *   when Cronyx's frontend user menu is off (`Cronyx.navbar.userMenu` = false),
 *   since that menu already shows them.
 *
 * Registered by Crowd when Cronyx is loaded (`Crowd.cronyx` = false: off).
 */
class CronyxUserMenu implements EventListenerInterface
{
    /**
     * The app's own settings, before Crowd adds to them.
     *
     * @var array{links: array<mixed>, logout: mixed, cta: mixed}|null
     */
    protected ?array $original = null;

    /**
     * The instance listening on the global event manager, if any.
     *
     * @return self|null
     */
    public static function registered(): ?self
    {
        foreach (EventManager::instance()->listeners('Controller.beforeRender') as $listener) {
            $callable = $listener['callable'] ?? null;
            $object = match (true) {
                $callable instanceof Closure => (new ReflectionFunction($callable))->getClosureThis(),
                is_array($callable) => $callable[0] ?? null,
                default => null,
            };
            if ($object instanceof self) {
                return $object;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function implementedEvents(): array
    {
        return ['Controller.beforeRender' => 'beforeRender'];
    }

    /**
     * @param \Cake\Event\EventInterface<object> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        $controller = $event->getSubject();
        if (!$controller instanceof Controller) {
            return;
        }
        $this->original ??= [
            'links' => (array)Configure::read('Cronyx.admin.user.links', []),
            'logout' => Configure::read('Cronyx.admin.user.logout'),
            'cta' => Configure::read('Cronyx.navbar.cta'),
        ];
        Configure::write('Cronyx.admin.user.links', $this->original['links']);
        Configure::write('Cronyx.admin.user.logout', $this->original['logout']);
        Configure::write('Cronyx.navbar.cta', $this->original['cta']);

        $request = $controller->getRequest();
        $user = $request->getAttribute('identity')?->getOriginalData();
        $accountRoutes = is_string(Configure::read('Crowd.account.path'));

        if (!$user instanceof User) {
            if ($this->original['cta'] === null && $accountRoutes) {
                Configure::write('Cronyx.navbar.cta', [
                    'label' => __d('crowd', 'Sign in'),
                    'url' => $this->url('Account', 'login'),
                ]);
            }

            return;
        }

        $impersonating = $request->getSession()->check(CrowdAuthenticationProvider::IMPERSONATOR_KEY);
        $roles = array_map(fn($role): string => $role->name, $user->roles ?? []);
        $controller->set('cronyxUser', [
            'name' => $user->display_name,
            'email' => $user->email,
            'role' => $impersonating ? __d('crowd', 'Signed in as this user') : implode(', ', $roles),
            'avatar' => $user->avatarUrl(),
        ]);
        if (!$accountRoutes) {
            return;
        }

        $links = [];
        if ($impersonating) {
            $links[] = [
                'label' => __d('crowd', 'Back to my account'),
                'url' => $this->url('Profile', 'stopImpersonating'),
                'icon' => 'arrow-return-left',
            ];
        }
        $links[] = [
            'label' => __d('crowd', 'Your profile'),
            'url' => CrowdPlugin::profileUrl(),
            'icon' => 'person',
        ];
        if (CrowdPlugin::path() !== null) {
            $manage = new Action('Crowd', CrowdPlugin::prefix(), 'Users', 'index');
            if ((new PermissionChecker())->allows($user, $manage)) {
                $links[] = [
                    'label' => __d('crowd', 'Users and permissions'),
                    'url' => CrowdPlugin::url(['controller' => 'Users', 'action' => 'index']),
                    'icon' => 'people',
                ];
            }
        }
        if ($this->original['links'] !== []) {
            $links[] = ['divider' => true];
        }
        Configure::write('Cronyx.admin.user.links', array_merge($links, $this->original['links']));

        if ($this->original['logout'] === null) {
            Configure::write('Cronyx.admin.user.logout', $this->url('Account', 'logout'));
        }
        // Cronyx shows signed-in users its user menu in the navbar; the name button only without it.
        if ($this->original['cta'] === null && Configure::read('Cronyx.navbar.userMenu') === false) {
            Configure::write('Cronyx.navbar.cta', [
                'label' => $user->display_name,
                'url' => CrowdPlugin::profileUrl(),
            ]);
        }
    }

    /**
     * A route, not a string: Cronyx builds the URL, with the app's base path.
     *
     * @param string $controller Crowd controller
     * @param string $action Action
     * @return array<string, mixed>
     */
    protected function url(string $controller, string $action): array
    {
        return ['plugin' => 'Crowd', 'prefix' => false, 'controller' => $controller, 'action' => $action];
    }
}
