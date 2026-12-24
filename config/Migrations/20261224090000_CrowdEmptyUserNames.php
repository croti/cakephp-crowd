<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Empty user names become none (null): the unique index allows many of
 * those, but only one ''.
 */
class CrowdEmptyUserNames extends BaseMigration
{
    /**
     * @return void
     */
    public function up(): void
    {
        $this->execute("UPDATE crowd_users SET username = NULL WHERE username = ''");
    }

    /**
     * @return void
     */
    public function down(): void
    {
    }
}
