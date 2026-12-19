<?php
declare(strict_types=1);

namespace Crowd\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Table\LogTable;
use Crowd\TwoFactor\TwoFactor;

/**
 * Two-factor sign-in on the server, for when a user lost the phone and the
 * recovery codes:
 *
 *     bin/cake crowd two-factor status ann@example.com
 *     bin/cake crowd two-factor reset ann@example.com
 *
 * `reset` switches it off; the user signs in with the password and can set
 * it up again.
 */
class TwoFactorCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'crowd two-factor';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Show or reset a user\'s two-factor sign-in.';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription(static::getDescription())
            ->addArgument('action', ['help' => 'status or reset', 'required' => true, 'choices' => ['status', 'reset']])
            ->addArgument('user', ['help' => 'E-mail address or user name', 'required' => true])
            ->addOption('yes', ['short' => 'y', 'boolean' => true, 'help' => 'Reset without asking']);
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
        $identity = (string)$args->getArgument('user');
        /** @var \Crowd\Model\Entity\User|null $user */
        $user = $users->find()
            ->where(['OR' => ['email' => $identity, 'username' => $identity]])
            ->first();
        if ($user === null) {
            $io->error(sprintf('No user %s.', $identity));

            return static::CODE_ERROR;
        }
        $twoFactor = new TwoFactor();

        if ($args->getArgument('action') === 'status') {
            if (!$user->hasTwoFactor()) {
                $io->out(sprintf('%s: two-factor sign-in is off.', $user->email));

                return static::CODE_SUCCESS;
            }
            $io->out(sprintf(
                '%s: on since %s, %d recovery codes left, %d trusted browsers.',
                $user->email,
                $user->two_factor_since?->format('Y-m-d H:i'),
                $twoFactor->recoveryLeft($user),
                count($twoFactor->devices($user)),
            ));

            return static::CODE_SUCCESS;
        }

        if (!$user->hasTwoFactor()) {
            $io->out(sprintf('%s: two-factor sign-in is off already.', $user->email));

            return static::CODE_SUCCESS;
        }
        $ask = !$args->getOption('yes');
        if ($ask && $io->askChoice(sprintf('Reset for %s?', $user->email), ['y', 'n'], 'n') !== 'y') {
            $io->out('Nothing changed.');

            return static::CODE_SUCCESS;
        }
        $twoFactor->disable($user);
        $log = $this->fetchTable('Crowd.Log');
        assert($log instanceof LogTable);
        $log->record(LogEntry::TWO_FACTOR_RESET, null, $user->email, ['via' => 'console']);
        $io->success(sprintf('Two-factor sign-in of %s is off. The password alone signs in now.', $user->email));

        return static::CODE_SUCCESS;
    }
}
