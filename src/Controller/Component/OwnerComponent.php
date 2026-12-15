<?php
declare(strict_types=1);

namespace Crowd\Controller\Component;

use Cake\Controller\Component;
use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\ORM\Query\SelectQuery;
use Crowd\Model\Entity\User;
use Crowd\Permission\Action;
use Crowd\Permission\Ownership;
use function Cake\I18n\__d;

/**
 * Records that belong to users, in controllers with `#[OwnRecords]`:
 *
 *     $this->loadComponent('Crowd.Owner');
 *     $query = $this->Owner->scope($this->Articles->find());   // index: own only, unless "all records"
 *     $this->Owner->check($article);                           // edit, delete: 403 for others' records
 *     $this->Owner->assign($article);                          // add: the signed-in user owns it
 *
 * The action defaults to the current one.
 */
class OwnerComponent extends Component
{
    protected Ownership $ownership;

    /**
     * @param array<string, mixed> $config Config
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->ownership = new Ownership();
    }

    /**
     * Whether the signed-in user may use the action on the record.
     *
     * @param \Cake\Datasource\EntityInterface $record Record
     * @param string|null $action Action; null = the current one
     * @return bool
     */
    public function may(EntityInterface $record, ?string $action = null): bool
    {
        return $this->ownership->allows($this->user(), $this->action($action), $record);
    }

    /**
     * Throw "403 Forbidden" unless the user may use the action on the record.
     *
     * @param \Cake\Datasource\EntityInterface $record Record
     * @param string|null $action Action; null = the current one
     * @return void
     * @throws \Cake\Http\Exception\ForbiddenException
     */
    public function check(EntityInterface $record, ?string $action = null): void
    {
        if (!$this->may($record, $action)) {
            throw new ForbiddenException(__d('crowd', 'This record belongs to someone else.'));
        }
    }

    /**
     * Limit a query to the user's own records, unless they may use the
     * action on all records.
     *
     * @template T of \Cake\ORM\Query\SelectQuery
     * @param T $query Query
     * @param string|null $action Action; null = the current one
     * @return T
     */
    public function scope(SelectQuery $query, ?string $action = null): SelectQuery
    {
        $this->ownership->scope($query, $this->user(), $this->action($action));

        return $query;
    }

    /**
     * Whether the user sees all records of the action, not only their own.
     *
     * @param string|null $action Action; null = the current one
     * @return bool
     */
    public function allRecords(?string $action = null): bool
    {
        return $this->ownership->allRecords($this->user(), $this->action($action));
    }

    /**
     * Make the signed-in user the owner of a (new) record.
     *
     * @param \Cake\Datasource\EntityInterface $record Record
     * @param string|null $field Owner column; null = from `#[OwnRecords]`, else 'user_id'
     * @return \Cake\Datasource\EntityInterface
     */
    public function assign(EntityInterface $record, ?string $field = null): EntityInterface
    {
        $user = $this->user();
        if ($user !== null) {
            $class = $this->action(null)->controllerClass();
            $field ??= Ownership::attribute($class)->field ?? 'user_id';
            $record->set($field, $user->id);
        }

        return $record;
    }

    /**
     * @return \Crowd\Model\Entity\User|null
     */
    protected function user(): ?User
    {
        $user = $this->getController()->getRequest()->getAttribute('identity')?->getOriginalData();

        return $user instanceof User ? $user : null;
    }

    /**
     * @param string|null $name Action name
     * @return \Crowd\Permission\Action
     */
    protected function action(?string $name): Action
    {
        $params = $this->getController()->getRequest()->getAttribute('params');
        if ($name !== null) {
            $params['action'] = $name;
        }
        $action = Action::fromParams((array)$params);
        if ($action === null) {
            throw new ForbiddenException();
        }

        return $action;
    }
}
