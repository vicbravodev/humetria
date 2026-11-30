<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Tenancy\Actions\RemoveTenantAppIcon;
use App\Modules\Tenancy\Actions\SetTenantAppIcon;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Data\CompanyAppIcon;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

mutates(SetTenantAppIcon::class, RemoveTenantAppIcon::class, CompanyAppIcon::class);

/*
 * The icon of a company's app (M2): from one square mark, the files each phone and browser asks for, made with GD only and
 * re-encoded (nothing of the original is kept), under a new name each time (a phone keeps an icon by its address).
 */

beforeEach(function (): void {
    Storage::fake('public');
    $this->tenant = Tenant::factory()->create();
});

/** A square PNG: a red mark on a transparent background, its margin a quarter of the side. */
function squareMark(int $side = 600, bool $opaque = false): string
{
    $image = imagecreatetruecolor($side, $side);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, $opaque ? (int) imagecolorallocate($image, 0, 0, 255) : (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledrectangle($image, intdiv($side, 4), intdiv($side, 4), $side - intdiv($side, 4) - 1, $side - intdiv($side, 4) - 1, (int) imagecolorallocate($image, 255, 0, 0));
    $path = tempnam(sys_get_temp_dir(), 'mark').'.png';
    imagepng($image, $path);

    return $path;
}

function iconFile(string $path): GdImage
{
    $image = imagecreatefromstring((string) Storage::disk('public')->get($path));

    return $image === false ? throw new RuntimeException("{$path} is not an image") : $image;
}

/** @return array{int, int, int, int} red, green, blue and alpha (0 opaque, 127 clear) of a pixel */
function pixelOf(GdImage $image, int $x, int $y): array
{
    $color = (int) imagecolorat($image, $x, $y);

    return [($color >> 16) & 255, ($color >> 8) & 255, $color & 255, ($color >> 24) & 127];
}

it('makes every file of the icon, each at its size, under one new folder of the company', function (): void {
    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(), '#ffffff');

    $folder = (string) $this->tenant->refresh()->app_icon_path;
    $icon = CompanyAppIcon::in($folder, Storage::disk('public'));

    expect($folder)->toMatch("~^icons/{$this->tenant->id}/[0-9a-f-]{36}$~");

    foreach (['any-192.png' => 192, 'any-512.png' => 512, 'maskable-512.png' => 512, 'apple-180.png' => 180, 'favicon-32.png' => 32, 'favicon-48.png' => 48] as $file => $side) {
        $image = iconFile("{$folder}/{$file}");
        expect([imagesx($image), imagesy($image)])->toBe([$side, $side], $file);
    }

    expect($icon->any192)->toBe(Storage::disk('public')->url("{$folder}/any-192.png"))
        ->and($icon->any512)->toEndWith('/any-512.png')
        ->and($icon->maskable512)->toEndWith('/maskable-512.png')
        ->and($icon->apple180)->toEndWith('/apple-180.png')
        ->and($icon->favicon32)->toEndWith('/favicon-32.png')
        ->and($icon->favicon48)->toEndWith('/favicon-48.png');
});

it('keeps the transparency of the mark where the platform shows it as is (any, favicon)', function (string $file): void {
    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(), '#ffffff');

    $image = iconFile($this->tenant->refresh()->app_icon_path.'/'.$file);

    expect(pixelOf($image, 0, 0)[3])->toBe(127)
        ->and(pixelOf($image, intdiv(imagesx($image), 2), intdiv(imagesy($image), 2)))->toBe([255, 0, 0, 0]);
})->with(['any-192.png', 'any-512.png', 'favicon-32.png', 'favicon-48.png']);

it('paints the background behind the mark where phones show no transparency (apple, maskable)', function (string $file): void {
    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(), '#1f3a8a');

    $image = iconFile($this->tenant->refresh()->app_icon_path.'/'.$file);

    expect(pixelOf($image, 0, 0))->toBe([31, 58, 138, 0])
        ->and(pixelOf($image, intdiv(imagesx($image), 2), intdiv(imagesy($image), 2)))->toBe([255, 0, 0, 0]);
})->with(['apple-180.png', 'maskable-512.png']);

it('keeps the mark of the maskable icon inside its safe zone, the circle of 40 % radius', function (): void {
    // An opaque blue square: every pixel of it is mark, so where it ends is where the mark ends.
    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(opaque: true), '#ffffff');

    $image = iconFile($this->tenant->refresh()->app_icon_path.'/maskable-512.png');
    // The corner of the mark, at 56 % of the side centred, is at 0.28·√2 ≈ 39.6 % of the side from the centre.
    $edge = (int) round(512 * (1 - 0.56) / 2);

    expect(pixelOf($image, $edge + 1, $edge + 1))->toBe([0, 0, 255, 0])
        ->and(pixelOf($image, $edge - 2, $edge - 2))->toBe([255, 255, 255, 0])
        ->and(sqrt(2) * (256 - $edge))->toBeLessThanOrEqual(512 * 0.4);
});

it('fills the whole icon with the mark where nothing masks it (any, apple)', function (): void {
    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(opaque: true), '#ffffff');
    $folder = $this->tenant->refresh()->app_icon_path;

    expect(pixelOf(iconFile("{$folder}/any-512.png"), 0, 0))->toBe([0, 0, 255, 0])
        ->and(pixelOf(iconFile("{$folder}/apple-180.png"), 0, 0))->toBe([0, 0, 255, 0]);
});

