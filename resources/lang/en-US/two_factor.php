<?php

return [

    'title' => 'Two-factor authentication',
    'menu' => 'Two-factor authentication',
    'description' => 'After your password, a 6-digit code from Google Authenticator (or any TOTP app) is required.',

    'status_enabled' => 'Enabled since :date',
    'status_disabled' => 'Disabled',
    'recovery_remaining' => 'Recovery codes left: :count',

    'password' => 'Current password',
    'code' => '6-digit code',
    'recovery_code' => 'Recovery code',
    'code_or_recovery' => '6-digit code or recovery code',

    'enable' => 'Start setup',
    'scan' => 'Scan this QR code with Google Authenticator.',
    'manual_key' => 'If you cannot scan it, enter this key manually:',
    'setup_expires' => 'This step is valid for :minutes minutes.',
    'confirm' => 'Confirm and enable',
    'cancel_setup' => 'Cancel',
    'disable' => 'Disable two-factor authentication',
    'regenerate' => 'Generate new recovery codes',

    'recovery_title' => 'Recovery codes',
    'recovery_help' => 'These codes are shown only once. Each works a single time. Store them somewhere safe.',

    'challenge_title' => 'Confirm sign-in',
    'challenge_help' => 'Enter the 6-digit code from your authenticator app.',
    'use_recovery' => 'I cannot use my app; use a recovery code',
    'verify' => 'Sign in',
    'back_to_login' => 'Back to sign in',

    'messages' => [
        'setup_started' => 'Scan the QR code and enter the code it shows.',
        'enabled' => 'Two-factor authentication enabled. Your other sessions were signed out.',
        'disabled' => 'Two-factor authentication disabled. Your other sessions were signed out.',
        'regenerated' => 'New recovery codes generated; the previous codes no longer work.',
        'setup_cancelled' => 'Setup cancelled.',
        'session_revoked' => 'Your session ended because the account security settings changed. Please sign in again.',
        'password_reset' => 'Password changed. Complete the second step to sign in.',
    ],

    'errors' => [
        'password' => 'The password is incorrect.',
        'code' => 'The code is incorrect or expired.',
        'setup_expired' => 'Setup expired; please start again.',
        'challenge_expired' => 'The second step expired; please sign in again.',
        'too_many_attempts' => 'Too many failed attempts; please sign in with your password again.',
        'locked' => 'Too many failed attempts; sign-in for this account is paused for :seconds seconds.',
        'basic_auth' => 'HTTP Basic authentication is not allowed for accounts with two-factor authentication; use an API key.',
    ],

];
