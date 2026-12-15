<?php
declare(strict_types=1);

namespace Crowd\Model\Table;

use Cake\ORM\Table;

/**
 * The link between users and roles (`crowd_roles_users`). The
 * associations Users.Roles and Roles.Users use the table directly; this
 * class lets you query it, and lets the test fixture find it in apps
 * that turn off fallback table classes.
 *
 * @property \Cake\ORM\Association\BelongsTo<\Crowd\Model\Table\UsersTable> $Users
 * @property \Cake\ORM\Association\BelongsTo<\Crowd\Model\Table\RolesTable> $Roles
 */
class RolesUsersTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crowd_roles_users');
        $this->belongsTo('Users', ['className' => 'Crowd.Users', 'foreignKey' => 'user_id']);
        $this->belongsTo('Roles', ['className' => 'Crowd.Roles', 'foreignKey' => 'role_id']);
    }
}
