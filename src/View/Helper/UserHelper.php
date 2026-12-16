<?php
declare(strict_types=1);

namespace Crowd\View\Helper;

use Cake\Datasource\EntityInterface;
use Cake\View\Helper;
use Crowd\Auth\CrowdAuthenticationProvider;
use Crowd\Model\Entity\User;
use Crowd\Permission\Action;
use Crowd\Permission\Ownership;
use Crowd\Permission\PermissionChecker;
use function Cake\Core\h;

/**
 * The signed-in user in templates:
 *
 *     $this->User->isLoggedIn()
 *     $this->User->get('name')
 *     $this->User->can(['prefix' => 'Admin', 'controller' => 'Posts', 'action' => 'edit'])
 *     $this->User->can('/admin/posts')
 *
 * Load it in `AppView::initialize()`: `$this->addHelper('Crowd.User');`
 *
 * @extends \Cake\View\Helper<\Cake\View\View>
 */
class UserHelper extends Helper
{
    protected ?PermissionChecker $checker = null;

    /**
     * The signed-in user, or null.
     *
     * @return \Crowd\Model\Entity\User|null
     */
    public function user(): ?User
    {
        $identity = $this->getView()->getRequest()->getAttribute('identity');
        $user = $identity?->getOriginalData();

        return $user instanceof User ? $user : null;
    }

    /**
     * The profile picture of a user (default: the signed-in one), or a
     * square with the initials when there is none.
     *
     *     $this->User->avatar(null, ['size' => 32])
     *
     * Options: `size` (pixels, default 40), `class`, `alt` (default empty:
     * the name is usually right next to it), `name` (for the initials;
     * default the display name, which may be the e-mail address).
     *
     * @param \Crowd\Model\Entity\User|null $user User; null: the signed-in one
     * @param array<string, mixed> $options Options
     * @return string Empty without a user
     */
    public function avatar(?User $user = null, array $options = []): string
    {
        $user ??= $this->user();
        if ($user === null) {
            return '';
        }
        $size = max(8, (int)($options['size'] ?? 40));
        $class = trim('crowd-avatar ' . (string)($options['class'] ?? ''));
        $style = sprintf(
            'width:%1$dpx;height:%1$dpx;border-radius:50%%;flex:none;object-fit:cover;',
            $size,
        );
        $url = $user->avatarUrl();
        if ($url !== null) {
            return sprintf(
                '<img class="%s" src="%s" alt="%s" width="%d" height="%d" style="%s">',
                h($class),
                h($url),
                h((string)($options['alt'] ?? '')),
                $size,
                $size,
                $style,
            );
        }

        return sprintf(
            '<span class="%s" aria-hidden="true" style="%sdisplay:inline-flex;align-items:center;'
                . 'justify-content:center;font-weight:600;font-size:%dpx;'
                . 'background:var(--bs-secondary-bg,#e9ecef);color:var(--bs-secondary-color,#495057);">%s</span>',
            h($class . ' crowd-avatar-initials'),
            $style,
            (int)round($size * 0.4),
            h($this->initials(is_string($options['name'] ?? null) ? $options['name'] : $user->display_name)),
        );
    }

    /**
     * Up to two upper-case initials ("Ann Smith" gives "AS").
     *
     * @param string $name Name
     * @return string
     */
    public function initials(string $name): string
    {
        $words = preg_split('/[\s@._-]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $letters .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return $letters !== '' ? $letters : '?';
    }

    /**
     * @return bool
     */
    public function isLoggedIn(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Whether someone else is signed in as this user ("sign in as" in the
     * management pages). The way back: a POST to `/impersonation/stop`.
     *
     * @return bool
     */
    public function isImpersonating(): bool
    {
        $request = $this->getView()->getRequest();

        return $this->user() !== null
            && $request->getSession()->check(CrowdAuthenticationProvider::IMPERSONATOR_KEY);
    }

    /**
     * A field of the signed-in user, e.g. 'name', 'email', 'display_name'.
     *
     * @param string $field Field
     * @param mixed $default Value for guests and empty fields
     * @return mixed
     */
    public function get(string $field, mixed $default = null): mixed
    {
        return $this->user()?->get($field) ?? $default;
    }

    /**
     * Whether the user has a role (by alias).
     *
     * @param string $alias Role alias
     * @return bool
     */
    public function hasRole(string $alias): bool
    {
        foreach ($this->user()->roles ?? [] as $role) {
            if ($role->alias === $alias) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the user (or a guest) may open a URL: a route array or a path
     * of this app. Unknown URLs give false.
     *
     * With a record, for controllers with `#[OwnRecords]`: whether the
     * user may use the action on that record (their own, or all records).
     *
     *     $this->User->can(['action' => 'edit', $article->id], $article)
     *
     * @param array<string, mixed>|string $url Route or path
     * @param \Cake\Datasource\EntityInterface|null $record Record
     * @return bool
     */
    public function can(array|string $url, ?EntityInterface $record = null): bool
    {
        $action = $this->action($url);
        if ($action === null) {
            return false;
        }
        $this->checker ??= new PermissionChecker();
        if ($record !== null) {
            return (new Ownership($this->checker))->allows($this->user(), $action, $record);
        }

        return $this->checker->allows($this->user(), $action);
    }

    /**
     * @param array<string, mixed>|string $url Route or path
     * @return \Crowd\Permission\Action|null
     */
    protected function action(array|string $url): ?Action
    {
        $request = $this->getView()->getRequest();
        if (is_array($url)) {
            $current = $request->getAttribute('params') ?? [];
            $url += [
                'plugin' => $current['plugin'] ?? null,
                'prefix' => $current['prefix'] ?? null,
                'controller' => $current['controller'] ?? null,
                'action' => 'index',
            ];

            return Action::fromParams($url);
        }

        return Action::fromPath($url, (string)$request->getAttribute('base'));
    }
}
