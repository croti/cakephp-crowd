<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Public profile pages: a profile is shown only when its user switched
 * this on (`Crowd.people.path`).
 */
class AddCrowdProfilePublic extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crowd_profiles')
            ->addColumn('public', 'boolean', ['null' => false, 'default' => false])
            ->update();
    }
}
