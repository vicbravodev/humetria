<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/*
 * Each case writes throwaway files into a copy of the project, runs the project's real linter (`vp lint`, configured in
 * vite.config.ts and frontend-architecture.ts) on them and checks the verdict. The copy lives outside the repository: other
 * tests walk resources/js while these run in parallel, and a probe folder that vanished halfway broke their walk.
 */

const FRONTEND_ROOT = __DIR__.'/../..';

/**
 * A copy of the project made of links to it, in the system's temporary folder: every folder on the way to a probe is a real
 * folder of links to the original's entries, so the probe sits where its path says and the repository never sees it.
 *
 * @param  list<string>  $paths  paths of the probes, relative to the project
 */
function probeSandbox(array $paths): string
{
    $sandbox = sys_get_temp_dir().'/humetria-lint-probe-'.bin2hex(random_bytes(6));
    $root = (string) realpath(FRONTEND_ROOT);
    mkdir($sandbox);
    linkEntriesOf($root, $sandbox);

    foreach ($paths as $path) {
        $original = $root;
        $copy = $sandbox;

        foreach (explode('/', dirname($path)) as $folder) {
            $original .= '/'.$folder;
            $copy .= '/'.$folder;

            if (is_link($copy)) {
                unlink($copy);
            }

            if (! is_dir($copy)) {
                mkdir($copy);

                if (is_dir($original)) {
                    linkEntriesOf($original, $copy);
                }
            }
        }
    }

    return $sandbox;
}

function linkEntriesOf(string $original, string $copy): void
{
    foreach (scandir($original) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            symlink($original.'/'.$entry, $copy.'/'.$entry);
        }
    }
}

/** Removes the copy: its links, never what they point to. */
function removeProbeSandbox(string $path): void
{
    if (is_link($path) || ! is_dir($path)) {
        unlink($path);

        return;
    }

    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            removeProbeSandbox($path.'/'.$entry);
        }
    }

    rmdir($path);
}

/**
 * @param  array<string, string>  $files  path relative to resources/js => contents
 * @param  Closure|null  $whileWritten  runs while the probes exist, right after the linter
 * @return array{passed: bool, output: string}
 */
function lintFrontendProbe(array $files, ?Closure $whileWritten = null): array
{
    $paths = array_map(fn (string $path): string => 'resources/js/'.$path, array_keys($files));
    $sandbox = probeSandbox($paths);

    try {
        foreach (array_values($files) as $index => $contents) {
            file_put_contents($sandbox.'/'.$paths[$index], $contents);
        }

        $process = new Process([$sandbox.'/node_modules/.bin/vp', 'lint', ...$paths], $sandbox);
        $process->run();
        $whileWritten?->__invoke();
    } finally {
        removeProbeSandbox($sandbox);
    }

    return ['passed' => $process->isSuccessful(), 'output' => $process->getOutput().$process->getErrorOutput()];
}

function probeId(): string
{
    return 'zz-probe-'.bin2hex(random_bytes(4));
}

/** @param  int<1, max>  $count */
function linesOf(int $count, string $line): string
{
    return implode("\n", array_fill(0, $count, $line))."\n";
}

it('keeps its probes out of resources/js, which other tests walk while it lints', function (): void {
    $seen = [];

    lintFrontendProbe(['components/'.probeId().'/probe.tsx' => "export const probe = 1;\n"], function () use (&$seen): void {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(FRONTEND_ROOT.'/resources/js', FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $file) {
            if ($file instanceof SplFileInfo && str_starts_with($file->getFilename(), 'zz-probe-')) {
                $seen[] = $file->getFilename();
            }
        }
    });

    expect($seen)->toBe([]);
});

it('accepts a small component that imports shared building blocks', function (): void {
    $module = probeId();

    $result = lintFrontendProbe([
        "components/{$module}/campaign-summary.tsx" => <<<'TSX'
            import { Button } from '@/components/ui/button';
            import { cn } from '@/lib/utils';

            export default function CampaignSummary({ className }: { className?: string }) {
                return <Button className={cn('w-full', className)}>Ver reporte</Button>;
            }
            TSX,
    ]);

    expect($result['passed'])->toBeTrue($result['output']);
});

it('rejects files longer than 300 lines', function (): void {
    $result = lintFrontendProbe([
        'lib/'.probeId().'.ts' => implode("\n", array_map(fn (int $n): string => "export const value{$n} = {$n};", range(1, 301)))."\n",
    ]);

    expect($result['passed'])->toBeFalse()
        ->and($result['output'])->toContain('max-lines');
});

it('rejects functions and components longer than 100 lines', function (): void {
    $result = lintFrontendProbe([
        'lib/'.probeId().'.ts' => "export function long(): number {\n    let total = 0;\n"
            .linesOf(100, '    total += 1;')
            ."    return total;\n}\n",
    ]);

    expect($result['output'])->toContain('max-lines-per-function');
});

it('rejects cyclomatic complexity above 10', function (): void {
    $branches = implode("\n", array_map(fn (int $n): string => "    if (value === {$n}) return {$n};", range(1, 11)));

    $result = lintFrontendProbe([
        'lib/'.probeId().'.ts' => "export function pick(value: number): number {\n{$branches}\n    return 0;\n}\n",
    ]);

    expect($result['output'])->toContain('complexity');
});

it('rejects blocks nested deeper than 4', function (): void {
    $result = lintFrontendProbe([
        'lib/'.probeId().'.ts' => <<<'TS'
            export function deep(a: boolean): number {
                if (a) { if (a) { if (a) { if (a) { if (a) { return 1; } } } } }
                return 0;
            }
            TS,
    ]);

    expect($result['output'])->toContain('max-depth');
});

