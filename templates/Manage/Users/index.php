<?php
/**
 * @var \Cake\View\View $this
 * @var iterable<\Crowd\Model\Entity\User> $users
 * @var array<int, string> $roles
 * @var string $q
 * @var string $status
 * @var string $role
 * @var bool $invitationsOn
 */
use Crowd\Model\Entity\User;
use function Cake\Core\h;
use function Cake\I18n\__d;

$actions = '';
if ($invitationsOn && $this->User->can(['action' => 'invite'])) {
    $actions .= $this->Html->link(
        __d('crowd', 'Invite'),
        ['action' => 'invite'],
        ['class' => 'btn btn-outline-primary'],
    );
}
if ($this->User->can(['action' => 'add'])) {
    $actions .= $this->Html->link(__d('crowd', 'New user'), ['action' => 'add'], ['class' => 'btn btn-primary']);
}
echo $this->element('Crowd.crowd/manage_header', ['title' => __d('crowd', 'Users'), 'actions' => $actions]);
$statuses = [
    User::STATUS_ACTIVE => __d('crowd', 'Active'),
    User::STATUS_PENDING => __d('crowd', 'Pending'),
    User::STATUS_BLOCKED => __d('crowd', 'Blocked'),
];
?>
<form method="get" class="row g-2 align-items-end mb-3" role="search">
    <div class="col-12 col-md">
        <label class="form-label small" for="crowd-q"><?= __d('crowd', 'Search') ?></label>
        <input type="search" class="form-control" id="crowd-q" name="q" value="<?= h($q) ?>"
            placeholder="<?= h(__d('crowd', 'Name, user name or e-mail')) ?>">
    </div>
    <div class="col-6 col-md-auto">
        <label class="form-label small" for="crowd-status"><?= __d('crowd', 'Status') ?></label>
        <select class="form-select" id="crowd-status" name="status">
            <option value=""><?= __d('crowd', 'All') ?></option>
            <?php foreach ($statuses as $value => $label) : ?>
                <option value="<?= h($value) ?>"<?= $status === $value ? ' selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-6 col-md-auto">
        <label class="form-label small" for="crowd-role"><?= __d('crowd', 'Role') ?></label>
        <select class="form-select" id="crowd-role" name="role">
            <option value=""><?= __d('crowd', 'All') ?></option>
            <?php foreach ($roles as $id => $name) : ?>
                <option value="<?= (int)$id ?>"<?= $role === (string)$id ? ' selected' : '' ?>><?= h($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto">
        <button type="submit" class="btn btn-secondary"><?= __d('crowd', 'Filter') ?></button>
        <?php if ($q !== '' || $status !== '' || $role !== '') : ?>
            <?= $this->Html->link(__d('crowd', 'Reset'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
        <?php endif; ?>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col"><?= $this->Paginator->sort('name', __d('crowd', 'Name')) ?></th>
                    <th scope="col"><?= __d('crowd', 'Roles') ?></th>
                    <th scope="col"><?= $this->Paginator->sort('status', __d('crowd', 'Status')) ?></th>
                    <th scope="col"><?= $this->Paginator->sort('last_login', __d('crowd', 'Last sign-in')) ?></th>
                    <th scope="col"><?= $this->Paginator->sort('created', __d('crowd', 'Since')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php $empty = true; ?>
                <?php foreach ($users as $user) :
                    $empty = false; ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <?= $this->User->avatar($user, ['size' => 32]) ?>
                                <div class="min-w-0">
                                    <?= $this->Html->link($user->display_name, ['action' => 'edit', $user->id], ['class' => 'fw-semibold']) ?>
                                    <div class="small text-body-secondary">
                                        <?= h($user->email) ?><?= $user->username ? ' · ' . h($user->username) : '' ?>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php foreach ($user->roles as $r) : ?>
                                <span class="badge <?= $r->is_super ? 'text-bg-primary' : 'bg-body-secondary text-body-emphasis border' ?>"><?= h($r->name) ?></span>
                            <?php endforeach; ?>
                        </td>
                        <td>
                            <?= $this->element('Crowd.crowd/status', ['status' => $user->status]) ?>
                            <?php if ($user->isLocked()) : ?>
                                <span class="badge text-bg-danger" title="<?= h($user->locked_until?->i18nFormat()) ?>"><?= __d('crowd', 'Locked') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="small"><?= $user->last_login ? h($user->last_login->i18nFormat()) : '–' ?></td>
                        <td class="small"><?= $user->created ? h($user->created->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE])) : '' ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($empty) : ?>
                    <tr><td colspan="5" class="text-center text-body-secondary py-4"><?= __d('crowd', 'No users found.') ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->element('Crowd.crowd/pagination') ?>
