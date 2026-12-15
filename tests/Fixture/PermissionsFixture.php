<?php
declare(strict_types=1);

namespace Crowd\Test\Fixture;

use Crowd\Model\Table\PermissionsTable;

class PermissionsFixture extends CrowdFixture
{
    public string $table = 'crowd_permissions';

    protected string $tableClass = PermissionsTable::class;

    public array $records = [];
}
