<?php
declare(strict_types=1);

namespace TestApp\Controller;

/**
 * `secret` needs a signed-in user, `open` does not.
 */
class PagesController extends AppController
{
    public function initialize(): void
    {
        parent::initialize();
        $this->loadComponent('Authentication.Authentication');
        $this->Authentication->allowUnauthenticated(['open']);
    }

    public function secret(): void
    {
        $this->set('user', $this->Authentication->getIdentity()?->get('email'));
    }

    public function open(): void
    {
    }
}
