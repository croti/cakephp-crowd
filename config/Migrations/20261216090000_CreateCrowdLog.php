<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The log: sign-ins, failed sign-ins, changes made in the management pages.
 */
class CreateCrowdLog extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crowd_log')
            // e.g. "login", "login_failed", "user_blocked", "permissions_changed"
            ->addColumn('event', 'string', ['limit' => 50, 'null' => false])
            // Who did it; null for guests and the command line.
            ->addColumn('user_id', 'integer', ['null' => true, 'default' => null])
            // Name of the actor when it happened (the user may be deleted later).
            ->addColumn('actor', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            // What it was done to: an e-mail address, a role alias …
            ->addColumn('target', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('details', 'text', ['null' => true, 'default' => null])
            ->addColumn('ip', 'string', ['limit' => 45, 'null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['event'])
            ->addIndex(['created'])
            ->addForeignKey('user_id', 'crowd_users', 'id', ['delete' => 'SET_NULL'])
            ->create();
    }
}
