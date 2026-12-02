<?php

declare(strict_types=1);

use App\Modules\Compensation\Support\ReportPaper;

mutates(ReportPaper::class);

// The printed report of a scenario says what the screen says: these are the cases of tests/js/lib/compensation/report*.test.ts
// on the board report (V4-Comp-Reporte: Revisión 2027 · 5 %, 90 of 91 people, two retroactive months), on the PHP side.

/** A concept of the cascade, written as the server sends it. */
function paperConcept(string $type, string $key, string $label, int $cents, string $after = '$0.00'): array
{
    return ['type' => $type, 'key' => $key, 'label' => $label, 'first_year_cents' => $cents, 'recurring_cents' => $cents, 'after_text' => $after];
}

function boardPaper(): array
{
    return [
        'scenario' => ['id' => 'scenario-1', 'name' => 'Revisión 2027 · 5 %', 'effective_on' => '2027-01-01', 'retroactive_months' => 2, 'unionized_raise' => '5', 'trusted_raise' => '3',
            'raise_text' => '5 % sindicalizados · 3 % confianza', 'raise_text_mxn' => '5 % sindicalizados · 3 % confianza', 'raise_unit' => 'percent', 'source' => 'roster', 'pay_basis' => 'daily', 'average' => null],
        'coverage' => ['total' => 91, 'costed' => 90],
        'headline' => ['people' => 90, 'retroactive_months' => 2, 'first_year_cents' => 102_367_592, 'recurring_cents' => 87_746_886, 'retroactive_cents' => 14_620_706],
        'impact' => ['salary_growth_bp' => 500, 'payroll_growth_bp' => 457, 'drag_hundredths' => 119, 'inflation_bp' => 300, 'real_raise_bp' => 194, 'per_person_month_cents' => 81_200],
        'concepts' => [
            paperConcept('salary', 'salary', 'Salario', 76_354_905),
            paperConcept('benefit', 'aguinaldo', 'Aguinaldo', 3_137_899),
            paperConcept('benefit', 'vacation_premium', 'Prima vacacional', 1_309_885),
            paperConcept('contribution', 'imss_fixed', 'IMSS: cuota fija de enfermedad y maternidad', 0),
            paperConcept('contribution', 'imss_surplus', 'IMSS: excedente de enfermedad y maternidad', 788_820),
            paperConcept('contribution', 'imss_pensioners', 'IMSS: gastos médicos de pensionados', 848_552),
            paperConcept('contribution', 'imss_cash', 'IMSS: prestaciones en dinero', 565_721),
            paperConcept('contribution', 'imss_disability_life', 'IMSS: invalidez y vida', 1_414_264),
            paperConcept('contribution', 'imss_childcare', 'IMSS: guarderías y prestaciones sociales', 808_145),
            paperConcept('contribution', 'retirement', 'Retiro', 1_616_293),
            paperConcept('contribution', 'severance_old_age', 'Cesantía en edad avanzada y vejez', 9_058_295),
            paperConcept('contribution', 'infonavit', 'Infonavit', 4_040_750),
            paperConcept('contribution', 'payroll_tax', 'Impuesto sobre nómina', 2_424_063),
        ],
        'raises' => [
            ['label' => 'Operador · B', 'group' => 'unionized', 'people' => 22, 'monthly_raise_cents' => 55_100],
            ['label' => 'Almacenista · A', 'group' => 'unionized', 'people' => 10, 'monthly_raise_cents' => 51_500],
            ['label' => 'Operador · A', 'group' => 'unionized', 'people' => 36, 'monthly_raise_cents' => 47_900],
            ['label' => 'Supervisor · A', 'group' => 'trusted', 'people' => 6, 'monthly_raise_cents' => 56_100],
            ['label' => 'Técnico · B', 'group' => 'trusted', 'people' => 6, 'monthly_raise_cents' => 45_500],
            ['label' => 'Técnico · A', 'group' => 'trusted', 'people' => 10, 'monthly_raise_cents' => 39_000],
        ],
        'projection' => [['effective_on' => '2027-01-01', 'cost_cents' => 102_367_600], ['effective_on' => '2028-01-01', 'cost_cents' => 95_351_800], ['effective_on' => '2029-01-01', 'cost_cents' => 103_642_600]],
        'example' => null,
        'warnings' => ['individual' => ['count' => 0, 'percent' => '0', 'over_tenth' => false], 'uncosted' => [], 'uncalculated' => ['IMSS: riesgo de trabajo'], 'stale' => [], 'class_one_premium' => false],
    ];
}

