<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Model;

use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\TestSuite\TestCase;
use Crowd\Model\Entity\User;
use Crowd\Model\Table\UsersTable;

class UsersTableTest extends TestCase
{
    protected array $fixtures = ['plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers', 'plugin.Crowd.Tokens', 'plugin.Crowd.Permissions', 'plugin.Crowd.Log'];

    protected UsersTable $Users;

    public function setUp(): void
    {
        parent::setUp();
        /** @var \Crowd\Model\Table\UsersTable $users */
        $users = $this->getTableLocator()->get('Crowd.Users');
        $this->Users = $users;
    }

    public function testPasswordIsHashed(): void
    {
        $user = $this->Users->saveOrFail($this->Users->newEntity(['email' => 'a@example.com', 'password' => 'secret123']));

        $this->assertNotSame('secret123', $user->password);
        $this->assertTrue((new DefaultPasswordHasher())->check('secret123', (string)$user->password));
        $this->assertArrayNotHasKey('password', $user->toArray());
    }

    public function testValidation(): void
    {
        $user = $this->Users->newEntity(['email' => 'no-mail', 'password' => 'short', 'username' => 'a@b']);

        $this->assertArrayHasKey('email', $user->getErrors());
        $this->assertArrayHasKey('minLength', $user->getError('password'));
        $this->assertArrayHasKey('notEmail', $user->getError('username'));
    }

    public function testEmailAndUsernameAreUnique(): void
    {
        $this->Users->saveOrFail($this->Users->newEntity(['email' => 'a@example.com', 'username' => 'ann', 'password' => 'secret123']));
        $other = $this->Users->newEntity(['email' => 'a@example.com', 'username' => 'ann', 'password' => 'secret123']);

        $this->assertFalse($this->Users->save($other));
        $this->assertArrayHasKey('email', $other->getErrors());
        $this->assertArrayHasKey('username', $other->getErrors());
    }

    public function testStatusIsNotMassAssignable(): void
    {
        $user = $this->Users->newEntity(['email' => 'a@example.com', 'password' => 'secret123', 'status' => 'blocked']);

        $this->assertNull($user->get('status'));
    }

    public function testFindActive(): void
    {
        $active = $this->Users->saveOrFail($this->Users->newEntity(['email' => 'a@example.com', 'password' => 'secret123']));
        $blocked = $this->Users->newEntity(['email' => 'b@example.com', 'password' => 'secret123']);
        $blocked->status = User::STATUS_BLOCKED;
        $this->Users->saveOrFail($blocked);

        $this->assertSame([$active->id], $this->Users->find('active')->all()->extract('id')->toList());
    }

    public function testDisplayNameAndSuper(): void
    {
        $user = $this->Users->saveOrFail($this->Users->newEntity(['email' => 'a@example.com', 'password' => 'secret123']));
        $this->assertSame('a@example.com', $user->display_name);
        $user->username = 'ann';
        $this->assertSame('ann', $user->display_name);
        $user->name = 'Ann Smith';
        $this->assertSame('Ann Smith', $user->display_name);

        $this->assertFalse($user->isSuper());
        $user->roles = [$this->Users->Roles->superRole()];
        $this->assertTrue($user->isSuper());
        $this->assertSame(1, $this->Users->Roles->find()->count(), 'superRole() creates the role once');
        $this->Users->Roles->superRole();
        $this->assertSame(1, $this->Users->Roles->find()->count());
    }
}
