<?php
declare(strict_types=1);

namespace Crowd\Controller\Manage;

use Cake\Http\Response;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\Permission;
use Crowd\Model\Entity\Role;
use Crowd\Model\Table\PermissionsTable;
use Crowd\Permission\Action;
use Crowd\Permission\ActionScanner;
use function Cake\I18n\__d;

/**
 * The permission matrix: the actions of all controllers (rows) against the
 * roles (columns). Public and signed-in actions and super roles need no
 * cell; they are shown, not editable.
 */
class PermissionsController extends AppController
{
    protected PermissionsTable $Permissions;

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \Crowd\Model\Table\PermissionsTable $permissions */
        $permissions = $this->fetchTable('Crowd.Permissions');
        $this->Permissions = $permissions;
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

        if ($this->request->is(['post', 'put'])) {
            $this->save($roles, $this->validKeys($groups));
            $this->Flash->success(__d('crowd', 'The permissions are saved.'));

            return $this->redirect(['action' => 'index', '?' => $only > 0 ? ['role' => $only] : []]);
        }

        $this->set(compact('groups', 'roles', 'super', 'only'));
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
     * Every key a cell may have: each action and `Resource::*`.
     *
     * @param array<string, array<string, list<\Crowd\Permission\Action>>> $groups Groups
     * @return array<string, true>
     */
    protected function validKeys(array $groups): array
    {
        $keys = [];
        foreach ($groups as $resources) {
            foreach ($resources as $resource => $actions) {
                $matrix = array_filter($actions, fn(Action $a): bool => $a->access === Action::MATRIX);
                if ($matrix === []) {
                    continue;
                }
                $keys[$resource . '::*'] = true;
                foreach ($matrix as $action) {
                    $keys[$action->key()] = true;
                }
            }
        }

        return $keys;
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
