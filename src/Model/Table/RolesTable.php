<?php
declare(strict_types=1);

namespace Crowd\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Crowd\Model\Entity\Role;
use function Cake\I18n\__d;

/**
 * Roles.
 *
 * @property \Cake\ORM\Association\BelongsToMany<\Crowd\Model\Table\UsersTable> $Users
 * @method \Crowd\Model\Entity\Role newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @method \Crowd\Model\Entity\Role saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @method \Crowd\Model\Entity\Role newEmptyEntity()
 * @method \Crowd\Model\Entity\Role get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Crowd\Model\Entity\Role patchEntity(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $data, array<string, mixed> $options = [])
 */
class RolesTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crowd_roles');
        $this->setEntityClass(Role::class);
        $this->setDisplayField('name');
        $this->addBehavior('Timestamp');

        $this->belongsToMany('Users', [
            'className' => 'Crowd.Users',
            'joinTable' => 'crowd_roles_users',
            'foreignKey' => 'role_id',
            'targetForeignKey' => 'user_id',
        ]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->requirePresence(['alias', 'name'], 'create')
            ->notEmptyString('alias')
            ->maxLength('alias', 100)
            ->regex('alias', '/^[a-z0-9_-]+$/', __d('crowd', 'Use small letters, digits, dashes and underscores only.'))
            ->notEmptyString('name')
            ->maxLength('name', 255);
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        return $rules->add($rules->isUnique(['alias'], __d('crowd', 'This alias is already in use.')));
    }

    /**
     * The super role ("may do everything"), created when missing.
     *
     * @return \Crowd\Model\Entity\Role
     */
    public function superRole(): Role
    {
        /** @var \Crowd\Model\Entity\Role|null $role */
        $role = $this->find()->where(['alias' => Role::SUPER])->first();
        if ($role !== null) {
            return $role;
        }
        $role = $this->newEntity([
            'alias' => Role::SUPER,
            'name' => 'Administrator',
            'description' => 'May do everything.',
        ]);
        $role->is_super = true;

        return $this->saveOrFail($role);
    }
}
