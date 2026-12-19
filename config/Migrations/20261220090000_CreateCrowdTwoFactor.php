<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Two-factor sign-in: the user's authenticator secret (encrypted), the last
 * used time step (against replay), recovery codes (hashes) and the devices
 * the user trusts for a while.
 */
class CreateCrowdTwoFactor extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crowd_users')
            ->addColumn('two_factor_secret', 'text', ['null' => true, 'default' => null, 'after' => 'locked_until'])
            ->addColumn('two_factor_since', 'datetime', ['null' => true, 'default' => null, 'after' => 'two_factor_secret'])
            ->addColumn('two_factor_step', 'biginteger', ['null' => true, 'default' => null, 'after' => 'two_factor_since'])
            ->addColumn('two_factor_recovery', 'text', ['null' => true, 'default' => null, 'after' => 'two_factor_step'])
            ->update();

        $this->table('crowd_trusted_devices')
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('token_hash', 'char', ['limit' => 64, 'null' => false])
            ->addColumn('label', 'string', ['limit' => 120, 'null' => false, 'default' => ''])
            ->addColumn('last_used', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('expires', 'datetime', ['null' => false])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['token_hash'], ['unique' => true])
            ->addIndex(['user_id'])
            ->addForeignKey('user_id', 'crowd_users', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
