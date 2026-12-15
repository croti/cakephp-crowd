<?php
/**
 * @var \Cake\View\View $this
 * @var iterable<\Crowd\Model\Entity\LogEntry> $entries
 * @var list<string> $events
 * @var string $q
 * @var string $event
 */
use Crowd\Model\Entity\LogEntry;
use function Cake\Core\h;
use function Cake\I18n\__d;

echo $this->element('Crowd.crowd/manage_header', ['title' => __d('crowd', 'Log')]);
$show = fn(mixed $v): string => match (true) {
    $v === null, $v === '' => '–',
    is_bool($v) => $v ? __d('crowd', 'yes') : __d('crowd', 'no'),
    is_scalar($v) => (string)$v,
    default => (string)json_encode($v),
};
$warn = [LogEntry::LOGIN_FAILED, LogEntry::USER_BLOCKED, LogEntry::USER_DELETED, LogEntry::ROLE_DELETED];
?>
<form method="get" class="row g-2 align-items-end mb-3" role="search">
    <div class="col-12 col-md">
        <label class="form-label small" for="crowd-q"><?= __d('crowd', 'Search') ?></label>
        <input type="search" class="form-control" id="crowd-q" name="q" value="<?= h($q) ?>"
            placeholder="<?= h(__d('crowd', 'Who, target or IP address')) ?>">
    </div>
    <div class="col-12 col-md-auto">
        <label class="form-label small" for="crowd-event"><?= __d('crowd', 'Event') ?></label>
        <select class="form-select" id="crowd-event" name="event">
            <option value=""><?= __d('crowd', 'All') ?></option>
            <?php foreach ($events as $value) : ?>
                <option value="<?= h($value) ?>"<?= $event === $value ? ' selected' : '' ?>><?= h(LogEntry::label($value)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-auto">
        <button type="submit" class="btn btn-secondary"><?= __d('crowd', 'Filter') ?></button>
        <?php if ($q !== '' || $event !== '') : ?>
            <?= $this->Html->link(__d('crowd', 'Reset'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
        <?php endif; ?>
    </div>
</form>

<div class="card">
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col"><?= __d('crowd', 'Time') ?></th>
                    <th scope="col"><?= __d('crowd', 'Event') ?></th>
                    <th scope="col"><?= __d('crowd', 'Who') ?></th>
                    <th scope="col"><?= __d('crowd', 'Target') ?></th>
                    <th scope="col"><?= __d('crowd', 'Details') ?></th>
                    <th scope="col"><?= __d('crowd', 'IP address') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php $empty = true; ?>
                <?php foreach ($entries as $entry) :
                    $empty = false; ?>
                    <tr>
                        <td class="text-nowrap small"><?= $entry->created ? h($entry->created->i18nFormat()) : '' ?></td>
                        <td>
                            <span class="badge <?= in_array($entry->event, $warn, true) ? 'text-bg-warning' : 'bg-body-secondary text-body-emphasis border' ?>">
                                <?= h(LogEntry::label($entry->event)) ?>
                            </span>
                        </td>
                        <td><?= $entry->actor !== null ? h($entry->actor) : '<span class="text-body-secondary">–</span>' ?></td>
                        <td><?= h((string)$entry->target) ?></td>
                        <td class="small text-body-secondary">
                            <?php foreach ($entry->detailList() as $key => $value) : ?>
                                <div>
                                    <?= h((string)$key) ?>:
                                    <?php if (is_array($value) && array_key_exists('from', $value) && array_key_exists('to', $value)) : ?>
                                        <?= h($show($value['from'])) ?> → <?= h($show($value['to'])) ?>
                                    <?php else : ?>
                                        <?= h(is_array($value) ? implode(', ', array_map('strval', $value)) : (string)$value) ?>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </td>
                        <td class="small text-nowrap"><?= h((string)$entry->ip) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($empty) : ?>
                    <tr><td colspan="6" class="text-center text-body-secondary py-4"><?= __d('crowd', 'Nothing logged yet.') ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->element('Crowd.crowd/pagination') ?>
