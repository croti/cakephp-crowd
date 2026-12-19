<?php
declare(strict_types=1);

namespace Crowd\Mailer;

use Cake\Core\Configure;
use Cake\Mailer\Mailer;
use Cake\Routing\Router;
use Crowd\Model\Entity\User;
use function Cake\I18n\__d;

/**
 * E-mails with one-time links: invitation, password reset, e-mail
 * confirmation. Uses the mailer profile `Crowd.email.profile`; templates
 * in `templates/email/{text,html}/` of the plugin, overridable in the app
 * at `templates/plugin/Crowd/email/…`.
 */
class UserMailer extends Mailer
{
    /**
     * @param array<string, mixed>|string|null $config Mailer profile
     */
    public function __construct(array|string|null $config = null)
    {
        parent::__construct($config ?? (string)Configure::read('Crowd.email.profile', 'default'));
        $from = Configure::read('Crowd.email.from');
        if (is_string($from) || is_array($from)) {
            $this->setFrom($from);
        }
        $this->setEmailFormat('both');
        $this->viewBuilder()->setLayout('Crowd.crowd');
    }

    /**
     * @param \Crowd\Model\Entity\User $user Invited user
     * @param string $token Plain token
     * @return void
     */
    public function invitation(User $user, string $token): void
    {
        $this->prepare($user, 'invitation', __d('crowd', 'You are invited'), 'accept', $token);
    }

    /**
     * @param \Crowd\Model\Entity\User $user User
     * @param string $token Plain token
     * @return void
     */
    public function passwordReset(User $user, string $token): void
    {
        $this->prepare($user, 'password_reset', __d('crowd', 'Reset your password'), 'reset', $token);
    }

    /**
     * @param \Crowd\Model\Entity\User $user Registered user
     * @param string $token Plain token
     * @return void
     */
    public function confirmEmail(User $user, string $token): void
    {
        $this->prepare($user, 'confirm_email', __d('crowd', 'Confirm your e-mail address'), 'confirm', $token);
    }

    /**
     * Sign-in code when the authenticator app is not at hand.
     *
     * @param \Crowd\Model\Entity\User $user User
     * @param string $code Six digits
     * @return void
     */
    public function twoFactorCode(User $user, string $code): void
    {
        $subject = __d('crowd', 'Your sign-in code');
        $this->setTo($user->email, $user->name ?: null)
            ->setSubject($subject)
            ->setViewVars(['user' => $user, 'code' => $code, 'subject' => $subject])
            ->viewBuilder()->setTemplate('Crowd.two_factor_code');
    }

    /**
     * @param \Crowd\Model\Entity\User $user Recipient
     * @param string $template Template name
     * @param string $subject Subject
     * @param string $action Account action the link opens
     * @param string $token Plain token
     * @return void
     */
    protected function prepare(User $user, string $template, string $subject, string $action, string $token): void
    {
        $url = Router::url(
            ['plugin' => 'Crowd', 'prefix' => false, 'controller' => 'Account', 'action' => $action, $token],
            true,
        );

        $this->setTo($user->email, $user->name ?: null)
            ->setSubject($subject)
            ->setViewVars(['user' => $user, 'url' => $url, 'subject' => $subject])
            ->viewBuilder()->setTemplate('Crowd.' . $template);
    }
}
