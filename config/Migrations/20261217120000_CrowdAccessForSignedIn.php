<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The guests column becomes one of two: `crowd_guest_permissions` is now
 * `crowd_access`, its rows get the audience "guests"; "users" rows hold
 * the column of everybody signed in.
 */
class CrowdAccessForSignedIn extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->table('crowd_guest_permissions')
            ->removeIndex(['resource', 'action'])
            ->rename('crowd_access')
            ->update();
        $this->table('crowd_access')
            // guests | users
            ->addColumn('audience', 'string', ['limit' => 10, 'null' => false, 'default' => 'guests', 'after' => 'id'])
            ->addIndex(['audience', 'resource', 'action'], ['unique' => true])
            ->update();
    }

    /**
     * @return void
     */
    public function down(): void
    {
        $this->execute("DELETE FROM crowd_access WHERE audience <> 'guests'");
        $this->table('crowd_access')
            ->removeIndex(['audience', 'resource', 'action'])
            ->removeColumn('audience')
            ->rename('crowd_guest_permissions')
            ->update();
        $this->table('crowd_guest_permissions')
            ->addIndex(['resource', 'action'], ['unique' => true])
            ->update();
    }
}
