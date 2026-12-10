<?php

return [
    /*
    |--------------------------------------------------------------------------
    | JWT d'accès (HS256)
    |--------------------------------------------------------------------------
    | Le secret ne doit jamais être commité : il est lu depuis JWT_SECRET.
    | En production, générer une valeur aléatoire d'au moins 32 caractères.
    */
    'secret' => env('JWT_SECRET'),
    'algo' => 'HS256',
    'access_ttl_minutes' => (int) env('JWT_ACCESS_TTL_MINUTES', 15),
    'refresh_ttl_days' => (int) env('REFRESH_TOKEN_TTL_DAYS', 30),

    // Cookies HttpOnly (les tokens ne sont jamais exposés au JavaScript)
    'cookie_secure' => (bool) env('AUTH_COOKIE_SECURE', false),
    'cookie_same_site' => env('AUTH_COOKIE_SAME_SITE', 'Lax'),
];
