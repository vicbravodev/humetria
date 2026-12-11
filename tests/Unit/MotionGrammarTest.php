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

it('names what it transitions: never transition-all', function (): void {
    expect(motionOffenders('/(?<![\w-])transition-all\b/'))->toBe([]);
});

it('eases with the strong curves: never ease-linear nor ease-in', function (): void {
    expect(motionOffenders('/(?<![\w-])ease-(linear|in)(?![\w-])/', [
        // The bar under a chapter follows the video's own clock: anything but linear would run ahead of it or lag behind.
        'components/landing/film-chapters.tsx' => 'video clock',
    ]))->toBe([]);
});

it('never transitions a property of layout outside its named exceptions', function (): void {
    expect(motionOffenders('/transition-\[[^\]]*\b(width|height|top|left|right|bottom|inset|margin|padding)\b/', [
        // shadcn's sidebar folds to its icons by width, the label's margin and the buttons' size: rare, and it reflows the page.
        'components/ui/sidebar.tsx' => 'sidebar fold',
        'components/app-sidebar.tsx' => 'sidebar fold',
        // The chapter's bar is an SVG attribute (a style printed by the server is blocked by the CSP) on the video's clock.
        'components/landing/film-chapters.tsx' => 'video clock',
    ]))->toBe([]);
});

function appCss(): string
{
    return (string) file_get_contents(__DIR__.'/../../resources/css/app.css');
}

/** @return array<string, string> Each @keyframes of app.css, by name, with its body. */
function cssKeyframes(): array
{
    preg_match_all('/@keyframes\s+([\w-]+)\s*\{((?:[^{}]|\{[^{}]*\})*)\}/', appCss(), $matches, PREG_SET_ORDER);

    return array_column($matches, 2, 1);
}

it('eases raw CSS with the tokens, never the browser keywords', function (): void {
    // In raw CSS `ease-out` is the browser's weak curve, not the theme's: animations and transitions go through var(--ease-*).
    preg_match_all('/^\s*(?:animation|transition|--animate-[\w-]+)\s*:[^;]*;/m', appCss(), $declarations);
    $offenders = array_values(array_filter(
        array_map(trim(...), $declarations[0]),
        // Humi's invitation counts its 8 seconds: a timer, which only linear tells truly.
        fn (string $declaration): bool => preg_match('/(?<![\w(-])(ease|ease-in|ease-out|ease-in-out|linear)(?![\w-])/', $declaration) === 1
            && ! str_contains($declaration, 'humi-countdown 8s linear'),
    ));

    expect($offenders)->toBe([]);
});

it('writes a curve only once, as a token of the theme', function (): void {
    // ease-out, ease-in-out and ease-drawer: a fourth curve gets a name and a reason, never a literal in a rule.
    expect(substr_count(appCss(), 'cubic-bezier('))->toBe(3);
});

it('never animates a property of layout in a keyframe, nor overshoots its scale', function (string $name, string $body): void {
    expect($body)
        ->not->toMatch('/(?<![\w-])(top|left|right|bottom|width|height|margin[\w-]*|padding[\w-]*)\s*:/')
        ->not->toMatch('/scale[XY]?\(\s*1\.\d*[1-9]/');
})->with(fn (): array => array_map(fn (string $body, string $name): array => [$name, $body], cssKeyframes(), array_keys(cssKeyframes())));

it('takes every keyframe that moves or scales off the screen with reduced motion', function (): void {
    // name => how prefers-reduced-motion stills it. A new keyframe that moves joins this list with its answer.
    $stilled = [
        'page-in' => 'swapped for a fade',
        'calendar-from-right' => 'swapped for a fade', 'calendar-from-left' => 'swapped for a fade',
        'calendar-to-left' => 'swapped for a fade', 'calendar-to-right' => 'swapped for a fade',
        'scanner-sweep' => 'none, the line rests mid-window', 'scanner-found' => 'none',
        'report-grow' => 'motion-safe: in the report', 'report-grow-up' => 'motion-safe: in the report',
        'report-rise' => 'motion-safe: in the report', 'report-pop' => 'motion-safe: in the report',
        'humi-bob' => 'none', 'humi-blink' => 'none', 'humi-change' => 'none',
        'humi-enter' => 'swapped for humi-fade', 'humi-slide-in' => 'swapped for humi-fade',
        'humi-slide-out' => 'swapped for humi-fade', 'humi-pop' => 'swapped for humi-fade', 'humi-invite' => 'none',
        // Not a move: the bar that counts what closes the invitation, kept on purpose.
        'humi-countdown' => 'kept: it is the timer',
        'step-from-right' => 'none', 'step-from-left' => 'none',
        'enter' => 'its utilities drop --from-transform', 'reason-in' => 'motion-reduce:animate-none where used',
    ];
    $moving = array_keys(array_filter(cssKeyframes(), fn (string $body): bool => preg_match('/transform|translate|scale|rotate/', $body) === 1));
    sort($moving);
    $named = array_keys($stilled);
    sort($named);

    expect($moving)->toBe($named);
});

