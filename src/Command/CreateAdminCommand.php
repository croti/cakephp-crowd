<?php
declare(strict_types=1);

namespace Crowd\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\Role;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\LogTable;

/**
 * Creates a user with the super role, e.g. the first administrator.
 *
 *     bin/cake crowd create-admin
 *     bin/cake crowd create-admin --email a@example.com --name "Ann" --password secret123
 *
 * Missing values are asked for.
 */
class CreateAdminCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'crowd create-admin';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Create a user who may do everything (super role).';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription(static::getDescription())
            ->addOption('email', ['help' => 'E-mail address'])
            ->addOption('username', ['help' => 'User name (optional)'])
            ->addOption('name', ['help' => 'Name (optional)'])
            ->addOption('password', ['help' => 'Password; asked for when missing']);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $data = [
            'email' => $args->getOption('email') ?? $io->ask('E-mail address'),
            'username' => $args->getOption('username'),
            'name' => $args->getOption('name'),
            'password' => $args->getOption('password') ?? $io->ask('Password'),
        ];
        $data = array_filter($data, fn($value): bool => is_string($value) && $value !== '');

        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->fetchTable('Crowd.Users');
        $user = $users->newEntity($data);
        $user->status = User::STATUS_ACTIVE;
        $user->roles = [$users->Roles->superRole()];

        if (!$users->save($user)) {
            foreach ($user->getErrors() as $field => $errors) {
                foreach ($errors as $message) {
                    $io->error(sprintf('%s: %s', $field, is_string($message) ? $message : json_encode($message)));
                }
            }

            return static::CODE_ERROR;
        }

        $log = $this->fetchTable('Crowd.Log');
        assert($log instanceof LogTable);
        $log->record(LogEntry::USER_CREATED, null, $user->email, ['via' => 'console', 'roles' => Role::SUPER]);
        $io->success(sprintf('Created %s with the super role.', $user->email));

        return static::CODE_SUCCESS;
    }
}
