<?php

declare(strict_types=1);

it('tells the owner a person without schedule rests on Sunday, as criterion 2.9 says', function (): void {
    $source = file_get_contents(dirname(__DIR__, 3).'/resources/js/components/attendance/person-week-notes.tsx');

    expect($source)
        ->not->toContain('sin día de descanso')
        ->toContain('8 h al día y domingo de descanso');
});

it('does not claim the law asks to keep the record twelve months, criterion 7.1 being unverified', function (): void {
    $source = file_get_contents(dirname(__DIR__, 3).'/resources/js/components/attendance/policy-numbers.tsx');

    expect($source)
        ->not->toContain('La ley pide')
        ->toContain('El mínimo del registro');
});

it('says on Schedules that a person without schedule rests on Sunday, as criterion 2.9 says', function (): void {
    $source = file_get_contents(dirname(__DIR__, 3).'/resources/js/components/attendance/schedule-people.tsx');

    expect(preg_replace('/\s+/', ' ', (string) $source))
        ->not->toContain('ningún día de descanso')
        ->toContain('8 h cada día y el domingo de descanso');
});
