<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Controller;

use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;

/**
 * /profile and /profile/password.
 */
class ProfileTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers', 'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.Log'];

    protected UsersTable $Users;

    protected User $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->disableErrorHandlerMiddleware();
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->getTableLocator()->get('Crowd.Users');
        $this->Users = $users;
        $this->user = $this->Users->saveOrFail($this->Users->newEntity([
            'email' => 'ann@example.com',
            'password' => 'secret123',
        ]));
    }

    protected function signIn(): void
    {
        $this->session(['Auth' => $this->user->id]);
    }

    protected function passwordIs(string $password): bool
    {
        return (new DefaultPasswordHasher())->check($password, (string)$this->Users->get($this->user->id)->password);
    }

    public function testGuestsGoToTheSignIn(): void
    {
        $this->get('/profile');

        $this->assertRedirect('/login?redirect=%2Fprofile');
    }

    public function testShowAndSave(): void
    {
        $this->signIn();
        $this->get('/profile');
        $this->assertResponseOk();
        $this->assertResponseContains('value="ann@example.com"');

        $this->post('/profile', ['name' => 'Ann Smith', 'username' => 'ann', 'status' => 'blocked']);

        $this->assertRedirect('/profile');
        $saved = $this->Users->get($this->user->id);
        $this->assertSame('Ann Smith', $saved->name);
        $this->assertSame('ann', $saved->username);
        $this->assertSame(User::STATUS_ACTIVE, $saved->status);
    }

    public function testNewEmailNeedsThePassword(): void
    {
        $this->signIn();
        $this->post('/profile', ['email' => 'new@example.com', 'current_password' => 'wrong']);

        $this->assertResponseOk();
        $this->assertResponseContains('Please enter your current password to change the e-mail address.');
        $this->assertSame('ann@example.com', $this->Users->get($this->user->id)->email);

        $this->post('/profile', ['email' => 'new@example.com', 'current_password' => 'secret123']);
        $this->assertRedirect('/profile');
        $this->assertSame('new@example.com', $this->Users->get($this->user->id)->email);
    }

    public function testChangePassword(): void
    {
        $this->signIn();
        $this->post('/profile/password', [
            'current_password' => 'wrong',
            'password' => 'brandnew1',
            'password_confirm' => 'brandnew1',
        ]);
        $this->assertResponseContains('The current password is not correct.');
        $this->assertTrue($this->passwordIs('secret123'));

        $this->post('/profile/password', [
            'current_password' => 'secret123',
            'password' => 'brandnew1',
            'password_confirm' => 'brandnew1',
        ]);
        $this->assertRedirect('/profile');
        $this->assertTrue($this->passwordIs('brandnew1'));
        $this->assertSession($this->user->id, 'Auth');
    }

    public function testANewPasswordEndsOpenLinks(): void
    {
        /** @var \Crowd\Model\Table\TokensTable $tokens */
        $tokens = $this->getTableLocator()->get('Crowd.Tokens');
        $plain = $tokens->issue($this->user, 'password_reset');
        $this->signIn();
        $this->post('/profile/password', [
            'current_password' => 'secret123', 'password' => 'brandnew1', 'password_confirm' => 'brandnew1',
        ]);

        $this->assertRedirect('/profile');
        $this->assertNull($tokens->findValid($plain, 'password_reset'));
    }

    public function testANewEmailEndsOpenLinks(): void
    {
        /** @var \Crowd\Model\Table\TokensTable $tokens */
        $tokens = $this->getTableLocator()->get('Crowd.Tokens');
        $plain = $tokens->issue($this->user, 'password_reset');
        // Other changes keep them.
        $this->Users->saveOrFail($this->Users->patchEntity($this->Users->get($this->user->id), ['name' => 'Ann']));
        $this->assertNotNull($tokens->findValid($plain, 'password_reset'));

        $this->Users->saveOrFail($this->Users->patchEntity($this->Users->get($this->user->id), ['email' => 'ann@example.org']));
        $this->assertNull($tokens->findValid($plain, 'password_reset'));
    }

    public function testPasswordsHaveAMaximum(): void
    {
        $this->signIn();
        $long = str_repeat('Ab3xQ', 15);
        $this->post('/profile/password', [
            'current_password' => 'secret123', 'password' => $long, 'password_confirm' => $long,
        ]);

        $this->assertResponseContains('The password may have at most 72 characters.');
        $this->assertTrue($this->passwordIs('secret123'));
    }

    public function testNewPasswordRules(): void
    {
        $this->signIn();
        $this->post('/profile/password', [
            'current_password' => 'secret123',
            'password' => 'short',
            'password_confirm' => 'short',
        ]);

        $this->assertResponseContains('The password needs at least 8 characters.');
        $this->assertTrue($this->passwordIs('secret123'));
    }
}
