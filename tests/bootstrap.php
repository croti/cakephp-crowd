<?php
declare(strict_types=1);

/**
 * Test bootstrap for Crowd.
 *
 * Works standalone (vendor/ inside the plugin, as in CI) and when the plugin
 * lives inside an application (vendor/ further up). It never loads the host
 * application's bootstrap, so the tests only see Crowd's own setup.
 * The database is SQLite in memory, built from the plugin's migrations.
 */

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\I18n;
use Cake\Mailer\Mailer;
use Cake\Mailer\TransportFactory;
use Cake\Routing\Router;
use Cake\Utility\Security;
use Crowd\CrowdPlugin;
use Migrations\TestSuite\Migrator;
use TestApp\Controller\AppController;

$findRoot = function (string $root): string {
    do {
        $lastRoot = $root;
        $root = dirname($root);
        if (is_dir($root . '/vendor/cakephp/cakephp')) {
            return $root;
        }
    } while ($root !== $lastRoot);

    throw new RuntimeException('Cannot find vendor/cakephp/cakephp, run composer install first.');
};
$vendorRoot = $findRoot(__FILE__);
unset($findRoot);

require_once $vendorRoot . '/vendor/autoload.php';

$pluginRoot = dirname(__DIR__);

// Test application classes.
spl_autoload_register(function (string $class) use ($pluginRoot): void {
    foreach (['TestApp\\' => '/tests/TestApp/src/'] as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $pluginRoot . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    }
});
// Crowd's controllers extend the application's AppController; use the
// test app's, also when the plugin lives inside an application.
class_alias(AppController::class, 'App\Controller\AppController');

$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'crowd-tests' . DIRECTORY_SEPARATOR;

if (!defined('DS')) {
    define('DS', DIRECTORY_SEPARATOR);
}
define('ROOT', $pluginRoot);
define('APP_DIR', 'TestApp');
define('APP', ROOT . DS . 'tests' . DS . 'TestApp' . DS . 'src' . DS);
define('WWW_ROOT', ROOT . DS . 'webroot' . DS);
define('CONFIG', ROOT . DS . 'tests' . DS . 'config' . DS);
define('TMP', $tmp);
define('LOGS', $tmp . 'logs' . DS);
define('CACHE', $tmp . 'cache' . DS);
define('CAKE_CORE_INCLUDE_PATH', $vendorRoot . DS . 'vendor' . DS . 'cakephp' . DS . 'cakephp');
define('CORE_PATH', CAKE_CORE_INCLUDE_PATH . DS);
define('CAKE', CORE_PATH . 'src' . DS);

foreach ([TMP, LOGS, CACHE] as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
}

require_once CORE_PATH . 'config' . DS . 'bootstrap.php';

date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

Configure::write('debug', true);
Security::setSalt('crowd-test-salt-0123456789abcdef0123456789abcdef');
Configure::write('App', [
    'namespace' => 'TestApp',
    'encoding' => 'UTF-8',
    'defaultLocale' => 'en_US',
    'base' => false,
    'baseUrl' => false,
    'dir' => APP_DIR,
    'webroot' => 'webroot',
    'wwwRoot' => WWW_ROOT,
    'fullBaseUrl' => 'http://localhost',
    'imageBaseUrl' => 'img/',
    'jsBaseUrl' => 'js/',
    'cssBaseUrl' => 'css/',
    'paths' => [
        'plugins' => [ROOT . DS . 'tests' . DS . 'plugins' . DS],
        'templates' => [ROOT . DS . 'tests' . DS . 'TestApp' . DS . 'templates' . DS],
        'locales' => [ROOT . DS . 'resources' . DS . 'locales' . DS],
    ],
]);

// Independent of the machine's locale.
I18n::setLocale('en_US');

Cache::setConfig([
    '_cake_translations_' => ['className' => 'Array'],
    '_cake_model_' => ['className' => 'Array'],
    '_crowd_' => ['className' => 'Array'],
]);

ConnectionManager::setConfig('test', [
    'className' => 'Cake\\Database\\Connection',
    'driver' => 'Cake\\Database\\Driver\\Sqlite',
    'database' => ':memory:',
    'cacheMetadata' => false,
    'quoteIdentifiers' => true,
]);
ConnectionManager::alias('test', 'default');

TransportFactory::setConfig('default', ['className' => 'Debug']);
Mailer::setConfig('default', ['transport' => 'default', 'from' => 'app@example.com']);

Plugin::getCollection()->add(new CrowdPlugin(['path' => $pluginRoot . DS]));
CrowdPlugin::loadConfig();
CrowdPlugin::aliasControllers();
Router::reload();

(new Migrator())->run(['plugin' => 'Crowd']);
