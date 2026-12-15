<?php
declare(strict_types=1);

namespace TestApp\Controller;

use Crowd\Attribute\PublicAccess;
use Crowd\Attribute\SignedIn;

/**
 * `secret` is for every signed-in user, `open` for everybody, `hidden`
 * only through the permission matrix.
 */
class PagesController extends AppController
{
    public function initialize(): void
    {
        parent::initialize();
        $this->loadComponent('Authentication.Authentication');
        $this->Authentication->allowUnauthenticated(['open', 'hidden']);
    }

    #[SignedIn]
    public function secret(): void
    {
        $this->set('user', $this->Authentication->getIdentity()?->get('email'));
    }

    #[PublicAccess]
    public function open(): void
    {
    }

    public function hidden(): void
    {
        $this->viewBuilder()->setTemplate('open');
    }
}
