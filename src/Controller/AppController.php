<?php
declare(strict_types=1);

namespace Crowd\Controller;

use App\Controller\AppController as BaseController;

/**
 * Base of Crowd's controllers. Extends the app's AppController, so its
 * theme, helpers and components apply.
 *
 * @property \Authentication\Controller\Component\AuthenticationComponent $Authentication
 * @property \Cake\Controller\Component\FlashComponent $Flash
 */
class AppController extends BaseController
{
    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        if (!$this->components()->has('Flash')) {
            $this->loadComponent('Flash');
        }
        if (!$this->components()->has('Authentication')) {
            $this->loadComponent('Authentication.Authentication');
        }
    }
}
