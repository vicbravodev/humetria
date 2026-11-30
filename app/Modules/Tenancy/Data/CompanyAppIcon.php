<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Data;

use Illuminate\Contracts\Filesystem\Filesystem;

/**
 * The icon of a company's app, as each platform asks for it: `any` (the mark as is) at 192 and 512, `maskable` (on its
 * background, inside Android's safe zone), the apple-touch-icon (opaque) and the favicons. Public addresses of one folder.
 */
final readonly class CompanyAppIcon
{
    /** The files of a folder, by their address in it. */
    public const array FILES = [
        'any192' => 'any-192.png',
        'any512' => 'any-512.png',
        'maskable512' => 'maskable-512.png',
        'apple180' => 'apple-180.png',
        'favicon32' => 'favicon-32.png',
        'favicon48' => 'favicon-48.png',
    ];

    public function __construct(
        public string $any192,
        public string $any512,
        public string $maskable512,
        public string $apple180,
        public string $favicon32,
        public string $favicon48,
    ) {}

    public static function in(string $folder, Filesystem $disk): self
    {
        $url = fn (string $file): string => $disk->url("{$folder}/{$file}");

        return new self(
            $url(self::FILES['any192']),
            $url(self::FILES['any512']),
            $url(self::FILES['maskable512']),
            $url(self::FILES['apple180']),
            $url(self::FILES['favicon32']),
            $url(self::FILES['favicon48']),
        );
    }
}
