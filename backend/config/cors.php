<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Le frontend Next.js (autre origine) appelle l'API avec des cookies
    | HttpOnly : supports_credentials doit donc être activé et l'origine
    | autorisée doit être explicite (jamais "*" avec des credentials).
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [env('FRONTEND_URL', 'http://localhost:3000')],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
