<?php

return [
    'issuer' => env('OIDC_ISSUER', 'http://localhost:8083/realms/jackrabbit'),
    'audience' => 'layanan-pemesanan',
    'introspection_url' => env('OIDC_INTROSPECTION_URL', 'http://keycloak:8080/realms/jackrabbit/protocol/openid-connect/token/introspect'),
    'client_id' => env('OIDC_CLIENT_ID', 'layanan-pemesanan'),
    'client_secret' => env('OIDC_CLIENT_SECRET'),
];
