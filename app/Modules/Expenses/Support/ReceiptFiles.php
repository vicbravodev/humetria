<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Billing\Contracts\StorageGuard;
use App\Modules\Expenses\Exceptions\RequestRefused;
use finfo;
use GdImage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The private disk of the receipts of Gastos, at `receipts/{company}/{uuid}.ext`. Nothing here is ever a public URL: files
 * leave only through `stream()`, after the caller checked who may see them. The extension and the client's MIME type
 * prove nothing, so the content decides: a PDF is kept as it came; a photo must be a real JPEG or PNG that GD can open and
 * is re-encoded, so whatever the camera wrote (GPS included) does not survive.
 */
final readonly class ReceiptFiles
{
    /** Pixels GD may be asked to decode: a small file can unpack to gigabytes. */
    private const int MAX_PIXELS = 25_000_000; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** The type each kept file leaves with: an XML as bytes to save, never as XML a browser would show. */
    private const array TYPES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'xml' => 'application/octet-stream']; // @pest-mutate-ignore: RemoveArrayItem

    /**
     * What a receipt shown inside the panel's review carries instead of the app's DENY: only its own origin may frame it
     * (the review's preview of a PDF), and nothing in it runs (SecurityHeaders keeps a header a response already has).
     */
    private const array FRAMED = ['X-Frame-Options' => 'SAMEORIGIN', 'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'"]; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private StorageGuard $storage) {}

    /**
     * The bytes of an upload: one the server can no longer read (gone, or not a file) is a receipt it cannot take.
     *
     * @throws RequestRefused receipt_unreadable
     */
    public static function bytesOf(string $file): string
    {
        $bytes = is_file($file) ? @file_get_contents($file) : false;

        return $bytes === false ? throw new RequestRefused('receipt_unreadable') : $bytes;
    }

    /** @throws RequestRefused receipt_unreadable or receipt_too_large */
    public function keepPdf(string $file, string $tenantId): string
    {
        $bytes = self::bytesOf($file);

        if ((new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== 'application/pdf') {
            throw new RequestRefused('receipt_unreadable');
        }

        return $this->keep($bytes, $tenantId, 'pdf', config()->integer('expenses.max_document_kb'));
    }

    /**
     * The bytes of the XML of a CFDI, as it came: the same the caller already checked with CfdiReader (finfo calls an XML
     * without its declaration text/plain, so its type would refuse a good invoice).
     *
     * @throws RequestRefused invoice_too_large, said of the invoice and never of a photo or a PDF
     */
    public function keepXml(string $bytes, string $tenantId): string
    {
        try {
            return $this->keep($bytes, $tenantId, 'xml', config()->integer('expenses.max_xml_kb'));
        } catch (RequestRefused $refused) {
            throw $refused->reason === 'receipt_too_large' ? new RequestRefused('invoice_too_large') : $refused;
        }
    }

    /** @throws RequestRefused receipt_unreadable or receipt_too_large */
    public function keepPhoto(string $file, string $tenantId): string
    {
        $bytes = self::bytesOf($file);
        $info = @getimagesizefromstring($bytes);
        $type = $info === false ? null : $info[2];

        if ($info === false || ! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new RequestRefused('receipt_unreadable');
        }

        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            throw new RequestRefused('receipt_unreadable');
        }

        $png = $type === IMAGETYPE_PNG;
        ob_start();
        $png ? imagepng($image) : imagejpeg($image, null, 90);
        $encoded = ob_get_clean();

        if ($encoded === false) {
            throw new RequestRefused('receipt_unreadable');
        }

        return $this->keep($encoded, $tenantId, $png ? 'png' : 'jpg', config()->integer('expenses.max_photo_kb'));
    }

    /** @throws RuntimeException when the plan's storage cannot hold a new file this size. */
    public function put(string $path, string $contents): void
    {
        $this->storage->admit($path, strlen($contents));

        if (! $this->disk()->put($path, $contents)) {
            $this->storage->release($path, strlen($contents));

            throw new RuntimeException('The file could not be stored.');
        }
    }

    /** @throws RuntimeException when the file is not on the disk. */
    public function read(string $path): string
    {
        return $this->disk()->get($path) ?? throw new RuntimeException('The file is missing.');
    }

    /**
     * A receipt as a file to keep, `{name}.{extension}`: never sniffed into another type and never kept by a browser or a
     * proxy. Its type is the one of the extension the server gave it when it kept it; a file gone from the disk is a 404.
     * `$inline` shows a PDF or a photo inside the review of the panel (a frame or an image of its own origin only, with a
     * policy that runs nothing); an XML is always a file to keep, since a browser would render it.
     */
    public function stream(string $path, string $name, bool $inline = false): StreamedResponse
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        abort_unless(isset(self::TYPES[$extension]) && $this->disk()->exists($path), 404);
        $inline = $inline && $extension !== 'xml';

        return $this->disk()->response($path, null, [
            'Content-Type' => self::TYPES[$extension],
            'Content-Disposition' => ($inline ? 'inline' : 'attachment')."; filename=\"{$name}.{$extension}\"",
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            ...($inline ? self::FRAMED : []),
        ]);
    }

    /** Missing paths are fine: deleting twice, or after a rollback (which already gave the quota back), must not fail. */
    public function delete(string ...$paths): void
    {
        $this->disk()->delete($paths);
    }

    /** Deletes files stored outside a transaction and gives back the quota `put()` took for them. */
    public function discard(string ...$paths): void
    {
        foreach ($paths as $path) {
            if ($this->disk()->exists($path)) {
                $this->storage->release($path, $this->disk()->size($path));
            }
        }

        $this->delete(...$paths);
    }

    private function keep(string $bytes, string $tenantId, string $extension, int $maxKb): string
    {
        if (strlen($bytes) > $maxKb * 1024) {
            throw new RequestRefused('receipt_too_large');
        }

        $path = "receipts/{$tenantId}/".Str::uuid().".{$extension}";
        $this->put($path, $bytes);

        return $path;
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk(config()->string('filesystems.expense_files'));
    }
}