it('writes basis points, shares, retroactivity and signed percents as the screen does', function (): void {
    expect(ReportPaper::bpText(582))->toBe('5.82')->and(ReportPaper::bpText(600))->toBe('6')->and(ReportPaper::bpText(194))->toBe('1.94')->and(ReportPaper::bpText(550))->toBe('5.5')
        ->and(ReportPaper::percentText(1, 3))->toBe('33.3 %')->and(ReportPaper::percentText(1, 0))->toBe('0 %')->and(ReportPaper::percentText(1, 1))->toBe('100 %')
        ->and(ReportPaper::retroText(0))->toBe('sin retroactivo')->and(ReportPaper::retroText(1))->toBe('1 mes de retroactivo')->and(ReportPaper::retroText(2))->toBe('2 meses de retroactivo')
        ->and(ReportPaper::signedPercent(582))->toBe('+5.82 %')->and(ReportPaper::signedPercent(500))->toBe('+5.00 %')->and(ReportPaper::signedPercent(-120))->toBe('-1.20 %')->and(ReportPaper::signedPercent(0))->toBe('0.00 %')
        ->and(ReportPaper::percentOf(1, 3))->toBe(33.3)->and(ReportPaper::percentOf(5, 3))->toBe(100.0)->and(ReportPaper::percentOf(0, 3))->toBe(0.0)->and(ReportPaper::percentOf(1, 0))->toBe(0.0)
        ->and(ReportPaper::longDate('2027-01-01'))->toBe('1 de enero de 2027')->and(ReportPaper::longDate('no'))->toBeNull();
});

it('says the cost, the real growth of the payroll and the raise against inflation, or asks for the data', function (): void {
    expect(ReportPaper::verdict(boardPaper(), false))->toBe([
        "Este aumento cuesta \$1,023,675.92\u{A0}MXN el primer año a 90 personas. Con prestaciones y cuotas, la nómina sube 4.57 %, frente al 5 % del salario.",
        'Frente a una inflación de 3 %, el salario gana 1.94 % de poder de compra.',
    ]);

    $report = boardPaper();
    $report['impact']['real_raise_bp'] = -120;
    expect(ReportPaper::verdict($report, true)[1])->toBe('Frente a una inflación de 3 %, el salario pierde 1.2 % de poder de compra.')
        ->and(ReportPaper::verdict($report, true)[0])->toContain('a 90 agremiados.');

    $report['headline']['people'] = 0;
    expect(ReportPaper::verdict($report, false))->toBe(['Aún no hay personas costeadas: faltan los datos del padrón.']);
});

it('gives the four anchors of the summary', function (): void {
    expect(ReportPaper::figures(boardPaper(), false))->toBe([
        ['caption' => 'Cuesta el primer año', 'value' => "\$1,023,675.92\u{A0}MXN", 'note' => "Incluye \$146,207.06\u{A0}MXN de 2 meses de retroactivo"],
        ['caption' => 'Sube la nómina', 'value' => '+4.57 %', 'note' => 'El salario sube 5 %; la cuota fija del IMSS no sube con él'],
        ['caption' => 'Por persona al mes', 'value' => "\$812.00\u{A0}MXN", 'note' => 'Costo extra para la empresa, 90 personas'],
        ['caption' => "Cada \$1.00\u{A0}MXN de aumento cuesta", 'value' => "\$1.19\u{A0}MXN", 'note' => 'Ya con aguinaldo, prima, IMSS e Infonavit'],
    ]);

    $report = boardPaper();
    $report['headline'] = [...$report['headline'], 'retroactive_months' => 0, 'people' => 1];
    $report['impact']['payroll_growth_bp'] = 500;
    $figures = ReportPaper::figures($report, true);
    expect(array_column($figures, 'note'))->toBe(["\$877,468.86\u{A0}MXN al año sin retroactivo", 'El salario sube 5 %; las cuotas y prestaciones suben con él', 'Costo extra para la empresa, 1 agremiado', 'Ya con aguinaldo, prima, IMSS e Infonavit']);
});

