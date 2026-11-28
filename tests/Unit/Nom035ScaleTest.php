<?php

declare(strict_types=1);

/*
 * The NOM-035 screens (survey, results, report, intervention program and dissemination) speak the scale of the design
 * system (docs/design-system/design-system.md, «Tipografía» and «Espacio, forma y profundidad»): the survey reads in
 * title-portal, question and body-lg; the report's sections in h2 and its captions in caption; radii, shadows and the
 * report's logo by their tokens. Each case names the file and what it wrote by hand.
 */

function nom035Source(string $path): string
{
    return (string) file_get_contents(__DIR__.'/../../resources/js/components/'.$path);
}

it('writes the NOM-035 screens with the scale of the design system', function (string $path, string $byHand): void {
    expect(nom035Source($path))->not->toContain($byHand);
})->with([
    'survey intro title in 26/34 by hand' => ['campaigns/survey/guide-intro.tsx', 'text-[1.625rem]'],
    'survey thanks title in 26/34 by hand' => ['campaigns/survey/survey-done.tsx', 'text-[1.625rem]'],
    'survey intro instruction and button in 17 px' => ['campaigns/survey/guide-intro.tsx', 'text-[1.0625rem]'],
    'survey section instruction in 17 px' => ['campaigns/survey/survey-step.tsx', 'text-[1.0625rem]'],
    'survey paired question in 17 px' => ['campaigns/survey/survey-question.tsx', 'text-[1.0625rem]'],
    'survey options in 16/22 on a desktop' => ['campaigns/survey/survey-question.tsx', 'md:text-base'],
    'survey next button in 17 px' => ['campaigns/survey/survey-navigation.tsx', 'text-[1.0625rem]'],
    'survey sent button in 17 px' => ['campaigns/survey/guide-sent.tsx', 'text-[1.0625rem]'],
    'survey flow button in 17 px' => ['campaigns/survey/survey-flow.tsx', 'text-[1.0625rem]'],
    'survey next button radius' => ['campaigns/survey/survey-navigation.tsx', 'rounded-[10px]'],
    'survey start button radius' => ['campaigns/survey/guide-intro.tsx', 'rounded-[10px]'],
    'survey sent button radius' => ['campaigns/survey/guide-sent.tsx', 'rounded-[10px]'],
    'survey flow button radius' => ['campaigns/survey/survey-flow.tsx', 'rounded-[10px]'],
    'report section title in 28 px' => ['results/report-section.tsx', 'text-[28px]'],
    'report annex title in 28 px' => ['results/report-annex.tsx', 'text-[28px]'],
    'policy verdict in 28 px' => ['disclosure/policy-write-review.tsx', 'text-[28px]'],
    'work center title in 18/26' => ['campaigns/work-center-card.tsx', 'text-lg leading-[26px]'],
    'report caption in 12 px' => ['results/report-caption.tsx', 'text-xs'],
    'report caption tracked 0.06em' => ['results/report-caption.tsx', 'tracking-[0.06em]'],
    'report cover caption tracked 0.06em' => ['results/report-header.tsx', 'tracking-[0.06em]'],
    'report logo of 56 px' => ['results/report-header.tsx', 'CompanyMark className="h-14"'],
    'evaluation card with a shadow' => ['campaigns/campaign-card.tsx', 'shadow-xs'],
    'sending progress floats with the raised shadow' => ['campaigns/sending-progress.tsx', 'shadow-raised'],
    'public complaint card radius of 16' => ['disclosure/public-complaint-card.tsx', 'rounded-2xl'],
    'contact notice button painted by hand' => ['campaigns/contact-step.tsx', 'text-inherit'],
    // How many people a channel reaches is a fact of the draft, not a control: no chosen-option border, no false checkbox.
    'contact channel as a chosen option' => ['campaigns/contact-channel-row.tsx', 'border-2'],
    'contact channel with a false checkbox' => ['campaigns/contact-channel-row.tsx', '<Check'],
    'contact channel count in 12 px' => ['campaigns/contact-channel-row.tsx', 'text-xs'],
    'contact channel radius of 10 by hand' => ['campaigns/contact-channel-row.tsx', 'rounded-[10px]'],
    'share results blocks 28 px apart' => ['../pages/disclosure/share-results.tsx', 'gap-7'],
    // The sentence of a closed evaluation reads in body-lg (18/28): 24 px in 500 is no step of the scale.
    'closed summary sentence in 24/500' => ['campaigns/closed-summary.tsx', 'text-2xl font-medium'],
    // The outline of a square of the waffle stands 2 px off it, as every outline of the design system.
    'waffle square outline 1 px off' => ['results/waffle-chart.tsx', 'outline-offset-1'],
    // The eyebrow of the policy in the portal reads at 16 px, without capitals: only caption takes them.
    'portal policy eyebrow in 14 px tracked' => ['disclosure/portal-policy-intro.tsx', 'tracking-wide'],
]);

it('titles the survey screens in title-portal', function (string $path): void {
    expect(nom035Source($path))->toContain('text-title-portal');
})->with(['campaigns/survey/guide-intro.tsx', 'campaigns/survey/survey-done.tsx']);

it('lays the report out in cards with the card utility, not one of its own', function (string $path): void {
    expect(nom035Source($path))->not->toContain('rounded-lg border bg-card');
})->with([
    'results/report-kpi.tsx',
    'results/focus-card.tsx',
    'results/area-card.tsx',
    'results/report-summary.tsx',
    'results/report-domains.tsx',
    'results/report-incises.tsx',
    'results/report-annex.tsx',
    'results/risk-scale.tsx',
]);

