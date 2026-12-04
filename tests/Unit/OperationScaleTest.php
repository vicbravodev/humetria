<?php

declare(strict_types=1);

/*
 * The screens of attendance, leave, organization and compensation speak the scale of the design system
 * (docs/design-system/design-system.md, «Tipografía» and «Espacio, forma y profundidad»): captions in caption (500, 0.02em),
 * Figtree up to 600, the h1 at 30/38 and −0.01em, radii of 8, 10 and 14 px, cards in p-6 on the 4 px scale and without
 * shadow or stripe, a chosen option in 500, tokens without opacity, Lucide at its stroke and nothing that moves on its own.
 * Each case names the file and what it wrote by hand.
 */

function operationSource(string $path): string
{
    return (string) file_get_contents(__DIR__.'/../../resources/js/components/'.$path);
}

it('writes the operation screens with the scale of the design system', function (string $path, string $byHand): void {
    expect(operationSource($path))->not->toContain($byHand);
})->with([
    'report summary caption tracked 0.06em' => ['compensation/report-verdict.tsx', 'tracking-[0.06em]'],
    'report figure caption tracked 0.06em' => ['compensation/report-figure.tsx', 'tracking-[0.06em]'],
    'report years caption tracked 0.06em' => ['compensation/report-years.tsx', 'tracking-[0.06em]'],
    'report fixed tip caption tracked 0.06em' => ['compensation/report-fixed-tip.tsx', 'tracking-[0.06em]'],
    'compare distance caption tracked 0.06em' => ['compensation/compare-distance.tsx', 'tracking-[0.06em]'],
    'scenario name caption tracked 0.06em' => ['compensation/scenario-name-field.tsx', 'tracking-[0.06em]'],
    'scenario table proposal in 700' => ['compensation/report-scenario-table.tsx', 'font-bold'],
    'scenario table proposal on the accent at 40 %' => ['compensation/report-scenario-table.tsx', 'bg-accent/40'],
    'scenario cost card with a shadow' => ['compensation/scenario-cost-aside.tsx', 'shadow-raised'],
    'compare distance card with a shadow' => ['compensation/compare-distance.tsx', 'shadow-raised'],
    'compare distance card with a stripe' => ['compensation/compare-distance.tsx', 'border-l-4'],
    'org chart person with a shadow' => ['organization/org-mobile-person.tsx', 'shadow-raised'],
    'org chart person with a border of 2' => ['organization/org-mobile-person.tsx', 'border-2'],
    'import changes header on muted at 60 %' => ['organization/import-changes.tsx', 'bg-muted/60'],
    'leave statement h1 at 30/40' => ['leave/statement-sheet.tsx', 'leading-10'],
    'leave statement h1 tracked −0.015em' => ['leave/statement-sheet.tsx', 'tracking-[-0.015em]'],
    'leave import plan padding of 18' => ['leave/import-plan.tsx', 'py-[18px]'],
    'leave assignments padding of 22' => ['leave/assignment-table.tsx', 'p-[22px]'],
    'QR viewfinder radius of 24' => ['attendance/qr-viewfinder.tsx', 'rounded-3xl'],
    'QR check with a large shadow' => ['attendance/qr-viewfinder.tsx', 'shadow-lg'],
    'QR check with a stroke of 3' => ['attendance/qr-viewfinder.tsx', 'strokeWidth'],
    'QR status radius of 16' => ['attendance/qr-status-line.tsx', 'rounded-2xl'],
    'QR status with a large shadow' => ['attendance/qr-status-line.tsx', 'shadow-lg'],
    'QR denied on muted at 50 %' => ['attendance/qr-denied.tsx', 'bg-muted/50'],
    'kiosk code radius of 24' => ['attendance/kiosk-code-panel.tsx', 'rounded-3xl'],
    'kiosk code card with a shadow' => ['attendance/kiosk-code-panel.tsx', 'shadow-raised'],
    'kiosk status pulsing on its own' => ['attendance/kiosk-status.tsx', 'animate-pulse'],
    'week gate radius of 16' => ['attendance/week-gate.tsx', 'rounded-2xl'],
    'week heading note on muted at 50 %' => ['attendance/week-heading.tsx', 'bg-muted/50'],
    'punch done radius of 14 by hand' => ['attendance/punch-done.tsx', 'rounded-[14px]'],
    'punch offline radius of 14 by hand' => ['attendance/punch-offline-saved.tsx', 'rounded-[14px]'],
    'report confirmed padding of 18' => ['attendance/report-confirmed.tsx', 'py-[18px]'],
    'correction resolved padding of 18' => ['attendance/correction-resolved.tsx', 'py-[18px]'],
    'correction list item padding of 18' => ['attendance/correction-list-item.tsx', 'px-[18px]'],
    'correction type chosen in 600' => ['attendance/correction-type-field.tsx', 'peer-checked:font-semibold'],
    'report mark chosen in 600' => ['attendance/report-mark-field.tsx', 'peer-checked:font-semibold'],
    // The focus of the design system, never an underline in place of the outline.
    'leave request name focused with an underline' => ['leave/queue-row.tsx', 'outline-none'],
    // The clock of a mark takes the −0.01em of the figures and the leading of its step; the timeline of a week, the 4 px scale.
    'mark clock tracked −0.03em' => ['attendance/punch-done.tsx', 'tracking-[-0.03em]'],
    'mark clock leading of 52' => ['attendance/punch-done.tsx', 'leading-[52px]'],
    'week mark indent of 22' => ['attendance/week-mark.tsx', 'pl-[22px]'],
    'week mark dot 26 px down' => ['attendance/week-mark.tsx', 'before:top-[26px]'],
    'week mark dot of 9 px' => ['attendance/week-mark.tsx', 'before:size-[9px]'],
    'week mark leading of 22' => ['attendance/week-mark.tsx', 'leading-[22px]'],
    'week day indent of 22' => ['attendance/week-day.tsx', 'pl-[22px]'],
    'week day button indent of 22' => ['attendance/week-day.tsx', 'ml-[22px]'],
    // A row lines up with its fields, not with margins measured by hand; a checkbox is 20 px (Checkbox.md).
    'leave policy hint 30 px down' => ['leave/policy-row-fields.tsx', 'sm:mt-[30px]'],
    'leave policy remove 26 px down' => ['leave/policy-row-fields.tsx', 'sm:mt-[26px]'],
    'correction checkbox of 22 px' => ['attendance/correction-form.tsx', 'size-[22px]'],
    // Every link and summary of a dialog or a list reaches 44 px.
    'archived policies summary of 40 px' => ['leave/archived-policies.tsx', 'cursor-pointer py-2"'],
]);

