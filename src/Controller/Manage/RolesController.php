<?php
declare(strict_types=1);

namespace Crowd\Controller\Manage;

use Cake\Http\Response;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\Role;
use Crowd\Model\Table\RolesTable;
use function Cake\I18n\__d;

/**
 * Roles: list, create, edit, delete. Only super users create or change
 * super roles.
 */
class RolesController extends AppController
{
    protected RolesTable $Roles;

    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        /** @var \Crowd\Model\Table\RolesTable $roles */
        $roles = $this->fetchTable('Crowd.Roles');
        $this->Roles = $roles;
    }

    /**
     * @return void
     */
    public function index(): void
    {
        $roles = $this->Roles->find()
            ->orderBy(['is_super' => 'desc', 'name' => 'asc'])
            ->all();
        $users = $this->Roles->getConnection()->selectQuery(
            ['role_id', 'n' => 'COUNT(*)'],
            'crowd_roles_users',
        )->groupBy('role_id')->execute()->fetchAll('assoc');
        $permissions = $this->Roles->getConnection()->selectQuery(
            ['role_id', 'n' => 'COUNT(*)'],
            'crowd_permissions',
        )->groupBy('role_id')->execute()->fetchAll('assoc');

        $this->set('roles', $roles);
        $this->set('userCounts', array_column($users, 'n', 'role_id'));
        $this->set('permissionCounts', array_column($permissions, 'n', 'role_id'));
    }

    /**
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $role = $this->Roles->newEmptyEntity();
        if ($this->request->is('post')) {
            $role = $this->Roles->patchEntity($role, (array)$this->request->getData(), $this->patchOptions());
            if ($this->Roles->save($role)) {
                $this->audit(LogEntry::ROLE_CREATED, $role->alias);
                $this->Flash->success(__d('crowd', 'The role {0} is created.', $role->name));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__d('crowd', 'Please check your entries.'));
        }
        $this->set('role', $role);
        $this->render('form');

        return null;
    }

    /**
     * @param string $id Role id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        $role = $this->Roles->get($id);
        if (!$this->mayTouch($role)) {
            return $this->redirect(['action' => 'index']);
        }
        if ($this->request->is(['post', 'put', 'patch'])) {
            $wasSuper = $role->is_super;
            $role = $this->Roles->patchEntity($role, (array)$this->request->getData(), $this->patchOptions());
            if ($wasSuper && !$role->is_super && $this->leavesNoSuper($role)) {
                $role->setError('is_super', [__d('crowd', 'Nobody else would be a super user any more.')]);
            }
            $changes = [];
            foreach ($role->getDirty() as $field) {
                $changes[$field] = ['from' => $role->getOriginal($field), 'to' => $role->get($field)];
            }
            if (!$role->hasErrors() && $this->Roles->save($role)) {
                if ($changes !== []) {
                    $this->audit(LogEntry::ROLE_CHANGED, $role->alias, $changes);
                }
                $this->Flash->success(__d('crowd', 'The role {0} is saved.', $role->name));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__d('crowd', 'Please check your entries.'));
        }
        $this->set('role', $role);
        $this->render('form');

        return null;
    }

    /**
     * @param string $id Role id
     * @return \Cake\Http\Response|null
     */
    public function delete(string $id): ?Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $role = $this->Roles->get($id);
        if (!$this->mayTouch($role)) {
            return $this->redirect(['action' => 'index']);
        }
        if ($role->is_super && $this->leavesNoSuper($role)) {
            $this->Flash->error(__d('crowd', 'Nobody else would be a super user any more.'));

            return $this->redirect(['action' => 'index']);
        }
        $this->Roles->deleteOrFail($role);
        $this->audit(LogEntry::ROLE_DELETED, $role->alias);
        $this->Flash->success(__d('crowd', 'The role {0} is deleted.', $role->name));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Only super users change super roles.
     *
     * @param \Crowd\Model\Entity\Role $role Role
     * @return bool
     */
    protected function mayTouch(Role $role): bool
    {
        if ($role->is_super && !$this->me()->isSuper()) {
            $this->Flash->error(__d('crowd', 'Only super users may change super roles.'));

            return false;
        }

        return true;
    }

    /**
     * Whether no active super user would be left without this role.
     *
     * @param \Crowd\Model\Entity\Role $role Super role
     * @return bool
     */
    protected function leavesNoSuper(Role $role): bool
    {
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->fetchTable('Crowd.Users');

        return $users->find()
            ->where(['Users.status' => 'active'])
            ->innerJoinWith('Roles', fn($q) => $q->where(['Roles.is_super' => true, 'Roles.id !=' => $role->id]))
            ->count() === 0;
    }

    /**
     * @return array<string, mixed>
     */
    protected function patchOptions(): array
    {
        $fields = ['alias', 'name', 'description'];
        if ($this->me()->isSuper()) {
            $fields[] = 'is_super';
        }

        return ['fields' => $fields, 'accessibleFields' => ['is_super' => true]];
    }
}
