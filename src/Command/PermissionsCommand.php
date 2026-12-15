<?php
declare(strict_types=1);

namespace Crowd\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Crowd\Model\Entity\Role;
use Crowd\Permission\Action;
use Crowd\Permission\ActionScanner;

/**
 * The permission matrix on the command line:
 *
 *     bin/cake crowd permissions                       all actions, who may open them
 *     bin/cake crowd permissions allow editor "Admin/Posts::edit"
 *     bin/cake crowd permissions allow editor "Admin/Posts::*"
 *     bin/cake crowd permissions deny editor "Admin/Posts::*"
 *     bin/cake crowd permissions prune                 remove rows of actions that are gone
 */
class PermissionsCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'crowd permissions';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Show and change the permission matrix.';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription(static::getDescription())
            ->addArgument('do', [
                'help' => 'list, allow, deny or prune',
                'choices' => ['list', 'allow', 'deny', 'prune'],
                'default' => 'list',
            ])
            ->addArgument('role', ['help' => 'Role alias'])
            ->addArgument('action', ['help' => '"[Plugin.][Prefix/]Controller::action", action * for all']);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        /** @var \Crowd\Model\Table\PermissionsTable $permissions */
        $permissions = $this->fetchTable('Crowd.Permissions');
        $actions = (new ActionScanner())->scan();
        $do = (string)($args->getArgument('do') ?? 'list');

        if ($do === 'list') {
            $this->list($io, $actions);

            return static::CODE_SUCCESS;
        }
        if ($do === 'prune') {
            $removed = 0;
            foreach ($permissions->find()->all() as $row) {
                /** @var \Crowd\Model\Entity\Permission $row */
                if (!$this->known($actions, $row->resource, $row->action)) {
                    $permissions->delete($row);
                    $io->out(sprintf('Removed %s::%s', $row->resource, $row->action));
                    $removed++;
                }
            }
            $io->success(sprintf('%d stale row(s) removed.', $removed));

            return static::CODE_SUCCESS;
        }

        $alias = (string)$args->getArgument('role');
        $target = (string)$args->getArgument('action');
        if ($alias === '' || $target === '') {
            $io->error(sprintf('Usage: bin/cake crowd permissions %s <role> "<Controller::action>"', $do));

            return static::CODE_ERROR;
        }
        /** @var \Crowd\Model\Entity\Role|null $role */
        $role = $permissions->Roles->find()->where(['alias' => $alias])->first();
        if (!$role instanceof Role) {
            $io->error(sprintf('Unknown role: %s', $alias));

            return static::CODE_ERROR;
        }
        [$resource, $action] = array_pad(explode('::', $target, 2), 2, '*');
        if ($action === '') {
            $action = '*';
        }

        if ($do === 'allow') {
            if (!$this->known($actions, $resource, $action)) {
                $io->error(sprintf(
                    'Unknown action: %s::%s. Run `bin/cake crowd permissions` for the list.',
                    $resource,
                    $action,
                ));

                return static::CODE_ERROR;
            }
            $permissions->allow($role->id, $resource, $action);
            $io->success(sprintf('%s may open %s::%s.', $alias, $resource, $action));
        } else {
            $permissions->deny($role->id, $resource, $action);
            $io->success(sprintf('%s may no longer open %s::%s.', $alias, $resource, $action));
        }
        if ($role->is_super) {
            $io->warning(sprintf('%s is a super role: it may do everything anyway.', $alias));
        }

        return static::CODE_SUCCESS;
    }

    /**
     * @param \Cake\Console\ConsoleIo $io Console
     * @param array<string, \Crowd\Permission\Action> $actions Actions
     * @return void
     */
    protected function list(ConsoleIo $io, array $actions): void
    {
        /** @var \Crowd\Model\Table\PermissionsTable $permissions */
        $permissions = $this->fetchTable('Crowd.Permissions');
        $granted = [];
        foreach ($permissions->find()->contain(['Roles'])->all() as $row) {
            /** @var \Crowd\Model\Entity\Permission $row */
            $role = $row->get('role');
            if ($role instanceof Role) {
                $granted[$row->resource . '::' . $row->action][] = $role->alias;
            }
        }

        $labels = [Action::PUBLIC => 'everybody', Action::SIGNED_IN => 'signed in'];
        $rows = [['Action', 'Who']];
        foreach ($actions as $key => $action) {
            $who = $labels[$action->access] ?? implode(', ', array_unique(array_merge(
                $granted[$key] ?? [],
                $granted[$action->resource() . '::*'] ?? [],
            )));
            $rows[] = [$key, $who === '' ? '-' : $who];
        }
        $io->helper('Table')->output($rows);
        $io->out('Super roles may open everything.');
    }

    /**
     * Whether a matrix row points at an existing action (or controller).
     *
     * @param array<string, \Crowd\Permission\Action> $actions Actions
     * @param string $resource Resource
     * @param string $action Action or '*'
     * @return bool
     */
    protected function known(array $actions, string $resource, string $action): bool
    {
        if ($action !== '*') {
            return isset($actions[$resource . '::' . $action]);
        }
        foreach ($actions as $item) {
            if ($item->resource() === $resource) {
                return true;
            }
        }

        return false;
    }
}
