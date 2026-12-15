<?php
declare(strict_types=1);

namespace TestApp\Controller;

use Cake\Http\Response;
use Crowd\Controller\ProfileController as CrowdProfileController;

/**
 * The app's own profile controller (Crowd.profile.controller = 'Profile'):
 * Crowd's page for index, its own template for password, one more action.
 */
class ProfileController extends CrowdProfileController
{
    /**
     * @return \Cake\Http\Response|null
     */
    public function index(): ?Response
    {
        $this->set('appController', true);

        return parent::index();
    }
}
