<?php
declare(strict_types=1);

namespace Crowd\Test\Fixture;

use Crowd\Model\Table\AccessTable;

class AccessFixture extends CrowdFixture
{
    public string $table = 'crowd_access';

    protected string $tableClass = AccessTable::class;

    public array $records = [];
}
