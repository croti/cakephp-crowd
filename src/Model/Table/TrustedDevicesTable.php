<?php
declare(strict_types=1);

namespace Crowd\Model\Table;

use Cake\ORM\Table;
use Crowd\Model\Entity\TrustedDevice;

/**
 * Browsers that skip the second factor until `expires`.
 *
 * @property \Cake\ORM\Association\BelongsTo<\Crowd\Model\Table\UsersTable> $Users
 * @method \Crowd\Model\Entity\TrustedDevice newEmptyEntity()
 */
class TrustedDevicesTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crowd_trusted_devices');
        $this->setEntityClass(TrustedDevice::class);
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
        $this->belongsTo('Users', ['className' => 'Crowd.Users', 'foreignKey' => 'user_id']);
    }
}
