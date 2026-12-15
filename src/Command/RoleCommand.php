<?php
declare(strict_types=1);

namespace Crowd\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Crowd\Model\Entity\Role;
use Crowd\Model\Entity\User;

/**
 * Roles on the command line:
 *
 *     bin/cake crowd role list
 *     bin/cake crowd role add editor "Editor"
 *     bin/cake crowd role assign editor ann@example.com
 *     bin/cake crowd role unassign editor ann@example.com
 */
class RoleCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'crowd role';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'List, add, assign and unassign roles.';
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
                'help' => 'list, add, assign or unassign',
                'choices' => ['list', 'add', 'assign', 'unassign'],
                'default' => 'list',
            ])
            ->addArgument('alias', ['help' => 'Role alias, e.g. editor'])
            ->addArgument('value', ['help' => 'add: the name; assign/unassign: e-mail address of the user']);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->fetchTable('Crowd.Users');
        $roles = $users->Roles;
        $do = (string)($args->getArgument('do') ?? 'list');
        $alias = (string)$args->getArgument('alias');
        $value = (string)$args->getArgument('value');

        if ($do === 'list') {
            $rows = [['Alias', 'Name', 'Super', 'Users']];
            foreach ($roles->find()->contain(['Users'])->orderBy(['Roles.alias' => 'ASC'])->all() as $role) {
                /** @var \Crowd\Model\Entity\Role $role */
                $count = count($role->get('users') ?? []);
                $rows[] = [$role->alias, $role->name, $role->is_super ? 'yes' : '', (string)$count];
            }
            $io->helper('Table')->output($rows);

            return static::CODE_SUCCESS;
        }

        if ($alias === '' || $value === '') {
            $io->error(sprintf('Usage: bin/cake crowd role %s <alias> <%s>', $do, $do === 'add' ? 'name' : 'e-mail'));

            return static::CODE_ERROR;
        }

        if ($do === 'add') {
            $role = $roles->newEntity(['alias' => $alias, 'name' => $value]);
            if (!$roles->save($role)) {
                foreach ($role->getErrors() as $field => $errors) {
                    $io->error($field . ': ' . implode(' ', array_map('strval', $errors)));
                }

                return static::CODE_ERROR;
            }
            $io->success(sprintf('Added the role %s.', $alias));

            return static::CODE_SUCCESS;
        }

        /** @var \Crowd\Model\Entity\Role|null $role */
        $role = $roles->find()->where(['alias' => $alias])->first();
        /** @var \Crowd\Model\Entity\User|null $user */
        $user = $users->find()->where(['email' => $value])->contain(['Roles'])->first();
        if (!$role instanceof Role || !$user instanceof User) {
            $io->error($role === null ? sprintf('Unknown role: %s', $alias) : sprintf('Unknown user: %s', $value));

            return static::CODE_ERROR;
        }

        if ($do === 'assign') {
            $users->Roles->link($user, [$role]);
            $io->success(sprintf('%s now has the role %s.', $user->email, $alias));
        } else {
            $users->Roles->unlink($user, [$role]);
            $io->success(sprintf('%s no longer has the role %s.', $user->email, $alias));
        }

        return static::CODE_SUCCESS;
    }
}
