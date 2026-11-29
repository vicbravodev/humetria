<?php

declare(strict_types=1);

use App\Modules\Billing\Exceptions\StorageQuotaExceeded;
use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Recruitment\Support\RecruitmentFiles;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;

mutates(RecruitmentFiles::class, App\Modules\Recruitment\Jobs\ExtractFileText::class);

// The private store of a candidate's CV, attachments and signed offer letter. The content decides the type, never the name
// or the browser's MIME type, and every byte counts against the company's storage quota.

const RECRUITMENT_DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

beforeEach(function (): void {
    $this->travelTo('2026-11-27 18:00:00');
    Storage::fake(config()->string('filesystems.recruitment_files'));
    $this->tenant = Tenant::factory()->create();
    $this->files = resolve(RecruitmentFiles::class);
});

function recruitmentDisk(): Illuminate\Contracts\Filesystem\Filesystem
{
    return Storage::disk(config()->string('filesystems.recruitment_files'));
}

function recruitmentPdf(string $name = 'cv.pdf', string $padding = ''): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF".$padding);
}

/** @param array<string, string> $entries */
function recruitmentZip(string $name, array $entries): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'zip') ?: throw new RuntimeException('No temporary file for the zip.');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);

    foreach ($entries as $entry => $contents) {
        $zip->addFromString($entry, $contents);
    }

    $zip->close();
    $bytes = file_get_contents($path) ?: throw new RuntimeException('The zip could not be read.');
    unlink($path);

    return UploadedFile::fake()->createWithContent($name, $bytes);
}

function recruitmentDocx(string $name = 'cv.docx'): UploadedFile
{
    return recruitmentZip($name, ['[Content_Types].xml' => '<Types/>', 'word/document.xml' => '<w:document/>']);
}

it('accepts a PDF and a DOCX', function (): void {
    $pdf = $this->files->put(recruitmentPdf('Mi CV.pdf'), $this->tenant->id, 'cv');
    $docx = $this->files->put(recruitmentDocx('Carta.docx'), $this->tenant->id, 'attachment');

    expect($pdf->path)->toStartWith("recruitment/{$this->tenant->id}/cv/")->toEndWith('.pdf')
        ->and($pdf->mime)->toBe('application/pdf')
        ->and($pdf->originalName)->toBe('Mi CV.pdf')
        ->and($pdf->bytes)->toBe(strlen(recruitmentDisk()->get($pdf->path) ?? ''))
        ->and($this->files->read($pdf->path))->toStartWith('%PDF-')
        ->and($docx->path)->toStartWith("recruitment/{$this->tenant->id}/attachment/")->toEndWith('.docx')
        ->and($docx->mime)->toBe(RECRUITMENT_DOCX_MIME)
        ->and($docx->originalName)->toBe('Carta.docx');
    recruitmentDisk()->assertExists([$pdf->path, $docx->path]);
});

it('names the stored file by what it is, not by what the client called it', function (): void {
    $stored = $this->files->put(recruitmentDocx('cv.pdf'), $this->tenant->id, 'offer_letter');

    expect($stored->path)->toStartWith("recruitment/{$this->tenant->id}/offer_letter/")->toEndWith('.docx')
        ->and($stored->mime)->toBe(RECRUITMENT_DOCX_MIME);
});

it('rejects an EXE renamed .pdf', function (): void {
    $exe = UploadedFile::fake()->createWithContent('cv.pdf', "MZ\x90\x00".str_repeat("\x00", 60).'This program cannot be run in DOS mode.');

    expect(fn () => $this->files->put($exe, $this->tenant->id, 'cv', 'resume'))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toBe(['resume' => ['El archivo debe ser un PDF o un documento de Word (.docx).']]));
    expect(recruitmentDisk()->allFiles())->toBe([]);
});

it('rejects a ZIP that is not a DOCX', function (array $entries): void {
    expect(fn () => $this->files->put(recruitmentZip('cv.docx', $entries), $this->tenant->id, 'cv'))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toHaveKey('file'));
    expect(recruitmentDisk()->allFiles())->toBe([]);
})->with([
    'a plain zip' => [['notes.txt' => 'hola']],
    'no word document' => [['[Content_Types].xml' => '<Types/>']],
    'no content types' => [['word/document.xml' => '<w:document/>']],
]);

it('rejects over 10 MB and keeps exactly 10 MB', function (): void {
    $header = strlen(recruitmentPdf()->getContent());
    $limit = 10 * 1024 * 1024;

    expect(fn () => $this->files->put(recruitmentPdf('cv.pdf', str_repeat(' ', $limit - $header + 1)), $this->tenant->id, 'cv'))
        ->toThrow(fn (ValidationException $e) => expect($e->errors())->toBe(['file' => ['El archivo debe pesar como máximo 10 MB.']]));
    expect(recruitmentDisk()->allFiles())->toBe([]);

    expect($this->files->put(recruitmentPdf('cv.pdf', str_repeat(' ', $limit - $header)), $this->tenant->id, 'cv')->bytes)->toBe($limit);
});

