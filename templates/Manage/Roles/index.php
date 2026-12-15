<?php
/**
 * @var \Cake\View\View $this
 * @var iterable<\Crowd\Model\Entity\Role> $roles
 * @var array<int|string, int|string> $userCounts
 * @var array<int|string, int|string> $permissionCounts
 */
use function Cake\Core\h;
use function Cake\I18n\__d;

$actions = $this->User->can(['action' => 'add'])
    ? $this->Html->link(__d('crowd', 'New role'), ['action' => 'add'], ['class' => 'btn btn-primary'])
    : '';
echo $this->element('Crowd.crowd/manage_header', ['title' => __d('crowd', 'Roles'), 'actions' => $actions]);
$superUser = $this->User->user()?->isSuper() ?? false;
?>
<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col"><?= __d('crowd', 'Role') ?></th>
                    <th scope="col"><?= __d('crowd', 'Alias') ?></th>
                    <th scope="col" class="text-end"><?= __d('crowd', 'Users') ?></th>
                    <th scope="col" class="text-end"><?= __d('crowd', 'Permissions') ?></th>
                    <th scope="col"><span class="visually-hidden"><?= __d('crowd', 'Actions') ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php $empty = true; ?>
                <?php foreach ($roles as $role) :
                    $empty = false;
                    $editable = !$role->is_super || $superUser; ?>
                    <tr>
                        <td>
                            <span class="fw-semibold"><?= h($role->name) ?></span>
                            <?php if ($role->is_super) : ?>
                                <span class="badge text-bg-primary"><?= __d('crowd', 'may do everything') ?></span>
                            <?php endif; ?>
                            <?php if ($role->description) : ?>
                                <div class="small text-body-secondary"><?= h($role->description) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><code><?= h($role->alias) ?></code></td>
                        <td class="text-end">
                            <?= $this->Html->link(
                                (string)(int)($userCounts[$role->id] ?? 0),
                                ['controller' => 'Users', 'action' => 'index', '?' => ['role' => $role->id]],
                            ) ?>
                        </td>
                        <td class="text-end">
                            <?php if ($role->is_super) : ?>
                                <span class="text-body-secondary">–</span>
                            <?php else : ?>
                                <?= $this->Html->link(
                                    (string)(int)($permissionCounts[$role->id] ?? 0),
                                    ['controller' => 'Permissions', 'action' => 'index', '?' => ['role' => $role->id]],
                                ) ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php if ($editable && $this->User->can(['action' => 'edit', 'pass' => [$role->id]])) : ?>
                                <?= $this->Html->link(__d('crowd', 'Edit'), ['action' => 'edit', $role->id], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                            <?php endif; ?>
                            <?php if ($editable && $this->User->can(['action' => 'delete', 'pass' => [$role->id]])) : ?>
                                <?= $this->Form->postLink(
                                    __d('crowd', 'Delete'),
                                    ['action' => 'delete', $role->id],
                                    [
                                        'class' => 'btn btn-sm btn-outline-danger',
                                        'confirm' => __d('crowd', 'Delete the role "{0}"? Its users lose its permissions.', $role->name),
                                    ],
                                ) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($empty) : ?>
                    <tr><td colspan="5" class="text-center text-body-secondary py-4"><?= __d('crowd', 'There are no roles yet.') ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
