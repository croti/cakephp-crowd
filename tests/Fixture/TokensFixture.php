<?php
declare(strict_types=1);

namespace Crowd\Test\Fixture;

use Crowd\Model\Table\TokensTable;

class TokensFixture extends CrowdFixture
{
    public string $table = 'crowd_tokens';

    protected string $tableClass = TokensTable::class;

    public array $records = [];
}
