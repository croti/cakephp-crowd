<?php
declare(strict_types=1);

namespace Crowd\Test\Fixture;

use Crowd\Model\Table\LogTable;

class LogFixture extends CrowdFixture
{
    public string $table = 'crowd_log';

    protected string $tableClass = LogTable::class;

    public array $records = [];
}
