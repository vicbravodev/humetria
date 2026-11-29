<?php

declare(strict_types=1);

/*
 * One container for every page inside the frame of the app (docs/design-system/design-system.md, «Composición y
 * espacio»): `flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8`, or a grid with the same spacing for the pages that
 * put two columns side by side. A page container is told by its margins, 16 px on a phone and 40 px from md
 * (`px-4 … md:px-10`) with 24 px above it on a phone; a bar or a header with those margins has a smaller top. Its own
 * width (880 px for a form), its name for print (`[page:*]`) and what it does when printed (`print:*`) stay its own.
 */

/**
 * What a page container gets wrong against the standard one; empty when it is the standard one or not a page container.
 *
 * @return list<string>
 */
function pageContainerProblems(string $className): array
{
    $tokens = preg_split('/\s+/', trim($className)) ?: [];

    if (count(array_intersect(['px-4', 'md:px-10'], $tokens)) !== 2 || array_intersect(['py-6', 'pt-6'], $tokens) === []) {
        return [];
    }

    $problems = array_values(array_map(
        fn (string $token): string => "without {$token}",
        array_diff(['w-full', 'gap-8', 'py-6', 'md:py-8'], $tokens),
    ));

    if (! in_array('grid', $tokens, true) && array_diff(['flex', 'flex-col'], $tokens) !== []) {
        $problems[] = 'neither a column nor a grid';
    }

    foreach ($tokens as $token) {
        $invented = (preg_match('/^((sm|md|lg|xl|2xl):)?gap-/', $token) === 1 && $token !== 'gap-8')
            || (preg_match('/^((sm|md|lg|xl|2xl):)?(pt|pb|py)-/', $token) === 1 && ! in_array($token, ['py-6', 'md:py-8'], true));

        if ($invented) {
            $problems[] = $token;
        }
    }

    return $problems;
}

/** Containers with the margins of a page that are not one, each with its reason. */
const CONTAINERS_OF_THEIR_OWN = [
    // The NOM-035 report is the sheet RH prints and presents: its own top and a long bottom for its floating bar.
    'pages/results/report.tsx' => 'printed report',
];

it('tells the standard page container from one that strays', function (string $className, array $problems): void {
    expect(pageContainerProblems($className))->toBe($problems);
})->with([
    ['flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8', []],
    ['flex w-full max-w-[880px] flex-col gap-8 px-4 py-6 md:px-10 md:py-8 print:max-w-none print:p-0', []],
    ['grid w-full gap-8 px-4 py-6 min-[1240px]:grid-cols-[minmax(0,1fr)_320px] md:px-10 md:py-8', []],
    ['flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16', ['without md:py-8', 'md:pt-8', 'md:pb-16']],
    ['flex flex-col gap-8 px-4 py-6 md:px-10 md:py-8', ['without w-full']],
    ['flex w-full flex-col gap-9 px-4 py-6 md:px-10 md:py-10', ['without gap-8', 'without md:py-8', 'gap-9', 'md:py-10']],
    ['grid w-full items-start gap-6 px-4 py-6 md:px-10 md:py-8 lg:grid-cols-[360px_minmax(0,1fr)] lg:gap-10', ['without gap-8', 'gap-6', 'lg:gap-10']],
    // Not a page container: a bar, a header, a notice.
    ['sticky bottom-0 z-10 -mx-4 flex flex-wrap items-center gap-3 border-t bg-background px-4 py-3 md:-mx-10 md:px-10', []],
    ['px-4 py-5 md:px-10', []],
    ['px-4 pt-4 md:px-10 md:pt-6 print:hidden', []],
]);

it('gives every page inside the frame the standard container', function (): void {
    $root = dirname(__DIR__, 2).'/resources/js/';
    $found = [];

    foreach (frontendSourceFiles() as $file) {
        $path = str_replace($root, '', (string) $file);

        if (array_key_exists($path, CONTAINERS_OF_THEIR_OWN) || ! str_ends_with($path, '.tsx')) {
            continue;
        }

        // The classes of an element, or of a `cn()` part: a quoted string on one line.
        $source = (string) file_get_contents((string) $file);
        preg_match_all('/"([^"\n]*)"/', $source, $double);
        preg_match_all('/\'([^\'"<>\n]*)\'/', $source, $single);

        foreach (array_merge($double[1], $single[1]) as $className) {
            $problems = pageContainerProblems($className);

            if ($problems !== []) {
                $found[] = "{$path}: ".implode(', ', $problems);
            }
        }
    }

    sort($found);

    expect($found)->toBe([]);
});

it('lists only containers that still exist', function (): void {
    $root = dirname(__DIR__, 2).'/resources/js/';

    expect(array_filter(array_keys(CONTAINERS_OF_THEIR_OWN), fn (string $path): bool => ! is_file($root.$path)))->toBe([]);
});
