<?php

return [

    // Shown in the authenticator app next to the account e-mail.
    'issuer' => env('TWO_FACTOR_ISSUER', env('APP_NAME', 'Akaunting')),

    // Accept the previous and next 30-second step for clock drift (RFC 6238 §5.2).
    'window' => 1,

    // A password-verified login must complete the second step within this time.
    'challenge_minutes' => 5,

    // Wrong codes allowed for one pending login before the password must be entered again.
    'challenge_attempts' => 5,

    // Failed second steps per user across all devices before a temporary lock.
    'lock_after' => 10,
    'lock_seconds' => 600,

    // An unconfirmed setup (QR shown, no code entered) expires after this time.
    'setup_minutes' => 15,

    'recovery_codes' => 8,

];
