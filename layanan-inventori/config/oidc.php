<?php

return [
    'issuer' => env('OIDC_ISSUER', 'http://localhost:8083/realms/jackrabbit'),
    'jwks_url' => env('OIDC_JWKS_URL', 'http://keycloak:8080/realms/jackrabbit/protocol/openid-connect/certs'),
    'audience' => env('OIDC_AUDIENCE', 'layanan-inventori'),
    'leeway' => 30,
    'batas_per_menit' => (int) env('BATAS_PERMINTAAN_PER_MENIT', 60),
];
