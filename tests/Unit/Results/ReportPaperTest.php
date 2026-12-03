<?php

declare(strict_types=1);

use App\Modules\Results\Support\ReportPaper;

mutates(ReportPaper::class);

// The printed 7.7 report reads the same report the screen does, so it names the same groups in the same order: these are the
// cases of tests/js/lib/report.test.ts, report-findings.test.ts and results.test.ts, on the PHP side.

/** @return array{key: string, label: string, category: string|null, levels: list<int>} */
function riskGroup(string $key, array $levels, ?string $category = null): array
{
    return ['key' => $key, 'label' => $key, 'category' => $category, 'levels' => $levels];
}

it('counts the questionnaires in Alto or Muy alto, from Medio up, and in all', function (): void {
    expect(ReportPaper::highRisk([1, 2, 3, 4, 5]))->toBe(9)
        ->and(ReportPaper::needingAction([1, 2, 3, 4, 5]))->toBe(12)
        ->and(ReportPaper::total([1, 2, 3, 4, 5]))->toBe(15)
        ->and(ReportPaper::highRisk([]))->toBe(0);
});

it('rounds a share to a whole percent with a non-breaking space, and is 0 % of nothing', function (): void {
    expect(ReportPaper::percentText(1, 3))->toBe("33\u{A0}%")
        ->and(ReportPaper::percentText(2, 3))->toBe("67\u{A0}%")
        ->and(ReportPaper::percentText(1, 2))->toBe("50\u{A0}%")
        ->and(ReportPaper::percentText(3, 0))->toBe("0\u{A0}%")
        ->and(ReportPaper::shareOf(1, 4))->toBe(25.0)
        ->and(ReportPaper::shareOf(1, 0))->toBe(0.0);
});

it('ranks groups from the worst off: Alto or Muy alto, then Muy alto, then from Medio up, keeping ties in order', function (): void {
    $keys = fn (array $rows): array => array_column(ReportPaper::rankBySeverity($rows), 'key');

    expect($keys([
        ['key' => 'a', 'levels' => [5, 0, 0, 0, 5]],
        ['key' => 'b', 'levels' => [0, 0, 0, 10, 10]],
        ['key' => 'c', 'levels' => [0, 0, 5, 0, 5]],
        ['key' => 'd', 'levels' => [5, 0, 0, 0, 5]],
    ]))->toBe(['b', 'c', 'a', 'd'])
        ->and($keys([
            ['key' => 'a', 'levels' => [5, 0, 0, 5, 0]],
            ['key' => 'b', 'levels' => [0, 0, 0, 0, 10]],
            ['key' => 'c', 'levels' => [5, 0, 0, 0, 5]],
            ['key' => 'd', 'levels' => [5, 0, 0, 0, 5]],
        ]))->toBe(['b', 'c', 'd', 'a'])
        ->and($keys([
            ['key' => 'a', 'levels' => [5, 0, 1, 0, 0]],
            ['key' => 'b', 'levels' => [5, 0, 3, 0, 0]],
        ]))->toBe(['b', 'a']);
});

it('says in one sentence how many are in Alto or Muy alto, or how far they are from it', function (): void {
    expect(ReportPaper::riskVerdict([2, 6, 3, 3, 15]))->toBe("18 de 29 cuestionarios (62\u{A0}%) quedan en riesgo alto o muy alto.")
        ->and(ReportPaper::riskVerdict([2, 6, 2, 0, 0]))->toBe("Ningún cuestionario queda en riesgo alto o muy alto; 2 de 10 (20\u{A0}%) quedan en riesgo medio.")
        ->and(ReportPaper::riskVerdict([4, 6, 0, 0, 0]))->toBe('Los 10 cuestionarios quedan en riesgo nulo o bajo: la norma no pide un Programa de intervención.');
});