it('loads Motion through one provider, its features deferred', function (): void {
    // features, reducedMotion="user" and the CSP nonce in one place: the seventh copy would forget the nonce.
    expect(motionOffenders('/\b(LazyMotion|MotionConfig|domMax|domAnimation)\b/', [
        'components/humetria/motion-provider.tsx' => 'the provider',
        'lib/motion-features.ts' => 'the features, imported only on demand',
    ]))->toBe([]);

    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/humetria/motion-provider.tsx'))
        ->toContain("import('@/lib/motion-features')")
        ->toContain('reducedMotion="user"')
        ->toContain('cspNonce')
        ->not->toMatch('/import\s*\{[^}]*\bdom(Max|Animation)\b[^}]*\}\s*from/');
    expect((string) file_get_contents(__DIR__.'/../../resources/js/app.tsx'))->toContain('<MotionProvider>');
});

it('uses Motion where CSS cannot, each place with its reason', function (): void {
    expect(motionOffenders("/from 'motion\\/react'/", [
        'components/humetria/motion-provider.tsx' => 'the provider',
        'components/humetria/glide-chips.tsx' => 'the chip that travels between two places (layoutId)',
        'components/humetria/count-tabs.tsx' => 'the chip that travels between two views (layoutId)',
        'components/humetria/section-tabs.tsx' => 'the underline that travels between two sections (layoutId)',
        'components/humetria/page-tabs.tsx' => 'the underline that travels between two pages of an entry (layoutId)',
        'lib/motion-features.ts' => 'the features, imported only on demand',
        'lib/motion.ts' => 'the named springs',
        'components/humetria/phone-sheet.tsx' => 'the sheet the thumb drags down (drag) and that glides back',
        'components/humetria/moving-list.tsx' => 'items that leave a list (AnimatePresence) and neighbors that close the gap (layout)',
        'hooks/use-count-to.ts' => 'a figure that counts, written to its element: no re-render per frame',
        'hooks/use-scroll-fill.ts' => 'the landing line that fills with the scroll',
    ] + array_fill_keys(array_keys(array_filter(motionSources(), fn (string $source, string $path): bool => str_starts_with($path, 'components/landing/'), ARRAY_FILTER_USE_BOTH)), 'landing')))->toBe([]);
});

it('springs only on the named springs, none of them bouncing', function (): void {
    expect(motionOffenders("/type:\\s*'spring'|\\bbounce:|\\bstiffness:/", ['lib/motion.ts' => 'the named springs']))->toBe([]);

    $springs = (string) file_get_contents(__DIR__.'/../../resources/js/lib/motion.ts');
    preg_match_all('/\bbounce:\s*([\d.]+)/', $springs, $bounces);
    // A spring's duration only: COUNT is a tween, with its own ceiling below.
    preg_match_all("/type:\\s*'spring'[^}]*\\bduration:\\s*([\\d.]+)/", $springs, $durations);

    expect($springs)->toContain('export const GLIDE');
    expect(array_unique($bounces[1]))->toBe(['0']);
    expect(array_filter($durations[1], fn (string $seconds): bool => (float) $seconds > 0.35))->toBe([]);
});

it('lets Humi float only on the landing and in an empty state, still everywhere else', function (): void {
    // Floating is decoration: it belongs where Humi is the protagonist. Blinking and looking (thinking) are its states.
    expect(motionOffenders('/\bhumi-bob\b/', [
        'components/humetria/humi.tsx' => 'the class, behind `floats`',
        'components/landing/landing-humi.tsx' => 'the landing',
    ]))->toBe([]);
    expect(motionOffenders('/<Humi\b[^>]*\bfloats\b/s', [
        'components/assistant/humi-empty-state.tsx' => 'an empty state',
    ]))->toBe([]);
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/humetria/humi.tsx'))
        ->toContain("floats ? 'humi-bob' : undefined");
});