it('gives the evidence of the history a 44 px touch area and keeps the columns of Asistencia 32 px apart', function (): void {
    expect(operationSource('interventions/history-dialog.tsx'))->toContain('touch-hit inline-flex')
        ->and(operationSource('leave/archived-policies.tsx'))->toContain('min-h-11')
        ->and((string) file_get_contents(__DIR__.'/../../resources/js/pages/attendance/index.tsx'))->not->toContain('grid items-start gap-6');
});

// Where something stands is a Badge (design-system.md, «Piezas»: «Estado»), not a pill of its own: the week of the person and
// a kiosk without connection.
it('says where a week or a kiosk stands with Badge', function (string $path): void {
    expect(operationSource($path))->toContain('<Badge')->not->toContain('rounded-full px-3');
})->with(['attendance/week-heading.tsx', 'attendance/kiosk-status.tsx']);

// A hint of a part of the report is meta text, visible on the phone too, not a pill hidden below sm.
it('shows the hint of a part of the compensation report as meta text on every width', function (): void {
    expect(operationSource('compensation/report-part.tsx'))->not->toContain('rounded-full')->not->toContain('sm:inline-flex');
});

// The answer of RH to a correction is read by the person in the portal, which treats them as «usted»
// (design-system.md: el panel tutea y la encuesta trata de «usted»); its example says it so.
// On screen the accent marks the proposal of the scenario table; only on paper, without color, a bar at its side does
// (CompensationTest: the table of raise levels on paper).
it('marks the proposal of the scenario table with a bar on paper only', function (): void {
    expect(operationSource('compensation/report-scenario-table.tsx'))
        ->toContain('print:border-l-4')
        ->not->toMatch('/(?<!print:)border-l-4/');
});

it('gives RH an example answer to a correction that treats the person as usted', function (): void {
    expect(operationSource('attendance/correction-reject-dialog.tsx'))
        ->toContain('avise a su supervisor')
        ->not->toContain('avisa a tu supervisor');
});

// Every note RH writes to a person is read by them in the portal, which treats them as «usted» (design-system.md, «Voz y
// texto»): its example says it so, with no fixed hour that would read wrong on a case of another one.
it('gives RH example notes in «usted» and with no fixed hour', function (string $path): void {
    preg_match_all('/placeholder="(Por ejemplo:[^"]*)"/', operationSource($path), $found);

    expect($found[1])->not->toBeEmpty();

    foreach ($found[1] as $example) {
        expect($example)->not->toMatch('/\b\d{1,2}:\d{2}\b/')
            ->not->toMatch('/\b(tu|tus|te|tú|avisa|confirma|entraste|olvidaste)\b/iu')
            ->toMatch('/\b(su|sus|usted|avise|confirme|olvidó)\b/iu');
    }
})->with([
    'attendance/correction-reject-dialog.tsx',
    'attendance/offline-incorrect-dialog.tsx',
    'attendance/report-correct-sheet.tsx',
    'attendance/report-end-note-field.tsx',
    'attendance/resolve-dispute-sheet.tsx',
]);

