<?php

declare(strict_types=1);

use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Recruitment\Actions\AddCareersPhoto;
use App\Modules\Recruitment\Actions\RemoveCareersLocation;
use App\Modules\Recruitment\Actions\RemoveCareersPhoto;
use App\Modules\Recruitment\Actions\SaveCareersLocation;
use App\Modules\Recruitment\Actions\SaveCareersPage;
use App\Modules\Recruitment\Models\CareersLocation;
use App\Modules\Recruitment\Models\CareersPage;
use App\Modules\Recruitment\Models\CareersPagePhoto;
use App\Modules\Recruitment\Support\CareersImages;
use App\Modules\Recruitment\Support\RecruitmentDefaults;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

mutates(CareersImages::class, SaveCareersPage::class, AddCareersPhoto::class, RemoveCareersPhoto::class, SaveCareersLocation::class, RemoveCareersLocation::class, CareersPage::class);

// The company's content of its public careers page: what it offers, its people and places, and its photos. HR writes it in
// Ajustes › Página de empleos; the public page (Task 12) hides each section while it is empty.

beforeEach(function (): void {
    Storage::fake(config()->string('filesystems.careers_images'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
});

function careersDisk(): Filesystem
{
    return Storage::disk(config()->string('filesystems.careers_images'));
}

/** A JPEG of `$width` × 20 pixels whose EXIF segment carries `$marker`, as a phone camera would write its metadata. */
function careersJpeg(string $marker = 'CAMARA-GPS-25.6866N', int $width = 40): UploadedFile
{
    $image = imagecreatetruecolor($width, 20);
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();
    $exif = "Exif\0\0".$marker;
    $withExif = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

    return UploadedFile::fake()->createWithContent('equipo.jpg', $withExif);
}

function careersContent(object $test, array $data): Illuminate\Testing\TestResponse
{
    return $test->put(route('tenant.recruitment.settings.careers.update', $test->a), $data);
}

function careersPageOf(Tenant $tenant): CareersPage
{
    workIn($tenant);

    return CareersPage::query()->sole();
}

it('an image is re-encoded to webp without exif', function (): void {
    $upload = careersJpeg(width: 2400);
    expect($upload->getContent())->toContain('CAMARA-GPS-25.6866N');

    $this->post(route('tenant.recruitment.settings.careers.cover.store', $this->a), ['cover' => $upload])->assertSessionHasNoErrors();

    $path = careersPageOf($this->a)->cover_path;
    $stored = (string) careersDisk()->get((string) $path);
    expect($path)->toStartWith("cover/{$this->a->id}/")->toEndWith('.webp')
        ->and(substr($stored, 0, 4))->toBe('RIFF')
        ->and(substr($stored, 8, 4))->toBe('WEBP')
        ->and($stored)->not->toContain('CAMARA-GPS')
        ->and(getimagesizefromstring($stored)[0])->toBe(2000);
});

it('keeps a narrow image at its own width and accepts png and webp', function (): void {
    $png = imagecreatetruecolor(30, 10);
    ob_start();
    imagepng($png);
    $pngBytes = (string) ob_get_clean();
    ob_start();
    imagewebp($png);
    $webpBytes = (string) ob_get_clean();

    $images = resolve(CareersImages::class);
    $fromPng = $images->put(UploadedFile::fake()->createWithContent('a.png', $pngBytes), $this->a->id, 'team');
    $fromWebp = $images->put(UploadedFile::fake()->createWithContent('a.webp', $webpBytes), $this->a->id, 'location');

    expect(getimagesizefromstring((string) careersDisk()->get($fromPng))[0])->toBe(30)
        ->and($fromPng)->toStartWith("team/{$this->a->id}/")
        ->and($fromWebp)->toStartWith("location/{$this->a->id}/")
        ->and($images->url($fromPng))->toBe(careersDisk()->url($fromPng));
});

/**
 * A JPEG of 40 × 20 pixels, black with its top-left quarter white, whose EXIF says how it must be turned to be seen upright,
 * as a phone writes a portrait photo.
 */
function careersOrientedJpeg(int $orientation): UploadedFile
{
    $image = imagecreatetruecolor(40, 20);
    imagefilledrectangle($image, 0, 0, 19, 9, (int) imagecolorallocate($image, 255, 255, 255));
    ob_start();
    imagejpeg($image, null, 100);
    $jpeg = (string) ob_get_clean();
    $segment = "Exif\0\0II*\0".pack('V', 8).pack('v', 1).pack('vvVv', 0x0112, 3, 1, $orientation).pack('v', 0).pack('V', 0);

    return UploadedFile::fake()->createWithContent('retrato.jpg', substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($segment) + 2).$segment.substr($jpeg, 2));
}

/** The size of a stored image and which of its quarters is the white one: tl, tr, bl or br. */
function careersWhiteQuarter(string $path): array
{
    $image = imagecreatefromstring((string) careersDisk()->get($path));
    expect($image)->toBeInstanceOf(GdImage::class);
    $width = imagesx($image);
    $height = imagesy($image);
    $white = [];

    foreach (['tl' => [0.25, 0.25], 'tr' => [0.75, 0.25], 'bl' => [0.25, 0.75], 'br' => [0.75, 0.75]] as $quarter => [$x, $y]) {
        if (((imagecolorat($image, (int) ($width * $x), (int) ($height * $y)) >> 16) & 0xFF) > 128) {
            $white[] = $quarter;
        }
    }

    return [$width, $height, implode(',', $white)];
}

it('turns a phone photo upright by its EXIF before dropping it', function (int $orientation, array $expected): void {
    $path = resolve(CareersImages::class)->put(careersOrientedJpeg($orientation), $this->a->id, 'team');

    expect(careersWhiteQuarter($path))->toBe($expected);
})->with([
    'upright' => [1, [40, 20, 'tl']],
    'upside down' => [3, [40, 20, 'br']],
    'portrait, turned right' => [6, [20, 40, 'tr']],
    'portrait, turned left' => [8, [20, 40, 'bl']],
]);

it('takes a palette png, as a screenshot or an export often is', function (): void {
    $image = imagecreate(30, 10);
    imagecolorallocate($image, 0, 128, 0);
    ob_start();
    imagepng($image);
    $png = UploadedFile::fake()->createWithContent('logo-equipo.png', (string) ob_get_clean());

    $this->post(route('tenant.recruitment.settings.careers.photos.store', $this->a), ['photo' => $png, 'caption' => 'El equipo'])->assertSessionHasNoErrors();

    workIn($this->a);
    $stored = (string) careersDisk()->get(CareersPagePhoto::query()->sole()->path);
    expect(substr($stored, 8, 4))->toBe('WEBP')
        ->and(getimagesizefromstring($stored)[0] ?? null)->toBe(30);
});

it('refuses an image WebP cannot hold, without storing it nor taking quota', function (): void {
    config(['billing.versions.v2.plans.cumplimiento.quotas.storage_bytes' => 10 * 1024 * 1024]);
    [, $account] = paidCompany();
    $tenant = planFor($account);
    $this->actingAs(memberOf($tenant, TenantRole::Owner));
    // Narrow enough to keep its width, taller than the 16 383 px WebP allows.
    $image = imagecreatetruecolor(10, 17000);
    ob_start();
    imagepng($image);
    $tall = UploadedFile::fake()->createWithContent('larga.png', (string) ob_get_clean());

    $this->post(route('tenant.recruitment.settings.careers.photos.store', $tenant), ['photo' => $tall, 'caption' => 'Larga'])
        ->assertSessionHasErrors(['photo' => 'No pudimos procesar la imagen. Prueba con otra foto.']);

    expect(careersDisk()->allFiles())->toBe([])
        ->and((int) UsageCounter::query()->where('tenant_id', $tenant->id)->where('meter', 'storage_bytes')->sum('used'))->toBe(0);
});

it('refuses an unknown kind of image', function (): void {
    expect(fn () => resolve(CareersImages::class)->put(careersJpeg(), $this->a->id, '../logos'))->toThrow(InvalidArgumentException::class);
});

it('gives the quota back when the disk could not write the image', function (): void {
    config(['billing.versions.v2.plans.cumplimiento.quotas.storage_bytes' => 10 * 1024 * 1024]);
    [, $account] = paidCompany();
    $tenant = planFor($account);
    $name = config()->string('filesystems.careers_images');
    Storage::set($name, Mockery::mock(Storage::disk($name), function (MockInterface $disk): void {
        $disk->shouldReceive('put')->andReturnFalse();
    })->makePartial());

    expect(fn () => resolve(CareersImages::class)->put(careersJpeg(), $tenant->id, 'team'))->toThrow(RuntimeException::class, 'The image could not be stored.')
        ->and((int) UsageCounter::query()->where('tenant_id', $tenant->id)->where('meter', 'storage_bytes')->sum('used'))->toBe(0);
});

it('keeps the old cover and drops the new file when the page could not be saved', function (): void {
    $this->post(route('tenant.recruitment.settings.careers.cover.store', $this->a), ['cover' => careersJpeg()]);
    $old = careersPageOf($this->a)->cover_path;
    CareersPage::updating(fn () => throw new RuntimeException('down'));

    expect(fn () => resolve(SaveCareersPage::class)->cover(careersJpeg()))->toThrow(RuntimeException::class, 'down')
        ->and(careersPageOf($this->a)->cover_path)->toBe($old)
        ->and(careersDisk()->allFiles())->toBe([$old]);
});

it('keeps the old photo of a center and drops the new file when the center could not be saved', function (): void {
    $plant = WorkCenter::factory()->for($this->a)->create();
    $this->post(route('tenant.recruitment.settings.careers.locations.store', $this->a), ['work_center_id' => $plant->id, 'public_address' => 'Calle 1', 'photo' => careersJpeg()]);
    $old = careersDisk()->allFiles();
    workIn($this->a);
    CareersLocation::saving(fn () => throw new RuntimeException('down'));

    expect(fn () => resolve(SaveCareersLocation::class)->handle($plant->id, 'Calle 2', null, careersJpeg()))->toThrow(RuntimeException::class, 'down')
        ->and(CareersLocation::query()->sole()->public_address)->toBe('Calle 1')
        ->and(careersDisk()->allFiles())->toBe($old);
});

it('drops the new team photo file when the photo could not be saved', function (): void {
    workIn($this->a);
    CareersPagePhoto::creating(fn () => throw new RuntimeException('down'));

    expect(fn () => resolve(AddCareersPhoto::class)->handle(careersJpeg(), 'La planta'))->toThrow(RuntimeException::class, 'down')
        ->and(careersDisk()->allFiles())->toBe([]);
});

it('a pdf renamed to jpg is refused', function (): void {
    $pdf = UploadedFile::fake()->createWithContent('portada.jpg', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF");

    $this->post(route('tenant.recruitment.settings.careers.cover.store', $this->a), ['cover' => $pdf])
        ->assertSessionHasErrors(['cover' => 'La imagen debe ser JPG, PNG o WebP.']);

    expect(careersDisk()->allFiles())->toBe([])
        ->and(careersPageOf($this->a)->cover_path)->toBeNull();
});

it('refuses an image heavier than 5 MB', function (): void {
    $heavy = UploadedFile::fake()->create('portada.jpg', 5 * 1024 + 1, 'image/jpeg');

    $this->post(route('tenant.recruitment.settings.careers.cover.store', $this->a), ['cover' => $heavy])
        ->assertSessionHasErrors(['cover' => 'La imagen debe pesar como máximo 5 MB.']);
});

it('replacing the cover deletes the old file', function (): void {
    $this->post(route('tenant.recruitment.settings.careers.cover.store', $this->a), ['cover' => careersJpeg()]);
    $old = careersPageOf($this->a)->cover_path;

    $this->post(route('tenant.recruitment.settings.careers.cover.store', $this->a), ['cover' => careersJpeg()]);
    $new = careersPageOf($this->a)->cover_path;

    expect($new)->not->toBe($old)
        ->and(careersDisk()->allFiles())->toBe([$new]);

    $this->delete(route('tenant.recruitment.settings.careers.cover.destroy', $this->a))->assertRedirect();

    expect(careersPageOf($this->a)->cover_path)->toBeNull()
        ->and(careersDisk()->allFiles())->toBe([]);
});

it('more than 6 team photos is refused', function (): void {
    foreach (range(1, 6) as $n) {
        $this->post(route('tenant.recruitment.settings.careers.photos.store', $this->a), ['photo' => careersJpeg(), 'caption' => "Equipo {$n}"])->assertSessionHasNoErrors();
    }

    $this->post(route('tenant.recruitment.settings.careers.photos.store', $this->a), ['photo' => careersJpeg(), 'caption' => 'Una más'])
        ->assertSessionHasErrors(['photo' => 'Ya tienes 6 fotos del equipo. Quita una para subir otra.']);

    workIn($this->a);
    expect(CareersPagePhoto::query()->orderBy('position')->pluck('caption')->all())->toBe(['Equipo 1', 'Equipo 2', 'Equipo 3', 'Equipo 4', 'Equipo 5', 'Equipo 6'])
        ->and(careersDisk()->allFiles())->toHaveCount(6);
});

it('asks for the caption of a team photo, 120 characters at most', function (): void {
    $this->post(route('tenant.recruitment.settings.careers.photos.store', $this->a), ['photo' => careersJpeg(), 'caption' => str_repeat('a', 121)])
        ->assertSessionHasErrors('caption');
    $this->post(route('tenant.recruitment.settings.careers.photos.store', $this->a), ['photo' => careersJpeg(), 'caption' => ''])
        ->assertSessionHasErrors('caption');

    expect(careersDisk()->allFiles())->toBe([]);
});

it('removing a photo deletes the file and releases storage', function (): void {
    config(['billing.versions.v2.plans.cumplimiento.quotas.storage_bytes' => 10 * 1024 * 1024]);
    [, $account] = paidCompany();
    $tenant = planFor($account);
    $this->a = $tenant;
    $this->actingAs(memberOf($tenant, TenantRole::Owner));
    $used = fn (): int => (int) UsageCounter::query()->where('tenant_id', $tenant->id)->where('meter', 'storage_bytes')->sum('used');

    $this->post(route('tenant.recruitment.settings.careers.photos.store', $tenant), ['photo' => careersJpeg(), 'caption' => 'La planta'])->assertSessionHasNoErrors();
    workIn($tenant);
    $photo = CareersPagePhoto::query()->sole();
    expect($used())->toBe(careersDisk()->size($photo->path))->toBeGreaterThan(0);

    $this->delete(route('tenant.recruitment.settings.careers.photos.destroy', [$tenant, $photo->id]))->assertRedirect();

    workIn($tenant);
    expect(CareersPagePhoto::query()->exists())->toBeFalse()
        ->and(careersDisk()->allFiles())->toBe([])
        ->and($used())->toBe(0);
});

it('saves the proposal, facts, values, benefits and steps whole, each on its own', function (): void {
    careersContent($this, ['headline' => 'Acero para Nuevo León', 'pitch' => 'Somos 420 personas.'])->assertSessionHasNoErrors();
    careersContent($this, ['facts' => [['value' => '420', 'label' => 'personas trabajan aquí']]])->assertSessionHasNoErrors();
    careersContent($this, ['values' => [['icon' => 'shield', 'title' => 'La seguridad va primero', 'text' => 'Cada turno empieza con su plática.']]])->assertSessionHasNoErrors();
    careersContent($this, ['benefits' => ['Aguinaldo de 30 días', 'Vales de despensa']])->assertSessionHasNoErrors();
    careersContent($this, ['steps' => [['title' => 'Se postula', 'text' => '', 'time' => 'Unos 5 minutos']]])->assertSessionHasNoErrors();

    $page = careersPageOf($this->a);
    // jsonb keeps the keys of an object in its own order.
    expect([$page->headline, $page->pitch])->toBe(['Acero para Nuevo León', 'Somos 420 personas.'])
        ->and($page->facts)->toEqual([['value' => '420', 'label' => 'personas trabajan aquí']])
        ->and($page->values)->toEqual([['icon' => 'shield', 'title' => 'La seguridad va primero', 'text' => 'Cada turno empieza con su plática.']])
        ->and($page->benefits)->toBe(['Aguinaldo de 30 días', 'Vales de despensa'])
        ->and($page->steps)->toEqual([['title' => 'Se postula', 'text' => null, 'time' => 'Unos 5 minutos']]);

    // A part of the proposal sent alone leaves the other as it was.
    careersContent($this, ['pitch' => 'Somos 430 personas.'])->assertSessionHasNoErrors();
    expect(careersPageOf($this->a)->only(['headline', 'pitch']))->toBe(['headline' => 'Acero para Nuevo León', 'pitch' => 'Somos 430 personas.']);

    // Quitar the last value sends the list without it.
    careersContent($this, ['values' => []])->assertSessionHasNoErrors();
    expect(careersPageOf($this->a)->values)->toBe([]);
});

it('keeps the items in their places when the edited one is sent last', function (): void {
    // A sheet sends the other items as hidden fields first and the one it edits after them.
    careersContent($this, ['benefits' => [0 => 'Vales', 2 => 'Comedor', 1 => 'Aguinaldo']])->assertSessionHasNoErrors();

    expect(careersPageOf($this->a)->benefits)->toBe(['Vales', 'Aguinaldo', 'Comedor']);
});

it('starts with the four steps of the approved design', function (): void {
    $this->get(route('tenant.recruitment.settings.show', [$this->a, 'tab' => 'careers']))->assertOk();

    expect(careersPageOf($this->a)->steps)->toEqual(RecruitmentDefaults::CAREERS_STEPS)
        ->and(array_column(RecruitmentDefaults::CAREERS_STEPS, 'title'))->toBe(['Se postula', 'Revisamos su postulación', 'Entrevista', 'Oferta e ingreso']);
});

it('refuses what passes the limits of each section', function (array $data, string $error): void {
    careersContent($this, $data)->assertSessionHasErrors($error);
})->with([
    'headline of 91' => [['headline' => str_repeat('a', 91)], 'headline'],
    'pitch of 601' => [['pitch' => str_repeat('a', 601)], 'pitch'],
    'four facts' => [['facts' => array_fill(0, 4, ['value' => '1', 'label' => 'x'])], 'facts'],
    'five values' => [['values' => array_fill(0, 5, ['icon' => 'shield', 'title' => 'x', 'text' => 'y'])], 'values'],
    'an icon off the list' => [['values' => [['icon' => 'rocket', 'title' => 'x', 'text' => 'y']]], 'values.0.icon'],
    'thirteen benefits' => [['benefits' => array_fill(0, 13, 'x')], 'benefits'],
    'seven steps' => [['steps' => array_fill(0, 7, ['title' => 'x', 'time' => 'y'])], 'steps'],
    'no step' => [['steps' => []], 'steps'],
    'four testimonials' => [['testimonials' => array_fill(0, 4, ['text' => 'x', 'name' => 'y', 'role' => 'z'])], 'testimonials'],
]);

it('accepts the exact limits', function (): void {
    careersContent($this, [
        'headline' => str_repeat('a', 90),
        'pitch' => str_repeat('a', 600),
        'facts' => array_fill(0, 3, ['value' => '1', 'label' => 'x']),
        'values' => array_fill(0, 4, ['icon' => 'growth', 'title' => 'x', 'text' => 'y']),
        'benefits' => array_fill(0, 12, 'x'),
        'steps' => array_fill(0, 6, ['title' => 'x', 'time' => 'y']),
        'testimonials' => array_fill(0, 3, ['text' => 'x', 'name' => 'y', 'role' => 'z']),
    ])->assertSessionHasNoErrors();
});

it('a testimonial without consent is saved but not published', function (): void {
    $this->travelTo('2026-11-28 18:00:00');
    careersContent($this, ['testimonials' => [
        ['text' => 'Entré como ayudante general.', 'name' => 'Martha Elena Rodríguez', 'role' => 'Coordinadora', 'tenure' => '9 años', 'consent' => '1'],
        ['text' => 'Aquí crecí.', 'name' => 'Pedro Salas', 'role' => 'Operador', 'tenure' => '', 'consent' => '0'],
    ]])->assertSessionHasNoErrors();

    $page = careersPageOf($this->a);
    expect($page->testimonials)->toHaveCount(2)
        ->and($page->testimonials[1]['consent_at'])->toBeNull()
        ->and(array_column($page->publishedTestimonials(), 'name'))->toBe(['Martha Elena Rodríguez'])
        ->and($page->publishedTestimonials()[0]['consent_at'])->toBe('2026-11-28T18:00:00+00:00');
});

it('keeps the date of consent while the words stay, and asks again when they change', function (): void {
    $this->travelTo('2026-11-28 18:00:00');
    careersContent($this, ['testimonials' => [['text' => 'Entré como ayudante.', 'name' => 'Martha', 'role' => 'Coordinadora', 'consent' => '1']]]);
    $first = careersPageOf($this->a)->testimonials[0];

    $this->travelTo('2026-12-02 10:00:00');
    careersContent($this, ['testimonials' => [['id' => $first['id'], 'text' => 'Entré como ayudante.', 'name' => 'Martha', 'role' => 'Coordinadora de turno', 'consent' => '1']]]);
    $kept = careersPageOf($this->a)->testimonials[0];

    careersContent($this, ['testimonials' => [['id' => $first['id'], 'text' => 'Entré como ayudante general.', 'name' => 'Martha', 'role' => 'Coordinadora de turno', 'consent' => '1']]]);
    $changed = careersPageOf($this->a)->testimonials[0];

    expect($kept['id'])->toBe($first['id'])
        ->and($kept['consent_at'])->toBe('2026-11-28T18:00:00+00:00')
        ->and($changed['consent_at'])->toBe('2026-12-02T10:00:00+00:00');

    // A date the browser sends is never the date of consent.
    careersContent($this, ['testimonials' => [['text' => 'x', 'name' => 'y', 'role' => 'z', 'consent' => '0', 'consent_at' => '2020-01-01T00:00:00+00:00']]]);
    expect(careersPageOf($this->a)->publishedTestimonials())->toBe([]);
});

it('says how many of the seven sections have content', function (): void {
    $sections = fn (): int => $this->get(route('tenant.recruitment.settings.show', [$this->a, 'tab' => 'careers']))->inertiaProps('careers.sections');
    expect($sections())->toBe(0);

    careersContent($this, ['headline' => 'Acero', 'facts' => [['value' => '420', 'label' => 'personas']], 'benefits' => ['Vales']]);
    expect($sections())->toBe(3);

    // A testimonial without consent is not content: the public page does not show it.
    careersContent($this, ['testimonials' => [['text' => 'x', 'name' => 'y', 'role' => 'z', 'consent' => '0']], 'values' => [['icon' => 'care', 'title' => 'x', 'text' => 'y']]]);
    $this->post(route('tenant.recruitment.settings.careers.cover.store', $this->a), ['cover' => careersJpeg()]);
    $this->post(route('tenant.recruitment.settings.careers.photos.store', $this->a), ['photo' => careersJpeg(), 'caption' => 'La planta']);
    expect($sections())->toBe(6);

    careersContent($this, ['testimonials' => [['text' => 'x', 'name' => 'y', 'role' => 'z', 'consent' => '1']]]);
    expect($sections())->toBe(7);
});

it('sends the content, the photos and the locations with their public addresses', function (): void {
    $plant = WorkCenter::factory()->for($this->a)->create(['name' => 'Planta Apodaca']);
    $this->post(route('tenant.recruitment.settings.careers.photos.store', $this->a), ['photo' => careersJpeg(), 'caption' => 'La planta']);
    $this->post(route('tenant.recruitment.settings.careers.locations.store', $this->a), [
        'work_center_id' => $plant->id, 'public_address' => 'Av. Industria 100, Apodaca, N.L.', 'how_to_get_there' => 'Ruta 220 hasta la puerta 2.', 'photo' => careersJpeg(),
    ])->assertSessionHasNoErrors();

    $this->get(route('tenant.recruitment.settings.show', [$this->a, 'tab' => 'careers']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'careers')
            ->where('careers.steps.0.title', 'Se postula')
            ->where('careersPhotos.0.caption', 'La planta')
            ->where('careersPhotos.0.url', fn (string $url): bool => str_contains($url, "team/{$this->a->id}/"))
            ->where('careersLocations.data.0.center', ['value' => $plant->id, 'label' => 'Planta Apodaca'])
            ->where('careersLocations.data.0.publicAddress', 'Av. Industria 100, Apodaca, N.L.')
            ->where('careersLocations.data.0.photoUrl', fn (string $url): bool => str_contains($url, "location/{$this->a->id}/"))
            ->etc());
});

it('saves one location per work center, its photo replaced or removed', function (): void {
    $plant = WorkCenter::factory()->for($this->a)->create();
    $store = fn (array $data) => $this->post(route('tenant.recruitment.settings.careers.locations.store', $this->a), ['work_center_id' => $plant->id, 'public_address' => 'Av. Industria 100', ...$data]);

    $store(['photo' => careersJpeg()])->assertSessionHasNoErrors();
    $first = careersDisk()->allFiles();
    $store(['public_address' => 'Av. Industria 102', 'photo' => careersJpeg()])->assertSessionHasNoErrors();
    $second = careersDisk()->allFiles();
    $store(['public_address' => 'Av. Industria 102', 'how_to_get_there' => 'Ruta 220.'])->assertSessionHasNoErrors();

    workIn($this->a);
    $location = CareersLocation::query()->sole();
    expect($location->public_address)->toBe('Av. Industria 102')
        ->and($location->how_to_get_there)->toBe('Ruta 220.')
        ->and($second)->toHaveCount(1)->not->toBe($first)
        ->and($location->photo_path)->toBe($second[0]);

    $store(['public_address' => 'Av. Industria 102', 'remove_photo' => '1'])->assertSessionHasNoErrors();
    expect(CareersLocation::query()->sole()->photo_path)->toBeNull()
        ->and(careersDisk()->allFiles())->toBe([]);

    $this->delete(route('tenant.recruitment.settings.careers.locations.destroy', [$this->a, $location->id]))->assertRedirect();
    expect(CareersLocation::query()->exists())->toBeFalse();
});

it('refuses an archived center or one of another company as a location', function (): void {
    $archived = WorkCenter::factory()->for($this->a)->create(['archived_at' => now()]);
    $foreign = WorkCenter::factory()->for(Tenant::factory()->create())->create();

    foreach ([$archived, $foreign] as $center) {
        $this->post(route('tenant.recruitment.settings.careers.locations.store', $this->a), ['work_center_id' => $center->id, 'public_address' => 'Calle 1'])
            ->assertSessionHasErrors(['work_center_id' => 'Elige un centro de trabajo activo.']);
    }

    workIn($this->a);
    expect(CareersLocation::query()->exists())->toBeFalse();
});

it('B cannot change A\'s careers page (404)', function (): void {
    $this->post(route('tenant.recruitment.settings.careers.photos.store', $this->a), ['photo' => careersJpeg(), 'caption' => 'La planta']);
    $plant = WorkCenter::factory()->for($this->a)->create();
    $this->post(route('tenant.recruitment.settings.careers.locations.store', $this->a), ['work_center_id' => $plant->id, 'public_address' => 'Calle 1']);
    workIn($this->a);
    $photo = CareersPagePhoto::query()->sole();
    $location = CareersLocation::query()->sole();

    $b = Tenant::factory()->create(['slug' => 'beta']);
    $this->actingAs(memberOf($b, TenantRole::Owner));

    $this->put(route('tenant.recruitment.settings.careers.update', $this->a), ['headline' => 'Hackeado'])->assertNotFound();
    $this->post(route('tenant.recruitment.settings.careers.cover.store', $this->a), ['cover' => careersJpeg()])->assertNotFound();
    $this->delete(route('tenant.recruitment.settings.careers.photos.destroy', [$b, $photo->id]))->assertNotFound();
    $this->delete(route('tenant.recruitment.settings.careers.locations.destroy', [$b, $location->id]))->assertNotFound();

    workIn($this->a);
    expect(CareersPage::query()->sole()->headline)->toBeNull()
        ->and(CareersPagePhoto::query()->count())->toBe(1)
        ->and(CareersLocation::query()->count())->toBe(1)
        ->and(careersDisk()->exists($photo->path))->toBeTrue();
    workIn($b);
    expect(CareersPagePhoto::query()->exists())->toBeFalse();
});

it('viewer gets 403 before validation', function (string $method, string $route, array $parameters): void {
    $this->actingAs(memberOf($this->a, TenantRole::Viewer))
        ->from('/')
        ->{$method}(route($route, [$this->a, ...$parameters]), [])
        ->assertForbidden()
        ->assertSessionHasNoErrors();
})->with([
    'the content' => ['put', 'tenant.recruitment.settings.careers.update', []],
    'the cover' => ['post', 'tenant.recruitment.settings.careers.cover.store', []],
    'remove the cover' => ['delete', 'tenant.recruitment.settings.careers.cover.destroy', []],
    'a team photo' => ['post', 'tenant.recruitment.settings.careers.photos.store', []],
    'remove a team photo' => ['delete', 'tenant.recruitment.settings.careers.photos.destroy', ['photo' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
    'a location' => ['post', 'tenant.recruitment.settings.careers.locations.store', []],
    'remove a location' => ['delete', 'tenant.recruitment.settings.careers.locations.destroy', ['location' => '9f6c1c55-7d3e-4f43-9c1e-6f3c2a4a1b2c']],
]);

it('writes recruitment.careers_page_updated', function (): void {
    $lines = [];
    Log::listen(function (MessageLogged $logged) use (&$lines): void {
        $lines[] = [$logged->message, $logged->context];
    });
    $plant = WorkCenter::factory()->for($this->a)->create();

    careersContent($this, ['headline' => 'Acero', 'pitch' => 'Somos', 'testimonials' => [['text' => 'Palabras de Martha', 'name' => 'Martha Elena Rodríguez', 'role' => 'Coordinadora', 'consent' => '1']]]);
    $this->post(route('tenant.recruitment.settings.careers.cover.store', $this->a), ['cover' => careersJpeg()]);
    $this->delete(route('tenant.recruitment.settings.careers.cover.destroy', $this->a));
    $this->post(route('tenant.recruitment.settings.careers.photos.store', $this->a), ['photo' => careersJpeg(), 'caption' => 'Pie con Martha']);
    workIn($this->a);
    $this->delete(route('tenant.recruitment.settings.careers.photos.destroy', [$this->a, CareersPagePhoto::query()->sole()->id]));
    $this->post(route('tenant.recruitment.settings.careers.locations.store', $this->a), ['work_center_id' => $plant->id, 'public_address' => 'Calle de Martha 1']);
    $this->delete(route('tenant.recruitment.settings.careers.locations.destroy', [$this->a, CareersLocation::query()->sole()->id]));

    $messages = array_column($lines, 0);
    $updated = array_values(array_filter($lines, fn (array $line): bool => $line[0] === 'recruitment.careers_page_updated'));
    expect($updated)->toHaveCount(1)
        ->and($updated[0][1]['sections'])->toEqualCanonicalizing(['proposal', 'testimonials'])
        ->and($messages)->toContain('recruitment.careers_cover_changed', 'recruitment.careers_cover_removed', 'recruitment.careers_photo_added', 'recruitment.careers_photo_removed', 'recruitment.careers_location_saved', 'recruitment.careers_location_removed')
        ->and(json_encode($lines))->not->toContain('Martha');
});

it('counts the sections of the careers page out of seven', function (): void {
    expect($this->get(route('tenant.recruitment.settings.show', [$this->a, 'tab' => 'careers']))->assertOk()->inertiaProps('careers.totalSections'))->toBe(7);
});

it('takes an image of exactly 5 MB, and refuses one byte more', function (int $bytes, bool $kept): void {
    $source = careersJpeg();
    $jpeg = (string) file_get_contents($source->getPathname());
    $put = fn () => resolve(CareersImages::class)->put(UploadedFile::fake()->createWithContent('portada.jpg', str_pad($jpeg, $bytes, "\0")), $this->a->id, 'cover');

    $kept ? expect($put())->toStartWith("cover/{$this->a->id}/") : expect($put)->toThrow(Illuminate\Validation\ValidationException::class, 'La imagen debe pesar como máximo 5 MB.');
})->with(['5 MB' => [5 * 1024 * 1024, true], 'one byte more' => [5 * 1024 * 1024 + 1, false]]);

it('decodes an image of 25 million pixels, and refuses one of a single pixel more', function (int $width, int $height, bool $kept): void {
    $image = imagecreate($width, $height);
    imagecolorallocate($image, 0, 0, 0);
    ob_start();
    imagepng($image, null, 9);
    $put = fn () => resolve(CareersImages::class)->put(UploadedFile::fake()->createWithContent('portada.png', (string) ob_get_clean()), $this->a->id, 'cover');

    $kept ? expect($put())->toStartWith("cover/{$this->a->id}/") : expect($put)->toThrow(Illuminate\Validation\ValidationException::class, 'La imagen debe ser JPG, PNG o WebP.');
})->with(['25 000 000' => [5000, 5000, true], '25 000 001' => [4901, 5101, false]]);
