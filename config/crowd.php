<?php
declare(strict_types=1);

/**
 * Crowd defaults. Override any key under `Crowd` in your app's config.
 */
return [
    // Account pages: sign-in, sign-out, registration, password reset,
    // invitations, profile.
    'account' => [
        // URL path the pages live under: '/' gives /login, /register,
        // /profile …; '/account' gives /account/login. false = no routes.
        'path' => '/',
        // Where to go after signing in (unless the user came from a blocked
        // page) and after signing out.
        'loginRedirect' => '/',
        'logoutRedirect' => '/',
    ],

    // How people get an account:
    // 'invite' = only by invitation (bin/cake crowd invite, later the
    //            management pages), 'open' = they register themselves,
    // 'both'   = both ways.
    'registration' => [
        'mode' => 'invite',
        // Self-registered users confirm their e-mail address first.
        'confirm' => true,
        // Role aliases new users get (registered and invited).
        'roles' => [],
    ],

    // Lifetime of the links sent by e-mail.
    'tokens' => [
        'invitation' => '+7 days',
        'password_reset' => '+1 hour',
        'confirm_email' => '+3 days',
    ],

    // E-mails: the app's mailer profile, and optionally another sender.
    'email' => [
        'profile' => 'default',
        'from' => null,
    ],

    // Profile (/profile). Account data (name, user name, e-mail address,
    // language, password) stay in crowd_users; everything else is in a
    // profile table, one row per user (column user_id).
    'profile' => [
        // Table of the profiles: Crowd's (picture and short text), your own
        // (any table with a user_id column, e.g. 'Profiles'), or false for
        // none. Users get it as association "Profiles" (property `profile`).
        'table' => 'Crowd.Profiles',
        // Element with the profile fields of the form, e.g. your own
        // 'profile_fields' (templates/element/profile_fields.php).
        'element' => 'Crowd.crowd/profile/details',
        // Controller of /profile and /profile/password: null = Crowd's;
        // 'Profile' = App\Controller\ProfileController, 'Shop.Profile' = a
        // plugin's. Extend Crowd\Controller\ProfileController to keep the
        // e-mail and password handling (and Crowd's templates, as long as
        // the app has none of its own).
        'controller' => null,
        // Profile pictures (behavior Crowd.Avatar).
        'avatar' => [
            // Folder below webroot/, or an absolute path (then set 'url').
            'path' => 'files/crowd/avatars',
            // URL of the folder; null: derived from 'path'.
            'url' => null,
            // Largest file in bytes.
            'maxSize' => 2000000,
            // Allowed types (of jpg, png, gif, webp), judged by the content.
            'types' => ['jpg', 'png', 'gif', 'webp'],
        ],
    ],

    // Public profile pages (/people/{id}): name, picture and the text
    // about the person, never the e-mail address; plus sections of other
    // plugins (event Crowd.Person.sections). Only users who switch theirs on
    // (on /profile; off by default) have one. Open to guests (#[PublicAccess]);
    // untick the guests column of "Crowd.People::view" in the permission
    // matrix to show them to signed-in users only. Needs the column `public`
    // in the profile table.
    'people' => [
        // URL path; false = no public profile pages.
        'path' => '/people',
        // Layout; null: the app's default layout.
        'layout' => null,
    ],

    // Management pages: users, roles, permissions, log. The path may lie in
    // any area or none: '/admin/crowd', '/backend/users', '/crowd'.
    // false = no routes. Who may open them is set in the permission matrix
    // ("Crowd.Manage/Users::*" …, with another prefix "Crowd.Admin/Users::*");
    // super roles may always.
    'manage' => [
        // null: /<prefix>/crowd.
        'path' => '/admin/crowd',
        // Routing prefix, e.g. 'Admin' or 'Admin/Users'. The controllers and
        // templates stay in Manage. Default: 'Manage'.
        'prefix' => 'Manage',
        // Rows per page in the lists.
        'limit' => 25,
    ],

    // Layouts. null = automatic: Cronyx's `login` and `admin` layouts when
    // the Cronyx plugin is loaded, otherwise Crowd's own simple ones.
    'layouts' => [
        'account' => null,
        // Profile pages. null: the app's default layout with Cronyx, else
        // Crowd's own (the one of the management pages); 'default': always
        // the app's.
        'profile' => null,
        'manage' => null,
        // Text of the home link in Crowd's own layouts, e.g. the app's name;
        // null: "Home".
        'brand' => null,
    ],

    // Authentication. Crowd adds the middleware itself; set to false when
    // your app sets up cakephp/authentication on its own.
    'middleware' => true,

    // Permissions: every request is checked against the matrix of the
    // user's roles. Everything not allowed is denied; guests go to the
    // sign-in page, signed-in users get "403 Forbidden".
    // false = no checks (only authentication).
    'authorization' => true,
    // Who may open what without the matrix. Patterns of
    // "[Plugin.][Prefix/]Controller::action"; * matches any text:
    // 'Pages::*', 'Blog::view', 'Shop.*'.
    'access' => [
        // Open to everybody, cannot be locked: sign-in, sign-out, password
        // reset, invitations, registration.
        'always' => ['Crowd.Account::*', 'DebugKit.*'],
        // Open to every signed-in user, cannot be locked: the way back after
        // "sign in as".
        'alwaysSignedIn' => ['Crowd.Profile::stopImpersonating'],
        // Defaults of the guests column of the matrix (like #[PublicAccess]).
        'public' => [],
        // Defaults of the signed-in column of the matrix (like #[SignedIn]).
        'signedIn' => ['Crowd.Profile::*'],
    ],
    // Plugins whose controllers are left out of the matrix.
    'discovery' => [
        'exclude' => ['DebugKit', 'Bake', 'Migrations'],
        // Routing prefixes of controllers that live in another folder:
        // plugin => [folder => prefix], e.g. ['Shop' => ['Manage' => 'Admin']]
        // when Shop's Controller/Manage classes answer to the prefix Admin.
        // Crowd, Croute and Crier add theirs themselves.
        'prefixes' => [],
    ],
    // Cache config for the matrix; false = no cache. '_crowd_' is set up
    // by Crowd (files in tmp/cache/crowd).
    'cache' => '_crowd_',
    // Log sign-ins, failed sign-ins and changes in the management pages
    // (table crowd_log). Prune it with `bin/cake crowd log prune`.
    'log' => true,
    // Users sign in with their e-mail address or their user name.
    'identityFields' => ['email', 'username'],
    // "Stay signed in": cookie name and lifetime; false switches it off.
    'remember' => [
        'cookie' => 'CrowdRemember',
        'expires' => '+30 days',
    ],

    // Password rules for new passwords (existing ones keep working).
    'password' => [
        'minLength' => 8,
        // Require at least one digit / upper- and lower-case letters / a
        // character that is neither letter nor digit.
        'digits' => false,
        'mixedCase' => false,
        'symbols' => false,
        // Refuse passwords that contain the e-mail address, user name or name.
        'notPersonal' => true,
        // Refuse very common passwords ("password", "12345678", "qwertz123" …).
        'notCommon' => true,
    ],

    // Lockout: after this many failed sign-ins in a row the account cannot
    // sign in for a while (also not with the right password). A password
    // reset or the management pages unlock it. 'attempts' => 0: no lockout.
    'lockout' => [
        'attempts' => 5,
        'duration' => '+15 minutes',
    ],

    // Two-factor sign-in: each user may switch it on in the profile (code
    // from an authenticator app, recovery codes). 'enabled' => false: not
    // offered. 'issuer': name in the app (null: layouts.brand, then App.name).
    // 'trustDays': "trust this browser" skips the code that long (0: never).
    // 'mail': a code by e-mail may stand in for the app.
    'twoFactor' => [
        'enabled' => true,
        'issuer' => null,
        'trustDays' => 30,
        'cookie' => 'CrowdTrusted',
        'mail' => true,
    ],

    // Bonus integrations; null = on when the plugin is loaded.
    // Cronyx: user menu (profile, back from "sign in as", management, sign
    // out) and the sign-in button of the frontend navbar.
    'cronyx' => null,
    // Croute: hide menu items the user may not open.
    'croute' => null,

    // Bootstrap for Crowd's own layouts (not used with Cronyx). false = the
    // app loads Bootstrap itself.
    'bootstrapCss' => 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css',
];
