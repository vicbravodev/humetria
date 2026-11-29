<?php

declare(strict_types=1);

/*
 * The NOM-037 and Ley Silla screens speak the scale of the design system (docs/design-system/design-system.md,
 * «Tipografía», «Espacio, forma y profundidad» and «Iconos»): cards in radius-xl and p-6, padding on the 4 px scale,
 * sizes by their token, Lucide at its 1.75 px stroke, Figtree only and transitions of 100-150 ms ease-out. Each case
 * names the file and what it wrote by hand.
 */

function teleworkSeatingSource(string $path): string
{
    return (string) file_get_contents(__DIR__.'/../../resources/js/components/'.$path);
}

/** @return array<string, string> the source of every NOM-037 and Ley Silla screen, by its path under resources/js */
function teleworkSeatingScreens(): array
{
    $sources = [];

    foreach (['components/telework', 'components/seating', 'pages/telework', 'pages/seating'] as $folder) {
        foreach (frontendSourceFiles($folder) as $file) {
            if ($file->getExtension() === 'tsx') {
                $sources[$folder.substr($file->getPathname(), strlen(dirname(__DIR__, 2).'/resources/js/'.$folder))] = (string) file_get_contents($file->getPathname());
            }
        }
    }

    return $sources;
}

it('writes the NOM-037 and Ley Silla screens with the scale of the design system', function (string $path, string $byHand): void {
    expect(teleworkSeatingSource($path))->not->toContain($byHand);
})->with([
    // «Acepto / No acepto» is PillChoice, with the chosen option of the design system, not two buttons in solid primary.
    'consent answered with buttons' => ['telework/checklist-consent.tsx', '<Button'],
    // One section per center with notices: a fixed id repeats in the document; useId() gives each its own.
    'route notices with a fixed id' => ['telework/route-before.tsx', 'id="before"'],
    'route notices radius of 16' => ['telework/route-before.tsx', 'rounded-2xl'],
    'route notices padding of 22' => ['telework/route-before.tsx', 'p-[22px]'],
    'seating route notices radius of 16' => ['seating/route-before.tsx', 'rounded-2xl'],
    'seating route notices padding of 22' => ['seating/route-before.tsx', 'p-[22px]'],
    'route inputs radius of 16' => ['seating/route-inputs-card.tsx', 'rounded-2xl'],
    'route inputs padding of 22' => ['seating/route-inputs-card.tsx', 'p-[22px]'],
    'committee seats radius of 16' => ['telework/committee-seats.tsx', 'rounded-2xl'],
    'committee seats padding of 20' => ['telework/committee-seats.tsx', 'bg-accent p-5'],
    'measure column radius of 16' => ['seating/measure-column.tsx', 'rounded-2xl'],
    'document row padding of 22' => ['telework/document-row.tsx', 'px-[22px]'],
    'review row padding of 22' => ['telework/review-row.tsx', 'px-[22px]'],
    'notice row padding of 22' => ['telework/notice-row.tsx', 'px-[22px]'],
    'acknowledgement summary padding of 22' => ['telework/ack-summary.tsx', 'px-[22px]'],
    'compliance row padding of 22' => ['telework/compliance-row.tsx', 'px-[22px]'],
    'training row padding of 22' => ['telework/training-row.tsx', 'px-[22px]'],
    'roster person row padding of 22' => ['telework/roster-person-row.tsx', 'px-[22px]'],
    'assessment score padding of 22' => ['seating/assessment-score-card.tsx', 'p-[22px]'],
    'assessment checklist padding of 22' => ['seating/assessment-checklist.tsx', 'p-[22px]'],
    'written document review gap of 18' => ['telework/write-review.tsx', 'gap-[18px]'],
    'decision hint in 14 px by hand' => ['telework/review-decision-fields.tsx', 'text-[14px]'],
    'roster area hint in 14 px by hand' => ['telework/roster-area.tsx', 'text-[14px]'],
    'written document verdict in 28 px' => ['telework/write-review.tsx', 'text-[28px]'],
    'applies title in 34 px' => ['telework/applies-intro.tsx', 'md:text-[34px]'],
    'supporting row check with a stroke of 3' => ['telework/supporting-row.tsx', 'strokeWidth'],
    'written document check with a stroke of 2.5' => ['telework/write-review.tsx', 'strokeWidth'],
    'question number in mono' => ['telework/question-row.tsx', 'font-mono'],
    'review answer number in mono' => ['telework/review-answer.tsx', 'font-mono'],
    'written sheet with a radius of 8 and a floating shadow' => ['telework/written-sheet.tsx', 'shadow-float'],
    'committee task norm as a pill of its own' => ['telework/committee-task.tsx', 'rounded-md border bg-muted px-2'],
    'agreements action as a link painted like a button' => ['seating/agreements-table.tsx', 'inline-flex h-10'],
    // The portal is a one-hand column (design-system.md, «Portal de la persona»: max-w-md).
    'seating portal tasks column of 672 px' => ['seating/portal-tasks.tsx', 'max-w-2xl'],
]);