it('joins the IMSS lines, leaves out what costs nothing and goes from the salary to the smallest, a reduction last', function (): void {
    expect(ReportPaper::costSteps(boardPaper()['concepts']))->toBe([
        ['key' => 'salary', 'label' => 'Salario', 'cents' => 76_354_905],
        ['key' => 'imss', 'label' => 'Cuotas del IMSS', 'cents' => 15_100_090],
        ['key' => 'contribution:infonavit', 'label' => 'Infonavit', 'cents' => 4_040_750],
        ['key' => 'benefit:aguinaldo', 'label' => 'Aguinaldo', 'cents' => 3_137_899],
        ['key' => 'contribution:payroll_tax', 'label' => 'Impuesto sobre nómina', 'cents' => 2_424_063],
        ['key' => 'benefit:vacation_premium', 'label' => 'Prima vacacional', 'cents' => 1_309_885],
    ])->and(array_column(ReportPaper::costSteps([paperConcept('benefit', 'vouchers', 'Vales', -500), paperConcept('salary', 'salary', 'Salario', 1_000), paperConcept('contribution', 'work_risk', 'IMSS: riesgo de trabajo', 200)]), 'key'))
        ->toBe(['salary', 'imss', 'benefit:vouchers']);
});

it('stacks each concept to the first year, down for a reduction, and the total from the axis', function (): void {
    $bars = ReportPaper::waterfall(boardPaper());

    expect($bars)->toHaveCount(7)
        ->and($bars[0])->toBe(['label' => 'Salario', 'value' => "\$763,549.05\u{A0}MXN", 'from' => 0.0, 'to' => 76_354_905 / 102_367_592, 'total' => false])
        ->and($bars[6])->toBe(['label' => 'Primer año', 'value' => "\$1,023,675.92\u{A0}MXN", 'from' => 0.0, 'to' => 1.0, 'total' => true]);

    $down = ReportPaper::waterfall(['concepts' => [paperConcept('salary', 'salary', 'Salario', 1_000), paperConcept('benefit', 'vouchers', 'Vales', -500)], 'headline' => ['first_year_cents' => 500] + boardPaper()['headline']]);
    expect(array_map(fn (array $bar): array => [$bar['from'], $bar['to']], $down))->toBe([[0.0, 1.0], [0.5, 1.0], [0.0, 0.5]]);

    $nothing = ReportPaper::waterfall(['concepts' => [paperConcept('salary', 'salary', 'Salario', 0)], 'headline' => ['first_year_cents' => 0] + boardPaper()['headline']]);
    expect($nothing)->toBe([['label' => 'Primer año', 'value' => "\$0.00\u{A0}MXN", 'from' => 0.0, 'to' => 0.0, 'total' => true]]);
});

it('gives each source of the cost its share and its reason, the aguinaldo and the premium together', function (): void {
    $report = boardPaper();
    $report['concepts'][1]['key'] = 'christmas_bonus';
    $groups = ReportPaper::costGroups($report);

    expect(array_column($groups, 'label'))->toBe(['Salario', 'Cuotas del IMSS', 'Aguinaldo y prima vacacional', 'Infonavit', 'Impuesto sobre nómina'])
        ->and($groups[0])->toBe(['label' => 'Salario', 'value' => "\$763,549.05\u{A0}MXN", 'share' => '74.6 %', 'percent' => 74.6, 'note' => 'El aumento mismo.'])
        ->and($groups[2]['note'])->toBe('Suben porque se pagan sobre el salario diario.')
        ->and(ReportPaper::costGroups(boardPaper())[3]['note'])->toBe('Prestación del contrato que sube con el salario.');
});

