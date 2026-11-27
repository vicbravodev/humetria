<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Billing\Contracts\StorageGuard;
use App\Modules\Billing\Exceptions\StorageQuotaExceeded;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * The private disk of a candidate's files: the CV, attachments and the signed offer letter. The name and the client's MIME
 * type prove nothing, so the content decides: a PDF starts with `%PDF-`, a DOCX is a ZIP holding `[Content_Types].xml` and
 * `word/document.xml`. Every byte counts against the company's storage quota. Nothing here is a public URL: files leave only
 * through `stream()`, always as a download, after the caller checked who may see them. It stores; the caller keeps the row.
 */
final readonly class RecruitmentFiles
{
    public const int MAX_BYTES = 10 * 1024 * 1024;

    private const array KINDS = ['cv', 'attachment', 'offer_letter'];

    private const string PDF = 'application/pdf';

    private const string DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public function __construct(private StorageGuard $storage) {}

    /**
     * @param  string  $kind  'cv', 'attachment' or 'offer_letter'.
     *
     * @throws InvalidArgumentException when the kind is none of those.
     * @throws ValidationException on `$field` when it is not a PDF or a DOCX, or it weighs more than 10 MB.
     * @throws StorageQuotaExceeded when the plan's storage cannot hold it.
     * @throws RuntimeException when the disk could not write it.
     */
    public function put(UploadedFile $file, string $tenantId, string $kind, string $field = 'file'): StoredFile
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException("Unknown candidate file kind [{$kind}].");
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => 'El archivo debe pesar como máximo 10 MB.']);
        }

        $mime = $this->typeOf($file) ?? throw ValidationException::withMessages([$field => 'El archivo debe ser un PDF o un documento de Word (.docx).']);
        $contents = $file->getContent();
        $bytes = strlen($contents);
        $path = "recruitment/{$tenantId}/{$kind}/".Str::uuid().($mime === self::PDF ? '.pdf' : '.docx');

        $this->storage->admit($path, $bytes);

        if (! $this->disk()->put($path, $contents)) {
            $this->storage->release($path, $bytes);

            throw new RuntimeException('The file could not be stored.');
        }

        return new StoredFile($path, $bytes, $mime, $file->getClientOriginalName());
    }

    /** Only the last segment of the name is kept: a `/` or `\` in a header filename is refused. */
    public function stream(string $path, string $downloadName): StreamedResponse
    {
        return $this->disk()->download($path, basename(str_replace('\\', '/', $downloadName)));
    }

    public function read(string $path): string
    {
        return $this->disk()->get($path) ?? throw new RuntimeException('The file could not be read.');
    }

    /**
     * Gives back the quota the file took, once the disk really deleted it. A missing path is fine: deleting twice, or after a
     * rollback, must not fail.
     */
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

    private function typeOf(UploadedFile $file): ?string
    {
        $path = $file->getRealPath();

        if ($path === false) {
            return null;
        }

        if (file_get_contents($path, length: 5) === '%PDF-') {
            return self::PDF;
        }

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }

        $docx = $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('word/document.xml') !== false;
        $zip->close();

        return $docx ? self::DOCX : null;
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk(config()->string('filesystems.recruitment_files'));
    }
}
