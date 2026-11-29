<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use App\Modules\Billing\Contracts\StorageGuard;
use GdImage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use SplFileInfo;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The private disk of the onboarding documents. What a person hands in is a PDF, kept as it came, or a photo (JPEG or PNG)
 * re-encoded, so whatever metadata the camera wrote (GPS included) does not survive; the content decides, never the name nor
 * the client's MIME type. The CV of a hire comes as Reclutamiento kept it (a PDF or a DOCX). Every byte counts against the
 * company's storage quota. Nothing here is a public URL: files leave only through `stream()`, after the caller checked who
 * may see them. It stores; the caller keeps the row.
 */
final readonly class OnboardingFiles
{
    public const int MAX_BYTES = 10 * 1024 * 1024; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,MultiplicationToDivision

    /** Pixels GD may be asked to decode: a small file can unpack to gigabytes. */
    private const int MAX_PIXELS = 25_000_000; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const array EXTENSIONS = [
        'application/pdf' => '.pdf', // @pest-mutate-ignore: RemoveArrayItem
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => '.docx', // @pest-mutate-ignore: RemoveArrayItem
        'image/jpeg' => '.jpg', // @pest-mutate-ignore: RemoveArrayItem
        'image/png' => '.png', // @pest-mutate-ignore: RemoveArrayItem
    ];

    public function __construct(private StorageGuard $storage) {}

    /**
     * A document a person hands in.
     *
     * @return array{path: string, mime: string, bytes: int} where it was kept.
     *
     * @throws ValidationException on `$field` when it is not a PDF nor a JPEG or PNG image, or it weighs more than 10 MB.
     * @throws RuntimeException when the plan's storage cannot hold it or the disk could not write it.
     */
    public function store(SplFileInfo $file, string $tenantId, string $field = 'file'): array
    {
        $bytes = (string) @file_get_contents($file->getRealPath() ?: '');

        if (strlen($bytes) > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => 'El archivo debe pesar como máximo 10 MB.']);
        }

        if (str_starts_with($bytes, '%PDF-')) {
            return ['path' => $this->keep($tenantId, $bytes, 'application/pdf'), 'mime' => 'application/pdf', 'bytes' => strlen($bytes)];
        }

        $info = @getimagesizefromstring($bytes);
        $type = $info === false ? null : $info[2];
        $image = $info === false || ! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || $info[0] * $info[1] > self::MAX_PIXELS ? null : @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages([$field => 'El archivo debe ser un PDF o una foto JPG o PNG.']);
        }

        $mime = $type === IMAGETYPE_PNG ? 'image/png' : 'image/jpeg';
        ob_start();
        $mime === 'image/png' ? imagepng($image) : imagejpeg($image, null, 90);
        $clean = (string) ob_get_clean();

        return ['path' => $this->keep($tenantId, $clean, $mime), 'mime' => $mime, 'bytes' => strlen($clean)];
    }

    /**
     * Bytes another module already checked (the CV of a hire), as they are. Returns the path.
     *
     * @throws RuntimeException when the plan's storage cannot hold it or the disk could not write it.
     */
    public function keep(string $tenantId, string $contents, string $mime): string
    {
        $path = "onboarding/{$tenantId}/".Str::uuid().(self::EXTENSIONS[$mime] ?? '');
        $this->storage->admit($path, strlen($contents));

        if (! $this->disk()->put($path, $contents)) {
            $this->storage->release($path, strlen($contents));

            throw new RuntimeException('The file could not be stored.');
        }

        return $path;
    }

    /** Shown in the browser, as the type it was kept with; only the last segment of the name is kept. */
    public function stream(string $path, string $name, string $mime): StreamedResponse
    {
        return $this->disk()->response($path, basename(str_replace('\\', '/', $name)), ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Gives back the quota the file took, once the disk really deleted it. A missing path is fine. */
    public function delete(string $path): void
    {
        if (! $this->disk()->exists($path)) {
            return;
        }

        $bytes = $this->disk()->size($path);

        if ($this->disk()->delete($path)) {
            $this->storage->release($path, $bytes);
        }
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk(config()->string('filesystems.onboarding_files'));
    }
}
