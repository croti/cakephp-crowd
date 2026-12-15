<?php
declare(strict_types=1);

namespace Crowd\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Crowd\CrowdPlugin;
use Crowd\Install\InstallTrait;
use Crowd\Model\Entity\Role;
use RuntimeException;
use Throwable;

/**
 * `bin/cake crowd install`: addresses and routing prefix (written to the
 * app's config/crowd.php), the tables and the first administrator. Safe
 * to run again.
 */
class InstallCommand extends Command
{
    use InstallTrait;

    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'crowd install';
    }

    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Set up Crowd: addresses, routing prefix, tables and the first administrator.';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription([
                static::getDescription(),
                '',
                'Asks for each setting; options answer the questions, --yes keeps the current values.',
                'The settings go to config/crowd.php of your app; config/app.php still wins over them.',
            ])
            ->addOption('account-path', [
                'help' => 'Base of the account pages (/login, /profile …), e.g. /; false: no routes',
            ])
            ->addOption('path', ['help' => 'Address of the management pages, e.g. /admin/crowd; false: no routes'])
            ->addOption('prefix', ['help' => 'Routing prefix of the management pages, e.g. Manage or Admin'])
            ->addOption('email', ['help' => 'E-mail address of the first administrator'])
            ->addOption('password', ['help' => 'Password of the first administrator'])
            ->addOption('connection', ['help' => 'Database connection', 'default' => 'default'])
            ->addOption('skip-migrations', ['boolean' => true, 'help' => 'Do not run the migrations'])
            ->addOption('yes', ['short' => 'y', 'boolean' => true, 'help' => 'Ask nothing: options or current values']);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $oldPrefix = CrowdPlugin::prefix();
        $io->out('<info>1. Settings</info>');
        try {
            $settings = [
                'account' => [
                    'path' => $this->askPath(
                        $args,
                        $io,
                        'account-path',
                        'Base of the account pages (/login, /profile …)',
                        Configure::read('Crowd.account.path'),
                    ),
                ],
                'manage' => [
                    'path' => $this->askPath(
                        $args,
                        $io,
                        'path',
                        'Address of the management pages',
                        Configure::read('Crowd.manage.path') ?? CrowdPlugin::path(),
                    ),
                    'prefix' => $this->askPrefix(
                        $args,
                        $io,
                        'prefix',
                        'Routing prefix of the management pages',
                        $oldPrefix,
                    ),
                ],
            ];
            $this->saveSettings($settings, $io);
        } catch (RuntimeException $e) {
            $io->error($e->getMessage());

            return static::CODE_ERROR;
        }
        CrowdPlugin::announcePrefix();
        if (CrowdPlugin::prefix() !== $oldPrefix) {
            $io->warning(sprintf(
                'The prefix changed from %s to %s: permissions given under Crowd.%s/… no longer apply;'
                    . ' set them again in the matrix.',
                $oldPrefix,
                CrowdPlugin::prefix(),
                $oldPrefix,
            ));
        }

        $io->out('<info>2. Tables</info>');
        if (!$this->migrate($args, $io)) {
            $io->error('Crowd is not fully set up; see the messages above.');

            return static::CODE_ERROR;
        }

        $io->out('<info>3. Administrator</info>');
        if (!$this->administrator($args, $io)) {
            return static::CODE_ERROR;
        }

        $path = CrowdPlugin::path();
        $io->success('Crowd is set up.' . ($path !== null ? sprintf(' Management pages: %s', $path) : ''));

        return static::CODE_SUCCESS;
    }

    /**
     * Create the first administrator unless a user with the super role exists.
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return bool False if creating failed
     */
    protected function administrator(Arguments $args, ConsoleIo $io): bool
    {
        try {
            $supers = $this->fetchTable('Crowd.Users')->find()
                ->matching('Roles', fn($query) => $query->where(['Roles.alias' => Role::SUPER]))
                ->count();
        } catch (Throwable $e) {
            $io->error('Cannot read the users: ' . $e->getMessage());

            return false;
        }
        if ($supers > 0) {
            $io->out(sprintf('%d user(s) with the super role exist.', $supers));

            return true;
        }
        $email = $args->getOption('email');
        if ($args->getOption('yes') && !is_string($email)) {
            $io->warning('No administrator yet. Create one with: bin/cake crowd create-admin');

            return true;
        }
        if (!is_string($email) && !$this->confirm($args, $io, 'No administrator yet. Create one now?')) {
            $io->out('Later: bin/cake crowd create-admin');

            return true;
        }
        $pass = [];
        foreach (['email', 'password'] as $option) {
            $value = $args->getOption($option);
            if (is_string($value) && $value !== '') {
                array_push($pass, '--' . $option, $value);
            }
        }

        return $this->executeCommand(CreateAdminCommand::class, $pass, $io) === static::CODE_SUCCESS;
    }
}
