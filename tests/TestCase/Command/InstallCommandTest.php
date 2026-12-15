<?php
declare(strict_types=1);

namespace Crowd\Test\TestCase\Command;

use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;
use Crowd\CrowdPlugin;
use Crowd\Install\AppConfigFile;

/**
 * `bin/cake crowd install`.
 */
class InstallCommandTest extends TestCase
{
    use ConsoleIntegrationTestTrait;

    protected array $fixtures = [
        'plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers', 'plugin.Crowd.Tokens',
        'plugin.Crowd.Permissions', 'plugin.Crowd.Access', 'plugin.Crowd.Log',
    ];

    protected string $dir;

    public function setUp(): void
    {
        parent::setUp();
        $this->dir = TMP . 'crowd-install' . DS;
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0775, true);
        }
        $this->clean();
        AppConfigFile::$directory = $this->dir;
        AppConfigFile::$appDirectory = $this->dir;
    }

    public function tearDown(): void
    {
        AppConfigFile::$directory = null;
        AppConfigFile::$appDirectory = null;
        $this->clean();
        Configure::delete('Crowd');
        CrowdPlugin::loadConfig();
        parent::tearDown();
    }

    protected function clean(): void
    {
        foreach (['crowd.php', 'app.php'] as $file) {
            if (is_file($this->dir . $file)) {
                unlink($this->dir . $file);
            }
        }
    }

    /**
     * Settings to config/crowd.php, the prefix announced to the matrix, the
     * first administrator from the options.
     */
    public function testInstall(): void
    {
        $this->exec('crowd install --yes --skip-migrations --prefix admin --path /backend/users'
            . ' --email boss@example.com --password secret123');

        $this->assertExitSuccess();
        $this->assertOutputContains('Created boss@example.com with the super role.');
        $this->assertOutputContains('Crowd is set up. Management pages: /backend/users');
        $this->assertErrorContains('The prefix changed from Manage to Admin');
        $this->assertSame('Admin', CrowdPlugin::prefix());
        $this->assertSame('Admin', Configure::read('Crowd.discovery.prefixes.Crowd.Manage'));

        Configure::delete('Crowd');
        CrowdPlugin::loadConfig();
        $this->assertSame('/backend/users', Configure::read('Crowd.manage.path'));
        $this->assertSame('/', Configure::read('Crowd.account.path'));

        // Again: the administrator exists, nothing is asked.
        $this->exec('crowd install --yes --skip-migrations');
        $this->assertExitSuccess();
        $this->assertOutputContains('1 user(s) with the super role exist.');
        $this->assertSame(1, $this->getTableLocator()->get('Crowd.Users')->find()->count());
    }

    /**
     * Without an administrator the command offers to create one; with
     * --yes and no e-mail address it only says how.
     */
    public function testAdministratorQuestions(): void
    {
        $this->exec('crowd install --yes --skip-migrations');
        $this->assertExitSuccess();
        $this->assertErrorContains('No administrator yet. Create one with: bin/cake crowd create-admin');
    }

    public function testAdministratorAskedFor(): void
    {
        $this->exec('crowd install --skip-migrations', ['/', '/admin/crowd', 'Manage', 'y', 'ann@example.com', 'secret123']);
        $this->assertExitSuccess();
        $this->assertOutputContains('Created ann@example.com with the super role.');
    }

    public function testInvalidPath(): void
    {
        $this->exec('crowd install --yes --skip-migrations --path "/admin/<x>"');

        $this->assertExitError();
        $this->assertErrorContains('Not a URL path');
        $this->assertFileDoesNotExist($this->dir . 'crowd.php');
    }
}