it('names the layers of a page change from a closed list, each frame layer stilled in the CSS', function (): void {
    // A name drawn twice at once cancels the whole transition: names are few, and each is one element per screen.
    $frameLayers = ['sidebar', 'sheet-overlay', 'top-bar', 'tab-bar', 'humi', 'first-steps', 'portal-actions'];
    $names = [];

    foreach (motionSources() as $source) {
        preg_match_all('/view-transition-name:\s*([\w-]+)/', $source, $matches);
        $names = [...$names, ...$matches[1]];
    }

    expect(array_values(array_diff(array_unique($names), ['page', ...$frameLayers])))->toBe([]);

    foreach ($frameLayers as $layer) {
        expect(appCss())
            ->toContain("::view-transition-old({$layer})")
            ->toContain("::view-transition-new({$layer})");
    }
});

it('cross-fades the page in every frame: the panel, the portal, the access screens and the survey', function (string $frame): void {
    expect((string) file_get_contents(__DIR__."/../../resources/js/{$frame}"))->toContain('[view-transition-name:page]');
})->with([
    'layouts/app/app-sidebar-layout.tsx',
    'components/person-frame.tsx',
    'layouts/auth/auth-split-layout.tsx',
    'components/public-frame.tsx',
]);

it('keeps the portal bars as their own layers, so the page does not paint over them as it fades', function (): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/humetria/portal-tab-bar.tsx'))
        ->toContain('[view-transition-name:tab-bar]');
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/person-frame.tsx'))
        ->toContain('[view-transition-name:portal-actions]');
});

it('glides the indicator of every kind of tab on the same spring', function (string $tabs): void {
    // The views of a list, the parts of a report, the phone's bars and the landing's header: one spring, GLIDE.
    expect((string) file_get_contents(__DIR__."/../../resources/js/components/{$tabs}"))
        ->toContain('layoutId=')
        ->toContain('transition={GLIDE}');
})->with(['humetria/count-tabs.tsx', 'humetria/section-tabs.tsx', 'humetria/page-tabs.tsx', 'humetria/glide-chips.tsx']);

