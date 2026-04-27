<?php

use DcatPlus\Apidocs\Http\Middleware\RestrictedDocsAccess;

return [
    /*
     * Core API filtering options (aligned with Scramble style).
     * By default, routes under this path will be included in docs.
     */
    'api_path' => 'api',

    /*
     * API domain matcher. null means no explicit domain filtering.
     * Example: 'api.example.com'
     */
    'api_domain' => null,

    'info' => [
        'title' => env('APP_NAME', 'Laravel').' API Docs',
        'version' => env('API_VERSION', '1.0.0'),
        'description' => '',
    ],

    'ui' => [
        'title' => null,
        'theme' => 'light',
        'hide_try_it' => false,
        'hide_schemas' => false,
        'logo' => '',
        'try_it_credentials_policy' => 'include',
        'layout' => 'responsive',
        'search' => true,
        'export_json' => true,
        'server_switcher' => true,
    ],

    /*
     * Docs routes.
     */
    'ui_path' => 'docs/apidocs',
    'json_path' => 'docs/apidocs.json',

    /*
     * Route middleware for docs pages.
     */
    'middleware' => ['web', RestrictedDocsAccess::class],

    /*
     * Optional plain text password for docs viewing.
     * When set, users must enter this password before accessing docs UI/JSON.
     */
    'view_password' => env('APIDOCS_VIEW_PASSWORD'),

    'auth' => [
        // When true, endpoints are treated as authenticated by default.
        // Use @unauthenticated on specific actions to opt out.
        'default_authenticated' => true,
    ],

    /*
     * Optional explicit servers list.
     * Example:
     * [
     *   'Prod' => 'https://api.example.com/api',
     *   'Local' => 'api',
     * ]
     */
    'servers' => [],

    /*
     * Export output path used by `apidocs:generate`.
     */
    'export_path' => storage_path('app/apidocs.json'),

    /*
     * Backward compatibility section (older config schema).
     */
    'route' => [
        'docs' => 'docs/apidocs',
        'json' => 'docs/apidocs.json',
        'middleware' => ['web', RestrictedDocsAccess::class],
    ],
    'scan' => [
        'prefixes' => ['api', 'openapi'],
        'domains' => [],
        // Internal endpoints marked with @internal are hidden by default.
        'include_internal' => false,
    ],
];
