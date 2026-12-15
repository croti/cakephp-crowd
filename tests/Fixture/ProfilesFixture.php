<?php
declare(strict_types=1);

namespace Crowd\Test\Fixture;

use Crowd\Model\Table\ProfilesTable;

class ProfilesFixture extends CrowdFixture
{
    public string $table = 'crowd_profiles';

    protected string $tableClass = ProfilesTable::class;

    public array $records = [];
}
