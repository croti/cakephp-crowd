<?php
/**
 * Status of a user as a badge.
 *
 * @var \Cake\View\View $this
 * @var string $status active, pending, blocked
 */
use Crowd\Model\Entity\User;
use function Cake\I18n\__d;

[$class, $label] = match ($status) {
    User::STATUS_ACTIVE => ['text-bg-success', __d('crowd', 'Active')],
    User::STATUS_PENDING => ['text-bg-warning', __d('crowd', 'Pending')],
    User::STATUS_BLOCKED => ['text-bg-danger', __d('crowd', 'Blocked')],
    default => ['text-bg-secondary', $status],
};
?>
<span class="badge <?= $class ?>"><?= $label ?></span>
