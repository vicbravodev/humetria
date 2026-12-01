<?php

declare(strict_types=1);

it('prints the attendance report on its own landscape sheet with a wrapping table', function (): void {
    $css = (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');
    $page = (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/pages/attendance/report.tsx');

    expect($css)
        ->toMatch('/@page attendance-report\s*\{[^}]*size:\s*A4 landscape/s')
        ->toContain('.attendance-report-print')
        ->and($page)->toContain('[page:attendance-report]')
        ->and($page)->toContain('attendance-report-print');
});
