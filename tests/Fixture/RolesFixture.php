<?php
declare(strict_types=1);

namespace Crowd\Test\Fixture;

use Crowd\Model\Table\RolesTable;

class RolesFixture extends CrowdFixture
{
    public string $table = 'crowd_roles';

    protected string $tableClass = RolesTable::class;

    public array $records = [];
}