// The chosen row of a list beside its detail is marked by the accent and aria-current, without a stripe of its own
// (design-system.md, «Espacio, forma y profundidad»: tarjetas y filas sin franja de acento).
it('marks the chosen correction or offline mark with the accent, without a stripe', function (string $path): void {
    expect(operationSource($path))->toContain('bg-accent')->not->toContain('border-l-[3px]');
})->with(['attendance/correction-list-item.tsx', 'attendance/offline-mark-list-item.tsx']);

// A setting is a SettingRow (design-system.md, «Piezas»: «Un ajuste»): the start of the periods and the working week of the law.
it('shows the working week and the start of Vacaciones as SettingRow', function (): void {
    expect(operationSource('leave/week-card.tsx'))->toContain('<SettingRow')->not->toContain('p-[22px]');
});

// The answer of RH to a disputed week is read by the person in «Mi semana», in the portal, which treats them as «usted»
// (design-system.md, «Voz y texto»); its example says it so.
it('gives RH an example answer to a disputed week that treats the person as usted', function (): void {
    expect(operationSource('attendance/resolve-dispute-sheet.tsx'))
        ->toContain('corregimos su salida del martes. Confirme su semana otra vez.')
        ->not->toContain('tu salida');
});

// The five operation tools; the walk below reads their components and their pages.
const OPERATION_MODULES = ['attendance', 'leave', 'compensation', 'organization', 'interventions'];

/** @return list<string> the files of the operation tools (components and pages) whose source matches */
function operationFilesMatching(string $pattern): array
{
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $found = [];

    foreach (OPERATION_MODULES as $module) {
        foreach (['components', 'pages'] as $kind) {
            if (! is_dir($root.'/'.$kind.'/'.$module)) {
                continue;
            }

            foreach (frontendSourceFiles($kind.'/'.$module) as $file) {
                if (preg_match($pattern, (string) file_get_contents((string) $file)) === 1) {
                    $found[] = substr((string) $file, strlen($root) + 1);
                }
            }
        }
    }

    sort($found);

    return $found;
}

it('spaces the operation tools with the steps of the design system, never 28 px', function (): void {
    // A card pads 24 px (p-6) and fields sit 16 to 24 px apart; 28 px (p-7, gap-7) is no step of the composition.
    expect(operationFilesMatching('/(?<![\w-])(?:[a-z]+:)*(?:p|px|py|pt|pb|pl|pr|gap|gap-x|gap-y|space-x|space-y)-7(?![\w.-])/'))->toBe([]);
});

// A sentence that sums up a screen reads in body-lg (18/28, 400), like the sentence of a closed evaluation; a figure of
// the record is text-2xl with its leading; no step goes with a leading or a weight of its own.
it('writes the sentences and figures of the operation tools in the steps of the scale', function (string $path, string $byHand): void {
    expect(operationSource($path))->not->toContain($byHand);
})->with([
    'program summary sentence in 24 px at 500' => ['interventions/program-summary.tsx', 'text-2xl font-medium'],
    'leave record figure in 24 px by hand' => ['leave/record-hero.tsx', 'text-[24px]'],
    'compensation verdict with a leading of its own' => ['compensation/report-verdict.tsx', 'leading-8'],
    'compensation verdict with a larger leading of its own' => ['compensation/report-verdict.tsx', 'sm:leading-9'],
    'compensation report part title tracked −0.005em' => ['compensation/report-part.tsx', 'tracking-[-0.005em]'],
]);

/**
 * A file of the operation tools that pads a card otherwise than 24 px, with its reason (componentes/Card.md: p-6 on every
 * screen, the phone too; a list inside a card keeps px-6 and the height of its rows).
 */
const CARD_PADDING_EXCEPTIONS = [
    'components/leave/statement-sheet.tsx' => 'The statement is a sheet of paper on screen: it pads like the printed page (md:p-12), as CertificateSheet does.',
    'components/organization/org-tray-person.tsx' => 'A person in the tray of the org chart is a chip dragged onto the chart, not a card: dozens fit the tray.',
    'components/organization/org-mini-person.tsx' => 'A boss or a report of the person on the phone\'s org chart is a node of 56 px, not a card.',
];

