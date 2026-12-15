<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The guests column of the permission matrix. Without rows for a
 * controller its defaults apply (`Crowd.access.public`, #[PublicAccess]);
 * once the column differs from them, every key of the controller is
 * stored here, allowed or not. `action` '*' stands for all actions.
 */
class CreateCrowdGuestPermissions extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crowd_guest_permissions')
            // [Plugin.][Prefix/]Controller, e.g. "Blog", "Shop.Products"
            ->addColumn('resource', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('action', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('allowed', 'boolean', ['null' => false, 'default' => false])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['resource', 'action'], ['unique' => true])
            ->create();
    }
}
