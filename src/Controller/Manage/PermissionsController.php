<?php
declare(strict_types=1);

namespace Crowd\Controller\Manage;

use Cake\Http\Response;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\Permission;
use Crowd\Model\Entity\Role;
use Crowd\Model\Table\GuestPermissionsTable;
use Crowd\Model\Table\PermissionsTable;
use Crowd\Permission\Action;
use Crowd\Permission\ActionScanner;
use Crowd\Permission\PermissionChecker;
use function Cake\I18n\__d;

/**
 * The permission matrix: the actions of all controllers (rows) against
 * guests and the roles (columns). Actions that are always open
 * (`Crowd.access.always`) or open to every signed-in user, and super
 * roles, need no cell; they are shown, not editable.
 */
class PermissionsController extends AppController
{
    protected PermissionsTable $Permissions;

    protected GuestPermissionsTable $GuestPermissions;

    protected PermissionChecker $checker;

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \Crowd\Model\Table\PermissionsTable $permissions */
        $permissions = $this->fetchTable('Crowd.Permissions');
        $this->Permissions = $permissions;
        /** @var \Crowd\Model\Table\GuestPermissionsTable $guests */
        $guests = $this->fetchTable('Crowd.GuestPermissions');
        $this->GuestPermissions = $guests;
        $this->checker = new PermissionChecker();
    }

    /**
     * Show the matrix; POST saves the columns shown.
     *
     * @return \Cake\Http\Response|null
     */
    public function index(): ?Response
    {
        $groups = $this->groups();
        $all = $this->Permissions->Roles->find()->orderBy(['name' => 'asc'])->all()->toList();
        /** @var list<\Crowd\Model\Entity\Role> $all */
        $super = array_values(array_filter($all, fn(Role $role): bool => $role->is_super));
        $roles = array_values(array_filter($all, fn(Role $role): bool => !$role->is_super));
        $only = (int)$this->request->getQuery('role', 0);
        if ($only > 0) {
            $roles = array_values(array_filter($roles, fn(Role $role): bool => $role->id === $only));
        }

        $fixed = $this->fixed($groups);
        if ($this->request->is(['post', 'put'])) {
            $this->saveGuests($this->guests($groups, $fixed));
            $this->save($roles, $this->validKeys($groups, $fixed));
            $this->Flash->success(__d('crowd', 'The permissions are saved.'));

            return $this->redirect(['action' => 'index', '?' => $only > 0 ? ['role' => $only] : []]);
        }

        $this->set(compact('groups', 'roles', 'super', 'only', 'fixed'));
        $this->set('guests', $this->guests($groups, $fixed));
        $this->set('grants', $this->grants());
        $this->set('allRoles', $all);

        return null;
    }

    /**
     * Matrix actions by controller, controllers by plugin.
     *
     * @return array<string, array<string, list<\Crowd\Permission\Action>>> plugin label => resource => actions
     */
    protected function groups(): array
    {
        $groups = [];
        foreach ((new ActionScanner())->scan() as $action) {
            $plugin = $action->plugin ?? __d('crowd', 'App');
            $groups[$plugin][$action->resource()][] = $action;
        }

        return $groups;
    }

    /**
     * Level of the actions the matrix cannot change: key => public|signedIn.
     *
     * @param array<string, array<string, list<\Crowd\Permission\Action>>> $groups Groups
     * @return array<string, string>
     */
    protected function fixed(array $groups): array
    {
        $fixed = [];
        foreach ($groups as $resources) {
            foreach ($resources as $actions) {
                foreach ($actions as $action) {
                    $level = $action->isAllRecords() ? null : $this->checker->fixedAccess($action);
                    if ($level !== null) {
                        $fixed[$action->key()] = $level;
                    }
                }
            }
        }

        return $fixed;
    }

    /**
     * Every key a role cell may have: each changeable action and `Resource::*`.
     *
     * @param array<string, array<string, list<\Crowd\Permission\Action>>> $groups Groups
     * @param array<string, string> $fixed Fixed levels
     * @return array<string, true>
     */
    protected function validKeys(array $groups, array $fixed): array
    {
        $keys = [];
        foreach ($groups as $resources) {
            foreach ($resources as $resource => $actions) {
                $open = array_filter($actions, fn(Action $a): bool => !isset($fixed[$a->key()]));
                if ($open === []) {
                    continue;
                }
                $keys[$resource . '::*'] = true;
                foreach ($open as $action) {
                    $keys[$action->key()] = true;
                }
            }
        }

        return $keys;
    }

    /**
     * The guests column per controller: its keys (action or `*`) with the
     * default and the current state, and whether it is stored.
     *
     * @param array<string, array<string, list<\Crowd\Permission\Action>>> $groups Groups
     * @param array<string, string> $fixed Fixed levels
     * @return array<string, array{stored: bool, keys: array<string, array{default: bool, on: bool}>}>
     */
    protected function guests(array $groups, array $fixed): array
    {
        $cells = $this->checker->guestCells();
        $guests = [];
        foreach ($groups as $resources) {
            foreach ($resources as $resource => $actions) {
                $open = array_filter(
                    $actions,
                    fn(Action $a): bool => !$a->isAllRecords() && !isset($fixed[$a->key()]),
                );
                if ($open === []) {
                    continue;
                }
                $first = reset($open);
                $all = new Action($first->plugin, $first->prefix, $first->controller, '*');
                $stored = $cells[$resource] ?? null;
                $keys = [];
                foreach (array_merge([$all], array_values($open)) as $action) {
                    $default = $this->checker->defaultAccess($action) === Action::PUBLIC;
                    $keys[$action->action] = [
                        'default' => $default,
                        'on' => $stored !== null ? ($stored[$action->action] ?? false) : $default,
                    ];
                }
                $guests[$resource] = ['stored' => $stored !== null, 'keys' => $keys];
            }
        }

        return $guests;
    }

    /**
     * Stored cells: role id => key => true.
     *
     * @return array<int, array<string, true>>
     */
    protected function grants(): array
    {
        $grants = [];
        foreach ($this->Permissions->find()->all() as $permission) {
            /** @var \Crowd\Model\Entity\Permission $permission */
            $grants[$permission->role_id][$permission->resource . '::' . $permission->action] = true;
        }

        return $grants;
    }

    /**
     * Store the submitted guests column. A controller whose cells equal
     * its defaults is not stored, so later changes of the defaults apply.
     *
     * @param array<string, array{stored: bool, keys: array<string, array{default: bool, on: bool}>}> $guests Current column
     * @return void
     */
    protected function saveGuests(array $guests): void
    {
        if (!$this->request->getData('guests_shown')) {
            return;
        }
        $submitted = array_flip(array_filter((array)$this->request->getData('guests'), 'is_string'));
        $allowed = [];
        $denied = [];
        foreach ($guests as $resource => $column) {
            $wanted = [];
            $defaults = [];
            $current = [];
            foreach ($column['keys'] as $action => $cell) {
                $wanted[$action] = isset($submitted[$resource . '::' . $action]);
                $defaults[$action] = $cell['default'];
                $current[$action] = $cell['on'];
            }
            if ($wanted === $current) {
                continue;
            }
            $this->GuestPermissions->store($resource, $wanted === $defaults ? null : $wanted);
            foreach ($wanted as $action => $on) {
                if ($on && !$current[$action]) {
                    $allowed[] = $resource . '::' . $action;
                } elseif (!$on && $current[$action]) {
                    $denied[] = $resource . '::' . $action;
                }
            }
        }
        if ($allowed !== [] || $denied !== []) {
            $this->audit(LogEntry::PERMISSIONS_CHANGED, 'guests', array_filter(compact('allowed', 'denied')));
        }
    }

    /**
     * Store the submitted columns. Cells for actions that no longer exist
     * are left alone (`crowd permissions prune` removes them).
     *
     * @param list<\Crowd\Model\Entity\Role> $roles Columns shown
     * @param array<string, true> $valid Valid keys
     * @return void
     */
    protected function save(array $roles, array $valid): void
    {
        $submitted = (array)$this->request->getData('grants');
        $stored = $this->grants();

        foreach ($roles as $role) {
            $wanted = [];
            foreach ((array)($submitted[$role->id] ?? []) as $key) {
                if (is_string($key) && isset($valid[$key])) {
                    $wanted[$key] = true;
                }
            }
            $have = array_intersect_key($stored[$role->id] ?? [], $valid);
            $added = array_keys(array_diff_key($wanted, $have));
            $removed = array_keys(array_diff_key($have, $wanted));
            if ($added === [] && $removed === []) {
                continue;
            }

            $this->Permissions->getConnection()->transactional(function () use ($role, $added, $removed): void {
                foreach ($added as $key) {
                    [$resource, $action] = explode('::', $key, 2);
                    $this->Permissions->saveOrFail(new Permission(
                        ['role_id' => $role->id, 'resource' => $resource, 'action' => $action],
                    ));
                }
                foreach ($removed as $key) {
                    [$resource, $action] = explode('::', $key, 2);
                    $this->Permissions->deleteAll(
                        ['role_id' => $role->id, 'resource' => $resource, 'action' => $action],
                    );
                }
            });
            $this->Permissions->afterSave();
            $this->audit(LogEntry::PERMISSIONS_CHANGED, $role->alias, array_filter([
                'allowed' => $added,
                'denied' => $removed,
            ]));
        }
    }
}
