<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * One-time tokens for invitations, password resets and e-mail
 * confirmations. Only a hash of the token is stored.
 */
class CreateCrowdTokens extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('crowd_tokens')
            ->addColumn('user_id', 'integer', ['null' => false])
            // invitation, password_reset, confirm_email
            ->addColumn('type', 'string', ['limit' => 30, 'null' => false])
            ->addColumn('token_hash', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('expires', 'datetime', ['null' => false])
            ->addColumn('used', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['token_hash'], ['unique' => true])
            ->addIndex(['user_id', 'type'])
            ->addForeignKey('user_id', 'crowd_users', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
