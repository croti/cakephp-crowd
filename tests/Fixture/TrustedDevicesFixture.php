<?php
declare(strict_types=1);

namespace Crowd\Test\Fixture;

use Crowd\Model\Table\TrustedDevicesTable;

class TrustedDevicesFixture extends CrowdFixture
{
    public string $table = 'crowd_trusted_devices';

    protected string $tableClass = TrustedDevicesTable::class;

    public array $records = [];
}
