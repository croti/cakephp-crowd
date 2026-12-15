<?php
declare(strict_types=1);

namespace Crowd\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * `bin/cake crowd log` shows the newest lines; `crowd log prune --days 90`
 * deletes older ones.
 */
class LogCommand extends Command
{
    /**
     * @return string
     */
    public static function defaultName(): string
    {
        return 'crowd log';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Show the newest lines of the Crowd log, or delete old ones.')
            ->addArgument('what', ['help' => 'list (default) or prune', 'choices' => ['list', 'prune']])
            ->addOption('days', ['help' => 'prune: keep this many days', 'default' => '90'])
            ->addOption('limit', ['help' => 'list: number of lines', 'default' => '20']);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io Console
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        /** @var \Crowd\Model\Table\LogTable $log */
        $log = $this->fetchTable('Crowd.Log');

        if ($args->getArgument('what') === 'prune') {
            $days = max(0, (int)$args->getOption('days'));
            $count = $log->prune(sprintf('-%d days', $days));
            $io->success(sprintf('Deleted %d lines older than %d days.', $count, $days));

            return static::CODE_SUCCESS;
        }

        $rows = [['Time', 'Event', 'Who', 'Target', 'IP']];
        foreach ($log->find('search')->limit((int)$args->getOption('limit'))->all() as $entry) {
            /** @var \Crowd\Model\Entity\LogEntry $entry */
            $rows[] = [
                (string)$entry->created?->format('Y-m-d H:i:s'),
                $entry->event,
                (string)$entry->actor,
                (string)$entry->target,
                (string)$entry->ip,
            ];
        }
        if (count($rows) === 1) {
            $io->out('The log is empty.');

            return static::CODE_SUCCESS;
        }
        $io->helper('Table')->output($rows);

        return static::CODE_SUCCESS;
    }
}
