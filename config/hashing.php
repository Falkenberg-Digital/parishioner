<?php

declare(strict_types=1);

// Passwords are hashed with argon2id (NFR-SEC-006, ADR-0032 item 6). A hash made with other
// parameters is made again at the next successful sign-in, so raising these forces no reset.
return [
    'driver' => 'argon2id',

    'bcrypt' => [
        'rounds' => 12,
        'verify' => true,
        'limit' => null,
    ],

    'argon' => [
        'memory' => (int) env('ARGON_MEMORY', 65536),
        'threads' => 1,
        'time' => (int) env('ARGON_TIME', 4),
        'verify' => true,
    ],

    'rehash_on_login' => true,
];
