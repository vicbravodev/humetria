<?php

declare(strict_types=1);

use App\Modules\Onboarding\Support\OnboardingFiles;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

mutates(OnboardingFiles::class, App\Modules\Onboarding\Support\FileProgress::class);

// The private disk of the onboarding documents: a PDF as it came, a photo re-encoded so the camera's metadata (GPS
// included) does not survive, nothing else.

beforeEach(function (): void {
    Storage::fake(config()->string('filesystems.onboarding_files'));
    $this->a = Tenant::factory()->create();
    workIn($this->a);
});

/** A JPEG whose header carries an Exif segment with a location in it. */
function onboardingPhotoWithLocation(): string
{
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();
    $exif = "Exif\0\0GPS 25.6866 -100.3161";

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
}

it('keeps a PDF as it came, under the company, counted', function (): void {
    $stored = resolve(OnboardingFiles::class)->store(UploadedFile::fake()->createWithContent('recibo.pdf', '%PDF-1.7 recibo'), $this->a->id);

    expect($stored['mime'])->toBe('application/pdf')
        ->and($stored['bytes'])->toBe(15)
        ->and($stored['path'])->toStartWith("onboarding/{$this->a->id}/")->toEndWith('.pdf')
        ->and(Storage::disk(config()->string('filesystems.onboarding_files'))->get($stored['path']))->toBe('%PDF-1.7 recibo');
});

it('re-encodes a photo so its location does not survive', function (): void {
    $photo = onboardingPhotoWithLocation();
    expect($photo)->toContain('GPS 25.6866');

    $stored = resolve(OnboardingFiles::class)->store(UploadedFile::fake()->createWithContent('ine.png', $photo), $this->a->id);
    $kept = (string) Storage::disk(config()->string('filesystems.onboarding_files'))->get($stored['path']);

    expect($stored['mime'])->toBe('image/jpeg')
        ->and($stored['path'])->toEndWith('.jpg')
        ->and($kept)->not->toContain('GPS 25.6866')
        ->and(getimagesizefromstring($kept)[0] ?? null)->toBe(8);
});

it('refuses what is not a PDF nor a photo, and what weighs more than 10 MB', function (string $contents): void {
    expect(fn () => resolve(OnboardingFiles::class)->store(UploadedFile::fake()->createWithContent('doc.pdf', $contents), $this->a->id, 'document'))
        ->toThrow(ValidationException::class);

    expect(Storage::disk(config()->string('filesystems.onboarding_files'))->allFiles())->toBe([]);
})->with([
    'text named .pdf' => 'hola, no soy un PDF',
    'too heavy' => fn (): string => '%PDF-1.7'.str_repeat('a', 10 * 1024 * 1024),
]);

it('serves a document as the type it was kept with, and deletes it', function (): void {
    $files = resolve(OnboardingFiles::class);
    $path = $files->keep($this->a->id, '%PDF-1.7 cv', 'application/pdf');

    $response = $files->stream($path, 'carpeta/cv.pdf', 'application/pdf');

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('cv.pdf')->not->toContain('carpeta');

    $files->delete($path);
    $files->delete($path);
    expect(Storage::disk(config()->string('filesystems.onboarding_files'))->exists($path))->toBeFalse();
});

it('takes a file of exactly 10 MB, and refuses one byte more', function (int $bytes, bool $kept): void {
    $store = fn () => resolve(OnboardingFiles::class)->store(UploadedFile::fake()->createWithContent('doc.pdf', str_pad('%PDF-1.7', $bytes, 'a')), $this->a->id, 'document');

    $kept ? expect($store()['bytes'])->toBe($bytes) : expect($store)->toThrow(ValidationException::class, 'El archivo debe pesar como máximo 10 MB.');
})->with(['10 MB' => [10 * 1024 * 1024, true], 'one byte more' => [10 * 1024 * 1024 + 1, false]]);

it('names each kept file with the extension of its type', function (string $mime, string $extension): void {
    expect(resolve(OnboardingFiles::class)->keep($this->a->id, 'contenido', $mime))->toEndWith($extension);
})->with([
    ['application/pdf', '.pdf'],
    ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', '.docx'],
    ['image/jpeg', '.jpg'],
    ['image/png', '.png'],
]);

it('keeps a PNG photo as a PNG', function (): void {
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    $stored = resolve(OnboardingFiles::class)->store(UploadedFile::fake()->createWithContent('ine.png', $png), $this->a->id);

    expect($stored['mime'])->toBe('image/png')->and($stored['path'])->toEndWith('.png');
});

it('gives the bytes back to the plan when the disk could not write the file', function (): void {
    $guard = new class implements App\Modules\Billing\Contracts\StorageGuard
    {
        /** @var list<array{string, int}> */
        public array $released = [];

        public function admit(string $path, int $bytes): void {}

        public function release(string $path, int $bytes): void
        {
            $this->released[] = [$path, $bytes];
        }
    };
    app()->instance(App\Modules\Billing\Contracts\StorageGuard::class, $guard);
    $name = config()->string('filesystems.onboarding_files');
    Storage::set($name, Mockery::mock(Storage::disk($name), fn (Mockery\MockInterface $disk) => $disk->shouldReceive('put')->andReturnFalse())->makePartial());

    expect(fn () => resolve(OnboardingFiles::class)->keep($this->a->id, '%PDF-1.7 cv', 'application/pdf'))->toThrow(RuntimeException::class, 'The file could not be stored.')
        ->and($guard->released)->toHaveCount(1)
        ->and($guard->released[0][1])->toBe(11);
});

it('decodes a photo of 25 million pixels, and refuses one of a single pixel more', function (int $width, int $height, bool $kept): void {
    $image = imagecreate($width, $height);
    imagecolorallocate($image, 0, 0, 0);
    ob_start();
    imagepng($image, null, 9);
    $png = (string) ob_get_clean();
    $store = fn () => resolve(OnboardingFiles::class)->store(UploadedFile::fake()->createWithContent('ine.png', $png), $this->a->id, 'document');

    $kept ? expect($store()['mime'])->toBe('image/png') : expect($store)->toThrow(ValidationException::class, 'El archivo debe ser un PDF o una foto JPG o PNG.');
})->with(['25 000 000' => [5000, 5000, true], '25 000 001' => [4901, 5101, false]]);