it('says what does not move with the raise: the fixed quota of the IMSS, when it costs something', function (): void {
    expect(ReportPaper::unchangedNote(boardPaper()['concepts']))->toBeNull()
        ->and(ReportPaper::unchangedNote([paperConcept('contribution', 'imss_fixed', 'IMSS: cuota fija', 0, '$12,000.00')]))
        ->toBe("No sube con el aumento: la cuota fija del IMSS, \$12,000.00\u{A0}MXN al año, porque se calcula con la UMA y no con el salario.")
        ->and(ReportPaper::unchangedNote([paperConcept('contribution', 'imss_fixed', 'IMSS: cuota fija', 5, '$12,000.00')]))->toBeNull();
});

it('walks the roster by sums, and one worker of an average payroll from the raise to the total', function (): void {
    $roster = ReportPaper::steps(boardPaper());
    expect(array_column($roster, 'key'))->toBe(['raise', 'benefits', 'quotas', 'integral', 'total'])
        ->and($roster[3]['result']['value'])->toBe("\$812.00\u{A0}MXN al mes (90 personas)")
        ->and($roster[4]['lines'][2])->toBe(['label' => 'Retroactivo de 2 meses', 'value' => "\$146,207.06\u{A0}MXN"])
        ->and(ReportPaper::baseFacts(boardPaper()))->toBeNull();

    $report = boardPaper();
    $report['example'] = ['workers' => 500, 'monthly_payroll_cents' => 750_000_000, 'monthly_salary_cents' => 1_500_000, 'monthly_raise_cents' => 90_000, 'aguinaldo_days' => '15', 'vacation_days' => '12', 'vacation_premium_percent' => '25',
        'salary_extra_year_cents' => 1_080_000, 'bonus_extra_year_cents' => 45_000, 'premium_extra_year_cents' => 9_000, 'factor' => '1.0493', 'sbc_before_cents' => 52_465, 'sbc_after_cents' => 55_614,
        'contributions_extra_year_cents' => 237_348, 'payroll_tax_extra_year_cents' => 34_020, 'total_extra_year_cents' => 1_405_368, 'total_extra_month_cents' => 117_114];
    $report['headline'] = [...$report['headline'], 'retroactive_months' => 0, 'people' => 500, 'first_year_cents' => 685_650_000];
    $steps = ReportPaper::steps($report);

    expect(array_column($steps, 'key'))->toBe(['raise', 'benefits', 'sbc', 'quotas', 'integral', 'total'])
        ->and($steps[0]['result']['value'])->toBe("\$15,900.00\u{A0}MXN (+\$900.00\u{A0}MXN)")
        ->and($steps[1]['lines'][1]['label'])->toBe('Prima vacacional, 12 días al 25 %')
        ->and($steps[2]['result']['value'])->toBe("\$556.14\u{A0}MXN (+\$31.49\u{A0}MXN)")
        ->and($steps[3]['lines'][1])->toBe(['label' => 'Impuesto sobre nómina del estado', 'value' => "+\$340.20\u{A0}MXN al año"])
        ->and($steps[3]['result']['value'])->toBe("+\$197.79\u{A0}MXN al mes")
        ->and($steps[4]['result']['value'])->toBe("+\$14,053.68\u{A0}MXN al año (\$1,171.14\u{A0}MXN al mes)")
        ->and($steps[5]['lines'])->toHaveCount(2)
        ->and(ReportPaper::baseFacts($report)[1])->toBe(['label' => 'Nómina mensual', 'value' => "\$7,500,000.00\u{A0}MXN"]);
});

