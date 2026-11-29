<?php

return [
    'web_origin' => env('CP2_WEB_ORIGIN', 'http://localhost:8091'),
    'public_oidc' => env('CP2_KEYCLOAK_PUBLIC_URL', 'http://localhost:8092/realms/jackrabbit/protocol/openid-connect'),
    'internal_oidc' => env('CP2_KEYCLOAK_INTERNAL_URL', 'http://keycloak:8080/realms/jackrabbit/protocol/openid-connect'),
    'client_id' => 'jackrabbit-web',
    'inventori_url' => env('CP2_INVENTORI_URL', 'http://localhost:8093'),
    'operasional_url' => env('CP2_OPERASIONAL_URL', 'http://localhost:8094'),
];
