<?php

declare(strict_types=1);

/*
 * The listening screens (climate and pulse survey, complaints, Humi) speak the scale of the design system
 * (docs/design-system/design-system.md, «Tipografía» and «Espacio, forma y profundidad»): the survey titles in
 * title-portal, reads at 16 px or more (small and caption are not used in the survey), its figure in kpi and its
 * buttons and options with the radius of their token. Each case names the file and what it wrote by hand.
 */

function listeningSource(string $path): string
{
    return (string) file_get_contents(__DIR__.'/../../resources/js/'.$path);
}

it('writes the listening screens with the scale of the design system', function (string $path, string $byHand): void {
    expect(listeningSource($path))->not->toContain($byHand);
})->with([
    'survey intro chip in 14 px' => ['components/engagement/survey/intro-chip.tsx', 'text-sm'],
    'open question counter in 14 px' => ['components/engagement/survey/open-question.tsx', 'text-sm'],
    'ready to send count in 14 px' => ['components/engagement/survey/ready-to-send.tsx', 'text-sm'],
    'ready to send figure in 2rem by hand' => ['components/engagement/survey/ready-to-send.tsx', 'text-[2rem]'],
    'recommend option in 19 px' => ['components/engagement/survey/recommend-question.tsx', 'text-[19px]'],
    'recommend option radius of 10 by hand' => ['components/engagement/survey/recommend-question.tsx', 'rounded-[10px]'],
    'survey buttons radius of 10 by hand' => ['components/engagement/survey/survey-navigation.tsx', 'rounded-[10px]'],
    'confidential banner radius of 10 by hand' => ['components/complaints/confidential-banner.tsx', 'rounded-[10px]'],
    // An option row outlines in border-input (≥ 3:1), not in the decorative border.
    'close case option in the decorative border' => ['components/complaints/close-case-dialog.tsx', 'rounded-lg border px-4'],
    // «Detener» is a Button variant, not foreground painted by hand.
    'Humi stop button painted by hand' => ['components/assistant/humi-composer.tsx', 'bg-foreground'],
    // A link inside Humi's text is an inline link of the design system, not a pill that reads as a state.
    'Humi inline link drawn as a pill' => ['components/assistant/humi-markdown-inlines.tsx', 'rounded-full bg-accent'],
    // A figure takes the tracking of its step: text-2xl has none of its own beyond the titles' −0.01em.
    'pulse trend figure tracked −0.02em' => ['components/engagement/pulse/trend-card.tsx', 'tracking-[-0.02em]'],
]);

it('titles the climate survey screens in title-portal', function (string $path): void {
    expect(listeningSource($path))->toContain('text-title-portal');
})->with([
    'components/engagement/survey/survey-intro.tsx',
    'components/engagement/survey/survey-done.tsx',
    'components/engagement/survey/ready-to-send.tsx',
]);

it('writes the ready-to-send figure in kpi', function (): void {
    expect(listeningSource('components/engagement/survey/ready-to-send.tsx'))->toContain('text-kpi');
});

it('writes no type step of the climate survey in rem or px by hand', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles('components/engagement/survey') as $file) {
        if (preg_match('/text-\[[\d.]+(?:rem|px)\]/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([]);
});

it('gives the full Humi page its breadcrumb', function (): void {
    expect(listeningSource('pages/assistant/index.tsx'))->toContain("breadcrumbs: [{ title: 'Humi' }]");
});

// Every page has its h1: Humi's header says its name in an h2 of the panel's chat, so the page names itself for a reader.
it('titles the full Humi page with an h1', function (): void {
    expect(listeningSource('pages/assistant/index.tsx'))->toContain('<h1 className="sr-only">Humi</h1>');
});

// small, meta and caption are not used in the climate survey: an eyebrow or a hint reads in body, without capitals.
it('reads the climate survey at 16 px or more', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles('components/engagement/survey') as $file) {
        if (preg_match('/(?<![\w:-])text-(?:xs|sm|meta|caption)(?![\w-])/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([]);
});

// The public channel of complaints reads like the person's portal, at 16 px (its notices are Notice `portal`): its hints,
// errors and dates in body, never small, meta or caption, and its field errors at 16 px too.
it('reads the public channel of complaints at 16 px or more', function (): void {
    $offenders = [];

    foreach ([...frontendSourceFiles('components/complaints-public'), ...frontendSourceFiles('pages/complaints-public')] as $file) {
        $source = (string) file_get_contents((string) $file);

        if (preg_match('/(?<![\w:-])text-(?:xs|sm|meta|caption)(?![\w-])/', $source) === 1
            || substr_count($source, '<InputError') !== preg_match_all('/<InputError\b[^>]*className="text-base"/', $source)) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([]);
});

// Focus (design-system.md, «Foco»): 2 px in ring, 2 px apart, or inward inside a box that clips (FrameScaleTest). An
// outline of 2 px with no offset hugs the control and reads as a border: Humi and the policy of the portal drew it so.
it('sets every focus outline of the listening screens 2 px apart or inward', function (): void {
    $offenders = [];

    foreach (['assistant', 'campaigns', 'results', 'engagement', 'complaints', 'complaints-public', 'disclosure'] as $module) {
        foreach (frontendSourceFiles('components/'.$module) as $file) {
            foreach (file((string) $file) ?: [] as $line) {
                if (preg_match('/focus(?:-visible|-within)?:outline-2/', $line) === 1
                    && preg_match('/outline-offset-2/', $line) !== 1) {
                    $offenders[] = $file->getFilename();
                }
            }
        }
    }

    expect(array_values(array_unique($offenders)))->toBe([]);
});
