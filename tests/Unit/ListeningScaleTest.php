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
    // A state is Badge, and risk-* is never the traffic light of something that is not a risk (design-system.md, «Color»).
    'Humi status in the tones of risk' => ['components/assistant/humi-status-card.tsx', 'riskLabel'],
    'Humi status pill drawn by hand' => ['components/assistant/humi-status-card.tsx', 'py-[3px]'],
    // Motion confirms, never decorates: the launcher answers the press, as the one of the first steps.
    'Humi launcher grows on hover' => ['components/assistant/humi-launcher.tsx', 'hover:scale-105'],
    // A box to tick is Checkbox, 20 px in a row of 44 (Checkbox.md), not a native box tinted in primary.
    'publish policy native checkbox' => ['components/disclosure/publish-dialog.tsx', 'accent-primary'],
    'publish results native checkbox' => ['components/disclosure/publish-results-button.tsx', 'accent-primary'],
    'share includes native checkbox' => ['components/disclosure/share-includes.tsx', 'accent-primary'],
    'referral record native checkbox' => ['components/results/referral-record-fields.tsx', 'accent-primary'],
    // The chosen option is the border of 2 px in primary, the accent and 500, not a solid primary button pressed.
    'campaign deadline pressed in solid primary' => ['components/campaigns/deadline-step.tsx', 'aria-pressed'],
    'survey deadline pressed in solid primary' => ['components/engagement/deadline-step.tsx', 'aria-pressed'],
    'Humi choice pressed in solid primary' => ['components/assistant/humi-choices-card.tsx', 'aria-pressed'],
    // Alert.md: no side stripe of color; the icon or a Badge says it.
    'before the channel side stripe' => ['components/complaints/before-card.tsx', 'border-l-4'],
    // 14 px reads in 14/20 (text-sm); the phone title of the report in h1, not 36/44 by hand.
    'report incises leading of 22' => ['components/results/report-incises.tsx', 'leading-[22px]'],
    'risk scale leading of 22' => ['components/results/risk-scale.tsx', 'leading-[22px]'],
    'diverging row leading of 22' => ['components/results/diverging-row.tsx', 'leading-[22px]'],
    'report title on the phone in 36 px' => ['components/results/report-header.tsx', 'max-md:text-4xl'],
    'report title on the phone leading of 44' => ['components/results/report-header.tsx', 'max-md:leading-[44px]'],
    // The columns of a page stand 32 px apart (gap-8), as the panel, the route and the console; cards of a grid, 16 px.
    'dissemination columns 24 px apart' => ['pages/disclosure/dissemination.tsx', 'grid items-start gap-6'],
    'complaint columns 24 px apart' => ['pages/complaints/show.tsx', 'grid items-start gap-6'],
    'open channel columns 24 px apart' => ['components/complaints/channel-open.tsx', 'grid items-start gap-6'],
    'screenings columns 24 px apart' => ['pages/results/screenings.tsx', 'grid items-start gap-6'],
]);

it('says the state of a norm in Humi with Badge and ticks a box with Checkbox', function (string $path, string $piece): void {
    expect(listeningSource($path))->toContain($piece);
})->with([
    ['components/assistant/humi-status-card.tsx', '<Badge'],
    ['components/assistant/humi-launcher.tsx', 'active:scale-[0.97]'],
    ['components/disclosure/publish-dialog.tsx', '<Checkbox'],
    ['components/disclosure/publish-results-button.tsx', '<Checkbox'],
    ['components/disclosure/share-includes.tsx', '<Checkbox'],
    ['components/results/referral-record-fields.tsx', '<Checkbox'],
    ['components/results/report-header.tsx', 'max-md:text-h1'],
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
        if (preg_match('/(?<![\w-])text-(?:xs|sm|meta|caption)(?![\w-])/', (string) file_get_contents((string) $file)) === 1) {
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

        if (preg_match('/(?<![\w-])text-(?:xs|sm|meta|caption)(?![\w-])/', $source) === 1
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

/** @return list<string> the portal screens of NOM-035, climate and disclosure, and the components only they draw */
function listeningPortalScreens(): array
{
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $files = [];

    foreach (['pages/results', 'pages/disclosure', 'pages/engagement', 'components/disclosure', 'components/engagement/portal'] as $directory) {
        foreach (frontendSourceFiles($directory) as $file) {
            $path = substr((string) $file, strlen($root) + 1);

            if (str_starts_with($file->getFilename(), 'portal-') || str_starts_with($path, 'components/engagement/portal/')) {
                $files[] = $path;
            }
        }
    }

    sort($files);

    return $files;
}

// The person's portal reads at 16 px (design-system.md, «Portal de la persona trabajadora»): no small, meta or caption,
// its title in title-portal and not the h1 of PageHeader, its pages of a list with Pagination `portal` and its big
// buttons in lead. A panel piece it borrows reads at the portal's size with its `portal` flag.
it('reads the portal screens of NOM-035, climate and disclosure at 16 px', function (): void {
    $offenders = [];

    foreach (listeningPortalScreens() as $path) {
        $source = listeningSource($path);

        if (preg_match('/(?<![\w-])text-(?:xs|sm|meta|caption)(?![\w-])/', $source) === 1
            || str_contains($source, '<PageHeader')
            || str_contains($source, 'text-lg font-semibold')
            || substr_count($source, '<Pagination') !== preg_match_all('/<Pagination\b[^>]*\bportal\b/', $source)) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

it('reads the panel pieces the manager\'s feedback borrows at the portal\'s size', function (): void {
    expect(listeningSource('pages/engagement/portal-feedback.tsx'))
        ->toMatch('/<ManagerItems\s+portal\b/')
        ->toMatch('/<HighlightsCard\s+portal\b/')
        ->toMatch('/<SummaryThemes\s+portal\b/')
        ->toContain('text-title-portal');
});

// «Partes de un reporte largo» (design-system.md): the parts of the NOM-035 report in the panel are SectionTabs, as in the
// compensation report and the report by a link, not links of their own (40 px, a hover fill and no focus).
it('jumps to the parts of the report in the panel with SectionTabs', function (): void {
    expect(listeningSource('components/results/report-bar.tsx'))
        ->toContain('<SectionTabs')
        ->not->toContain('<a');
});
