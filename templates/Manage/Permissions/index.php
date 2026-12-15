<?php
/**
 * The permission matrix.
 *
 * @var \Cake\View\View $this
 * @var array<string, array<string, list<\Crowd\Permission\Action>>> $groups
 * @var list<\Crowd\Model\Entity\Role> $roles Editable columns
 * @var list<\Crowd\Model\Entity\Role> $super Super roles
 * @var list<\Crowd\Model\Entity\Role> $allRoles
 * @var array<int, array<string, true>> $grants
 * @var array<string, string> $fixed Levels the matrix cannot change: key => public|signedIn
 * @var array<string, array<string, array{stored: bool, keys: array<string, array{default: bool, on: bool}>}>> $columns guests/users => resource => column
 * @var int $only Role filter
 */
use Crowd\Model\Entity\AccessCell;
use Crowd\Permission\Action;
use function Cake\Core\h;
use function Cake\I18n\__d;

echo $this->element('Crowd.crowd/manage_header', ['title' => __d('crowd', 'Permissions')]);
$width = count($roles) + 3;
$audiences = [
    AccessCell::GUESTS => __d('crowd', 'Guests'),
    AccessCell::USERS => __d('crowd', 'Signed-in users'),
];
// A cell of the guests or signed-in column.
$openCheck = function (string $audience, string $resource, string $action, string $label) use ($columns): string {
    $cell = $columns[$audience][$resource]['keys'][$action] ?? null;
    if ($cell === null) {
        return '';
    }
    $key = $resource . '::' . $action;
    $id = 'crowd-' . $audience . '-' . substr(md5($key), 0, 10);

    return sprintf(
        '<input class="form-check-input" type="checkbox" name="%s[]" value="%s" id="%s"%s%s data-crowd-open="%s" data-crowd-resource="%s">'
        . '<label class="visually-hidden" for="%s">%s</label>%s',
        $audience,
        h($key),
        $id,
        $cell['on'] ? ' checked' : '',
        $action === '*'
            ? ' data-crowd-all="' . $audience . '|' . h($key) . '"'
            : ' data-crowd-covered-by="' . $audience . '|' . h($resource . '::*') . '"',
        $audience,
        h($resource),
        $id,
        h($label),
        $cell['on'] !== $cell['default']
            ? '<span class="text-warning ms-1" title="' . h(__d('crowd', 'Differs from the default')) . '" aria-hidden="true">•</span>'
            : '',
    );
};
$check = function (int $roleId, string $key, string $label, ?string $all = null) use ($grants): string {
    $id = 'crowd-p-' . $roleId . '-' . substr(md5($key), 0, 10);

    return sprintf(
        '<input class="form-check-input" type="checkbox" name="grants[%d][]" value="%s" id="%s"%s%s>'
        . '<label class="visually-hidden" for="%s">%s</label>',
        $roleId,
        h($key),
        $id,
        isset($grants[$roleId][$key]) ? ' checked' : '',
        $all !== null ? ' data-crowd-covered-by="' . h($all) . '"' : ' data-crowd-all="' . h($roleId . '|' . $key) . '"',
        $id,
        h($label),
    );
};
?>
<div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3">
    <p class="text-body-secondary mb-0" style="max-width: 48rem;">
        <?= __d('crowd', 'Tick what each role may open. "All actions" also covers actions added later.') ?>
        <?= __d('crowd', 'Guests are visitors who are not signed in; what they may open is open to everybody. Sign-in, password reset and invitations always stay open.') ?>
        <?= __d('crowd', '"Signed-in users" opens an action to everybody signed in, whatever their roles.') ?>
        <?php if ($super !== []) : ?>
            <?= __d('crowd', 'Super roles may open everything: {0}.', implode(', ', array_map(fn($r) => h($r->name), $super))) ?>
        <?php endif; ?>
    </p>
    <form method="get" class="d-flex gap-2 align-items-end">
        <div>
            <label class="form-label small mb-1" for="crowd-role"><?= __d('crowd', 'Role') ?></label>
            <select class="form-select form-select-sm" id="crowd-role" name="role">
                <option value=""><?= __d('crowd', 'All roles') ?></option>
                <?php foreach ($allRoles as $r) :
                    if ($r->is_super) {
                        continue;
                    } ?>
                    <option value="<?= (int)$r->id ?>"<?= $only === $r->id ? ' selected' : '' ?>><?= h($r->name) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-sm btn-secondary"><?= __d('crowd', 'Show') ?></button>
    </form>
</div>

<?php if ($roles === []) : ?>
    <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span><?= __d('crowd', 'Create a role first; super roles need no permissions.') ?></span>
        <?= $this->Html->link(__d('crowd', 'Roles'), ['controller' => 'Roles', 'action' => 'index'], ['class' => 'btn btn-sm btn-primary']) ?>
    </div>
<?php endif; ?>

<?= $this->Form->create(null, ['class' => 'crowd-matrix']) ?>
<?php foreach (array_keys($audiences) as $audience) : ?>
    <input type="hidden" name="<?= $audience ?>_shown" value="1">
    <input type="hidden" name="<?= $audience ?>[]" value="">
<?php endforeach; ?>
<?php foreach ($roles as $role) : ?>
    <input type="hidden" name="grants[<?= (int)$role->id ?>][]" value="">
