<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Actions\RecordAudit;
use App\Modules\Tenancy\Data\CompanyAppIcon;
use App\Modules\Tenancy\Models\Tenant;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Gives a company's app its icon: from one square mark (PNG, JPG, WebP), every file a phone or a browser asks for, made with
 * GD and re-encoded (nothing of the original is kept). The background goes behind the mark where phones show no
 * transparency (iPhone's icon, Android's maskable one); without an image, the icon it has is painted again on the new one.
 * Each time in a new folder: a phone keeps an icon by its address.
 */
final readonly class SetTenantAppIcon
{
    /** The share of the maskable icon the mark takes: its corners stay inside the safe zone, the circle of 40 % radius. */
    private const float MASKABLE_MARK = 0.56; // @pest-mutate-ignore: IncrementFloat,DecrementFloat

    private const string WHITE = '#ffffff';

    public function __construct(private RecordAudit $audit) {}

    /** @param  string|null  $background  #rrggbb; null is white */
    public function handle(Tenant $tenant, ?string $imagePath, ?string $background): Tenant
    {
        $background = $background === null ? null : strtolower($background);
        $disk = Storage::disk(config()->string('filesystems.tenant_logos'));
        $previous = $tenant->app_icon_path;
        // No new image and the same background: the icon stays where it is (a new address reads to a phone as a new icon).
        $repaint = ($tenant->app_icon_background ?? self::WHITE) !== ($background ?? self::WHITE);
        $mark = $imagePath === null && ! $repaint ? null : $this->markOf($imagePath, $previous, $disk);

        if ($mark === null) {
            $tenant->update(['app_icon_background' => $background]);

            return $tenant;
        }

        $folder = "icons/{$tenant->id}/".Str::uuid();
        $fill = $background ?? self::WHITE;

        foreach ([
            'any192' => self::scaled($mark, 192),
            'any512' => self::scaled($mark, 512),
            'maskable512' => self::onBackground($mark, 512, self::MASKABLE_MARK, $fill),
            'apple180' => self::onBackground($mark, 180, 1.0, $fill),
            'favicon32' => self::scaled($mark, 32),
            'favicon48' => self::scaled($mark, 48),
        ] as $key => $image) {
            $disk->put("{$folder}/".CompanyAppIcon::FILES[$key], self::png($image), 'public');
        }

        $tenant->update(['app_icon_path' => $folder, 'app_icon_background' => $background]);

        if ($previous !== null) {
            $disk->deleteDirectory($previous);
        }

        Log::info('tenant.app_icon_updated', ['tenant_id' => $tenant->id]);
        $this->audit->handle('tenant.app_icon_updated', $tenant);

        return $tenant;
    }

    /** The mark to draw: the image that came, or, for a new background only, the icon the company has (its `any` at 512). */
    private function markOf(?string $imagePath, ?string $previous, Filesystem $disk): ?GdImage
    {
        $bytes = match (true) {
            $imagePath !== null => (string) file_get_contents($imagePath),
            $previous !== null => (string) $disk->get("{$previous}/".CompanyAppIcon::FILES['any512']),
            default => null,
        };

        if ($bytes === null) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            throw new InvalidArgumentException('The icon is not an image.');
        }

        return $image;
    }

    /**
     * The mark at `side`, its transparency kept.
     *
     * @param  int<1, max>  $side
     */
    private static function scaled(GdImage $mark, int $side): GdImage
    {
        $icon = self::canvas($side);
        imagefill($icon, 0, 0, (int) imagecolorallocatealpha($icon, 0, 0, 0, 127));
        imagecopyresampled($icon, $mark, 0, 0, 0, 0, $side, $side, imagesx($mark), imagesy($mark));

        return $icon;
    }

    /**
     * The mark at `share` of `side`, centred on the background: opaque, whatever the mark had.
     *
     * @param  int<1, max>  $side
     */
    private static function onBackground(GdImage $mark, int $side, float $share, string $background): GdImage
    {
        $icon = self::canvas($side);
        imagefill($icon, 0, 0, (int) imagecolorallocate($icon, self::channel($background, 1), self::channel($background, 3), self::channel($background, 5)));
        // Over the background now: the transparent pixels of the mark let it show.
        imagealphablending($icon, true);
        $size = (int) round($side * $share);
        $offset = intdiv($side - $size, 2);
        imagecopyresampled($icon, $mark, $offset, $offset, 0, 0, $size, $size, imagesx($mark), imagesy($mark));

        return $icon;
    }

    /** @return int<0, 255> the channel of a #rrggbb color that starts at `offset` */
    private static function channel(string $hex, int $offset): int
    {
        return max(0, min(255, intval(substr($hex, $offset, 2), 16)));
    }

    /** @param  int<1, max>  $side */
    private static function canvas(int $side): GdImage
    {
        $icon = imagecreatetruecolor($side, $side);
        imagealphablending($icon, false);
        imagesavealpha($icon, true);

        return $icon;
    }

    private static function png(GdImage $image): string
    {
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }
}
