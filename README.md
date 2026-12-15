# Crowd

User management for CakePHP 5: sign-in, roles and a permission matrix read from your controllers. Built on [cakephp/authentication](https://github.com/cakephp/authentication).

Crowd runs on its own. With [Cronyx](https://github.com/croti/cakephp-cronyx) its pages take the theme's look; with [Croute](https://github.com/croti/cakephp-croute) menus hide what a user may not open.

> Work in progress. Done: sign-in, sign-out, "stay signed in", `crowd create-admin`. Next: password reset, profile, invitations and registration, roles and permissions, the management pages.

## Requirements

- PHP 8.2 or newer
- CakePHP 5.2 or newer
- `cakephp/migrations` to create the tables

## Installation

```bash
composer require croti/cakephp-crowd
bin/cake plugin load Crowd
bin/cake migrations migrate -p Crowd
bin/cake crowd create-admin
```

`crowd create-admin` asks for the e-mail address and password of the first user, who gets the super role (may do everything). Pass `--email`, `--password`, `--username` and `--name` to skip the questions.

Crowd adds the authentication middleware itself. Sign in at `/login`, sign out at `/logout`. Users sign in with their e-mail address or their user name; blocked users cannot sign in, and blocking a user signs them out at the next request.

To require a signed-in user, load the component in your controllers as usual with cakephp/authentication:

```php
$this->loadComponent('Authentication.Authentication');
$this->Authentication->allowUnauthenticated(['index', 'view']);
```

The signed-in user is a `Crowd\Model\Entity\User`: `$this->Authentication->getIdentity()`, or `$this->request->getAttribute('identity')`.

## Configuration

Defaults are in `config/crowd.php`; override any key under `Crowd` in your app's config.

```php
'Crowd' => [
    'account' => [
        'path' => '/',               // '/account' gives /account/login; false: no routes
        'loginRedirect' => '/',
        'logoutRedirect' => '/',
    ],
    'manage' => [
        'path' => '/admin/crowd',    // any area or none, e.g. '/crowd'
    ],
    'layouts' => [
        'account' => null,           // null: Cronyx's `login` layout if Cronyx is loaded, else Crowd's own
        'manage' => null,
    ],
    'middleware' => true,            // false if your app sets up cakephp/authentication itself
    'identityFields' => ['email', 'username'],
    'remember' => ['cookie' => 'CrowdRemember', 'expires' => '+30 days'], // 'cookie' => false: no "stay signed in"
    'password' => ['minLength' => 8],
],
```

The "stay signed in" cookie is encrypted with your app's security salt.

## License

MIT