it('gives a press back its scale with reduced motion, wherever it shrinks', function (): void {
    // Shrinking under the finger is motion: with reduced motion the press is the color alone.
    $offenders = [];

    foreach (motionSources() as $path => $source) {
        if (preg_match('/(?<![\w:-])active:scale-/', $source) === 1 && ! str_contains($source, 'motion-reduce:active:scale-100')) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

it('answers the press on everything that is pressed', function (string $file, string $press): void {
    // Tabs, chips and choices shrink like a button; a card a little less; a flat row of a list only darkens (a full-width
    // row that shrinks reads as a glitch).
    expect((string) file_get_contents(__DIR__."/../../resources/js/components/{$file}"))->toContain($press);
})->with([
    'the views of a list' => ['humetria/count-tabs.tsx', 'active:scale-[0.97]'],
    'the parts of a report' => ['humetria/section-tabs.tsx', 'active:scale-[0.97]'],
    'the pages of an entry' => ['humetria/page-tabs.tsx', 'active:scale-[0.97]'],
    'a choice of pills' => ['humetria/pill-choice.tsx', 'active:scale-[0.97]'],
    'a choice of rows' => ['humetria/option-rows.tsx', 'active:scale-[0.99]'],
    'a card that opens a review' => ['telework/review-row.tsx', 'active:scale-[0.99]'],
    'a row of a company' => ['tenancy/company-row.tsx', 'active:bg-accent'],
    'a row of a screening' => ['results/screened-row.tsx', 'active:bg-accent'],
]);

it('prefetches the views of a list on intent, never a page that records who saw it', function (): void {
    // A GET of results, a case, comments or a program writes «viewed» to the audit log: a hover must not write it, and a
    // prefetched page would then open with no entry at all. Those views never pass `prefetch`.
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/humetria/count-tabs.tsx'))
        ->toContain('prefetch={prefetch}');
    expect(motionOffenders('/<CountTabs\b[^>]*\bprefetch\b/s'))->each->not->toBeIn([
        'components/engagement/results/results-nav.tsx', 'components/engagement/results/comment-tabs.tsx',
        'components/engagement/results/group-map.tsx', 'components/results/screenings-list.tsx',
        'components/interventions/program-tabs.tsx', 'components/complaints/cases-tabs.tsx',
        'components/tenancy/audit-tabs.tsx',
    ]);
    expect(motionOffenders('/<CountTabs\b[^>]*\bprefetch\b/s'))->toContain('components/organization/employees-toolbar.tsx');
});

it('counts every figure with the one piece, ending on time', function (string $file): void {
    // As a board opens and as your action changes it: ≤ 600 ms, the final figure for a screen reader and on paper at once.
    expect((string) file_get_contents(__DIR__."/../../resources/js/components/{$file}"))->toContain('<CountingFigure');
})->with([
    'results/report-kpi.tsx', 'compensation/report-figure.tsx', 'compensation/scenario-cost-aside.tsx',
    'leave/summary-kpis.tsx', 'results/results-overview.tsx', 'tenancy/today-figures.tsx',
]);

it('keeps the count within 600 ms, and nothing counts by hand', function (): void {
    preg_match('/export const COUNT = \{ duration: ([\d.]+)/', (string) file_get_contents(__DIR__.'/../../resources/js/lib/motion.ts'), $count);

    expect((float) $count[1])->toBeLessThanOrEqual(0.6);
    expect(motionOffenders('/requestAnimationFrame\([^)]*\b(count|step)\b/i'))->toBe([]);
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/humetria/counting-figure.tsx'))
        ->toContain('aria-hidden')
        ->toContain('sr-only print:not-sr-only')
        ->toContain('ph-mask')
        // A format that changes width («1 día», «17 días») holds the final width while it counts, as SteadyText does: an
        // invisible copy of the final text shares its grid column, so the text beside it never moves.
        ->toContain('data-final={text}')
        ->toContain('ph-mask inline-grid tabular-nums after:invisible after:h-0 after:content-[attr(data-final)] print:hidden');
});

it('moves the items of a short list of cards as they come and go, never the rows of a table or a page of a list', function (): void {
    // What waits for the person leaves as they answer it; a paginated list or a table is ordered by the server instead.
    $lists = array_keys(array_filter(motionSources(), fn (string $source): bool => str_contains($source, '<MovingList')));

    expect($lists)->toContain('components/humetria/portal-section-list.tsx');

    foreach ($lists as $path) {
        expect(motionSources()[$path])->not->toMatch('/<Table\b|Paginated<|\.data\.map\(/');
    }

    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/humetria/moving-list.tsx'))
        ->toContain('<AnimatePresence initial={false}>')
        ->toContain('layout="position"')
        // The item that had the focus leaves: the focus goes to its neighbor, or to the list, never to the body.
        ->toContain('neighborAfterLeaving(')
        ->toContain('tabIndex={-1}');
});

it('asks over the portal with the sheet the thumb drags, a dialog on a computer', function (string $file): void {
    expect((string) file_get_contents(__DIR__."/../../resources/js/components/{$file}"))
        ->toContain('<BottomSheet')
        ->not->toContain('side="bottom"');
})->with([
    'attendance/day-correction-sheet.tsx', 'attendance/week-dispute-sheet.tsx', 'attendance/punch-offline-sheet.tsx',
    'leave/request-sheet.tsx',
]);

it('drags the sheet only from its grip, only down, never with reduced motion', function (): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/humetria/phone-sheet.tsx'))
        ->toContain("drag={drags ? 'y' : false}")
        ->toContain('useReducedMotion() !== true')
        ->toContain('dragListener={false}')
        ->toContain('dragConstraints={{ top: 0 }}')
        ->toContain('aria-modal="true"')
        ->toContain('env(safe-area-inset-bottom)')
        ->toContain('animate(y, 0, GLIDE)');
    // Only the portal's own sheets go from the bottom; the panel's list of requests keeps its sheet on a phone.
    expect(motionOffenders('/<SheetContent\b[^>]*side="bottom"/s', [
        // A picker's list on a phone (dates, times): a choice, not a form to drag away.
        'components/ui/picker.tsx' => 'a picker',
        'components/humetria/phone-sheet.tsx' => 'the piece',
        'components/leave/requests-workspace.tsx' => 'the panel, not the portal',
    ]))->toBe([]);
});

it('grows «Lanzar e invitar» into its dialog, the only button that does, with every other layer still', function (): void {
    // A second shared name on screen would cancel the transition: the button is the one place (decisión del dueño).
    expect(motionOffenders('/\bmorphInto\(/', [
        'lib/view-morph.ts' => 'the piece',
        'components/campaigns/launch-confirm.tsx' => 'Lanzar e invitar',
    ]))->toBe([]);
    expect(motionOffenders('/data-morph-target/', ['components/campaigns/launch-confirm.tsx' => 'Lanzar e invitar']))->toBe([]);
    expect(appCss())
        ->toContain(":root[data-morph] * {\n    view-transition-name: none !important;")
        ->toContain('view-transition-name: launch !important;')
        ->toContain('::view-transition-group(launch)');
    expect((string) file_get_contents(__DIR__.'/../../resources/js/components/campaigns/launch-confirm.tsx'))
        ->toContain("'(prefers-reduced-motion: reduce)'")
        ->toContain("data-morph-target={confirming ? undefined : ''}");
});
