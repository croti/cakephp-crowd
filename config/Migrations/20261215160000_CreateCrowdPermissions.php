<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The permission matrix: which role may open which controller action.
 * A row allows; no row denies. `action` '*' allows all actions of the
 * controller.
 */
class CreateCrowdPermissions extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crowd_permissions')
            ->addColumn('role_id', 'integer', ['null' => false])
            // [Plugin.][Prefix/]Controller, e.g. "Admin/Posts", "Shop.Products"
            ->addColumn('resource', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('action', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['role_id', 'resource', 'action'], ['unique' => true])
            ->addForeignKey('role_id', 'crowd_roles', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