<?php endforeach; ?>
<div class="card mb-3">
    <div class="table-responsive" style="max-height: 70vh;">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="sticky-top">
                <tr>
                    <th scope="col"><?= __d('crowd', 'Action') ?></th>
                    <?php foreach ($audiences as $label) : ?>
                        <th scope="col" class="text-center"><?= h($label) ?></th>
                    <?php endforeach; ?>
                    <?php foreach ($roles as $role) : ?>
                        <th scope="col" class="text-center"><?= h($role->name) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <?php foreach ($groups as $plugin => $resources) : ?>
                <tbody>
                    <tr>
                        <th scope="rowgroup" colspan="<?= $width ?>" class="bg-body-tertiary text-body-emphasis pt-3"><?= h($plugin) ?></th>
                    </tr>
                    <?php foreach ($resources as $resource => $actions) :
                        $matrix = array_filter($actions, fn(Action $a): bool => !isset($fixed[$a->key()])); ?>
                        <tr>
                            <th scope="row">
                                <code><?= h($resource) ?></code>
                                <?php if ($matrix !== []) : ?>
                                    <span class="small fw-normal text-body-secondary">· <?= __d('crowd', 'all actions') ?></span>
                                <?php endif; ?>
                                <?php if (!empty($columns[AccessCell::GUESTS][$resource]['stored']) || !empty($columns[AccessCell::USERS][$resource]['stored'])) : ?>
                                    <span class="badge bg-body-secondary text-body-emphasis border fw-normal ms-1"><?= __d('crowd', 'defaults changed') ?></span>
                                <?php endif; ?>
                            </th>
                            <?php foreach ($audiences as $audience => $label) : ?>
                                <td class="text-center">
                                    <?= $openCheck($audience, $resource, '*', __d('crowd', '{0}: all actions of {1}', $label, $resource)) ?>
                                </td>
                            <?php endforeach; ?>
                            <?php foreach ($roles as $role) : ?>
                                <td class="text-center">
                                    <?php if ($matrix !== []) : ?>
                                        <?= $check($role->id, $resource . '::*', __d('crowd', '{0}: all actions of {1}', $role->name, $resource)) ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                        <?php foreach ($actions as $i => $action) : ?>
                            <tr>
                                <?php if ($action->isAllRecords()) : ?>
                                    <td class="ps-5 small text-body-secondary">
                                        <?= __d('crowd', '… also on records of others') ?>
                                    </td>
                                <?php else : ?>
                                    <td class="ps-4">
                                        <?= h($action->action) ?>
                                        <?php if (isset($actions[$i + 1]) && $actions[$i + 1]->isAllRecords()) : ?>
                                            <span class="small text-body-secondary">· <?= __d('crowd', 'own records') ?></span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                                <?php if (isset($fixed[$action->key()])) : ?>
                                    <td colspan="<?= count($roles) + 2 ?>" class="text-center small text-body-secondary">
                                        <?= $fixed[$action->key()] === Action::PUBLIC
                                            ? __d('crowd', 'always open to everybody')
                                            : __d('crowd', 'always open to everybody signed in') ?>
                                    </td>
                                <?php else : ?>
                                    <?php foreach ($audiences as $audience => $label) : ?>
                                        <td class="text-center">
                                            <?= $action->isAllRecords() ? '' : $openCheck(
                                                $audience,
                                                $resource,
                                                $action->action,
                                                __d('crowd', '{0}: {1}', $label, $action->key()),
                                            ) ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <?php foreach ($roles as $role) : ?>
                                        <td class="text-center">
                                            <?= $check(
                                                $role->id,
                                                $action->key(),
                                                __d('crowd', '{0}: {1}', $role->name, $action->key()),
                                                $role->id . '|' . $resource . '::*',
                                            ) ?>
                                        </td>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            <?php endforeach; ?>
        </table>
    </div>
</div>
<?= $this->Form->button(__d('crowd', 'Save permissions'), ['class' => 'btn btn-primary']) ?>
<?= $this->Form->end() ?>
<?php $this->Html->scriptBlock(<<<'JS'
document.querySelectorAll('.crowd-matrix [data-crowd-all]').forEach(function (all) {
    var covered = document.querySelectorAll('[data-crowd-covered-by="' + all.dataset.crowdAll + '"]');
    function update() {
        covered.forEach(function (box) {
            box.classList.toggle('opacity-50', all.checked);
            box.title = all.checked ? all.nextElementSibling.textContent : '';
        });
    }
    all.addEventListener('change', update);
    update();
});
// Open to guests: open to everybody signed in as well; open to everybody
// signed in: to every role. Grey the cells that no longer matter.
document.querySelectorAll('.crowd-matrix tr').forEach(function (row) {
    var boxes = {};
    row.querySelectorAll('[data-crowd-open]').forEach(function (box) {
        boxes[box.dataset.crowdOpen] = box;
    });
    if (!boxes.guests) {
        return;
    }
    var resource = boxes.guests.dataset.crowdResource;
    var star = function (audience) {
        return boxes[audience].dataset.crowdAll ? null
            : document.querySelector('[data-crowd-all="' + audience + '|' + resource + '::*"]');
    };
    var on = function (audience) {
        var all = star(audience);
        return boxes[audience].checked || (all !== null && all.checked);
    };
    var roles = row.querySelectorAll('input[name^="grants["]');
    function update() {
        var guests = on('guests');
        boxes.users.closest('td').classList.toggle('opacity-25', guests);
        roles.forEach(function (box) {
            box.closest('td').classList.toggle('opacity-25', guests || on('users'));
        });
    }
    ['guests', 'users'].forEach(function (audience) {
        boxes[audience].addEventListener('change', update);
        var all = star(audience);
        if (all) {
            all.addEventListener('change', update);
        }
    });
    update();
});
JS, ['block' => true]);