it('groups the categories by sindicalizados and confianza on one scale of hundreds of pesos', function (): void {
    $raises = ReportPaper::raiseGroups(boardPaper(), false);

    expect($raises['scale'])->toBe("Escala común de \$0.00\u{A0}MXN a \$600.00\u{A0}MXN al mes. Sueldo mensual = salario diario × 30.4.")
        ->and(array_map(fn (array $group): array => [$group['title'], $group['people']], $raises['groups']))->toBe([['Sindicalizados · 5 %', '68 personas'], ['Confianza · 3 %', '22 personas']])
        ->and($raises['groups'][0]['rows'][0])->toBe(['label' => 'Operador · B', 'people' => '22 personas', 'value' => "+\$551.00\u{A0}MXN", 'percent' => 91.8]);

    $report = boardPaper();
    $report['scenario'] = [...$report['scenario'], 'trusted_raise' => null, 'pay_basis' => 'monthly'];
    expect(ReportPaper::raiseGroups($report, false)['groups'][1]['title'])->toBe('Confianza · 5 %')
        ->and(ReportPaper::raiseGroups($report, false)['scale'])->toEndWith('× 30.');

    $report['scenario'] = [...$report['scenario'], 'raise_unit' => 'amount', 'unionized_raise' => '608.5'];
    $report['raises'] = [['label' => 'Operador · A', 'group' => 'unionized', 'people' => 1, 'monthly_raise_cents' => 60_850]];
    expect(ReportPaper::raiseGroups($report, true)['groups'])->toHaveCount(1)
        ->and(ReportPaper::raiseGroups($report, true)['groups'][0]['title'])->toBe("Sindicalizados · \$608.50\u{A0}MXN al mes")
        ->and(ReportPaper::raiseGroups($report, true)['groups'][0]['people'])->toBe('1 agremiado')
        ->and(ReportPaper::raiseGroups($report, true)['scale'])->toStartWith("Escala común de \$0.00\u{A0}MXN a \$700.00\u{A0}MXN");
});

it('finds the fixed amount that costs the same in salary, and offers nothing when it would not change anything', function (): void {
    expect(ReportPaper::fixedAlternative(boardPaper()))->toBe("Con el mismo costo en salario, \$508.00\u{A0}MXN al mes para cada sindicalizado daría más a quien gana menos: Operador · A recibiría \$29.00\u{A0}MXN más que con el 5 %.");

    $amount = boardPaper();
    $amount['scenario']['raise_unit'] = 'amount';
    $alone = boardPaper();
    $alone['raises'] = array_slice($alone['raises'], 0, 1);
    $even = boardPaper();
    $even['raises'] = [['label' => 'A', 'group' => 'unionized', 'people' => 2, 'monthly_raise_cents' => 50_000], ['label' => 'B', 'group' => 'unionized', 'people' => 2, 'monthly_raise_cents' => 50_000]];
    $nobody = boardPaper();
    $nobody['raises'] = [['label' => 'A', 'group' => 'unionized', 'people' => 0, 'monthly_raise_cents' => 50_000], ['label' => 'B', 'group' => 'unionized', 'people' => 0, 'monthly_raise_cents' => 60_000]];

    expect(ReportPaper::fixedAlternative($amount))->toBeNull()->and(ReportPaper::fixedAlternative($alone))->toBeNull()->and(ReportPaper::fixedAlternative($even))->toBeNull()->and(ReportPaper::fixedAlternative($nobody))->toBeNull();
});

it('draws the scenarios and the years against the dearest, and adds the years up', function (): void {
    expect(ReportPaper::scenarioRows([
        ['name' => 'A (esta)', 'raise' => '5 %', 'cents' => 100_000, 'growth_bp' => 457, 'per_person_cents' => 81_200, 'current' => true],
        ['name' => 'B', 'raise' => '6 %', 'cents' => 200_000, 'growth_bp' => 550, 'per_person_cents' => 90_000, 'current' => false],
    ]))->toBe([
        ['name' => 'A (esta)', 'raise' => '5 %', 'cost' => '$1,000.00', 'percent' => 50.0, 'growth' => '+4.57 %', 'perPerson' => '$812.00', 'current' => true],
        ['name' => 'B', 'raise' => '6 %', 'cost' => '$2,000.00', 'percent' => 100.0, 'growth' => '+5.5 %', 'perPerson' => '$900.00', 'current' => false],
    ]);

    expect(ReportPaper::years(boardPaper()['projection']))->toBe([
        'columns' => [['label' => '2027', 'value' => '$1,023,676.00', 'percent' => 98.8], ['label' => '2028', 'value' => '$953,518.00', 'percent' => 92.0], ['label' => '2029', 'value' => '$1,036,426.00', 'percent' => 100.0]],
        'total' => "\$3,013,620.00\u{A0}MXN",
    ]);
});

