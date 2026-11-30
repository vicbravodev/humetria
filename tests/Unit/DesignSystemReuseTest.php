<?php

declare(strict_types=1);

/*
 * A piece of the design system is used, not copied: a copy drifts (another size, another radius) and a fix to the
 * piece never reaches it. Each case names the markup that gives a copy away and the component that replaces it.
 */

/** @return list<string> the files under resources/js, outside the shadcn primitives (components/ui) and, unless `$pieces`, components/humetria, whose source matches */
function filesCopying(string $pattern, bool $pieces = false): array
{
    $found = [];
    $files = frontendSourceFiles();

    foreach ($files as $file) {
        if (($pieces || ! str_contains((string) $file, '/components/humetria/'))
            && ! str_contains((string) $file, '/components/ui/')
            && preg_match($pattern, (string) file_get_contents((string) $file)) === 1) {
            $found[] = $file->getFilename();
        }
    }

    sort($found);

    return $found;
}

it('draws an icon in its tile with IconTile', function (): void {
    // Whatever sits between the fill and the text: the result of Figura 1 drew its tile with a size of text in between.
    expect(filesCopying('/size-10 (?:shrink-0 )?items-center justify-center rounded-lg bg-accent (?:[^"\'\n]* )?text-primary/'))->toBe([]);
});

it('draws the icon before the title of a card with IconTile, not a smaller tile of its own', function (): void {
    expect(filesCopying('/size-9 (?:shrink-0 )?items-center justify-center rounded-\[10px\]/'))->toBe([]);
});

it('answers a screen and heads a row with ToneTile and IconTile, not a tile of its own', function (): void {
    // 36, 56, 80 and 96 px squares and circles drew the answer of a screen (a mark taken, a state, a verdict) and the icon of
    // a row. Only the check that confirms a QR read stays apart, floating over the live camera and not on the page, and the
    // landing, another family of design.
    expect(array_values(array_diff(
        filesCopying('/size-(?:9|12|14|16|20|24|\[\d+px\]) (?:shrink-0 )?(?:animate-in )?items-center justify-center rounded-(?:full|lg|xl|2xl) (?:[^"\'\n]* )?bg-(?:accent|muted|warning|primary|risk)/'),
        ['qr-viewfinder.tsx', 'demo-next-steps.tsx'],
    )))->toBe([]);
});

it('draws a person or a company before any picture with Initials, not a circle of its own', function (): void {
    expect(filesCopying('/\{initials\(/'))->toBe([]);
});

it('draws a card with the card utility of app.css, as pantallas does with .card', function (): void {
    expect(filesCopying('/rounded-xl border bg-card/'))->toBe([]);
});

it('holds a form in a dialog with the FormDialog of the design system, not a copy of it', function (): void {
    expect(filesCopying('/export default function FormDialog\\b/'))->toBe([]);
});

it('holds the width of a chosen label with SteadyText, not a copy of its invisible twin', function (): void {
    expect(filesCopying('/after:content-\\[attr\\(data-label\\)\\]/'))->toBe([]);
});

it('opens the actions of a row with RowMenu, not a dropdown of its own', function (): void {
    // An item that opens its own dialog sets it open on select; a group apart (the restrictions of a company) is `apart`.
    expect(filesCopying('/data-\[state=open\]:bg-accent data-\[state=open\]:text-foreground|<Ellipsis\b/'))->toBe([]);
});

it('says what needs a look with Notice, not a sand box of its own', function (): void {
    expect(array_values(array_diff(filesCopying('/rounded-(?:lg|xl) bg-warning (?:p|px)-/'), [
        // A message under a field or inside a question, not a notice of the page.
        'checklist-question.tsx',
        'org-edit-message.tsx',
        'schedule-warnings.tsx',
        // Humi says it in its own chat; a figure in sand is a tile, not a notice.
        'humi-failure.tsx',
        'launch-figures.tsx',
    ])))->toBe([]);
});

