<?php

return [
    // HMAC-SHA256 signing key. At least 32 characters. Set JWT_KEY in .env.
    'key' => env('JWT_KEY'),
    'issuer' => env('JWT_ISSUER', 'RegalCms'),
    'audience' => env('JWT_AUDIENCE', 'RegalCms'),
    'ttl_hours' => (int) env('JWT_TTL_HOURS', 24),
];