it('pads every card of the operation tools with 24 px, on the phone too', function (): void {
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $offenders = [];

    foreach (operationFilesMatching('/(?<![\w-])card(?![\w-])/') as $path) {
        preg_match_all('/["\'`]([^"\'`\n]*(?<![\w-])card(?![\w-])[^"\'`\n]*)["\'`]/', (string) file_get_contents($root.'/'.$path), $classes);

        foreach ($classes[1] as $class) {
            if (! array_key_exists($path, CARD_PADDING_EXCEPTIONS)
                && preg_match('/(?<![\w:-])(?:(?!print:)[a-z]+:)*(?:(?:p|px)-(?![06](?![\w.\]-]))[\w.\[\]]+|(?!print:)[a-z]+:py-[\w.]+)/', $class) === 1) {
                $offenders[] = $path.': '.$class;
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('keeps only card padding exceptions that still pad otherwise', function (string $path): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/'.$path))->toMatch('/card[^"\n]*(?:md:p-12|p-2|px-3)/');
})->with(array_keys(CARD_PADDING_EXCEPTIONS));

// The kiosk is read from a few steps away, like what is printed: its title is report-title (44/52, 600), not 36 or 48 px
// by hand (design-system.md, «Tipografía»).
it('titles the kiosk in report-title', function (string $path): void {
    expect(operationSource($path))->toContain('<h1 className="text-report-title')->not->toMatch('/text-(?:4xl|5xl)/');
})->with(['attendance/kiosk-code-panel.tsx', 'attendance/kiosk-offline.tsx']);

/**
 * What the portal pages of attendance, leave and organization render, from their pages and from the screens of Marcar
 * with no network: each component they import of those modules, and what those import in turn.
 *
 * @return list<string>
 */
function operationPortalComponents(): array
{
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $pending = ['pages/attendance/punch.tsx', 'pages/attendance/week.tsx', 'pages/leave/portal.tsx', 'pages/leave/portal-team.tsx', 'pages/leave/portal-statement.tsx', 'pages/organization/portal-team.tsx'];

    foreach (frontendSourceFiles('components/attendance') as $file) {
        if (str_contains((string) file_get_contents((string) $file), '<OfflineFrame')) {
            $pending[] = substr((string) $file, strlen($root) + 1);
        }
    }

    $seen = [];

    while ($pending !== []) {
        $path = array_pop($pending);

        if (isset($seen[$path]) || ! is_file($root.'/'.$path)) {
            continue;
        }

        $seen[$path] = true;
        preg_match_all("#from '@/(components/(?:attendance|leave|organization)/[\w/-]+)'#", (string) file_get_contents($root.'/'.$path), $imports);

        foreach ($imports[1] as $import) {
            $pending[] = $import.'.tsx';
        }
    }

    $found = array_keys($seen);
    sort($found);

    return $found;
}

// The portal reads at 16 px (design-system.md, «Portal de la persona trabajadora»): nothing of Marcar, «Mi semana», the
// vacations of the portal or the team of a boss goes in small, meta or caption, nor in capitals. Only the statement keeps
// the scale of its sheet: it is the printed page, the same in the panel and in the portal.
it('reads the portal of attendance, leave and organization at 16 px', function (): void {
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $offenders = [];

    foreach (operationPortalComponents() as $path) {
        if ($path !== 'components/leave/statement-sheet.tsx'
            && preg_match('/(?<![\w:-])(?:[a-z]+:)?(?:text-(?:xs|sm|meta|caption)|uppercase)(?![\w-])/', (string) file_get_contents($root.'/'.$path)) === 1) {
            $offenders[] = $path;
        }
    }

    expect(operationPortalComponents())->toContain('components/attendance/week-mark.tsx', 'components/leave/request-form.tsx', 'components/attendance/punch-offline-form.tsx')
        ->and($offenders)->toBe([]);
});

// The title of a screen of the portal is title-portal (26/34), the problem of a mark too, not 24 px by hand.
it('titles every screen of the portal of attendance, leave and organization in title-portal', function (): void {
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $offenders = [];

    foreach (operationPortalComponents() as $path) {
        preg_match_all('/<h1\b[^>]*className="([^"]*)"/', (string) file_get_contents($root.'/'.$path), $titles);

        foreach ($titles[1] as $class) {
            if (! str_contains($class, 'text-title-portal') && ! str_contains($class, 'sr-only') && $path !== 'components/leave/statement-sheet.tsx') {
                $offenders[] = $path.': '.$class;
            }
        }
    }

    expect($offenders)->toBe([]);
});