it('takes up to three domains with someone in Alto or Muy alto as the foci, the worst first', function (): void {
    $domains = [riskGroup('calm', [10, 0, 0, 0, 0]), riskGroup('one', [8, 0, 0, 2, 0]), riskGroup('two', [5, 0, 0, 0, 5]), riskGroup('three', [7, 0, 0, 3, 0]), riskGroup('four', [9, 0, 0, 1, 0])];

    expect(array_column(ReportPaper::focusDomains($domains), 'key'))->toBe(['two', 'three', 'one'])
        ->and(ReportPaper::focusDomains([riskGroup('calm', [10, 0, 0, 0, 0])]))->toBe([]);
});

it('finds the level most questionnaires fall in, the higher one on a tie', function (): void {
    expect(ReportPaper::mostFrequentLevel([2, 6, 3, 3, 15]))->toBe(4)
        ->and(ReportPaper::mostFrequentLevel([5, 0, 3, 0, 0]))->toBe(0)
        ->and(ReportPaper::mostFrequentLevel([3, 3, 0, 0, 0]))->toBe(1);
});

it('gives one square per questionnaire from Nulo up, then an empty one per person missing, ten or twenty to a row', function (): void {
    expect(ReportPaper::waffleCells([1, 0, 2, 0, 1], 2))->toBe([0, 2, 2, 4, null, null])
        ->and(ReportPaper::waffleCells([1, 0, 0, 0, 0], -3))->toBe([0])
        ->and(ReportPaper::waffleColumns(50))->toBe(10)
        ->and(ReportPaper::waffleColumns(51))->toBe(20);
});

it('splits a group in two sides of the axis and reads the axis to 80 % or the next ten past it', function (): void {
    expect(ReportPaper::sideShares([2, 1, 1, 3, 3]))->toEqual(['low' => 40, 'high' => 60])
        ->and(ReportPaper::sideShares([0, 0, 0, 0, 0]))->toEqual(['low' => 0, 'high' => 0])
        ->and(ReportPaper::divergingScale([riskGroup('a', [2, 1, 1, 3, 3])]))->toBe(80)
        ->and(ReportPaper::divergingScale([riskGroup('a', [17, 0, 0, 0, 3])]))->toBe(90)
        ->and(ReportPaper::divergingScale([riskGroup('a', [0, 0, 0, 10, 0])]))->toBe(100)
        ->and(ReportPaper::divergingScale([]))->toBe(80);
});

it('puts each category with its domains, both from the worst off', function (): void {
    $nested = ReportPaper::nestDomains(
        [riskGroup('calm', [5, 0, 0, 0, 0]), riskGroup('tense', [0, 0, 0, 5, 0])],
        [riskGroup('c1', [5, 0, 0, 0, 0], 'calm'), riskGroup('t1', [4, 0, 0, 1, 0], 'tense'), riskGroup('t2', [0, 0, 0, 0, 5], 'tense')],
    );

    expect(array_map(fn (array $entry): array => [$entry['category']['key'], array_column($entry['domains'], 'key')], $nested))
        ->toBe([['tense', ['t2', 't1']], ['calm', ['c1']]]);
});

it('groups an area in three levels and counts the questionnaires of the areas not shown', function (): void {
    expect(ReportPaper::areaBuckets([1, 2, 3, 4, 5]))->toBe([3, 3, 9])
        ->and(ReportPaper::hiddenQuestionnaires(29, ['visible' => [['answered' => 12], ['answered' => 8]], 'hidden' => 3]))->toBe(9);
});

it('says what a domain looks at, and the tone of a share in Alto or Muy alto', function (): void {
    expect(ReportPaper::domainDescription('leadership'))->toBe('Cómo dirige el jefe inmediato: claridad de funciones, apoyo y trato.')
        ->and(ReportPaper::domainDescription('unknown'))->toBeNull()
        ->and(ReportPaper::highTone(60))->toBe('very_high')
        ->and(ReportPaper::highTone(59))->toBe('high')
        ->and(ReportPaper::highTone(45))->toBe('high')
        ->and(ReportPaper::highTone(44))->toBeNull();
});

it('says why the Programa is not in the report, and nothing when it is', function (): void {
    expect(ReportPaper::interventionText('not_required'))->toContain('numeral 8.3')
        ->and(ReportPaper::interventionText('below_minimum'))->toContain('pocos cuestionarios')
        ->and(ReportPaper::interventionText('missing'))->toContain('todavía no se ha creado')
        ->and(ReportPaper::interventionText('program'))->toBe('');
});

