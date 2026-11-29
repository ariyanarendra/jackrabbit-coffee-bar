<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PATCH', 'OPTIONS'],
    'allowed_origins' => [env('CP2_WEB_ORIGIN', 'http://localhost:8091')],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type'],
    'exposed_headers' => ['Location', 'WWW-Authenticate'],
    'max_age' => 600,
    'supports_credentials' => false,
];
