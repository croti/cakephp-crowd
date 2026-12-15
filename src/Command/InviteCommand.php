<?php
declare(strict_types=1);

namespace Crowd\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Crowd\CrowdPlugin;
use Crowd\Mailer\UserMailer;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\Role;
use Crowd\Model\Entity\Token;
use Crowd\Model\Table\LogTable;

/**
 * Invites a person by e-mail: they choose their password via the link.
 *
 *     bin/cake crowd invite ann@example.com --name "Ann" --role editor
 *
 * Links in the e-mail use `App.fullBaseUrl`.
 */
class InviteCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'crowd invite';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Invite a person by e-mail.';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription(static::getDescription())
            ->addArgument('email', ['help' => 'E-mail address', 'required' => true])
            ->addOption('name', ['help' => 'Name (optional)'])
            ->addOption('role', [
                'help' => 'Role alias; repeat for more (default: Crowd.registration.roles)',
                'multiple' => true,
            ]);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        if (!CrowdPlugin::invitationsOn()) {
            $io->error('Invitations are off (Crowd.registration.mode is "open").');

            return static::CODE_ERROR;
        }

        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->fetchTable('Crowd.Users');
        $roles = null;
        $aliases = (array)$args->getArrayOption('role');
        if ($aliases !== []) {
            $roles = [];
            foreach ($users->Roles->find()->where(['alias IN' => $aliases])->all() as $role) {
                if ($role instanceof Role) {
                    $roles[$role->alias] = $role;
                }
            }
            $unknown = array_diff($aliases, array_keys($roles));
            $roles = array_values($roles);
            if ($unknown !== []) {
                $io->error('Unknown role: ' . implode(', ', $unknown));

                return static::CODE_ERROR;
            }
        }

        $user = $users->invite(['email' => $args->getArgument('email'), 'name' => $args->getOption('name')], $roles);
        if ($user->hasErrors()) {
            foreach ($user->getErrors() as $field => $errors) {
                foreach ($errors as $message) {
                    $io->error(sprintf('%s: %s', $field, is_string($message) ? $message : json_encode($message)));
                }
            }

            return static::CODE_ERROR;
        }

        /** @var \Crowd\Model\Table\TokensTable $tokens */
        $tokens = $this->fetchTable('Crowd.Tokens');
        (new UserMailer())->send('invitation', [$user, $tokens->issue($user, Token::INVITATION)]);
        $log = $this->fetchTable('Crowd.Log');
        assert($log instanceof LogTable);
        $log->record(LogEntry::INVITED, null, $user->email, ['via' => 'console']);
        $io->success(sprintf('Invited %s.', $user->email));

        return static::CODE_SUCCESS;
    }
}
