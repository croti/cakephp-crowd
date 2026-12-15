# Crowd

User management for CakePHP 5: sign-in, roles and a permission matrix read from your controllers. Built on [cakephp/authentication](https://github.com/cakephp/authentication).

Crowd runs on its own. With [Cronyx](https://github.com/croti/cakephp-cronyx) its pages take the theme's look; with [Croute](https://github.com/croti/cakephp-croute) menus hide what a user may not open.

> Work in progress. Done: sign-in, "stay signed in", registration and invitations, password reset, profile. Next: roles and the permission matrix, the management pages.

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

Run the migration again after updates: new versions may add tables.

`crowd create-admin` asks for the e-mail address and password of the first user, who gets the super role (may do everything). Pass `--email`, `--password`, `--username` and `--name` to skip the questions.

Crowd adds the authentication middleware itself. Sign in at `/login`, sign out at `/logout`. Users sign in with their e-mail address or their user name; blocked users cannot sign in, and blocking a user signs them out at the next request.

## Pages

All below `Crowd.account.path` (default `/`):

| Path | Page |
|---|---|
| `/login`, `/logout` | Sign in with e-mail or user name, "stay signed in"; sign out |
| `/register` | Registration, when `Crowd.registration.mode` is `open` or `both` |
| `/register/confirm/…` | Link from the confirmation e-mail |
| `/password/forgot`, `/password/reset/…` | Reset link by e-mail; the answer never tells whether an address exists |
| `/invitation/…` | Link from an invitation: choose name and password, signed in at once |
| `/profile`, `/profile/password` | Own name, user name, e-mail (needs the current password), password |

The sign-in pages use Cronyx's `login` layout when Cronyx is loaded, else Crowd's own; the profile pages use the app's layout. Copy a template to `templates/plugin/Crowd/…` in your app to change it.

## Registration and invitations

`Crowd.registration.mode` decides how people get an account: `invite` (default: only by invitation), `open` (they register themselves) or `both`.

```bash
bin/cake crowd invite ann@example.com --name "Ann" --role editor
```

Invited users are *pending* until they open the link and choose a password. Self-registered users are pending until they confirm their e-mail address (`'confirm' => false` activates them at once). New users get the roles listed in `Crowd.registration.roles`.

Links work once and expire (`Crowd.tokens`: invitation 7 days, password reset 1 hour, confirmation 3 days); only a hash of each token is stored, and a new link replaces the older one.

E-mails go through the app's mailer profile (`Crowd.email.profile`, default `default`), as text and HTML. Set `App.fullBaseUrl` so that `crowd invite` on the command line builds correct links.

## Requiring sign-in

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
    'registration' => [
        'mode' => 'invite',          // 'invite', 'open' or 'both'
        'confirm' => true,           // self-registered users confirm their e-mail first
        'roles' => [],               // role aliases for new users
    ],
    'tokens' => ['invitation' => '+7 days', 'password_reset' => '+1 hour', 'confirm_email' => '+3 days'],
    'email' => ['profile' => 'default', 'from' => null],
    'manage' => [
        'path' => '/admin/crowd',    // any area or none, e.g. '/crowd'
    ],
    'layouts' => [
        'account' => null,           // null: Cronyx's `login` layout if Cronyx is loaded, else Crowd's own
        'profile' => null,           // null: the app's default layout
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