// 100 ms by its name (MotionGrammarTest).
it('moves the NOM-037 rows in 100 ms ease-out', function (string $path): void {
    expect(teleworkSeatingSource($path))->toContain('duration-instant ease-out');
})->with(['telework/review-row.tsx', 'telework/question-group.tsx']);

it('names each route notice by useId', function (): void {
    expect(teleworkSeatingSource('telework/route-before.tsx'))->toContain('useId()');
});

// The centers of NOM-037 and Ley Silla are a table (design-system.md, «Piezas»; Table.md): StackedTable, whose header is
// the caption of Table on muted, and on a phone each row a card. A grid with a header hidden from screen readers imitated it.
it('lists the centers of NOM-037 and Ley Silla in StackedTable, not a grid that imitates a table', function (string $module): void {
    $page = (string) file_get_contents(__DIR__."/../../resources/js/pages/{$module}/index.tsx");

    expect($page)->toContain('<CentersTable')
        ->and($page)->not->toContain('aria-hidden')
        ->and(teleworkSeatingSource("{$module}/centers-table.tsx"))->toContain('<StackedTable')
        ->and(teleworkSeatingSource("{$module}/center-route-row.tsx"))->toContain('<TableRow')
        ->and(teleworkSeatingSource("{$module}/center-route-row.tsx"))->not->toContain('<li');
})->with(['telework', 'seating']);

// Where a question flow goes is FlowProgress (design-system.md, «Una pregunta tras otra»), at 16 px in the portal: the two
// questions of «¿Te aplica?» and the two health questions of Ley Silla drew their dots by hand.
it('says where a flow of NOM-037 and Ley Silla goes with FlowProgress, not dots of its own', function (string $path): void {
    expect(teleworkSeatingSource($path))->toContain('<FlowProgress')
        ->and(teleworkSeatingSource($path))->not->toMatch("/'h-1\\.5 (?:w-\\d+ )?rounded-full/");
})->with(['telework/applies-question.tsx', 'seating/portal-question.tsx']);

it('reads the progress of the Ley Silla questions at the portal\'s 16 px', function (): void {
    expect(teleworkSeatingSource('seating/portal-question.tsx'))->toContain('size="portal"')
        ->and(teleworkSeatingSource('humetria/flow-progress.tsx'))->toContain("portal: 'text-base'");
});

// A question of the checklist is written with the fields of the design system (Select.md, Checkbox.md): no native select
// painted by hand, and the «sensible» box an OptionCard whose row measures 44 px, not a 16 px checkbox in a row of text.
it('writes the fields of a checklist question with the pieces of the design system', function (): void {
    $source = teleworkSeatingSource('telework/question-fields.tsx');

    expect($source)->not->toContain('<select')
        ->and($source)->not->toMatch('/<Input\s+type="checkbox"/')
        ->and($source)->toContain('<Select')
        ->and($source)->toContain('<Combobox')
        ->and($source)->toContain('<OptionCard');
});

// The focus of a link or a button drawn by hand is the outline of the design system (design-system.md, «Espacio, forma y
// profundidad»: 2 px solid in ring, 2 px apart; inward only inside a box that clips). Without it the browser drew its own.
it('focuses every link and button of NOM-037 and Ley Silla drawn by hand with the outline of the design system', function (): void {
    $offenders = [];

    foreach (teleworkSeatingScreens() as $path => $source) {
        preg_match_all('/<(?:a|Link|button)\b[^>]*?className="([^"]*)"/s', $source, $classes);

        foreach ($classes[1] as $class) {
            if (! str_contains($class, 'focus-visible:outline-2') || ! str_contains($class, 'outline-offset-2')) {
                $offenders[] = $path.': '.$class;
            }
        }
    }

    expect($offenders)->toBe([])
        ->and(teleworkSeatingSource('seating/position-steps-nav.tsx'))->toContain('focus-visible:outline-offset-2');
});

