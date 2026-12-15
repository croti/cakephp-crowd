<?php
declare(strict_types=1);

namespace Crowd\Test\Fixture;

use Crowd\Model\Table\UsersTable;

class UsersFixture extends CrowdFixture
{
    public string $table = 'crowd_users';

    protected string $tableClass = UsersTable::class;

    public array $records = [];
}
