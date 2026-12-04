<?php

declare(strict_types=1);

// «Cómo leer este reporte», on screen and on the PDF, says what criterios v0.12 say (#240), never what they stopped saying.
function legendSources(): string
{
    return file_get_contents(dirname(__DIR__, 3).'/resources/js/components/attendance/report-legend.tsx').file_get_contents(dirname(__DIR__, 3).'/resources/views/attendance/report-print.blade.php');
}

it('no longer says a mark without a connection counts at its proven bound after 72 h (criterio 3.3.1, v0.9)', function (): void {
    expect(legendSources())->not->toContain('72 h')->not->toContain('cota probada');
});

it('says a day away is a row of its own, not that only the days with marks appear (criterio 6.1, v0.8)', function (): void {
    $text = preg_replace('/\s+/', ' ', legendSources());

    expect($text)->not->toContain('Solo aparecen los días con marcas')
        ->and(substr_count($text, 'cada día de vacaciones o permiso aprobado es una fila'))->toBe(2);
});

it('says opening the report goes to the audit trail with any page, search or filter, once every 30 minutes (criterio 6.1, v0.12)', function (): void {
    $text = preg_replace('/\s+/', ' ', file_get_contents(dirname(__DIR__, 3).'/resources/js/components/attendance/report-legend.tsx'));

    expect($text)->not->toContain('primera página')
        ->toContain('con cualquier página, búsqueda o filtro, una vez cada 30 minutos');
});

it('says a visit to a center enabled for the person informs, and that the whole week goes in the base center (criterio 6.1, v0.13)', function (): void {
    $text = preg_replace('/\s+/', ' ', legendSources());

    expect(substr_count($text, '«De visita en …» es una marca hecha en otro centro habilitado para la persona'))->toBe(2)
        ->and(substr_count($text, 'su semana completa va en el reporte de su centro base'))->toBe(2);
});