// lead has its places (design-system.md, «Tipografía»): the text of a big button of the portal (48 to 56 px) and the
// sentence under the title of a verdict. 18 px with a leading of 28 is no step for either.
it('writes the big buttons of the portal and the sentence under a verdict of NOM-037 and Ley Silla in lead', function (): void {
    $offenders = [];

    foreach (teleworkSeatingScreens() as $path => $source) {
        if (preg_match('/className="[^"]*(?<![\w-])(?:min-h|h)-1[24](?![\w-])[^"]*(?<![\w-])text-lg(?![\w-])|text-lg leading-7 text-muted-foreground/', $source) === 1) {
            $offenders[] = $path;
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});

// A mark is a piece of the design system (design-system.md, «Piezas»): the place of a step, done or not, is StepNumber;
// a letter of a result too; what is done or missing in a list, CircleCheck and CircleDashed as in PasswordChecklist; a
// button of 44 px, Button. Circles and squares of 24 to 44 px drawn by hand drifted in size, border and tone.
it('draws no mark of NOM-037 and Ley Silla by hand', function (): void {
    $offenders = [];

    foreach (teleworkSeatingScreens() as $path => $source) {
        if (preg_match('/(?:inline-)?flex size-(?:6|7|9|10|11) (?:shrink-0 )?items-center justify-center rounded-/', $source) === 1) {
            $offenders[] = $path;
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});

// The title of a card or of a block inside it is card-title (design-system.md, «Tipografía»), not 14 or 16 px in 600.
// The written document keeps the hierarchy of the paper it shows: its sections read as the document's own.
it('titles the cards and blocks of NOM-037 and Ley Silla in card-title', function (): void {
    $offenders = [];

    foreach (teleworkSeatingScreens() as $path => $source) {
        if (preg_match('/<h[2-6]\b[^>]*className="(?:flex-1 )?(?:text-(?:sm|base) )?font-semibold"/', $source) === 1 && $path !== 'components/telework/written-sheet.tsx') {
            $offenders[] = $path;
        }
    }

    sort($offenders);

    expect($offenders)->toBe([]);
});

// Card.md: a card pads 24 px on every screen, on a phone too (not 16 or 20), and a row that unfolds pads px-6.
it('pads every card of NOM-037 and Ley Silla in p-6, on the phone too', function (): void {
    $offenders = [];

    foreach (teleworkSeatingScreens() as $path => $source) {
        if (preg_match('/(?<![\w-])card(?![\w-])[^"\'`\n]*(?<![\w-])(?:[a-z]+:)?(?:p|px)-(?:4|5)(?![\w.-])|(?<![\w-])(?:[a-z]+:)?(?:p|px)-(?:4|5)(?![\w.-])[^"\'`\n]*(?<![\w-])card(?![\w-])/', $source) === 1) {
            $offenders[] = $path;
        }
    }

    expect($offenders)->toBe([]);
});

/**
 * What the portal pages of NOM-037 and Ley Silla render: each component they import of those modules, and what those
 * import in turn.
 *
 * @return list<string>
 */
function teleworkSeatingPortalComponents(): array
{
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $pending = [];

    foreach (['pages/telework', 'pages/seating'] as $folder) {
        foreach (frontendSourceFiles($folder) as $file) {
            if (str_starts_with($file->getFilename(), 'portal')) {
                $pending[] = substr((string) $file, strlen($root) + 1);
            }
        }
    }

    $seen = [];

    while ($pending !== []) {
        $path = array_pop($pending);

        if (isset($seen[$path]) || ! is_file($root.'/'.$path)) {
            continue;
        }

        $seen[$path] = true;
        preg_match_all("#from '@/(components/(?:telework|seating)/[\w/-]+)'#", (string) file_get_contents($root.'/'.$path), $imports);

        foreach ($imports[1] as $import) {
            $pending[] = $import.'.tsx';
        }
    }

    $found = array_keys($seen);
    sort($found);

    return $found;
}

// The portal reads at 16 px (design-system.md, «Portal de la persona trabajadora»): nothing of the portal of NOM-037 or
// Ley Silla goes in small, meta or caption, nor in capitals, as the portals of attendance, leave and listening. Only the
// written document keeps the scale of its sheet, like the statement of leave: it is the printed page, the same in the panel.
it('reads the portal of NOM-037 and Ley Silla at 16 px', function (): void {
    $root = (string) realpath(__DIR__.'/../../resources/js');
    $offenders = [];

    foreach (teleworkSeatingPortalComponents() as $path) {
        if ($path !== 'components/telework/written-sheet.tsx' && preg_match('/(?<![\w:-])(?:[a-z]+:)?(?:text-(?:xs|sm|meta|caption)|uppercase)(?![\w-])/', (string) file_get_contents($root.'/'.$path)) === 1) {
            $offenders[] = $path;
        }
    }

    expect(teleworkSeatingPortalComponents())->not->toBeEmpty()->and($offenders)->toBe([]);
});

// The columns of an inspection stand 32 px apart, like the route of NOM-037 and of Ley Silla.
it('spaces the columns of an inspection of NOM-037 and Ley Silla 32 px apart', function (string $page): void {
    expect((string) file_get_contents(__DIR__.'/../../resources/js/pages/'.$page))
        ->toContain('grid gap-8 wide:')
        ->not->toContain('grid gap-6 wide:');
})->with(['telework/inspection.tsx', 'seating/inspection.tsx']);

it('answers the consent of the checklist with PillChoice', function (): void {
    expect(teleworkSeatingSource('telework/checklist-consent.tsx'))->toContain('<PillChoice');
});
