<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    /*
    | The disk of the companies' logos. Emails load them from its public URL, so it must be reachable from the internet.
    */

    'tenant_logos' => env('TENANT_LOGOS_DISK', 'public'),

    /*
    | The disk of the NOM-037 evidence (photos of workplaces, policy and other PDFs). Private: never a public URL; files
    | are served only through the app, after checking who may see them.
    */

    'telework_files' => env('TELEWORK_FILES_DISK', 'local'),

    /*
    | The disk of the Ley Silla evidence (photos of seats, minutes, regulation PDFs). Private: never a public URL; files are
    | served only through the app, after checking who may see them.
    */

    'seating_files' => env('SEATING_FILES_DISK', 'local'),

    /*
    | The disk of the NOM-035 Programa de intervención evidence (attendance lists, call-ups, photos of an activity). Private:
    | never a public URL; files are served only through the app, after checking who may see them.
    */

    'intervention_files' => env('INTERVENTION_FILES_DISK', 'local'),

    /*
    | The disk of the NOM-035 evidence of the disclosure (the scanned sheet of paper signatures, the photo of a poster).
    | Private: never a public URL; files are served only through the app, after checking who may see them.
    */

    'disclosure_files' => env('DISCLOSURE_FILES_DISK', 'local'),

    /*
    | The disk of the receipts of Gastos (the photo of a ticket, the PDF of an invoice). Private: never a public URL; files
    | are served only through the app, after checking who may see them.
    */

    'expense_files' => env('EXPENSE_FILES_DISK', 'local'),

    /*
    | The disk of the candidates' files in Reclutamiento (CVs, attachments, signed offer letters).
    | Private: never a public URL; files are served only through the app, after checking who may see them.
    */

    'recruitment_files' => env('RECRUITMENT_FILES_DISK', 'local'),

    /*
    | The disk of the documents a new person hands in for their onboarding in Ingreso (INE, CURP, proof of address…) and
    | the CV their hire brought. Private: never a public URL; files are served only through the app, after checking who may
    | see them.
    */

    'onboarding_files' => env('ONBOARDING_FILES_DISK', 'local'),

    /*
    | The disk of the images of each company's careers page in Reclutamiento (cover, team photos, photos of its centers).
    | Public: the page is read without a session. Paths are `{kind}/{company}/{uuid v4}.webp`, so none is guessable, and its
    | own root keeps them apart from the logos of the `public` disk, which the storage quota does not count.
    */

    'careers_images' => env('CAREERS_IMAGES_DISK', 'careers'),

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        'careers' => [
            'driver' => 'local',
            'root' => storage_path('app/public/careers'),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage/careers',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
