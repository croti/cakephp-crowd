# Crowd

User management for CakePHP 5: sign-in, roles and a permission matrix read from your controllers. Built on [cakephp/authentication](https://github.com/cakephp/authentication).

Crowd runs on its own. With [Cronyx](https://github.com/croti/cakephp-cronyx) its pages take the theme's look; with [Croute](https://github.com/croti/cakephp-croute) menus hide what a user may not open.

## Requirements

- PHP 8.2 or newer
- CakePHP 5.2.8 or newer
- `cakephp/migrations` to create the tables

## Installation

```bash
composer require croti/cakephp-crowd
bin/cake plugin load Crowd
bin/cake crowd install
```

`bin/cake crowd install` asks for the addresses of the account and management pages and the routing prefix, then runs the migrations and, when there is none yet, creates the first administrator (`crowd create-admin`; `--email` and `--password` answer it) and writes them to `config/crowd.php` of your app, which the plugin reads by itself (`config/app.php` still wins over it). Options answer the questions (`bin/cake crowd install --help`); `--yes` asks nothing and keeps the current values. Run it again at any time, e.g. after an update.

Run `bin/cake crowd install` (or the migration) again after updates: new versions may add tables.

`crowd create-admin` asks for the e-mail address and password of the first user, who gets the super role (may do everything). Pass `--email`, `--password`, `--username` and `--name` to skip the questions.

Crowd adds the authentication middleware itself. Sign in at `/login`, sign out at `/logout`. Users sign in with their e-mail address or their user name; blocked users cannot sign in, and blocking a user signs them out at the next request.

**On its own domain.** Crowd's pages can be bound to a host, e.g. an admin area on a separate domain. Switch off the plugin routes and connect them inside a scope with `_host`:

```php
// config/plugins.php
'Crowd' => ['routes' => false],

// config/routes.php
$routes->scope('/', function (RouteBuilder $builder): void {
    $builder->setOptions(['_host' => 'admin.example.com']);   // CakePHP 5.3+
    Plugin::getCollection()->get('Crowd')->routes($builder);
});
```

Such routes give absolute URLs. The sign-in form and the "stay signed in" cookie still recognise their page: Crowd's `RouteUrlChecker` compares path and host instead of the whole URL.

## Pages

All below `Crowd.account.path` (default `/`):

| Path | Page |
|---|---|
| `/login`, `/logout` | Sign in with e-mail or user name, "stay signed in"; sign out |
| `/register` | Registration, when `Crowd.registration.mode` is `open` or `both` |
| `/register/confirm/…` | Link from the confirmation e-mail |
| `/password/forgot`, `/password/reset/…` | Reset link by e-mail; the answer never tells whether an address exists |
| `/invitation/…` | Link from an invitation: choose name and password, signed in at once |
| `/profile`, `/profile/password` | Own name, user name, e-mail (needs the current password), picture and short text (see [Profile](#profile)), password |
| `/login/verify`, `/login/code` | Second step of the sign-in, code by e-mail (see [Two-factor sign-in](#two-factor-sign-in)) |
| `/profile/two-factor` (and `/codes`, `/disable`, `/forget`) | Set up and manage the second factor |

Public profile pages are at `Crowd.people.path` (default `/people`): `/people/{id}`, see [Public profile pages](#public-profile-pages).

The sign-in pages use Cronyx's `login` layout when Cronyx is loaded, else Crowd's own. The profile pages use the app's layout with Cronyx; without it they use Crowd's own, the one of the management pages, so that both look alike (`Crowd.layouts.profile` = `'default'` gives the app's). Copy a template to `templates/plugin/Crowd/…` in your app to change it.

## Profile

Account data stay in `crowd_users`: e-mail address, password, user name, name, language, status. Everything else about a person is the **profile**, a table of its own with one row per user (`user_id`). Users get it as the association `Profiles` (property `profile`); `find('active')`, and so the signed-in user, contains it.

Crowd's own profile table, `crowd_profiles`, has a **picture** and a **short text**. Pictures are uploaded on the profile page, checked by their content (JPEG, PNG, GIF, WebP; at most 2 MB) and stored under a random name in `webroot/files/crowd/avatars`. A new picture replaces the old file; removing the picture or deleting the user deletes it. No image extension (GD) is needed. Show it anywhere:

```php
<?= $this->User->avatar() ?>                              // the signed-in user; initials without a picture
<?= $this->User->avatar($user, ['size' => 32]) ?>
<?= h($user->avatarUrl()) ?>                              // URL or null
```

The app takes over in three steps, each on its own:

**1. Its own table.** Any table with a `user_id` column; keep `user_id` and `id` out of the entity's `$_accessible`. Add `$this->addBehavior('Crowd.Avatar')` for pictures (column `avatar`, form fields `avatar_file` and `avatar_remove`).

```php
'Crowd' => ['profile' => [
    'table' => 'Profiles',               // App\Model\Table\ProfilesTable; false: no profile at all
    'element' => 'profile_fields',       // templates/element/profile_fields.php
]]
```

The element gets `$user` and names its fields `profile.<column>`: `$this->Form->control('profile.phone')`. The user management shows the same element when editing a user, with `$manage` set to true (an administrator edits someone else's profile, e.g. to word a label differently).

**2. Its own templates.** The form is put together from elements, to override one at a time in `templates/plugin/Crowd/element/crowd/profile/`: `account.php` (name, user name, e-mail), `details.php` (the profile fields), `section.php` (a card for each section, see below). `templates/plugin/Crowd/Profile/index.php` replaces the whole page.

**3. Its own controller.** `/profile`, `/profile/password` and every link Crowd makes to them (Cronyx's user menu, the management header) go to it; it is open to signed-in users like Crowd's.

```php
'Crowd' => ['profile' => ['controller' => 'Profile']],   // App\Controller\ProfileController; 'Shop.Profile' for a plugin's
```

```php
namespace App\Controller;

use Crowd\Controller\ProfileController as CrowdProfileController;

class ProfileController extends CrowdProfileController
{
    // index() and password() as in Crowd: e-mail and password checks, log.
    // Crowd's templates are used as long as templates/Profile/ has none.
}
```

Links in your own templates: `CrowdPlugin::profileUrl()`, `CrowdPlugin::profileUrl('password')`.

**Events.** Other plugins and the app add to the profile page without replacing it:

| Event | Data | Use |
|---|---|---|
| `Crowd.Profile.sections` | `user`, `sections` | Add `['title' => …, 'element' => 'Plugin.name', 'data' => […]]` to `sections` (`$event->setData('sections', …)`); each becomes a card in the form |
| `Crowd.Profile.beforeSave` | `user`, `data` | Check the form data; to refuse, set an error on `user` and `$event->setResult(false)` |
| `Crowd.Profile.afterSave` | `user`, `data` | Save the section's own data; runs in the transaction, `$event->setResult(false)` rolls back |

```php
EventManager::instance()->on('Crowd.Profile.sections', function (EventInterface $event): void {
    $sections = $event->getData('sections');
    $sections[] = ['title' => __('Newsletter'), 'element' => 'newsletter_settings'];
    $event->setData('sections', $sections);
});
```

**In the user management.** Editing a user shows the profile below the account data: administrators see and change it, e.g. remove an unsuitable picture. Changed profile fields are logged with the user change (`profile: bio, avatar`). The list shows each user's picture. The sections and the `Crowd.Profile.*` events belong to the own profile page only.

### Public profile pages

`/people/{id}` shows a user's name, picture and the text about them, plus the sections of other plugins. Never the e-mail address: without a name or user name the page says "Member", and the initials of the picture placeholder come from the name only.

- **Only with consent.** Each user switches their page on below the profile fields of `/profile` ("Show my profile page publicly"); it is off by default. Administrators see in the user management whether it is on, but cannot change it.
- **404 otherwise.** A page that is switched off, of a blocked or pending account, or of an unknown id answers "404 Not Found" alike, so the pages do not tell which accounts exist.
- **Open to guests.** `Crowd.People::view` carries `#[PublicAccess]`. To show the pages to signed-in users only, untick it in the guests column of the permission matrix and tick it in the signed-in column.
- **Sections.** Listeners of `Crowd.Person.sections` (data `user`, `sections`) add `['title' => …, 'element' => 'Plugin.name', 'data' => […]]`, like the sections of the own profile page; each gets the element `crowd/people/section`.
- **Your own profile table** needs a boolean column `public` (accessible in its entity) for the pages; without it there are none. `$user->publicName()` gives the name for public places (name, else user name, else null).
- `Crowd.people.path` = false switches the pages off; `Crowd.people.layout` sets their layout (default: the app's). Copy `templates/People/view.php` to `templates/plugin/Crowd/People/view.php` to change the page.

Run `bin/cake migrations migrate -p Crowd` (or `bin/cake crowd install`) after updating: it adds the column to `crowd_profiles`.

## Registration and invitations

`Crowd.registration.mode` decides how people get an account: `invite` (default: only by invitation), `open` (they register themselves) or `both`.

```bash
bin/cake crowd invite ann@example.com --name "Ann" --role editor
```

Invited users are *pending* until they open the link and choose a password. Self-registered users are pending until they confirm their e-mail address (`'confirm' => false` activates them at once). New users get the roles listed in `Crowd.registration.roles`.

Links work once and expire (`Crowd.tokens`: invitation 7 days, password reset 1 hour, confirmation 3 days); only a hash of each token is stored, and a new link replaces the older one.

E-mails go through the app's mailer profile (`Crowd.email.profile`, default `default`), as text and HTML. Set `App.fullBaseUrl` so that `crowd invite` on the command line builds correct links.

## Access and permissions

Crowd checks every request. **Everything is closed by default**: an action is open to a user only when one of these says so, checked in this order:

1. **Always open**: sign-in, sign-out, password reset, invitations and registration (`Crowd.access.always`). These cannot be locked.
2. **Public**: anyone, signed in or not. The **guests column** of the matrix decides. For controllers it does not list yet, `Crowd.access.public` and `#[PublicAccess]` are the defaults.
3. **Signed in**: any signed-in user. The **signed-in column** of the matrix decides, with `Crowd.access.signedIn` and `#[SignedIn]` as defaults. Only the way back after "sign in as" (`Crowd.access.alwaysSignedIn`) cannot be locked.
4. **Super role**: may open everything.
5. **The matrix**: a role of the user has a permission for the action.

Guests who may not open a page are sent to the sign-in page and come back after signing in (for GET and HEAD requests, so monitors and link checkers get a redirect too); other requests of guests and signed-in users get a 403 error.

```php
'Crowd' => [
    'access' => [
        'public' => ['Pages::*', 'Articles::index', 'Articles::view'],   // defaults of the guests column
        'signedIn' => ['Crowd.Profile::*', 'Dashboard::index'],          // defaults of the signed-in column
    ],
],
```

Entries are `[Plugin.][Prefix/]Controller::action`; `*` matches anything (`Admin/*`, `Blog.*`). Or mark controllers and actions in code:

```php
use Crowd\Attribute\PublicAccess;
use Crowd\Attribute\SignedIn;

#[PublicAccess]
class PagesController extends AppController {}

class ArticlesController extends AppController
{
    #[SignedIn]
    public function mine() {}
}
```

### Roles and the matrix

```bash
bin/cake crowd role add editor "Editor"
bin/cake crowd role assign editor ann@example.com
bin/cake crowd permissions                                   # every action and who may open it
bin/cake crowd permissions allow editor "Admin/Articles::*"
bin/cake crowd permissions deny editor "Admin/Articles::delete"
bin/cake crowd permissions prune                             # drop permissions for actions that no longer exist
```

The first two columns of the matrix are **Guests**, visitors who are not signed in, and **Signed-in users**, everybody signed in whatever their roles. Tick a controller or an action there to open it to them, untick it to lock it, also one that the config or an attribute opens. Crowd stores these columns only for controllers that differ from their defaults (marked "defaults changed"); tick them like the defaults again and the defaults apply once more. What is open to guests is open to everybody signed in, and that to every role, so cells that no longer matter are greyed out.

To lock a page for guests but keep it for everybody signed in, untick it under Guests and tick it under Signed-in users.

Crowd reads the actions from your controllers (app and plugins, except those in `Crowd.discovery.exclude`), so new actions show up without a sync step. The prefix of an action is its controller's folder (`Controller/Admin` gives `Admin`); a plugin whose controllers answer to another prefix says so in `Crowd.discovery.prefixes`, plugin => [folder => prefix], e.g. `['Shop' => ['Manage' => 'Admin']]`. Crowd, Croute and Crier add their own entries when their prefix is set. A permission `Resource::*` covers all actions of a controller. Permissions are cached in the `_crowd_` cache config and cleared whenever they change.

### In templates

Load the helper in `AppView::initialize()`: `$this->addHelper('Crowd.User');`

```php
<?php if ($this->User->isLoggedIn()): ?>
    Hello <?= h($this->User->get('display_name')) ?>
<?php endif ?>

<?php if ($this->User->can(['prefix' => 'Admin', 'controller' => 'Articles', 'action' => 'edit'])): ?>
    …
<?php endif ?>
<?php if ($this->User->can('/admin/articles')): ?> … <?php endif ?>
<?php if ($this->User->hasRole('editor')): ?> … <?php endif ?>
```

The signed-in user is a `Crowd\Model\Entity\User`: `$this->request->getAttribute('identity')->getOriginalData()`.

Set `'authorization' => false` to skip all of this and only use sign-in; then protect pages with cakephp/authentication's component as usual.

### Own records

When records belong to users (an `author_id`, `user_id` …), mark the controller and load the component:

```php
use Crowd\Attribute\OwnRecords;

#[OwnRecords(field: 'user_id', actions: ['index', 'edit', 'delete'])]
class ArticlesController extends AppController
{
    public function initialize(): void
    {
        parent::initialize();
        $this->loadComponent('Crowd.Owner');
    }

    public function index()
    {
        $articles = $this->paginate($this->Owner->scope($this->Articles->find()));
    }

    public function add()
    {
        $article = $this->Owner->assign($this->Articles->newEmptyEntity());   // owned by the signed-in user
    }

    public function edit($id)
    {
        $article = $this->Articles->get($id);
        $this->Owner->check($article);   // 403 for others' articles
    }
}
```

The matrix then has a second row under each listed action, "… also on records of others" (`Articles::edit@all`): authors get `edit`, editors `edit` and `edit@all`. A tick on the whole controller and super roles include it. In templates: `$this->User->can(['action' => 'edit', $article->id], $article)`.

## Security

**Lockout.** After `Crowd.lockout.attempts` (5) failed sign-ins in a row an account cannot sign in for `Crowd.lockout.duration` (15 minutes), not even with the right password. The answer stays "e-mail address, user name or password not correct", so it tells nobody which accounts exist; sessions already open go on. A password reset or the *Unlock* button in the management pages lifts it. Failed sign-ins and lockouts are logged. The count is kept in the database in one step, so many attempts at the same time do not slip past it. Unknown, locked and unconfirmed accounts take as long to answer as real ones (the password is hashed anyway). The e-mail of "Forgot password" goes out only to existing accounts; with a slow mail server that can still be told apart by time.

**A new password signs out other devices.** The session holds a stamp of the password hash: after a change in the profile, a reset or a new password set in the management pages, sessions on other devices end with their next page; the session that changed it goes on. "Stay signed in" cookies stop working as well.

**Set `App.fullBaseUrl` in production.** Links in e-mails (confirm, reset, invitation) are built with it. If the app fills it from the `Host` header of the request, as the CakePHP skeleton does when it is not set, a forged header puts a foreign address into the reset link. CakePHP's `HostHeaderMiddleware` checks this.

**Sign out only by POST.** `/logout` by GET shows a button; a link or picture on another site signs nobody out. The same for `/impersonation/stop`: GET leads to the profile with the button.

**One's own e-mail address and password** change only in the profile, which asks for the current password; the management pages leave them alone for the signed-in user, and reset, unlock and "send link" are not offered for oneself. A new e-mail address or password ends the links still open (reset, invitation, confirmation).

**Passwords** may have at most 72 characters (bcrypt reads no more). Hashes with older settings are renewed at the next sign-in; that ends sessions on other devices once, like a new password.

No rate limit per IP address is built in: use the web server or a proxy for that (for example nginx `limit_req` or fail2ban on the sign-in page).

**Two-factor sign-in.** See [below](#two-factor-sign-in).

**Content Security Policy.** The profile pages need no inline scripts (the two-factor pages load `crowd-2fa.js`), so they work under `script-src 'self'`. Inside the Cronyx layouts, the sign-out and management buttons built with `postLink()` work under it too, because `cronyx.js` handles them. Crowd's own fallback layouts load Bootstrap from a CDN and are not meant for a strict policy.

**Password rules** for new passwords, in `Crowd.password`: `minLength` (8), `digits`, `mixedCase`, `symbols` (off), `notPersonal` (not the e-mail address, user name or name; on), `notCommon` (not one of the most common passwords; on). Forms show the rules below the password field.

### Two-factor sign-in

Each user may switch it on in the profile (`/profile/two-factor`): scan a QR code with an authenticator app (Aegis, Google or Microsoft Authenticator, 1Password …), confirm with a code and the password, keep the 10 recovery codes. It is not forced on anybody.

- **Signing in:** after the right password the user is *not* signed in yet. `/login/verify` asks for a code from the app (TOTP, RFC 6238: 6 digits, 30 seconds, one step of drift), a recovery code, or a code by e-mail ("No phone at hand?", `Crowd.twoFactor.mail`, 3 per sign-in). Each code works once. The step's form posts to `/login`, so "stay signed in" works as usual. 10 minutes and 5 wrong codes per sign-in. Every wrong code also counts as a failed sign-in for the lockout, so a new password step gives no fresh tries; with the lockout switched off, 10 wrong codes in a row still lock the account. A post with a code next to identity or password is an ordinary password step: the code is ignored.
- **Trusted browsers:** "Trust this browser for 30 days" (`Crowd.twoFactor.trustDays`, 0: never) sets an HttpOnly cookie (`Crowd.twoFactor.cookie`); only its hash is stored (`crowd_trusted_devices`). The profile lists them and forgets one or all.
- **Stored:** the secret encrypted with a key derived from `Security.salt` (a new salt makes the secrets unreadable: users then sign in with a recovery code or by e-mail and set up again), recovery codes as hashes, the last used time step against replay.
- **Switching on** stores a new hash of the same password, so "stay signed in" cookies made before stop working. **Switching off** needs the password and a code.
- **Lost phone and codes:** an admin with the permission resets it in the management pages (*Reset*, `Crowd.Manage/Users::resetTwoFactor`), or on the server: `bin/cake crowd two-factor reset ann@example.com` (`status` shows the state).
- Switching on, off, wrong codes, codes by e-mail, recovery codes used and resets are logged.

The migration `CreateCrowdTwoFactor` adds the columns and the table: `bin/cake migrations migrate -p Crowd`. The QR code is drawn in the browser by `webroot/js/qrcode.mjs` (Kazuhiko Arase, MIT); the app serves plugin assets as usual (`AssetMiddleware` or `bin/cake plugin assets symlink`).

## Cronyx and Croute

Both work without settings when the plugins are loaded:

- **Cronyx**: the user menu shows the signed-in user with their picture and roles and links to the profile, the management pages (if allowed), "Back to my account" during *sign in as*, and sign out, in the admin header and in the frontend navbar; guests get "Sign in" in the navbar (with `Cronyx.navbar.userMenu` = false signed-in users get a button with their name instead of the menu). The app's own links (`Cronyx.admin.user.links`) follow; its own `logout` and `navbar.cta` win.
- **Croute**: menu items the user may not open are hidden: routes, links to pages of the app and entries of data sources and automatic menus. An item's `permissions` field `{"roles": ["editor"]}` limits it to roles.

`'cronyx' => false` or `'croute' => false` switches them off.

## Management pages

At `Crowd.manage.path` (default `/admin/crowd`; any other path or area works, e.g. `/crowd`, `/backend/users`):

| Page | What |
|---|---|
| Users | List with search and filters; create, invite, edit, block, delete; send the invitation, confirmation or password link again; *sign in as* the user |
| Roles | Create, rename, delete; users and permissions per role |
| Permissions | The matrix: every controller action against every role; one tick for "all actions" of a controller |
| Log | Sign-ins, failed sign-ins and every change made here, with search |

Super users may open everything. Give other roles parts of it in the matrix, e.g. `Crowd.Manage/Users::index` to see the user list, `Crowd.Manage/Users::*` for all of the user pages. Buttons for what a user may not do are hidden.

The routing prefix is `Manage` unless you set `Crowd.manage.prefix`. With `'prefix' => 'Admin'` the requests carry `prefix: Admin`, so your app's rules for that prefix apply here too, and the permissions are named `Crowd.Admin/Users::*` and so on: set the prefix before you hand out rights, those given under another prefix no longer apply. The controllers exist only once, in `Crowd\Controller\Manage`; an autoloader answers `Crowd\Controller\Admin\UsersController` with an alias of the real class, and the templates stay in `Manage/`. Link to the pages with `CrowdPlugin::url(['controller' => 'Users', 'action' => 'index'])`.

Some rules hold for everybody: only super users change super users and hand out super roles; nobody blocks, deletes or signs in as themselves; the last active super user stays.

*Sign in as* shows the site as the user sees it, with their permissions. Their profile page has the way back (a POST to `/impersonation/stop`); `$this->User->isImpersonating()` tells templates.

With Cronyx the pages use its admin layout, without it a simple one of Crowd's (`Crowd.layouts.manage` sets another).

The log keeps lines until you prune them:

```bash
bin/cake crowd log                    # the newest lines
bin/cake crowd log prune --days 90    # delete older ones
```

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
    'profile' => [
        'table' => 'Crowd.Profiles',  // your own profile table; false: no profile
        'element' => 'Crowd.crowd/profile/details', // the profile fields of the form
        'controller' => null,         // null: Crowd's; 'Profile': App\Controller\ProfileController
        'avatar' => [
            'path' => 'files/crowd/avatars', // below webroot/, or absolute (then set 'url')
            'url' => null,                   // null: derived from 'path'
            'maxSize' => 2000000,            // bytes
            'types' => ['jpg', 'png', 'gif', 'webp'],
        ],
    ],
    'people' => [
        'path' => '/people',         // public profile pages; false: none
        'layout' => null,            // null: the app's default layout
    ],
    'manage' => [
        'path' => '/admin/crowd',    // any area or none, e.g. '/crowd'; null: /<prefix>/crowd; false: no routes
        'prefix' => 'Manage',        // routing prefix, e.g. 'Admin'
        'limit' => 25,               // rows per page
    ],
    'layouts' => [
        'account' => null,           // null: Cronyx's `login` layout if Cronyx is loaded, else Crowd's own
        'profile' => null,           // null: the app's default layout with Cronyx, else Crowd's own; 'default': the app's
        'manage' => null,
        'brand' => null,             // home link in Crowd's own layouts, e.g. the app's name; null: "Home"
    ],
    'middleware' => true,            // false if your app sets up cakephp/authentication itself
    'authorization' => true,         // false: sign-in only, no permission checks
    'access' => [
        'always' => ['Crowd.Account::*', 'DebugKit.*'],                    // cannot be locked
        'alwaysSignedIn' => ['Crowd.Profile::stopImpersonating'],          // cannot be locked
        'public' => [],                                                    // defaults of the guests column
        'signedIn' => ['Crowd.Profile::*'],                                // defaults of the signed-in column
    ],
    'discovery' => ['exclude' => ['DebugKit', 'Bake', 'Migrations']],
    'cache' => '_crowd_',
    'log' => true,                   // false: no log
    'identityFields' => ['email', 'username'],
    'remember' => ['cookie' => 'CrowdRemember', 'expires' => '+30 days'], // 'cookie' => false: no "stay signed in"
    'password' => [
        'minLength' => 8,
        'digits' => false, 'mixedCase' => false, 'symbols' => false,
        'notPersonal' => true, 'notCommon' => true,
    ],
    'lockout' => ['attempts' => 5, 'duration' => '+15 minutes'],   // 'attempts' => 0: no lockout
    'twoFactor' => [                 // see Two-factor sign-in
        'enabled' => true, 'issuer' => null, 'trustDays' => 30, 'cookie' => 'CrowdTrusted', 'mail' => true,
    ],
    'cronyx' => null,                // user menu; null: on when Cronyx is loaded
    'croute' => null,                // hide menu items; null: on when Croute is loaded
],
```

The "stay signed in" cookie is encrypted with your app's security salt. It is HttpOnly and SameSite=Lax, and Secure when the request came over https (also behind a proxy that sends `X-Forwarded-Proto: https`); the same goes for the cookie of trusted browsers.

## Translations

All texts of the plugin, e-mails included, are in English and run through `__d('crowd', …)`. A German translation is bundled (`resources/locales/de_DE/crowd.po`); it is used when the app's locale is `de_DE`.

To translate into another language, translate a copy of `resources/locales/crowd.pot` and save it as `resources/locales/<locale>/crowd.po` in your app. A file there takes precedence over the plugin's own, so the same way replaces the German texts.

## Testing your app

Crowd ships fixtures for its tables (`tests/Fixture`, part of the Composer package and autoloaded), so your own integration tests can sign people in. Build the tables with the plugin's migrations in `tests/bootstrap.php`:

```php
(new Migrator())->runMany([[], ['plugin' => 'Crowd']]);
```

Then list the fixtures and put a user id into the session:

```php
protected array $fixtures = [
    'plugin.Crowd.Users', 'plugin.Crowd.Roles', 'plugin.Crowd.RolesUsers',
    'plugin.Crowd.Permissions', 'plugin.Crowd.Access', 'plugin.Crowd.Log', 'plugin.Crowd.Tokens',
    'plugin.Crowd.Profiles',
];

public function testAdminPage(): void
{
    $users = $this->getTableLocator()->get('Crowd.Users');
    $user = $users->newEntity(['email' => 'ann@example.com', 'password' => 'secret123']);
    $user->roles = [$users->Roles->superRole()];
    $this->session(['Auth' => $users->saveOrFail($user)->id]);

    $this->get('/admin/posts');
    $this->assertResponseOk();
}
```

For a role with some rights, save it and call `$this->getTableLocator()->get('Crowd.Permissions')->allow($role->id, 'Admin/Posts', '*')`. The fixtures use the plugin's table classes, so they also work in apps that turn off fallback table classes (the CakePHP 5 default).

## Development

```bash
composer install
composer check      # coding standard, PHPStan and PHPUnit
```

Croute is a development dependency, so the tests of the menu integration run too. GitHub Actions runs the tests on PHP 8.2 to 8.4, once with the lowest allowed dependencies, and checks the coding standard and PHPStan (level 8).

## License

MIT
