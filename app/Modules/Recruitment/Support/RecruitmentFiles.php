<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Billing\Contracts\StorageGuard;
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
 * `word/document.xml`; a signed offer letter may also be a photo or a scan (JPEG, PNG). Every byte counts against the company's storage quota. Nothing here is a public URL: files leave only
 * through `stream()`, always as a download, after the caller checked who may see them. It stores; the caller keeps the row.
 */
final readonly class RecruitmentFiles
{
    public const int MAX_BYTES = 10 * 1024 * 1024; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,MultiplicationToDivision

    private const array KINDS = ['cv', 'attachment', 'offer_letter']; // @pest-mutate-ignore: RemoveArrayItem

    private const string PDF = 'application/pdf';

    private const string DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    /** The first bytes of the images a signed letter may be. */
    private const array IMAGES = ['image/jpeg' => "\xFF\xD8\xFF", 'image/png' => "\x89PNG\r\n\x1A\n"]; // @pest-mutate-ignore: RemoveArrayItem

    private const array EXTENSIONS = [self::PDF => '.pdf', self::DOCX => '.docx', 'image/jpeg' => '.jpg', 'image/png' => '.png']; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private StorageGuard $storage) {}

    /**
     * @param  string  $kind  'cv', 'attachment' or 'offer_letter'.
     *
     * @throws InvalidArgumentException when the kind is none of those.
     * @throws ValidationException on `$field` when it is not a PDF or a DOCX (or, for a letter, a JPEG or PNG), or it weighs more than 10 MB.
     * @throws RuntimeException when the plan's storage cannot hold it or the disk could not write it.
     */
    public function put(UploadedFile $file, string $tenantId, string $kind, string $field = 'file'): StoredFile
    {
        if (! in_array($kind, self::KINDS, true)) {
            throw new InvalidArgumentException("Unknown candidate file kind [{$kind}].");
        }

        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages([$field => 'El archivo debe pesar como máximo 10 MB.']);
        }

        $mime = $this->typeOf($file, $kind === 'offer_letter') ?? throw ValidationException::withMessages([$field => $kind === 'offer_letter'
            ? 'La carta debe ser un PDF, un documento de Word (.docx) o una foto JPG o PNG.'
            : 'El archivo debe ser un PDF o un documento de Word (.docx).']);
        $contents = $file->getContent();
        $bytes = strlen($contents);
        $path = "recruitment/{$tenantId}/{$kind}/".Str::uuid().self::EXTENSIONS[$mime];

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

    private function typeOf(UploadedFile $file, bool $images): ?string
    {
        $path = $file->getRealPath();

        if ($path === false) {
            return null;
        }

        $head = file_get_contents($path, length: 8) ?: '';

        if (str_starts_with($head, '%PDF-')) {
            return self::PDF;
        }

        foreach ($images ? self::IMAGES : [] as $mime => $magic) {
            if (str_starts_with($head, $magic)) {
                return $mime;
            }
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
