<?php
declare(strict_types=1);

namespace Crowd\Controller\Manage;

/**
 * The log: newest first, search and event filter.
 */
class LogController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        /** @var \Crowd\Model\Table\LogTable $log */
        $log = $this->fetchTable('Crowd.Log');
        $q = (string)$this->request->getQuery('q', '');
        $event = (string)$this->request->getQuery('event', '');

        $entries = $this->paginate($log->find('search', q: $q, event: $event), ['limit' => 50]);
        $events = $log->find()
            ->select(['event'])
            ->distinct(['event'])
            ->orderBy(['event' => 'asc'])
            ->all()
            ->extract('event')
            ->toList();

        $this->set(compact('entries', 'events', 'q', 'event'));
    }
}
