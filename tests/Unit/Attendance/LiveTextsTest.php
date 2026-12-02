<?php

declare(strict_types=1);

it('tells the owner a person without schedule rests on Sunday, as criterion 2.9 says', function (): void {
    $source = file_get_contents(dirname(__DIR__, 3).'/resources/js/components/attendance/person-week-notes.tsx');

    expect($source)
        ->not->toContain('sin día de descanso')
        ->toContain('8 h al día y domingo de descanso');
});