// 17 px is `lead` (17/24) for a large button and `body-lg` (text-lg, 18/28) for reading; 26/34 is `title-portal`; a
// figure is `kpi`. No size of the survey is written in rem or px by hand.
it('writes no type step of the NOM-035 survey in rem by hand', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles('components/campaigns/survey') as $file) {
        if (preg_match('/text-\[[\d.]+(?:rem|px)\]/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([]);
});

// A chosen option turns to a 2 px border in primary and weight 500 (design-system.md, «Opción elegida»). These are
// checkboxes of a server form, with a hint per row in some: OptionCardGroup draws them, so the chosen state is the DS's.
it('marks a chosen option with the option cards of the design system', function (string $path): void {
    expect(nom035Source($path))
        ->toContain("from '@/components/humetria/option-card-group'")
        ->not->toContain('has-checked:');
})->with([
    'interventions/area-checklist.tsx',
    'interventions/copy-dialog.tsx',
    'disclosure/publish-dialog.tsx',
    'disclosure/covered-items-field.tsx',
]);

// The text of the survey never goes under 16 px (design-system.md, «Principios» and «Tipografía»): small, meta and caption
// are not used in it, so an eyebrow or a count reads in body and without capitals, which only caption takes.
it('reads the NOM-035 survey at 16 px or more', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles('components/campaigns/survey') as $file) {
        if (preg_match('/(?<![\w-])text-(?:xs|sm|meta|caption)(?![\w-])/', (string) file_get_contents((string) $file)) === 1) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([]);
});

it('writes the figure of a sent guide in kpi', function (): void {
    expect(nom035Source('campaigns/survey/guide-sent.tsx'))->toContain('text-kpi tabular-nums');
});

// A printed poster is read from a few steps away, like the cover of the report: its title is report-title (44/52), the
// large step of what is printed, not 40/46 written by hand.
it('titles a printed poster in report-title', function (string $path): void {
    expect(nom035Source($path))
        ->toContain('text-report-title')
        ->not->toContain('text-[40px]')
        ->not->toContain('leading-8')
        // Its sentence reads in body-lg: 20 px at 400 is no step of the scale.
        ->not->toContain('text-xl');
})->with(['disclosure/poster-sheet.tsx', 'complaints/poster-sheet.tsx']);

// Cards pad 24 px (p-6); fields of a form stand 16 to 24 px apart and blocks of a page 32 (design-system.md, «Composición
// y espacio»), on a phone too. 28 px (p-7, gap-7) is no step of that rhythm. Only text indented under its icon keeps a 28 px start: the
// detail of a section of the survey aside and Humi's invitation, which leaves room for its close button.
it('pads and spaces the listening and NOM-035 screens on the rhythm of the design system', function (): void {
    $offenders = [];
    $indents = ['survey-progress-aside.tsx', 'humi-invitation.tsx'];

    foreach (['campaigns', 'results', 'engagement', 'complaints', 'complaints-public', 'assistant', 'disclosure'] as $module) {
        foreach (['components/'.$module, 'pages/'.$module] as $directory) {
            if (! is_dir(__DIR__.'/../../resources/js/'.$directory)) {
                continue;
            }

            foreach (frontendSourceFiles($directory) as $file) {
                $source = (string) file_get_contents((string) $file);

                if ((! in_array($file->getFilename(), $indents, true)
                    && preg_match('/(?<![\w:-])(?:[a-z]+:)*(?:p|px|py|pt|pb|pl|pr|gap|gap-x|gap-y)-7(?![\w.-])/', $source) === 1)
                    // A card pads 24 px on every screen: not 16 or 20 on a phone, not 32 on a desktop; a row that unfolds, px-6.
                    || preg_match('/(?<![\w-])card(?![\w-])[^"\'`\n]*(?<![\w-])(?:[a-z]+:)?(?:p-(?:3|4|5|8)|px-(?:3|4|5))(?![\w.-])|(?<![\w-])(?:[a-z]+:)?(?:p-(?:3|4|5|8)|px-(?:3|4|5))(?![\w.-])[^"\'`\n]*(?<![\w-])card(?![\w-])/', $source) === 1) {
                    $offenders[] = $directory.'/'.$file->getFilename();
                }
            }
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});

// The page of the people (what the company informs each work center) is read by the workers on their phone, in the public
// frame: at 16 px like the portal and the channel of complaints, and its cards padded p-6.
it('reads the page of the people at 16 px, in cards of p-6', function (): void {
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $offenders = [];

    foreach ([...frontendSourceFiles('components/disclosure'), ...frontendSourceFiles('pages/disclosure-public')] as $file) {
        $path = substr((string) $file, strlen($root) + 1);
        $source = (string) file_get_contents((string) $file);

        if ((str_starts_with($file->getFilename(), 'public-') || $file->getFilename() === 'workers-shell.tsx' || str_starts_with($path, 'pages/'))
            && (preg_match('/(?<![\w-])text-(?:xs|sm|meta|caption)(?![\w-])/', $source) === 1
                || preg_match('/(?<![\w-])card\b[^"\']*(?<![\w:-])p-[45](?![\w.-])/', $source) === 1)) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});
