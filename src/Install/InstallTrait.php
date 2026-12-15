<?php
declare(strict_types=1);

namespace Crowd\Install;

use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Core\Configure;
use Cake\Utility\Inflector;
use Migrations\Migrations;
use RuntimeException;
use Throwable;

/**
 * Questions and steps of `bin/cake crowd install`: every value comes from
 * its option, from the question, or with --yes from the current setting.
 */
trait InstallTrait
{
    /**
     * A text value.
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @param string $option Option
     * @param string $question Question
     * @param string $default Default
     * @return string
     */
    protected function askText(
        Arguments $args,
        ConsoleIo $io,
        string $option,
        string $question,
        string $default,
    ): string {
        $value = $args->getOption($option);
        if (is_string($value)) {
            return trim($value);
        }
        if ($args->getOption('yes')) {
            return $default;
        }

        return trim($io->ask($question, $default));
    }

    /**
     * A URL path: '/admin/blog'; 'false', 'no' or '-': none (false).
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @param string $option Option
     * @param string $question Question
     * @param mixed $current Current value
     * @return string|false
     * @throws \RuntimeException For an invalid path given as option or with --yes
     */
    protected function askPath(
        Arguments $args,
        ConsoleIo $io,
        string $option,
        string $question,
        mixed $current,
    ): string|false {
        $default = is_string($current) && $current !== '' ? $current : 'false';
        while (true) {
            $answer = $this->askText($args, $io, $option, $question . ' (false: none)', $default);
            if (in_array(strtolower($answer), ['false', 'no', 'none', '-'], true)) {
                return false;
            }
            $path = '/' . trim($answer, '/ ');
            if (preg_match('#^/[A-Za-z0-9._~/-]*$#', $path)) {
                return $path;
            }
            if ($args->getOption($option) !== null || $args->getOption('yes')) {
                throw new RuntimeException(sprintf('Not a URL path: %s', $answer));
            }
            $io->err(sprintf('<error>Not a URL path: %s</error>', $answer));
        }
    }

    /**
     * A routing prefix: 'Admin', nested 'Admin/Blog'; camelized.
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @param string $option Option
     * @param string $question Question
     * @param string $current Current prefix
     * @return string
     * @throws \RuntimeException For an invalid prefix given as option or with --yes
     */
    protected function askPrefix(
        Arguments $args,
        ConsoleIo $io,
        string $option,
        string $question,
        string $current,
    ): string {
        while (true) {
            $answer = trim($this->askText($args, $io, $option, $question, $current), '/ ');
            if (preg_match('#^[A-Za-z][A-Za-z0-9_-]*(/[A-Za-z][A-Za-z0-9_-]*)*$#', $answer)) {
                return implode('/', array_map(
                    fn(string $part): string => Inflector::camelize(
                        Inflector::underscore(str_replace('-', '_', $part)),
                    ),
                    explode('/', $answer),
                ));
            }
            if ($args->getOption($option) !== null || $args->getOption('yes')) {
                throw new RuntimeException(sprintf('Not a routing prefix: %s', $answer));
            }
            $io->err(sprintf('<error>Not a routing prefix: %s (e.g. Admin or Admin/Blog)</error>', $answer));
        }
    }

    /**
     * A yes/no question; with --yes the default.
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @param string $question Question
     * @param bool $default Default
     * @return bool
     */
    protected function confirm(Arguments $args, ConsoleIo $io, string $question, bool $default = true): bool
    {
        if ($args->getOption('yes')) {
            return $default;
        }

        return strtolower($io->askChoice($question, ['y', 'n'], $default ? 'y' : 'n')) === 'y';
    }

    /**
     * Write the settings to the app's config/crowd.php and use them at once,
     * unless config/app.php sets them (then that value stays and wins).
     *
     * @param array<string, mixed> $settings Settings below `Crowd`
     * @param \Cake\Console\ConsoleIo $io Console
     * @return void
     */
    protected function saveSettings(array $settings, ConsoleIo $io): void
    {
        $file = AppConfigFile::write($settings);
        $io->out(sprintf('Settings written to %s', $file));
        foreach ($this->flatten($settings) as $key => $value) {
            if (AppConfigFile::setInApp($key)) {
                $io->warning(sprintf(
                    'Crowd.%s is also set in config/app.php (or app_local.php); that value wins.'
                        . ' Remove it there to use %s.',
                    $key,
                    var_export($value, true),
                ));
            } else {
                Configure::write('Crowd.' . $key, $value);
            }
        }
    }

    /**
     * @param array<array-key, mixed> $values Values
     * @param string $prefix Key prefix
     * @return array<string, mixed>
     */
    protected function flatten(array $values, string $prefix = ''): array
    {
        $flat = [];
        foreach ($values as $key => $value) {
            if (is_array($value) && $value !== [] && !array_is_list($value)) {
                $flat += $this->flatten($value, $prefix . $key . '.');
            } else {
                $flat[$prefix . $key] = $value;
            }
        }

        return $flat;
    }

    /**
     * Run the plugin's migrations (cakephp/migrations).
     *
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return bool Whether the tables are ready (or the step was skipped)
     */
    protected function migrate(Arguments $args, ConsoleIo $io): bool
    {
        if ($args->getOption('skip-migrations')) {
            $io->out('Migrations skipped.');

            return true;
        }
        if (!class_exists(Migrations::class)) {
            $io->warning(
                'cakephp/migrations is not installed. Install it, then run: bin/cake migrations migrate -p Crowd',
            );

            return false;
        }
        try {
            $migrations = new Migrations([
                'plugin' => 'Crowd',
                'connection' => (string)($args->getOption('connection') ?: 'default'),
            ]);
            $pending = count(array_filter(
                $migrations->status(),
                fn(array $row): bool => ($row['status'] ?? null) === 'down',
            ));
            if ($pending === 0) {
                $io->out('Tables are up to date.');

                return true;
            }
            $migrations->migrate();
            $io->success(sprintf('%d migration(s) run.', $pending));

            return true;
        } catch (Throwable $e) {
            $io->error('Migrations failed: ' . $e->getMessage());

            return false;
        }
    }
}
