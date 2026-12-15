<?php
declare(strict_types=1);

namespace Crowd\Attribute;

use Attribute;

/**
 * The records of this controller belong to users: the listed actions
 * work on one's own records only, unless a role also has "all records"
 * for the action in the permission matrix.
 *
 *     #[OwnRecords(field: 'user_id', actions: ['edit', 'delete'])]
 *     class ArticlesController extends AppController
 *     {
 *         public function edit($id)
 *         {
 *             $article = $this->Articles->get($id);
 *             $this->Owner->check($article);   // 403 for others' articles
 *         }
 *     }
 *
 * Load the component with `$this->loadComponent('Crowd.Owner')`.
 */
#[Attribute(Attribute::TARGET_CLASS)]
class OwnRecords
{
    /**
     * @param string $field Column with the owner's user id
     * @param list<string> $actions Actions limited to one's own records
     */
    public function __construct(
        public string $field = 'user_id',
        public array $actions = ['index', 'view', 'edit', 'delete'],
    ) {
    }
}