it('refuses a kind it does not store', function (): void {
    expect(fn () => $this->files->put(recruitmentPdf(), $this->tenant->id, '../photo'))->toThrow(InvalidArgumentException::class);
});

it('counts against the storage quota and releases on delete', function (): void {
    config(['billing.versions.v2.plans.cumplimiento.quotas.storage_bytes' => 1000]);
    [, $account] = paidCompany();
    $tenant = planFor($account);
    $used = fn (): int => (int) UsageCounter::query()->where('tenant_id', $tenant->id)->where('meter', 'storage_bytes')->sum('used');

    $stored = $this->files->put(recruitmentPdf('cv.pdf', str_repeat(' ', 500)), $tenant->id, 'cv');
    expect($used())->toBe($stored->bytes);

    expect(fn () => $this->files->put(recruitmentPdf('cv.pdf', str_repeat(' ', 500)), $tenant->id, 'cv'))->toThrow(StorageQuotaExceeded::class);
    expect(recruitmentDisk()->allFiles())->toBe([$stored->path]);

    $this->files->delete($stored->path);
    $this->files->delete($stored->path);

    expect($used())->toBe(0);
    recruitmentDisk()->assertMissing($stored->path);
});

it('stream forces download', function (): void {
    $stored = $this->files->put(recruitmentPdf(), $this->tenant->id, 'cv');

    $response = $this->files->stream($stored->path, 'CV de Ana.pdf');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment;')->toContain('CV de Ana.pdf');
});

it('keeps the quota taken when the disk could not delete the file', function (): void {
    config(['billing.versions.v2.plans.cumplimiento.quotas.storage_bytes' => 1000]);
    [, $account] = paidCompany();
    $tenant = planFor($account);
    $stored = $this->files->put(recruitmentPdf(), $tenant->id, 'cv');
    $name = config()->string('filesystems.recruitment_files');
    Storage::set($name, Mockery::mock(Storage::disk($name), function (MockInterface $disk): void {
        $disk->shouldReceive('delete')->andReturnFalse();
    })->makePartial());

    $this->files->delete($stored->path);

    expect((int) UsageCounter::query()->where('tenant_id', $tenant->id)->where('meter', 'storage_bytes')->sum('used'))->toBe($stored->bytes);
});

it('gives the quota back when the disk could not write the file', function (): void {
    config(['billing.versions.v2.plans.cumplimiento.quotas.storage_bytes' => 1000]);
    [, $account] = paidCompany();
    $tenant = planFor($account);
    $name = config()->string('filesystems.recruitment_files');
    Storage::set($name, Mockery::mock(Storage::disk($name), function (MockInterface $disk): void {
        $disk->shouldReceive('put')->andReturnFalse();
    })->makePartial());

    expect(fn () => $this->files->put(recruitmentPdf(), $tenant->id, 'cv'))->toThrow(RuntimeException::class, 'The file could not be stored.')
        ->and((int) UsageCounter::query()->where('tenant_id', $tenant->id)->where('meter', 'storage_bytes')->sum('used'))->toBe(0);
});

it('refuses an upload whose temporary file is gone, as a file of no known type', function (): void {
    $file = recruitmentPdf()->size(1);
    unlink((string) $file->getRealPath());

    expect(fn () => $this->files->put($file, $this->tenant->id, 'cv'))->toThrow(ValidationException::class, 'El archivo debe ser un PDF o un documento de Word (.docx).')
        ->and(recruitmentDisk()->allFiles())->toBe([]);
});

it('downloads under a clean name when the one given carries slashes', function (string $given): void {
    $stored = $this->files->put(recruitmentPdf(), $this->tenant->id, 'cv');

    expect($this->files->stream($stored->path, $given)->headers->get('Content-Disposition'))->toBe('attachment; filename="CV de Ana.pdf"');
})->with(['a slash' => ['../otros/CV de Ana.pdf'], 'a backslash' => ['C:\\Users\\ana\\CV de Ana.pdf']]);

it('reads the text of a file two more times, a minute and five minutes apart, when a try fails', function (): void {
    $job = (new ReflectionClass(App\Modules\Recruitment\Jobs\ExtractFileText::class))->newInstanceWithoutConstructor();

    expect($job->tries)->toBe(3)->and($job->backoff)->toBe([60, 300]);
});
