<?php
declare(strict_types=1);

namespace TestApp\Controller;

use Cake\Http\Response;
use Cake\ORM\Entity;
use Crowd\Attribute\OwnRecords;

/**
 * Notes belong to users: `edit` and `index` work on one's own notes only,
 * unless the matrix allows "all records". The note is faked from the URL:
 * /notes/edit/<owner id>.
 *
 * @property \Crowd\Controller\Component\OwnerComponent $Owner
 */
#[OwnRecords(field: 'author_id', actions: ['index', 'edit'])]
class NotesController extends AppController
{
    public function initialize(): void
    {
        parent::initialize();
        $this->loadComponent('Crowd.Owner');
    }

    public function index(): Response
    {
        return $this->response->withStringBody($this->Owner->allRecords() ? 'all' : 'own');
    }

    public function edit(string $ownerId): Response
    {
        $this->Owner->check(new Entity(['author_id' => (int)$ownerId]));

        return $this->response->withStringBody('editing');
    }

    public function add(): Response
    {
        $note = $this->Owner->assign(new Entity());

        return $this->response->withStringBody((string)$note->get('author_id'));
    }
}
