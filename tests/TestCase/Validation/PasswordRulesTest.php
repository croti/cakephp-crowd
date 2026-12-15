<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Validation;

use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Cake\Validation\Validator;
use Crowd\CrowdPlugin;
use Crowd\Validation\PasswordRules;

class PasswordRulesTest extends TestCase
{
    public function tearDown(): void
    {
        CrowdPlugin::loadConfig();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    protected function errors(string $password, array $data = []): array
    {
        $errors = PasswordRules::apply(new Validator())->validate(['password' => $password] + $data);

        return array_keys($errors['password'] ?? []);
    }

    public function testDefaults(): void
    {
        $this->assertSame([], $this->errors('blue-horse-42'));
        $this->assertSame(['minLength'], $this->errors('short'));
        $this->assertSame(['notCommon'], $this->errors('Password123'));
        $this->assertSame('At least 8 characters.', PasswordRules::hint());
    }

    public function testNotPersonal(): void
    {
        $this->assertSame(['notPersonal'], $this->errors('xx-annabelle-xx', ['email' => 'annabelle@example.com']));
        $this->assertSame(['notPersonal'], $this->errors('müller2024!', ['name' => 'Anna Müller']));
        $this->assertSame(['notPersonal'], $this->errors('i-am-annie99', [PasswordRules::PERSONAL => ['annie99', null]]));
        // Short parts (< 4 characters) do not count.
        $this->assertSame([], $this->errors('blue-horse-42', ['name' => 'Al Bo']));
    }

    public function testStricterRules(): void
    {
        Configure::write('Crowd.password', [
            'minLength' => 10, 'digits' => true, 'mixedCase' => true, 'symbols' => true,
        ]);

        $this->assertSame(['digits', 'mixedCase', 'symbols'], $this->errors('abcdefghijk'));
        $this->assertSame([], $this->errors('Blue-Horse-42'));
        $this->assertSame(
            'At least 10 characters, with a digit, upper- and lower-case letters, a special character.',
            PasswordRules::hint(),
        );
    }

    public function testRulesCanBeSwitchedOff(): void
    {
        Configure::write('Crowd.password', ['minLength' => 8, 'notCommon' => false, 'notPersonal' => false]);

        $this->assertSame([], $this->errors('password'));
        $this->assertSame([], $this->errors('annabelle1', ['email' => 'annabelle@example.com']));
    }
}
