<?php

declare(strict_types=1);

use App\Modules\Tenancy\Data\CompanySummary;

it('takes the initials of the words that name the company, not of the small words between them', function (string $name, string $initials): void {
    expect(CompanySummary::initialsOf($name))->toBe($initials);
})->with([
    'two words' => ['Textiles Ruiz', 'TR'],
    'with «del»' => ['Limonar del Pacífico', 'LP'],
    'with «del», accented' => ['Alba del Bajío', 'AB'],
    'with «de la»' => ['Grupo de la Costa', 'GC'],
    'with «y»' => ['Ruiz y Asociados', 'RA'],
    'with «de los»' => ['Aceros de los Altos', 'AA'],
    'with «de las»' => ['Casa de las Flores', 'CF'],
    'with «el»' => ['Café el Puerto', 'CP'],
    'with «e»' => ['Pérez e Hijos', 'PH'],
    'small words in capitals' => ['Grupo De La Costa', 'GC'],
    'three words, the first two' => ['Ferretera Cumbres Norte', 'FC'],
    'one word' => ['Acme', 'A'],
    'lowercase' => ['éxito digital', 'ÉD'],
    'only small words: kept as they are' => ['De La', 'DL'],
    'a note in parentheses is not part of the name' => ['IDHYAL (prueba)', 'I'],
    'a note in parentheses between words' => ['Grupo (Norte) Textil', 'GT'],
    'signs are not letters' => ['Café & Té', 'CT'],
    'a word that starts with a sign' => ['«Aceros» Unidos', 'AU'],
    'only a note in parentheses: its letters' => ['(prueba)', 'P'],
]);
