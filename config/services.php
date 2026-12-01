<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'ldap' => [
        'hosts' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('LDAP_HOSTS', 'ldap-d.menpan.go.id'))
        ))),
        'base_dn' => env('LDAP_BASE_DN', 'ou=people,dc=menpan,dc=go,dc=id'),
        'domain' => env('LDAP_EMAIL_DOMAIN', 'menpan.go.id'),
        'start_tls' => (bool) env('LDAP_START_TLS', true),
        'timeout' => (int) env('LDAP_TIMEOUT', 5),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
