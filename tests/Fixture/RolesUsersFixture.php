<?php
declare(strict_types=1);

namespace Crowd\Test\Fixture;

use Crowd\Model\Table\RolesUsersTable;

class RolesUsersFixture extends CrowdFixture
{
    public string $table = 'crowd_roles_users';

    protected string $tableClass = RolesUsersTable::class;

    public array $records = [];
}
