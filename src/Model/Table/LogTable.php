<?php
declare(strict_types=1);

namespace Crowd\Model\Table;

use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\Routing\Router;
use Crowd\Model\Entity\LogEntry;
use Crowd\Model\Entity\User;

/**
 * The log (`crowd_log`). Switch it off with `Crowd.log` = false.
 *
 * @method \Crowd\Model\Entity\LogEntry newEntity(array<string, mixed> $data, array<string, mixed> $options = [])
 * @property \Cake\ORM\Association\BelongsTo<\Crowd\Model\Table\UsersTable> $Users
 */
class LogTable extends Table
{
    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('crowd_log');
        $this->setEntityClass(LogEntry::class);
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
        $this->belongsTo('Users', ['className' => 'Crowd.Users', 'foreignKey' => 'user_id']);
    }

    /**
     * Write a line.
     *
     * @param string $event One of the LogEntry constants, or your own
     * @param \Crowd\Model\Entity\User|null $actor Who did it; null for guests and the command line
     * @param string|null $target What it was done to
     * @param array<string, mixed> $details More, stored as JSON
     * @param \Cake\Http\ServerRequest|null $request For the IP address; null = the current request
     * @return void
     */
    public function record(
        string $event,
        ?User $actor = null,
        ?string $target = null,
        array $details = [],
        ?ServerRequest $request = null,
    ): void {
        if (!Configure::read('Crowd.log')) {
            return;
        }
        $request ??= Router::getRequest();
        $entry = $this->newEntity([
            'event' => $event,
            'user_id' => $actor?->id,
            'actor' => $actor?->display_name,
            'target' => $target !== null ? mb_substr($target, 0, 255) : null,
            'details' => $details !== [] ? (string)json_encode($details, JSON_UNESCAPED_UNICODE) : null,
            'ip' => $request?->clientIp() ?: null,
        ]);
        $this->save($entry);
    }

    /**
     * Delete lines older than a time ('-90 days').
     *
     * @param string $before Relative time
     * @return int Deleted lines
     */
    public function prune(string $before): int
    {
        return $this->deleteAll(['created <' => new DateTime($before)]);
    }

    /**
     * Search: `q` (actor, target), `event`, `user` (actor or target is the user).
     *
     * @param \Cake\ORM\Query\SelectQuery<\Crowd\Model\Entity\LogEntry> $query Query
     * @param string|null $q Text
     * @param string|null $event Event
     * @return \Cake\ORM\Query\SelectQuery<\Crowd\Model\Entity\LogEntry>
     */
    public function findSearch(SelectQuery $query, ?string $q = null, ?string $event = null): SelectQuery
    {
        if ($q !== null && trim($q) !== '') {
            $like = '%' . trim($q) . '%';
            $query->where(['OR' => [
                $this->aliasField('actor') . ' LIKE' => $like,
                $this->aliasField('target') . ' LIKE' => $like,
                $this->aliasField('ip') . ' LIKE' => $like,
            ]]);
        }
        if ($event !== null && $event !== '') {
            $query->where([$this->aliasField('event') => $event]);
        }

        return $query->orderByDesc($this->aliasField('id'));
    }
}
