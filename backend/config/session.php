<?php

return [
    // Storage retention. Protected requests enforce the shorter role-based limits.
    'lifetime' => 43200,
    'expire_on_close' => true,
    'secure' => env('APP_ENV', 'production') === 'production' || env('SESSION_SECURE_COOKIE', false),
];
