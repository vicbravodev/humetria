<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Billing\Contracts\StorageGuard;
use GdImage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use SplFileInfo;

/**
 * The images of a company's careers page, on their own public disk: the page is read without a session. The name and the
 * client's MIME type prove nothing, so the content decides: a JPEG, PNG or WebP that GD can open. Each one is re-encoded to
 * WebP no wider than 2000 px, so whatever the camera wrote (GPS included) does not survive; a JPEG is turned upright first.
 * Paths are `{kind}/{company}/{uuid v4}.webp`: nothing in them can be guessed, and every byte counts against the company's
 * storage quota. It stores; the caller keeps the row.
 */
final readonly class CareersImages
{
    public const int MAX_BYTES = 5 * 1024 * 1024; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,MultiplicationToDivision

    public const int MAX_WIDTH = 2000; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const array KINDS = ['cover', 'team', 'location']; // @pest-mutate-ignore: RemoveArrayItem

    /** Pixels GD may be asked to decode: a small file can unpack to gigabytes. */
    private const int MAX_PIXELS = 25_000_000; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private StorageGuard $storage) {}

    /**
     * @param  string  $kind  'cover', 'team' or 'location'.
     * @param  SplFileInfo  $file  The uploaded file, already received by the request.
     * @return string The path of the stored image.
     *
     * @throws InvalidArgumentException when the kind is none of those.
     * @throws ValidationException on `$field` when it is not a JPEG, PNG or WebP image, or it weighs more than 5 MB.
     * @throws RuntimeException when the plan's storage cannot hold it or the disk could not write it.
     */
    public function put(SplFileInfo $file, string $tenantId, string $kind, string $field = 'photo'): string
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException("Unknown careers image kind [{$kind}].");
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => 'La imagen debe pesar como máximo 5 MB.']);
        }

        $bytes = $this->webp($this->open($file, $field), $field);
        $path = "{$kind}/{$tenantId}/".Str::uuid().'.webp';
        $this->storage->admit($path, strlen($bytes));

        if (! $this->disk()->put($path, $bytes, 'public')) {
            $this->storage->release($path, strlen($bytes));

            throw new RuntimeException('The image could not be stored.');
        }

        return $path;
    }

    public function url(string $path): string
    {
        return $this->disk()->url($path);
    }

    /** Gives back the quota the image took, once the disk really deleted it. A missing path is fine. */
    public function delete(?string $path): void
    {
        if ($path === null || ! $this->disk()->exists($path)) {
            return;
        }

        $bytes = $this->disk()->size($path);

        if ($this->disk()->delete($path)) {
            $this->storage->release($path, $bytes);
        }
    }

    private function open(SplFileInfo $file, string $field): GdImage
    {
        $contents = @file_get_contents($file->getPathname());
        $info = $contents === false ? false : @getimagesizefromstring($contents);
        $invalid = ValidationException::withMessages([$field => 'La imagen debe ser JPG, PNG o WebP.']);

        if ($contents === false || $info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw $invalid;
        }

        $image = @imagecreatefromstring($contents);

        if (! $image instanceof GdImage) {
            throw $invalid;
        }

        return $info[2] === IMAGETYPE_JPEG ? $this->upright($image, $file->getPathname()) : $image;
    }

    /** Re-encoding drops the EXIF orientation, so a phone's portrait photo is turned to match it first. */
    private function upright(GdImage $image, string $path): GdImage
    {
        $exif = @exif_read_data($path);
        $degrees = match (is_array($exif) ? $exif['Orientation'] ?? 1 : 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        $turned = $degrees === 0 ? $image : imagerotate($image, $degrees, 0);

        return $turned instanceof GdImage ? $turned : $image;
    }

    /**
     * Encoded before any quota is taken: an image GD cannot write as WebP (taller than its 16 383 px) is refused on the field.
     *
     * @throws ValidationException when the encoder writes nothing.
     */
    private function webp(GdImage $image, string $field): string
    {
        if (imagesx($image) > self::MAX_WIDTH) {
            $scaled = imagescale($image, self::MAX_WIDTH);
            $image = $scaled instanceof GdImage ? $scaled : $image;
        }

        // WebP takes only true colour: a palette PNG (a screenshot, an export) would encode to nothing.
        imagepalettetotruecolor($image);
        imagesavealpha($image, true);
        ob_start();
        $encoded = @imagewebp($image, null, 82);
        $bytes = ob_get_clean();

        if (! $encoded || $bytes === false || $bytes === '') {
            throw ValidationException::withMessages([$field => 'No pudimos procesar la imagen. Prueba con otra foto.']);
        }

        return $bytes;
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk(config()->string('filesystems.careers_images'));
    }
}
