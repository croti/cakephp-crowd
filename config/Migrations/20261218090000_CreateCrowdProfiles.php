<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Profiles: one row per user with what is not account data (picture,
 * short text). Apps may use their own table instead (Crowd.profile.table).
 */
class CreateCrowdProfiles extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crowd_profiles')
            ->addColumn('user_id', 'integer', ['null' => false])
            // File name of the picture in the avatar folder.
            ->addColumn('avatar', 'string', ['limit' => 100, 'null' => true, 'default' => null])
            ->addColumn('bio', 'text', ['null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['user_id'], ['unique' => true])
            ->addForeignKey('user_id', 'crowd_users', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