it('counts what keeps the number from being exact, and lists the caveats, what moves the number first', function (): void {
    expect(ReportPaper::accuracy(boardPaper()))->toBe(['missing' => 2, 'title' => 'Faltan 2 datos para que el número sea exacto:', 'detail' => '1 persona sin datos completos en el padrón y la prima de riesgo de trabajo de la empresa.']);

    $report = boardPaper();
    $report['coverage']['costed'] = 91;
    $report['warnings'] = [...$report['warnings'], 'uncalculated' => ['Impuesto sobre nómina'], 'uncosted' => [['label' => 'Técnico · B', 'people' => 2]]];
    expect(ReportPaper::accuracy($report)['detail'])->toBe('1 categoría sin salario en el tabulador y el estado de las personas, para el impuesto sobre nómina.');
    $report['scenario']['source'] = 'average';
    $report['warnings'] = [...$report['warnings'], 'uncalculated' => ['Impuesto sobre nómina', 'Otra cuota'], 'uncosted' => []];
    expect(ReportPaper::accuracy($report))->toBe(['missing' => 2, 'title' => 'Faltan 2 datos para que el número sea exacto:', 'detail' => 'el estado donde trabajan, para el impuesto sobre nómina y otra cuota.']);
    $report['warnings']['uncalculated'] = ['Otra cuota'];
    expect(ReportPaper::accuracy($report)['title'])->toBe('Falta 1 dato para que el número sea exacto:');
    $report['warnings']['uncalculated'] = [];
    expect(ReportPaper::accuracy($report))->toBeNull()
        ->and(array_column(ReportPaper::caveats($report), 'open'))->toBe([false, false, false]);

    $report = boardPaper();
    $report['warnings'] = [...$report['warnings'], 'class_one_premium' => true, 'stale' => ['UMA', 'Salario mínimo']];
    $caveats = ReportPaper::caveats($report);
    expect(array_column($caveats, 'open'))->toBe([true, true, false, false, false, false])
        ->and($caveats[1]['title'])->toBe('Riesgo de trabajo con la prima media de clase I.')
        ->and($caveats[1]['detail'])->toBe('La empresa aún no captura la suya: la real puede ser mayor y subir el costo.')
        ->and($caveats[2]['detail'])->toBe('Aún no se publican UMA y Salario mínimo; se usa el último que se conoce.')
        ->and($caveats[4]['detail'])->toStartWith('Cada monto se calcula al centavo por persona y por mes');
});

it('weighs the raise with points that speak to nobody in particular', function (): void {
    expect(array_map(fn (array $point): array => informalWords($point[0].' '.$point[1]), ReportPaper::EVALUATION_POINTS))->each->toBe([])
        ->and(ReportPaper::EVALUATION_POINTS[4][1])->toBe('El costo del primer año y el de los siguientes se ponen frente al flujo y los márgenes de la empresa, para decidir si se absorbe, se traslada o se escalona.');
});

it('prints the platform\'s sources of the assumptions without «tú», and what the company wrote as it is', function (): void {
    expect(ReportPaper::assumptionSource(App\Modules\Compensation\Enums\AssumptionKey::Turnover->defaultSource()))->toEndWith('mezclan empleo eventual. Conviene capturar la de la empresa. Quien se va se reemplaza con una persona de nuevo ingreso.')
        ->and(ReportPaper::assumptionSource(App\Modules\Compensation\Enums\AssumptionKey::HeadcountGrowth->defaultSource()))->toEndWith('Es un dato nacional: conviene capturar el de la empresa.')
        ->and(ReportPaper::assumptionSource(App\Modules\Compensation\Enums\AssumptionKey::FollowingYearsRate->defaultSource()))->toBe('Supuesto de la plataforma: la propuesta no se repite. Si se captura, es un aumento más cada año solo con la propuesta.')
        ->and(ReportPaper::assumptionSource('Captura la de tu empresa.'))->toBe('Captura la de tu empresa.');
});