it('draws a key of the keyboard with Kbd, not a kbd of its own', function (): void {
    // The palette, its search, its results and the top bar drew their keys by hand, from 18 to 20 px and in two radii.
    expect(filesCopying('/<kbd\\b/'))->toBe([]);
});

it('prints a page with PrintButton, not a button of its own', function (): void {
    expect(filesCopying('/onClick=\{\(\) => window\.print\(\)\}/'))->toBe([]);
});

it('names what PrintButton prints, with a verb and its object', function (): void {
    // «Imprimir» alone says no object (design-system.md, «Voz y texto»): «Imprimir el reporte».
    expect(filesCopying('/<PrintButton\\b[^>]*label="Imprimir"/'))->toBe([]);
});

it('says the state of something with Badge, not a pill of its own', function (): void {
    // A pill of 20 to 26 px with its fill, whatever sits between its classes: a state is a Badge, a count is Badge `count`.
    expect(filesCopying('/^(?=[^\n]*(?<![\w:-])rounded-(?:full|md)(?![\w-]))(?=[^\n]*(?<![\w:-])bg-(?:accent|primary|secondary|warning|card|muted|risk-\S+)(?![\w-]))(?=[^\n]*(?<![\w:-])px-(?:1\.5|2|2\.5)(?![\w.-]))(?=[^\n]*(?<![\w:-])(?:py-0\.5|py-\[3px\]|h-5|h-6|h-\[26px\]|leading-[456]|text-sm)(?![\w-]))(?![^\n]*(?:hover:|min-h-))/m'))->toBe([]);
});

it('keeps Badge at its 26 px and 13 px, never resized by its caller', function (): void {
    // A Badge shrunk to 20 px and 12 or 13 px by hand (Badge.md). Only a Badge that wraps a long label grows its height.
    expect(filesCopying('/<Badge\\b[^>]*className="[^"]*(?<![\\w:-])(?:h-\\d|px-|text-(?:xs|sm|caption|base))/'))->toBe([]);
});

it('switches the views of a list with CountTabs, not a track of its own', function (): void {
    // Links when the view lives in the address; buttons with their panel (`views`) when it switches inside the page.
    expect(filesCopying('/rounded-(?:\[10px\]|lg) border bg-muted p-\[3px\]|role="tablist"/'))->toBe([]);
});

it('draws progress against a target with ProgressBar, not a bar of its own', function (): void {
    // The deadline of a complaint that is due takes ProgressBar's urgent tone.
    expect(filesCopying('/h-(?:1\.5|2) overflow-hidden rounded-full bg-(?:track|muted)/'))->toBe([]);
});

it('raises what a portal task asks for with BottomSheet, not a sheet from the bottom of its own', function (): void {
    expect(array_values(array_diff(filesCopying('/<SheetContent\s+side="bottom"/'), [
        // Not a portal task: the panel's decision on a request, on a phone, whose DecisionPanel brings its own title and
        // reads in the panel's sizes, not the portal's 16 px.
        'requests-workspace.tsx',
    ])))->toBe([]);
});

