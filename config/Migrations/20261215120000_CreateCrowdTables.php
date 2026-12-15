<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Crowd tables: users, roles and which user has which role.
 */
class CreateCrowdTables extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crowd_users')
            ->addColumn('email', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('username', 'string', ['limit' => 100, 'null' => true, 'default' => null])
            ->addColumn('password', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('name', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            // active, blocked, pending (invited or not yet confirmed)
            ->addColumn('status', 'string', ['limit' => 20, 'null' => false, 'default' => 'active'])
            ->addColumn('locale', 'string', ['limit' => 20, 'null' => true, 'default' => null])
            ->addColumn('last_login', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('failed_logins', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['email'], ['unique' => true])
            ->addIndex(['username'], ['unique' => true])
            ->create();

        $this->table('crowd_roles')
            ->addColumn('alias', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('name', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('description', 'text', ['null' => true, 'default' => null])
            // May do everything, whatever the permissions say.
            ->addColumn('is_super', 'boolean', ['null' => false, 'default' => false])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['alias'], ['unique' => true])
            ->create();

        $this->table('crowd_roles_users')
            ->addColumn('role_id', 'integer', ['null' => false])
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addIndex(['role_id', 'user_id'], ['unique' => true])
            ->addIndex(['user_id'])
            ->addForeignKey('role_id', 'crowd_roles', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('user_id', 'crowd_users', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