it('takes white behind the mark while no background was picked', function (): void {
    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(), null);

    expect($this->tenant->refresh()->app_icon_background)->toBeNull()
        ->and(pixelOf(iconFile($this->tenant->app_icon_path.'/apple-180.png'), 0, 0))->toBe([255, 255, 255, 0]);
});

it('replaces the icon under a new name, removing the files of the one before', function (): void {
    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(), '#ffffff');
    $before = (string) $this->tenant->refresh()->app_icon_path;

    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(), '#ffffff');

    expect($this->tenant->refresh()->app_icon_path)->not->toBe($before);
    expect(Storage::disk('public')->files($before))->toBe([]);
});

it('paints a new background from the icon it has, under a new name: a phone keeps an icon by its address', function (): void {
    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(), '#ffffff');
    $before = (string) $this->tenant->refresh()->app_icon_path;

    resolve(SetTenantAppIcon::class)->handle($this->tenant, null, '#1f3a8a');

    $after = (string) $this->tenant->refresh()->app_icon_path;

    expect($after)->not->toBe($before)
        ->and($this->tenant->app_icon_background)->toBe('#1f3a8a')
        ->and(pixelOf(iconFile("{$after}/maskable-512.png"), 0, 0))->toBe([31, 58, 138, 0])
        ->and(pixelOf(iconFile("{$after}/any-512.png"), 256, 256))->toBe([255, 0, 0, 0]);
    expect(Storage::disk('public')->files($before))->toBe([]);
});

it('leaves the icon as it is when nothing about it changed: a new address would read to a phone as a new icon', function (?string $first, string $again): void {
    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(), $first);
    $before = (string) $this->tenant->refresh()->app_icon_path;

    resolve(SetTenantAppIcon::class)->handle($this->tenant, null, $again);

    expect($this->tenant->refresh()->app_icon_path)->toBe($before);
    expect(AuditEntry::query()->where('event', 'tenant.app_icon_updated')->count())->toBe(1);
})->with([
    'the same background' => ['#1f3a8a', '#1F3A8A'],
    'white, picked or not' => [null, '#ffffff'],
]);

it('keeps only the background while the company has no icon', function (): void {
    resolve(SetTenantAppIcon::class)->handle($this->tenant, null, '#1F3A8A');

    expect($this->tenant->refresh()->app_icon_path)->toBeNull()
        ->and($this->tenant->app_icon_background)->toBe('#1f3a8a');
});

it('refuses a file that is not an image', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'svg');
    file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

    expect(fn () => resolve(SetTenantAppIcon::class)->handle($this->tenant, $path, '#ffffff'))
        ->toThrow(InvalidArgumentException::class, 'The icon is not an image.');
    expect($this->tenant->refresh()->app_icon_path)->toBeNull();
});

it('takes the icon off, deleting its files, and keeps the background', function (): void {
    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(), '#1f3a8a');
    $folder = (string) $this->tenant->refresh()->app_icon_path;

    resolve(RemoveTenantAppIcon::class)->handle($this->tenant);

    expect($this->tenant->refresh()->app_icon_path)->toBeNull()
        ->and($this->tenant->app_icon_background)->toBe('#1f3a8a');
    expect(Storage::disk('public')->files($folder))->toBe([]);
});

it('logs and audits a new icon and one taken off, never the file', function (): void {
    Log::spy();

    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(), '#ffffff');
    resolve(RemoveTenantAppIcon::class)->handle($this->tenant);

    Log::shouldHaveReceived('info')->with('tenant.app_icon_updated', ['tenant_id' => $this->tenant->id]);
    Log::shouldHaveReceived('info')->with('tenant.app_icon_removed', ['tenant_id' => $this->tenant->id]);
    expect(AuditEntry::query()->where('subject_id', $this->tenant->id)->orderBy('created_at')->orderBy('id')->pluck('event')->all())
        ->toBe(['tenant.app_icon_updated', 'tenant.app_icon_removed']);
});

it('gives the other modules the icon of the company, and none while it has none', function (): void {
    expect(resolve(Companies::class)->enter($this->tenant->id)->appIcon)->toBeNull();

    resolve(SetTenantAppIcon::class)->handle($this->tenant, squareMark(), '#ffffff');

    expect(resolve(Companies::class)->enter($this->tenant->id)->appIcon?->apple180)
        ->toBe(Storage::disk('public')->url($this->tenant->refresh()->app_icon_path.'/apple-180.png'));
});

it('holds in the database only a six-digit lowercase hex background and a short name of 1 to 12 characters', function (array $values): void {
    expect(fn () => $this->tenant->forceFill($values)->save())->toThrow(QueryException::class);
})->with([
    'a background in words' => [['app_icon_background' => 'white']],
    'an uppercase background' => [['app_icon_background' => '#FFFFFF']],
    'a short name of 13' => [['app_short_name' => 'Grupo Altamar']],
    'an empty short name' => [['app_short_name' => '']],
]);

it('takes a short name of exactly 12 characters', function (): void {
    $this->tenant->forceFill(['app_short_name' => 'Grupo Altama'])->save();

    expect($this->tenant->refresh()->app_short_name)->toBe('Grupo Altama');
});
