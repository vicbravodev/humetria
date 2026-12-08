<?php

declare(strict_types=1);

/*
| WorkerAccess: the identity of the person who works (no account): their keys (passkeys), their one-time links and their
| session (spec «Identidad única de la persona trabajadora»).
*/
return [

    /*
    | Seconds a passkey challenge (to register a key or to sign) is good for.
    */
    'webauthn' => [
        'challenge_seconds' => (int) env('WORKER_ACCESS_WEBAUTHN_CHALLENGE_SECONDS', 60),
    ],

    /*
    | A person's session ends after these minutes without a request, and after these hours whatever they do.
    */
    'session' => [
        'idle_minutes' => (int) env('WORKER_ACCESS_SESSION_IDLE_MINUTES', 30),
        'absolute_hours' => (int) env('WORKER_ACCESS_SESSION_ABSOLUTE_HOURS', 8),
    ],

    /*
    | Hours a link RH issues is good for, and minutes a link the person asks for is good for. Each opens once.
    */
    'links' => [
        'issued_hours' => (int) env('WORKER_ACCESS_ISSUED_LINK_HOURS', 48),
        'requested_minutes' => (int) env('WORKER_ACCESS_REQUESTED_LINK_MINUTES', 30),
    ],

    /*
    | Minutes a signature (or a code) counts as a recent proof for what is delicate. A person without a key proves with a
    | code by email: it is good for these minutes and these tries, and a person (or a session) asks for at most this many
    | codes in that time.
    */
    'proof' => [
        'minutes' => (int) env('WORKER_ACCESS_PROOF_MINUTES', 5),
        'code_minutes' => (int) env('WORKER_ACCESS_PROOF_CODE_MINUTES', 10),
        'code_attempts' => (int) env('WORKER_ACCESS_PROOF_CODE_ATTEMPTS', 5),
        'code_sends' => (int) env('WORKER_ACCESS_PROOF_CODE_SENDS', 3),
    ],

    /*
    | Keys in use a person may have at once: one phone per person (RH reissues the link when they change phone).
    */
    'max_keys' => (int) env('WORKER_ACCESS_MAX_KEYS', 1),

    /*
    | The native app: the lowest version the server still answers (426 below it), and how many invitation codes the whole
    | platform tries in a minute, whatever the address (a code is short: its limit is what keeps it from being guessed).
    */
    'app' => [
        'min_version' => (string) env('WORKER_APP_MIN_VERSION', '1.0.0'),
        'code_tries_per_minute' => (int) env('WORKER_APP_CODE_TRIES_PER_MINUTE', 300),
        // Which app opens the invitation's links when it is installed (/.well-known): iOS by its app ids (TEAMID.bundle),
        // Android by its package and the SHA-256 of the certificates that sign it (EAS, Play). Empty: the links open the web.
        'ios_app_ids' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('WORKER_APP_IOS_APP_IDS', ''))))),
        'android_package' => (string) env('WORKER_APP_ANDROID_PACKAGE', 'mx.humetria.app'),
        'android_cert_sha256' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('WORKER_APP_ANDROID_CERT_SHA256', ''))))),
        // The stores' reviewers (Google Play, App Store): a fixed code that each time issues a new invitation of one person of one
        // company (by slug and employee id), who may keep several phones. Any of the three empty: off.
        'review' => [
            'code' => (string) env('WORKER_APP_REVIEW_CODE', ''),
            'company' => (string) env('WORKER_APP_REVIEW_COMPANY', ''),
            'employee' => (string) env('WORKER_APP_REVIEW_EMPLOYEE', ''),
        ],
    ],

    /*
    | Switches the installed app's service worker off in every phone (/me/{slug}/sw.js then answers a worker that deletes its
    | caches and unregisters, and the pages stop registering it). It never switches off the delivery of offline marks.
    */
    'pwa_sw_kill' => (bool) env('PWA_SW_KILL', false),

    /*
    | The device key of the app (plan B of the offline marks): how many a person may have in use (a fourth replaces the least used),
    | and the hours a pass for it is good for. The pass is renewed when the person opens their start with a session.
    */
    'device_keys_max' => (int) env('WORKER_ACCESS_DEVICE_KEYS_MAX', 3),
    'pass_hours' => (int) env('WORKER_ACCESS_OFFLINE_PASS_HOURS', 24),

    /*
    | The badge of the center's tablet (criterio 5.5): wrong PINs in a row that lock it, and for how many minutes.
    */
    'badge' => [
        'attempts' => 5,
        'lock_minutes' => 15,
    ],

];
