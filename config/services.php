<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
        // The signing secret of the Resend webhook (Svix); during a rotation both are accepted.
        'webhook_secrets' => array_values(array_filter([env('RESEND_WEBHOOK_SECRET'), env('RESEND_WEBHOOK_SECRET_PREVIOUS')])),
        'webhook_tolerance_seconds' => 300,
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    | DB-IP's free city database (CC BY 4.0), downloaded each month by `geoip:update`: the city an account email names.
    */

    'geoip' => [
        'database' => env('GEOIP_DATABASE', storage_path('app/private/geoip/dbip-city-lite.mmdb')),
    ],

    /*
    | PostHog (US cloud) on the landing page only. No project token, no block in the document, no PostHog origin in the CSP.
    | Consent is `denied` until the owner's lawyer says otherwise (see App\Http\Consent): with it, nothing is measured.
    | The host is not configurable on purpose: it is one constant of App\Http\Analytics, the one the CSP opens.
    */

    // The offline import of demo requests into Google Ads: the name must be the conversion action's, letter by letter.
    'google_ads' => [
        'conversion_name' => env('GOOGLE_ADS_CONVERSION_NAME', 'Humetría · Solicitud de demo'),
        // The Google tag (a Tag Manager container, GTM-…) of the measured public pages, with consent (App\Http\GoogleTag). Empty: no tag.
        'tag_id' => env('GOOGLE_TAG_ID'),
    ],

    'posthog' => [
        'project_token' => env('POSTHOG_PROJECT_TOKEN', ''),
        'consent_default' => env('POSTHOG_CONSENT_DEFAULT', 'denied'),
        // Anonymous, masked recording of a company's panel (resources/js/lib/session-recording.ts). Off unless switched on.
        'session_recording' => (bool) env('POSTHOG_SESSION_RECORDING', false),
        // Anonymous replay of the landing's visits (inputs masked) and how fast its pages load (resources/js/lib/analytics.ts). Off unless switched on.
        'landing_replay' => (bool) env('POSTHOG_LANDING_REPLAY', false),
    ],

    // Web Push (avisos sin contenido a la persona trabajadora): the VAPID keys and the subject (`mailto:` or `https://`). Without any of the three, no push is sent.
    'vapid' => [
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT'),
    ],

    // Avisos de la app instalada: Apple (APNs) en el iPhone y Google (FCM) en Android. Sin su llave, no sale nada por ese servicio.
    'apns' => [
        'key_id' => env('APNS_KEY_ID'),
        'team_id' => env('APNS_TEAM_ID'),
        // The .p8 key, as its PEM text (the line breaks may be written as \n).
        'private_key' => env('APNS_PRIVATE_KEY'),
        'bundle_id' => env('APNS_BUNDLE_ID', 'mx.humetria.app'),
        // `production` for the stores and TestFlight; `sandbox` for an app built from Xcode.
        'environment' => env('APNS_ENVIRONMENT', 'production'),
    ],

    'fcm' => [
        // The JSON of the Firebase service account that may send (Cuentas de servicio → Generar nueva clave privada).
        'credentials' => env('FCM_CREDENTIALS'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
