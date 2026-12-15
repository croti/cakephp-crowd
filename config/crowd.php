<?php
declare(strict_types=1);

/**
 * Crowd defaults. Override any key under `Crowd` in your app's config.
 */
return [
    // Account pages: sign-in, sign-out (later also profile, registration).
    'account' => [
        // URL path the pages live under: '/' gives /login and /logout,
        // '/account' gives /account/login. false = no routes.
        'path' => '/',
        // Where to go after signing in (unless the user came from a blocked
        // page) and after signing out.
        'loginRedirect' => '/',
        'logoutRedirect' => '/',
    ],

    // User management (phase 4). The path may lie in any area or none:
    // '/admin/crowd', '/backend/users', '/crowd'. false = no routes.
    'manage' => [
        'path' => '/admin/crowd',
    ],

    // Layouts. null = automatic: Cronyx's `login` and `admin` layouts when
    // the Cronyx plugin is loaded, otherwise Crowd's own simple ones.
    'layouts' => [
        'account' => null,
        'manage' => null,
    ],

    // Authentication. Crowd adds the middleware itself; set to false when
    // your app sets up cakephp/authentication on its own.
    'middleware' => true,
    // Users sign in with their e-mail address or their user name.
    'identityFields' => ['email', 'username'],
    // "Stay signed in": cookie name and lifetime; false switches it off.
    'remember' => [
        'cookie' => 'CrowdRemember',
        'expires' => '+30 days',
    ],

    'password' => [
        'minLength' => 8,
    ],

    // Bootstrap for Crowd's own layouts (not used with Cronyx). false = the
    // app loads Bootstrap itself.
    'bootstrapCss' => 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css',
];
