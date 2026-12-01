<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

// The rules a module keeps, apart from those of every file: tests/Unit/ModuleBoundariesTest.php, so their memory and time fall
// on another worker. The parsed code of every rule stays cached for the whole process: freed here, the worker does not carry it into the next file.
afterAll(function (): void {
    forgetArchitectureObjects();
});

it('has the Attendance module registered in the architecture rules', function (): void {
    expect(modules())->toContain('Attendance');
});

it('has the Engagement module registered in the architecture rules', function (): void {
    expect(modules())->toContain('Engagement');
});

it('has the Notifications module registered in the architecture rules', function (): void {
    expect(modules())->toContain('Notifications');
});

arch()->preset()->php();

arch()->preset()->security();

arch('every file declares strict types')
    ->expect('App')
    ->toUseStrictTypes();

arch('comparisons are strict')
    ->expect('App')
    ->toUseStrictEquality();

arch('concrete classes are final')
    ->expect('App')
    ->classes()
    ->toBeFinal()
    ->ignoring('App\Http\Controllers\Controller');

arch('Eloquent models live only in Models namespaces')
    ->expect('App')
    ->classes()
    ->not->toExtend(Model::class)
    ->ignoring(['App\Models', ...array_map(fn (string $module): string => "App\\Modules\\{$module}\\Models", modules())]);

arch('form requests live only in Http\Requests namespaces')
    ->expect('App')
    ->classes()
    ->not->toExtend(FormRequest::class)
    ->ignoring(['App\Http\Requests', ...array_map(fn (string $module): string => "App\\Modules\\{$module}\\Http\\Requests", modules())]);

// The kernel's own contracts and data (the inbox of Pendientes, the geolocation of an address) keep the modules' rules.
arch('kernel contracts are interfaces')
    ->expect('App\Contracts')
    ->toBeInterfaces();

arch('kernel data objects are readonly')
    ->expect('App\Data')
    ->classes()
    ->toBeReadonly();

/*
 * Time zones (spec 2026-11-17-timezones-design §4, phase 0): the registro de jornada measures each day in the zone of its work
 * center or of its mark, read through Tenancy's Timezones contract; the single zone of config/app.php is never read there.
 * The other modules still read it until their turn (phase 4); this list only shrinks.
 */
it('keeps the single display zone out of the modules that read zones per center', function (string $module): void {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__."/../../app/Modules/{$module}", FilesystemIterator::SKIP_DOTS));
    $readers = [];

    foreach ($files as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php' && str_contains(file_get_contents($file->getPathname()) ?: '', 'display_timezone')) {
            $readers[] = $file->getFilename();
        }
    }

    expect($readers)->toBe([]);
})->with(['Attendance']);

/*
 * Nothing in the app writes straight to the process's stderr or stdout: in production they are the logs, which take events through
 * Log (redacted, `modulo.accion`), never a dump of a person's data. A debug line left behind fails here. Streamed downloads use
 * `php://output`, which is the response, and the logging channel's `php://stderr` lives in config/, not in app/.
 */
it('never writes to the process\'s stderr or stdout from the app', function (): void {
    $writers = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app', FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $code = (string) file_get_contents($file->getPathname());

            foreach (['STDERR', 'STDOUT', 'php://stderr', 'php://stdout'] as $stream) {
                if (str_contains($code, $stream)) {
                    $writers[] = str_replace(dirname(__DIR__, 2).'/', '', $file->getPathname())." ({$stream})";
                }
            }
        }
    }

    expect($writers)->toBe([]);
});