it('rounds the top of every sheet from the bottom with radius-xl, the largest of the scale', function (): void {
    expect(filesCopying('/rounded-t-(?:2xl|3xl)/'))->toBe([])
        ->and((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/humetria/phone-sheet.tsx'))->toContain('rounded-t-xl');
});

it('numbers a step with StepNumber, not a circle of its own', function (): void {
    // A number in its circle or square, the place of a step in a list (`{index + 1}`, or a `number` passed down, as the
    // tasks of the Comisión did); a source cited by Humi is a plain number inside its chip, not a step.
    expect(array_values(array_filter(
        filesCopying('/<span\b[^>]*(?:justify-center|place-items-center)[^>]*>\s*\{(?:\w+ \+ 1|number)\}\s*<\/span>/'),
        fn (string $file): bool => ! in_array($file, ['demo-next-steps.tsx', 'film-chapters.tsx', 'how-it-works-step.tsx', 'privacy-notice-article.tsx', 'tool-page-step.tsx', 'steps-diagram.tsx'], true),
    )))->toBe([]);
});

it('keeps the look of a step number inside StepNumber and EmptyState', function (): void {
    expect(filesCopying("~from '@/lib/step-number'~"))->toBe([]);
});

it('draws the first steps of an empty tool with the steps of EmptyState, not a dashed box of its own', function (): void {
    expect(filesCopying('/border-dashed bg-card/'))->toBe([]);
});

it('turns the pages of a list with Pagination, also when its pages have no address', function (): void {
    // A nav of pages of its own (the thread of a followed complaint, a POST with its key, drew one) names itself
    // «Páginas de…»; Pagination takes that label and `onPage` for a list without addresses.
    expect(filesCopying('/aria-label="Páginas de/'))->toBe([]);
});

it('shows what was chosen, with its «Quitar», as ChosenChip, not a chip of its own', function (): void {
    expect(filesCopying('/<li\b[^>]*rounded-full bg-accent/'))->toBe([]);
});

it('frames a public page (survey, channel, a link that does not open) with PublicFrame, not a frame of its own', function (): void {
    // A whole page with Humetría's seal at its foot is a frame. Besides PublicFrame, only these draw one: the person's portal
    // (PersonFrame), Marcar with no network, where there is no Inertia (OfflineFrame), and the QR screen of a tablet on a wall.
    expect(array_values(array_diff(
        // The seal drawn with the Logo or the Seal, or written by hand («hecho con humetría»), as the page of the people did.
        filesCopying('/^(?=[\\s\\S]*min-h-dvh)(?=[\\s\\S]*(?:kind="seal"|<Seal\\b|hecho con))/'),
        // The careers pages of a company (Reclutamiento) are its public face, indexed by Google for Jobs: the vacancies span
        // the page and the header carries the way to apply, with the candidates' privacy notice at its foot. The access screens
        // (AuthSplitLayout) are the panel's door, not a public page: a company's own sign-in wears the seal at their foot.
        ['auth-split-layout.tsx', 'careers-shell.tsx', 'kiosk-screen.tsx', 'offline-frame.tsx', 'person-frame.tsx', 'public-frame.tsx'],
    )))->toBe([]);
});

it('marks a chosen option with a piece of the design system, not a card of its own', function (): void {
    // The chosen card (2 px border in primary, accent fill, weight 500) is drawn by the five pieces of the design system
    // that share its look in lib/option-card.ts: OptionCard, OptionCardGroup, OptionRows, ChoiceField and PillChoice. A
    // border in primary on a checked input outside them is a copy, `has-[input…:checked]` too. These others are not an
    // option of a form drawn as a card. The pieces of components/humetria are looked at too: a piece that draws an option
    // of its own (the dossier of an inspection did) drifts from the five as much as a module does.
    expect(array_values(array_diff(
        filesCopying('/(?:has|peer)-checked:border-primary|has-\[input(?:\[[^\]]*\])?:checked\]:border-primary|border-2 border-primary bg-accent/', true),
        [
            // The look itself, shared by OptionCard and OptionCardGroup.
            'option-card.ts',
            // A button, not an option: the next mark of Marcar, and a template that fills the schedule form.
            'punch-every-step.tsx',
            'schedule-templates.tsx',
            // The row of Figura 1 that applies to the position, marked in a result that is read, not chosen.
            'figure-one-result.tsx',
            // The landing draws its own pills, outside the panel.
            'demo-pill.tsx',
            // The surveys have their own pieces: SurveyQuestion (NOM-035) and the 0 to 10 scale of clima, filled in primary,
            // drawn the same in a custom survey (a module does not import another's piece).
            'survey-question.tsx',
            'recommend-question.tsx',
            'recommend-answer.tsx',
        ],
    )))->toBe([]);
});

it('keeps the look of a chosen card inside the five pieces that draw an option', function (string $piece): void {
    // lib/option-card.ts holds the classes of the five pieces; a module that imports them draws a card of its own again,
    // and a piece that writes the chosen look by hand drifts from the others (another padding, another weight).
    $source = (string) file_get_contents(dirname(__DIR__, 2)."/resources/js/components/humetria/{$piece}.tsx");

    expect(filesCopying("~from '@/lib/option-card'~"))->toBe([])
        ->and($source)->toContain("from '@/lib/option-card'")
        ->and($source)->not->toContain('has-checked:border-primary')
        ->and($source)->not->toMatch('/(?:px|py)-\[\d+px\]/');
})->with(['option-card', 'option-card-group', 'option-rows', 'choice-field', 'pill-choice']);

/** @return list<string> the files of a module (its pages and its components) that write a page title of their own, an h1 in text-h1 (or text-3xl by hand), instead of PageHeader */
function pageTitlesOfTheirOwn(string $module): array
{
    $found = [];

    foreach (['pages/'.$module, 'components/'.$module] as $directory) {
        if (! is_dir(dirname(__DIR__, 2).'/resources/js/'.$directory)) {
            continue;
        }

        foreach (frontendSourceFiles($directory) as $file) {
            // Not a panel page, so not PageHeader: the setup flow (SetupFrame) and its verdicts, the dossier that is
            // printed for an inspection with its several lines of data, the statement of a person's leave printed whole, the
            // cover of the NOM-035 report (report-title, h1 on a phone), and «Todo al día», a state with its own seal.
            $notAPanelPage = [
                'components/telework/applies-intro.tsx',
                'components/telework/applies-no.tsx',
                'components/telework/applies-yes.tsx',
                'components/disclosure/policy-write-review.tsx',
                'components/telework/write-review.tsx',
                'components/telework/dossier-header.tsx',
                'components/seating/dossier-header.tsx',
                'components/tenancy/route-done.tsx',
                'pages/tenancy/applies.tsx',
                'pages/tenancy/nom035-dossier.tsx',
                'components/leave/statement-sheet.tsx',
                'components/results/report-header.tsx',
                'pages/tenancy/onboarding.tsx',
            ];

            if (! in_array($directory.'/'.$file->getFilename(), $notAPanelPage, true)
                && preg_match('/<h1\b[^>]*\btext-(?:3xl|h1)\b/', (string) file_get_contents((string) $file)) === 1) {
                $found[] = $directory.'/'.$file->getFilename();
            }
        }
    }

    sort($found);

    return $found;
}

it('titles every panel page of a module with PageHeader, not a header of its own', function (string $module): void {
    expect(pageTitlesOfTheirOwn($module))->toBe([]);
})->with(fn (): array => array_map(
    basename(...),
    glob(dirname(__DIR__, 2).'/resources/js/pages/*', GLOB_ONLYDIR) ?: [],
));

// Jerarquía por pantalla (design-system.md, «Composición y espacio»): at most three KPIs on a screen; whatever else the
// screen counts goes below them, a click away, without the kpi step.
it('shows at most three KPIs on a screen', function (): void {
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $count = preg_match_all('/<(?:KpiCard|OverviewCard|ReportKpi)\b/', (string) file_get_contents((string) $file));

        if (! str_contains((string) $file, '/components/humetria/') && $count > 3) {
            $offenders[] = $file->getFilename().": {$count}";
        }
    }

    expect($offenders)->toBe([]);
});

it('says who may see something confidential with Notice in its confidential tone, not a box of its own', function (): void {
    // The lock above the cases of a complaint and above who needs care of Guía I: Notice `confidential`, the lock in primary.
    expect(filesCopying('/<Lock aria-hidden className="size-\[18px\]/'))->toBe([])
        ->and((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/complaints/confidential-banner.tsx'))->toContain('tone="confidential"')
        ->and((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/results/confidential-banner.tsx'))->toContain('tone="confidential"');
});

it('draws the stages of a complaint with StageBar, not segments of its own', function (): void {
    expect((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/complaints/case-steps.tsx'))
        ->toContain("from '@/components/humetria/stage-bar'")
        ->not->toContain("'bg-primary' : 'bg-track'");
});

it('heads every table on muted, save the heat map of a climate survey', function (): void {
    // Table.md: the header of the map of groups reads over the colored cells, on the card, so a muted band would be a third
    // tone next to the scale of the cells. No other table leaves its header transparent.
    expect(filesCopying('/<TableHead\b[^>]*\bbg-transparent\b/'))->toBe(['group-map-table.tsx']);
});

// A note that informs (an icon and a sentence on accent or muted) is Notice in its info tone (Alert.md): drawn by hand it
// came in two radii, five paddings from 12 to 24 px and icons of 16 or 20 px in three colors.
it('says what to know with Notice in its info tone, not a box of accent or muted of its own', function (): void {
    expect(filesCopying('/rounded-(?:lg|xl) bg-(?:accent|muted)(?: [^"\'\n]*)? (?:p|px)-[\d.]+(?: [^"\'\n]*)?["\'\n]\s*>\s*<[A-Z]\w*\s+aria-hidden/'))->toBe([]);
});

it('writes each note of the app that informs with Notice', function (string $path): void {
    expect((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/'.$path))->toContain('<Notice');
})->with([
    'complaints/designate-dialog.tsx', 'disclosure/ack-centers-card.tsx', 'assistant/humi-empty-state.tsx',
    'disclosure/portal-confirmed.tsx', 'results/referral-told-field.tsx', 'organization/employee-form-fields.tsx',
    'attendance/policy-preview.tsx', 'compensation/negotiation-tip.tsx', 'compensation/benefit-cost-aside.tsx',
    'organization/import-default-center.tsx', 'attendance/week-heading.tsx', 'attendance/qr-denied.tsx',
    'attendance/offline-queue-count.tsx', 'attendance/punch-problem-view.tsx', 'leave/statement-sheet.tsx',
    'telework/checklist-intro.tsx', 'telework/applies-intro.tsx', 'seating/measures-rule-line.tsx',
    'seating/assessment-lead.tsx', 'seating/portal-acknowledgment.tsx', 'tenancy/applies-result.tsx',
    'worker-access/status-line.tsx',
]);

it('gives Notice an info tone, documented in Alert.md and among the pieces', function (): void {
    $root = dirname(__DIR__, 2);

    expect((string) file_get_contents($root.'/resources/js/components/humetria/notice.tsx'))->toContain("'info'")
        ->and((string) file_get_contents($root.'/docs/design-system/componentes/Alert.md'))->toContain('tone="info"')
        ->and((string) file_get_contents($root.'/docs/design-system/design-system.md'))->toContain('`tone="info"`');
});

// What a person said, in their words (a comment, a case, a reason, an accident), is one quote (design-system.md, «Piezas»):
// Quote, a 2 px border in `border` and a 16 px indent in body. By hand it came in four borders, two indents and two leadings.
it('quotes what a person said with Quote, not a blockquote of its own', function (): void {
    expect(filesCopying('/<blockquote\b/'))->toBe([])
        ->and((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/humetria/quote.tsx'))->toContain('border-l-2 border-border pl-4')
        ->and((string) file_get_contents(dirname(__DIR__, 2).'/docs/design-system/design-system.md'))->toContain('| Lo que dijo una persona | `Quote` |');
});

/** @return list<string> the files of the person's portal and of the public pages (the survey, the channel, the page of the people) */
function portalFiles(): array
{
    $root = (string) realpath(dirname(__DIR__, 2).'/resources/js');
    $found = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen($root) + 1);

        if (preg_match('#(?:^|/)portal-|/portal/|^(?:components|pages)/(?:complaints-public|disclosure-public)/#', $path) === 1
            || preg_match('/<(?:WorkerFrame|PersonFrame|PublicFrame|OfflineFrame|WorkersShell)\b/', (string) file_get_contents((string) $file)) === 1) {
            $found[] = $path;
        }
    }

    sort($found);

    return $found;
}

// The portal and the public pages read at 16 px (design-system.md, «Portal de la persona trabajadora»): a list of theirs
// turns its pages with Pagination `portal`, at 16 px with 48 px buttons, not the panel's 14 px.
it('turns the pages of a list of the portal with Pagination portal', function (): void {
    $root = dirname(__DIR__, 2).'/resources/js/';
    $offenders = [];

    foreach (portalFiles() as $path) {
        preg_match_all('#<Pagination\b(?:[^/]|/(?!>))*/>#', (string) file_get_contents($root.$path), $calls);

        foreach ($calls[0] as $call) {
            if (preg_match('/\bportal\b/', $call) !== 1) {
                $offenders[] = $path;
            }
        }
    }

    expect(portalFiles())->toContain('pages/leave/portal-team.tsx', 'components/complaints-public/follow-up-thread.tsx')
        ->and(array_values(array_unique($offenders)))->toBe([]);
});

it('shows how far a flow went with FlowProgress, not segments of its own', function (): void {
    // The sections of a NOM-035 survey drew one segment each, by hand, beside the bar every other flow draws.
    expect(filesCopying('/^(?=[^\n]*(?<![\w:-])flex-1(?![\w-]))(?=[^\n]*(?<![\w:-])rounded-full(?![\w-]))(?=[^\n]*(?<![\w:-])h-(?:1|1\.5|2)(?![\w.-]))/m'))->toBe([])
        ->and((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/campaigns/survey/section-progress.tsx'))->toContain('<FlowProgress');
});

it('fills how much of a few steps something reached with StageBar, not dots of its own', function (): void {
    // The evidence of a day in the attendance report drew three dots of 6 px, filled in primary on track, by hand: the
    // segments of StageBar say the same (done, pending), as the stages of a route and of a complaint do.
    expect(filesCopying('/^(?=[^\n]*(?<![\w:-])size-(?:1|1\.5|2)(?![\w.-]))(?=[^\n]*(?<![\w:-])rounded-full(?![\w-]))(?![^\n]*(?:before|after):)/m'))->toBe([])
        ->and((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/attendance/report-evidence.tsx'))->toContain('<StageBar');
});

it('marks what is done or missing with StepNumber, CircleCheck and CircleDashed, not a circle of its own', function (): void {
    // A check in a filled circle (a step taken, a thing ready, a promise of a poster) is StepNumber `done` in a numbered
    // list and CircleCheck in primary in a list without numbers; what is missing, CircleDashed (design-system.md, «El
    // número de un paso»). By hand they came in 24, 28 and 52 px, with their check from 14 to 26 px.
    expect(array_values(array_diff(
        filesCopying('/rounded-full[^<]*(?:<span[^>]*>[^<]*<\/span>[^<]*)?<Check\b/', true),
        [
            // The check that confirms a QR read, floating over the live camera and not on the page.
            'qr-viewfinder.tsx',
            // The node of a stage of a route, a piece of its own on the line that joins the stages: 44 px and, where the
            // center is, ringed with a halo of 5 px in accent (boards V2-Ruta-N037 and V2-Ruta-Silla), neither of them a
            // size or a tone of StepNumber.
            'route-stage.tsx',
            // The landing draws its own marks, another family of design outside the panel.
            'inspection-line.tsx',
            'results-visual.tsx',
        ],
    )))->toBe([])
        ->and(array_values(array_diff(
            filesCopying('/rounded-full[^"\'\n]*border-dashed|border-dashed[^"\'\n]*rounded-full/', true),
            [
                // The place of Initials while there is nobody yet: an invitation not accepted (its envelope inside) and a
                // kind of complaint no one receives. An empty avatar of 32 px, not a mark of a list.
                'member-invitation-row.tsx',
                'coverage-receivers.tsx',
            ],
        )))->toBe([]);
});

// A block inside a card, a side panel, a dialog or a form (a box with its check and its explanation, a group of fields, a
// figure with its label, a link to copy) is one shape (design-system.md, «Dentro de una tarjeta»): `rounded-lg border p-4`,
// 10 px and 16 px, less than the card's 14 px and 24 px, so it reads as part of it and not as a card inside a card, on
// `bg-card`, `bg-muted` (what is read apart: a preview, a form of its own) or `bg-accent` (a link to share). By hand it came
// in 10 and 14 px, 12, 16 and 20 px and with no fill.
const INNER_BLOCK_EXCEPTIONS = [
    // Not a block of a card: the card at the foot of the sidebar, on the sidebar's surface and 232 px wide.
    'components/next-obligation-card.tsx',
    // A node of the org chart, a fixed 216 × 72 px drawn on the canvas of the chart.
    'components/organization/org-company-node.tsx',
    // What floats over the page, fixed at its top: not inside anything.
    'components/humetria/new-version-banner.tsx',
];

it('draws every block inside a card, a panel or a form in one shape', function (): void {
    $root = (string) realpath(dirname(__DIR__, 2).'/resources/js');
    $offenders = [];

    foreach (frontendSourceFiles() as $file) {
        $path = substr((string) $file, strlen($root) + 1);

        if (str_starts_with($path, 'components/ui/') || str_starts_with($path, 'components/landing/') || str_starts_with($path, 'components/blog/')
            || in_array($path, INNER_BLOCK_EXCEPTIONS, true)) {
            continue;
        }

        preg_match_all('/^(?=[^\n]*(?<![\w:-])rounded-(?:lg|xl)(?![\w-]))(?=[^\n]*(?<![\w:-])border(?![\w-]))(?=[^\n]*(?<![\w:-])p-(?:3|3\.5|4|5)(?![\w.-]))[^\n]*$/m', (string) file_get_contents((string) $file), $lines);

        foreach ($lines[0] as $line) {
            if (preg_match('/(?<![\w:-])rounded-lg(?![\w-])/', $line) !== 1
                || preg_match('/(?<![\w:-])p-4(?![\w.-])/', $line) !== 1
                || preg_match('/(?<![\w:-])bg-(?:card|muted|accent)(?![\w\/-])/', $line) !== 1) {
                $offenders[] = $path.': '.trim($line);
            }
        }
    }

    expect($offenders)->toBe([])
        ->and((string) file_get_contents(dirname(__DIR__, 2).'/docs/design-system/design-system.md'))->toContain('**Bloque interno:**');
});

it('keeps only inner block exceptions that still draw a box of their own', function (string $path): void {
    expect((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/'.$path))->toMatch('/rounded-(?:lg|xl)[^"\'\n]*border/');
})->with(INNER_BLOCK_EXCEPTIONS);

it('pads a card at 24 px, also the figures of the verdict of a raise and the person the phone is centered on', function (string $path): void {
    expect((string) file_get_contents(dirname(__DIR__, 2).'/resources/js/components/'.$path))->toContain('p-6')
        ->not->toMatch('/(?<![\w:-])p-[45](?![\w.-])/');
})->with(['compensation/report-figure.tsx', 'organization/org-mobile-person.tsx', 'compensation/report-fixed-tip.tsx']);

it('writes a field for pesos with PesosInput: «$» before the number and «MXN» after it', function (): void {
    expect(filesCopying('/<InputGroupText[^>]*>\$<\/InputGroupText>/'))->toBe([]);
});

it('lets the field of pesos say the currency, never «(pesos)» in its label', function (): void {
    expect(filesCopying('/\(pesos\b/'))->toBe([]);
});