it('names the worst domain, the area that concentrates the risk and the strength as the key findings', function (): void {
    $results = ['answered' => 20, 'visible' => true, 'final' => [2, 2, 2, 4, 10], 'categories' => [],
        'domains' => [riskGroup('Liderazgo', [2, 0, 3, 3, 12]), riskGroup('Violencia', [5, 5, 2, 4, 4]), riskGroup('Relaciones', [10, 5, 2, 3, 0])]];
    $production = ['id' => 'p', 'name' => 'Producción', 'answered' => 12, 'final' => [0, 0, 0, 2, 10]];
    $areas = ['visible' => [$production, ['id' => 'c', 'name' => 'Calidad', 'answered' => 8, 'final' => [2, 2, 2, 2, 0]]], 'hidden' => 0];

    expect(ReportPaper::keyFindings($results, $areas))->toBe([
        ['tone' => 'risk', 'title' => 'Liderazgo es el foco principal', 'detail' => "15 de 20 cuestionarios (75\u{A0}%) quedan en alto o muy alto; 12 de ellos en muy alto."],
        ['tone' => 'risk', 'title' => 'Producción concentra el riesgo', 'detail' => '12 de 12 cuestionarios del área quedan en alto o muy alto.'],
        ['tone' => 'strength', 'title' => 'Relaciones es el dominio con menor riesgo', 'detail' => "Solo 15\u{A0}% en alto o muy alto: es el que menos riesgo concentra."],
    ]);

    $calmer = [...$results, 'domains' => [riskGroup('Liderazgo', [10, 5, 0, 5, 0]), riskGroup('Relaciones', [20, 0, 0, 0, 0])]];
    expect(ReportPaper::keyFindings($calmer, ['visible' => [$production], 'hidden' => 1]))->toBe([
        ['tone' => 'risk', 'title' => 'Liderazgo es el foco principal', 'detail' => "5 de 20 cuestionarios (25\u{A0}%) quedan en alto o muy alto."],
        ['tone' => 'strength', 'title' => 'Relaciones es la fortaleza', 'detail' => 'Ningún cuestionario en alto o muy alto. Es la base para construir el programa.'],
    ]);

    $calm = [...$results, 'final' => [10, 8, 2, 0, 0], 'domains' => [riskGroup('Liderazgo', [10, 8, 2, 0, 0])]];
    expect(ReportPaper::keyFindings($calm, ['visible' => [], 'hidden' => 0]))->toBe([
        ['tone' => 'strength', 'title' => 'Ningún dominio en riesgo alto o muy alto', 'detail' => "Ningún cuestionario queda en riesgo alto o muy alto; 2 de 20 (10\u{A0}%) quedan en riesgo medio."],
    ]);

    $single = [...$results, 'domains' => [riskGroup('Liderazgo', [10, 5, 0, 5, 0])]];
    expect(array_column(ReportPaper::keyFindings($single, ['visible' => [], 'hidden' => 0]), 'title'))->toBe(['Liderazgo es el foco principal']);
});

it('calls the best domain a strength only when nobody is in Alto or Muy alto', function (): void {
    expect(ReportPaper::strengthCaption(riskGroup('a', [3, 2, 0, 0, 0])))->toBe('Fortaleza')
        ->and(ReportPaper::strengthCaption(riskGroup('a', [3, 2, 0, 1, 0])))->toBe('Dominio con menor riesgo');
});

it('draws a bar as segments from Nulo, each as wide as its share, leaving out the empty levels', function (): void {
    expect(ReportPaper::segments([1, 0, 3, 0, 0]))->toBe([['level' => 0, 'x' => 0.0, 'width' => 25.0], ['level' => 2, 'x' => 25.0, 'width' => 75.0]])
        ->and(ReportPaper::segments([2, 2], 3))->toBe([['level' => 3, 'x' => 0.0, 'width' => 50.0], ['level' => 4, 'x' => 50.0, 'width' => 50.0]])
        ->and(ReportPaper::segments([0, 0, 0]))->toBe([]);
});
