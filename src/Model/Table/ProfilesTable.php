<?php
declare(strict_types=1);

namespace Crowd\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Crowd\Model\Entity\Profile;

/**
 * Profiles, one per user. Crowd's default for `Crowd.profile.table`.
 *
 * @property \Cake\ORM\Association\BelongsTo<\Crowd\Model\Table\UsersTable> $Users
 * @mixin \Crowd\Model\Behavior\AvatarBehavior
 * @method \Crowd\Model\Entity\Profile newEmptyEntity()
 * @method \Crowd\Model\Entity\Profile get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \Crowd\Model\Entity\Profile saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 */
class ProfilesTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crowd_profiles');
        $this->setEntityClass(Profile::class);
        $this->addBehavior('Timestamp');
        $this->addBehavior('Crowd.Avatar');

        $this->belongsTo('Users', [
            'className' => 'Crowd.Users',
            'foreignKey' => 'user_id',
        ]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->allowEmptyString('bio')
            ->maxLength('bio', 2000)
            ->boolean('public');
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules Rules
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        return $rules->add($rules->isUnique(['user_id']));
    }
}