it('says under the annex who is costed, the values not yet published and the individual salaries', function (): void {
    expect(ReportPaper::annexNote(boardPaper()))->toBe('90 de 91 personas costeadas.');

    $report = boardPaper();
    $report['warnings'] = [...$report['warnings'], 'stale' => ['UMA', 'Salario mínimo'], 'individual' => ['count' => 12, 'percent' => '13.3', 'over_tenth' => true]];
    expect(ReportPaper::annexNote($report))->toBe('90 de 91 personas costeadas. Aún no se publican algunos valores fiscales (UMA, Salario mínimo); se usa el último que se conoce. 12 personas tienen sueldo individual (13.3 % de la plantilla costeada). Son más de la décima parte: es probable que el tabulador no describa la realidad.');
    $report['warnings']['individual'] = ['count' => 1, 'percent' => '1.1', 'over_tenth' => false];
    expect(ReportPaper::annexNote($report))->toEndWith('1 persona tiene sueldo individual (1.1 % de la plantilla costeada).');
});

it('says why people are left out, whose report it is and its numbered parts', function (): void {
    expect(ReportPaper::gapCauses(['without_grade' => 1, 'without_hire_date' => 2, 'without_group' => 3]))->toBe('1 sin categoría y nivel · 2 sin fecha de ingreso · 3 sin grupo (sindicalizado o de confianza)')
        ->and(ReportPaper::gapCauses(['without_grade' => 0, 'without_hire_date' => 2, 'without_group' => 0]))->toBe('2 sin fecha de ingreso')
        ->and(ReportPaper::subtitle(boardPaper(), 'Autopartes Demo'))->toBe('Autopartes Demo · desde el 1 de enero de 2027 · 5 % sindicalizados · 3 % confianza · 2 meses de retroactivo');

    $average = boardPaper();
    $average['scenario'] = [...$average['scenario'], 'retroactive_months' => 0, 'effective_on' => 'no', 'average' => ['workers' => 500, 'monthly_salary_text' => '$15,000.00']];
    expect(ReportPaper::subtitle($average, null))->toBe("plantilla promedio de 500 personas a \$15,000.00\u{A0}MXN al mes · 5 % sindicalizados · 3 % confianza · sin retroactivo");

    expect(ReportPaper::titles(true, true, true))->toBe(['costo' => '1. De dónde sale el costo', 'calculo' => '2. El cálculo paso a paso', 'quien' => '3. Quién recibe el aumento', 'frente' => '4. Frente a otros niveles y otras propuestas',
        'anios' => '5. Los próximos años', 'evaluar' => '6. Qué más evaluar', 'supuestos' => '7. Supuestos y salvedades', 'anexo' => '8. Anexo: detalle por concepto'])
        ->and(array_keys(ReportPaper::titles(false, false, false)))->toBe(['costo', 'calculo', 'anios', 'evaluar', 'supuestos', 'anexo'])
        ->and(ReportPaper::titles(false, true, false)['frente'])->toBe('3. Frente a otros niveles de aumento')
        ->and(ReportPaper::titles(false, false, true)['frente'])->toBe('3. Frente a otras propuestas');
});

it('says who shared the report, until when, and how it keeps the people private', function (): void {
    expect(ReportPaper::sharedNotice(boardPaper(), 'Acme', '20 nov 2026, 12:15', 5))->toBe('Acme compartió este reporte. Vence el 20 nov 2026, 12:15 (hora de la Ciudad de México). Por privacidad, los grupos con menos de 5 personas se muestran juntos como «Otros».')
        ->and(ReportPaper::sharedNotice(boardPaper(), 'Acme', 'mañana', 1))->toBe('Acme compartió este reporte. Vence el mañana (hora de la Ciudad de México).');

    $average = boardPaper();
    $average['scenario']['average'] = ['workers' => 1, 'monthly_salary_text' => '$15,000.00'];
    expect(ReportPaper::sharedNotice($average, 'Acme', 'mañana', 5))->toEndWith('Es una estimación sobre una plantilla promedio de 1 persona y no incluye datos de ninguna persona.');
});
