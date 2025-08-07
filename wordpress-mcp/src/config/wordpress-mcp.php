<?php

return [
    /*
    |--------------------------------------------------------------------------
    | WordPress MCP Server Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains configuration options for the WordPress MCP server.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Server Information
    |--------------------------------------------------------------------------
    */
    'server' => [
        'name' => env('WP_MCP_SERVER_NAME', 'WordPress MCP Server'),
        'version' => '1.0.0',
        'description' => 'WordPress repository access via MCP protocol',
    ],

    /*
    |--------------------------------------------------------------------------
    | API Configuration
    |--------------------------------------------------------------------------
    */
    'api' => [
        'wordpress' => [
            'plugin_url' => 'https://api.wordpress.org/plugins/info/1.2/',
            'theme_url' => 'https://api.wordpress.org/themes/info/1.2/',
            'timeout' => 30,
        ],
        'github' => [
            'api_url' => 'https://api.github.com',
            'token' => env('GITHUB_TOKEN'), // Optional: for higher rate limits
            'timeout' => 30,
        ],
        'svn' => [
            'plugin_url' => 'https://plugins.svn.wordpress.org',
            'theme_url' => 'https://themes.svn.wordpress.org',
            'timeout' => 30,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limiting
    |--------------------------------------------------------------------------
    */
    'rate_limit' => [
        'enabled' => env('WP_MCP_RATE_LIMIT', true),
        'max_requests' => env('WP_MCP_MAX_REQUESTS', 100),
        'per_minutes' => env('WP_MCP_PER_MINUTES', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache Configuration
    |--------------------------------------------------------------------------
    */
    'cache' => [
        'enabled' => env('WP_MCP_CACHE_ENABLED', true),
        'ttl' => env('WP_MCP_CACHE_TTL', 3600), // 1 hour
        'prefix' => 'wp_mcp:',
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    */
    'logging' => [
        'enabled' => env('WP_MCP_LOGGING', true),
        'level' => env('WP_MCP_LOG_LEVEL', 'info'),
        'channel' => env('WP_MCP_LOG_CHANNEL', 'daily'),
    ],

    /*
    |--------------------------------------------------------------------------
    | CORS Configuration
    |--------------------------------------------------------------------------
    */
    'cors' => [
        'allowed_origins' => env('WP_MCP_ALLOWED_ORIGINS', '*'),
        'allowed_methods' => ['GET', 'POST', 'OPTIONS'],
        'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With'],
    ],

    /*
    |--------------------------------------------------------------------------
    | SSL Configuration
    |--------------------------------------------------------------------------
    | 
    | Configure SSL verification for HTTP requests to external APIs.
    | - Set to false for local development environments
    | - Set to true for production environments
    | - You can also specify a custom CA bundle path if needed
    |
    */
    'ssl' => [
        'verify' => env('WP_MCP_SSL_VERIFY', env('APP_ENV') === 'production'),
        'ca_bundle' => env('WP_MCP_SSL_CA_BUNDLE', null), // Path to custom CA bundle
    ],
];