<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use Cake\I18n\DateTime;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Cake\TestSuite\TestEmailTransport;
use Crowd\CrowdPlugin;
use Crowd\Model\Entity\Token;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\TokensTable;
use Crowd\Model\Table\UsersTable;

/**
 * Registration, its confirmation, invitations and password resets.
 */
class RegistrationTest extends TestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    protected array $fixtures = ['plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers', 'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.Log'];

    protected UsersTable $Users;

    protected TokensTable $Tokens;

    public function setUp(): void
    {
        parent::setUp();
        $this->disableErrorHandlerMiddleware();
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->getTableLocator()->get('Crowd.Users');
        $this->Users = $users;
        /** @var \Crowd\Model\Table\TokensTable $tokens */
        $tokens = $this->getTableLocator()->get('Crowd.Tokens');
        $this->Tokens = $tokens;
    }

    public function tearDown(): void
    {
        CrowdPlugin::loadConfig();
        parent::tearDown();
    }

    /**
     * The token from the link in the last e-mail.
     */
    protected function linkToken(string $path): string
    {
        $messages = TestEmailTransport::getMessages();
        $this->assertNotEmpty($messages, 'No e-mail sent');
        $body = end($messages)->getBodyText();
        $this->assertSame(1, preg_match('#' . preg_quote($path, '#') . '/([0-9a-f]{64})#', $body, $match), $body);

        return $match[1];
    }

    protected function user(string $status = User::STATUS_ACTIVE): User
    {
        $user = $this->Users->newEntity(['email' => 'ann@example.com', 'password' => 'secret123']);
        $user->status = $status;

        return $this->Users->saveOrFail($user);
    }

    public function testRegistrationClosedByDefault(): void
    {
        $this->expectException(NotFoundException::class);
        $this->get('/register');
    }

    public function testLoginLinks(): void
    {
        $this->get('/login');
        $this->assertResponseContains('href="/password/forgot"');
        $this->assertResponseNotContains('href="/register"');

        Configure::write('Crowd.registration.mode', 'both');
        $this->get('/login');
        $this->assertResponseContains('href="/register"');
    }

    public function testRegisterAndConfirm(): void
    {
        Configure::write('Crowd.registration.mode', 'open');
        $this->post('/register', [
            'name' => 'Ann',
            'email' => 'ann@example.com',
            'password' => 'secret123',
            'password_confirm' => 'secret123',
            'status' => 'active',
        ]);

        $this->assertRedirect('/login');
        $user = $this->Users->find()->where(['email' => 'ann@example.com'])->firstOrFail();
        $this->assertSame(User::STATUS_PENDING, $user->status, 'status is not taken from the form');
        $this->assertMailSentTo('ann@example.com');
        $this->assertMailContains('Confirm your e-mail address');

        // Pending users cannot sign in yet.
        $this->post('/login', ['identity' => 'ann@example.com', 'password' => 'secret123']);
        $this->assertSessionNotHasKey('Auth');

        $token = $this->linkToken('/register/confirm');
        $this->get('/register/confirm/' . $token);
        $this->assertRedirect('/login');
        $this->assertSame(User::STATUS_ACTIVE, $this->Users->get($user->id)->status);

        $this->get('/register/confirm/' . $token);
        $this->assertFlashMessage('This link is not valid any more.');
    }

    public function testRegisterWithoutConfirmation(): void
    {
        Configure::write('Crowd.registration', ['mode' => 'open', 'confirm' => false]);
        $this->post('/register', ['email' => 'ann@example.com', 'password' => 'secret123', 'password_confirm' => 'secret123']);

        $this->assertNoMailSent();
        $this->assertSame(User::STATUS_ACTIVE, $this->Users->find()->firstOrFail()->status);
    }

    public function testRegisterChecksTheRepeatedPassword(): void
    {
        Configure::write('Crowd.registration.mode', 'open');
        $this->post('/register', ['email' => 'ann@example.com', 'password' => 'secret123', 'password_confirm' => 'other1234']);

        $this->assertResponseOk();
        $this->assertResponseContains('The passwords do not match.');
        $this->assertSame(0, $this->Users->find()->count());
    }

    public function testNewUsersGetTheDefaultRoles(): void
    {
        $roles = $this->Users->Roles;
        $roles->saveOrFail($roles->newEntity(['alias' => 'member', 'name' => 'Member']));
        Configure::write('Crowd.registration', ['mode' => 'open', 'confirm' => false, 'roles' => ['member', 'missing']]);

        $this->post('/register', ['email' => 'ann@example.com', 'password' => 'secret123', 'password_confirm' => 'secret123']);

        $user = $this->Users->find()->contain(['Roles'])->firstOrFail();
        $this->assertSame(['member'], array_map(fn($role) => $role->alias, $user->roles));
    }

    public function testForgotDoesNotTellWhetherTheAddressExists(): void
    {
        $answer = 'If the address belongs to an account, we sent a link to choose a new password.';
        $this->post('/password/forgot', ['email' => 'nobody@example.com']);
        $this->assertRedirect('/login');
        $this->assertFlashMessage($answer);
        $this->assertNoMailSent();

        $this->user();
        $this->post('/password/forgot', ['email' => 'ann@example.com']);
        $this->assertRedirect('/login');
        $this->assertFlashMessage($answer);
        $this->assertMailSentTo('ann@example.com');
    }

    public function testResetPassword(): void
    {
        $user = $this->user();
        $this->post('/password/forgot', ['email' => 'ann@example.com']);
        $token = $this->linkToken('/password/reset');

        $this->get('/password/reset/' . $token);
        $this->assertResponseOk();
        $this->assertResponseContains('name="password_confirm"');

        $this->post('/password/reset/' . $token, ['password' => 'brandnew1', 'password_confirm' => 'nope']);
        $this->assertResponseContains('The passwords do not match.');

        $this->post('/password/reset/' . $token, ['password' => 'brandnew1', 'password_confirm' => 'brandnew1', 'email' => 'evil@example.com']);
        $this->assertRedirect('/login');
        $this->assertSame('ann@example.com', $this->Users->get($user->id)->email, 'only the password changes');

        $this->post('/login', ['identity' => 'ann@example.com', 'password' => 'brandnew1']);
        $this->assertSession($user->id, 'Auth');

        $this->get('/password/reset/' . $token);
        $this->assertRedirect('/password/forgot');
    }

    public function testExpiredAndForeignTokens(): void
    {
        $user = $this->user();
        $token = $this->Tokens->issue($user, Token::PASSWORD_RESET);
        $this->Tokens->updateAll(['expires' => new DateTime('-1 minute')], ['user_id' => $user->id]);

        $this->get('/password/reset/' . $token);
        $this->assertRedirect('/password/forgot');

        // A token of another type does not open the reset page.
        $other = $this->Tokens->issue($user, Token::CONFIRM_EMAIL);
        $this->get('/password/reset/' . $other);
        $this->assertRedirect('/password/forgot');

        $this->get('/password/reset/' . str_repeat('0', 64));
        $this->assertRedirect('/password/forgot');
    }

    public function testOnlyTheNewestLinkWorks(): void
    {
        $user = $this->user();
        $first = $this->Tokens->issue($user, Token::PASSWORD_RESET);
        $second = $this->Tokens->issue($user, Token::PASSWORD_RESET);

        $this->assertNull($this->Tokens->findValid($first, Token::PASSWORD_RESET));
        $this->assertNotNull($this->Tokens->findValid($second, Token::PASSWORD_RESET));
        $this->assertSame(1, $this->Tokens->find()->count());
        $this->assertNotSame($second, $this->Tokens->find()->firstOrFail()->token_hash, 'only the hash is stored');
    }

    public function testAcceptInvitation(): void
    {
        $user = $this->Users->invite(['email' => 'ann@example.com']);
        $this->assertFalse($user->hasErrors());
        $this->assertSame(User::STATUS_PENDING, $user->status);
        $token = $this->Tokens->issue($user, Token::INVITATION);

        $this->get('/invitation/' . $token);
        $this->assertResponseOk();
        $this->assertResponseContains('name="name"');

        $this->post('/invitation/' . $token, ['name' => 'Ann', 'password' => 'secret123', 'password_confirm' => 'secret123']);

        $this->assertRedirect('/');
        $this->assertSession($user->id, 'Auth');
        $saved = $this->Users->get($user->id);
        $this->assertSame(User::STATUS_ACTIVE, $saved->status);
        $this->assertSame('Ann', $saved->name);
        $this->assertNotNull($saved->last_login);

        $this->get('/invitation/' . $token);
        $this->assertRedirect('/login');
        $this->assertFlashMessage('This link is not valid any more.');
    }

    public function testInvitationOfAnActiveUserDoesNotWork(): void
    {
        $user = $this->user();
        $token = $this->Tokens->issue($user, Token::INVITATION);

        $this->get('/invitation/' . $token);
        $this->assertRedirect('/login');
    }
}