it('rejects functions with more than 3 parameters', function (): void {
    $result = lintFrontendProbe([
        'lib/'.probeId().'.ts' => "export function many(a: number, b: number, c: number, d: number): number {\n    return a + b + c + d;\n}\n",
    ]);

    expect($result['output'])->toContain('max-params');
});

it('rejects more than one component per file', function (): void {
    $result = lintFrontendProbe([
        'components/'.probeId().'/two-things.tsx' => <<<'TSX'
            export function First() {
                return <p>uno</p>;
            }

            export function Second() {
                return <p>dos</p>;
            }
            TSX,
    ]);

    expect($result['output'])->toContain('no-multi-comp');
});

it('rejects file names that are not kebab-case', function (): void {
    $result = lintFrontendProbe([
        'lib/'.probeId().'/CampaignHelpers.ts' => "export const helper = 1;\n",
    ]);

    expect($result['output'])->toContain('filename-case');
});

it('rejects relative imports that climb out of the folder', function (): void {
    $result = lintFrontendProbe([
        'lib/'.probeId().'/helper.ts' => "import { cn } from '../utils';\n\nexport const helper = cn;\n",
    ]);

    expect($result['output'])->toContain('no-restricted-imports');
});

it('rejects importing a page from anywhere', function (): void {
    $result = lintFrontendProbe([
        'components/'.probeId().'/uses-page.tsx' => "import Dashboard from '@/pages/dashboard';\n\nexport default Dashboard;\n",
    ]);

    expect($result['output'])->toContain('no-restricted-imports');
});

it('rejects dependency cycles', function (): void {
    $directory = 'lib/'.probeId();

    $result = lintFrontendProbe([
        "{$directory}/first.ts" => "import { second } from './second';\n\nexport const first = (): number => second() + 1;\n",
        "{$directory}/second.ts" => "import { first } from './first';\n\nexport const second = (): number => first() - 1;\n",
    ]);

    expect($result['output'])->toContain('no-cycle');
});

it('rejects a module importing another module', function (): void {
    $campaigns = probeId();
    $results = probeId();

    $result = lintFrontendProbe([
        "components/{$results}/risk-chart.tsx" => "export default function RiskChart() {\n    return <p>chart</p>;\n}\n",
        "components/{$campaigns}/campaign-card.tsx" => "import RiskChart from '@/components/{$results}/risk-chart';\n\nexport default RiskChart;\n",
    ]);

    expect($result['output'])->toContain('no-restricted-imports')
        ->toContain("components/{$campaigns}/campaign-card.tsx");
});

it('keeps design-system components free of modules and layouts', function (string $import): void {
    $result = lintFrontendProbe([
        'components/humetria/'.probeId().'.tsx' => "import Thing from '{$import}';\n\nexport default Thing;\n",
    ]);

    expect($result['output'])->toContain('no-restricted-imports');
})->with(['@/components/app-sidebar', '@/components/app-shell', '@/layouts/app-layout']);

it('lets a design-system piece compose another one: Humi\'s avatar draws Humi', function (): void {
    $piece = probeId();

    $result = lintFrontendProbe([
        "components/humetria/{$piece}.tsx" => "import Humi from '@/components/humetria/humi';\n\nexport default Humi;\n",
    ]);

    expect($result['output'])->not->toContain('no-restricted-imports');
});

it('keeps hooks, lib and types free of components and layouts', function (string $layer): void {
    $result = lintFrontendProbe([
        "{$layer}/".probeId().'.ts' => "import { Button } from '@/components/ui/button';\n\nexport const thing = Button;\n",
    ]);

    expect($result['output'])->toContain('no-restricted-imports');
})->with(['hooks', 'lib', 'types']);

it('rejects forcing types', function (string $code, string $rule): void {
    $result = lintFrontendProbe([
        'lib/'.probeId().'.ts' => $code,
    ]);

    expect($result['passed'])->toBeFalse()
        ->and($result['output'])->toContain($rule);
})->with([
    'an as assertion' => ["export const read = (value: unknown): string => value as string;\n", 'consistent-type-assertions'],
    'an angle-bracket assertion' => ["export const read = (value: unknown): string => <string>value;\n", 'consistent-type-assertions'],
    'an object literal assertion' => ["export const read = { a: 1 } as { a: number };\n", 'consistent-type-assertions'],
    'a non-null assertion' => ["export const read = (value: string | null): string => value!;\n", 'no-non-null-assertion'],
    'any' => ["export const read = (value: any): string => String(value);\n", 'no-explicit-any'],
]);

it('allows as const', function (): void {
    $result = lintFrontendProbe([
        'lib/'.probeId().'.ts' => "export const levels = ['low', 'high'] as const;\n",
    ]);

    expect($result['passed'])->toBeTrue($result['output']);
});

it('loads the app frame on demand', function (string $layout): void {
    $app = (string) file_get_contents(__DIR__.'/../../resources/js/app.tsx');

    expect($app)->not->toContain("from '@/layouts/{$layout}");
})->with(['app', 'auth', 'settings']);

it('rejects the service worker importing anything but its rules', function (string $import): void {
    $result = lintFrontendProbe([
        'sw/'.probeId().'.ts' => "import { thing } from '{$import}';\n\nexport const worker = thing;\n",
    ]);

    expect($result['passed'])->toBeFalse()
        ->and($result['output'])->toContain('no-restricted-imports');
})->with(['@/lib/utils', '@/lib/pwa/register', 'react', 'qr']);

it('lets the service worker import its rules', function (): void {
    $result = lintFrontendProbe([
        'sw/'.probeId().'.ts' => "import { NETWORK_TIMEOUT_MS } from '@/lib/pwa/sw-rules';\n\nexport const worker = NETWORK_TIMEOUT_MS;\n",
    ]);

    expect($result['passed'])->toBeTrue($result['output']);
});
