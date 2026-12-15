<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Lockout after failed sign-ins: until when a user may not sign in.
 */
class AddCrowdLockout extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crowd_users')
            ->addColumn('locked_until', 'datetime', ['null' => true, 'default' => null, 'after' => 'failed_logins'])
            ->update();
    }
}
