<?php

declare(strict_types=1);

/*
 * The grammar of motion (docs/design-system/design-system.md, «Movimiento»), read off the source as ShadcnAdjustmentsTest
 * does: named durations, explicit properties, the strong curves and nothing that animates layout outside its named exceptions.
 */

/** @return array<string, string> Every .ts/.tsx under resources/js, by its path from there. */
function motionSources(): array
{
    $root = realpath(__DIR__.'/../../resources/js');
    $sources = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator((string) $root, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if ($file instanceof SplFileInfo && preg_match('/\.tsx?$/', $file->getFilename()) === 1) {
            $sources[substr($file->getPathname(), strlen((string) $root) + 1)] = (string) file_get_contents($file->getPathname());
        }
    }

    ksort($sources);

    return $sources;
}

/**
 * @param  array<string, string>  $exceptions  path => why it may
 * @return list<string>
 */
function motionOffenders(string $pattern, array $exceptions = []): array
{
    $offenders = [];

    foreach (motionSources() as $path => $source) {
        if (! array_key_exists($path, $exceptions) && preg_match($pattern, $source) === 1) {
            $offenders[] = $path;
        }
    }

    return $offenders;
}

it('names every duration: instant, fast, base or slow', function (): void {
    expect(motionOffenders('/(?<![\w-])duration-(\d|\[)/', [
        // The caret of a one-time code blinks once a second, like the text cursor it stands for: a state, not an interface move.
        'components/ui/input-otp.tsx' => 'caret',
    ]))->toBe([]);
});

it('defines the named durations in the theme', function (): void {
    $css = (string) file_get_contents(__DIR__.'/../../resources/css/app.css');

    expect($css)
        ->toContain('--transition-duration-instant: 100ms;')
        ->toContain('--transition-duration-fast: 150ms;')
        ->toContain('--transition-duration-base: 200ms;')
        ->toContain('--transition-duration-slow: 300ms;');
});
